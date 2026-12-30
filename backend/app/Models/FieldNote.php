<?php

namespace App\Models;

use App\Casts\UtcDateTime;
use App\Models\Concerns\HasVersion;
use App\Models\Concerns\PartOfVisit;
use Illuminate\Database\Eloquent\Model;

/** A note about a visit, a site or a sample; its correction after the signature; or a comment on a problem. */
class FieldNote extends Model
{
    use HasVersion, PartOfVisit;

    protected $fillable = ['project_id', 'sampling_visit_id', 'uuid', 'kind', 'parent_id', 'sampling_site_id', 'sample_id', 'user_id', 'body', 'choices', 'mark', 'written_at'];

    protected function casts(): array
    {
        return ['choices' => 'array', 'written_at' => UtcDateTime::class, 'closed_at' => UtcDateTime::class, 'version' => 'integer'];
    }

    /** The API and the phone ask for the same choices. */
    public const CHOICES = [
        'weather' => ['sunny', 'cloudy', 'rain', 'heavy_rain', 'wind', 'fog'],
        'smell' => ['none', 'sewage', 'chemical', 'rotten_eggs', 'oil', 'other'],
        'colour' => ['clear', 'brown', 'green', 'black', 'red', 'milky', 'other'],
        'water_flow' => ['still', 'slow', 'fast', 'flood', 'dry'],
        'pollution_source' => ['none_seen', 'industry', 'tannery', 'waste_dump', 'farm', 'traffic', 'sewage_pipe', 'other'],
        'problem' => ['no_access', 'broken_equipment', 'spill', 'not_enough_water', 'safety', 'other'],
    ];

    protected $attributes = ['kind' => 'note', 'version' => 1];

    protected function alsoOf(): array
    {
        return ['parent_id' => self::class, 'sampling_site_id' => SamplingSite::class, 'sample_id' => Sample::class];
    }
}
