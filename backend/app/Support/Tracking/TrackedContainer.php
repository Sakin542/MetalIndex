<?php

namespace App\Support\Tracking;

use App\Enums\LaboratoryStatus;
use App\Enums\SampleStatus;
use App\Models\LabelBatch;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\TrackingCode;
use App\Policies\RecordPolicy;
use App\Services\Custody\CustodyAccess;
use App\Services\Samples\HoldingTimes;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;

/** A container as every tracking page shows it: what it is, who has it and where it was last. */
final class TrackedContainer
{
    /** Statuses in which nobody waits for the next custody event any more. */
    public const ENDED = [SampleStatus::Completed, SampleStatus::Rejected, SampleStatus::Lost, SampleStatus::Cancelled, SampleStatus::Disposed];

    public function __construct(private readonly RecordPolicy $policy, private readonly HoldingTimes $holding) {}

    private function access(): ProjectAccess
    {
        return ProjectAccess::ofRequest(request());
    }

    /** Everything row() needs. @param  Builder<SampleContainer>  $query  @return Builder<SampleContainer> */
    public static function load(Builder $query): Builder
    {
        return $query->with([
            'holder:id,name', 'place:id,organization_id,path,code,responsible_id', 'laboratory:id,organization_id,name', 'openTransfer:id,organization_id,number,type,state', 'code:id,organization_id,active_container_id,prints', 'sample' => fn ($q) => $q->withTrashed(), 'sample.project:id,organization_id,name,project_code,status',
            'sample.samplingSite' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'site_code', 'site_name']),
        ]);
    }

    /** @return array<string, mixed> */
    public function row(SampleContainer $c): array
    {
        $s = $c->sample;
        // A laboratory gets a sample without the other data of its project.
        $inProject = $this->access()->seesProject($s->project_id);

        return [
            'id' => $c->id, 'number' => $c->number, 'type' => $c->type, 'removed' => $c->trashed(),
            'preservation' => ['method' => $c->preservation_method, 'chemical' => $c->preservation_chemical, 'temperature' => $c->storage_temperature === null ? null : (float) $c->storage_temperature],
            'holder' => $c->holder?->only(['id', 'name']), 'last_location' => $c->last_location, 'last_condition' => $c->last_condition?->value,
            'last_event_at' => $c->last_event_at?->toIso8601String(), 'last_event_id' => $c->last_event_id, 'prints' => $c->code?->prints ?? 0,
            'custody_state' => $c->custody_state?->value, 'place' => $c->place?->only(['id', 'path', 'code']), 'outside_holder' => $c->outside_holder, 'laboratory' => $c->laboratory?->only(['id', 'name']),
            'transfer' => $c->openTransfer === null ? null : ['id' => $c->openTransfer->id, 'number' => $c->openTransfer->number, 'state' => $c->openTransfer->state->value], 'on_hold' => $c->on_hold, 'hold_reason' => $c->hold_reason,
            'parent_id' => $c->parent_id, 'sub_kind' => $c->sub_kind, 'amount' => $c->amount === null ? null : (float) $c->amount, 'amount_left' => $c->left() === null ? null : (float) $c->left(), 'unit' => $c->unit,
            'sample' => [
                'id' => $s->id, 'sample_code' => $s->sample_code, 'field_code' => $s->field_code, 'sample_type' => $s->sample_type->value, 'status' => $s->status->value,
                'laboratory_status' => LaboratoryStatus::of($s->status)?->value, 'ended' => in_array($s->status, self::ENDED, true),
                'collection_date' => $s->collection_date?->toDateString(), 'collection_time' => $s->collection_time === null ? null : substr($s->collection_time, 0, 5), 'collected_timezone' => $s->collected_timezone,
                'planned_date' => $s->planned_date?->toDateString(),
                'depth_top' => $s->sample_depth === null ? null : (float) $s->sample_depth, 'depth_bottom' => $s->depth_bottom === null ? null : (float) $s->depth_bottom, 'depth_unit' => $s->depth_unit, 'depth_reference' => $s->depth_reference?->value,
                'holding_ends_at' => in_array($s->status, SampleStatus::HOLDING, true) ? $s->holding_ends_at?->toIso8601String() : null, 'holding_not_set' => $this->holding->notSetFor($s), 'version' => $s->version,
            ],
            'project' => $inProject ? $s->project->only(['id', 'name', 'project_code']) : null, 'sampling_site' => $inProject ? $s->samplingSite?->only(['id', 'site_code', 'site_name']) : null,
        ];
    }

    /** @return array{custody: bool, print: bool, link: bool, replace: bool, export: bool} */
    public function can(SampleContainer $c): array
    {
        $project = $c->sample->project_id;
        $here = ! $c->trashed() && ! $c->sample->trashed();
        $code = (new TrackingCode)->fill(['project_id' => $project]);
        $print = $this->policy->mayCreate($this->access(), (new LabelBatch)->fill(['project_id' => $project]));
        $link = $this->policy->mayCreate($this->access(), $code);

        return [
            'custody' => $here && CustodyAccess::of($this->access())->handles($c),
            // Laboratory Analysts print a label again, and never the first one.
            'print' => $here && $print && ($link || ($c->code?->prints ?? 0) > 0), 'link' => $here && $link,
            'replace' => $here && $link && RecordPolicy::managesCodes($this->access(), $project), 'export' => RecordPolicy::managesCodes($this->access(), $project),
        ];
    }
}
