<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\HasVersion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Metals that people of an organization often choose together. Their own list, not one of an authority. */
class MetalGroup extends Model
{
    use BelongsToOrganization, HasVersion;

    protected $fillable = ['name', 'description', 'created_by'];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return ['version' => 'integer'];
    }

    /** @return HasMany<MetalGroupItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(MetalGroupItem::class)->orderBy('position');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
