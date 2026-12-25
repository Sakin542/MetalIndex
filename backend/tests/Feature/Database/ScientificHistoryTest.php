<?php

namespace Tests\Feature\Database;

use App\Enums\CalculationStatus;
use App\Enums\ValidationStatus;
use App\Exceptions\ApiExceptionRenderer;
use App\Exceptions\ImmutableRecordException;
use App\Models\ActivityLog;
use App\Models\AnalysisVersion;
use App\Models\DatasetVersion;
use App\Models\IndexResult;
use App\Models\Measurement;
use App\Models\Organization;
use App\Models\QAQCRecord;
use App\Models\Sample;
use App\Models\SampleTransfer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Scientific records cannot be silently changed or deleted.
 */
class ScientificHistoryTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->useOrganization(Organization::factory()->create());
    }

    public function test_measurements_keep_the_reported_value_and_unit_exactly(): void
    {
        $measurement = Measurement::factory()->create([
            'measured_value' => '0.0012345678',
            'unit' => 'ug/L',
            'detection_limit' => '0.0001000000',
        ]);

        $fresh = $measurement->fresh();
        $this->assertSame('0.0012345678', $fresh->measured_value, 'No float rounding');
        $this->assertSame('ug/L', $fresh->unit, 'No unit conversion');
    }

    public function test_values_below_detection_limit_stay_null_not_zero(): void
    {
        $measurement = Measurement::factory()->create(['measured_value' => null, 'value_qualifier' => '<LOD', 'detection_limit' => '0.0005']);

        $this->assertNull($measurement->fresh()->measured_value);
        $this->assertSame('<LOD', $measurement->fresh()->value_qualifier);
    }

    public function test_pending_measurements_can_still_be_corrected(): void
    {
        $measurement = Measurement::factory()->create(['measured_value' => '1.0']);

        $measurement->update(['measured_value' => '1.1']);

        $this->assertSame('1.1000000000', $measurement->fresh()->measured_value);
    }

    public function test_approved_measurements_are_frozen(): void
    {
        $measurement = Measurement::factory()->approved()->create(['measured_value' => '0.5']);

        $measurement->update(['remarks' => 'Re-checked, no change.']); // still allowed

        $this->expectException(ImmutableRecordException::class);
        $measurement->update(['measured_value' => '0.4']);
    }

    public function test_approved_measurements_cannot_be_deleted(): void
    {
        $measurement = Measurement::factory()->approved()->create();

        try {
            $measurement->delete();
            $this->fail('Approved measurement was deleted.');
        } catch (ImmutableRecordException $e) {
            $this->assertSame(409, app(ApiExceptionRenderer::class)->render($e)->getStatusCode());
        }

        $this->assertModelExists($measurement);
    }

    public function test_samples_with_measurements_cannot_be_hard_deleted(): void
    {
        $measurement = Measurement::factory()->create();

        $this->expectException(QueryException::class);
        Sample::whereKey($measurement->sample_id)->forceDelete();
    }

    public function test_index_results_are_only_ever_superseded(): void
    {
        $result = IndexResult::factory()->create(['result_value' => '42.5']);

        $result->update(['calculation_status' => CalculationStatus::Superseded]);
        $this->assertSame(CalculationStatus::Superseded, $result->fresh()->calculation_status);

        $this->expectException(ImmutableRecordException::class);
        $result->update(['result_value' => '40']);
    }

    public function test_new_methodology_versions_add_results_instead_of_overwriting(): void
    {
        $v1 = IndexResult::factory()->create(['methodology_version' => '1.0']);
        IndexResult::factory()->create([
            'analysis_id' => $v1->analysis_id,
            'pollution_index_id' => $v1->pollution_index_id,
            'methodology_version' => '1.1',
        ]);

        $this->assertSame(2, IndexResult::where('analysis_id', $v1->analysis_id)->count());
    }

    public function test_versions_and_audit_logs_are_append_only(): void
    {
        foreach ([DatasetVersion::factory()->create(), AnalysisVersion::factory()->create(), ActivityLog::factory()->create()] as $record) {
            try {
                $record->delete();
                $this->fail(class_basename($record).' was deleted.');
            } catch (ImmutableRecordException) {
                $this->assertModelExists($record);
            }
        }

        $this->expectException(ImmutableRecordException::class);
        DatasetVersion::first()->update(['checksum' => str_repeat('0', 64)]);
    }

    public function test_custody_transfers_can_only_be_completed_once(): void
    {
        $receiver = User::factory()->create();
        $transfer = SampleTransfer::factory()->create();

        $transfer->update(['received_by' => $receiver->id, 'sample_condition' => 'Intact']);

        $this->expectException(ImmutableRecordException::class);
        $transfer->update(['to_location' => 'Somewhere else']);
    }

    public function test_reviewed_qaqc_evidence_is_frozen(): void
    {
        $record = QAQCRecord::factory()->create(['observed_value' => '0.001']);
        $record->update(['reviewed_at' => now(), 'result_status' => 'pass']);

        $record->update(['remarks' => 'Within acceptance criteria.']); // review fields stay editable

        $this->expectException(ImmutableRecordException::class);
        $record->update(['observed_value' => '0.002']);
    }

    public function test_approval_is_traceable(): void
    {
        $measurement = Measurement::factory()->approved()->create();

        $this->assertSame(ValidationStatus::Approved, $measurement->validation_status);
        $this->assertNotNull($measurement->validator);
        $this->assertNotNull($measurement->validated_at);
    }
}
