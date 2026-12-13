<?php

namespace App\Repositories;

use App\Models\Metal;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Data access for metals. Services call this instead of building Eloquent
 * queries themselves, so query logic lives in one place.
 */
class MetalRepository
{
    /**
     * @param  array{search?: string|null}  $filters
     */
    public function paginate(array $filters, int $perPage): LengthAwarePaginator
    {
        return Metal::query()
            ->withCount('standards')
            ->when($filters['search'] ?? null, function ($query, string $search) {
                $term = '%'.addcslashes($search, '%_\\').'%';
                $query->where(fn ($q) => $q->where('symbol', 'like', $term)->orWhere('name', 'like', $term));
            })
            ->orderBy('atomic_number')
            ->paginate($perPage)
            ->withQueryString();
    }

    public function create(array $attributes): Metal
    {
        return Metal::create($attributes);
    }

    public function update(Metal $metal, array $attributes): Metal
    {
        $metal->update($attributes);

        return $metal;
    }

    public function delete(Metal $metal): void
    {
        $metal->delete();
    }
}
