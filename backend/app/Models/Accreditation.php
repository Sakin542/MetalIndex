<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\InLaboratory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A certificate. What it covers is in its scope lines, and whether it still counts in the checks of people. */
class Accreditation extends Model
{
    use BelongsToOrganization, HasVersion, InLaboratory;

    protected $fillable = ['laboratory_id', 'accreditation_body_id', 'standard', 'certificate_number', 'issued_on', 'expires_on', 'public_url', 'marks', 'note', 'created_by', 'request_key'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['issued_on' => 'date', 'expires_on' => 'date', 'version' => 'integer'];
    }

    /** @return BelongsTo<AccreditationBody, $this> */
    public function body(): BelongsTo
    {
        return $this->belongsTo(AccreditationBody::class, 'accreditation_body_id');
    }

    /** @return HasMany<AccreditationScopeLine, $this> */
    public function lines(): HasMany
    {
        return $this->hasMany(AccreditationScopeLine::class);
    }

    /** @return HasMany<AccreditationCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(AccreditationCheck::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class, 'accreditation_body_id' => AccreditationBody::class];
    }
}
