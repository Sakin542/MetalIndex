<?php

namespace App\Services\Projects;

use App\Enums\MilestoneCategory;
use App\Enums\MilestoneStatus;
use App\Enums\ObjectiveStatus;
use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Exceptions\ApiException;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use App\Models\ProjectStudyArea;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Projects\Boundary;
use App\Support\Tenancy\TenantContext;
use Closure;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/** Objectives, study area and milestones of a project, and what it needs before it can be active. */
class ProjectPlan
{
    /** category => [title, part of the project time at which it starts and ends] */
    private const STARTER = [
        'planning' => ['Plan the study and get permissions', 0, 0.15],
        'sampling' => ['Collect the samples', 0.15, 0.5],
        'laboratory' => ['Analyse the samples in the laboratory', 0.4, 0.7],
        'analysis' => ['Evaluate the results', 0.7, 0.85],
        'reporting' => ['Write and publish the report', 0.85, 1],
    ];

    public function __construct(private readonly ProjectHistory $history, private readonly OrganizationSettingsService $settings) {}

    /** Today where the organization is. */
    public function today(): string
    {
        return now($this->settings->preferences(TenantContext::current()->organization())['timezone'])->toDateString();
    }

    /** What is missing before the project can be active. @return array<string, string> */
    public function missing(Project $project): array
    {
        return array_filter([
            'name' => trim((string) $project->name) === '' ? 'Give the project a title.' : null,
            'start_date' => $project->start_date === null ? 'Set a start date.' : null,
            'objectives' => $project->objectives()->doesntExist() ? 'Add at least one objective.' : null,
            'study_area' => $project->studyArea()->doesntExist() ? 'Describe the study area.' : null,
            'manager' => $project->activeManagers()->doesntExist() ? 'Name an active Project Manager.' : null,
        ]);
    }

    /**
     * An active project does not lose what it needed to become active. (What an older one
     * never had is not asked for here.)
     *
     * @template T
     *
     * @param  Closure(): T  $change
     * @return T
     */
    public function keepingRequirements(Project $project, Closure $change): mixed
    {
        $before = $project->status === ProjectStatus::Active ? $this->missing($project) : null;
        $result = $change();

        if ($before !== null && ($lost = array_diff_key($this->missing($project), $before)) !== []) {
            throw ApiException::unprocessable('An active project needs this: '.implode(' ', $lost));
        }

        return $result;
    }

    /** @param  array<string, mixed>  $values */
    public function addObjective(User $actor, Project $project, array $values): ProjectObjective
    {
        return ProjectTransaction::run($actor, $project, 'update', function (Project $project) use ($values) {
            $objective = (new ProjectObjective)->fill($values);
            $objective->project_id = $project->id;
            $objective->position = (int) $project->objectives()->max('position') + 1;
            $this->checkOwner($project, $objective);
            $this->history->save($project, $objective, 'objective_added', "Added the objective {$objective->title}");

            return $objective;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function updateObjective(User $actor, Project $project, ProjectObjective $objective, array $values, int $version): ProjectObjective
    {
        return $this->change($actor, $project, $objective, $values, $version, 'objective_updated', "Changed the objective {$objective->title}");
    }

    public function removeObjective(User $actor, Project $project, ProjectObjective $objective): void
    {
        ProjectTransaction::run($actor, $project, 'update', fn (Project $project) => $this->keepingRequirements(
            $project, fn () => $this->history->remove($project, $objective, 'objective_removed', "Removed the objective {$objective->title}"),
        ));
    }

    /** @param  list<int>  $ids  Every objective of the project, in the new order. */
    public function orderObjectives(User $actor, Project $project, array $ids): void
    {
        ProjectTransaction::run($actor, $project, 'update', function (Project $project) use ($ids) {
            $objectives = $project->objectives()->get()->keyBy('id');
            $before = $objectives->pluck('title')->all();
            $objectives->keys()->sort()->values()->all() === collect($ids)->sort()->values()->all()
                || throw ApiException::conflict('The list of objectives changed in the meantime. Load it again before you sort it.');

            // Without events: a new place in the list is not a change somebody's open form must know about.
            foreach ($ids as $place => $id) {
                ProjectObjective::query()->whereKey($id)->update(['position' => $place + 1]);
            }
            $after = array_map(fn (int $id) => $objectives[$id]->title, $ids);
            $before === $after || $this->history->add($project, 'objectives_reordered', 'Changed the order of the objectives', ['order' => implode(' | ', $before)], ['order' => implode(' | ', $after)]);
        });
    }

    /** @param  array<string, mixed>  $values  @param  int|null  $version  null: none was there when the form was opened */
    public function saveStudyArea(User $actor, Project $project, array $values, ?int $version): ProjectStudyArea
    {
        if (array_key_exists('boundary', $values)) {
            $boundary = $values['boundary'] === null ? null : Boundary::from($values['boundary']);
            $values = [...$values, 'boundary' => $boundary?->toArray(), 'area_km2' => $boundary?->areaKm2()];
        }

        return ProjectTransaction::run($actor, $project, 'update', function (Project $project) use ($values, $version) {
            $area = $project->studyArea()->first();
            $isNew = $area === null;
            $area ??= new ProjectStudyArea;
            $isNew && $version === null || $area->requireVersion($version ?? 0);
            $area->fill($values);
            $area->project_id = $project->id;
            $this->history->save($project, $area, $isNew ? 'study_area_added' : 'study_area_updated', ($isNew ? 'Described' : 'Changed')." the study area {$area->name}");

            return $area;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function addMilestone(User $actor, Project $project, array $values): ProjectMilestone
    {
        return ProjectTransaction::run($actor, $project, 'update', function (Project $project) use ($values) {
            $milestone = (new ProjectMilestone)->fill($values);
            $milestone->project_id = $project->id;
            $this->checkOwner($project, $milestone);
            $this->checkDates($project, $milestone);
            $this->history->save($project, $milestone, 'milestone_added', "Added the milestone {$milestone->title}");

            return $milestone;
        });
    }

    /** Five milestones to start with, spread over the time of the project. */
    public function addStarterMilestones(User $actor, Project $project): void
    {
        ProjectTransaction::run($actor, $project, 'update', function (Project $project) {
            $project->milestones()->exists() && throw ApiException::conflict('This project already has milestones.');
            $start = $project->start_date ?? throw ValidationException::withMessages(['start_date' => ['Set the start date of the project first.']]);
            $days = (int) $start->diffInDays($project->end_date ?? $start->copy()->addYear());

            foreach (self::STARTER as $category => [$title, $from, $to]) {
                $milestone = (new ProjectMilestone)->fill([
                    'title' => $title, 'category' => MilestoneCategory::from($category),
                    'start_date' => $start->copy()->addDays((int) round($days * $from)), 'due_date' => $start->copy()->addDays((int) round($days * $to)),
                ]);
                $milestone->project_id = $project->id;
                $this->history->save($project, $milestone, 'milestone_added', "Added the milestone {$title}");
            }
        });
    }

    /** @param  array<string, mixed>  $values */
    public function updateMilestone(User $actor, Project $project, ProjectMilestone $milestone, array $values, int $version): ProjectMilestone
    {
        return $this->change($actor, $project, $milestone, $values, $version, 'milestone_updated', "Changed the milestone {$milestone->title}");
    }

    public function removeMilestone(User $actor, Project $project, ProjectMilestone $milestone): void
    {
        ProjectTransaction::run($actor, $project, 'update', fn (Project $project) => $this->history->remove($project, $milestone, 'milestone_removed', "Removed the milestone {$milestone->title}"));
    }

    /** By its owner or a manager. The row of the project is locked, so nothing slips into a project that is being completed. */
    public function report(User $actor, Project $project, ProjectObjective|ProjectMilestone $item, ObjectiveStatus|MilestoneStatus $status): ProjectObjective|ProjectMilestone
    {
        return ProjectTransaction::run($actor, $project, 'view', function (Project $project) use ($actor, $item, $status) {
            $item = $item->newQuery()->findOrFail($item->getKey());
            Gate::forUser($actor)->authorize('report', $item);
            $item->status = $status;
            $kind = $item instanceof ProjectObjective ? 'objective' : 'milestone';
            $this->history->save($project, $item, "{$kind}_status_changed", "Status of the {$kind} {$item->title}: ".strtolower($status->label()));

            return $item;
        });
    }

    /** Who can own one: people who are also allowed to report how far it is. @return list<ProjectMemberRole> */
    public static function ownerRoles(ProjectObjective|ProjectMilestone $item): array
    {
        return $item instanceof ProjectObjective
            ? [ProjectMemberRole::Manager, ProjectMemberRole::Researcher]
            : [ProjectMemberRole::Manager, ProjectMemberRole::Researcher, ProjectMemberRole::Analyst];
    }

    private function change(User $actor, Project $project, ProjectObjective|ProjectMilestone $item, array $values, int $version, string $action, string $description): ProjectObjective|ProjectMilestone
    {
        return ProjectTransaction::run($actor, $project, 'update', function (Project $project) use ($item, $values, $version, $action, $description) {
            $item = $item->newQuery()->findOrFail($item->getKey());
            $item->requireVersion($version);
            $item->fill($values);
            $this->checkOwner($project, $item);
            $item instanceof ProjectMilestone && $this->checkDates($project, $item);
            $this->history->save($project, $item, $action, $description);

            return $item;
        });
    }

    private function checkOwner(Project $project, ProjectObjective|ProjectMilestone $item): void
    {
        if ($item->owner_id === null || ! $item->isDirty('owner_id')) {
            return; // somebody who left the project keeps what they did
        }
        $roles = array_column(self::ownerRoles($item), 'value');
        $project->members()->whereKey($item->owner_id)->wherePivotIn('member_role', $roles)->exists() || throw ValidationException::withMessages(['owner_id' => [
            $item instanceof ProjectObjective ? 'Choose a Project Manager or Researcher of this project.' : 'Choose a Project Manager, Researcher or Laboratory Analyst of this project.',
        ]]);
    }

    private function checkDates(Project $project, ProjectMilestone $milestone): void
    {
        $errors = array_filter([
            'start_date' => $project->start_date !== null && $milestone->start_date->lt($project->start_date) ? ["The project starts on {$project->start_date->toDateString()}."] : null,
            'due_date' => match (true) {
                $milestone->due_date->lt($milestone->start_date) => ['The due date must not be before the start date.'],
                $project->end_date !== null && $milestone->due_date->gt($project->end_date) => ["The project ends on {$project->end_date->toDateString()}."],
                $project->start_date !== null && $milestone->due_date->lt($project->start_date) => ["The project starts on {$project->start_date->toDateString()}."],
                default => null,
            },
        ]);
        $errors === [] || throw ValidationException::withMessages($errors);
    }
}
