<?php

namespace App\Models;

use App\Enums\LaboratoryState;
use App\Enums\LaboratoryType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Services\Laboratory\LaboratoryAccess;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * An analytical laboratory belonging to an organization.
 */
class Laboratory extends Model
{
    use BelongsToOrganization, HasFactory, HasVersion, SoftDeletes;

    /** Whom to ask about what. */
    public const CONTACTS = ['samples', 'reports', 'quality'];

    protected $fillable = [
        'name',
        'laboratory_code',
        'accreditation_number',
        'accreditation_body',
        'email',
        'phone',
        'address',
        'city',
        'country',
        'status', 'temperature_min', 'temperature_max', 'sample_number_format',
        'name_bn', 'type', 'registration_number', 'latitude', 'longitude', 'website', 'timezone', 'opening_hours', 'sample_types', 'delivery_instructions', 'contacts',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'status' => 'active',
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'status' => LaboratoryState::class, 'type' => LaboratoryType::class, 'sample_types' => 'array', 'contacts' => 'array', 'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'version' => 'integer',
            'temperature_min' => 'decimal:2', 'temperature_max' => 'decimal:2',
        ];
    }

    /** Dates of a laboratory are days where it is. */
    public function zone(): string
    {
        return $this->timezone ?? app(OrganizationSettingsService::class)->preferences(TenantContext::current()->organization())['timezone'];
    }

    public function today(): string
    {
        return $this->dayOf(now());
    }

    /** The day it was there at this moment. */
    public function dayOf(\DateTimeInterface $moment): string
    {
        return Carbon::instance($moment)->setTimezone($this->zone())->toDateString();
    }

    /** @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        LaboratoryAccess::for($user)->limit($query, $query->qualifyColumn('id'));
    }

    /** One that the person does not see answers 404. */
    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = Auth::user();
        $query = parent::resolveRouteBindingQuery($query, $value, $field);

        return $user instanceof User ? $query->visibleTo($user) : $query->whereRaw('1 = 0');
    }

    /** Everybody who was ever in it. @return HasMany<LaboratoryMember, $this> */
    public function members(): HasMany
    {
        return $this->hasMany(LaboratoryMember::class);
    }

    /** With an account, and not ended. @return HasMany<LaboratoryMember, $this> */
    public function openMembers(): HasMany
    {
        return $this->members()->whereNotNull('open_user_id');
    }

    /** @return HasMany<LaboratoryMethod, $this> */
    public function methods(): HasMany
    {
        return $this->hasMany(LaboratoryMethod::class);
    }

    /** @return HasMany<Accreditation, $this> */
    public function accreditations(): HasMany
    {
        return $this->hasMany(Accreditation::class);
    }

    /** @return HasMany<Instrument, $this> */
    public function instruments(): HasMany
    {
        return $this->hasMany(Instrument::class);
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    /** @return HasMany<QAQCRecord, $this> */
    public function qaqcRecords(): HasMany
    {
        return $this->hasMany(QAQCRecord::class);
    }
}
