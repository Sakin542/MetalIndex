<?php

namespace App\Services\Field;

use App\Enums\FieldRecordKind;
use App\Enums\FieldSiteStatus;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SiteStatus;
use App\Exceptions\ApiException;
use App\Http\Requests\Tracking\CustodyRequest;
use App\Models\FieldDevice;
use App\Models\FieldSession;
use App\Models\FieldSyncRecord;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Research\Notifier;
use App\Services\Samples\SampleLive;
use App\Services\Samples\SampleService;
use App\Services\Tracking\CustodyService;
use App\Services\Tracking\TrackingCodes;
use App\Services\Tracking\TrackingLive;
use App\Support\Field\SyncRules;
use App\Support\Sites\SiteRules;
use App\Support\Tenancy\TenantFiles;
use App\Support\Tracking\CodeFormat;
use Closure;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\DeadlockException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Takes what a phone wrote down without a connection. Each record is saved on its own, by the
 * same services as everything else, and has an answer of its own:
 *
 *  saved      it is in the project
 *  attention  it is not; the phone keeps it and says what to do
 *  held       it is safe here, but the person may not add it any more: a Project Manager decides
 *  refused    it can never be saved, e.g. the visit does not exist for this person
 *
 * The same request key always gives the same answer.
 */
class FieldSync
{
    public const BATCH = 50;

    /** Answers that do not change when the record is sent again. */
    private const FINAL = ['saved', 'held', 'accepted', 'refused'];

    public function __construct(
        private readonly SampleService $samples, private readonly TrackingCodes $codes, private readonly CustodyService $custody, private readonly FieldVisits $visits,
        private readonly FieldNotes $notes, private readonly FieldSignatures $signatures, private readonly FieldRows $rows, private readonly ProjectHistory $history,
        private readonly Notifier $notifier, private readonly FieldLive $live, private readonly SampleLive $sampleLive, private readonly TrackingLive $trackingLive,
    ) {}

    /**
     * @param  list<array{key: string, uuid: string, kind: string, visit_id: int, recorded_at: string, values: array<string, mixed>}>  $items
     * @return list<array<string, mixed>>
     */
    public function batch(User $user, FieldDevice $device, array $items): array
    {
        return $this->together(function () use ($user, $device, $items) {
            $held = [];
            $results = array_map(function (array $item) use ($user, $device, &$held) {
                $answer = $this->take($user, $device, $item);
                $answer['status'] === 'held' && ($held[$item['visit_id']] = ($held[$item['visit_id']] ?? 0) + 1);

                return $answer;
            }, $items);
            foreach ($held as $visit => $count) {
                $this->askManagers($user, SamplingVisit::query()->findOrFail($visit), $count);
            }

            return $results;
        });
    }

    /** Everything that is saved in between is one message to the open pages, and is checked once. */
    public function together(Closure $work): mixed
    {
        return $this->live->group(fn () => $this->sampleLive->group(fn () => $this->trackingLive->group($work)));
    }

    /** @param  array<string, mixed>  $item  @param  ?Closure(SamplingVisit): array<string, mixed>  $work  Instead of apply(), for a photo  @return array<string, mixed> */
    public function take(User $user, FieldDevice $device, array $item, ?Closure $work = null, ?string $filePath = null): array
    {
        $kind = FieldRecordKind::from($item['kind']);
        $visit = SamplingVisit::query()->with('plan')->find($item['visit_id']);
        if ($visit === null) {
            return $this->unknownVisit($item);
        }

        return DB::transaction(function () use ($user, $device, $item, $kind, $visit, $work, $filePath) {
            // The first query, like in ProjectTransaction: the same key sent twice at one moment waits here.
            Project::query()->lockForUpdate()->findOrFail($visit->projectId());
            $visit = SamplingVisit::query()->with(['plan.project', 'team'])->findOrFail($visit->id);
            $row = FieldSyncRecord::query()->where('user_id', $user->id)->where('request_key', $item['key'])->first();
            if ($row !== null && in_array($row->status, self::FINAL, true)) {
                return $this->answer($row);
            }
            $row ??= new FieldSyncRecord(['project_id' => $visit->projectId(), 'sampling_visit_id' => $visit->id, 'field_device_id' => $device->id, 'user_id' => $user->id, 'request_key' => $item['key'], 'uuid' => $item['uuid'], 'kind' => $kind]);
            $row->fill(['recorded_at' => $item['recorded_at'], 'file_path' => $filePath ?? $row->file_path]);

            $may = Gate::forUser($user)->inspect('collect', $visit);
            // A correction of a signed visit, a comment and the like are decided by their own service.
            if (! $may->allowed()) {
                if (FieldSession::query()->where('sampling_visit_id', $visit->id)->where('user_id', $user->id)->doesntExist()) {
                    return $may->status() === 404 ? $this->unknownVisit($item) : [...$this->unknownVisit($item), 'code' => $may->status() === 409 ? 'project_stopped' : 'forbidden', 'message' => $may->message()];
                }
                $stopped = $may->status() === 409;

                return $this->keep($row, 'held', ['code' => $stopped ? 'project_stopped' : 'access_lost', 'message' => $stopped
                    ? 'The project does not take field work any more. A Project Manager decides about this record.' : 'You cannot add to this visit any more. A Project Manager decides about this record.'], $item['values']);
            }

            $answer = $this->attempt(fn () => $work === null ? $this->apply($user, $visit, $kind, [...$item, 'device_id' => $device->id]) : $work($visit), $user, $visit, $kind, $item);

            return $this->keep($row, $answer['status'], $answer);
        }, 3);
    }

    /** A manager says what becomes of records that were held. In the order in which they were written down. @param  list<int>  $ids  @return list<array<string, mixed>> */
    public function decide(User $manager, Project $project, array $ids, bool $accept, ?string $reason, FieldPhotos $photos): array
    {
        $accept || trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['Say why the records are not added.']]);
        $rows = FieldSyncRecord::query()->where('project_id', $project->id)->where('status', 'held')->whereKey($ids)->orderBy('id')->pluck('id');
        $rows->isNotEmpty() || throw ApiException::conflict('These records were decided already.');

        return $this->together(function () use ($manager, $project, $rows, $accept, $reason, $photos) {
            $results = $rows->map(fn (int $id) => ProjectTransaction::run($manager, $project, 'manageField', function () use ($manager, $id, $accept, $reason, $photos) {
                $row = FieldSyncRecord::query()->with(['user', 'visit.plan.project', 'visit.team'])->where('status', 'held')->find($id);
                if ($row === null) {
                    return null;
                }
                $answer = ['status' => 'refused', 'code' => 'not_accepted', 'message' => "A Project Manager did not add this record: {$reason}"];
                if ($accept) {
                    $item = ['key' => $row->request_key, 'uuid' => $row->uuid, 'kind' => $row->kind->value, 'visit_id' => $row->sampling_visit_id, 'recorded_at' => $row->recorded_at->toIso8601String(), 'values' => $row->payload, 'device_id' => $row->field_device_id];
                    $work = fn () => $row->kind === FieldRecordKind::Photo ? $photos->attach($row->user, $row->visit, $row->uuid, $row->payload, $row->file_path) : $this->apply($row->user, $row->visit, $row->kind, $item);
                    $answer = ProjectTransaction::onBehalf($manager, fn () => $this->attempt($work, $row->user, $row->visit, $row->kind, $item));
                    if ($answer['status'] !== 'saved') {
                        // Still safe here, with what is wrong.
                        $row->update(['message' => $answer['message']]);

                        return $this->answer($row->refresh());
                    }
                    $answer['status'] = 'accepted';
                }
                $row->forceFill(['decided_by' => $manager->id, 'decided_at' => now(), 'decision_reason' => $reason]);
                TenantFiles::delete($row->file_path);
                $row->file_path = null;
                $saved = $this->keep($row, $answer['status'], $answer);
                $this->history->add($row->visit->plan, $accept ? 'field_record_accepted' : 'field_record_refused', ($accept ? 'Added' : 'Did not add')." a record ({$row->kind->value}) of {$row->user->name} from the visit of {$row->visit->start_date->toDateString()}", reason: $reason);

                return $saved;
            }))->filter()->values();
            FieldSyncRecord::query()->with('user')->whereKey($rows)->whereIn('status', ['accepted', 'refused'])->get()->groupBy('user_id')->each(function ($some) use ($accept, $reason) {
                $n = $some->count();
                $this->notifier->send($some[0]->user, 'field_decision', $accept ? 'Your field work was added' : 'Your field work was not added', $n.' '.($n === 1 ? 'record' : 'records').($reason === null ? '' : ": {$reason}"), '/field/sync');
            });

            return $results->all();
        });
    }

    /** What became of records a phone still remembers. @param  list<string>  $keys  @return list<array<string, mixed>> */
    public function answers(User $user, array $keys): array
    {
        return FieldSyncRecord::query()->where('user_id', $user->id)->whereIn('request_key', $keys)->orderBy('id')->get()->map($this->answer(...))->all();
    }

    /** @param  Closure(): array<string, mixed>  $work  @param  array<string, mixed>  $item  @return array<string, mixed> */
    private function attempt(Closure $work, User $user, SamplingVisit $visit, FieldRecordKind $kind, array $item): array
    {
        try {
            // A savepoint: nothing of a record that fails stays.
            return ['status' => 'saved', 'code' => null, 'message' => null, ...DB::transaction($work)];
        } catch (ValidationException $e) {
            return ['status' => 'attention', 'code' => 'invalid', 'message' => collect($e->errors())->flatten()->first(), 'errors' => $e->errors()];
        } catch (ApiException $e) {
            $answer = ['status' => 'attention', 'code' => $e->errorCode() ?? ($e->status() === 403 ? 'forbidden' : 'conflict'), 'message' => $e->getMessage(), 'errors' => $e->errors()];

            if ($kind === FieldRecordKind::Custody && $answer['code'] === 'holder_changed') {
                $this->custody->claimed($user, $this->find(SampleContainer::class, $item['values']['container'], $visit), $item['values']['type'], Carbon::parse($item['recorded_at']), $item['uuid']);
            }

            return $answer['code'] === 'edit_conflict' ? [...$answer, 'current' => $this->current($user, $visit, $kind, $item)] : $answer;
        } catch (HttpResponseException $e) {
            $data = $e->getResponse()->getData(true);

            return ['status' => 'attention', 'code' => $data['code'] ?? 'conflict', 'message' => $data['message'], 'details' => $data['data'] ?? null];
        } catch (AuthorizationException|HttpExceptionInterface $e) {
            return ['status' => 'attention', 'code' => 'forbidden', 'message' => $e->getMessage() ?: 'Your role in this project does not allow this.'];
        } catch (DeadlockException $e) {
            throw $e; // the whole transaction starts again
        } catch (Throwable $e) {
            report($e); // one record that cannot be saved does not stop the others

            return ['status' => 'attention', 'code' => 'server_error', 'message' => 'The server could not save this record. It is sent again later.'];
        }
    }

    /** Saves it with the services of the app. Errors are thrown. @param  array{uuid: string, recorded_at: string, values: array<string, mixed>, device_id?: int}  $item  @return array<string, mixed> */
    public function apply(User $user, SamplingVisit $visit, FieldRecordKind $kind, array $item): array
    {
        $v = SyncRules::check($kind, $item['values']);
        $at = Carbon::parse($item['recorded_at'])->utc();
        $uuid = $item['uuid'];

        return match ($kind) {
            FieldRecordKind::Visit => ['id' => $visit->id, 'version' => $this->visits->run($user, $visit, $v['action'], Carbon::parse($v['at']))->version],
            FieldRecordKind::Site => $this->site($user, $visit, $uuid, $v),
            FieldRecordKind::SiteProgress => ['id' => $this->visits->progress($user, $visit, $this->find(SamplingSite::class, $v['site'], $visit), FieldSiteStatus::from($v['status']), $v['reason'] ?? null, $at)->id],
            FieldRecordKind::Sample => $this->sample($user, $visit, $uuid, $v),
            FieldRecordKind::Status => $this->status($user, $visit, $v),
            FieldRecordKind::Code => $this->code($user, $visit, $v),
            FieldRecordKind::Custody => ['id' => $this->custody->record($user, $this->find(SampleContainer::class, $v['container'], $visit),
                [...CustodyRequest::values(array_diff_key($v, ['container' => 0])), 'device_at' => $at->toIso8601String()], $uuid, null, $at)->id],
            FieldRecordKind::Note => $this->note($user, $visit, $uuid, $v, $at),
            FieldRecordKind::Finish => ['id' => $visit->id, 'version' => $this->visits->finish($user, $visit, Carbon::parse($v['at']), $v['reasons'] ?? [], $item['device_id'] ?? null)->version],
            FieldRecordKind::Signature => ['id' => $this->signatures->sign($user, $visit, $uuid, $v, $item['device_id'] ?? null)->id],
            FieldRecordKind::Photo => throw ApiException::unprocessable('A photo is sent on its own.'),
        };
    }

    /** @param  array<string, mixed>  $v  @return array<string, mixed> */
    private function site(User $user, SamplingVisit $visit, string $uuid, array $v): array
    {
        $site = $this->visits->propose($user, $visit, $uuid, SiteRules::columns(array_diff_key($v, ['reason' => 0])), $v['reason']);

        return ['id' => $site->id, 'site_code' => $site->site_code, 'version' => $site->version];
    }

    /** @param  array<string, mixed>  $v  @return array<string, mixed> */
    private function sample(User $user, SamplingVisit $visit, string $uuid, array $v): array
    {
        $site = $this->find(SamplingSite::class, $v['sampling_site_id'], $visit);
        $v['sampling_site_id'] = $site->id;
        $v['sampling_visit_id'] = $visit->id;
        $v['original_sample_id'] = isset($v['original_sample_id']) ? $this->find(Sample::class, $v['original_sample_id'], $visit)->id : null;
        [$containers, $removed, $conflicts] = [$v['containers'] ?? [], $v['removed_containers'] ?? [], $v['conflicts'] ?? []];
        $version = isset($v['version']) ? (int) $v['version'] : null;
        unset($v['removed_containers'], $v['conflicts'], $v['version']);
        // A sample that was made at a desk has no UUID of a phone.
        $sample = isset($v['sample']) ? $this->find(Sample::class, $v['sample'], $visit) : Sample::query()->withTrashed()->where('field_uuid', $uuid)->first();
        unset($v['sample']);

        if ($sample === null) {
            $keys = ['field_uuid' => $uuid];
            if (($v['qc_kind'] ?? 'normal') === QcKind::Normal->value) {
                $point = FieldChecks::points($visit)->where('sampling_site_id', $site->id)->first(fn ($p) => Sample::query()->where('sampling_visit_id', $visit->id)->where('sampling_plan_point_id', $p->id)->whereNot('status', SampleStatus::Cancelled)->doesntExist());
                $point === null ? self::filled($v['unplanned_reason'] ?? null) || throw ValidationException::withMessages(['unplanned_reason' => ['The plan has no more samples for this site. Say why you take another one.']]) : $keys['sampling_plan_point_id'] = $point->id;
            }
            $sample = $this->named($containers, fn (array $list) => $this->samples->create($user, $visit->plan->project, [...$v, 'containers' => $list, 'request_key' => $uuid], $keys));
        } else {
            $version !== null || throw new ApiException('This sample is on the server already.', 409, errorCode: 'edit_conflict');
            $sample->sampling_visit_id === $visit->id || throw ApiException::conflict('This sample was moved to another visit.');
            $sample = $this->change($user, $sample, $v, $containers, $removed, $version);
        }
        foreach ($conflicts as $c) {
            $hidden = $c['field'] === 'notes'; // like everywhere in the history
            $this->history->add($sample, 'field_conflict_resolved', "Chose between two values of {$sample->sample_code}: ".str_replace(['_', '.'], ' ', $c['field']), $hidden ? null : ['not_kept' => $c['lost'] ?? null], $hidden ? null : ['kept' => $c['kept'] ?? null]);
        }
        $sample = Sample::query()->with('containers')->findOrFail($sample->id);

        return ['id' => $sample->id, 'sample_code' => $sample->sample_code, 'version' => $sample->version, 'containers' => $sample->containers->map(fn (SampleContainer $c) => ['id' => $c->id, 'uuid' => $c->field_uuid, 'number' => $c->number])->all()];
    }

    /** @param  array<string, mixed>  $v  @param  list<array<string, mixed>>  $containers  @param  list<string>  $removed */
    private function change(User $user, Sample $sample, array $v, array $containers, array $removed, int $version): Sample
    {
        $there = $sample->containers()->get()->keyBy(fn (SampleContainer $c) => $c->field_uuid ?? "#{$c->id}");
        $new = array_values(array_filter($containers, fn (array $c) => ! isset($there[$c['ref']])));
        $sample = $this->named($new, fn (array $list) => $this->samples->update($user, $sample, [...$v, 'containers' => $list, 'version' => $version]));
        foreach ($containers as $values) {
            if (isset($there[$values['ref']])) {
                $this->named([$values], fn (array $list) => $this->samples->saveContainer($user, $sample, $there[$values['ref']], $list[0], $sample->version, $v['reason'] ?? null), '');
                $sample = $sample->refresh();
            }
        }
        foreach ($removed as $ref) {
            if (isset($there[$ref])) {
                $this->samples->removeContainer($user, $sample, $there[$ref], $sample->version, $v['reason'] ?? 'Removed during the field work');
                $sample = $sample->refresh();
            }
        }

        return $sample;
    }

    /**
     * With the errors under the names of the phone, see SyncRules::byRef().
     *
     * @template T
     *
     * @param  list<array<string, mixed>>  $containers
     * @param  Closure(list<array<string, mixed>>): T  $save
     * @return T
     */
    private function named(array $containers, Closure $save, string $prefix = 'containers.'): mixed
    {
        $refs = array_column($containers, 'ref');
        $list = array_map(fn (array $c) => [...array_diff_key($c, ['ref' => 0]), ...(str_starts_with($c['ref'], '#') ? [] : ['field_uuid' => $c['ref']])], $containers);
        try {
            return $save($list);
        } catch (ValidationException $e) {
            $errors = $prefix !== '' ? $e->errors() : collect($e->errors())->mapWithKeys(fn (array $messages, string $key) => [$key === 'reason' ? $key : "containers.0.{$key}" => $messages])->all();
            throw ValidationException::withMessages(SyncRules::byRef($errors, $refs));
        }
    }

    /** @param  array<string, mixed>  $v  @return array<string, mixed> */
    private function status(User $user, SamplingVisit $visit, array $v): array
    {
        $sample = $this->find(Sample::class, $v['sample'], $visit);
        if ($sample->status->value !== $v['to']) {
            $sample->status->value === $v['from'] || throw new ApiException("{$sample->sample_code} is {$sample->status->label()} now, so this change does not fit any more. Look at the sample and decide again.", 409, errorCode: 'status_changed');
            $sample = $this->samples->changeStatus($user, $sample, SampleStatus::from($v['to']), $v['reason'] ?? null, $sample->version);
        }

        return ['id' => $sample->id, 'version' => $sample->version];
    }

    /** @param  array<string, mixed>  $v  @return array<string, mixed> */
    private function code(User $user, SamplingVisit $visit, array $v): array
    {
        $container = $this->find(SampleContainer::class, $v['container'], $visit);
        $code = CodeFormat::read($v['code']);
        $own = $code === null ? null : TrackingCode::query()->where('code', $code)->where('active_container_id', $container->id)->first();

        return ['id' => ($own ?? $this->codes->link($user, $container, $v['code'], $v['reason'] ?? null))->id];
    }

    /** @param  array<string, mixed>  $v  @return array<string, mixed> */
    private function note(User $user, SamplingVisit $visit, string $uuid, array $v, Carbon $at): array
    {
        $parent = isset($v['parent']) ? $visit->fieldNotes()->where('uuid', $v['parent'])->first() ?? $this->missing('note') : null;
        $note = $this->notes->save($user, $visit, $uuid, [...$v, 'body' => $v['body'] ?? null, 'choices' => $v['choices'] ?? null, 'mark' => $v['mark'] ?? null, 'version' => $v['version'] ?? null], FieldVisits::atMost($at), $parent,
            isset($v['site']) ? $this->find(SamplingSite::class, $v['site'], $visit) : null, isset($v['sample']) ? $this->find(Sample::class, $v['sample'], $visit) : null);

        return ['id' => $note->id, 'version' => $note->version];
    }

    /** A record of the visit by what the phone calls it. @template T of Model @param  class-string<T>  $model  @return T */
    public function find(string $model, string $ref, SamplingVisit $visit): Model
    {
        $query = $model::query()->when($ref[0] === '#', fn ($q) => $q->whereKey((int) substr($ref, 1)), fn ($q) => $q->where('field_uuid', $ref));
        match ($model) {
            SamplingSite::class => $query->where('project_id', $visit->projectId())->where(fn ($q) => $q->whereNot('site_status', SiteStatus::Proposed)->orWhere('proposed_in_visit_id', $visit->id)),
            Sample::class => $query->where('sampling_visit_id', $visit->id),
            SampleContainer::class => $query->whereHas('sample', fn ($q) => $q->where('sampling_visit_id', $visit->id)),
        };

        return $query->first() ?? $this->missing(['SamplingSite' => 'site', 'Sample' => 'sample', 'SampleContainer' => 'container'][class_basename($model)]);
    }

    private function missing(string $what): never
    {
        throw new ApiException("The {$what} this belongs to is not on the server yet. Solve its problem first; this record is sent again after it.", 409, errorCode: 'parent_missing');
    }

    /** The newest state of what the phone wanted to change. @param  array<string, mixed>  $item  @return array<string, mixed>|null */
    private function current(User $user, SamplingVisit $visit, FieldRecordKind $kind, array $item): ?array
    {
        return match ($kind) {
            FieldRecordKind::Sample => $this->rows->samples($visit, $user, [isset($item['values']['sample']) ? $this->find(Sample::class, $item['values']['sample'], $visit)->id : Sample::query()->where('field_uuid', $item['uuid'])->value('id')])[0] ?? null,
            FieldRecordKind::Note => $this->rows->notes($visit)->firstWhere('uuid', $item['uuid']),
            default => null,
        };
    }

    /** @param  array<string, mixed>  $answer  @param  array<string, mixed>|null  $payload  @return array<string, mixed> */
    private function keep(FieldSyncRecord $row, string $status, array $answer, ?array $payload = null): array
    {
        $row->forceFill(['status' => $status, 'code' => $answer['code'] ?? null, 'message' => $answer['message'] ?? null, 'payload' => $payload,
            'result' => array_intersect_key($answer, array_flip(['id', 'sample_code', 'site_code', 'version', 'containers'])) ?: null])->save();
        // Solved with another key: the old problem is no problem any more.
        in_array($status, ['saved', 'accepted'], true) && FieldSyncRecord::query()->where('uuid', $row->uuid)->where('kind', $row->kind)->where('status', 'attention')->whereKeyNot($row->id)->get()->each->delete();
        $this->live->note($row->visit()->firstOrFail(), 'sync');

        return [...$this->answer($row), ...array_intersect_key($answer, array_flip(['errors', 'current', 'details']))];
    }

    /** @return array<string, mixed> */
    private function answer(FieldSyncRecord $row): array
    {
        return ['key' => $row->request_key, 'uuid' => $row->uuid, 'kind' => $row->kind->value, 'status' => $row->status, 'code' => $row->code, 'message' => $row->message, ...($row->result ?? []), 'received_at' => $row->created_at?->toIso8601String()];
    }

    /** @param  array<string, mixed>  $item  @return array<string, mixed> */
    private function unknownVisit(array $item): array
    {
        return ['key' => $item['key'], 'uuid' => $item['uuid'], 'kind' => $item['kind'], 'status' => 'refused', 'code' => 'visit_not_found', 'message' => 'Sampling visit not found.'];
    }

    private function askManagers(User $user, SamplingVisit $visit, int $count): void
    {
        foreach ($visit->plan->project->activeManagers()->whereKeyNot($user->id)->get() as $manager) {
            $this->notifier->send($manager, 'field_decision', 'Field work waits for your decision', "{$count} ".($count === 1 ? 'record' : 'records')." of {$user->name} from the visit of {$visit->start_date->toDateString()}", "/dashboard/field/visits/{$visit->id}");
        }
    }

    private static function filled(?string $text): bool
    {
        return trim((string) $text) !== '';
    }
}
