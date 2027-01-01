<?php

namespace App\Services\Units;

use App\Enums\ConcentrationUnit;
use App\Enums\SampleType;
use App\Models\HeavyMetal;
use App\Models\Measurement;
use App\Models\MetalVersion;
use App\Models\OrganizationMetal;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Collection;

/**
 * In which unit a value is shown. In this order: what the organization chose for the metal,
 * what it chose for all metals, the default of the metal. Only how it is shown: what is
 * stored never changes. One object for a whole request, so a list asks the database once;
 * it forgets everything when the organization changes or somebody saved a choice.
 */
class UnitPreferences
{
    private ?int $organization = null;

    /** @var Collection<int, OrganizationMetal>|null */
    private ?Collection $chosen = null;

    /** @var array<string, string>|null Settings that somebody really chose */
    private ?array $settings = null;

    /** @var array<int, array<string, mixed>|null> */
    private array $defaults = [];

    /** @var array<string, string|null> */
    private array $weights = [];

    /** @return array<string, array{unit: string, basis: string|null, from: string, offered: list<string>}> sample type => what is shown */
    public function of(HeavyMetal $metal): array
    {
        $units = [];
        foreach (SampleType::OFFERED as $type) {
            $units[$type->value] = [...$this->choice($metal->id, $type), 'offered' => self::offered($type, $metal->atomic_mass !== null)];
        }

        return $units;
    }

    public function forget(): void
    {
        [$this->chosen, $this->settings, $this->defaults, $this->weights] = [null, null, [], []];
    }

    /** @return list<string> µmol/L only for a metal or form whose own molar mass is set */
    public static function offered(SampleType $type, bool $hasMolarMass): array
    {
        return [...array_column($type->medium()->units(), 'value'), ...($type->isWater() && $hasMolarMass ? [ConcentrationUnit::MicromolePerLitre->value] : [])];
    }

    /**
     * A result in the unit of the organization; NULL when that is the unit it was reported in.
     * Needs the relations sample and heavyMetal.
     *
     * @return array{value: string, unit: string, below_limit: bool}|null
     */
    public function show(Measurement $result): ?array
    {
        $number = $result->measured_value ?? ($result->value_qualifier === '<LOD' ? $result->detection_limit : null);
        $unit = $this->choice($result->heavy_metal_id, $result->sample->sample_type)['unit'];
        if ($number === null || $unit === $result->unit) {
            return null;
        }
        $mass = $unit === ConcentrationUnit::MicromolePerLitre->value ? $this->weight($result->heavy_metal_id, $result->metal_version) : null;
        $value = UnitConverter::tryConvert($number, $result->unit, $unit, molarMass: $mass);

        return $value === null ? null : ['value' => $value, 'unit' => $unit, 'below_limit' => $result->measured_value === null];
    }

    /** @return array{unit: string, basis: string|null, from: string} */
    private function choice(int $metalId, SampleType $type): array
    {
        $organization = TenantContext::current()->requireId(self::class);
        if ($organization !== $this->organization) {
            $this->forget();
            $this->organization = $organization;
        }
        $this->chosen ??= OrganizationMetal::query()->whereNotNull('display_units')->get()->keyBy('heavy_metal_id');
        $this->settings ??= TenantContext::current()->organization()->settings()->whereIn('key', ['water_unit', 'soil_sediment_unit'])->pluck('value', 'key')->all();
        $default = $this->default($metalId)[$type->value] ?? ['unit' => $type->isWater() ? 'mg/L' : 'mg/kg', 'basis' => $type->isWater() ? null : 'dry'];
        $own = $this->chosen->get($metalId)?->display_units[$type->value] ?? null;
        $general = $this->settings[$type->isWater() ? 'water_unit' : 'soil_sediment_unit'] ?? null;

        // Dry or wet is what the laboratory reported, never a choice of how to show it.
        return match (true) {
            $own !== null => ['unit' => $own, 'basis' => $default['basis'], 'from' => 'organization_metal'],
            $general !== null => ['unit' => $general, 'basis' => $default['basis'], 'from' => 'organization'],
            default => [...$default, 'from' => 'metal'],
        };
    }

    /** @return array<string, mixed>|null */
    private function default(int $metalId): ?array
    {
        if (! array_key_exists($metalId, $this->defaults)) {
            $this->defaults = HeavyMetal::query()->get(['id', 'organization_id', 'default_units'])->pluck('default_units', 'id')->all() + [$metalId => null];
        }

        return $this->defaults[$metalId];
    }

    /** The molar mass in the version of the metal that the result was made with. */
    private function weight(int $metalId, int $version): ?string
    {
        $key = "{$metalId}|{$version}";
        if (! array_key_exists($key, $this->weights)) {
            $snapshot = MetalVersion::query()->where('heavy_metal_id', $metalId)->where('version', $version)->first()?->snapshot;
            $this->weights[$key] = collect($snapshot['values'] ?? [])->firstWhere('field', 'atomic_weight')['value'] ?? null;
        }

        return $this->weights[$key];
    }
}
