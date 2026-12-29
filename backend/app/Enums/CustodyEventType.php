<?php

namespace App\Enums;

/** What a person did with a container. STEP 17 adds the transfer between two people. */
enum CustodyEventType: string
{
    case Taken = 'taken';
    case Moved = 'moved';
    case Stored = 'stored';
    case Checked = 'checked';

    public function label(): string
    {
        return match ($this) {
            self::Taken => 'Taken into custody', self::Moved => 'Moved to location', self::Stored => 'Placed in storage', self::Checked => 'Checked',
        };
    }

    public function needsLocation(): bool
    {
        return in_array($this, [self::Moved, self::Stored], true);
    }

    /** Who has the container afterwards; NULL: nobody. */
    public function holder(?int $before, int $by): ?int
    {
        return match ($this) {
            self::Taken => $by, self::Stored => null, self::Checked => $before,
            // Out of somebody's hands into those of the person who moves it; what is in storage stays in storage.
            self::Moved => $before === null ? null : $by,
        };
    }
}
