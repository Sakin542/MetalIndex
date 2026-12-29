<?php

namespace App\Models\Concerns;

use App\Models\Sample;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Belongs to one sample and follows its access. */
trait PartOfSample
{
    use BelongsToOrganization, BelongsToProject;

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    protected static function projectThrough(): array
    {
        return ['sample'];
    }

    protected function tenantParents(): array
    {
        return ['sample_id' => Sample::class];
    }
}
