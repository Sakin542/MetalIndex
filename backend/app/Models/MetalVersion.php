<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\ProtectsScientificHistory;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** What a metal said at one time, and who changed what and why. It can only be added to. Results name the version they used. */
class MetalVersion extends Model
{
    use BelongsToOrganization, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    /** Values that came with MetalIndex itself; a later release may correct them, unless a person changed them. */
    public const RELEASE = 'released';

    protected $fillable = ['heavy_metal_id', 'version', 'action', 'changes', 'snapshot', 'reason', 'created_by'];

    protected function casts(): array
    {
        return ['version' => 'integer', 'changes' => 'array', 'snapshot' => 'array'];
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }

    protected function tenantParents(): array
    {
        return ['heavy_metal_id' => HeavyMetal::class];
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }
}
