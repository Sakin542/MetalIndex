<?php

namespace App\Support\Tenancy;

use App\Models\User;
use Closure;
use Illuminate\Support\Facades\Cache;

/**
 * The only way to cache anything that comes from an organization: its ID is always part
 * of the key. Use rememberFor() when the value depends on what the person may see.
 */
final class TenantCache
{
    /**
     * @template T
     *
     * @param  Closure(): T  $value
     * @return T
     */
    public static function remember(string $key, int $seconds, Closure $value): mixed
    {
        return Cache::remember(self::key($key), $seconds, $value);
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $value
     * @return T
     */
    public static function rememberFor(User $user, string $key, int $seconds, Closure $value): mixed
    {
        return Cache::remember(self::key("user:{$user->getKey()}:{$key}"), $seconds, $value);
    }

    public static function forget(string $key): void
    {
        Cache::forget(self::key($key));
    }

    private static function key(string $key): string
    {
        return 'org:'.TenantContext::current()->requireId(self::class).':'.$key;
    }
}
