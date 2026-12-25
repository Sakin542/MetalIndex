<?php

namespace Database\Factories;

use App\Enums\InstrumentStatus;
use App\Models\Instrument;
use App\Models\Laboratory;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<Instrument>
 */
class InstrumentFactory extends TenantFactory
{
    protected $model = Instrument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'laboratory_id' => Laboratory::factory(),
            'name' => 'Test instrument',
            'instrument_code' => 'INS-'.fake()->unique()->numerify('#####'),
            'instrument_type' => 'ICP-MS',
            'operational_status' => InstrumentStatus::Operational,
        ];
    }
}
