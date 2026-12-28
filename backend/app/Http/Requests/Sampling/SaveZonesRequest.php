<?php

namespace App\Http\Requests\Sampling;

use App\Enums\ExclusionReason;
use App\Http\Requests\ApiRequest;
use App\Support\Sampling\Shapes;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * PUT /sampling-plans/{plan}/strata and /exclusions: the whole list, in its order.
 * With `file` (GeoJSON) its shapes are added: for strata joined by the property `field`.
 */
class SaveZonesRequest extends ApiRequest
{
    public function rules(): array
    {
        $exclusions = $this->isExclusion();

        return [
            'version' => ['required', 'integer'],
            'zones' => ['present', 'array', 'list', 'max:'.Shapes::MAX_ZONES],
            'zones.*.name' => ['required', 'string', 'max:100'],
            'zones.*.geometry' => ['required', 'array'],
            ...($exclusions ? ['zones.*.reason' => ['required', Rule::enum(ExclusionReason::class)]] : ['zones.*.weight' => ['nullable', 'numeric', 'between:0.0001,1000000']]),
            'file' => ['nullable', 'array'],
            'field' => ['nullable', 'string', 'max:100', ...($exclusions ? [] : ['required_with:file'])],
            ...($exclusions ? ['reason' => ['nullable', 'required_with:file', Rule::enum(ExclusionReason::class)]] : []),
        ];
    }

    public function messages(): array
    {
        return ['field.required_with' => 'Choose the property of the file that holds the category, e.g. land_use.', 'reason.required_with' => 'Say why no sample can be taken in these zones.', 'zones.*.reason.required' => 'Say why no sample can be taken in this zone.', 'zones.*.name.required' => 'Give every zone a name.'];
    }

    public function isExclusion(): bool
    {
        return str_ends_with($this->path(), '/exclusions');
    }

    /** @return list<array{name: string, geometry: array, reason?: string, weight?: ?float}> */
    public function zones(): array
    {
        $extra = $this->isExclusion() ? 'reason' : 'weight';
        $zones = [];
        foreach ($this->input('zones') as $i => $zone) {
            $name = Shapes::text($zone['name']);
            $name !== '' || throw ValidationException::withMessages(["zones.{$i}.name" => ['Give every zone a name.']]);
            $zones[] = ['name' => $name, 'geometry' => Shapes::area($zone['geometry'], "zones.{$i}.geometry"), $extra => $zone[$extra] ?? null];
        }
        foreach ($this->input('file') === null ? [] : Shapes::zones($this->input('file'), $this->input('field')) as $zone) {
            $zones[] = [...$zone, $extra => $this->isExclusion() ? $this->input('reason') : null];
        }

        return $zones;
    }
}
