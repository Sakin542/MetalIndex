<?php

namespace App\Http\Resources\Project;

use App\Models\Project;
use App\Policies\RecordPolicy;
use App\Support\Projects\ProjectAccess;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** A project in a list. Load it with ProjectResource::load(). @mixin Project */
class ProjectResource extends JsonResource
{
    /** Relations and counts the resource needs, so a list asks the database only once. */
    public static function load($query)
    {
        return $query->with(['manager:id,name', 'managers:id,name'])->withCount(self::counts());
    }

    /** @return array<int|string, mixed> */
    private static function counts(): array
    {
        return ['members', 'objectives', 'objectives as objectives_achieved_count' => fn ($q) => $q->where('status', 'achieved'), 'objectives as objectives_dropped_count' => fn ($q) => $q->where('status', 'dropped')];
    }

    public function toArray(Request $request): array
    {
        $counted = $this->objectives_count - $this->objectives_dropped_count;

        return [
            'id' => $this->id, 'name' => $this->name, 'project_code' => $this->project_code, 'summary' => $this->summary, 'description' => $this->description,
            'research_type' => $this->research_type?->value, 'environments' => $this->environments ?? [], 'target_metals' => $this->target_metals ?? [], 'keywords' => $this->keywords ?? [],
            'start_date' => $this->start_date?->toDateString(), 'end_date' => $this->end_date?->toDateString(),
            'funding_source' => $this->funding_source, 'grant_number' => $this->grant_number,
            'status' => $this->status->value, 'status_before_archive' => $this->status_before_archive?->value, 'version' => $this->version,
            'manager' => $this->manager?->only(['id', 'name']),
            'managers' => $this->managers->map(fn ($person) => $person->only(['id', 'name']))->values()->all(),
            'members_count' => $this->members_count,
            // Achieved ÷ objectives that were not dropped; null when there is nothing to count.
            'progress' => ['achieved' => $this->objectives_achieved_count, 'counted' => $counted, 'dropped' => $this->objectives_dropped_count, 'percent' => $counted === 0 ? null : (int) round(100 * $this->objectives_achieved_count / $counted)],
            'created_at' => $this->created_at?->toIso8601String(), 'updated_at' => $this->updated_at?->toIso8601String(),
            'can' => $this->abilities(ProjectAccess::ofRequest($request)),
        ];
    }

    /** Which buttons to show: the role of the person and the status of the project. @return array<string, bool> */
    private function abilities(ProjectAccess $access): array
    {
        $policy = app(RecordPolicy::class);
        ['update' => $update, 'delete' => $delete] = $policy->abilities($access, $this->resource);
        $archive = $policy->mayLead($access, $this->resource, 'projects.delete')->allowed();

        return [
            'update' => $update, 'delete' => $delete && $this->status->value === 'draft',
            'change_status' => $policy->mayLead($access, $this->resource, 'projects.update')->allowed() && $this->status->next() !== [],
            'archive' => $archive && $this->status->canBeArchived(), 'restore' => $archive && $this->status->value === 'archived',
            'manage_members' => $update && $access->may('projects.manage_members'),
            'name_manager' => $access->runsOrganization() && $access->isOpen($this->id),
            'add_sites' => $access->worksIn($this->id) && $access->stoppedAs($this->id) === null && $access->may('sampling_sites.create'),
            'duplicate' => $access->organization->allowUnlessReadOnly()->allowed() && $access->may('projects.create'),
        ];
    }
}
