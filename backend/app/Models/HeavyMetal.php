<?php

namespace App\Models;

use App\Enums\MetalField;
use App\Enums\MetalState;
use App\Enums\MetalType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A metal or metalloid that can be measured (Pb, Cd, As, ...), or a form of one (chromium VI).
 * Without an organization it is a standard metal, the same for everybody. With one it
 * belongs to that organization, and nobody else sees it.
 *
 * Write it only through MetalRecorder: that keeps sources, versions and history together.
 *
 * STEP 03 called this table `metals`; it was renamed, keeping every ID.
 */
class HeavyMetal extends Model
{
    use BelongsToOrganization, HasFactory, HasVersion, SoftDeletes;

    /** Beside Cr, which is total chromium. It is kept in another way and for a shorter time, so only its own rules count. */
    public const CHROMIUM_VI = 'CrVI';

    /** What a page needs to show and name a metal; organization_id and state belong to every partial read. */
    public const BRIEF = ['id', 'organization_id', 'parent_id', 'symbol', 'name', 'state'];

    protected $table = 'heavy_metals';

    protected $fillable = [
        'name',
        'name_bn',
        'symbol',
        'atomic_number',
        'cas_number',
        'atomic_mass',
        'type',
        'parent_id',
        'state',
        'default_units',
        'chemical_group',
        'description',
        'is_active',
    ];

    /**
     * Same defaults as the database columns, so new models are complete before a reload.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'is_active' => true,
        'state' => 'active',
        'type' => 'metal',
        'version' => 1,
    ];

    protected function casts(): array
    {
        return [
            'atomic_number' => 'integer',
            'atomic_mass' => 'decimal:4',
            'is_active' => 'boolean',
            'type' => MetalType::class,
            'state' => MetalState::class,
            'default_units' => 'array',
            'verified_at' => 'datetime',
            'version' => 'integer',
        ];
    }

    protected static function booted(): void
    {
        // is_active is older than state and still read in many places: they always say the same.
        static::saving(function (self $metal): void {
            if ($metal->isDirty('is_active') && ! $metal->isDirty('state')) {
                $metal->state = $metal->is_active ? MetalState::Active : MetalState::Archived;
            }
            $metal->is_active = $metal->state === MetalState::Active;
        });
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }

    protected function tenantParents(): array
    {
        return ['parent_id' => self::class];
    }

    public function isStandard(): bool
    {
        return $this->organization_id === null;
    }

    /** Chromium VI, arsenic III, methylmercury: its limits, holding times and results are never those of the total. */
    public function isForm(): bool
    {
        return $this->parent_id !== null;
    }

    /**
     * Names the metal in calculations. An archived metal of an organization gives its symbol free,
     * so its old results are never mixed with those of the metal that replaced it.
     */
    public function code(): string
    {
        return $this->organization_id !== null && $this->state === MetalState::Archived ? "{$this->symbol}#{$this->id}" : $this->symbol;
    }

    /** @param  Builder<self>  $query */
    public function scopeCoded(Builder $query, string $code): void
    {
        [$symbol, $id] = [...explode('#', $code, 2), null];
        $id === null
            ? $query->where('symbol', $symbol)->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('organization_id'))->orWhere('state', '!=', MetalState::Archived))
            : $query->whereKey((int) $id)->where('symbol', $symbol);
    }

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return HasMany<self, $this> */
    public function forms(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /** @return HasMany<MetalValue, $this> */
    public function values(): HasMany
    {
        return $this->hasMany(MetalValue::class)->orderBy('id');
    }

    /** @return HasMany<MetalVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MetalVersion::class)->orderByDesc('version');
    }

    /** @return BelongsTo<User, $this> */
    public function verifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'verified_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<StandardLimit, $this> */
    public function standardLimits(): HasMany
    {
        return $this->hasMany(StandardLimit::class);
    }

    /** @return HasMany<Measurement, $this> */
    public function measurements(): HasMany
    {
        return $this->hasMany(Measurement::class);
    }

    /** @param  Builder<self>  $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** As in a periodic table, then the forms. @param  Builder<self>  $query */
    public function scopeInOrder(Builder $query): void
    {
        $query->orderByRaw('heavy_metals.atomic_number IS NULL')->orderBy('heavy_metals.atomic_number')->orderBy('heavy_metals.symbol')->orderBy('heavy_metals.id');
    }

    /** What nobody has confirmed with a source. @return list<string> */
    public function missing(): array
    {
        $there = $this->values->whereNotNull('source_name')->pluck('field')->all();
        $wanted = array_filter(MetalField::cases(), fn (MetalField $f) => $f !== MetalField::AtomicNumber || ! $this->isForm());

        return array_values(array_map(fn (MetalField $f) => $f->value, array_filter($wanted, fn (MetalField $f) => ! in_array($f, $there, true))));
    }
}
