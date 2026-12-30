<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\VisitStatus;
use App\Exceptions\ApiException;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\PartOfSamplingPlan;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;

/** A planned visit to the field, of one or more whole days. */
class SamplingVisit extends Model
{
    use HasVersion, PartOfSamplingPlan;

    protected $fillable = ['sampling_plan_id', 'series', 'series_position', 'every', 'start_date', 'end_date', 'status', 'status_reason', 'point_ids', 'equipment', 'notes'];

    protected $attributes = ['status' => 'planned', 'every' => 'once', 'series_position' => 0, 'version' => 1, 'field_revision' => 1];

    protected function casts(): array
    {
        return ['start_date' => 'date', 'end_date' => 'date', 'status' => VisitStatus::class, 'point_ids' => 'array', 'equipment' => 'array', 'version' => 'integer', 'series_position' => 'integer',
            'started_at' => UtcDateTime::class, 'paused_at' => UtcDateTime::class, 'finished_at' => UtcDateTime::class, 'locked_at' => UtcDateTime::class, 'reopened_at' => UtcDateTime::class,
            'record_pdf_at' => UtcDateTime::class, 'field_revision' => 'integer', 'field_reasons' => 'array'];
    }

    /** @return HasMany<SamplingVisitMember, $this> */
    public function team(): HasMany
    {
        return $this->hasMany(SamplingVisitMember::class)->orderByDesc('is_leader')->orderBy('id');
    }

    /** @return HasMany<Sample, $this> */
    public function samples(): HasMany
    {
        return $this->hasMany(Sample::class)->orderBy('id');
    }

    /** @return HasMany<FieldVisitSite, $this> */
    public function siteProgress(): HasMany
    {
        return $this->hasMany(FieldVisitSite::class);
    }

    /** @return HasMany<FieldNote, $this> */
    public function fieldNotes(): HasMany
    {
        return $this->hasMany(FieldNote::class)->orderBy('id');
    }

    /** @return HasMany<FieldSignature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(FieldSignature::class)->orderBy('id');
    }

    /** @return HasMany<FieldSession, $this> */
    public function fieldSessions(): HasMany
    {
        return $this->hasMany(FieldSession::class);
    }

    /** @return HasMany<FieldValidationResult, $this> */
    public function problems(): HasMany
    {
        return $this->hasMany(FieldValidationResult::class)->orderBy('id');
    }

    /** Of the visit itself. @return MorphMany<Attachment, $this> */
    public function photos(): MorphMany
    {
        return $this->morphMany(Attachment::class, 'attachable')->whereNotNull('thumbnail_path')->orderBy('id');
    }

    /** Everything that was photographed during the visit. @return HasMany<Attachment, $this> */
    public function fieldPhotos(): HasMany
    {
        return $this->hasMany(Attachment::class)->whereNotNull('field_category')->orderBy('id');
    }

    /** After it was signed the field data can only change when the visit is reopened. */
    public function requireUnlocked(): void
    {
        $this->locked_at === null || throw new ApiException('The field record of this visit is signed. A Project Manager can reopen the visit to correct it.', 409, errorCode: 'field_record_signed');
    }

    /** Worked out, not stored: "today" is the day where the organization is. */
    public function isOverdue(string $today): bool
    {
        return in_array($this->status, VisitStatus::open(), true) && $this->end_date->toDateString() < $today;
    }
}
