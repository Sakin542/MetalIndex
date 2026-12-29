<?php

namespace App\Http\Resources\Samples;

use App\Enums\LaboratoryStatus;
use App\Models\Sample;
use App\Policies\RecordPolicy;
use App\Services\Samples\HoldingTimes;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A sample in a list. Load it with SampleResource::load(). @mixin Sample */
class SampleResource extends JsonResource
{
    /** Everything toArray() needs, so that a list takes the same number of queries whatever its length. @param  Builder<Sample>  $query */
    public static function load(Builder $query): Builder
    {
        return $query->with([
            'project:id,organization_id,name,project_code', 'samplingSite' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'site_code', 'site_name']), 'collector:id,name',
            'visit:id,organization_id,sampling_plan_id,start_date,end_date', 'visit.team',
        ])->withCount(['containers', 'photos']);
    }

    public function toArray(Request $request): array
    {
        $access = ProjectAccess::ofRequest($request);
        // One for all rows of the answer: it remembers the rules.
        $request->attributes->has(HoldingTimes::class) || $request->attributes->set(HoldingTimes::class, app(HoldingTimes::class));

        return [
            'id' => $this->id, 'sample_code' => $this->sample_code, 'field_code' => $this->field_code, 'version' => $this->version,
            'project' => $this->project->only(['id', 'name', 'project_code']), 'sampling_site' => $this->samplingSite?->only(['id', 'site_code', 'site_name']),
            'sampling_visit' => $this->visit === null ? null : ['id' => $this->visit->id, 'start_date' => $this->visit->start_date->toDateString(), 'end_date' => $this->visit->end_date->toDateString()],
            'sample_type' => $this->sample_type->value, 'status' => $this->status->value, 'laboratory_status' => LaboratoryStatus::of($this->status)?->value, 'qc_kind' => $this->qc_kind->value, 'collection_kind' => $this->collection_kind,
            'planned_date' => $this->planned_date?->toDateString(), 'planned_time' => self::clock($this->planned_time),
            'collection_date' => $this->collection_date?->toDateString(), 'collection_time' => self::clock($this->collection_time), 'collected_timezone' => $this->collected_timezone,
            'collected_at' => $this->collected_at?->toIso8601String(), 'collector' => $this->collector?->only(['id', 'name']),
            'depth_top' => self::number($this->sample_depth), 'depth_bottom' => self::number($this->depth_bottom), 'depth_unit' => $this->depth_unit, 'depth_reference' => $this->depth_reference?->value,
            'depth_top_m' => self::number($this->depth_top_m), 'depth_bottom_m' => self::number($this->depth_bottom_m), 'is_filtered' => $this->is_filtered,
            'holding_ends_at' => $this->holding_ends_at?->toIso8601String(), 'holding_not_set' => $request->attributes->get(HoldingTimes::class)->notSetFor($this->resource), 'containers_count' => $this->containers_count, 'photos_count' => $this->photos_count,
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'can' => ['update' => app(RecordPolicy::class)->abilities($access, $this->resource)['update']],
        ];
    }

    protected static function clock(?string $time): ?string
    {
        return $time === null ? null : substr($time, 0, 5);
    }

    protected static function number(mixed $value): ?float
    {
        return $value === null ? null : (float) $value;
    }
}
