<?php

namespace App\Models;

use App\Enums\SampleType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a laboratory found out about its own method for one metal and sample type. Never copied from the published method. */
class MethodPerformance extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['laboratory_method_version_id', 'heavy_metal_id', 'sample_type', 'instrument_id', 'unit', 'basis', 'detection_limit', 'quantification_limit', 'range_min', 'range_max', 'recovery_percent', 'precision_percent', 'uncertainty_percent', 'determined_on', 'determined_how', 'document', 'entered_by'];

    protected function casts(): array
    {
        return ['sample_type' => SampleType::class, 'detection_limit' => 'decimal:10', 'quantification_limit' => 'decimal:10', 'range_min' => 'decimal:10', 'range_max' => 'decimal:10', 'recovery_percent' => 'decimal:3', 'precision_percent' => 'decimal:3', 'uncertainty_percent' => 'decimal:3', 'determined_on' => 'date'];
    }

    /** @return BelongsTo<LaboratoryMethodVersion, $this> */
    public function methodVersion(): BelongsTo
    {
        return $this->belongsTo(LaboratoryMethodVersion::class, 'laboratory_method_version_id');
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class, 'heavy_metal_id');
    }

    /** @return BelongsTo<Instrument, $this> */
    public function instrument(): BelongsTo
    {
        return $this->belongsTo(Instrument::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected function tenantParents(): array
    {
        return ['laboratory_method_version_id' => LaboratoryMethodVersion::class, 'heavy_metal_id' => HeavyMetal::class, 'instrument_id' => Instrument::class];
    }
}
