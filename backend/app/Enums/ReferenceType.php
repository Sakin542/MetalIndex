<?php

namespace App\Enums;

/** What kind of reference value a standard is. */
enum ReferenceType: string
{
    /** A regulatory or health-based limit, e.g. a WHO drinking-water guideline value. */
    case Guideline = 'guideline';

    /** A natural geochemical background concentration, e.g. average shale. */
    case Background = 'background';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
