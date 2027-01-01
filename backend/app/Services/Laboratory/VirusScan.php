<?php

namespace App\Services\Laboratory;

use App\Exceptions\ApiException;
use Illuminate\Validation\ValidationException;

/** Asks a ClamAV daemon about a file, when one is configured (CLAMAV_ADDRESS). Without one nothing is claimed. */
class VirusScan
{
    public const CLEAN = 'clean';

    public const NOT_SCANNED = 'not_scanned';

    public static function isSetUp(): bool
    {
        return (string) config('metalindex.uploads.clamav') !== '';
    }

    /** @return string CLEAN or NOT_SCANNED */
    public function of(string $path): string
    {
        if (! self::isSetUp()) {
            return self::NOT_SCANNED;
        }
        $answer = rescue(fn () => $this->ask($path));
        // A scanner that should be there and is not must not let files through unnoticed.
        is_string($answer) && preg_match('/(OK|FOUND)\s*$/', rtrim($answer, "\0\n ")) === 1 || throw new ApiException('The file could not be checked for viruses, so it was not saved. Please try again later.', 503, errorCode: 'scanner_unavailable');
        str_ends_with(rtrim($answer, "\0\n "), 'FOUND') && throw ValidationException::withMessages(['file' => ['The virus scanner found something in this file, so it was not saved.']]);

        return self::CLEAN;
    }

    /** The INSTREAM command: pieces with their length in front, and a piece of length 0 at the end. */
    private function ask(string $path): string
    {
        $socket = stream_socket_client(config('metalindex.uploads.clamav'), $code, $message, 5) ?: throw new ApiException("No virus scanner: {$message}", 503);
        stream_set_timeout($socket, 30);
        $file = fopen($path, 'rb');
        try {
            fwrite($socket, "zINSTREAM\0");
            while (! feof($file)) {
                $piece = (string) fread($file, 65536);
                $piece === '' || fwrite($socket, pack('N', strlen($piece)).$piece);
            }
            fwrite($socket, pack('N', 0));

            return (string) stream_get_contents($socket);
        } finally {
            fclose($file);
            fclose($socket);
        }
    }
}
