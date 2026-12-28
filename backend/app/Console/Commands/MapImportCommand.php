<?php

namespace App\Console\Commands;

use App\Services\Map\LayerImport;
use App\Support\Map\SystemLayers;
use Illuminate\Console\Command;
use Throwable;

class MapImportCommand extends Command
{
    protected $signature = 'metalindex:map-import {layers?* : Codes of the layers; empty: all} {--force : Import again although nothing changed}';

    protected $description = 'Import the system map layers from the downloaded files';

    public function handle(LayerImport $import): int
    {
        $codes = $this->argument('layers') ?: array_keys(SystemLayers::all());
        $unknown = array_diff($codes, array_keys(SystemLayers::all()));
        if ($unknown !== []) {
            $this->error('Unknown layer: '.implode(', ', $unknown).'. Known: '.implode(', ', array_keys(SystemLayers::all())).'.');

            return self::INVALID;
        }
        is_dir(config('map.data_path')) || mkdir(config('map.data_path'), 0775, true);
        $lock = fopen(config('map.data_path').'/import.lock', 'c');
        if (! flock($lock, LOCK_EX | LOCK_NB)) {
            $this->error('Another import is running.');

            return self::FAILURE;
        }

        $failed = 0;
        foreach ($codes as $code) {
            $start = microtime(true);
            try {
                $version = $import->run($code, (bool) $this->option('force'), $this->output->isVerbose() ? fn (int $read) => $this->output->write("\r  {$code}: ".number_format($read)) : null);
            } catch (Throwable $e) {
                $failed++;
                $this->error("{$code}: {$e->getMessage()} The version in use was kept.");
                report($e);

                continue;
            }
            if ($version === null) {
                $this->line("{$code}: already imported, nothing changed.");

                continue;
            }
            $this->info(sprintf('%s: %s shapes, version %d, %.0f s.', $code, number_format($version->features_count), $version->number, microtime(true) - $start));
            foreach ($version->skipped ?? [] as $reason => $count) {
                $this->warn('  '.number_format($count)." skipped {$reason}");
            }
        }

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }
}
