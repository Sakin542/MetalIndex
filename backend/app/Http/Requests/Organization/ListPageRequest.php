<?php

namespace App\Http\Requests\Organization;

use App\Http\Requests\ApiListRequest;

/** GET /api/v1/organizations/{organization}/activity and /teams/{team}/members: pages only. */
class ListPageRequest extends ApiListRequest
{
    protected function filterRules(): array
    {
        return [];
    }
}
