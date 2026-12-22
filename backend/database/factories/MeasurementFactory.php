<?php

namespace Database\Factories;

use App\Enums\MeasurementStatus;
use App\Enums\ValidationStatus;
use App\Models\AnalyticalMethod;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\Measurement;
use App\Models\Sample;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<Measurement>
 */
class MeasurementFactory extends Factory
{
    protected $model = Measurement::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sample_id' => Sample::factory(),
            'heavy_metal_id' => HeavyMetal::factory(),
            'laboratory_id' => Laboratory::factory(),
            'analytical_method_id' => AnalyticalMethod::factory(),
            'measured_value' => (string) fake()->randomFloat(6, 0, 1),
            'unit' => 'mg/L',
            'measurement_date' => fake()->dateTimeBetween('-6 months', 'now')->format('Y-m-d'),
            'analyst_id' => User::factory(),
            'measurement_status' => MeasurementStatus::Completed,
            'validation_status' => ValidationStatus::Pending,
        ];
    }

    public function approved(): static
    {
        return $this->state(fn () => [
            'validation_status' => ValidationStatus::Approved,
            'validated_by' => User::factory(),
            'validated_at' => now(),
        ]);
    }
}
