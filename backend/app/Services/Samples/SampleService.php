<?php

namespace App\Services\Samples;

use App\Enums\CustodyState;
use App\Enums\FieldReading;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Enums\VisitStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleReading;
use App\Models\SamplingPlanPoint;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Custody\SampleCustody;
use App\Services\Field\FieldLive;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Projects\ProjectAccess;
use App\Support\Samples\SampleRules;
use Closure;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/** Everything people do to a sample: plan, collect, change, move on, cancel, delete. */
class SampleService
{
    /** After the collection these decide what a result means, so a change needs a reason. */
    private const PROTECTED = [
        'sampling_site_id', 'sample_type', 'collection_date', 'collection_time', 'collected_timezone', 'time_unknown_reason',
        'sample_depth', 'depth_bottom', 'depth_unit', 'depth_reference',
    ];

    public function __construct(
        private readonly SampleIds $ids, private readonly SampleStatuses $statuses, private readonly SampleChecks $checks,
        private readonly HoldingTimes $holding, private readonly ProjectHistory $history, private readonly FieldLive $field, private readonly SampleCustody $custody,
    ) {}

    /** The same request key gives the same sample again. @param  array<string, mixed>  $values  Validated by SampleRules  @param  array<string, mixed>  $keys  See add() */
    public function create(User $actor, Project $project, array $values, array $keys = []): Sample
    {
        return ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $values, $keys) {
            $key = isset($values['request_key']) ? $actor->getKey().':'.$values['request_key'] : null;

            return ($key === null ? null : Sample::query()->withTrashed()->where('request_key', $key)->first())
                ?? $this->add($actor, $project, $values, [...$keys, 'request_key' => $key]);
        }, $this->in($project));
    }

    /**
     * Call it inside ProjectTransaction only.
     *
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $keys  request_key, import_key, prepared_key, sampling_plan_point_id, field_uuid
     */
    public function add(User $actor, Project $project, array $values, array $keys = [], string $what = 'Added the sample'): Sample
    {
        $sample = $this->in($project);
        $sample->status = SampleStatus::from($values['status'] ?? 'collected');
        $sample->created_by = $actor->getKey();
        $sample->forceFill($keys);
        $this->write($actor, $project, $sample, $values, function (Sample $sample) use ($project) {
            $sample->sample_code = $this->ids->next($project, $sample->sample_type);
        });
        $this->statuses->start($sample, $actor);
        $this->history->add($sample, 'sample_created', "{$what} {$sample->sample_code}", null, [...$this->changes, 'status' => $sample->status->label()]);
        $this->custody->sync($actor, $project, $sample);
        $this->field->ofSample($sample);

        return $sample;
    }

    /** @var array<string, mixed> What the last write() saved, in words */
    private array $changes = [];

    /** A sample as it would be saved, for the warnings of a form. @param  array<string, mixed>  $values */
    public function draft(Project $project, ?Sample $sample, array $values): Sample
    {
        $sample ??= $this->in($project);
        isset($values['status']) && $sample->status = SampleStatus::from($values['status']);
        $sample->fill(SampleRules::columns($values));
        $sample->sample_type === null || $this->checks->complete($sample);

        return $sample;
    }

    /** @param  array<string, mixed>  $values  With "status": collected, a planned sample is collected */
    public function update(User $actor, Sample $sample, array $values): Sample
    {
        return $this->change($actor, $sample, (int) $values['version'], function (Project $project, Sample $sample) use ($actor, $values) {
            $collected = $sample->isPlanned() && ($values['status'] ?? null) === SampleStatus::Collected->value;
            [$before, $after] = $this->write($actor, $project, $sample, $values, collects: $collected);
            if ($before !== [] || $after !== []) {
                $this->history->add($sample, 'sample_updated', "Changed the sample {$sample->sample_code}", $before, $after, $values['reason'] ?? null);
            }
            $collected && $this->move($actor, $sample, SampleStatus::Collected, null);
        });
    }

    public function changeStatus(User $actor, Sample $sample, SampleStatus $to, ?string $reason, int $version): Sample
    {
        return $this->change($actor, $sample, $version, function (Project $project, Sample $sample) use ($actor, $to, $reason) {
            // Being stored, sent or lost happens after the field work; what was collected is part of what was signed.
            in_array($to, [SampleStatus::Planned, SampleStatus::Collected, SampleStatus::Cancelled], true) && ($sample->status !== SampleStatus::Stored || $to !== SampleStatus::Collected) && $this->requireUnsigned($sample);
            $sample->status !== $to || throw ApiException::conflict("The sample is {$to->label()} already.");
            if (! in_array($to, $sample->status->next(), true) && $this->statuses->before($sample) === $to) {
                $this->goBack($actor, $project, $sample, $to, $reason);

                return;
            }
            if (in_array($to, $sample->status->next(), true) && ! in_array($to, SampleStatus::BY_HAND, true)) {
                throw new ApiException("{$to->label()} is set by a transfer or by the laboratory, not by hand.", 409, errorCode: 'status_not_by_hand');
            }
            if ($to === SampleStatus::Collected && $sample->isPlanned()) {
                $missing = $this->checks->missing($sample, $sample->containers()->exists());
                $missing === [] || throw new ApiException('Fill in the field record first: '.implode(' ', array_merge(...array_values($missing))), 422, $missing, errorCode: 'collection_incomplete');
            }
            $this->move($actor, $sample, $to, $reason);
            $this->custody->follow($actor, $project, $sample, $reason);
        });
    }

    private function goBack(User $actor, Project $project, Sample $sample, SampleStatus $to, ?string $reason): void
    {
        ProjectAccess::for($actor)->manages($sample->project_id) || throw ApiException::forbidden('Only a Project Manager can put a sample one status back.');
        in_array($to, SampleStatus::BY_HAND, true) || throw new ApiException("{$to->label()} is set by a transfer or by the laboratory, not by hand.", 409, errorCode: 'status_not_by_hand');
        trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['Say why the sample goes back to '.$to->label().'.']]);
        $from = $sample->status;
        $this->statuses->back($sample, $actor, $reason);
        $this->log($sample, $from, $reason);
        $this->custody->goBack($actor, $project, $sample, $from, $reason);
    }

    private function move(User $actor, Sample $sample, SampleStatus $to, ?string $reason): void
    {
        $from = $sample->status;
        $to === SampleStatus::Collected && $sample->entered_at ??= now();
        $this->statuses->move($sample, $to, $actor, $reason);
        $this->log($sample, $from, $reason);
    }

    private function log(Sample $sample, SampleStatus $from, ?string $reason): void
    {
        $this->history->add($sample, $sample->status === SampleStatus::Cancelled ? 'sample_cancelled' : 'sample_status_changed', "{$sample->sample_code}: {$from->label()} to {$sample->status->label()}",
            ['status' => $from->label()], ['status' => $sample->status->label()], $reason);
    }

    /** Only a plan that nothing happened to. Everything else is cancelled, so its history stays. */
    public function delete(User $actor, Sample $sample): void
    {
        ProjectTransaction::run($actor, $sample->project, 'delete', function (Project $project, Sample $sample) {
            if (! $sample->isPlanned() || $sample->containers()->exists() || $sample->photos()->exists() || $sample->hasResults()) {
                throw ApiException::conflict('Only a planned sample without containers, photos and results can be deleted. Cancel it instead.');
            }
            $this->history->add($sample, 'sample_deleted', "Deleted the planned sample {$sample->sample_code}");
            // Its ID stays taken; the visit or file may make a new sample.
            $sample->forceFill(['prepared_key' => null, 'import_key' => null])->saveQuietly();
            $sample->delete();
        }, $sample);
    }

    /**
     * The planned samples of a visit, one for each of its sites. Doing it again only adds
     * what is missing.
     *
     * @return array{created: list<int>, existing: int, without_site: list<string>, needs_type: list<string>}
     */
    public function prepare(User $actor, SamplingVisit $visit, ?SampleType $type): array
    {
        $project = Project::query()->findOrFail($visit->projectId());

        return ProjectTransaction::run($actor, $project, 'create', function (Project $project) use ($actor, $visit, $type) {
            $visit = SamplingVisit::query()->with('plan')->findOrFail($visit->getKey());
            in_array($visit->status, VisitStatus::open(), true) || throw ApiException::conflict('This visit is closed, so no samples can be prepared for it.');
            $points = SamplingPlanPoint::query()->used()->where('sampling_plan_id', $visit->sampling_plan_id)->when($visit->point_ids !== null, fn ($q) => $q->whereKey($visit->point_ids))
                ->with('samplingSite')->orderBy('id')->get();
            $there = Sample::query()->where('sampling_visit_id', $visit->id)->whereNotNull('sampling_plan_point_id')->pluck('id', 'sampling_plan_point_id');
            $result = ['created' => [], 'existing' => 0, 'without_site' => [], 'needs_type' => []];

            foreach ($points as $point) {
                if (isset($there[$point->id])) {
                    $result['existing']++;

                    continue;
                }
                if ($point->samplingSite === null) {
                    $result['without_site'][] = $point->label;

                    continue;
                }
                $offered = array_values(array_filter(SampleType::OFFERED, fn (SampleType $t) => $t->medium() === $visit->plan->sample_environment));
                $its = count($offered) === 1 ? $offered[0] : (in_array($type, $offered, true) ? $type : null);
                if ($its === null) {
                    $result['needs_type'][] = $point->label;

                    continue;
                }
                $result['created'][] = $this->add($actor, $project, [
                    'status' => 'planned', 'sampling_site_id' => $point->sampling_site_id, 'sampling_visit_id' => $visit->id, 'sample_type' => $its->value, 'planned_date' => $visit->start_date->toDateString(),
                ], ['prepared_key' => "{$visit->id}-{$point->id}", 'sampling_plan_point_id' => $point->id], 'Prepared for a visit:')->id;
            }

            return $result;
        }, $this->in($project));
    }

    /** A new container, or a change to one. @param  array<string, mixed>  $values */
    public function saveContainer(User $actor, Sample $sample, ?SampleContainer $container, array $values, int $version, ?string $reason): SampleContainer
    {
        $this->change($actor, $sample, $version, function (Project $project, Sample $sample) use ($actor, &$container, $values, $reason) {
            $this->requireUnsigned($sample);
            $isNew = $container === null;
            $container = $isNew ? new SampleContainer(['sample_id' => $sample->id, 'number' => $this->nextNumber($sample)]) : $sample->containers()->findOrFail($container->getKey());
            $isNew && $container->number > 200 && throw ApiException::conflict('This sample has too many containers.');
            $container->fill($this->moments($values));
            // The first container of a sample changes nothing that was said about it before.
            $changed = $isNew ? [] : array_keys(array_intersect_key($container->getDirty(), array_flip(SampleContainer::PRESERVATION)));
            $this->guard($actor, $sample, $changed, $reason);
            $this->checkContainer($project, $sample, $container, '');
            [$before, $after] = $this->history->changes($container);
            if ($container->isDirty() || $isNew) {
                $container->save();
                $this->touch($sample);
                $this->history->add($sample, $isNew ? 'sample_container_added' : 'sample_container_changed', ($isNew ? 'Added' : 'Changed')." container {$container->number} of {$sample->sample_code}", array_diff_key($before, ['sample_id' => 0]), array_diff_key($after, ['sample_id' => 0]), $reason);
            }
        });

        return $container;
    }

    public function removeContainer(User $actor, Sample $sample, SampleContainer $container, int $version, string $reason): void
    {
        $this->change($actor, $sample, $version, function (Project $project, Sample $sample) use ($actor, $container, $reason) {
            $this->requireUnsigned($sample);
            $container = $sample->containers()->findOrFail($container->getKey());
            $container->open_transfer_id === null && in_array($container->custody_state, [null, CustodyState::Held, CustodyState::Stored], true) || throw ApiException::conflict('This container was handed over, so it cannot be removed any more.');
            $this->guard($actor, $sample, ['container'], $reason);
            $sample->isPlanned() || $sample->containers()->count() > 1 || throw ApiException::conflict('A collected sample needs at least one container.');
            $container->delete();
            $this->touch($sample);
            $this->history->add($sample, 'sample_container_removed', "Removed container {$container->number} of {$sample->sample_code}", ['type' => $container->type, 'purpose' => $container->purpose], null, $reason);
        });
    }

    /** Never that of a removed one: it may stand on a label. */
    public function nextNumber(Sample $sample): int
    {
        return 1 + (int) $sample->containers()->withTrashed()->max('number');
    }

    /** The whole list. @param  list<array<string, mixed>>  $readings */
    public function saveReadings(User $actor, Sample $sample, array $readings, int $version): Sample
    {
        return $this->change($actor, $sample, $version, function (Project $project, Sample $sample) use ($readings) {
            $this->requireUnsigned($sample);
            [$before, $after] = $this->replaceReadings($sample, $readings);
            if ($before !== $after) {
                $this->touch($sample);
                $this->history->add($sample, 'sample_readings_changed', "Changed the field readings of {$sample->sample_code}", ['readings' => $before], ['readings' => $after]);
            }
        });
    }

    /** A change to a sample at the version the person saw. @param  Closure(Project, Sample): void  $change */
    public function change(User $actor, Sample $sample, int $version, Closure $change): Sample
    {
        return ProjectTransaction::run($actor, $sample->project, 'update', function (Project $project, Sample $sample) use ($actor, $version, $change) {
            $sample->requireVersion($version);
            $change($project, $sample);
            $this->custody->sync($actor, $project, $sample);
            $this->field->ofSample($sample);

            return $sample;
        }, $sample);
    }

    /** Something that belongs to the sample changed: open pages load it again. */
    public function touch(Sample $sample): void
    {
        $sample->version++; // HasVersion sets the next number
        $sample->save();
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  Closure(Sample): void|null  $last  Right before a new sample is saved
     * @return array{array<string, mixed>, array<string, mixed>} What changed, in words
     */
    private function write(User $actor, Project $project, Sample $sample, array $values, ?Closure $last = null, bool $collects = false): array
    {
        $kept = $sample->type_details ?? [];
        $this->requireUnsigned($sample);
        $sample->fill(SampleRules::columns($values));
        $this->fitType($sample, $kept, (bool) ($values['confirm_details'] ?? false));
        if ($sample->isDirty('sampling_visit_id')) {
            $this->requireUnsigned($sample);
            $sample->exists && $this->field->ofVisitId($sample->getOriginal('sampling_visit_id'), $sample->project_id);
        }
        $this->checks->complete($sample);

        $readings = $values['readings'] ?? null;
        $errors = [...$this->checks->errors($sample, $project), ...$this->checks->readingErrors($sample->sample_type, $readings ?? [])];
        $isCollected = $collects || ! $sample->isPlanned();
        $wasCollected = $sample->exists && ! $sample->isPlanned();
        if ($isCollected && ! $wasCollected) {
            $errors += $this->checks->missing($sample, ($values['containers'] ?? []) !== [] || ($sample->exists && $sample->containers()->exists()));
            $sample->entered_at ??= now();
        } elseif ($wasCollected) {
            // An older sample can lack something; what it has cannot be taken away.
            $errors += array_intersect_key($this->checks->missing($sample, true), array_flip(array_map(SampleRules::field(...), array_keys($sample->getDirty()))));
        }
        $errors === [] || throw ValidationException::withMessages($errors);

        $wasCollected && $this->guard($actor, $sample, array_keys(array_intersect_key($sample->getDirty(), array_flip(self::PROTECTED))), $values['reason'] ?? null);
        $sample->holding_ends_at = $this->holding->endsAt($sample);
        $changes = $this->history->changes($sample);
        $last === null || $last($sample);
        $sample->save();

        foreach ($values['containers'] ?? [] as $i => $container) {
            $container = new SampleContainer([...$this->moments($container), 'sample_id' => $sample->id, 'number' => $this->nextNumber($sample)]);
            $this->checkContainer($project, $sample, $container, "containers.{$i}.");
            $container->save();
            $changes[1]["container_{$container->number}"] = str_replace('_', ' ', $container->type);
        }
        if ($readings !== null) {
            [$before, $after] = $this->replaceReadings($sample, $readings);
            $before === $after || [$changes[0]['readings'], $changes[1]['readings']] = [$before, $after];
        }
        // The number of the version also says that a container or reading is new.
        $sample->wasRecentlyCreated || $sample->wasChanged() || array_filter($changes) === [] || $this->touch($sample);
        $this->changes = $changes[1];

        return $changes;
    }

    /** What a signed visit says about its samples stays as it was signed. */
    private function requireUnsigned(Sample $sample): void
    {
        $sample->sampling_visit_id === null || $sample->visit()->first()?->requireUnlocked();
    }

    /** Fields of another type are not kept, and losing them has to be confirmed. @param  array<string, mixed>  $kept */
    private function fitType(Sample $sample, array $kept, bool $confirmed): void
    {
        $type = $sample->sample_type;
        if ($sample->exists && $sample->isDirty('sample_type')) {
            $sample->hasResults() && throw new ApiException('This sample has results, so its type cannot change any more.', 409, errorCode: 'results_exist');
            $lost = array_keys(array_diff_key($kept, $type->fields()));
            $type->isWater() || $sample->getRawOriginal('is_filtered') === null || $lost[] = 'is_filtered';
            $type->isWater() || $sample->readings()->doesntExist() || $lost[] = 'readings';
            if ($lost !== [] && ! $confirmed) {
                throw new HttpResponseException(ApiResponse::error('Some fields do not apply to the new type. They would be removed; the history keeps them.', 409, code: 'details_removed', data: ['fields' => $lost]));
            }
            $type->isWater() || $this->replaceReadings($sample, []);
            in_array($sample->depth_reference, $type->depthReferences(), true) || $sample->isDirty('depth_reference') || $sample->depth_reference = null;
        }
        $details = array_intersect_key($sample->type_details ?? [], $type->fields());
        ($details['purged'] ?? false) || $details = array_diff_key($details, ['purge_minutes' => 0, 'purge_volume_l' => 0]);
        // MySQL keeps the keys of JSON in its own order, which is no change.
        $saved = $sample->exists ? $sample->getOriginal('type_details') : null;
        $sample->type_details = $details === [] ? null : ($details == $saved ? $saved : $details);
    }

    /** What was written down in the field is only changed with a reason, and after results only by a Project Manager. @param  list<string>  $changed */
    private function guard(User $actor, Sample $sample, array $changed, ?string $reason): void
    {
        if ($changed === [] || $sample->isPlanned()) {
            return;
        }
        $results = $sample->measurements()->get();
        if ($results->isNotEmpty() && ! ProjectAccess::for($actor)->manages($sample->project_id)) {
            throw new ApiException('This sample has results, so only a Project Manager can correct its field record.', 403, errorCode: 'results_exist');
        }
        trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['Say why this changes. The old values are kept in the history.']]);
        foreach ($results as $result) {
            $result->forceFill(['needs_review_since' => now(), 'needs_review_reason' => mb_substr("Field record corrected: {$reason}", 0, 500)])->save();
        }
    }

    private function checkContainer(Project $project, Sample $sample, SampleContainer $container, string $prefix): void
    {
        $errors = array_filter([
            'unit' => $container->amount !== null && $container->unit === null ? ['Choose the unit.'] : null,
            'preserved_by' => $container->isDirty('preserved_by') && $container->preserved_by !== null && $project->members()->whereKey($container->preserved_by)->doesntExist() ? ['Choose a member of this project.'] : null,
            'exception_reason' => trim((string) $container->exception_reason) === '' && ($problem = $this->holding->mismatch($sample, $container)) !== null ? ["{$problem} Say why it is different."] : null,
        ]);
        $errors === [] || throw ValidationException::withMessages(collect($errors)->mapWithKeys(fn (array $messages, string $key) => [$prefix.$key => $messages])->all());
    }

    /** @param  list<array<string, mixed>>  $readings  @return array{string, string} The list before and after, in words */
    private function replaceReadings(Sample $sample, array $readings): array
    {
        $errors = $this->checks->readingErrors($sample->sample_type, $readings);
        $errors === [] || throw ValidationException::withMessages($errors);
        $words = fn () => $sample->readings()->get()->map(fn (SampleReading $r) => "{$r->parameter->label()} ".FieldReading::text((float) $r->value, $r->unit).($r->instrument === null ? '' : " ({$r->instrument})"))->sort()->implode(', ');
        $before = $words();
        $sample->readings()->get()->each->delete();
        foreach ($readings as $reading) {
            SampleReading::query()->create([...$this->moments($reading), 'sample_id' => $sample->id]);
        }

        return [$before, $words()];
    }

    /** Moments come with their zone and are kept in UTC. @param  array<string, mixed>  $values  @return array<string, mixed> */
    private function moments(array $values): array
    {
        foreach (['preserved_at', 'measured_at'] as $key) {
            isset($values[$key]) && $values[$key] = Carbon::parse($values[$key])->utc();
        }

        return $values;
    }

    /** A new sample of this project, still empty. */
    public function in(Project $project): Sample
    {
        return (new Sample)->fill(['project_id' => $project->getKey(), 'qc_kind' => QcKind::Normal]);
    }
}
