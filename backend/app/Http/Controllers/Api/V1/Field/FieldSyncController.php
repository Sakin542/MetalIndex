<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Field\SyncBatchRequest;
use App\Http\Responses\ApiResponse;
use App\Models\FieldDevice;
use App\Models\FieldSession;
use App\Models\Project;
use App\Policies\RecordPolicy;
use App\Services\Access\ActivityLogger;
use App\Services\Field\FieldDevices;
use App\Services\Field\FieldPhotos;
use App\Services\Field\FieldSync;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/** What phones send, and the phones themselves. */
class FieldSyncController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly FieldSync $sync, private readonly FieldDevices $devices, private readonly FieldPhotos $photos)
    {
        parent::__construct($activity);
    }

    /** POST /sync/batch */
    public function batch(SyncBatchRequest $request): JsonResponse
    {
        $device = $this->devices->of($request, $request->validated('device'));
        $items = $request->items();
        $this->devices->contact($device, Carbon::parse($request->validated('sent_at')), $request->validated('visits'));
        $results = $items === [] ? [] : $this->sync->batch($request->user(), $device, $items);
        $counts = array_count_values(array_column($results, 'status'));
        $results === [] || $this->activity->log('field', 'field_synced', 'Sent '.count($results).' field '.(count($results) === 1 ? 'record' : 'records'), null, null, [...$counts, 'device' => $device->name]);

        return ApiResponse::success(['results' => $results, 'server_time' => now()->toIso8601String()]);
    }

    /** POST /sync/status {device, keys}: what became of records whose answer got lost. */
    public function status(Request $request): JsonResponse
    {
        $values = $request->validate(['device' => ['required', 'uuid'], 'keys' => ['present', 'array', 'list', 'max:500'], 'keys.*' => ['uuid']]);
        $this->devices->of($request, $values['device']);

        return ApiResponse::success(['results' => $this->sync->answers($request->user(), $values['keys']), 'server_time' => now()->toIso8601String()]);
    }

    /** POST /sync/photos: starts an upload, or says how much of it is here. */
    public function startPhoto(Request $request): JsonResponse
    {
        $values = $request->validate(['device' => ['required', 'uuid'], ...SyncBatchRequest::item('', ['photo'])]);
        $item = [...$values, 'visit_id' => (int) $values['visit_id'], 'key' => strtolower($values['key']), 'uuid' => strtolower($values['uuid']), 'values' => $request->input('values')];

        return ApiResponse::success($this->photos->start($request->user(), $this->devices->of($request, $values['device']), $item));
    }

    /** PATCH /sync/photos/{key}?device=&offset=: the next piece, as the body of the request. */
    public function appendPhoto(Request $request, string $key): JsonResponse
    {
        $values = validator($request->query(), ['device' => ['required', 'uuid'], 'offset' => ['required', 'integer', 'min:0']])->validate();

        return ApiResponse::success($this->photos->append($request->user(), $this->devices->of($request, $values['device']), strtolower($key), (int) $values['offset'], (string) $request->getContent()));
    }

    /** GET /field/devices: the own phones. */
    public function devices(Request $request): JsonResponse
    {
        return ApiResponse::success(FieldDevice::query()->where('user_id', $request->user()->id)->latest('last_sync_at')->get()->map(self::row(...))->all());
    }

    /** POST /field/devices/{device}/block {blocked}: "Sign out this device". */
    public function block(Request $request, FieldDevice $device): JsonResponse
    {
        $blocked = (bool) $request->validate(['blocked' => ['required', 'boolean']])['blocked'];
        $access = $this->access();
        $manages = $access->runsOrganization() || Project::query()->visibleTo($request->user())->whereIn('id', FieldSession::query()->where('field_device_id', $device->id)->select('project_id'))->pluck('id')->contains(fn (int $id) => RecordPolicy::monitors($access, $id));
        $owns = $device->user_id === $request->user()->id;
        $manages || $owns || abort(404);
        // Whoever holds a stolen phone must not let it in again.
        $blocked || $manages || throw ApiException::forbidden('A Project Manager can allow this device again.');
        $this->devices->block($request->user(), $device->load('user'), $blocked);

        return ApiResponse::success(self::row($device->refresh()), $blocked ? 'The device was signed out.' : 'The device can be used again.');
    }

    /** @return array<string, mixed> */
    private static function row(FieldDevice $d): array
    {
        return ['id' => $d->id, 'uuid' => $d->uuid, 'name' => $d->name, 'last_sync_at' => $d->last_sync_at?->toIso8601String(), 'signed_out' => $d->blocked_at !== null];
    }
}
