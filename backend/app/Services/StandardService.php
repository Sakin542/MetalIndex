<?php

namespace App\Services;

use App\Models\Standard;
use App\Repositories\StandardRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Business logic for guideline and background standards.
 */
class StandardService
{
    public function __construct(private readonly StandardRepository $standards) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->standards->paginate($filters, $perPage);
    }

    public function create(array $data): Standard
    {
        return $this->standards->create($data)->load('metal');
    }

    public function update(Standard $standard, array $data): Standard
    {
        return $this->standards->update($standard, $data)->load('metal');
    }

    public function delete(Standard $standard): void
    {
        $this->standards->delete($standard);
    }
}
