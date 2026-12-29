<?php

namespace App\Http\Controllers\Api\V1\Samples;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\SavedFilter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** The own saved filters of the list of samples. */
class SavedFilterController extends Controller
{
    private const MAX = 30;

    public function index(Request $request): JsonResponse
    {
        return ApiResponse::success($this->own($request)->orderBy('name')->get()->map->only(['id', 'name', 'query'])->all());
    }

    /** The same name replaces the filter. */
    public function store(Request $request): JsonResponse
    {
        $values = $request->validate(['name' => ['required', 'string', 'max:60'], 'query' => ['required', 'string', 'max:1000', 'regex:/^[A-Za-z0-9_=&%.,+-]+$/D']]);
        $this->own($request)->count() < self::MAX || throw ApiException::conflict('You can save '.self::MAX.' filters. Delete one first.');
        $filter = SavedFilter::query()->updateOrCreate(['user_id' => $request->user()->getKey(), 'list' => 'samples', 'name' => $values['name']], ['query' => $values['query']]);

        return ApiResponse::created($filter->only(['id', 'name', 'query']), 'Filter saved.');
    }

    public function destroy(Request $request, int $filter): JsonResponse
    {
        $this->own($request)->findOrFail($filter)->delete();

        return ApiResponse::success(message: 'Filter deleted.');
    }

    private function own(Request $request)
    {
        return SavedFilter::query()->where('user_id', $request->user()->getKey())->where('list', 'samples');
    }
}
