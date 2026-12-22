<?php

namespace Database\Factories;

use App\Enums\QaqcRecordType;
use App\Enums\QaqcResultStatus;
use App\Models\Laboratory;
use App\Models\QAQCRecord;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Test data only; never used by seeders.
 *
 * @extends Factory<QAQCRecord>
 */
class QAQCRecordFactory extends Factory
{
    protected $model = QAQCRecord::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'laboratory_id' => Laboratory::factory(),
            'analyst_id' => User::factory(),
            'record_type' => QaqcRecordType::Blank,
            'parameter' => 'Method blank',
            'result_status' => QaqcResultStatus::Pending,
        ];
    }
}
