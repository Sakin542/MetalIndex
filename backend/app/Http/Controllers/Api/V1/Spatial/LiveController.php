<?php

namespace App\Http\Controllers\Api\V1\Spatial;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Services\Spatial\LiveChannels;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The WebSocket connection of the browser. */
class LiveController extends Controller
{
    /** GET /broadcasting/config: NULL when no WebSocket server is set up; then the pages ask by themselves. */
    public function config(): JsonResponse
    {
        $live = config('spatial.live');

        return ApiResponse::success(['live' => config('broadcasting.default') === 'reverb' && $live['key'] !== null && $live['host'] !== null ? $live : null]);
    }

    /** POST /broadcasting/auth {socket_id, channel_name}: signs the request to listen, with the same checks as the API. */
    public function authorize(Request $request, LiveChannels $channels): JsonResponse
    {
        $values = $request->validate(['socket_id' => ['required', 'string', 'regex:/^\d+\.\d+$/D'], 'channel_name' => ['required', 'string', 'max:200']]);
        $signed = $channels->authorize($request->user(), $values['channel_name'], $values['socket_id']);

        return $signed === null ? ApiResponse::error('You may not listen to this channel.', 403) : ApiResponse::success($signed);
    }
}
