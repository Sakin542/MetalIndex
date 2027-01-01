<?php

namespace App\Http\Resources\Samples;

use App\Enums\LaboratoryStatus;
use App\Enums\QcKind;
use App\Enums\SampleStatus;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SampleReading;
use App\Models\SampleStatusChange;
use App\Models\User;
use App\Services\Samples\HoldingTimes;
use App\Services\Samples\SampleStatuses;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/** The whole field record of one sample. @mixin Sample */
class SampleDetailResource extends SampleResource
{
    public static function load(Builder $query): Builder
    {
        return parent::load($query)->with(['containers.preserver:id,name', 'containers.holder:id,name', 'containers.code:id,organization_id,active_container_id,prints', 'readings', 'statusChanges.user:id,name']);
    }

    public function toArray(Request $request): array
    {
        $access = ProjectAccess::ofRequest($request);
        $row = parent::toArray($request);
        $manages = $access->manages($this->project_id);
        $hasResults = $this->resource->hasResults();
        $before = app(SampleStatuses::class)->before($this->resource);
        $team = User::query()->whereKey($this->team_member_ids ?? [])->orderBy('name')->get(['id', 'name']);

        return [
            ...$row,
            'composite_count' => $this->composite_count, 'composite_parts' => $this->composite_parts ?? [], 'collection_method' => $this->collection_method,
            'time_unknown_reason' => $this->time_unknown_reason, 'entered_at' => $this->entered_at?->toIso8601String(), 'received_at_lab_at' => $this->received_at_lab_at?->toIso8601String(),
            'weather' => $this->weather, 'team' => $team->map->only(['id', 'name'])->all(), 'details' => (object) ($this->type_details ?? []),
            'filtered_where' => $this->filtered_where, 'filter_pore_um' => self::number($this->filter_pore_um),
            'latitude' => self::number($this->latitude), 'longitude' => self::number($this->longitude), 'gps_accuracy' => self::number($this->gps_accuracy), 'site_distance_m' => $this->site_distance_m,
            // Personal notes are for the people who work in the project.
            ...($access->seesInternal($this->project_id) ? ['notes' => $this->sample_description] : []),
            'containers' => $this->containers->map(self::container(...))->all(),
            'readings' => $this->readings->map(fn (SampleReading $r) => ['parameter' => $r->parameter->value, 'value' => (float) $r->value, 'unit' => $r->unit, 'instrument' => $r->instrument, 'measured_at' => $r->measured_at?->toIso8601String()])->all(),
            'status_changes' => $this->statusChanges->map(fn (SampleStatusChange $c) => [
                'id' => $c->id, 'from' => $c->from_status?->value, 'to' => $c->to_status->value, 'reason' => $c->reason, 'by' => $c->user?->name, 'at' => $c->created_at->toIso8601String(),
            ])->all(),
            'holding' => in_array($this->status, SampleStatus::HOLDING, true) && ! $this->qc_kind->isBlank() ? app(HoldingTimes::class)->of($this->resource) : [],
            'related' => $this->related($request->user()), 'profile' => $this->profile($request->user()),
            'has_results' => $hasResults,
            'can' => [
                ...$row['can'],
                'delete' => $this->resource->isPlanned() && $manages && $row['can']['update'] && ! $hasResults && $this->containers_count === 0 && $this->photos_count === 0,
                // After results the field record is corrected by a Project Manager only.
                'correct' => $row['can']['update'] && (! $hasResults || $manages),
                'next' => $row['can']['update'] ? array_values(array_map(fn (SampleStatus $s) => $s->value, array_filter($this->status->next(), fn (SampleStatus $s) => in_array($s, SampleStatus::BY_HAND, true)))) : [],
                'back' => $row['can']['update'] && $manages && in_array($before, SampleStatus::BY_HAND, true) ? $before->value : null,
            ],
        ];
    }

    /** For the people of a laboratory who are not in the project. Its containers are in samples/{sample}/custody. @return array<string, mixed> */
    public static function forLaboratory(Sample $s): array
    {
        return [
            'id' => $s->id, 'sample_code' => $s->sample_code, 'version' => $s->version, 'project' => null, 'sampling_site' => null, 'sample_type' => $s->sample_type->value, 'status' => $s->status->value,
            'laboratory_status' => LaboratoryStatus::of($s->status)?->value, 'collected_at' => $s->collected_at?->toIso8601String(), 'entered_at' => $s->entered_at?->toIso8601String(),
            'can' => ['update' => false, 'correct' => false, 'delete' => false, 'next' => [], 'back' => null],
        ];
    }

    /** @return array<string, mixed> */
    public static function container(SampleContainer $c): array
    {
        return [
            ...$c->only(['id', 'number', 'type', 'unit', 'purpose', 'condition', 'storage_place', 'preservation_method', 'preservation_chemical', 'preservation_amount', 'exception_reason']),
            'amount' => self::number($c->amount), 'preservation_ph' => self::number($c->preservation_ph), 'storage_temperature' => self::number($c->storage_temperature),
            'preserved_at' => $c->preserved_at?->toIso8601String(), 'preserved_by' => $c->preserved_by, 'preserver' => $c->preserver?->name,
            'holder' => $c->holder?->only(['id', 'name']), 'last_location' => $c->last_location, 'last_condition' => $c->last_condition?->value, 'last_event_at' => $c->last_event_at?->toIso8601String(), 'prints' => $c->code?->prints ?? 0,
        ];
    }

    /** Its original, its duplicates and the other quality control samples of the visit. @return list<array<string, mixed>> */
    private function related(User $user): array
    {
        return Sample::query()->visibleTo($user)->whereKeyNot($this->id)->where(fn (Builder $q) => $q
            ->where('original_sample_id', $this->id)->when($this->original_sample_id, fn (Builder $q, int $id) => $q->orWhere('samples.id', $id))
            ->when($this->sampling_visit_id, fn (Builder $q, int $visit) => $q->orWhere(fn (Builder $q) => $q->where('sampling_visit_id', $visit)->whereNotIn('qc_kind', [QcKind::Normal, QcKind::FieldDuplicate]))))
            ->orderBy('id')->limit(30)->get(['id', 'organization_id', 'project_id', 'sample_code', 'qc_kind', 'status', 'original_sample_id'])
            ->map(fn (Sample $s) => ['id' => $s->id, 'sample_code' => $s->sample_code, 'qc_kind' => $s->qc_kind->value, 'status' => $s->status->value, 'relation' => match (true) {
                $s->id === $this->original_sample_id => 'original', $s->original_sample_id === $this->id => 'duplicate', default => 'visit',
            }])->all();
    }

    /** The samples of the same place, type and day at other depths, from top to bottom. @return list<array<string, mixed>> */
    private function profile(User $user): array
    {
        if ($this->collection_date === null || $this->depth_top_m === null || $this->qc_kind !== QcKind::Normal) {
            return [];
        }
        $same = Sample::query()->visibleTo($user)->environmental()->where('sampling_site_id', $this->sampling_site_id)->where('sample_type', $this->sample_type)
            ->whereBetween('collection_date', [$this->collection_date->toDateString(), $this->collection_date->toDateString().' 23:59:59'])->whereNotNull('depth_top_m')->orderBy('depth_top_m')->orderBy('id')->limit(50)
            ->get(['id', 'organization_id', 'project_id', 'sample_code', 'collection_time', 'depth_top_m', 'depth_bottom_m', 'depth_reference']);

        return $same->count() < 2 ? [] : $same->map(fn (Sample $s) => [
            'id' => $s->id, 'sample_code' => $s->sample_code, 'collection_time' => self::clock($s->collection_time), 'depth_reference' => $s->depth_reference?->value,
            'depth_top_m' => self::number($s->depth_top_m), 'depth_bottom_m' => self::number($s->depth_bottom_m),
        ])->all();
    }
}
