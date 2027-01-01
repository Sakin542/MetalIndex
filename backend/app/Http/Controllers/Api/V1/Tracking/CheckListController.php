<?php

namespace App\Http\Controllers\Api\V1\Tracking;

use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\CheckList;
use App\Models\CheckListItem;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Policies\RecordPolicy;
use App\Services\Tracking\CheckLists;
use App\Support\Tracking\ContainerFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Lists that people scan into together: check lists, and the lists of a batch scan. */
class CheckListController extends ResearchController
{
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->requireView('samples.view');
        $kind = $request->validate(['kind' => ['nullable', Rule::in([CheckLists::CHECK, CheckLists::BATCH])]])['kind'] ?? CheckLists::CHECK;
        $page = CheckList::query()->where('project_id', $project->id)->where('kind', $kind)->with('creator:id,name')->orderByDesc('id')
            ->withCount(['items as expected_count' => fn ($q) => $q->where('is_expected', true), 'items as found_count' => fn ($q) => $q->where('is_expected', true)->whereNotNull('found_at'), 'items as unexpected_count' => fn ($q) => $q->where('is_expected', false)])->paginate(15);

        return ApiResponse::success($page->getCollection()->map(fn (CheckList $l) => [...$this->row($l), 'counts' => ['expected' => $l->expected_count, 'found' => $l->found_count, 'missing' => $l->expected_count - $l->found_count, 'unexpected' => $l->unexpected_count]])->all(),
            meta: ['current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(), 'from' => $page->firstItem(), 'to' => $page->lastItem()]);
    }

    /** POST /projects/{project}/check-lists {kind, name, expected?: filter, request_key} */
    public function store(Request $request, Project $project, CheckLists $lists): JsonResponse
    {
        $expected = array_combine(array_map(fn (string $key) => "expected.{$key}", array_keys(ContainerFilter::rules())), ContainerFilter::rules());
        $values = $request->validate(['kind' => ['required', Rule::in([CheckLists::CHECK, CheckLists::BATCH])], 'name' => ['required', 'string', 'max:100'], 'expected' => ['nullable', 'array'], ...$expected, 'request_key' => ['required', 'uuid']], ['name.required' => 'Give the list a name.']);
        $list = $lists->create($request->user(), $project, $values['kind'], $values['name'], $values['expected'] ?? null, $values['request_key']);

        return ApiResponse::created($this->detail($list), 'List started.');
    }

    public function show(CheckList $list): JsonResponse
    {
        return ApiResponse::success($this->detail($list), meta: ['server_time' => now()->toIso8601String()]);
    }

    /** POST /check-lists/{list}/scans {code} */
    public function scan(Request $request, CheckList $list, CheckLists $lists): JsonResponse
    {
        $code = $request->validate(['code' => ['required', 'string', 'max:300']])['code'];
        ['result' => $result, 'container' => $container, 'message' => $message] = $lists->scan($request->user(), $list, $code);

        return ApiResponse::success(['result' => $result, 'container' => $container === null ? null : ['id' => $container->id, 'number' => $container->number, 'sample_code' => $container->sample->sample_code], 'list' => $this->detail($list->refresh())], $message);
    }

    public function remove(Request $request, CheckList $list, int $container, CheckLists $lists): JsonResponse
    {
        $lists->remove($request->user(), $list, $container);

        return ApiResponse::success($this->detail($list->refresh()), 'Scan removed.');
    }

    public function close(Request $request, CheckList $list, CheckLists $lists): JsonResponse
    {
        $lists->close($request->user(), $list);

        return ApiResponse::success($this->detail($list->refresh()), 'List closed.');
    }

    /** @return array<string, mixed> */
    private function row(CheckList $list): array
    {
        return [
            ...$list->only(['id', 'project_id', 'kind', 'name', 'status', 'version']), 'created_by' => $list->creator->name, 'created_at' => $list->created_at->toIso8601String(), 'closed_at' => $list->closed_at?->toIso8601String(),
            'can' => ['scan' => $list->status === 'open' && app(RecordPolicy::class)->abilities($this->access(), $list)['update']],
        ];
    }

    /** @return array<string, mixed> */
    private function detail(CheckList $list): array
    {
        $items = $list->items()->with(['finder:id,name', 'container:id,organization_id,sample_id,number,type,holder_id,last_location,last_condition,deleted_at', 'container.holder:id,name', 'container.sample' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'project_id', 'sample_code', 'sample_type', 'status'])])
            ->orderBy('id')->get();
        // An analyst does not see every sample of the project; the number stays right.
        $visible = $list->project_id === null ? SampleContainer::query()->withTrashed()->visibleTo($this->user()) : ContainerFilter::query($this->user(), Project::query()->withTrashed()->findOrFail($list->project_id), []);
        $seen = $list->items()->whereIn('sample_container_id', $visible->select('sample_containers.id'))->pluck('id')->flip();

        return [
            ...$this->row($list->loadMissing(['creator:id,name', 'place:id,organization_id,laboratory_id,path'])), 'place' => $list->place?->only(['id', 'path']), 'counts' => CheckLists::counts($list), 'hidden' => $items->count() - $seen->count(),
            'items' => $items->filter(fn (CheckListItem $i) => isset($seen[$i->id]))->map(fn (CheckListItem $i) => [
                'container_id' => $i->sample_container_id, 'number' => $i->container->number, 'type' => $i->container->type, 'sample_id' => $i->container->sample_id, 'sample_code' => $i->container->sample->sample_code,
                'sample_type' => $i->container->sample->sample_type->value, 'status' => $i->container->sample->status->value, 'holder' => $i->container->holder?->only(['id', 'name']), 'last_location' => $i->container->last_location,
                'expected' => $i->is_expected, 'found_at' => $i->found_at?->toIso8601String(), 'found_by' => $i->finder?->name,
            ])->values()->all(),
        ];
    }
}
