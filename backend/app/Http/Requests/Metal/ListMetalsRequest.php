<?php

namespace App\Http\Requests\Metal;

use App\Enums\MetalField;
use App\Enums\MetalState;
use App\Enums\MetalType;
use App\Http\Requests\ApiListRequest;
use Illuminate\Validation\Rule;

/** GET metals and organization-metals. The last three only mean something inside an organization. */
class ListMetalsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        $flag = ['sometimes', 'nullable', Rule::in(['0', '1', 'true', 'false', true, false, 0, 1])];

        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:50'],
            'is_active' => $flag,
            'type' => ['sometimes', 'nullable', Rule::enum(MetalType::class)],
            'state' => ['sometimes', 'nullable', Rule::enum(MetalState::class)],
            'missing' => ['sometimes', 'nullable', Rule::in(['any', ...array_column(MetalField::cases(), 'value')])],
            'list' => ['sometimes', 'nullable', Rule::in(['standard', 'custom'])],
            'verified' => $flag,
            'in_use' => $flag,
            'favourite' => $flag,
        ];
    }
}
