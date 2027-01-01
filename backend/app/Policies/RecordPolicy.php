<?php

namespace App\Policies;

use App\Enums\ProjectMemberRole;
use App\Enums\ProjectStatus;
use App\Models;
use App\Models\Attachment;
use App\Models\Concerns\PartOfProjectPlan;
use App\Models\MapLayer;
use App\Models\Project;
use App\Models\ProjectMilestone;
use App\Models\ProjectObjective;
use App\Models\Sample;
use App\Models\SamplingPlan;
use App\Models\SamplingVisit;
use App\Models\SpatialAnalysis;
use App\Models\User;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\StorageService;
use App\Services\Projects\ProjectPlan;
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
 * Owners and Organization Admins may do both in every project of their organization, with
 * one difference: the project itself, its plan, people and status are changed only by its
 * Project Managers. Owners and Organization Admins see all of it and can name a manager.
 *
 * Nothing in a completed or archived project can be changed, and no sampling site, plan,
 * sample or spatial analysis in a project on hold: 409.
 *
 * A record the person cannot see answers 404, like one that does not exist.
 */
class RecordPolicy
{
    /** Drafts are written by researchers; what binds the project is up to its managers, see managePlan(). */
    private const PLAN = ['sampling_plans.view', 'sampling_plans.create', 'sampling_plans.create', 'sampling_plans.manage'];

    private const FIELD_WORK = ['sampling_plans.view', 'field.collect', 'field.collect', 'field.manage'];

    /** Read-only in a project on hold, not only in a closed one. */
    private const STOPS_ON_HOLD = [
        Models\SamplingSite::class, Models\SiteDepth::class, Models\SiteNote::class, Models\SamplingPlan::class, Models\SamplingPlanZone::class,
        Models\SamplingPlanRun::class, Models\SamplingPlanPoint::class, Models\SamplingVisit::class, Models\SamplingVisitMember::class, Models\MapLayer::class,
        Models\SpatialAnalysis::class, Models\SpatialAnalysisVersion::class,
        Models\Sample::class, Models\SampleContainer::class, Models\SampleReading::class, Models\SampleStatusChange::class, Models\SampleTransfer::class, Models\SampleImport::class,
        // Custody events and check lists go on: samples may still be on their way.
        Models\TrackingCode::class, Models\LabelBatch::class,
        Models\FieldNote::class,
    ];

    private const FIELD_RECORD = [Models\TrackingCode::class, Models\Sample::class, Models\SampleContainer::class, Models\SampleReading::class, Models\SampleStatusChange::class, Models\SampleImport::class];

    /** model => [view, create, update, delete]; null = no permission beyond access to the project. */
    public const PERMISSIONS = [
        Models\Project::class => ['projects.view', 'projects.create', 'projects.update', 'projects.delete'],
        Models\SamplingSite::class => ['sampling_sites.view', 'sampling_sites.create', 'sampling_sites.update', 'sampling_sites.delete'],
        Models\SiteDepth::class => ['sampling_sites.view', 'sampling_sites.update', 'sampling_sites.update', 'sampling_sites.update'],
        Models\SiteNote::class => ['sampling_sites.view', 'sampling_sites.update', 'sampling_sites.update', 'sampling_sites.delete'],
        Models\SamplingPlan::class => self::PLAN,
        Models\SamplingPlanZone::class => self::PLAN,
        Models\SamplingPlanRun::class => self::PLAN,
        Models\SamplingPlanPoint::class => self::PLAN,
        Models\SamplingVisit::class => ['sampling_plans.view', 'sampling_plans.manage', 'sampling_plans.manage', 'sampling_plans.manage'],
        Models\SamplingVisitMember::class => ['sampling_plans.view', 'sampling_plans.manage', 'sampling_plans.manage', 'sampling_plans.manage'],
        // Researchers: only those they took or are assigned to, see holds().
        Models\Sample::class => ['samples.view', 'samples.create', 'samples.update', 'samples.delete'],
        Models\SampleContainer::class => ['samples.view', 'samples.update', 'samples.update', 'samples.update'],
        Models\SampleReading::class => ['samples.view', 'samples.update', 'samples.update', 'samples.update'],
        Models\SampleStatusChange::class => ['samples.view', 'samples.update', 'samples.update', 'samples.update'],
        Models\SampleImport::class => ['samples.view', 'field_data.import', 'field_data.import', 'field_data.import'],
        Models\SampleTransfer::class => ['samples.view', 'samples.transfer', 'samples.transfer', 'samples.transfer'],
        // Linking a pre-printed code; replacing one. See holds().
        Models\TrackingCode::class => ['samples.view', 'samples.print_labels', 'samples.manage_codes', 'samples.manage_codes'],
        Models\LabelBatch::class => ['samples.print_labels', 'samples.print_labels', 'samples.print_labels', 'samples.manage_codes'],
        Models\CustodyEvent::class => ['samples.view', 'samples.track', 'samples.track', 'samples.track'],
        Models\CheckList::class => ['samples.view', 'samples.track', 'samples.track', 'samples.track'],
        // Only "view" is asked here. Who may do more depends on who has the container, see CustodyAccess.
        Models\AnalysisUse::class => ['samples.view', 'samples.review', 'samples.review', 'samples.review'],
        Models\Disposal::class => ['samples.view', 'samples.track', 'custody.manage', 'custody.manage'],
        Models\CustodyProblem::class => ['samples.view', 'custody.manage', 'custody.manage', 'custody.manage'],
        Models\CustodyExport::class => ['custody.manage', 'custody.manage', 'custody.manage', 'custody.manage'],
        // The field record; its services ask for the visit itself, see collect().
        Models\FieldNote::class => self::FIELD_WORK,
        Models\FieldSession::class => self::FIELD_WORK,
        Models\FieldVisitSite::class => self::FIELD_WORK,
        Models\FieldSignature::class => self::FIELD_WORK,
        Models\FieldSyncRecord::class => self::FIELD_WORK,
        Models\FieldValidationResult::class => self::FIELD_WORK,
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
        // Seen by its laboratory too; who may do what: LaboratoryReports.
        Models\LaboratoryReport::class => ['laboratories.view', null, null, null],
        // Those of others only with gis.layers.manage, see holds().
        Models\MapLayer::class => ['gis.view', 'gis.layers.upload', 'gis.layers.upload', 'gis.layers.manage'],
        // Personal; MapViewController checks the owner.
        Models\MapView::class => ['gis.view', 'gis.view', 'gis.view', 'gis.view'],
        // Those of others only as a manager of the project, see holds().
        Models\SpatialAnalysis::class => ['gis.view', 'gis.analyze', 'gis.analyze', 'gis.analyze'],
        Models\SpatialAnalysisVersion::class => ['gis.view', 'gis.analyze', 'gis.analyze', 'gis.analyze'],
        Models\ProjectObjective::class => ['projects.view', 'projects.update', 'projects.update', 'projects.update'],
        Models\ProjectStudyArea::class => ['projects.view', 'projects.update', 'projects.update', 'projects.update'],
        Models\ProjectMilestone::class => ['projects.view', 'projects.update', 'projects.update', 'projects.update'],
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
            : $this->inOpenProject($access, $record, $access->worksIn($record->projectId()));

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

    /** Like create(), for the buttons of a page. */
    public function mayCreate(ProjectAccess $access, Model $record): bool
    {
        return $access->worksIn($record->projectId()) && $this->stopped($access, $record) === null && $this->holds($access, $record, 1)->allowed();
    }

    /** Pre-printed codes: the managers of the project. */
    public function manageCodes(User $user, Project $project): Response
    {
        $access = ProjectAccess::for($user);

        return $this->isVisible($user, $project) ? $this->inOpenProject($access, (new Models\LabelBatch)->fill(['project_id' => $project->id]), self::managesCodes($access, $project->id)) : Response::denyAsNotFound();
    }

    /** The whole record with its changes and photos: not for a laboratory that only got the sample. */
    public function viewRecord(User $user, Sample $sample): Response
    {
        return $this->isVisible($user, $sample) && ProjectAccess::for($user)->seesProject($sample->project_id) ? $this->view($user, $sample) : Response::denyAsNotFound();
    }

    /** The timeline as a file. It is only read, so also of a closed project. */
    public function exportHistory(User $user, Sample $sample): Response
    {
        return $this->isVisible($user, $sample) ? $this->allowIf(self::managesCodes(ProjectAccess::for($user), $sample->project_id)) : Response::denyAsNotFound();
    }

    /** Also in a closed project; who asks to change something checks that as well. */
    public static function managesCodes(ProjectAccess $access, int $projectId): bool
    {
        return ($access->runsOrganization() || $access->leads($projectId)) && $access->may('samples.manage_codes');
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
            $record instanceof MapLayer && $record->isSystem() => false,
            $record instanceof Project, in_array(PartOfProjectPlan::class, class_uses($record), true) => $access->isOpen($record->projectId()) && $access->leads($record->projectId()),
            // A file that is not in a project yet belongs to whoever uploaded it.
            $record instanceof Attachment && $record->projectId() === null && $record->user_id === $user->getKey() => $access->organization->allowUnlessReadOnly()->allowed(),
            // A stock check is of a storage place, not of a project.
            $record instanceof Models\CheckList && $record->project_id === null => StorageService::works(CustodyAccess::of($access), $record->place),
            default => $access->worksIn($record->projectId()) && $this->stopped($access, $record) === null,
        };

        return $works ? $this->holds($access, $record, $action) : $this->inOpenProject($access, $record, false);
    }

    /** Active, on hold, completed, active again. Not refused for a completed project: that is how it is reopened. */
    public function changeStatus(User $user, Project $project): Response
    {
        return $this->lead($user, $project, 'projects.update');
    }

    public function archive(User $user, Project $project): Response
    {
        return $this->lead($user, $project, 'projects.delete');
    }

    /** Setting up a new project like one that can be seen. */
    public function duplicate(User $user, Project $project): Response
    {
        return $this->isVisible($user, $project) ? $this->create($user, new Project) : Response::denyAsNotFound();
    }

    /** Project Managers. Owners and Organization Admins too, but only to name a manager (ProjectMembers checks it). */
    public function manageMembers(User $user, Project $project): Response
    {
        if (! $this->isVisible($user, $project)) {
            return Response::denyAsNotFound();
        }
        $access = ProjectAccess::for($user);

        return match (true) {
            $access->isOpen($project->getKey()) && $access->leads($project->getKey()) => $this->allowIf($access->may('projects.manage_members')),
            $this->mayNameManager($access, $project) => Response::allow(),
            default => $this->inOpenProject($access, $project, false),
        };
    }

    /** A closed project without a manager could never be reopened or restored, so it can get one. */
    public function mayNameManager(ProjectAccess $access, Project $project): bool
    {
        return $access->runsOrganization() && $access->organization->allowUnlessReadOnly()->allowed()
            && ($access->isOpen($project->getKey()) || $project->activeManagers()->doesntExist());
    }

    /** The status of an objective or milestone: its owner, and the managers. */
    public function report(User $user, ProjectObjective|ProjectMilestone $item): Response
    {
        if (! $this->isVisible($user, $item)) {
            return Response::denyAsNotFound();
        }

        return $this->reportVisible(ProjectAccess::for($user), $item);
    }

    public function reportVisible(ProjectAccess $access, ProjectObjective|ProjectMilestone $item): Response
    {
        $owns = $item->owner_id === $access->user->getKey() && in_array($access->roleIn($item->project_id), ProjectPlan::ownerRoles($item), true);

        return $owns && $access->isOpen($item->project_id) ? Response::allow() : $this->changeVisible($access, $item, 2);
    }

    /** Approve, archive, make sites and plan visits: the managers of the project. */
    public function managePlan(User $user, SamplingPlan|SamplingVisit $record): Response
    {
        return $this->isVisible($user, $record) ? $this->managePlanVisible(ProjectAccess::for($user), $record) : Response::denyAsNotFound();
    }

    public function managePlanVisible(ProjectAccess $access, SamplingPlan|SamplingVisit $record): Response
    {
        return $this->inOpenProject($access, $record, $access->manages($record->projectId()) && $access->may('sampling_plans.manage'));
    }

    /** The status and notes of a visit: its team, and the managers. */
    public function reportVisit(User $user, SamplingVisit $visit): Response
    {
        return $this->isVisible($user, $visit) ? $this->reportVisitVisible(ProjectAccess::for($user), $visit) : Response::denyAsNotFound();
    }

    public function reportVisitVisible(ProjectAccess $access, SamplingVisit $visit): Response
    {
        $inTeam = $access->worksIn($visit->projectId()) && $access->may('sampling_plans.create') && $visit->team->contains('user_id', $access->user->getKey());

        return $inTeam ? $this->inOpenProject($access, $visit, true) : $this->managePlanVisible($access, $visit);
    }

    /** Field work of a visit: its team, and the managers. */
    public function collect(User $user, SamplingVisit $visit): Response
    {
        return $this->isVisible($user, $visit) ? $this->collectVisible(ProjectAccess::for($user), $visit) : Response::denyAsNotFound();
    }

    public function collectVisible(ProjectAccess $access, SamplingVisit $visit): Response
    {
        $assigned = $access->worksIn($visit->projectId()) && ($access->manages($visit->projectId()) || $visit->team->contains('user_id', $access->user->getKey()));

        return $this->inOpenProject($access, $visit, $assigned && $access->may('field.collect'));
    }

    /** Reopen a visit, approve sites, decide about held records. */
    public function manageField(User $user, SamplingVisit|Project $record): Response
    {
        if (! $this->isVisible($user, $record)) {
            return Response::denyAsNotFound();
        }
        $access = ProjectAccess::for($user);

        return $this->inOpenProject($access, $record, $access->manages($record->projectId()) && $access->may('field.manage'));
    }

    /** The field monitor. It is only read, so also of a project on hold: held records can wait there. */
    public function monitorField(User $user, Project $project): Response
    {
        $access = ProjectAccess::for($user);

        return $this->isVisible($user, $project) ? $this->allowIf(self::monitors($access, $project->id)) : Response::denyAsNotFound();
    }

    public static function monitors(ProjectAccess $access, int $projectId): bool
    {
        return $access->organization->support !== null || (($access->runsOrganization() || $access->leads($projectId)) && $access->may('field.manage'));
    }

    /** Whoever does not work in the project, e.g. a viewer, reads finished visits only. */
    public function viewField(User $user, SamplingVisit $visit): Response
    {
        $access = ProjectAccess::for($user);

        return $this->isVisible($user, $visit) && ($visit->finished_at !== null || $access->seesInternal($visit->projectId()))
            ? $this->allowIf($access->organization->support !== null || $access->may('sampling_plans.view')) : Response::denyAsNotFound();
    }

    /** A copy that stays as it is: whoever may analyse, also of the analyses of others. */
    public function snapshot(User $user, SpatialAnalysis $analysis): Response
    {
        return $this->isVisible($user, $analysis) ? $this->snapshotVisible(ProjectAccess::for($user), $analysis) : Response::denyAsNotFound();
    }

    public function snapshotVisible(ProjectAccess $access, SpatialAnalysis $analysis): Response
    {
        return $this->inOpenProject($access, $analysis, $access->worksIn($analysis->project_id) && $access->may('gis.analyze'));
    }

    private function lead(User $user, Project $project, string $permission): Response
    {
        if (! $this->isVisible($user, $project)) {
            return Response::denyAsNotFound();
        }

        return $this->mayLead(ProjectAccess::for($user), $project, $permission);
    }

    public function mayLead(ProjectAccess $access, Project $project, string $permission): Response
    {
        return $this->allowIf($access->leads($project->getKey()) && $access->may($permission));
    }

    private function inOpenProject(ProjectAccess $access, Model $record, bool $allowed): Response
    {
        $stopped = $this->stopped($access, $record);

        return $stopped === null ? $this->allowIf($allowed) : Response::denyWithStatus(409, ProjectAccess::readOnly($stopped));
    }

    /** The status of the project, when it keeps this record from being changed. */
    private function stopped(ProjectAccess $access, Model $record): ?ProjectStatus
    {
        $ofSite = in_array($record::class, self::STOPS_ON_HOLD, true)
            || ($record instanceof Attachment && in_array($record->attachable_type, ['sampling_site', 'sample', 'sampling_visit'], true));

        return $ofSite ? $access->stoppedAs($record->projectId()) : $access->closedAs($record->projectId());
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

        if ($record instanceof MapLayer && $action === 2 && $record->created_by !== $access->user->getKey()) {
            $permission = 'gis.layers.manage';
        }

        if ($record instanceof SpatialAnalysis && ($action === 3 || ($action === 2 && $record->created_by !== $access->user->getKey())) && ! $access->manages($record->project_id)) {
            return $this->allowIf(false);
        }

        if ($permission === 'samples.manage_codes') {
            return $this->allowIf(self::managesCodes($access, $record->projectId()));
        }

        // What was written down in the field is not up to the laboratory.
        if ($action > 0 && in_array($record::class, self::FIELD_RECORD, true) && ! $access->manages($record->projectId()) && $access->roleIn($record->projectId()) === ProjectMemberRole::Analyst) {
            return $this->allowIf(false);
        }

        if ($record instanceof Sample && $action === 2 && ! $access->manages($record->project_id) && ! self::isAssigned($access->user, $record)) {
            return Response::deny('You can only change samples that you took or are assigned to.');
        }

        return $this->allowIf($permission === null || $access->may($permission));
    }

    /** Took it, wrote it down, helped with it, or is in the team of its visit. */
    private static function isAssigned(User $user, Sample $sample): bool
    {
        $id = $user->getKey();

        return in_array($id, [$sample->collected_by, $sample->created_by, ...($sample->team_member_ids ?? [])], true)
            || ($sample->sampling_visit_id !== null && $sample->visit?->team->contains('user_id', $id));
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::deny('Your role in this project does not allow this.');
    }
}
