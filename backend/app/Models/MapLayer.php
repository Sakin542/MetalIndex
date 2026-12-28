<?php

namespace App\Models;

use App\Enums\MapLayerCategory;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A map layer: of the platform (no organization, imported by command) or of one project
 * (uploaded). The shapes belong to a version and are read by App\Services\Map\LayerFeatures.
 */
class MapLayer extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion;

    protected $fillable = [
        'project_id', 'name', 'category', 'source', 'source_url', 'license', 'license_url', 'attribution',
        'data_date', 'resolution', 'limitations', 'style', 'name_field', 'min_zoom', 'max_zoom', 'position',
    ];

    protected $attributes = ['kind' => 'vector', 'status' => 'draft', 'version' => 1, 'min_zoom' => 0, 'max_zoom' => 22, 'position' => 0];

    protected function casts(): array
    {
        return ['category' => MapLayerCategory::class, 'style' => 'array', 'min_zoom' => 'integer', 'max_zoom' => 'integer', 'position' => 'integer', 'version' => 'integer'];
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return HasMany<MapLayerVersion, $this> */
    public function versions(): HasMany
    {
        return $this->hasMany(MapLayerVersion::class);
    }

    /** The one whose shapes are shown. @return BelongsTo<MapLayerVersion, $this> */
    public function currentVersion(): BelongsTo
    {
        return $this->belongsTo(MapLayerVersion::class, 'current_version_id');
    }

    /** @return \Illuminate\Database\Eloquent\Relations\HasOne<MapLayerVersion, $this> */
    public function latestVersion(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(MapLayerVersion::class)->latestOfMany();
    }

    public function isSystem(): bool
    {
        return $this->organization_id === null;
    }

    /**
     * Published system layers, and the layers of the projects this person sees. Drafts and
     * archived ones only for those who may change them.
     *
     * @param  Builder<self>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $id = $user->getKey();
        $edits = $access->organization->support !== null || $access->may('gis.layers.upload');
        $query->where(fn (Builder $any) => $any
            ->where(fn (Builder $q) => $q->whereNull($q->qualifyColumn('organization_id'))->where('status', 'published'))
            ->orWhere(fn (Builder $q) => $q->whereNotNull($q->qualifyColumn('organization_id'))
                ->tap(fn (Builder $own) => $access->limitRecords($own))
                ->when(! $edits, fn (Builder $own) => $own->where('status', 'published'))
                // A draft is the business of its author and of the managers.
                ->when($edits && ! $access->may('gis.layers.manage'), fn (Builder $own) => $own->where(fn (Builder $q) => $q->where('status', 'published')->orWhere('created_by', $id)))));
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
