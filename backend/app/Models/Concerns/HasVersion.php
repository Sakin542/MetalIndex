<?php

namespace App\Models\Concerns;

use App\Exceptions\ApiException;

/**
 * A number that goes up with every change. A form sends the number it was opened with, so a
 * change made in the meantime is noticed and not overwritten.
 */
trait HasVersion
{
    public static function bootHasVersion(): void
    {
        // Returns nothing: an answer would stop the other listeners, e.g. those of ProtectsScientificHistory.
        static::updating(function (self $model): void {
            $model->setAttribute('version', (int) $model->getRawOriginal('version') + 1);
        });
    }

    /** Call it on a record that was read with a lock. */
    public function requireVersion(int $opened): void
    {
        $opened === (int) $this->getAttribute('version') || throw new ApiException(
            'Somebody else changed this in the meantime. Load it again before you save, so their change is not lost.', 409, errorCode: 'edit_conflict',
        );
    }
}
