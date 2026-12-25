<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\HeavyMetal;
use App\Repositories\MetalRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;

/**
 * Business logic for the heavy-metal catalogue. Controllers stay thin and
 * only translate between HTTP and these methods.
 */
class MetalService
{
    public function __construct(private readonly MetalRepository $metals) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->metals->paginate($filters, $perPage);
    }

    public function create(array $data): HeavyMetal
    {
        return $this->metals->create($data);
    }

    public function update(HeavyMetal $metal, array $data): HeavyMetal
    {
        return $this->metals->update($metal, $data);
    }

    /**
     * @throws ApiException when standards or measurements still reference the metal
     */
    public function delete(HeavyMetal $metal): void
    {
        // Friendly check; the RESTRICT foreign keys are the safety net for races.
        if ($this->metals->isUsed($metal)) {
            throw ApiException::conflict("{$metal->name} cannot be deleted because standard limits or measurements reference it. Deactivate it instead.");
        }

        $this->metals->delete($metal);
    }
}
