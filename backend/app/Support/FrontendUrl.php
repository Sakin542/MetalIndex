<?php

namespace App\Support;

/**
 * Builds links to pages of the React frontend (FRONTEND_URL), e.g. for emails.
 */
final class FrontendUrl
{
    /**
     * @param  array<string, scalar|null>  $query
     */
    public static function to(string $path, array $query = []): string
    {
        $url = config('metalindex.frontend_url').'/'.ltrim($path, '/');
        $query = array_filter($query, fn ($value) => $value !== null);

        return $query === [] ? $url : $url.'?'.http_build_query($query, '', '&', PHP_QUERY_RFC3986);
    }
}
