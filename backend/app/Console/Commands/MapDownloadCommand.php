<?php

namespace App\Console\Commands;

use App\Support\Map\RemoteZip;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

class MapDownloadCommand extends Command
{
    protected $signature = 'metalindex:map-download {source : admin, unions, osm, landcover, hydrorivers or hydrobasins} {--force : Download files again that are already there}';

    protected $description = 'Download the source files of the system map layers';

    private const AGENT = 'map-data-download/1.0';

    public function handle(): int
    {
        $source = config('map.downloads.'.$this->argument('source'));
        if (! is_array($source)) {
            $this->error('Unknown source. Choose one of: '.implode(', ', array_keys(config('map.downloads'))).'.');

            return self::INVALID;
        }
        $folder = config('map.data_path').DIRECTORY_SEPARATOR.$this->argument('source');
        is_dir($folder) || mkdir($folder, 0775, true);

        try {
            [$address, $modified, $files] = isset($source['members']) ? $this->members($source, $folder) : $this->files($source, $folder);
        } catch (Throwable $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        file_put_contents($folder.'/source.json', json_encode([
            'address' => $address,
            'modified' => $modified === null ? null : Carbon::parse($modified)->toDateString(),
            'downloaded_at' => now()->toIso8601String(),
            'files' => $files,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        $this->info('Done: '.$folder);

        return self::SUCCESS;
    }

    private function members(array $source, string $folder): array
    {
        $zip = new RemoteZip($source['url'], self::AGENT);
        $files = [];
        foreach ($zip->members as $name => $member) {
            if (preg_match($source['members'], $name) !== 1) {
                continue;
            }
            $file = basename($name); // never a path out of the folder
            $target = $folder.'/'.$file;
            if ($this->option('force') || ! is_file($target) || hash_file('crc32b', $target) !== $member['crc']) {
                $this->line(sprintf('%s (%.1f MB)', $file, $member['packed'] / 1e6));
                $zip->extract($name, $target);
            }
            $files[$file] = filesize($target);
        }
        $files !== [] || throw new RuntimeException('The ZIP has none of the expected files. The provider may have renamed them.');

        return [$zip->address, $zip->modified, $files];
    }

    private function files(array $source, string $folder): array
    {
        $files = [];
        $modified = null;
        foreach ($source['files'] ?? [''] as $name) {
            $url = $source['url'].$name;
            $file = basename($name ?: $source['url']);
            $target = $folder.'/'.$file;
            if ($this->option('force') || ! is_file($target)) {
                $this->line($file);
                $response = Http::withHeaders(['User-Agent' => self::AGENT])->connectTimeout(20)->timeout(3600)->sink($target.'.part')->get($url);
                clearstatcache();
                $length = (int) $response->header('Content-Length');
                if (! $response->successful() || ($length > 0 && $length !== filesize($target.'.part'))) {
                    @unlink($target.'.part');
                    throw new RuntimeException("{$file} could not be downloaded (status {$response->status()}).");
                }
                rename($target.'.part', $target);
                $modified = $response->header('Last-Modified') ?: $modified;
            }
            $files[$file] = filesize($target);
        }

        return [$source['url'], $modified, $files];
    }
}
