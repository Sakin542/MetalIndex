<?php

namespace Database\Factories;

use App\Enums\QaqcRecordType;
use App\Enums\QaqcResultStatus;
use App\Models\Laboratory;
use App\Models\QAQCRecord;
use App\Models\User;

/**
 * Test data only; never used by seeders.
 *
 * @extends TenantFactory<QAQCRecord>
 */
class QAQCRecordFactory extends TenantFactory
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
