<?php

namespace App\Services\Tracking;

use App\Enums\CustodyEventType as Type;
use App\Models\ActivityLog;
use App\Models\Attachment;
use App\Models\CustodyEvent;
use App\Models\FieldSignature;
use App\Models\Sample;
use App\Models\SampleStatusChange;
use App\Models\SampleTransfer;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\ContainerFilter;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * What happened to one sample, newest first. It is read from the records that exist already
 * (the sample, its status history, codes, label PDFs, custody events and the activity log);
 * there is no second history that could say something else.
 */
class Timeline
{
    public const KINDS = ['created', 'collected', 'status', 'label', 'custody', 'correction', 'transfer', 'change', 'photo'];

    /** Only these actions of the activity log: everything else is in a table of its own. */
    private const LOGGED = [
        'sample_updated' => 'change', 'sample_container_added' => 'change', 'sample_container_changed' => 'change', 'sample_container_removed' => 'change', 'sample_readings_changed' => 'change',
        'sample_photo_added' => 'photo', 'sample_photo_removed' => 'photo',
    ];

    public function __construct(private readonly OrganizationSettingsService $settings) {}

    public function timezone(Sample $sample): string
    {
        return $sample->collected_timezone ?? $this->settings->all(TenantContext::current()->organization())['timezone'];
    }

    /** Entries after which a container may stay without a new one: nobody carries it. */
    private const RESTS = [Type::Stored, Type::Received, Type::Rejected, Type::AnalysisReturned, Type::UsedUp, Type::Disposed];

    /** @param  list<string>|null  $kinds  @param  bool  $internal  Notes of the custody are only for people who work with the samples  @param  bool  $custodyOnly  For a laboratory: nothing else about the sample  @return Collection<int, array<string, mixed>> */
    public function of(Sample $sample, ?array $kinds = null, ?int $container = null, bool $internal = true, bool $custodyOnly = false): Collection
    {
        $containers = $sample->containers()->withTrashed()->get();
        $numbers = $containers->pluck('number', 'id');

        return collect($custodyOnly ? $this->ofCustody($sample, $internal) : [...$this->ofSample($sample), ...$this->ofCodes($numbers), ...$this->ofCustody($sample, $internal), ...$this->ofLog($sample, $numbers->flip())])
            // At the same second: in the order in which things usually happen.
            ->map(fn (array $e) => [...$e, 'container' => $e['container_id'] === null ? null : ($numbers[$e['container_id']] ?? null)])
            ->filter(fn (array $e) => ($kinds === null || in_array($e['kind'], $kinds, true)) && ($container === null || $e['container_id'] === $container))
            ->sort(fn (array $a, array $b) => [$b['at'], array_search($b['kind'], self::KINDS, true), $b['id']] <=> [$a['at'], array_search($a['kind'], self::KINDS, true), $a['id']])
            ->values();
    }

    /** @param  array<string, mixed>  $more  @return array<string, mixed> */
    private static function entry(string $kind, string $source, int $id, Carbon $at, string $title, ?string $person, ?int $container = null, ?string $note = null, ?string $details = null, array $more = []): array
    {
        return ['key' => "{$source}-{$id}", 'kind' => $kind, 'id' => $id, 'at' => $at->copy()->utc()->toIso8601String(), 'title' => $title, 'person' => $person, 'container_id' => $container, 'note' => $note, 'details' => $details, ...$more];
    }

    /** @return list<array<string, mixed>> */
    private function ofSample(Sample $sample): array
    {
        $entries = [self::entry('created', 'sample', $sample->id, $sample->created_at, 'Sample registered', User::query()->whereKey($sample->created_by)->value('name'))];
        if (! $sample->isPlanned() && $sample->collection_date !== null) {
            $at = $sample->collected_at ?? Carbon::parse($sample->collection_date->toDateString(), $this->timezone($sample));
            $entries[] = self::entry('collected', 'collected', $sample->id, $at, 'Collected', $sample->collector()->value('name'), details: $sample->collected_at === null ? 'The time is not known' : null, more: ['time_unknown' => $sample->collected_at === null]);
        }
        foreach ($sample->statusChanges()->with('user:id,name')->get() as $c) {
            /** @var SampleStatusChange $c */
            $entries[] = self::entry('status', 'status', $c->id, $c->created_at, $c->from_status === null ? "Status: {$c->to_status->label()}" : "Status: {$c->from_status->label()} to {$c->to_status->label()}", $c->user?->name, note: $c->reason);
        }
        foreach ($sample->transfers()->with(['sender:id,name', 'receiver:id,name'])->get() as $t) {
            /** @var SampleTransfer $t */
            $entries[] = self::entry('transfer', 'transfer', $t->id, $t->transfer_date, 'Transfer: '.$t->from_location.' to '.$t->to_location, $t->sender?->name, note: $t->remarks, details: $t->receiver === null ? null : "Received by {$t->receiver->name}");
        }

        return $entries;
    }

    /** @param  Collection<int, int>  $numbers  @return list<array<string, mixed>> */
    private function ofCodes(Collection $numbers): array
    {
        $entries = [];
        $codes = TrackingCode::query()->whereIn('sample_container_id', $numbers->keys())->with(['creator:id,name', 'linker:id,name', 'replacer:id,name', 'batches' => fn ($q) => $q->where('label_batches.status', 'completed'), 'batches.creator:id,name'])->orderBy('id')->get();
        foreach ($codes as $code) {
            $entries[] = $code->linked_at === null
                ? self::entry('label', 'code', $code->id, $code->created_at, "Tracking code {$code->code} created", $code->creator?->name, $code->sample_container_id)
                : self::entry('label', 'link', $code->id, $code->linked_at, "Pre-printed label {$code->code} linked", $code->linker?->name, $code->sample_container_id);
            $code->replaced_at === null || $entries[] = self::entry('label', 'replaced', $code->id, $code->replaced_at, "Tracking code {$code->code} replaced", $code->replacer?->name, $code->sample_container_id, $code->replace_reason);
            foreach ($code->batches as $batch) {
                $entries[] = ['key' => "label-{$batch->id}-{$code->id}"] + self::entry('label', 'label', $batch->id, $batch->updated_at, $batch->reprint_of_id === null ? 'Label PDF created' : 'Label PDF created again', $batch->creator->name, $code->sample_container_id);
            }
        }

        return $entries;
    }

    /** @return list<array<string, mixed>> */
    private function ofCustody(Sample $sample, bool $internal): array
    {
        $events = CustodyEvent::query()->where('sample_id', $sample->id)->with(TrackingBoard::EVENT)->orderBy('id')->get();
        $signatures = FieldSignature::query()->whereIn('sample_transfer_id', $events->pluck('sample_transfer_id')->filter()->unique())->get(['id', 'organization_id', 'sample_transfer_id', 'role', 'printed_name', 'signed_at'])->groupBy('sample_transfer_id');
        $corrections = $events->whereNotNull('corrects_id')->keyBy('corrects_id');
        $limit = 3600 * ContainerFilter::gapHours();
        $entries = $last = [];
        foreach ($events as $e) {
            $isFix = $e->corrects_id !== null;
            $fix = $corrections[$e->id] ?? null;
            $gap = $isFix || ! isset($last[$e->sample_container_id]) ? null : (int) $last[$e->sample_container_id]->diffInSeconds($e->occurred_at, true);
            if (! $isFix && ! $e->is_late && ! $fix?->did_not_happen) {
                $last[$e->sample_container_id] = $e->storage_place_id !== null || $e->laboratory_id !== null || in_array($e->type, self::RESTS, true) ? null : $e->occurred_at;
            }
            $details = array_filter([
                $e->location, $e->condition === null ? null : "Condition: {$e->condition->label()}", $e->temperature === null ? null : (float) $e->temperature.' °C',
                ...self::handover($e), $e->seal_number === null ? null : "Seal {$e->seal_number}", $e->transfer?->number, $e->is_late ? 'Reached the server '.$e->created_at->copy()->setTimezone($this->timezone($sample))->format('Y-m-d H:i') : null, $e->source === 'existing' ? 'Created from existing record' : null,
                $e->device_at === null ? null : "Clock of the device: {$e->device_at->copy()->setTimezone($this->timezone($sample))->format('Y-m-d H:i')}",
            ]);
            $title = $isFix ? 'Correction: '.($e->did_not_happen ? "\"{$e->type->label()}\" did not happen" : $e->type->label()) : $e->type->label();
            $entries[] = self::entry($isFix ? 'correction' : 'custody', 'custody', $e->id, $e->occurred_at, $title, $e->user->name, $e->sample_container_id, $internal ? $e->note : null, $details === [] ? null : implode(', ', $details), [
                'event' => TrackingBoard::event($e, $internal), 'signatures' => self::signed($e, $signatures[$e->sample_transfer_id] ?? null), 'corrects' => $isFix ? "custody-{$e->corrects_id}" : null, 'corrected_by' => $fix === null ? null : "custody-{$fix->id}", 'gap_seconds' => $gap !== null && $gap > $limit ? $gap : null,
            ]);
        }

        return $entries;
    }

    /** @return list<?string> */
    private static function handover(CustodyEvent $e): array
    {
        $from = $e->previousHolder?->name ?? $e->fromPlace?->path ?? $e->from_outside;
        $to = $e->toUser?->name ?? $e->place?->path ?? ($e->outside_holder === null ? null : "{$e->outside_holder} (not verified by login)");

        return [$from === null || $from === $to ? null : "From {$from}", $to === null || $from === $to ? null : "To {$to}"];
    }

    /** The sender signs when it is sent, the receiver when it is accepted or received. @param  Collection<int, FieldSignature>|null  $all  @return list<array<string, mixed>> */
    private static function signed(CustodyEvent $e, ?Collection $all): array
    {
        $role = match ($e->type) {
            Type::Sent => 'sender', Type::Accepted, Type::Received, Type::Rejected => 'receiver', default => null
        };

        return $all === null || $role === null ? [] : $all->where('role', $role)->map(fn (FieldSignature $s) => ['id' => $s->id, 'role' => $s->role, 'printed_name' => $s->printed_name, 'signed_at' => $s->signed_at->toIso8601String()])->values()->all();
    }

    /** @param  Collection<int, int>  $ids  Number of a container => its ID  @return list<array<string, mixed>> */
    private function ofLog(Sample $sample, Collection $ids): array
    {
        $rows = ActivityLog::query()->with('user:id,name')->where('subject_type', $sample->getMorphClass())->where('subject_id', $sample->id)->whereIn('action', array_keys(self::LOGGED))->orderBy('id')->get();
        // Pictures that are still there can be opened.
        $photos = $sample->photos()->get(['id', 'organization_id', 'created_at', 'thumbnail_path', 'attachable_id', 'attachable_type'])->groupBy(fn (Attachment $p) => $p->created_at->timestamp);

        return $rows->map(fn (ActivityLog $row) => self::entry(self::LOGGED[$row->action], 'log', $row->id, $row->created_at, $row->description, $row->user?->name,
            str_starts_with($row->action, 'sample_container_') && preg_match('/container (\d+) of/', $row->description, $m) === 1 ? ($ids[(int) $m[1]] ?? null) : null,
            $row->reason ?? $row->new_values['caption'] ?? null, more: $row->action === 'sample_photo_added' ? ['photo_id' => ($photos[$row->created_at->timestamp] ?? collect())->first()?->id] : []))->all();
    }
}
