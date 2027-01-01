<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a person found for one line of the completeness check of a report. */
class LaboratoryReportCheck extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['laboratory_report_id', 'item', 'answer', 'note', 'user_id'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_report_id' => LaboratoryReport::class];
    }
}
