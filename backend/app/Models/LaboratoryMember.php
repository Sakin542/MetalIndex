<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Works in a laboratory: sees what was sent there and may receive it. */
class LaboratoryMember extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['laboratory_id', 'user_id', 'added_by'];

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class);
    }

    protected function tenantParents(): array
    {
        return ['laboratory_id' => Laboratory::class];
    }
}
