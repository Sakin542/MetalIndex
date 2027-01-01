<?php

namespace App\Services\Projects;

use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\Organization;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use App\Models\User;
use App\Services\Metals\TargetMetals;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Everything that happens to a project itself: create, change, status, archive, duplicate, delete. */
class ProjectService
{
    /** What a duplicate takes over. Dates, people and everything collected stay with the original. */
    private const SETUP = ['summary', 'description', 'research_type', 'environments', 'target_metals', 'funding_source', 'grant_number', 'keywords'];

    /** relation => how it is called when it keeps a project from being deleted */
    private const DATA = [
        'samplingSites' => 'sampling sites', 'samples' => 'samples', 'attachments' => 'files', 'datasets' => 'datasets', 'analyses' => 'analyses',
        'reports' => 'reports', 'researchNotes' => 'research notes', 'citations' => 'citations', 'tasks' => 'tasks',
    ];

    public function __construct(private readonly ProjectHistory $history, private readonly ProjectPlan $plan, private readonly TargetMetals $targets) {}

    /** A new draft. Whoever creates it is its first Project Manager. @param  array<string, mixed>  $values */
    public function create(User $actor, array $values, ?string $importKey = null, string $action = 'project_created', ?string $note = null): Project
    {
        return DB::transaction(function () use ($actor, $values, $importKey, $action, $note) {
            // One new project after the other in an organization, so two people never get the same code.
            Organization::query()->lockForUpdate()->findOrFail(TenantContext::current()->requireId(self::class));

            $project = (new Project)->fill(Arr::except($values, 'status'));
            $project->project_code ??= $this->nextCode();
            $project->project_manager_id = $actor->getKey();
            $project->import_key = $importKey;
            $this->checkDates($project);
            $this->history->save($project, $project, $action, $note ?? "Created the project {$project->name}");
            $project->members()->attach($actor->getKey(), ['member_role' => ProjectMemberRole::Manager->value, 'joined_at' => now()]);

            return $project;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, Project $project, array $values, int $version, bool $adjustMilestones, bool $confirmRemoval = false): Project
    {
        return ProjectTransaction::run($actor, $project, 'update', function (Project $project) use ($values, $version, $adjustMilestones, $confirmRemoval) {
            $project->requireVersion($version);
            array_key_exists('target_metals', $values) && $this->targets->confirmRemoval($project, $values['target_metals'] ?? [], $confirmRemoval);
            if (($values['project_code'] ?? null) === null) {
                unset($values['project_code']); // an empty code keeps the one it has
            }

            return $this->plan->keepingRequirements($project, function () use ($project, $values, $adjustMilestones) {
                $project->fill($values);
                $this->checkDates($project);
                $project->isDirty(['start_date', 'end_date']) && $this->fitMilestones($project, $adjustMilestones);
                $this->history->save($project, $project, 'project_updated', "Changed the project {$project->name}");

                return $project;
            });
        });
    }

    public function changeStatus(User $actor, Project $project, ProjectStatus $next, ?string $reason): Project
    {
        return ProjectTransaction::run($actor, $project, 'changeStatus', function (Project $project) use ($next, $reason) {
            $now = $project->status;
            in_array($next, $now->next(), true) || throw ApiException::conflict("This project is {$this->name($now)}. From there it cannot become {$this->name($next)}.");
            $now->needsReason($next) && $this->requireReason($reason);

            $missing = $next === ProjectStatus::Active ? $this->plan->missing($project) : [];
            $missing === [] || throw ApiException::unprocessable('This project is not ready to be active yet.', ['missing' => array_values($missing)]);

            $project->status = $next;
            $this->history->save($project, $project, 'project_status_changed', "Status of {$project->name}: {$this->name($next)}", $reason);

            return $project;
        });
    }

    public function archive(User $actor, Project $project, ?string $reason): Project
    {
        return ProjectTransaction::run($actor, $project, 'archive', function (Project $project) use ($reason) {
            $project->status->canBeArchived() || throw ApiException::conflict($project->status === ProjectStatus::Archived
                ? 'This project is already archived.' : 'An active project cannot be archived. Put it on hold or complete it first.');
            $this->requireReason($reason);

            $project->status_before_archive = $project->status;
            $project->status = ProjectStatus::Archived;
            $this->history->save($project, $project, 'project_archived', "Archived the project {$project->name}", $reason);

            return $project;
        });
    }

    public function restore(User $actor, Project $project): Project
    {
        return ProjectTransaction::run($actor, $project, 'archive', function (Project $project) {
            $project->status === ProjectStatus::Archived || throw ApiException::conflict('This project is not archived.');

            $project->status = $project->status_before_archive ?? ProjectStatus::Draft;
            $project->status_before_archive = null;
            $this->history->save($project, $project, 'project_restored', "Restored the project {$project->name}");

            return $project;
        });
    }

    /** Only a draft in which nothing was collected yet; everything else is archived. */
    public function delete(User $actor, Project $project, string $code): void
    {
        ProjectTransaction::run($actor, $project, 'delete', function (Project $project) use ($code) {
            $project->status === ProjectStatus::Draft || throw ApiException::conflict('Only a draft can be deleted. Archive this project instead.');
            $data = $this->data($project);
            $data === [] || throw ApiException::conflict('This project already has '.implode(', ', $data).'. Archive it instead.');
            $code === $project->project_code || throw ValidationException::withMessages(['code' => ['Type the project code exactly as it is written.']]);

            $project->objectives->each->delete();
            $project->milestones->each->delete();
            $project->studyArea?->delete();
            $project->members()->detach();
            $this->history->add($project, 'project_deleted', "Deleted the draft {$project->name}", ['name' => $project->name, 'project_code' => $project->project_code]);
            $project->forceDelete();
        });
    }

    /** Details, objectives and study area. Not the people, dates, milestones, samples or results. */
    public function duplicate(User $actor, Project $project, ?string $name): Project
    {
        return DB::transaction(function () use ($actor, $project, $name) {
            $copy = $this->create($actor, ['name' => $name ?? mb_substr($project->name, 0, 248).' (copy)', ...$project->only(self::SETUP)],
                action: 'project_duplicated', note: "Created from the setup of {$project->project_code}");
            foreach ($project->objectives as $objective) {
                $copy->objectives()->save(new ProjectObjective($objective->only(['title', 'description', 'position', 'success_measure'])));
            }
            if ($project->studyArea !== null) {
                $copy->studyArea()->save($project->studyArea->replicate(['version', 'project_id', 'organization_id']));
            }

            return $copy;
        });
    }

    /** What keeps the project from being deleted, archived records included. @return list<string> */
    public function data(Project $project): array
    {
        return array_values(array_filter(self::DATA, function (string $relation) use ($project) {
            $query = $project->{$relation}();

            return (method_exists($query->getRelated(), 'trashed') ? $query->withTrashed() : $query)->exists();
        }, ARRAY_FILTER_USE_KEY));
    }

    private function nextCode(): string
    {
        $prefix = 'MI-'.substr($this->plan->today(), 0, 4).'-';
        $last = Project::query()->withTrashed()->where('project_code', 'like', $prefix.'%')->pluck('project_code')
            ->map(fn (string $code) => (int) (preg_match('/^\d{1,9}$/', substr($code, strlen($prefix))) ? substr($code, strlen($prefix)) : 0))->max() ?? 0;

        return $prefix.str_pad((string) ($last + 1), 3, '0', STR_PAD_LEFT);
    }

    private function checkDates(Project $project): void
    {
        $project->start_date !== null && $project->end_date?->lt($project->start_date)
            && throw ValidationException::withMessages(['end_date' => ['The end date must not be before the start date.']]);
    }

    /** Milestones stay inside the dates of the project. The first answer lists the ones that would move. */
    private function fitMilestones(Project $project, bool $adjust): void
    {
        [$first, $last] = [$project->start_date, $project->end_date];
        $fit = fn ($day) => $first !== null && $day->lt($first) ? $first : ($last !== null && $day->gt($last) ? $last : $day);
        $outside = $project->milestones()->get()->filter(fn (ProjectMilestone $m) => ! $fit($m->start_date)->eq($m->start_date) || ! $fit($m->due_date)->eq($m->due_date));

        if ($outside->isNotEmpty() && ! $adjust) {
            throw new HttpResponseException(ApiResponse::error('Some milestones are outside the new dates.', 409, code: 'milestones_outside_dates', data: [
                'milestones' => $outside->map(fn (ProjectMilestone $m) => [
                    'id' => $m->id, 'title' => $m->title, 'start_date' => $m->start_date->toDateString(), 'due_date' => $m->due_date->toDateString(),
                    'new_start_date' => $fit($m->start_date)->toDateString(), 'new_due_date' => $fit($m->due_date)->toDateString(),
                ])->values()->all(),
            ]));
        }
        foreach ($outside as $milestone) {
            $milestone->fill(['start_date' => $fit($milestone->start_date), 'due_date' => $fit($milestone->due_date)]);
            $this->history->save($project, $milestone, 'milestone_updated', "Moved the milestone {$milestone->title} into the new project dates");
        }
    }

    private function requireReason(?string $reason): void
    {
        ($reason ?? '') !== '' || throw ValidationException::withMessages(['reason' => ['Say why. It is kept in the history of the project.']]);
    }

    private function name(ProjectStatus $status): string
    {
        return strtolower($status->label());
    }
}
