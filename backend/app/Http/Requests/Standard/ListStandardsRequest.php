<?php

namespace App\Http\Requests\Standard;

use App\Enums\EnvironmentalMedium;
use App\Enums\StandardStatus;
use App\Enums\StandardType;
use App\Http\Requests\ApiListRequest;
use App\Rules\MetalChoice;
use Illuminate\Validation\Rule;

/**
 * GET /api/v1/standards?standard_type=&status=&authority=&metal_id=&medium=&page=&per_page=
 *
 * metal_id and medium narrow both the standards listed and the limits shown.
 */
class ListStandardsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'standard_type' => ['sometimes', Rule::enum(StandardType::class)],
            'status' => ['sometimes', Rule::enum(StandardStatus::class)],
            'authority' => ['sometimes', 'string', 'max:150'],
            'metal_id' => ['sometimes', 'integer', MetalChoice::any()],
            'medium' => ['sometimes', Rule::enum(EnvironmentalMedium::class)],
        ];
    }
}
