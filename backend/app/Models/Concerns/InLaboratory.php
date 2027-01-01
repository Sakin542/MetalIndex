<?php

namespace App\Models\Concerns;

use App\Models\Laboratory;
use App\Models\User;
use App\Services\Laboratory\LaboratoryAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Auth;

/** For records with a laboratory_id. In a route, one of a laboratory that the person does not see answers 404. */
trait InLaboratory
{
    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class)->withTrashed();
    }

    /** @param  Builder<static>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        LaboratoryAccess::for($user)->limit($query, $query->qualifyColumn('laboratory_id'));
    }

    public function resolveRouteBindingQuery($query, $value, $field = null)
    {
        $user = Auth::user();
        $query = parent::resolveRouteBindingQuery($query, $value, $field);

        return $user instanceof User ? $query->visibleTo($user) : $query->whereRaw('1 = 0');
    }
}
