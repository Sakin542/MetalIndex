<?php

namespace App\Http\Controllers\Api\V1\Tracking;

use App\Http\Controllers\Controller;
use App\Http\Requests\Tracking\CustodyRequest;
use App\Http\Responses\ApiResponse;
use App\Models\CustodyEvent;
use App\Models\SampleContainer;
use App\Services\Tracking\CheckLists;
use App\Services\Tracking\CustodyService;
use App\Services\Tracking\TrackingBoard;
use App\Support\Tenancy\TenantFiles;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Custody events: who had a container, where it was and how it looked. */
class CustodyController extends Controller
{
    public function __construct(private readonly CustodyService $custody) {}

    public function index(SampleContainer $container): JsonResponse
    {
        return ApiResponse::success($container->custodyEvents()->with(['user:id,name', 'container:id,organization_id,number'])->reorder()->latest('id')->limit(100)->get()->map(TrackingBoard::event(...))->all(), meta: ['server_time' => now()->toIso8601String()]);
    }

    public function store(CustodyRequest $request, SampleContainer $container): JsonResponse
    {
        $values = $request->validated();
        $event = $this->custody->record($request->user(), $container, CustodyRequest::values($values), isset($values['holder_seen']) ? (int) $values['holder_seen'] : null, $values['request_key'], $request->file('photo'));

        return ApiResponse::created($this->saved($event), "Saved: {$event->type->label()}.");
    }

    /** POST /custody-events/batch {items: [{container_id, holder_seen}], type, ...}: one action for many containers, with a result for each. */
    public function batch(Request $request): JsonResponse
    {
        $values = $request->validate([
            ...CustodyRequest::event(), 'items' => ['required', 'array', 'list', 'min:1', 'max:'.CheckLists::MAX_BATCH], 'items.*.container_id' => ['required', 'integer', 'distinct'], 'items.*.holder_seen' => ['nullable', 'integer'],
        ], ['type.required' => 'Choose what you did.', 'items.required' => 'Scan at least one container.']);
        $results = $this->custody->batch($request->user(), array_column(array_map(fn (array $i) => ['id' => (int) $i['container_id'], 'seen' => isset($i['holder_seen']) ? (int) $i['holder_seen'] : null], $values['items']), 'seen', 'id'), CustodyRequest::values($values), $values['request_key']);
        $done = count(array_filter($results, fn (array $r) => $r['ok']));

        return ApiResponse::success($results, "{$done} of ".count($results).' containers saved.', meta: ['done' => $done, 'failed' => count($results) - $done]);
    }

    /** POST /custody-events/{event}/correct: a new entry; the wrong one stays. */
    public function correct(Request $request, CustodyEvent $event): JsonResponse
    {
        $values = $request->validate([...CustodyRequest::details(), 'note' => ['required', 'string', 'max:1000'], 'did_not_happen' => ['sometimes', 'boolean'], 'request_key' => ['required', 'uuid']], ['note.required' => 'Say what was wrong.']);

        return ApiResponse::created($this->saved($this->custody->correct($request->user(), $event, CustodyRequest::values($values), $values['request_key'])), 'Correction saved.');
    }

    /** GET /custody-events/{event}/photo?size=thumb */
    public function photo(Request $request, CustodyEvent $event): StreamedResponse
    {
        abort_if($event->photo_path === null, 404);

        return TenantFiles::picture($request->query('size') === 'thumb' ? $event->photo_thumbnail_path : $event->photo_path);
    }

    /** @return array<string, mixed> */
    private function saved(CustodyEvent $event): array
    {
        $container = TrackedContainer::load(SampleContainer::query()->withTrashed()->whereKey($event->sample_container_id))->firstOrFail();

        return ['event' => TrackingBoard::event($event->load(['user:id,name', 'container:id,organization_id,number'])), 'container' => app(TrackedContainer::class)->row($container)];
    }
}
