<?php

namespace App\Models;

use App\Enums\AttachmentCategory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

/**
 * Metadata of a file stored on a Laravel Storage disk. File contents are
 * never stored in MySQL. Can be attached to any record (polymorphic).
 */
class Attachment extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'project_id',
        'file_name',
        'original_name',
        'file_path',
        'mime_type',
        'file_size',
        'file_category',
        'attachable_type',
        'attachable_id',
        'description',
    ];

    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'file_category' => AttachmentCategory::class,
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
    public function attachable(): MorphTo
    {
        return $this->morphTo();
    }
}
