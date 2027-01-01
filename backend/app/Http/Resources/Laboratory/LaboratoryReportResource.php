<?php

namespace App\Http\Resources\Laboratory;

use App\Models\LaboratoryReport;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A report in a list. The details: LaboratoryReportController::detail(). @mixin LaboratoryReport */
class LaboratoryReportResource extends JsonResource
{
    public const RELATIONS = ['laboratory:id,organization_id,name,timezone,deleted_at', 'project:id,organization_id,name,project_code,deleted_at', 'uploader:id,name', 'creator:id,name', 'decider:id,name', 'replaces:id,organization_id,number', 'replacement:id,organization_id,number,state,replaces_id'];

    public function toArray(Request $request): array
    {
        $access = ProjectAccess::ofRequest($request);

        return [
            ...$this->only(['id', 'number', 'customer', 'authorized_by', 'subcontracted', 'accreditation_statement', 'reason', 'version']), 'laboratory' => $this->laboratory->only(['id', 'name']),
            // Somebody who only works in the laboratory does not learn about the project.
            'project' => $this->project !== null && $access->seesProject($this->project_id) ? $this->project->only(['id', 'name', 'project_code']) : null, 'has_project' => $this->project_id !== null,
            'state' => $this->state->value, 'state_label' => $this->state->label(), 'metal_ids' => $this->metal_ids ?? [], 'method_version_ids' => $this->method_version_ids ?? [],
            'received_on' => $this->received_on?->toDateString(), 'analysed_from' => $this->analysed_from?->toDateString(), 'analysed_until' => $this->analysed_until?->toDateString(), 'issued_on' => $this->issued_on?->toDateString(),
            'file' => $this->file_path === null ? null : ['name' => $this->file_name, 'size' => $this->file_size, 'sha256' => $this->sha256, 'scan_state' => $this->scan_state, 'uploaded_by' => $this->uploader?->name, 'uploaded_at' => $this->uploaded_at?->toIso8601String()],
            'created_by' => $this->creator?->name, 'decided_by' => $this->decider?->name, 'decided_at' => $this->decided_at?->toIso8601String(), 'replaces' => $this->replaces?->only(['id', 'number']),
            // A correction that is not given in yet is known to the laboratory only.
            'replaced_by' => $this->replacement === null || $this->replacement->state->value === 'draft' ? null : $this->replacement->only(['id', 'number']), 'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
