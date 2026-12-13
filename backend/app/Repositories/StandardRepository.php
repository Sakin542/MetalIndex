<?php

namespace App\Repositories;

use App\Models\Standard;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Data access for guideline and background standards.
 */
class StandardRepository
{
    /**
     * @param  array{metal_id?: int|null, medium?: string|null, reference_type?: string|null, authority?: string|null}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Standard::query()
            ->with('metal')
            ->when($filters['metal_id'] ?? null, fn ($q, $metalId) => $q->where('metal_id', $metalId))
            ->when($filters['medium'] ?? null, fn ($q, $medium) => $q->where('medium', $medium))
            ->when($filters['reference_type'] ?? null, fn ($q, $type) => $q->where('reference_type', $type))
            ->when($filters['authority'] ?? null, fn ($q, $authority) => $q->where('authority', $authority))
            ->orderBy('metal_id')
            ->orderBy('medium')
            ->orderBy('authority')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function existsForMetal(int $metalId): bool
    {
        return Standard::where('metal_id', $metalId)->exists();
    }

    public function create(array $attributes): Standard
    {
        return Standard::create($attributes);
    }

    public function update(Standard $standard, array $attributes): Standard
    {
        $standard->update($attributes);

        return $standard;
    }

    public function delete(Standard $standard): void
    {
        $standard->delete();
    }
}
