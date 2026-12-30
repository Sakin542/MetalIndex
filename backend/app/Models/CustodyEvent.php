<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType;
use App\Models\Concerns\PartOfSample;
use App\Models\Concerns\ProtectsScientificHistory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/** Something a person did with a container. Never changed or deleted; a wrong one is corrected by another one. */
class CustodyEvent extends Model
{
    use PartOfSample, ProtectsScientificHistory;

    public const UPDATED_AT = null;

    protected $fillable = [
        'project_id', 'sample_id', 'sample_container_id', 'type', 'user_id', 'occurred_at', 'device_at', 'location', 'latitude', 'longitude', 'gps_accuracy', 'condition', 'temperature',
        'note', 'photo_path', 'photo_thumbnail_path', 'previous_holder_id', 'corrects_id', 'did_not_happen', 'request_key', 'is_late',
    ];

    protected $attributes = ['did_not_happen' => false, 'is_late' => false];

    protected function casts(): array
    {
        return [
            'type' => CustodyEventType::class, 'condition' => CustodyCondition::class, 'occurred_at' => UtcDateTime::class, 'device_at' => UtcDateTime::class,
            'latitude' => 'decimal:7', 'longitude' => 'decimal:7', 'gps_accuracy' => 'decimal:2', 'temperature' => 'decimal:2', 'did_not_happen' => 'boolean', 'is_late' => 'boolean',
        ];
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<User, $this> */
    public function previousHolder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'previous_holder_id');
    }

    /** On the clock of the phone when that is what was written down. */
    public function happenedAt(): Carbon
    {
        return $this->device_at ?? $this->occurred_at;
    }

    protected function tenantParents(): array
    {
        return ['project_id' => Project::class, 'sample_id' => Sample::class, 'sample_container_id' => SampleContainer::class, 'corrects_id' => self::class];
    }
}
