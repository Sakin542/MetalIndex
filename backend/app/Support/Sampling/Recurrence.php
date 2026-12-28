<?php

namespace App\Support\Sampling;

use App\Exceptions\ApiException;
use Carbon\CarbonImmutable;

/** The days of a repeated visit. Visits are whole days without a time, so no time zone can shift them. */
final class Recurrence
{
    public const EVERY = ['once', 'weekly', 'monthly', 'quarterly', 'seasonal'];

    public const MAX = 200;

    /**
     * Monthly and quarterly visits keep the day of the first one; in a shorter month they are
     * on its last day. Seasonal visits have the same distance from the first day of each season,
     * and are never later than its last day.
     *
     * @param  list<array{name: string, from: string, to: string}>  $seasons  Month and day, e.g. 03-01
     * @return list<string> Y-m-d
     */
    public static function dates(string $first, string $every, ?int $count = null, ?string $until = null, array $seasons = []): array
    {
        if ($every === 'once') {
            return [$first];
        }
        $count !== null || $until !== null || throw ApiException::unprocessable('Say how often the visit is repeated, or until which day.');
        $start = CarbonImmutable::parse($first, 'UTC');
        $next = match ($every) {
            'weekly' => fn (int $i) => $start->addWeeks($i),
            'monthly' => fn (int $i) => $start->addMonthsNoOverflow($i),
            'quarterly' => fn (int $i) => $start->addMonthsNoOverflow(3 * $i),
            'seasonal' => self::seasonal($start, $seasons),
        };
        $dates = [];
        for ($i = 0; $count === null || $i < $count; $i++) {
            $date = $next($i)->toDateString();
            if ($until !== null && $date > $until) {
                break;
            }
            $i < self::MAX || throw ApiException::unprocessable('A visit can be repeated '.self::MAX.' times at most.');
            $dates[] = $date;
        }

        return $dates;
    }

    /** @param  list<array{name: string, from: string, to: string}>  $seasons */
    public static function seasonOf(string $date, array $seasons): ?string
    {
        $day = substr($date, 5);
        foreach ($seasons as ['name' => $name, 'from' => $from, 'to' => $to]) {
            if ($from <= $to ? $day >= $from && $day <= $to : $day >= $from || $day <= $to) {
                return $name;
            }
        }

        return null;
    }

    /** @return \Closure(int): CarbonImmutable */
    private static function seasonal(CarbonImmutable $start, array $seasons): \Closure
    {
        usort($seasons, fn (array $a, array $b) => $a['from'] <=> $b['from']);
        $name = self::seasonOf($start->toDateString(), $seasons) ?? throw ApiException::unprocessable('The first visit is not in any of the seasons.');
        $current = array_search($name, array_column($seasons, 'name'), true);
        $year = $start->year - ($start->format('m-d') < $seasons[$current]['from'] ? 1 : 0);
        $offset = (int) self::day($year, $seasons[$current]['from'])->diffInDays($start);

        return function (int $i) use ($seasons, $current, $year, $offset) {
            $season = $seasons[($current + $i) % count($seasons)];
            $in = $year + intdiv($current + $i, count($seasons));
            $end = self::day($in + ($season['to'] < $season['from'] ? 1 : 0), $season['to']);

            return self::day($in, $season['from'])->addDays($offset)->min($end);
        };
    }

    /** 29 February is the 28th in most years. */
    private static function day(int $year, string $monthDay): CarbonImmutable
    {
        [$month, $day] = array_map(intval(...), explode('-', $monthDay));
        $first = CarbonImmutable::create($year, $month, 1, 0, 0, 0, 'UTC');

        return $first->day(min($day, $first->daysInMonth));
    }
}
