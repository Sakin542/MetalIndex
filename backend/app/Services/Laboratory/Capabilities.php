<?php

namespace App\Services\Laboratory;

use App\Enums\LaboratoryState;
use App\Enums\MethodVersionState;
use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\LaboratoryMethodVersion;
use App\Models\MethodPerformance;
use App\Models\User;
use App\Services\Units\UnitConverter;

/** Which laboratory can measure this metal in this sample type. Facts in the order of the names, never a ranking. */
class Capabilities
{
    public function __construct(private readonly Accreditations $accreditations, private readonly LimitComparison $limits) {}

    /** @param  ?string  $day  NULL: today where each laboratory is  @return list<array<string, mixed>> */
    public function of(User $user, int $metal, string $sampleType, ?string $day = null, ?int $laboratory = null): array
    {
        $laboratories = Laboratory::query()->visibleTo($user)->where('status', LaboratoryState::Active)->when($laboratory !== null, fn ($q) => $q->whereKey($laboratory))->orderBy('name')->get();
        $versions = LaboratoryMethodVersion::query()->whereIn('laboratory_id', $laboratories->modelKeys())->where('state', MethodVersionState::Approved)->whereJsonContains('metal_ids', $metal)->whereJsonContains('sample_types', $sampleType)
            ->whereHas('method', fn ($q) => $q->where('kind', 'measurement'))->with(['method.published', 'instruments', 'performances' => fn ($q) => $q->where('heavy_metal_id', $metal)->where('sample_type', $sampleType)->with(['instrument:id,organization_id,name,instrument_code', 'enterer:id,name'])])->get()->groupBy('laboratory_id');
        $certificates = $this->accreditations->of($versions->keys());

        return $laboratories->filter(fn (Laboratory $l) => $versions->has($l->id))->map(function (Laboratory $l) use ($versions, $certificates, $metal, $sampleType, $day) {
            $today = $l->today();

            return ['laboratory' => $l->only(['id', 'name', 'city', 'country']), 'methods' => $versions[$l->id]->sortBy('method.code')->map(fn (LaboratoryMethodVersion $v) => [
                'id' => $v->laboratory_method_id, 'version_id' => $v->id, 'code' => $v->method->code, 'name' => $v->method->name, 'number' => $v->number, 'technique' => $v->technique, 'published' => $v->method->published?->only(['id', 'method_code', 'version']),
                'performances' => $v->performances->map($this->performance(...))->all(),
                'instruments' => $v->instruments->map(fn (Instrument $i) => [...$i->only(['id', 'name', 'instrument_code']), 'state' => $i->operational_status->value, 'late' => $i->calibrationIsLate($today), 'calibration_due' => $i->next_calibration_date?->toDateString()])->all(),
                'accreditation' => $this->accreditations->answer($certificates->get($l->id, collect()), $metal, $sampleType, $v->method, $day ?? $today),
            ])->values()->all()];
        })->values()->all();
    }

    /** As the laboratory entered it, and next to the limits that are stored here. @return array<string, mixed> */
    public function performance(MethodPerformance $p): array
    {
        $numbers = collect(['detection_limit', 'quantification_limit', 'range_min', 'range_max', 'recovery_percent', 'precision_percent', 'uncertainty_percent'])->mapWithKeys(fn (string $k) => [$k => $p->{$k} === null ? null : UnitConverter::text($p->{$k})]);

        return ['id' => $p->id, 'heavy_metal_id' => $p->heavy_metal_id, 'sample_type' => $p->sample_type->value, 'instrument' => $p->instrument?->only(['id', 'name', 'instrument_code']), 'unit' => $p->unit, 'basis' => $p->basis, ...$numbers,
            'determined_on' => $p->determined_on?->toDateString(), 'determined_how' => $p->determined_how, 'document' => $p->document, 'entered_by' => $p->enterer?->name, 'entered_at' => $p->created_at->toIso8601String(), 'comparison' => $this->limits->of($p)];
    }
}
