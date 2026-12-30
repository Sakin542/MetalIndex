<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** What a photo of the field work shows. A plan can require some of them. */
enum FieldPhotoCategory: string
{
    use HasLabels;

    case SiteOverview = 'site_overview';
    case SamplingPoint = 'sampling_point';
    case Sample = 'sample';
    case Label = 'label';
    case Equipment = 'equipment';
    case Problem = 'problem';

    public function label(): string
    {
        return $this === self::Sample ? 'Sample and container' : ucfirst(str_replace('_', ' ', $this->value));
    }
}
