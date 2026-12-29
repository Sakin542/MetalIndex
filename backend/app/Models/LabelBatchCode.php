<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** One label of a PDF, in the order of the labels. */
class LabelBatchCode extends Model
{
    use BelongsToOrganization;

    public $timestamps = false;

    protected $fillable = ['label_batch_id', 'tracking_code_id'];

    protected function tenantParents(): array
    {
        return ['label_batch_id' => LabelBatch::class, 'tracking_code_id' => TrackingCode::class];
    }
}
