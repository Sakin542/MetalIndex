<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A container whose results are in a report. */
class LaboratoryReportItem extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['laboratory_report_id', 'sample_container_id', 'sample_id', 'sample_transfer_id'];

    /** @return BelongsTo<LaboratoryReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(LaboratoryReport::class, 'laboratory_report_id');
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id');
    }

    /** @return BelongsTo<SampleTransfer, $this> */
    public function transfer(): BelongsTo
    {
        return $this->belongsTo(SampleTransfer::class, 'sample_transfer_id');
    }

    protected function tenantParents(): array
    {
        return ['laboratory_report_id' => LaboratoryReport::class, 'sample_container_id' => SampleContainer::class, 'sample_id' => Sample::class, 'sample_transfer_id' => SampleTransfer::class];
    }
}
