<?php

namespace App\Http\Requests\Standard;

use App\Enums\EnvironmentalMedium;
use App\Enums\ReferenceType;
use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET /api/v1/standards?metal_id=&medium=&reference_type=&authority=&page=&per_page= */
class ListStandardsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'metal_id' => ['sometimes', 'integer', Rule::exists('metals', 'id')],
            'medium' => ['sometimes', Rule::enum(EnvironmentalMedium::class)],
            'reference_type' => ['sometimes', Rule::enum(ReferenceType::class)],
            'authority' => ['sometimes', 'string', 'max:100'],
        ];
    }
}
