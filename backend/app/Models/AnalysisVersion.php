<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Immutable snapshot of an analysis run: parameters, methodology, inputs and outputs.
 */
class AnalysisVersion extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'analysis_id',
        'version_number',
        'parameters',
        'methodology_version',
        'input_snapshot',
        'output_snapshot',
        'change_summary',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'version_number' => 'integer',
            'parameters' => 'array',
            'input_snapshot' => 'array',
            'output_snapshot' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Analysis, $this> */
    public function analysis(): BelongsTo
    {
        return $this->belongsTo(Analysis::class);
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected function tenantParents(): array
    {
        return ['analysis_id' => Analysis::class];
    }

    protected static function projectThrough(): array
    {
        return ['analysis'];
    }
}
