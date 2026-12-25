<?php

namespace App\Policies;

use App\Models;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\User;
use App\Support\Projects\ProjectAccess;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Projects and everything that belongs to one, in the current organization.
 *
 * To look:  see the project (ProjectAccess) and hold the view permission.
 * To write: work in the project as manager, researcher or analyst, and hold the permission.
 *           Only its managers change the project itself.
 * Owners and Organization Admins may do both in every project of their organization.
 *
 * A record the person cannot see answers 404, like one that does not exist.
 */
class RecordPolicy
{
    /** model => [view, create, update, delete]; null = no permission beyond access to the project. */
    public const PERMISSIONS = [
        Models\Project::class => ['projects.view', 'projects.create', 'projects.update', 'projects.delete'],
        Models\SamplingSite::class => ['sampling_sites.view', 'sampling_sites.create', 'sampling_sites.update', 'sampling_sites.delete'],
        Models\Sample::class => ['samples.view', 'samples.create', 'samples.update', 'samples.delete'],
        Models\SampleTransfer::class => ['samples.view', 'samples.transfer', 'samples.transfer', 'samples.transfer'],
        Models\Measurement::class => ['measurements.view', 'measurements.create', 'measurements.update', 'measurements.update'],
        Models\QAQCRecord::class => ['qaqc.view', 'qaqc.create', 'qaqc.create', 'qaqc.create'],
        Models\Dataset::class => ['datasets.view', 'datasets.upload', 'datasets.manage', 'datasets.manage'],
        Models\DatasetVersion::class => ['datasets.view', 'datasets.upload', 'datasets.manage', 'datasets.manage'],
        Models\Analysis::class => ['analyses.view', 'analyses.run', 'analyses.run', 'analyses.run'],
        Models\AnalysisVersion::class => ['analyses.view', 'analyses.run', 'analyses.run', 'analyses.run'],
        Models\IndexResult::class => ['indices.view', 'indices.calculate', 'indices.calculate', 'indices.calculate'],
        Models\Report::class => ['reports.view', 'reports.create', 'reports.create', 'reports.create'],
        Models\ResearchNote::class => ['research_notes.view', 'research_notes.create', 'research_notes.create', 'research_notes.create'],
        Models\Citation::class => [null, 'citations.manage', 'citations.manage', 'citations.manage'],
        Models\Attachment::class => [null, null, null, null],
        Models\ProjectTask::class => ['projects.view', 'tasks.assign', 'tasks.assign', 'tasks.assign'],
    ];

    public function view(User $user, Model $record): Response
    {
        $access = ProjectAccess::for($user);

        if (! $this->isVisible($user, $record)) {
            return Response::denyAsNotFound();
        }

        // A support visit reads everything; the middleware keeps it from writing.
        return $access->organization->support !== null ? Response::allow() : $this->holds($access, $record, 0);
    }

    /** $record is filled but not saved, so the project it is meant for is known. */
    public function create(User $user, Model $record): Response
    {
        $access = ProjectAccess::for($user);
        $place = $record instanceof Project
            ? $access->organization->allowUnlessReadOnly()
            : $this->allowIf($access->worksIn($record->projectId()));

        return $place->allowed() ? $this->holds($access, $record, 1) : $place;
    }

    public function update(User $user, Model $record): Response
    {
        return $this->change($user, $record, 2);
    }

    public function delete(User $user, Model $record): Response
    {
        return $this->change($user, $record, 3);
    }

    private function change(User $user, Model $record, int $action): Response
    {
        if (! $this->isVisible($user, $record)) {
            return Response::denyAsNotFound();
        }

        return $this->changeVisible(ProjectAccess::for($user), $record, $action);
    }

    /** What the person may do with rows of a list they are allowed to see. @return array{update: bool, delete: bool} */
    public function abilities(ProjectAccess $access, Model $record): array
    {
        return ['update' => $this->changeVisible($access, $record, 2)->allowed(), 'delete' => $this->changeVisible($access, $record, 3)->allowed()];
    }

    private function changeVisible(ProjectAccess $access, Model $record, int $action): Response
    {
        $user = $access->user;
        $works = match (true) {
            $record instanceof Project => $access->manages($record->getKey()),
            // A file that is not in a project yet belongs to whoever uploaded it.
            $record instanceof Attachment && $record->projectId() === null && $record->user_id === $user->getKey() => $access->organization->allowUnlessReadOnly()->allowed(),
            default => $access->worksIn($record->projectId()),
        };

        return $works ? $this->holds($access, $record, $action) : $this->allowIf(false);
    }

    private function isVisible(User $user, Model $record): bool
    {
        // Archived records too: whether they can be used is not a question of access.
        return $record->newQuery()->whereKey($record->getKey())->visibleTo($user)
            ->when(in_array(SoftDeletes::class, class_uses_recursive($record), true), fn (Builder $q) => $q->withTrashed())
            ->exists();
    }

    private function holds(ProjectAccess $access, Model $record, int $action): Response
    {
        $permission = self::PERMISSIONS[$record::class][$action];

        // Planned sampling is a task with a permission of its own.
        if ($permission === 'tasks.assign' && $record->kind === 'sampling') {
            $permission = 'sampling_plans.manage';
        }

        return $this->allowIf($permission === null || $access->may($permission));
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::deny('Your role in this project does not allow this.');
    }
}
