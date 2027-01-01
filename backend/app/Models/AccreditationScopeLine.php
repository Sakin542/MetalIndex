<?php

namespace App\Models;

use App\Enums\SampleType;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One test that a certificate covers, as the scope document says it. It gets a last day and is never deleted. */
class AccreditationScopeLine extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['accreditation_id', 'heavy_metal_id', 'sample_type', 'analytical_method_id', 'laboratory_method_id', 'wording', 'range', 'location', 'from_on', 'until_on', 'entered_by'];

    protected function casts(): array
    {
        return ['sample_type' => SampleType::class, 'from_on' => 'date', 'until_on' => 'date'];
    }

    /** @return BelongsTo<Accreditation, $this> */
    public function accreditation(): BelongsTo
    {
        return $this->belongsTo(Accreditation::class);
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function metal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class, 'heavy_metal_id');
    }

    /** @return BelongsTo<AnalyticalMethod, $this> */
    public function published(): BelongsTo
    {
        return $this->belongsTo(AnalyticalMethod::class, 'analytical_method_id');
    }

    /** @return BelongsTo<LaboratoryMethod, $this> */
    public function laboratoryMethod(): BelongsTo
    {
        return $this->belongsTo(LaboratoryMethod::class);
    }

    /** @return BelongsTo<User, $this> */
    public function enterer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'entered_by');
    }

    protected function tenantParents(): array
    {
        return ['accreditation_id' => Accreditation::class, 'heavy_metal_id' => HeavyMetal::class, 'analytical_method_id' => AnalyticalMethod::class, 'laboratory_method_id' => LaboratoryMethod::class];
    }
}
