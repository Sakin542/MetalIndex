<?php

namespace App\Services\Spatial;

use App\Exceptions\ApiException;
use Closure;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessTimedOutException;
use Symfony\Component\Process\Process;

/**
 * Runs one job in Python (spatial/worker.py, or labels/worker.py) as a child process. It gets
 * only what it needs: no database, no address, and none of the environment of the application.
 */
class Worker
{
    /**
     * @param  array<string, mixed>  $job
     * @param  Closure(int): void|null  $progress  Percent; may throw to stop the calculation
     * @param  string  $folder  "spatial" or "labels"
     * @return array<string, mixed>  Of a calculation: result and software
     */
    public function run(array $job, ?Closure $progress = null, string $folder = 'spatial'): array
    {
        $seconds = (int) config('spatial.limits.seconds');
        $input = json_encode([...$job, 'max_cells' => config('spatial.limits.cells'), 'max_memory_mb' => config('spatial.limits.memory_mb')], JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);
        $process = new Process([config('spatial.python'), '-I', '-X', 'utf8', '-c', 'import sys, runpy; sys.path.insert(0, sys.argv[1]); runpy.run_path(sys.argv[1] + "/worker.py", run_name="__main__")', base_path($folder)], base_path($folder), $this->environment(), $input, $seconds);

        try {
            $process->start();
            while ($process->isRunning()) {
                $process->checkTimeout();
                if (preg_match_all('/^P (\d+)/m', $process->getIncrementalErrorOutput(), $steps) > 0 || $progress !== null) {
                    $progress === null || $progress((int) (end($steps[1]) ?: 0));
                }
                usleep(20_000);
            }
        } catch (ProcessTimedOutException) {
            throw ApiException::unprocessable($folder === 'spatial'
                ? "The calculation took longer than {$seconds} seconds and was stopped. Use fewer sites, larger cells or fewer permutations."
                : 'The file took too long. Choose fewer labels.');
        } finally {
            $process->isRunning() && $process->stop(0);
        }

        $answer = json_decode($process->getOutput(), true);
        if (! $process->isSuccessful() || ! is_array($answer)) {
            throw new RuntimeException("The {$folder} worker stopped with code ".$process->getExitCode().': '.mb_substr(trim($process->getErrorOutput()), -1500));
        }
        isset($answer['refused']) && throw ApiException::unprocessable($answer['refused']);

        return $answer;
    }

    /** Everything of the application is switched off, passwords included; only what a program needs to start stays. @return array<string, string|false> */
    private function environment(): array
    {
        $keep = array_flip(['PATH', 'SYSTEMROOT', 'WINDIR', 'TEMP', 'TMP', 'TMPDIR', 'LANG', 'LC_ALL', 'HOME', 'USERPROFILE']);
        $kept = fn ($v, $name) => isset($keep[strtoupper((string) $name)]);
        $off = array_filter(array_fill_keys(array_keys([...getenv(), ...$_ENV, ...$_SERVER]), false), fn ($v, $name) => ! $kept($v, $name), ARRAY_FILTER_USE_BOTH);

        // Given by name: under a web server Process does not pass them on, and Python does not start on Windows without SystemRoot.
        return [...$off, ...array_filter(getenv(), $kept, ARRAY_FILTER_USE_BOTH), 'OMP_NUM_THREADS' => '2', 'OPENBLAS_NUM_THREADS' => '2'];
    }
}
