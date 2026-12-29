<?php

namespace App\Http\Controllers\Api\V1\Research;

use App\Enums;
use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models;
use App\Services\Access\ActivityLogger;
use App\Services\Research\Concentrations;
use App\Services\Research\Notifier;
use App\Services\Research\ReportBuilder;
use App\Services\Samples\SampleStatuses;
use App\Support\CommonRules;
use App\Support\Csv;
use App\Support\Projects\ProjectAccess;
use App\Support\Research\ResearchModules;
use App\Support\Research\Workflow;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The steps of a record after it exists: hand over, sign off, review, submit, publish. */
class WorkflowController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly Notifier $notifier, private readonly ReportBuilder $reports, private readonly Concentrations $concentrations, private readonly SampleStatuses $statuses)
    {
        parent::__construct($activity);
    }

    /** POST /sample-transfers/{id}/receive */
    public function receive(Request $request, int $id): JsonResponse
    {
        /** @var Models\SampleTransfer $transfer */
        $transfer = $this->may('receive', 'sample-transfers', $id);
        $values = $request->validate(['accepted' => ['required', 'boolean'], 'sample_condition' => ['required', 'string', 'max:255'], 'remarks' => ['nullable', 'string', 'max:5000']]);
        $accepted = (bool) $values['accepted'];

        DB::transaction(function () use ($transfer, $values, $accepted) {
            $transfer->update(['received_by' => $this->user()->id, 'sample_condition' => $values['sample_condition'], 'remarks' => $values['remarks'] ?? $transfer->remarks]);
            $sample = $transfer->sample()->withTrashed()->lockForUpdate()->firstOrFail();
            $sample->received_at_lab_at = $accepted ? now() : null;
            $this->statuses->move($sample, $accepted ? Enums\SampleStatus::Received : Enums\SampleStatus::Rejected, $this->user(), $values['sample_condition']);
            $this->log($transfer, $accepted ? 'received' : 'rejected', new: ['sample' => $sample->sample_code, 'condition' => $values['sample_condition']]);
        });
        if (! $accepted && ($sender = $transfer->sender()->first()) !== null) {
            $this->notifier->send($sender, 'sample_rejected', "Sample {$transfer->sample->sample_code} was rejected", $values['sample_condition'], '/dashboard/samples');
        }

        return ApiResponse::success($this->reload('sample-transfers', $transfer), $accepted ? 'Sample received.' : 'Sample rejected.');
    }

    /** POST /measurements/{id}/sign-off */
    public function signOff(int $id): JsonResponse
    {
        $result = $this->may('sign_off', 'measurements', $id);
        $result->update(['measurement_status' => Enums\MeasurementStatus::Completed]);
        $this->log($result, 'signed_off');

        return ApiResponse::success($this->reload('measurements', $result), 'Result signed off.');
    }

    /** POST /measurements/{id}/review */
    public function reviewMeasurement(Request $request, int $id): JsonResponse
    {
        $this->find('measurements', $id); // 404 before anything about the form
        $values = $request->validate(['decision' => ['required', Rule::in(['approved', 'flagged', 'rejected'])], 'reason' => ['nullable', 'required_unless:decision,approved', 'string', 'max:500']]);
        /** @var Models\Measurement $result */
        $result = $this->may($values['decision'] === 'flagged' ? 'flag' : 'approve', 'measurements', $id);

        $result->forceFill(['validation_status' => $values['decision'], 'validated_by' => $this->user()->id, 'validated_at' => now(), 'needs_review_since' => null, 'needs_review_reason' => null])->save();
        $this->log($result, $values['decision'], reason: $values['reason'] ?? null);
        $name = "{$result->heavyMetal->symbol} in {$result->sample->sample_code}";

        if ($values['decision'] === 'approved') {
            $this->warnAboveReference($result, $name);
        } elseif (($analyst = $result->analyst()->first()) !== null && ! $analyst->is($this->user())) {
            $this->notifier->send($analyst, 'result_returned', "Result {$values['decision']}: {$name}", $values['reason'], '/dashboard/measurements');
        }

        return ApiResponse::success($this->reload('measurements', $result), 'Review saved.');
    }

    /** POST /qaqc-records/{id}/review */
    public function reviewQuality(Request $request, int $id): JsonResponse
    {
        /** @var Models\QAQCRecord $record */
        $record = $this->may('review', 'qaqc-records', $id);
        $values = $request->validate(['result_status' => ['required', Rule::in(['pass', 'warning', 'fail'])], 'corrective_action' => ['nullable', 'required_if:result_status,fail', 'string', 'max:5000']]);
        $record->update([...$values, 'reviewed_by' => $this->user()->id, 'reviewed_at' => now()]);
        $this->log($record, 'reviewed', new: ['result_status' => $values['result_status']]);

        if ($values['result_status'] === 'fail' && $record->projectId() !== null) {
            $this->notifier->sendToProject(Models\Project::query()->findOrFail($record->projectId()), 'qaqc_failed', "QA/QC check failed: {$record->parameter}", $values['corrective_action'], '/dashboard/qaqc');
        }

        return ApiResponse::success($this->reload('qaqc-records', $record), 'Review saved.');
    }

    /** POST /tasks/{id}/done */
    public function completeTask(int $id): JsonResponse
    {
        $task = $this->may('complete', 'tasks', $id);
        $task->update(['status' => 'done', 'completed_at' => now()]);
        $this->log($task, 'completed');

        return ApiResponse::success($this->reload('tasks', $task), 'Task done.');
    }

    // Reports ------------------------------------------------------------------

    /** POST /reports */
    public function storeReport(Request $request): JsonResponse
    {
        $this->requirePermission('reports.create');
        $module = ResearchModules::get('reports');
        $values = $request->validate(($module->rules)(null));
        $this->workingProject($request);

        $report = DB::transaction(function () use ($values, $module) {
            $report = Models\Report::query()->create([...$values, 'report_code' => $values['report_code'] ?? $module->nextCode(), 'generated_by' => $this->user()->id]);
            $this->reports->build($report, $this->user());
            $this->log($report, 'created');

            return $report;
        });

        return ApiResponse::created($this->report($report), 'Report created.');
    }

    /** POST /reports/{id}/refresh: the numbers of now, while it is a draft. */
    public function refreshReport(int $id): JsonResponse
    {
        $report = $this->may('refresh', 'reports', $id);
        $this->reports->build($report, $this->user());
        $this->log($report, 'refreshed');

        return ApiResponse::success($this->report($report), 'Report updated with the current results.');
    }

    /** POST /reports/{id}/submit */
    public function submitReport(int $id): JsonResponse
    {
        /** @var Models\Report $report */
        $report = $this->may('submit', 'reports', $id);
        $report->update(['status' => Enums\ReportStatus::InReview]);
        $this->log($report, 'submitted');
        $this->notifier->sendToProject($report->project()->firstOrFail(), 'review_requested', 'A report waits for your review', $report->title, '/dashboard/reviews', except: $this->user());

        return ApiResponse::success($this->report($report), 'Report submitted for review.');
    }

    /** POST /reports/{id}/review */
    public function reviewReport(Request $request, int $id): JsonResponse
    {
        /** @var Models\Report $report */
        $report = $this->may('review', 'reports', $id);
        $values = $request->validate(['decision' => ['required', Rule::in(['approved', 'returned', 'rejected'])], 'comment' => ['nullable', 'required_unless:decision,approved', 'string', 'max:2000']]);
        $approved = $values['decision'] === 'approved';

        $report->update([
            'status' => ['approved' => Enums\ReportStatus::Approved, 'returned' => Enums\ReportStatus::Draft, 'rejected' => Enums\ReportStatus::Archived][$values['decision']],
            'reviewed_by' => $this->user()->id, 'approved_by' => $approved ? $this->user()->id : null, 'approved_at' => $approved ? now() : null,
        ]);
        $this->log($report, $values['decision'], reason: $values['comment'] ?? null);
        if (($author = $report->generator()->first()) !== null && ! $author->is($this->user())) {
            $this->notifier->send($author, 'report_reviewed', "Report {$values['decision']}: {$report->title}", $values['comment'] ?? 'Everybody in the project can read it now.', '/dashboard/reports');
        }

        return ApiResponse::success($this->report($report), 'Review saved.');
    }

    /** GET /reports/{id}/export */
    public function exportReport(int $id): StreamedResponse
    {
        /** @var Models\Report $report */
        $report = $this->may('export', 'reports', $id);
        $this->log($report, 'exported');

        return Csv::download("{$report->report_code}.csv", ['medium', 'metal', 'unit', 'results', 'mean', 'median', 'standard deviation', 'minimum', 'maximum', 'reference', 'above reference'], $this->reports->rows($report));
    }

    // Datasets -----------------------------------------------------------------

    /** POST /datasets */
    public function storeDataset(Request $request): JsonResponse
    {
        $this->requirePermission('datasets.upload');
        $module = ResearchModules::get('datasets');
        $values = $request->validate([...array_diff_key(($module->rules)(null), ['status' => null]), 'file' => ['required', ...CommonRules::datasetFile()]]);
        $this->workingProject($request);

        $dataset = DB::transaction(function () use ($values, $module, $request) {
            $dataset = Models\Dataset::query()->create([...array_diff_key($values, ['file' => null]), 'dataset_code' => $values['dataset_code'] ?? $module->nextCode(), 'uploaded_by' => $this->user()->id]);
            $this->addVersion($dataset, $request->file('file'), 'First version');
            $this->log($dataset, 'created');

            return $dataset;
        });

        return ApiResponse::created($this->dataset($dataset), 'Dataset uploaded.');
    }

    /** POST /datasets/{id}/versions */
    public function storeVersion(Request $request, int $id): JsonResponse
    {
        /** @var Models\Dataset $dataset */
        $dataset = $this->may('add_version', 'datasets', $id);
        $values = $request->validate(['file' => ['required', ...CommonRules::datasetFile()], 'change_summary' => ['required', 'string', 'max:2000']]);
        DB::transaction(function () use ($dataset, $request, $values) {
            $version = $this->addVersion($dataset, $request->file('file'), $values['change_summary']);
            $this->log($dataset, 'version_added', new: ['version' => $version->version_number]);
        });

        return ApiResponse::created($this->dataset($dataset), 'New version uploaded.');
    }

    /** GET /datasets/{id}/download?version= */
    public function download(Request $request, int $id): StreamedResponse
    {
        /** @var Models\Dataset $dataset */
        $dataset = $this->may('download', 'datasets', $id);
        $number = $request->validate(['version' => ['nullable', 'integer', 'min:1']])['version'] ?? null;
        $version = $dataset->versions()->when($number !== null, fn ($q) => $q->where('version_number', $number))->get()->last();
        abort_if($version === null || $version->file_path === null, 404);
        $this->log($dataset, 'downloaded', new: ['version' => $version->version_number]);

        return TenantFiles::download($version->file_path, "{$dataset->dataset_code}-v{$version->version_number}.".pathinfo($version->file_path, PATHINFO_EXTENSION));
    }

    // Shared -------------------------------------------------------------------

    /** The record, when this person may do this with it now (404, 403 or 409 otherwise). */
    private function may(string $action, string $module, int $id): Model
    {
        $record = $this->find($module, $id);
        (new Workflow($this->access()))->authorize($action, $record);

        return $record;
    }

    private function addVersion(Models\Dataset $dataset, UploadedFile $file, string $summary): Models\DatasetVersion
    {
        $path = TenantFiles::store($file, 'datasets');
        $extension = strtolower($file->getClientOriginalExtension());
        $count = null;
        if (in_array($extension, ['csv', 'txt'], true)) {
            $lines = array_filter(array_map(trim(...), file($file->getRealPath(), FILE_IGNORE_NEW_LINES)));
            $count = max(0, count($lines) - 1);
        }
        $dataset->update(['file_path' => $path, 'file_format' => substr($extension, 0, 10), 'record_count' => $count]);

        return $dataset->versions()->create([
            'version_number' => $dataset->nextVersionNumber(), 'file_path' => $path, 'checksum' => hash_file('sha256', $file->getRealPath()), 'change_summary' => $summary, 'record_count' => $count, 'created_by' => $this->user()->id,
        ]);
    }

    private function dataset(Models\Dataset $dataset): array
    {
        return [...$this->reload('datasets', $dataset), 'versions' => $dataset->versions()->get(['id', 'organization_id', 'dataset_id', 'version_number', 'change_summary', 'record_count', 'created_at'])->map->only(['id', 'version_number', 'change_summary', 'record_count', 'created_at'])->all()];
    }

    private function report(Models\Report $report): array
    {
        return [...$this->reload('reports', $report), 'content' => $this->reports->content($report->refresh())];
    }

    private function warnAboveReference(Models\Measurement $result, string $name): void
    {
        $medium = Concentrations::mediumOf($result);
        $value = $medium === null || $result->measured_value === null ? null : Concentrations::value($result, $medium);
        $standard = $value === null ? null : $this->concentrations->defaultReference($medium);
        $limit = $standard === null ? null : ($this->concentrations->limits($standard, $medium)[$result->heavyMetal->symbol] ?? null);

        if ($limit !== null && $value > $limit) {
            $this->notifier->sendToProject(Models\Project::query()->findOrFail($result->projectId()), 'exceedance', "Above the reference value: {$name}",
                round($value, 6).' '.Concentrations::UNIT[$medium].', reference '.round($limit, 6)." ({$standard->name})", '/dashboard/measurements');
        }
    }
}
