<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Why a site is sampled. Pollution indices compare with background and reference sites. */
enum SitePurpose: string
{
    use HasLabels;

    case Impact = 'impact';
    case Upstream = 'upstream';
    case Downstream = 'downstream';
    case Background = 'background';
    case Reference = 'reference';
}
