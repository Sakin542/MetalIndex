<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A bibliographic reference of a project and/or research note.
 */
class Citation extends Model
{
    use HasFactory;

    protected $fillable = [
        'project_id',
        'research_note_id',
        'title',
        'authors',
        'publication_year',
        'journal',
        'publisher',
        'doi',
        'url',
        'citation_style',
        'reference_text',
    ];

    protected function casts(): array
    {
        return [
            'publication_year' => 'integer',
        ];
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class);
    }

    /** @return BelongsTo<ResearchNote, $this> */
    public function researchNote(): BelongsTo
    {
        return $this->belongsTo(ResearchNote::class);
    }

    /**
     * DOIs are case-insensitive: store "10.1000/xyz" in lower case, without a
     * resolver prefix, so the (project_id, doi) unique key catches duplicates.
     *
     * @return Attribute<string|null, string|null>
     */
    protected function doi(): Attribute
    {
        return Attribute::make(set: function (?string $value) {
            if ($value === null || trim($value) === '') {
                return null;
            }

            return mb_strtolower(preg_replace('#^(?:https?://(?:dx\.)?doi\.org/|doi:\s*)#i', '', trim($value)));
        });
    }
}
