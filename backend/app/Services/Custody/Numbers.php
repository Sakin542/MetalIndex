<?php

namespace App\Services\Custody;

use App\Models\SampleCounter;
use Closure;

/** Running numbers of an organization. They only go up, so a number is never used again. */
class Numbers
{
    /**
     * Call it in a transaction: the counter stays locked until the record is saved.
     *
     * @param  string  $format  With {number} and {year}, e.g. "TR-{year}-{number}". A new year begins at 1.
     * @param  string  $of  Keeps equal formats apart, e.g. of two laboratories
     * @param  Closure(string): bool  $isTaken  A number that somebody typed before is skipped
     */
    public function next(string $format, Closure $isTaken, string $of = ''): string
    {
        $format = str_replace('{year}', now()->format('Y'), $format);
        $counter = SampleCounter::query()->createOrFirst(['scope' => $of.$format]);
        $number = (int) SampleCounter::query()->whereKey($counter->id)->lockForUpdate()->value('last_number');
        do {
            $text = str_replace('{number}', str_pad((string) ++$number, 4, '0', STR_PAD_LEFT), $format);
        } while ($isTaken($text));
        SampleCounter::query()->whereKey($counter->id)->update(['last_number' => $number]);

        return $text;
    }
}
