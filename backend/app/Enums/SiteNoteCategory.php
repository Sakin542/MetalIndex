<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** What a note of a sampling site is about. */
enum SiteNoteCategory: string
{
    use HasLabels;

    case General = 'general';
    case Access = 'access';
    case Safety = 'safety';
    case PollutionSource = 'pollution_source';
    case Weather = 'weather';
    case Observation = 'observation';

    /** Only for people who work in the project, not for viewers. */
    public const INTERNAL = [self::Access, self::Safety];
}
