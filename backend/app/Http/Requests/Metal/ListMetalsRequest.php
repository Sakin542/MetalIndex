<?php

namespace App\Http\Requests\Metal;

use App\Http\Requests\ApiListRequest;

/** GET /api/v1/metals?search=&page=&per_page= */
class ListMetalsRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [
            'search' => ['sometimes', 'nullable', 'string', 'max:50'],
        ];
    }
}
