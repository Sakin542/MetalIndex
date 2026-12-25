<?php

namespace App\Policies;

use App\Models\User;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use Illuminate\Auth\Access\Response;
use Illuminate\Database\Eloquent\Model;

/** Laboratories, instruments and methods: they belong to the organization, not to a project. */
class LaboratoryPolicy
{
    public function view(User $user): Response
    {
        $access = ProjectAccess::for($user);

        return $this->allowIf($access->organization->support !== null || $access->may('laboratories.view'));
    }

    public function create(User $user): Response
    {
        $access = ProjectAccess::for($user);
        $open = $access->organization->allowUnlessReadOnly();

        return $open->allowed() ? $this->allowIf($access->may('laboratories.manage')) : $open;
    }

    /** Methods without an organization are shared with everybody and only read. */
    public function update(User $user, Model $record): Response
    {
        return $record->organization_id === TenantContext::current()->id() ? $this->create($user) : $this->allowIf(false);
    }

    public function delete(User $user, Model $record): Response
    {
        return $this->update($user, $record);
    }

    private function allowIf(bool $allowed): Response
    {
        return $allowed ? Response::allow() : Response::deny('Your role does not allow this.');
    }
}
