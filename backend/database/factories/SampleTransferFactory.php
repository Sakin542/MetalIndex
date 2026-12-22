<?php

namespace Database\Factories;

use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<SampleTransfer>
 */
class SampleTransferFactory extends Factory
{
    protected $model = SampleTransfer::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sample_id' => Sample::factory(),
            'transferred_by' => User::factory(),
            'from_location' => 'Field',
            'to_location' => 'Laboratory',
            'transfer_date' => now(),
        ];
    }
}
