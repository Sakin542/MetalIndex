<?php

namespace App\Support;

/** "Chrome on Windows" from a User-Agent header. For display only. */
final class DeviceName
{
    private const BROWSERS = [
        'Edg' => 'Edge', 'OPR/' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'Firefox/' => 'Firefox',
        'FxiOS' => 'Firefox', 'CriOS' => 'Chrome', 'Chrome/' => 'Chrome', 'Safari/' => 'Safari',
    ];

    private const SYSTEMS = [
        'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows',
        'Mac OS X' => 'macOS', 'CrOS' => 'ChromeOS', 'Linux' => 'Linux',
    ];

    public static function from(?string $userAgent): string
    {
        $browser = self::match(self::BROWSERS, (string) $userAgent);
        $system = self::match(self::SYSTEMS, (string) $userAgent);

        return match (true) {
            $browser !== null && $system !== null => "{$browser} on {$system}",
            $browser !== null, $system !== null => $browser ?? $system,
            default => 'Unknown device',
        };
    }

    /** @param  array<string, string>  $names */
    private static function match(array $names, string $userAgent): ?string
    {
        foreach ($names as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                return $name;
            }
        }

        return null;
    }
}
