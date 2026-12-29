<?php

namespace App\Http\Controllers\Api\V1\Tracking;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\LabelBatch;
use App\Models\Project;
use App\Models\TrackingCode;
use App\Policies\RecordPolicy;
use App\Services\Tracking\Labels;
use App\Support\Tenancy\TenantFiles;
use App\Support\Tracking\ContainerFilter;
use App\Support\Tracking\LabelLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Label PDFs of a project. */
class LabelController extends ResearchController
{
    /** GET /projects/{project}/labels and /label-batches: who made which file, and how often again. */
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->requireView('samples.print_labels');
        $kind = $request->route()->named('*.label-batches.*') ? 'preprinted' : 'containers';
        $page = $this->load()->visibleTo($request->user())->where('project_id', $project->id)->where('kind', $kind)->latest('id')->paginate(15);

        return ApiResponse::success($page->getCollection()->map($this->row(...))->all(), meta: ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]);
    }

    public function show(LabelBatch $batch): JsonResponse
    {
        return ApiResponse::success($this->row($this->load()->findOrFail($batch->id)));
    }

    /** POST /projects/{project}/labels/check: warnings and the layout, before anything is made. */
    public function check(Request $request, Project $project, Labels $labels): JsonResponse
    {
        $this->requireView('samples.print_labels');
        // count: pre-printed labels, which have no container yet.
        $values = $request->validate([...ContainerFilter::rules(), ...Labels::rules(), 'count' => ['nullable', 'integer', 'between:1,'.Labels::MAX]]);

        return ApiResponse::success($labels->check(isset($values['count']) ? (int) $values['count'] : Labels::chosen($request->user(), $project, $values), Labels::settings($values), $project->name));
    }

    /** POST /projects/{project}/labels {container_ids | sample_ids | sampling_visit_id, size, symbols, fields, start, request_key} */
    public function store(Request $request, Project $project, Labels $labels): JsonResponse
    {
        $values = $request->validate([...ContainerFilter::rules(), ...Labels::rules(), 'request_key' => ['required', 'uuid']]);

        return $this->made($labels->print($request->user(), $project, Labels::chosen($request->user(), $project, $values), Labels::settings($values), $values['request_key']));
    }

    /** POST /projects/{project}/label-batches {count, size, symbols, start, request_key}: labels without a container. */
    public function preprint(Request $request, Project $project, Labels $labels): JsonResponse
    {
        $values = $request->validate([...Labels::rules(), 'count' => ['required', 'integer', 'between:1,'.Labels::MAX], 'request_key' => ['required', 'uuid']]);

        return $this->made($labels->preprint($request->user(), $project, (int) $values['count'], Labels::settings($values), $values['request_key']));
    }

    public function reprint(Request $request, LabelBatch $batch, Labels $labels): JsonResponse
    {
        $values = $request->validate(['start' => ['nullable', 'integer', 'min:1', 'max:21'], 'request_key' => ['required', 'uuid']]);

        return $this->made($labels->reprint($request->user(), $batch, isset($values['start']) ? (int) $values['start'] : null, $values['request_key']));
    }

    public function file(LabelBatch $batch): StreamedResponse
    {
        abort_if($batch->file_path === null, 404);

        return TenantFiles::download($batch->file_path, "labels-{$batch->id}.pdf");
    }

    /** GET /projects/{project}/labels/test-page?size=&width=&height=&symbols=: outlines and a line of known length, to hold against the real sheet. */
    public function testPage(Request $request, Project $project, Labels $labels): Response
    {
        $this->requireView('samples.print_labels');
        $settings = Labels::settings($request->validate([...Labels::rules(), 'fields' => ['nullable', 'array']]));
        LabelLayout::of($settings)->requireRoom();

        return response($labels->draw([...Labels::job($settings), 'task' => 'test_page']), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'attachment; filename="label-test-page.pdf"', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function made(LabelBatch $batch): JsonResponse
    {
        return ApiResponse::success($this->row($this->load()->findOrFail($batch->id)), match ($batch->status) {
            'completed' => 'The label file is ready.', 'failed' => 'The label file could not be made. Try again.', default => 'The label file is being made.'
        }, 202);
    }

    private function load()
    {
        return LabelBatch::query()->with('creator:id,name')->withCount(['reprints', 'codes as unused_count' => fn ($q) => $q->where('tracking_codes.status', TrackingCode::UNUSED)]);
    }

    /** @return array<string, mixed> */
    private function row(LabelBatch $b): array
    {
        return [
            'id' => $b->id, 'project_id' => $b->project_id, 'kind' => $b->kind, 'reprint_of_id' => $b->reprint_of_id, 'reprints' => $b->reprints_count, 'unused' => $b->unused_count, 'status' => $b->status, 'total' => $b->total, 'processed' => $b->processed,
            'settings' => $b->settings, 'size' => LabelLayout::SIZES[$b->settings['size']][0], 'created_by' => $b->creator->name, 'created_at' => $b->created_at->toIso8601String(), 'has_file' => $b->file_path !== null,
            'can_reprint' => app(RecordPolicy::class)->mayCreate($this->access(), (new LabelBatch)->fill(['project_id' => $b->project_id])),
        ];
    }
}
