<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One import of a layer. A new one replaces the old one only after it is complete. */
class MapLayerVersion extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['map_layer_id', 'number', 'status', 'progress', 'data_date', 'file_path', 'file_name', 'file_hash', 'features_count', 'points_count', 'skipped', 'fields', 'bounds', 'message', 'created_by', 'imported_at'];

    protected $attributes = ['progress' => 0, 'features_count' => 0, 'points_count' => 0];

    protected function casts(): array
    {
        return ['skipped' => 'array', 'fields' => 'array', 'bounds' => 'array', 'imported_at' => 'datetime', 'progress' => 'integer', 'number' => 'integer', 'features_count' => 'integer', 'points_count' => 'integer'];
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }

    /** @return BelongsTo<MapLayer, $this> */
    public function layer(): BelongsTo
    {
        return $this->belongsTo(MapLayer::class, 'map_layer_id');
    }

    public function isOpen(): bool
    {
        return in_array($this->status, ['waiting', 'importing'], true);
    }

    protected function tenantParents(): array
    {
        return ['map_layer_id' => MapLayer::class];
    }
}
