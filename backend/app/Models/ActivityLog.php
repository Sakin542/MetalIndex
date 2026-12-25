<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\ProtectsScientificHistory;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Audit trail entry. Append-only: it can be neither edited nor deleted
 * through the application.
 */
class ActivityLog extends Model
{
    use BelongsToOrganization, HasFactory, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'project_id',
        'action',
        'module',
        'description',
        'reason',
        'subject_type',
        'subject_id',
        'old_values',
        'new_values',
        'ip_address',
        'user_agent',
    ];

    protected function casts(): array
    {
        return [
            'old_values' => 'array',
            'new_values' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return MorphTo<Model, $this> */
    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Platform;
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class];
    }
}
