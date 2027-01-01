<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\ProjectMemberRole;
use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Models\Concerns\BelongsToOrganization;
use App\Models\Concerns\BelongsToProject;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\ProtectsScientificHistory;
use App\Support\Projects\ProjectAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Containers on their way from one holder to the next. One without a number is from before
 * STEP 17: it moved one whole sample, and only its receipt can still be completed.
 */
class SampleTransfer extends Model
{
    use BelongsToOrganization, BelongsToProject, HasFactory, HasVersion, ProtectsScientificHistory;

    /** What the sender fills in. It is fixed once the transfer was sent. */
    public const CONTENT = [
        'type', 'to_user_id', 'to_laboratory_id', 'from_laboratory_id', 'to_storage_place_id', 'outside_name', 'outside_organization', 'from_location', 'to_location', 'reason', 'planned_departure_at', 'planned_arrival_at',
        'transport_method', 'carrier_name', 'tracking_number', 'cooler', 'cooling_method', 'departure_temperature', 'metal_ids', 'notes',
    ];

    protected $fillable = [
        'sample_id', 'project_id', 'transferred_by', 'received_by', 'transfer_date', 'transfer_condition', 'sample_condition', 'remarks', ...self::CONTENT,
        'number', 'state', 'outside_proof', 'stop_reason', 'sent_at', 'picked_up_at', 'completed_at', 'carrier_person', 'carrier_proof', 'warning_reason', 'warnings', 'request_key', 'reminded_at', 'late_told_at',
    ];

    protected $attributes = ['version' => 1];

    protected function casts(): array
    {
        return [
            'transfer_date' => 'datetime', 'type' => TransferType::class, 'state' => TransferState::class, 'metal_ids' => 'array', 'warnings' => 'array', 'departure_temperature' => 'decimal:2', 'version' => 'integer',
            'planned_departure_at' => UtcDateTime::class, 'planned_arrival_at' => UtcDateTime::class, 'sent_at' => UtcDateTime::class, 'picked_up_at' => UtcDateTime::class, 'completed_at' => UtcDateTime::class,
            'reminded_at' => UtcDateTime::class, 'late_told_at' => UtcDateTime::class,
        ];
    }

    protected static function booted(): void
    {
        static::creating(fn (self $t) => $t->project_id ??= $t->sample_id === null ? null : Sample::query()->withTrashed()->whereKey($t->sample_id)->value('project_id'));
    }

    /** @return BelongsTo<Project, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(Project::class)->withTrashed();
    }

    /** @return BelongsTo<Sample, $this> */
    public function sample(): BelongsTo
    {
        return $this->belongsTo(Sample::class);
    }

    /** @return HasMany<SampleTransferItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(SampleTransferItem::class)->orderBy('id');
    }

    /** @return BelongsTo<User, $this> */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'transferred_by');
    }

    /** Who received it. @return BelongsTo<User, $this> */
    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** Who should receive it. @return BelongsTo<User, $this> */
    public function toUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'to_user_id');
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function toLaboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class, 'to_laboratory_id')->withTrashed();
    }

    /** @return BelongsTo<Laboratory, $this> */
    public function fromLaboratory(): BelongsTo
    {
        return $this->belongsTo(Laboratory::class, 'from_laboratory_id')->withTrashed();
    }

    /** @return BelongsTo<StoragePlace, $this> */
    public function toPlace(): BelongsTo
    {
        return $this->belongsTo(StoragePlace::class, 'to_storage_place_id');
    }

    /** @return HasMany<FieldSignature, $this> */
    public function signatures(): HasMany
    {
        return $this->hasMany(FieldSignature::class)->orderBy('id');
    }

    /** @return HasMany<CustodySeal, $this> */
    public function seals(): HasMany
    {
        return $this->hasMany(CustodySeal::class)->orderBy('id');
    }

    /** @return HasMany<TemperatureEntry, $this> */
    public function temperatures(): HasMany
    {
        return $this->hasMany(TemperatureEntry::class)->orderBy('id');
    }

    public function isMoving(): bool
    {
        return in_array($this->state, TransferState::MOVING, true) && $this->completed_at === null;
    }

    /** The members of the project, and the laboratories it was sent to or comes from. An analyst of the project sees it like the laboratory. @param  Builder<self>  $query */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $access = ProjectAccess::for($user);
        if ($access->seesAll()) {
            return;
        }
        $query->where(fn (Builder $any) => $any
            ->whereIn($query->qualifyColumn('project_id'), ProjectMember::query()->select('project_id')->where('user_id', $user->getKey())->whereNot('member_role', ProjectMemberRole::Analyst)->when($access->organization->membership === null, fn ($q) => $q->whereRaw('1 = 0')))
            ->orWhere(fn (Builder $q) => $q->whereIn($query->qualifyColumn('from_laboratory_id'), $access->laboratoryIds()))
            ->orWhere(fn (Builder $q) => $q->whereIn($query->qualifyColumn('to_laboratory_id'), $access->laboratoryIds())->whereNotNull($query->qualifyColumn('sent_at'))));
    }

    protected function historyIsLocked(): bool
    {
        return $this->getRawOriginal('state') !== TransferState::Draft->value;
    }

    protected function mutableColumns(): array
    {
        if ($this->getRawOriginal('number') === null) {
            return $this->getRawOriginal('received_by') === null ? ['received_by', 'sample_condition', 'remarks', 'version'] : [];
        }

        return $this->getRawOriginal('completed_at') === null
            ? ['version', 'state', 'received_by', 'outside_name', 'outside_organization', 'outside_proof', 'stop_reason', 'picked_up_at', 'completed_at', 'carrier_name', 'carrier_person', 'carrier_proof', 'tracking_number', 'reminded_at', 'late_told_at']
            : [];
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_id' => Sample::class, 'to_laboratory_id' => Laboratory::class, 'from_laboratory_id' => Laboratory::class, 'to_storage_place_id' => StoragePlace::class];
    }
}
