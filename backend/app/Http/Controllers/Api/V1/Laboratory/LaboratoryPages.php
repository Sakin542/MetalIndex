<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Http\Controllers\Api\V1\Custody\CustodyPages;
use App\Services\Laboratory\LaboratoryAccess;

/** What a person cannot see is not found: the route binding asks for it. What they may do is asked by the services. */
abstract class LaboratoryPages extends CustodyPages
{
    protected const VERSION = ['version' => ['required', 'integer']];

    protected const REASON = ['reason' => ['required', 'string', 'max:500']];

    protected function laboratories(): LaboratoryAccess
    {
        $this->requireView('laboratories.view');

        return LaboratoryAccess::of($this->access());
    }

    /** SOPs, logbooks and authorizations are for the people of the laboratory. */
    protected function inside(int $laboratory): LaboratoryAccess
    {
        $access = $this->laboratories();
        $access->inside($laboratory) || LaboratoryAccess::refuse('Only the people of this laboratory can see this.');

        return $access;
    }
}
