<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use Illuminate\Database\Eloquent\Model;

/** An instrument that a method version is done with. */
class MethodVersionInstrument extends Model
{
    use BelongsToOrganization;

    protected $fillable = ['laboratory_method_version_id', 'instrument_id'];

    public $timestamps = false;

    protected function tenantParents(): array
    {
        return ['laboratory_method_version_id' => LaboratoryMethodVersion::class, 'instrument_id' => Instrument::class];
    }
}
