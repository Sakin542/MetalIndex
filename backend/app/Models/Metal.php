<?php

namespace App\Models;

use Database\Factories\MetalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property string $symbol
 * @property string $name
 * @property int $atomic_number
 * @property string|null $atomic_weight
 */
class Metal extends Model
{
    /** @use HasFactory<MetalFactory> */
    use HasFactory;

    protected $fillable = [
        'symbol',
        'name',
        'atomic_number',
        'atomic_weight',
    ];

    protected function casts(): array
    {
        return [
            'atomic_number' => 'integer',
            'atomic_weight' => 'decimal:4',
        ];
    }

    /** @return HasMany<Standard, $this> */
    public function standards(): HasMany
    {
        return $this->hasMany(Standard::class);
    }
}
