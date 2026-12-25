<?php

namespace App\Support\Research;

use App\Enums;
use App\Exceptions\ApiException;
use App\Models;
use App\Policies\LaboratoryPolicy;
use App\Policies\RecordPolicy;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Model;

/**
 * What can happen to a record besides creating it: who may do it (permission and place in
 * the project), and in which state. The same answer decides the request and tells the
 * frontend which buttons to show (`can`).
 */
final class Workflow
{
    public function __construct(private readonly ProjectAccess $access) {}

    /** @return array<string, bool> action => whether this person can do it now */
    public function can(Model $record): array
    {
        $can = [];
        foreach (self::actions($record) as $action) {
            $can[$action] = $this->permits($action, $record) && $this->conflict($action, $record) === null;
        }

        return $can;
    }

    /** 403 when the person may not, 409 when the record is not in the right state. */
    public function authorize(string $action, Model $record): void
    {
        $this->permits($action, $record) || throw ApiException::forbidden('Your role in this project does not allow this.');
        $conflict = $this->conflict($action, $record);
        $conflict === null || throw ApiException::conflict($conflict);
    }

    /** @return list<string> */
    private static function actions(Model $record): array
    {
        return ['update', 'delete', ...match ($record::class) {
            Models\Project::class => ['manage_members'],
            Models\SampleTransfer::class => ['receive'],
            Models\Measurement::class => ['sign_off', 'approve', 'flag'],
            Models\QAQCRecord::class => ['review'],
            Models\Dataset::class => ['add_version', 'download'],
            Models\Analysis::class => ['run'],
            Models\Report::class => ['submit', 'refresh', 'review', 'export'],
            Models\ProjectTask::class => ['complete'],
            default => [],
        }];
    }

    private function permits(string $action, Model $record): bool
    {
        $access = $this->access;

        if ($action === 'update' || $action === 'delete') {
            return $this->permitsChange($action, $record);
        }

        $project = $record->projectId();

        return match ($action) {
            'manage_members' => $access->manages($project) && $access->may('projects.manage_members'),
            'receive' => $access->worksIn($project) && $access->may('samples.review'),
            'sign_off' => $access->worksIn($project) && $access->may('measurements.sign_off'),
            'approve' => $access->reviewsIn($project) && $access->may('measurements.approve'),
            'flag' => $access->reviewsIn($project) && ($access->may('measurements.flag') || $access->may('measurements.approve')),
            'add_version' => $access->worksIn($project) && $access->may('datasets.upload'),
            'download' => $access->may('datasets.download') || $access->organization->support !== null,
            'run' => $access->worksIn($project) && $access->may(match ($record->analysis_type) {
                Enums\AnalysisType::PollutionIndex => 'indices.calculate',
                Enums\AnalysisType::Regression => 'ai.predictions.run',
                Enums\AnalysisType::Spatial => 'gis.analyze',
                default => 'analyses.run',
            }),
            'submit', 'refresh' => $access->worksIn($project) && $access->may('reports.create'),
            'review' => $access->reviewsIn($project) && $access->may($record instanceof Models\Report ? 'reports.approve' : 'qaqc.review'),
            'export' => $access->may('reports.export') || $access->organization->support !== null,
            // The person it is assigned to, and whoever may change the task.
            'complete' => $access->organization->allowUnlessReadOnly()->allowed()
                && ($record->assigned_to === $access->user->getKey() || $this->permitsChange('update', $record)),
        };
    }

    private function permitsChange(string $action, Model $record): bool
    {
        if (! method_exists($record, 'projectId')) {
            return app(LaboratoryPolicy::class)->update($this->access->user, $record)->allowed();
        }
        // Somebody else's note is read, not rewritten.
        if ($record instanceof Models\ResearchNote && $record->user_id !== $this->access->user->getKey() && ! $this->access->manages($record->project_id)) {
            return false;
        }
        if ($record instanceof Models\Measurement && $action === 'update' && $record->measurement_status !== Enums\MeasurementStatus::Pending) {
            return $this->access->worksIn($record->projectId()) && $this->access->may('measurements.correct');
        }

        return app(RecordPolicy::class)->abilities($this->access, $record)[$action];
    }

    /** Why it cannot happen now; null when it can. */
    private function conflict(string $action, Model $record): ?string
    {
        $status = $record->getAttributes()['status'] ?? null;

        return match (true) {
            $record instanceof Models\Measurement => match ($action) {
                'sign_off' => $record->measurement_status === Enums\MeasurementStatus::Pending ? null : 'This result is already signed off.',
                'approve', 'flag' => match (true) {
                    $record->measurement_status === Enums\MeasurementStatus::Pending => 'This result is not signed off by the laboratory yet.',
                    $record->validation_status === Enums\ValidationStatus::Approved => 'This result is already approved.',
                    default => null,
                },
                'delete' => $record->measurement_status === Enums\MeasurementStatus::Pending ? null : 'A signed-off result is part of the scientific record and stays.',
                default => $record->validation_status === Enums\ValidationStatus::Approved ? 'An approved result cannot be changed.' : null,
            },
            $record instanceof Models\SampleTransfer => match ($action) {
                'receive' => $record->received_by === null ? null : 'This transfer was already received.',
                default => 'A transfer is part of the chain of custody and stays as it is.',
            },
            $record instanceof Models\QAQCRecord => $record->reviewed_at === null ? null : 'This record was already reviewed.',
            $record instanceof Models\Report => match ($action) {
                'review' => $status === 'in_review' ? null : 'Only a submitted report can be reviewed.',
                'export' => null,
                default => $status === 'draft' ? null : 'Only a draft can be changed. A submitted or approved report stays as it is.',
            },
            $record instanceof Models\ProjectTask && $action === 'complete' => $status === 'open' ? null : 'This task is already done.',
            $record instanceof Models\Analysis => match (true) {
                $action === 'update' => 'Run the analysis again instead: earlier versions stay.',
                $status === 'archived' => 'This analysis is archived.',
                default => null,
            },
            $record instanceof Models\IndexResult => 'Calculated results stay as they are. Run the calculation again instead.',
            default => null,
        };
    }
}
