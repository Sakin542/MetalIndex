<?php

namespace App\Http\Resources\Spatial;

use App\Models\SpatialAnalysis;
use App\Models\SpatialAnalysisVersion;
use App\Policies\RecordPolicy;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** An analysis as a row of a list; detail() adds what its page and the form need. @mixin SpatialAnalysis */
class SpatialAnalysisResource extends JsonResource
{
    public const WITH = ['project:id,name,project_code,status', 'creator:id,name', 'heavyMetal:id,symbol,name', 'pollutionIndex:id,code,name', 'currentVersion:id,organization_id,spatial_analysis_id,number,sites_count,results_count'];

    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id, 'name' => $this->name, 'kind' => $this->kind->value, 'project' => $this->project->only(['id', 'name', 'project_code']), 'environment' => $this->environment->value,
            'subject' => $this->heavyMetal?->symbol ?? $this->pollutionIndex?->code, 'subject_name' => $this->heavyMetal?->name ?? $this->pollutionIndex?->name,
            ...$this->progressRow(), 'is_preliminary' => $this->is_preliminary, 'is_shared' => $this->is_shared, 'archived_at' => $this->archived_at?->toIso8601String(),
            'created_by' => $this->creator?->name, 'created_at' => $this->created_at?->toIso8601String(), 'version' => $this->version, 'can' => $this->abilities(ProjectAccess::ofRequest($request)),
        ];
    }

    /** What changes while it is calculated. @return array<string, mixed> */
    public static function status(SpatialAnalysis $analysis): array
    {
        return ['id' => $analysis->id, ...(new self($analysis))->progressRow(), 'version' => $analysis->version];
    }

    /** @return array<string, mixed> */
    private function progressRow(): array
    {
        return [
            'mode' => $this->mode, 'state' => $this->state(), 'status' => $this->status, 'progress' => $this->progress, 'message' => $this->message, 'reasons' => $this->reasons,
            'result_version' => $this->currentVersion?->number, 'sites_count' => $this->currentVersion?->sites_count, 'results_count' => $this->currentVersion?->results_count, 'calculated_at' => $this->calculated_at?->toIso8601String(),
        ];
    }

    /** @return array<string, mixed> */
    public static function detail(Request $request, SpatialAnalysis $analysis): array
    {
        $analysis = SpatialAnalysis::query()->with([...self::WITH, 'source:id,organization_id,name'])->findOrFail($analysis->getKey());

        return [...(new self($analysis))->resolve($request), 'filters' => $analysis->filters, 'settings' => (object) $analysis->settings, 'seed' => $analysis->seed, 'source' => $analysis->source?->only(['id', 'name'])];
    }

    /** Without the large columns when they were not read. @return array<string, mixed> */
    public static function result(SpatialAnalysisVersion $version, bool $full = false): array
    {
        return [
            'number' => $version->number, 'reason' => $version->reason, 'created_at' => $version->created_at?->toIso8601String(), 'created_by' => $version->creator?->name, 'sites_count' => $version->sites_count, 'results_count' => $version->results_count,
            'duration_ms' => $version->duration_ms, 'is_kept' => $version->is_kept, 'is_preliminary' => $version->isPreliminary(),
            ...($full ? ['filters' => $version->filters, 'settings' => (object) $version->settings, 'seed' => $version->seed, 'software' => $version->software, 'data' => $version->data, 'inputs' => $version->inputs, 'result' => $version->result] : []),
        ];
    }

    /** @return array<string, bool> */
    private function abilities(ProjectAccess $access): array
    {
        $policy = app(RecordPolicy::class);
        ['update' => $update, 'delete' => $manage] = $policy->abilities($access, $this->resource);
        $live = ! $this->isSnapshot() && $this->archived_at === null;

        return [
            'update' => $update && $live, 'run' => $update && $live && ! $this->isOpen(), 'cancel' => $update && $this->isOpen(), 'share' => $manage && ! $this->is_preliminary && $this->archived_at === null, 'archive' => $manage,
            'snapshot' => $live && $this->current_version_id !== null && $policy->snapshotVisible($access, $this->resource)->allowed(), 'export' => $access->may('gis.export') && $this->current_version_id !== null,
        ];
    }
}
