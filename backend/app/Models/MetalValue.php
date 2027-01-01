<?php

namespace App\Models;

use App\Enums\MetalField;
use App\Models\Concerns\BelongsToOrganization;
use App\Support\Tenancy\Tenancy;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One scientific value of a metal with its source, who checked it and when. Written by MetalRecorder; older ones are in MetalVersion. */
class MetalValue extends Model
{
    use BelongsToOrganization;

    /** What a value consists of. */
    public const PARTS = ['field', 'subject', 'value', 'unit', 'note', 'source_name', 'source_url', 'source_version', 'checked_on'];

    protected $fillable = [...self::PARTS, 'heavy_metal_id', 'checked_by', 'checked_by_name'];

    protected $attributes = ['subject' => '', 'unit' => null, 'note' => null, 'source_name' => null, 'source_url' => null, 'source_version' => null, 'checked_on' => null, 'checked_by' => null, 'checked_by_name' => null];

    protected function casts(): array
    {
        return ['field' => MetalField::class, 'checked_on' => 'date:Y-m-d'];
    }

    public static function tenancy(): Tenancy
    {
        return Tenancy::Shared;
    }

    protected function tenantParents(): array
    {
        return ['heavy_metal_id' => HeavyMetal::class];
    }

    /** Two rows can have the same field: the groups of IARC are about different forms. */
    public function key(): string
    {
        return rtrim("{$this->field->value}: {$this->subject}", ': ');
    }

    /** @return array<string, string|null> */
    public function parts(): array
    {
        return [...$this->only(self::PARTS), 'field' => $this->field->value, 'checked_on' => $this->checked_on?->toDateString()];
    }

    /** @return BelongsTo<HeavyMetal, $this> */
    public function heavyMetal(): BelongsTo
    {
        return $this->belongsTo(HeavyMetal::class);
    }
}
