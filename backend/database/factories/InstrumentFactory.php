<?php

namespace Database\Factories;

use App\Enums\InstrumentStatus;
use App\Models\Instrument;
use App\Models\Laboratory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Instrument>
 */
class InstrumentFactory extends Factory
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
