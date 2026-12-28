<?php

namespace App\Http\Requests\Spatial;

use App\Enums\SpatialKind;
use App\Http\Requests\ApiRequest;
use App\Support\Spatial\AnalysisFilters;
use Illuminate\Validation\Rule;

/** Which results a choice would use, before anything is saved. */
class CheckAnalysisRequest extends ApiRequest
{
    public function rules(): array
    {
        return ['kind' => ['required', Rule::enum(SpatialKind::class)], ...AnalysisFilters::rules()];
    }

    public function kind(): SpatialKind
    {
        return SpatialKind::from($this->validated('kind'));
    }

    /** @return array<string, mixed> */
    public function chosen(): array
    {
        return AnalysisFilters::clean($this->validated('filters'));
    }
}
