<?php

namespace App\Http\Requests\Spatial;

use App\Enums\SpatialKind;
use App\Http\Requests\ApiRequest;
use App\Models\SpatialAnalysis;
use App\Support\Spatial\AnalysisFilters;
use App\Support\Spatial\AnalysisSettings;
use Illuminate\Validation\Rule;

/** A new analysis, or a change to one: then only what is sent changes, and never the kind. Who may do it is said by the policy. */
class SaveAnalysisRequest extends ApiRequest
{
    public function rules(): array
    {
        /** @var SpatialAnalysis|null $analysis */
        $analysis = $this->route('analysis');
        $kind = $analysis?->kind ?? SpatialKind::tryFrom((string) $this->scalarInput('kind', ''));

        return [
            ...($analysis === null
                ? ['name' => ['required', 'string', 'max:150'], 'kind' => ['required', Rule::enum(SpatialKind::class)]]
                : ['version' => ['required', 'integer'], 'name' => ['sometimes', 'required', 'string', 'max:150']]),
            'seed' => ['sometimes', 'nullable', 'integer', 'between:1,2147483647'],
            ...($analysis === null || $this->has('filters') ? AnalysisFilters::rules() : []),
            ...($kind !== null && ($analysis === null || $this->has('settings')) ? AnalysisSettings::rules($kind) : []),
        ];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $values = collect($this->validated())->only(['name', 'kind', 'filters', 'settings', 'seed'])->all();
        // Without a number the old one stays, or a new one is drawn.
        if (($values['seed'] ?? null) === null) {
            unset($values['seed']);
        }

        return $values;
    }
}
