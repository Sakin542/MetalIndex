<?php

namespace App\Policies;

use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\User;
use App\Services\Laboratory\LaboratoryAccess;
use App\Services\Laboratory\Methods;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/** Laboratories, instruments and published methods: what LaboratoryAccess says, for pages that ask a policy. */
class LaboratoryPolicy
{
    public function view(User $user): Response
    {
        return $this->allowIf(LaboratoryAccess::for($user)->reads());
    }

    /** $record: what it is meant for, or nothing for a laboratory. */
    public function create(User $user, ?Model $record = null): Response
    {
        return $this->allowIf($record instanceof Instrument ? $record->laboratory_id !== null && LaboratoryAccess::for($user)->manages($record->laboratory_id) : LaboratoryAccess::for($user)->runs());
    }

    /** Methods without an organization are shared with everybody and only read. */
    public function update(User $user, Model $record): Response
    {
        $access = LaboratoryAccess::for($user);

        return $this->allowIf($record->organization_id === TenantContext::current()->id() && match (true) {
            $record instanceof Laboratory => $access->manages($record->id), $record instanceof Instrument => $access->manages($record->laboratory_id), default => Methods::mayCatalogue($user),
        });
    }

    /** Only a draft of a laboratory; everything else is archived, retired or replaced. */
    public function delete(User $user, Model $record): Response
    {
        return $this->allowIf($record instanceof Laboratory && $record->status->value === 'draft' && LaboratoryAccess::for($user)->runs());
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::deny('Your role does not allow this.');
    }
}
