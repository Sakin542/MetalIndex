<?php

namespace App\Services;

use App\Exceptions\ApiException;
use App\Models\Metal;
use App\Repositories\MetalRepository;
use App\Repositories\StandardRepository;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;

/**
 * Business logic for metals. Controllers stay thin and only translate
 * between HTTP and these methods.
 */
class MetalService
{
    public function __construct(
        private readonly MetalRepository $metals,
        private readonly StandardRepository $standards,
    ) {}

    public function list(array $filters, int $perPage): LengthAwarePaginator
    {
        return $this->metals->paginate($filters, $perPage);
    }

    /**
     * Creates a metal together with any standards supplied for it.
     *
     * Runs in one transaction: if any standard fails to save (for example a
     * duplicate), the metal is rolled back too and nothing is stored.
     */
    public function create(array $data): Metal
    {
        return DB::transaction(function () use ($data) {
            $standards = Arr::pull($data, 'standards', []);

            $metal = $this->metals->create($data);

            foreach ($standards as $standard) {
                $this->standards->create([...$standard, 'metal_id' => $metal->id]);
            }

            return $metal->load('standards');
        });
    }

    public function update(Metal $metal, array $data): Metal
    {
        return $this->metals->update($metal, $data)->load('standards');
    }

    /**
     * @throws ApiException when standards still reference the metal
     */
    public function delete(Metal $metal): void
    {
        // Friendly check; the RESTRICT foreign key is the safety net for races.
        if ($this->standards->existsForMetal($metal->id)) {
            throw ApiException::conflict(
                "{$metal->name} cannot be deleted because standards still reference it. Delete those standards first."
            );
        }

        $this->metals->delete($metal);
    }
}
