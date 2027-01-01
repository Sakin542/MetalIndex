<?php

namespace App\Http\Controllers\Api\V1\Tracking;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\TrackingCode;
use App\Policies\RecordPolicy;
use App\Services\Projects\ProjectHistory;
use App\Services\Custody\CustodyAccess;
use App\Services\Tracking\Labels;
use App\Services\Tracking\Scans;
use App\Services\Tracking\Timeline;
use App\Services\Tracking\TrackingBoard;
use App\Services\Tracking\TrackingCodes;
use App\Support\CommonRules;
use App\Support\Csv;
use App\Support\Tracking\ContainerFilter;
use App\Support\Tracking\LabelLayout;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response as AnyResponse;

/** Scanning, the codes of a container, the timeline of a sample and the tracking board. */
class TrackingController extends ResearchController
{
    /** GET /scan/{text}: the container of a code. Looking is not written down; that happens with an action. */
    public function scan(Request $request, string $text, Scans $scans): JsonResponse
    {
        $this->requireView('samples.view');
        $code = $scans->find($request->user(), $text);
        $found = ['code' => ['id' => $code->id, 'text' => $code->code, 'status' => $code->status, 'replaced_at' => $code->replaced_at?->toIso8601String(), 'replace_reason' => $code->replace_reason]];
        if ($code->instrument_id !== null) {
            return $this->answer([...$found, 'container' => null, 'instrument' => [...$code->instrument->only(['id', 'name', 'instrument_code']), 'state' => $code->instrument->operational_status->value]]);
        }
        if ($code->sample_container_id === null) {
            $project = Project::query()->findOrFail($code->project_id);

            return $this->answer([...$found, 'container' => null, 'project' => $project->only(['id', 'name', 'project_code'])]);
        }

        return $this->answer([...$found, ...$this->container(SampleContainer::query()->withTrashed()->whereKey($code->sample_container_id))]);
    }

    /** GET /containers/{container}: the same without a code, e.g. after somebody else took it. */
    public function show(SampleContainer $container): JsonResponse
    {
        return $this->answer($this->container(SampleContainer::query()->whereKey($container->id)));
    }

    /** GET /projects/{project}/containers: the rows behind the numbers of the board, and what a label or check list can be made for. */
    public function index(Request $request, Project $project, TrackedContainer $present): JsonResponse
    {
        $this->requireView('samples.view');
        $filter = $request->validate([...ContainerFilter::rules(), 'current' => ['nullable', 'boolean'], 'page' => ['integer', 'min:1'], 'per_page' => CommonRules::perPage()]);
        $rows = ContainerFilter::query($request->user(), $project, $filter);
        ($filter['current'] ?? false) && ! isset($filter['status']) && ! isset($filter['laboratory']) && ContainerFilter::current($rows);
        $page = TrackedContainer::load($rows)->orderByDesc('sample_containers.sample_id')->orderBy('sample_containers.number')->paginate((int) ($filter['per_page'] ?? 25));

        return $this->answer($page->getCollection()->map($present->row(...))->all(), ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]);
    }

    public function board(Request $request, Project $project, TrackingBoard $board): JsonResponse
    {
        $this->requireView('samples.view');

        return $this->answer($board->of($request->user(), $project, $request->validate(ContainerFilter::rules())));
    }

    public function options(Request $request, Project $project, TrackingBoard $board, RecordPolicy $policy): JsonResponse
    {
        $this->requireView('samples.view');
        $may = fn (string $model) => $policy->mayCreate($this->access(), (new $model)->fill(['project_id' => $project->id]));
        $print = $may(\App\Models\LabelBatch::class);

        return ApiResponse::success([...$board->options($request->user(), $project), 'can' => [
            'print' => $print, 'link' => $may(TrackingCode::class), 'track' => $may(\App\Models\CheckList::class), 'preprint' => $print && RecordPolicy::managesCodes($this->access(), $project->id),
        ]]);
    }

    /** GET /containers/{container}/codes: every code it has or had. */
    public function codes(SampleContainer $container): JsonResponse
    {
        return ApiResponse::success($container->codes()->with(['creator:id,name', 'linker:id,name', 'replacer:id,name'])->get()->map(fn (TrackingCode $c) => [
            'id' => $c->id, 'text' => $c->code, 'status' => $c->status, 'prints' => $c->prints, 'created_at' => $c->created_at->toIso8601String(), 'created_by' => $c->creator?->name,
            'linked_at' => $c->linked_at?->toIso8601String(), 'linked_by' => $c->linker?->name, 'replaced_at' => $c->replaced_at?->toIso8601String(), 'replaced_by' => $c->replacer?->name, 'replace_reason' => $c->replace_reason,
        ])->all());
    }

    /** POST /containers/{container}/codes {code, reason?}: puts a pre-printed label on it. */
    public function link(Request $request, SampleContainer $container, TrackingCodes $codes): JsonResponse
    {
        $values = $request->validate(['code' => ['required', 'string', 'max:60'], 'reason' => ['nullable', 'string', 'max:500']], ['code.required' => 'Scan or type the code of the label.']);
        $codes->link($request->user(), $container, $values['code'], $values['reason'] ?? null);

        return ApiResponse::success($this->container(SampleContainer::query()->whereKey($container->id)), 'Label linked.');
    }

    /** POST /codes/{code}/replace {reason, with?} */
    public function replace(Request $request, TrackingCode $code, TrackingCodes $codes): JsonResponse
    {
        $values = $request->validate(['reason' => ['required', 'string', 'max:500'], 'with' => ['nullable', 'string', 'max:60']], ['reason.required' => 'Say why the code is replaced.']);
        $new = $codes->replace($request->user(), $code, $values['reason'], $values['with'] ?? null);

        return ApiResponse::success([...$this->container(SampleContainer::query()->whereKey($new->sample_container_id)), 'code' => ['id' => $new->id, 'text' => $new->code, 'status' => $new->status]], 'Code replaced. Print the new label.');
    }

    /** GET /codes/{code}/image?symbol=qr|barcode&format=svg|png: drawn here, never by an outside service. */
    public function image(Request $request, TrackingCode $code, Labels $labels): Response
    {
        $this->requireView('samples.print_labels');
        $values = $request->validate(['symbol' => ['required', Rule::in(['qr', 'barcode'])], 'format' => ['required', Rule::in(['svg', 'png'])]]);

        return response($labels->draw(['task' => 'symbol', ...$values, 'code' => $code->code, 'url' => LabelLayout::url($code->code)]), 200, [
            'Content-Type' => $values['format'] === 'svg' ? 'image/svg+xml' : 'image/png', 'Content-Disposition' => "attachment; filename=\"{$values['symbol']}.{$values['format']}\"",
            'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** GET /samples/{sample}/timeline?kinds[]=&container_id=&limit= */
    public function timeline(Request $request, Sample $sample, Timeline $timeline, TrackedContainer $present): JsonResponse
    {
        $values = $request->validate([...self::timelineRules(), 'limit' => ['nullable', 'integer', 'between:1,2000']]);
        $all = $timeline->of($sample, $values['kinds'] ?? null, isset($values['container_id']) ? (int) $values['container_id'] : null, CustodyAccess::of($this->access())->seesInternal($sample->project_id, ...$sample->containers()->pluck('laboratory_id')->all()), ! $this->access()->seesProject($sample->project_id));
        $containers = TrackedContainer::load($sample->containers()->withTrashed()->getQuery())->get();

        return $this->answer([
            'entries' => $all->take((int) ($values['limit'] ?? 50))->values()->all(),
            'containers' => $containers->map(fn (SampleContainer $c) => [...$present->row($c), 'can' => $present->can($c)])->all(),
        ], ['total' => $all->count(), 'timezone' => $timeline->timezone($sample), 'gap_hours' => in_array($sample->status, ContainerFilter::UNWATCHED, true) ? null : ContainerFilter::gapHours(), 'can_export' => RecordPolicy::managesCodes($this->access(), $sample->project_id), 'manages' => $this->access()->manages($sample->project_id)]);
    }

    /** GET /samples/{sample}/timeline/export?format=csv|pdf, with the same filters */
    public function export(Request $request, Sample $sample, Timeline $timeline, Labels $labels, ProjectHistory $history): AnyResponse
    {
        $values = $request->validate([...self::timelineRules(), 'format' => ['required', Rule::in(['csv', 'pdf'])]]);
        $zone = $timeline->timezone($sample);
        $all = $timeline->of($sample, $values['kinds'] ?? null, isset($values['container_id']) ? (int) $values['container_id'] : null);
        $titles = $all->mapWithKeys(fn (array $e) => [$e['key'] => $e['title'].' of '.Carbon::parse($e['at'])->setTimezone($zone)->format('Y-m-d H:i')]);
        $rows = $all->map(fn (array $e) => [
            Carbon::parse($e['at'])->setTimezone($zone)->format('Y-m-d H:i:s'), $zone, $e['title'], $e['container'] === null ? '' : (string) $e['container'], $e['person'] ?? '', $e['details'] ?? '',
            implode(' ', array_filter([$e['note'], ($e['corrects'] ?? null) === null ? null : '(corrects: '.($titles[$e['corrects']] ?? $e['corrects']).')', ($e['corrected_by'] ?? null) === null ? null : '(corrected later)'])),
        ])->all();
        $history->add($sample, 'timeline_exported', "Exported the timeline of {$sample->sample_code} as ".strtoupper($values['format']), null, ['entries' => count($rows)]);
        $name = str_replace(['/', '\\', '"'], '-', $sample->sample_code)."-timeline.{$values['format']}";
        if ($values['format'] === 'csv') {
            return Csv::download($name, ['date_time', 'time_zone', 'event', 'container', 'person', 'details', 'note'], $rows);
        }
        $pdf = $labels->draw(['task' => 'timeline', 'title' => "Timeline of {$sample->sample_code}", 'about' => ["Project: {$sample->project->name}", "Times are in {$zone}. Chain-of-custody record: what people recorded in MetalIndex.", 'Made on '.now()->setTimezone($zone)->format('Y-m-d H:i')." by {$request->user()->name}"],
            'footer' => "MetalIndex, {$sample->sample_code}", 'columns' => [['Date and time', 29], ['Event', 45], ['Container', 17], ['Person', 28], ['Details', 35], ['Note', 32]], 'rows' => array_map(fn (array $r) => [$r[0], $r[2], $r[3], $r[4], $r[5], $r[6]], $rows)]);

        return response($pdf, 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => "attachment; filename=\"{$name}\"", 'X-Content-Type-Options' => 'nosniff']);
    }

    /** @return array<string, list<mixed>> */
    private static function timelineRules(): array
    {
        return ['kinds' => ['nullable', 'array'], 'kinds.*' => [Rule::in(Timeline::KINDS)], 'container_id' => ['nullable', 'integer']];
    }

    /** @return array<string, mixed> */
    private function container($query): array
    {
        $this->access(fresh: true);
        $present = app(TrackedContainer::class);
        $container = TrackedContainer::load($query)->firstOrFail();

        return ['container' => $present->row($container), 'can' => $present->can($container), 'gap_hours' => ContainerFilter::gapHours()];
    }

    /** With the clock of the server, so that a wrong clock of the device does not matter. @param  array<string, mixed>  $meta */
    private function answer(mixed $data, array $meta = []): JsonResponse
    {
        return ApiResponse::success($data, meta: [...$meta, 'server_time' => now()->toIso8601String()]);
    }
}
