<?php

namespace App\Services\Laboratory;

use App\Enums\ItemResult;
use App\Enums\LaboratoryReportState as State;
use App\Enums\MethodVersionState;
use App\Enums\TransferState;
use App\Exceptions\ApiException;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\LaboratoryMethodVersion;
use App\Models\LaboratoryReport;
use App\Models\LaboratoryReportCheck;
use App\Models\LaboratoryReportItem;
use App\Models\LaboratoryReportMessage;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\SampleTransferItem;
use App\Models\User;
use App\Services\Samples\HoldingTimes;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantFiles;
use Closure;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Reports that a laboratory issued, as documents. Nothing is read out of the PDF, and what
 * does not fit the custody records is a question for a person, never a decision.
 */
class LaboratoryReports
{
    /** Common contents of a report after ISO/IEC 17025:2017. A completeness check by a person, not proof of compliance. */
    public const ITEMS = [
        'title' => 'Title', 'laboratory' => 'Name and address of the laboratory', 'place' => 'Place where the work was done', 'number' => 'Unique number, and a clear end', 'customer' => 'Customer', 'method' => 'Method',
        'samples' => 'Identification and condition of the samples', 'received' => 'Date of receipt', 'analysed' => 'Dates of the analysis', 'issued' => 'Date of issue', 'sampling' => 'Reference to the sampling',
        'only_tested' => 'Statement that the results are only about the tested items', 'results' => 'Results with units', 'changes' => 'Changes from the method', 'authorized' => 'Person who authorized it', 'external' => 'Work done by others',
    ];

    public const ANSWERS = ['present', 'missing', 'not_applicable'];

    /** Containers that the laboratory took; without an answer they are on their way. */
    private const TAKEN = [ItemResult::Accepted, ItemResult::Problem];

    private const FIELDS = ['number', 'customer', 'received_on', 'analysed_from', 'analysed_until', 'issued_on', 'authorized_by', 'subcontracted', 'accreditation_statement', 'metal_ids', 'method_version_ids'];

    public function __construct(private readonly LaboratoryWork $work, private readonly LaboratoryFiles $files, private readonly Accreditations $accreditations, private readonly HoldingTimes $holding) {}

    public static function path(LaboratoryReport $r): string
    {
        return "/dashboard/laboratories/reports/{$r->id}";
    }

    public static function mayReview(User $user, LaboratoryReport $r): bool
    {
        return LaboratoryAccess::for($user)->reviews($r->laboratory_id) || ($r->project_id !== null && ProjectAccess::for($user)->leads($r->project_id));
    }

    /** @param  array<string, mixed>  $values  The fields, container_ids, and project_id of a project the person sees */
    public function create(User $actor, Laboratory $laboratory, array $values, string $key): LaboratoryReport
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values, $key) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();

            return LaboratoryWork::repeated(LaboratoryReport::class, $key) ?? $this->draft($actor, $l, $values, $key);
        });
    }

    /** @param  array<string, mixed>  $values */
    private function draft(User $actor, Laboratory $l, array $values, string $key, ?LaboratoryReport $old = null, ?string $reason = null): LaboratoryReport
    {
        $r = (new LaboratoryReport)->fill([...array_intersect_key($values, array_flip(self::FIELDS)), 'laboratory_id' => $l->id, 'created_by' => $actor->id, 'request_key' => $key, 'replaces_id' => $old?->id, 'reason' => $reason]);
        $items = $this->items($actor, $l, $values['container_ids'] ?? [], $old);
        $r->project_id = $this->project($actor, $items, $values['project_id'] ?? null, $old);
        $this->check($l, $r);
        $r->save();
        $this->put($r, $items);
        $this->work->changed($r, $l->id, null, State::Draft, $reason, $actor);
        $this->work->log('laboratory_report_added', "Started the report {$r->number} of {$l->name}", $r, null, ['number' => $r->number, 'replaces_id' => $old?->id], $reason);
        $this->note($r, 'draft');

        return $r->refresh();
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, LaboratoryReport $report, array $values, int $version): LaboratoryReport
    {
        return $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $values, $version) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            $r->requireVersion($version);
            self::requireDraft($r);
            $r->fill(array_intersect_key($values, array_flip(self::FIELDS)));
            if (array_key_exists('container_ids', $values) || array_key_exists('project_id', $values)) {
                $items = $this->items($actor, $l, $values['container_ids'] ?? $r->items()->pluck('sample_container_id')->all(), $r);
                $r->project_id = $this->project($actor, $items, $values['project_id'] ?? null, $r);
                $this->put($r, $items);
            }
            $this->check($l, $r);
            $this->work->save($r, [], 'laboratory_report_changed', "Changed the report {$r->number}") || $r->forceFill(['version' => $r->version + 1])->save();
            $this->note($r, 'updated');

            return $r;
        });
    }

    private static function requireDraft(LaboratoryReport $r): void
    {
        $r->state === State::Draft || throw new ApiException('This report was received and is not changed any more. A correction is a new report with its own number.', 409, errorCode: 'report_locked');
    }

    private function check(Laboratory $l, LaboratoryReport $r): void
    {
        LaboratoryReport::query()->where('laboratory_id', $l->id)->where('number', $r->number)->whereKeyNot($r->id ?? 0)->doesntExist() || throw ValidationException::withMessages(['number' => ['This laboratory has a report with this number already.']]);
        $ids = array_values(array_unique($r->method_version_ids ?? []));
        LaboratoryMethodVersion::query()->where('laboratory_id', $l->id)->whereIn('state', [MethodVersionState::Approved, MethodVersionState::Replaced])->whereKey($ids)->count() === count($ids) || throw ValidationException::withMessages(['method_version_ids' => ['Choose approved methods of this laboratory.']]);
        $r->analysed_from === null || $r->analysed_until === null || $r->analysed_from->lte($r->analysed_until) || throw ValidationException::withMessages(['analysed_until' => ['The analysis ends before it starts.']]);
        foreach (['received_on', 'analysed_from', 'analysed_until', 'issued_on'] as $day) {
            $r->{$day} === null || $r->{$day}->toDateString() <= $l->today() || throw ValidationException::withMessages([$day => ['This day has not come yet.']]);
        }
    }

    /** @param  Collection<int, array<string, mixed>>  $items */
    private function put(LaboratoryReport $r, Collection $items): void
    {
        $r->items()->get()->each->delete();
        foreach ($items as $item) {
            LaboratoryReportItem::query()->create([...Arr::except($item, 'project_id'), 'laboratory_report_id' => $r->id]);
        }
    }

    /**
     * Containers that came to this laboratory, and others only when the person can see them:
     * they are said to be a question later on.
     *
     * @param  list<int>  $ids
     * @return Collection<int, array{sample_container_id: int, sample_id: int, sample_transfer_id: ?int, project_id: int}>
     */
    private function items(User $actor, Laboratory $l, array $ids, ?LaboratoryReport $has): Collection
    {
        $ids = array_values(array_unique(array_map(intval(...), $ids)));
        $before = $has === null ? [] : $has->items()->pluck('sample_container_id')->all();
        $all = SampleContainer::query()->withTrashed()->whereKey($ids)->with(['sample' => fn ($q) => $q->withTrashed()])->get()->keyBy('id');
        $sent = $this->sentTo($l, $all);
        $seen = SampleContainer::query()->withTrashed()->whereKey($ids)->whereHas('sample', fn ($q) => $q->withTrashed()->visibleTo($actor))->pluck('id')->all();
        foreach ($ids as $id) {
            $all->has($id) && (isset($sent[$id]) || in_array($id, $seen, true) || in_array($id, $before, true)) || throw ValidationException::withMessages(['container_ids' => ['Choose containers that were sent to this laboratory.']]);
        }

        return collect($ids)->map(fn (int $id) => ['sample_container_id' => $id, 'sample_id' => $all[$id]->sample_id, 'sample_transfer_id' => $sent[$id] ?? null, 'project_id' => $all[$id]->sample->project_id])->values();
    }

    /** How each container came here; a part of a container came with the one it was taken from. @param  Collection<int, SampleContainer>  $containers  @return array<int, int> container => transfer */
    private function sentTo(Laboratory $l, Collection $containers): array
    {
        $root = $containers->mapWithKeys(fn (SampleContainer $c) => [$c->id => [$c->id, $c->parent_id]])->all();
        $chain = [];
        foreach ($root as $id => [$own, $parent]) {
            $chain[$id] = [$own];
            while ($parent !== null && count($chain[$id]) < 10) {
                $chain[$id][] = $parent;
                $parent = $containers[$parent]->parent_id ?? SampleContainer::query()->withTrashed()->whereKey($parent)->value('parent_id');
            }
        }
        $transfers = SampleTransferItem::query()->whereIn('sample_container_id', array_merge([], ...$chain))->whereHas('transfer', fn ($q) => $q->where('to_laboratory_id', $l->id)->whereNotIn('state', [TransferState::Draft, TransferState::Cancelled, TransferState::Refused]))
            ->where(fn ($q) => $q->whereNull('result')->orWhereIn('result', self::TAKEN))->orderBy('sample_transfer_id')->pluck('sample_transfer_id', 'sample_container_id');

        return collect($chain)->map(fn (array $ids) => collect($ids)->map(fn (int $id) => $transfers[$id] ?? null)->first(fn ($t) => $t !== null))->filter()->all();
    }

    /** @param  Collection<int, array<string, mixed>>  $items */
    private function project(User $actor, Collection $items, mixed $wanted, ?LaboratoryReport $has): ?int
    {
        $of = $items->pluck('project_id')->unique()->values();
        $of->count() <= 1 || throw ValidationException::withMessages(['container_ids' => ['These samples are from different projects. A report here belongs to one project.']]);
        if ($wanted !== null && $wanted !== $has?->project_id) {
            Project::query()->visibleTo($actor)->whereKey($wanted)->exists() || throw ValidationException::withMessages(['project_id' => ['Choose one of your projects.']]);
        }
        $wanted === null || $of->isEmpty() || $of[0] === (int) $wanted || throw ValidationException::withMessages(['project_id' => ['The samples are from another project.']]);

        return $of[0] ?? ($wanted === null ? null : (int) $wanted);
    }

    /** The file as the laboratory issued it. In a draft it can be exchanged, afterwards never. */
    public function upload(User $actor, LaboratoryReport $report, UploadedFile $file): LaboratoryReport
    {
        LaboratoryAccess::for($actor)->works($report->laboratory_id) || LaboratoryAccess::refuse();
        self::requireDraft($report);
        $new = $this->files->take($file, 'laboratory-reports');
        try {
            [$r, $old] = $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $new) {
                LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
                self::requireDraft($r);
                if ($r->sha256 === $new['sha256']) {
                    return [$r, $new['path']]; // sent twice
                }
                $old = $r->file_path;
                $r->forceFill(['file_path' => $new['path'], 'file_name' => $new['name'], 'file_size' => $new['size'], 'sha256' => $new['sha256'], 'scan_state' => $new['scan'], 'uploaded_by' => $actor->id, 'uploaded_at' => now()])->save();
                $this->work->log('laboratory_report_uploaded', "Uploaded the file of the report {$r->number}", $r, null, ['sha256' => $new['sha256'], 'size' => $new['size']]);
                $this->note($r, 'file');

                return [$r, $old];
            });
        } catch (\Throwable $e) {
            TenantFiles::delete($new['path']);
            throw $e;
        }
        TenantFiles::delete($old);

        return $r;
    }

    public function file(LaboratoryReport $r): StreamedResponse
    {
        $r->file_path !== null || abort(404);
        LaboratoryFiles::unchanged($r->file_path, $r->sha256);
        $this->work->log('laboratory_report_opened', "Opened the file of the report {$r->number}", $r);

        return TenantFiles::download($r->file_path, $r->file_name);
    }

    public function submit(User $actor, LaboratoryReport $report, int $version): LaboratoryReport
    {
        return $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $version) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if ($r->state === State::Received && $r->version === $version + 1) {
                return $r; // pressed twice
            }
            $r->requireVersion($version);
            if ($r->state === State::Draft) {
                $r->file_path !== null || throw ValidationException::withMessages(['file' => ['Add the PDF of the report first.']]);
                $r->project_id !== null || filled($r->customer) || throw ValidationException::withMessages(['customer' => ['Say which project or customer the report is for.']]);
                $r->accreditation = $this->snapshot($r);
            }
            $this->move($r, State::Received, null, $actor);
            if ($r->replaces_id !== null) {
                $old = LaboratoryReport::query()->lockForUpdate()->findOrFail($r->replaces_id);
                $old->reason = "Replaced by {$r->number}: {$r->reason}";
                $this->move($old, State::Replaced, $r->reason, $actor);
            }
            $this->work->tell($this->reviewers($r, $l), 'laboratory_report', "Report {$r->number} waits for a review", "{$l->name} gave in a report.", self::path($r), $actor);

            return $r;
        });
    }

    /** What was true on the days of the analysis. It is written once and stays. @return list<array<string, mixed>> */
    private function snapshot(LaboratoryReport $r): array
    {
        $all = $this->accreditations->of([$r->laboratory_id])->get($r->laboratory_id, collect());
        $days = array_values(array_unique(array_filter([$r->analysed_from?->toDateString(), $r->analysed_until?->toDateString()]))) ?: [null];
        $types = $r->items()->with('container.sample')->get()->map(fn (LaboratoryReportItem $i) => $i->container->sample->sample_type->value)->unique()->values();
        $rows = [];
        foreach (LaboratoryMethodVersion::query()->whereKey($r->method_version_ids ?? [])->with('method')->orderBy('id')->get() as $v) {
            foreach (array_intersect($r->metal_ids ?? [], $v->metal_ids) as $metal) {
                foreach ($types->intersect($v->sample_types) as $type) {
                    // Over several days it has to be accredited on the first and on the last one.
                    $answers = collect($days)->map(fn (?string $day) => $this->accreditations->answer($all, $metal, $type, $v->method, $day));
                    $rows[] = ['heavy_metal_id' => $metal, 'sample_type' => $type, 'method_version_id' => $v->id, 'method' => $v->method->code, 'days' => $days, ...($answers->firstWhere('state', '!=', 'accredited') ?? $answers->first())];
                }
            }
        }

        return $rows;
    }

    public function review(User $actor, LaboratoryReport $report, int $version): LaboratoryReport
    {
        return $this->decide($actor, $report, $version, fn (LaboratoryReport $r) => $this->move($r, State::InReview, null, $actor));
    }

    public function mark(User $actor, LaboratoryReport $report, string $item, string $answer, ?string $note): LaboratoryReport
    {
        return $this->decide($actor, $report, null, function (LaboratoryReport $r) use ($actor, $item, $answer, $note) {
            $r->state === State::InReview || throw new ApiException('Start the review first.', 409, errorCode: 'state_not_allowed');
            $row = LaboratoryReportCheck::query()->firstOrNew(['laboratory_report_id' => $r->id, 'item' => $item]);
            $row->fill(['answer' => $answer, 'note' => $note]);
            if ($row->isDirty()) {
                $row->fill(['user_id' => $actor->id])->save();
                $this->note($r, 'check');
            }
        });
    }

    public function accept(User $actor, LaboratoryReport $report, bool $confirmed, int $version): LaboratoryReport
    {
        return $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $confirmed, $version) {
            self::mayReview($actor, $r) || LaboratoryAccess::refuse('Only the quality people of the laboratory and the managers of the project can accept a report.');
            ! in_array($actor->id, [$r->uploaded_by, $r->created_by], true) || throw new ApiException('Another person has to accept a report that you uploaded.', 403, errorCode: 'own_report');
            if ($r->state === State::Accepted && $r->decided_by === $actor->id) {
                return $r;
            }
            $r->requireVersion($version);
            if ($r->state === State::InReview) {
                LaboratoryFiles::unchanged($r->file_path, $r->sha256);
                $checks = $r->checks()->pluck('answer', 'item');
                $left = array_diff_key(self::ITEMS, $checks->all());
                $left === [] || throw new ApiException('The completeness check is not finished: '.implode(', ', $left).'.', 409, errorCode: 'check_incomplete');
                $open = $checks->filter(fn (string $a) => $a === 'missing')->count() + count($this->findings($r));
                $open === 0 || $confirmed || throw new ApiException("There are {$open} open questions or missing contents. Accept it anyway only when you looked at each of them.", 409, errorCode: 'open_questions');
                $r->forceFill(['decided_by' => $actor->id, 'decided_at' => now(), 'reason' => null]);
            }
            $this->move($r, State::Accepted, null, $actor);
            $this->work->tell(array_filter([$r->creator]), 'laboratory_report', "Report {$r->number} was accepted", $l->name, self::path($r), $actor);

            return $r;
        });
    }

    /** Something has to be explained first. Another question while it is questioned already is added to the others. */
    public function question(User $actor, LaboratoryReport $report, string $text, string $key): LaboratoryReport
    {
        return $this->say($actor, $report, 'question', $text, $key, function (LaboratoryReport $r, Laboratory $l) use ($actor, $text) {
            self::mayReview($actor, $r) || LaboratoryAccess::refuse('Only the quality people of the laboratory and the managers of the project can question a report.');
            if ($r->state !== State::Questioned) {
                $r->forceFill(['decided_by' => $actor->id, 'decided_at' => now(), 'reason' => mb_substr($text, 0, 500)]);
                $this->move($r, State::Questioned, mb_substr($text, 0, 500), $actor);
            }
            $this->work->tell(collect([$r->creator, $r->uploader])->filter()->concat($this->work->managers($l)), 'laboratory_report', "A question about the report {$r->number}", $text, self::path($r), $actor);
        });
    }

    public function answer(User $actor, LaboratoryReport $report, string $text, string $key): LaboratoryReport
    {
        return $this->say($actor, $report, 'answer', $text, $key, function (LaboratoryReport $r, Laboratory $l) use ($actor, $text) {
            LaboratoryAccess::for($actor)->works($l->id) || self::mayReview($actor, $r) || LaboratoryAccess::refuse();
            in_array($r->state, [State::Questioned, State::InReview], true) || throw new ApiException('There is no open question about this report.', 409, errorCode: 'state_not_allowed');
            $asked = User::query()->whereIn('id', $r->messages()->where('kind', 'question')->select('user_id'))->get();
            $this->work->tell($asked, 'laboratory_report', "An answer about the report {$r->number}", $text, self::path($r), $actor);
        });
    }

    /** @param  Closure(LaboratoryReport, Laboratory): void  $do */
    private function say(User $actor, LaboratoryReport $report, string $kind, string $text, string $key, Closure $do): LaboratoryReport
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $kind, $text, $key, $do) {
            if (LaboratoryWork::repeated(LaboratoryReportMessage::class, $key) !== null) {
                return $r;
            }
            $do($r, $l);
            LaboratoryReportMessage::query()->create(['laboratory_report_id' => $r->id, 'kind' => $kind, 'text' => $text, 'user_id' => $actor->id, 'request_key' => $key]);
            $this->work->log("laboratory_report_{$kind}", ($kind === 'question' ? 'Asked about' : 'Answered about')." the report {$r->number}", $r);
            $this->note($r, $kind);

            return $r;
        });
    }

    public function withdraw(User $actor, LaboratoryReport $report, string $reason, int $version): LaboratoryReport
    {
        return $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $reason, $version) {
            LaboratoryAccess::for($actor)->reviews($l->id) || ($r->state === State::Draft && $r->created_by === $actor->id && LaboratoryAccess::for($actor)->works($l->id)) || LaboratoryAccess::refuse('Only managers and quality people of this laboratory can withdraw a report.');
            $r->requireVersion($version);
            // The report it was meant to replace stays as it is, and can get another correction.
            $r->state === State::Draft && $r->replaces_id = null;
            $r->reason = $reason;
            $this->move($r, State::Withdrawn, $reason, $actor);

            return $r;
        });
    }

    /** A correction: a new report with its own number and file. The old one is marked when the new one is given in. */
    public function replace(User $actor, LaboratoryReport $report, string $number, string $reason, string $key): LaboratoryReport
    {
        $key = LaboratoryWork::key($actor, $key);

        return $this->change($report, function (LaboratoryReport $r, Laboratory $l) use ($actor, $number, $reason, $key) {
            LaboratoryAccess::for($actor)->works($l->id) || LaboratoryAccess::refuse();
            if (($before = LaboratoryWork::repeated(LaboratoryReport::class, $key)) !== null) {
                return $before;
            }
            in_array(State::Replaced, $r->state->next(), true) || throw new ApiException('It is '.mb_strtolower($r->state->label()).' and cannot be replaced.', 409, errorCode: 'state_not_allowed');
            $r->replacement()->doesntExist() || throw new ApiException('There is a draft that replaces this report already.', 409, errorCode: 'draft_exists');

            return $this->draft($actor, $l, [...$r->only(['customer', 'received_on', 'analysed_from', 'analysed_until', 'authorized_by', 'subcontracted', 'accreditation_statement', 'metal_ids', 'method_version_ids', 'project_id']), 'number' => $number, 'container_ids' => $r->items()->pluck('sample_container_id')->all()], $key, $r, $reason);
        });
    }

    /**
     * What does not fit the records of the custody, as questions. Worked out each time it is asked.
     *
     * @return list<array{kind: string, text: string, sample_id: ?int}>
     */
    public function findings(LaboratoryReport $r): array
    {
        $l = $r->laboratory()->firstOrFail();
        $items = $r->items()->with(['container' => fn ($q) => $q->withTrashed(), 'container.sample' => fn ($q) => $q->withTrashed(), 'transfer'])->orderBy('id')->get();
        $found = [];
        $ask = function (string $kind, string $text, ?int $sample = null) use (&$found) {
            $found["{$kind}|{$sample}|{$text}"] = ['kind' => $kind, 'text' => $text, 'sample_id' => $sample];
        };
        $items->isEmpty() && $ask('no_samples', 'No sample is linked to this report. Which ones is it about?');
        $first = $r->analysed_from ?? $r->analysed_until;
        $last = $r->analysed_until ?? $r->analysed_from;
        $last === null && $ask('no_date', 'The dates of the analysis are not set.');
        $versions = LaboratoryMethodVersion::query()->whereKey($r->method_version_ids ?? [])->get();
        $metals = HeavyMetal::query()->whereKey($r->metal_ids ?? [])->inOrder()->get();

        foreach ($items as $item) {
            $c = $item->container;
            $s = $c->sample;
            $name = "{$s->sample_code}, container {$c->number}";
            if ($item->transfer === null) {
                $ask('not_sent', "{$name} was not sent to this laboratory. Is it the right sample?", $s->id);
            } elseif (($received = $item->transfer->completed_at) === null) {
                $ask('not_received', "The receipt of {$name} is not finished.", $s->id);
            } else {
                $day = $l->dayOf($received);
                $first !== null && $first->toDateString() < $day && $ask('before_receipt', "{$name} was analysed on {$first->toDateString()}, but received on {$day}.", $s->id);
                $r->received_on !== null && $r->received_on->toDateString() !== $day && $ask('other_receipt', "The report says that {$name} was received on {$r->received_on->toDateString()}; here it is {$day}.", $s->id);
            }
            foreach ($metals as $metal) {
                $ends = $this->holding->endsFor($s, $metal);
                if ($ends === null) {
                    $ask('holding_not_set', "No holding time is set for {$metal->name} in ".str_replace('_', ' ', $s->sample_type->value).', so it cannot be checked.');
                } elseif ($last !== null && $l->dayOf($ends) < $last->toDateString()) {
                    $ask('holding_over', "The holding time of {$s->sample_code} for {$metal->name} ended on {$l->dayOf($ends)}, before {$last->toDateString()}.", $s->id);
                }
                $versions->contains(fn (LaboratoryMethodVersion $v) => in_array($metal->id, $v->metal_ids, true) && in_array($s->sample_type->value, $v->sample_types, true))
                    || $ask('method_not_listed', "No method of this report is for {$metal->name} in ".str_replace('_', ' ', $s->sample_type->value).'.');
            }
        }
        foreach ($this->expected($l, $items) as $sample => $code) {
            $ask('missing', "{$code} was sent in the same transfer and is not in this report.", $sample);
        }
        if ($r->sha256 !== null && ($same = LaboratoryReport::query()->where('sha256', $r->sha256)->where('laboratory_id', $r->laboratory_id)->whereKeyNot($r->id)->where('state', '!=', State::Draft)->value('number')) !== null) {
            $ask('same_file', "The same file is in the report {$same}.");
        }

        return array_values($found);
    }

    /** Samples of the same transfers that the laboratory accepted and the report does not have. @param  Collection<int, LaboratoryReportItem>  $items  @return array<int, string> */
    private function expected(Laboratory $l, Collection $items): array
    {
        $transfers = $items->pluck('sample_transfer_id')->filter()->unique();

        return $transfers->isEmpty() ? [] : SampleTransferItem::query()->whereIn('sample_transfer_id', $transfers)->whereHas('transfer', fn ($q) => $q->where('to_laboratory_id', $l->id))->whereIn('result', self::TAKEN)
            ->with(['container' => fn ($q) => $q->withTrashed(), 'container.sample' => fn ($q) => $q->withTrashed()])->get()->map(fn (SampleTransferItem $i) => $i->container->sample)->unique('id')->whereNotIn('id', $items->pluck('sample_id'))->pluck('sample_code', 'id')->all();
    }

    /** Containers to choose from: what came to this laboratory. @return list<array<string, mixed>> */
    public function choices(User $actor, Laboratory $l): array
    {
        return SampleTransferItem::query()->whereHas('transfer', fn ($q) => $q->where('to_laboratory_id', $l->id)->whereNotIn('state', [TransferState::Draft, TransferState::Cancelled, TransferState::Refused]))->where(fn ($q) => $q->whereNull('result')->orWhereIn('result', self::TAKEN))
            ->with(['transfer:id,organization_id,project_id,number,completed_at', 'container:id,organization_id,sample_id,number', 'container.sample' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'project_id', 'sample_code', 'sample_type'])])->orderByDesc('id')->limit(1000)->get()
            ->filter(fn (SampleTransferItem $i) => $i->container !== null)->map(fn (SampleTransferItem $i) => ['id' => $i->container->id, 'number' => $i->container->number, 'sample_code' => $i->container->sample->sample_code, 'sample_type' => $i->container->sample->sample_type->value, 'transfer' => $i->transfer->number, 'received_on' => $i->transfer->completed_at === null ? null : $l->dayOf($i->transfer->completed_at), 'laboratory_number' => $i->laboratory_number])->unique('id')->values()->all();
    }

    /** @return Collection<int, User> */
    private function reviewers(LaboratoryReport $r, Laboratory $l): Collection
    {
        $quality = $l->openMembers()->where('role', 'quality')->with(['user', 'laboratory'])->get()->filter->isCurrent()->map->user;
        $managers = $r->project_id === null ? collect() : Project::query()->withTrashed()->findOrFail($r->project_id)->managers()->get();

        return $quality->concat($managers)->concat($this->work->managers($l))->filter(fn (User $u) => $u->isActive())->unique('id')->values();
    }

    /** @param  Closure(LaboratoryReport): void  $do */
    private function decide(User $actor, LaboratoryReport $report, ?int $version, Closure $do): LaboratoryReport
    {
        return $this->change($report, function (LaboratoryReport $r) use ($actor, $version, $do) {
            self::mayReview($actor, $r) || LaboratoryAccess::refuse('Only the quality people of the laboratory and the managers of the project can review a report.');
            $version === null || $r->requireVersion($version);
            $do($r);

            return $r;
        });
    }

    private function move(LaboratoryReport $r, State $to, ?string $reason, User $actor): void
    {
        $from = $r->state;
        $this->work->move($r, $r->laboratory_id, 'state', $to, $reason, $actor);
        $this->work->log('laboratory_report_state_changed', "Report {$r->number}: {$from->label()} to {$to->label()}", $r, ['state' => $from->value], ['state' => $to->value], $reason);
        $this->note($r, 'state');
    }

    /** @template T  @param  Closure(LaboratoryReport, Laboratory): T  $do  @return T */
    private function change(LaboratoryReport $report, Closure $do): mixed
    {
        return $this->work->in($report->laboratory_id, fn (Laboratory $l) => $do(LaboratoryReport::query()->lockForUpdate()->with(['creator', 'uploader'])->findOrFail($report->id), $l));
    }

    private function note(LaboratoryReport $r, string $type): void
    {
        $this->work->live->note($r->laboratory_id, 'report', $r->id, $type);
    }

    /** Days from receipt to report, of reports that count. @return array{count: int, median: ?float} */
    public function median(Laboratory $l, int $enough): array
    {
        $days = LaboratoryReport::query()->where('laboratory_id', $l->id)->whereIn('state', [...State::TO_REVIEW, State::Accepted])->whereNotNull('received_on')->whereNotNull('issued_on')->get(['id', 'organization_id', 'received_on', 'issued_on'])
            ->filter(fn (LaboratoryReport $r) => $r->received_on->lte($r->issued_on))->map(fn (LaboratoryReport $r) => (int) Carbon::parse($r->received_on->toDateString())->diffInDays(Carbon::parse($r->issued_on->toDateString())));

        return ['count' => $days->count(), 'median' => $days->count() < $enough ? null : (float) $days->median()];
    }
}
