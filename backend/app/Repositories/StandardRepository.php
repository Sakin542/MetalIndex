<?php

namespace App\Repositories;

use App\Models\Standard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Data access for standards and their limits.
 */
class StandardRepository
{
    /**
     * @param  array{standard_type?: string, status?: string, authority?: string, metal_id?: int, medium?: string}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        $limitFilter = function ($q) use ($filters) {
            $q->when($filters['metal_id'] ?? null, fn ($q, $id) => $q->where('heavy_metal_id', $id))
                ->when($filters['medium'] ?? null, fn ($q, $medium) => $q->where('environmental_medium', $medium));
        };

        return Standard::query()
            ->withCount('limits')
            ->with(['limits' => fn ($q) => $q->with('heavyMetal')->tap($limitFilter)->orderBy('heavy_metal_id')])
            ->when($filters['standard_type'] ?? null, fn ($q, $type) => $q->where('standard_type', $type))
            ->when($filters['status'] ?? null, fn ($q, $status) => $q->where('status', $status))
            ->when($filters['authority'] ?? null, fn ($q, $authority) => $q->where('issuing_authority', $authority))
            ->when(isset($filters['metal_id']) || isset($filters['medium']), fn ($q) => $q->whereHas('limits', $limitFilter))
            ->orderBy('issuing_authority')
            ->orderBy('name')
            ->paginate($perPage)
            ->withQueryString();
    }
}
