<?php

namespace App\Repositories;

use App\Models\HeavyMetal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Data access for the heavy-metal catalogue.
 */
class MetalRepository
{
    /**
     * @param  array{search?: string|null, is_active?: bool|null}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return HeavyMetal::query()
            ->withCount('standardLimits')
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('symbol', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->when(array_key_exists('is_active', $filters), fn ($q) => $q->where('is_active', (bool) $filters['is_active']))
            ->orderByRaw('atomic_number IS NULL')
            ->orderBy('atomic_number')
            ->orderBy('symbol')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $attributes): HeavyMetal
    {
        return HeavyMetal::create($attributes);
    }

    public function update(HeavyMetal $metal, array $attributes): HeavyMetal
    {
        $metal->update($attributes);

        return $metal;
    }

    public function hasStandardLimits(HeavyMetal $metal): bool
    {
        return $metal->standardLimits()->exists();
    }

    public function hasMeasurements(HeavyMetal $metal): bool
    {
        return $metal->measurements()->exists();
    }

    public function delete(HeavyMetal $metal): void
    {
        $metal->delete();
    }
}
