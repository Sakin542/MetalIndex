<?php

namespace App\Services\Map\Places;

use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

/**
 * Nominatim, the search of OpenStreetMap. Its rules for the public server
 * (operations.osmfoundation.org/policies/nominatim): at most one request per second for the
 * whole application, no search while typing, results are kept, and the application says who
 * it is. An own server: MAP_SEARCH_URL.
 *
 * What is kept here comes from the public service and belongs to no organization, so it is
 * shared; only a hash of the text is stored.
 */
final class NominatimSearch implements PlaceSearch
{
    /** @param  array<string, mixed>  $settings  config('map.search') */
    public function __construct(private readonly array $settings) {}

    public function attribution(): string
    {
        return '© OpenStreetMap contributors';
    }

    public function find(string $text): array
    {
        $text = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $text)));
        $key = 'places:'.hash('sha256', $this->settings['url'].'|'.$this->settings['countries'].'|'.$text);

        return Cache::get($key) ?? $this->ask($text, $key);
    }

    private function ask(string $text, string $key): array
    {
        self::requirePublicAddress($this->settings['url']);
        try {
            // One after the other, for everybody together.
            $response = Cache::lock('places:turn', 20)->block(5, function () use ($text) {
                $wait = (float) Cache::get('places:last', 0) + $this->settings['pause_ms'] / 1000 - microtime(true);
                $wait <= 0 || usleep((int) (min($wait, 5) * 1e6));
                try {
                    return Http::withHeaders(['User-Agent' => $this->settings['user_agent'], 'Referer' => config('metalindex.frontend_url')])
                        ->withoutRedirecting()->connectTimeout(3)->timeout($this->settings['timeout'])
                        ->get($this->settings['url'], array_filter(['q' => $text, 'format' => 'jsonv2', 'limit' => 8, 'countrycodes' => $this->settings['countries'], 'accept-language' => 'en']));
                } finally {
                    Cache::put('places:last', microtime(true), 60);
                }
            });
        } catch (ConnectionException|LockTimeoutException) {
            throw new PlaceSearchFailed;
        }
        if (! $response->ok() || ! is_array($response->json())) {
            throw new PlaceSearchFailed;
        }

        $places = [];
        foreach (array_slice($response->json(), 0, 8) as $row) {
            if (! is_array($row) || ! is_numeric($row['lat'] ?? null) || ! is_numeric($row['lon'] ?? null)) {
                continue;
            }
            $detail = mb_substr((string) ($row['display_name'] ?? ''), 0, 250);
            // [south, north, west, east]
            $box = is_array($row['boundingbox'] ?? null) && count($row['boundingbox']) === 4 ? array_map(floatval(...), $row['boundingbox']) : null;
            $places[] = [
                'name' => mb_substr((string) (($row['name'] ?? '') ?: explode(',', $detail)[0]), 0, 150), 'detail' => $detail, 'latitude' => (float) $row['lat'], 'longitude' => (float) $row['lon'],
                'bounds' => $box === null ? null : [$box[2], $box[0], $box[3], $box[1]],
            ];
        }
        Cache::put($key, $places, now()->addDays($this->settings['cache_days']));

        return $places;
    }

    /** The address comes from the settings. A mistake there must not reach a machine inside the network. */
    private static function requirePublicAddress(string $url): void
    {
        $host = (string) parse_url($url, PHP_URL_HOST);
        $isAddress = filter_var(trim($host, '[]'), FILTER_VALIDATE_IP) !== false;
        $ok = parse_url($url, PHP_URL_SCHEME) === 'https' && $host !== '' && str_contains($host, '.') && ! $isAddress
            && preg_match('/\.(localhost|local|internal|lan|home|test)$/i', $host) !== 1;
        $ok || throw new PlaceSearchFailed('MAP_SEARCH_URL must be a public https address.');
    }
}
