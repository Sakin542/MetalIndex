<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One container of a check list. The database has each container once. */
class CheckListItem extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = ['check_list_id', 'sample_container_id', 'is_expected', 'found_by', 'found_at'];

    protected function casts(): array
    {
        return ['is_expected' => 'boolean', 'found_at' => UtcDateTime::class];
    }

    /** @return BelongsTo<SampleContainer, $this> */
    public function container(): BelongsTo
    {
        return $this->belongsTo(SampleContainer::class, 'sample_container_id')->withTrashed();
    }

    /** @return BelongsTo<User, $this> */
    public function finder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'found_by');
    }

    protected function tenantParents(): array
    {
        return ['check_list_id' => CheckList::class, 'sample_container_id' => SampleContainer::class];
    }
}
