<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\LaboratoryReportState;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\ProtectsScientificHistory;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** A report that a laboratory issued, as a file. Its numbers are not results here; those come in STEP 22. */
class LaboratoryReport extends Model
{
    use BelongsToOrganization, BelongsToProject, HasVersion, ProtectsScientificHistory;

    protected $fillable = ['project_id', 'laboratory_id', 'number', 'state', 'customer', 'received_on', 'analysed_from', 'analysed_until', 'issued_on', 'authorized_by', 'subcontracted', 'accreditation_statement', 'metal_ids', 'method_version_ids', 'accreditation', 'created_by', 'decided_by', 'decided_at', 'replaces_id', 'reason', 'request_key'];

    protected $attributes = ['state' => 'draft', 'version' => 1];

    protected function casts(): array
    {
        return ['state' => LaboratoryReportState::class, 'received_on' => 'date', 'analysed_from' => 'date', 'analysed_until' => 'date', 'issued_on' => 'date', 'metal_ids' => 'array', 'method_version_ids' => 'array', 'accreditation' => 'array', 'file_size' => 'integer', 'uploaded_at' => UtcDateTime::class, 'decided_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** @return HasMany<LaboratoryReportItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(LaboratoryReportItem::class);
    }

    /** @return HasMany<LaboratoryReportCheck, $this> */
    public function checks(): HasMany
    {
        return $this->hasMany(LaboratoryReportCheck::class);
    }

    /** @return HasMany<LaboratoryReportMessage, $this> */
    public function messages(): HasMany
    {
        return $this->hasMany(LaboratoryReportMessage::class);
    }

    /** @return BelongsTo<User, $this> */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    /** @return BelongsTo<User, $this> */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** @return BelongsTo<LaboratoryReport, $this> */
    public function replaces(): BelongsTo
    {
        return $this->belongsTo(LaboratoryReport::class, 'replaces_id');
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function laboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class)->withTrashed();
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** The one that corrects it. @return HasOne<self, $this> */
    public function replacement(): HasOne
    {
        return $this->hasOne(self::class, 'replaces_id');
    }

    /**
     * The people of the laboratory, and of the project once it is more than a draft.
     *
     * @param  Builder<static>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        $access->seesAll() || $query->where(fn (Builder $any) => $any->whereIn($any->qualifyColumn('laboratory_id'), $access->laboratoryIds())
            ->orWhere(fn (Builder $q) => $q->where($q->qualifyColumn('state'), '!=', LaboratoryReportState::Draft)->whereIn($q->qualifyColumn('project_id'), Project::query()->withTrashed()->visibleTo($user)->select('projects.id'))));
    }

    /** What was reviewed is not changed afterwards. */
    protected function historyIsLocked(): bool
    {
        return $this->getRawOriginal('state') !== LaboratoryReportState::Draft->value;
    }

    protected function mutableColumns(): array
    {
        return ['state', 'decided_by', 'decided_at', 'reason', 'version'];
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'laboratory_id' => Laboratory::class, 'replaces_id' => LaboratoryReport::class];
    }
}
