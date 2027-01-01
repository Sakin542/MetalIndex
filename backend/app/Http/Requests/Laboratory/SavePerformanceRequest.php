<?php

namespace App\Http\Requests\Laboratory;

use App\Enums\ConcentrationUnit;
use App\Enums\SampleType;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** PUT /method-versions/{version}/performances: all rows at once. */
class SavePerformanceRequest extends ApiRequest
{
    public function rules(): array
    {
        $number = ['nullable', 'numeric', 'min:0', 'max:999999999', 'decimal:0,10'];
        $percent = ['nullable', 'numeric', 'min:0', 'max:9999', 'decimal:0,3'];

        return [
            'version' => ['required', 'integer'], 'rows' => ['present', 'array', 'max:300'], 'rows.*' => ['array:heavy_metal_id,sample_type,instrument_id,unit,basis,detection_limit,quantification_limit,range_min,range_max,recovery_percent,precision_percent,uncertainty_percent,determined_on,determined_how,document'],
            'rows.*.heavy_metal_id' => ['required', 'integer'], 'rows.*.sample_type' => ['required', Rule::in(array_column(SampleType::OFFERED, 'value'))], 'rows.*.instrument_id' => ['nullable', 'integer'], 'rows.*.unit' => ['required', Rule::in(ConcentrationUnit::values())], 'rows.*.basis' => ['nullable', Rule::in(['dry', 'wet'])],
            'rows.*.detection_limit' => $number, 'rows.*.quantification_limit' => $number, 'rows.*.range_min' => $number, 'rows.*.range_max' => $number, 'rows.*.recovery_percent' => $percent, 'rows.*.precision_percent' => $percent, 'rows.*.uncertainty_percent' => $percent,
            'rows.*.determined_on' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'], 'rows.*.determined_how' => ['nullable', 'string', 'max:500'], 'rows.*.document' => ['nullable', 'string', 'max:255'],
        ];
    }
}
