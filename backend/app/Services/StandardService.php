<?php

namespace App\Services;

use App\Models\Standard;
use App\Repositories\StandardRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Read access to standards and their limits.
 */
class StandardService
{
    public function __construct(private readonly StandardRepository $standards) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->standards->paginate($filters, $perPage);
    }

    public function withLimits(Standard $standard): Standard
    {
        return $standard->load(['limits' => fn ($q) => $q->with('heavyMetal')->orderBy('heavy_metal_id')]);
    }
}
