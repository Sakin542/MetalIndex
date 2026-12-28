<?php

namespace App\Support\Map;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Single files out of a large ZIP on a web server, without the rest of it. Needs a server that
 * answers Range requests. No ZIP64: sources above 4 GB are refused.
 */
final class RemoteZip
{
    private const TAIL = 66_000; // the longest possible end record with its comment

    /** @var array<string, array{method: int, crc: string, packed: int, size: int, offset: int}> */
    public readonly array $members;

    public readonly ?string $modified;

    /** The address after the redirects, without its query: it names the dated file behind "latest". */
    public readonly string $address;

    public function __construct(private readonly string $url, private readonly string $agent)
    {
        $response = $this->range('-'.self::TAIL);
        $tail = $response->body();
        $end = strrpos($tail, "PK\5\6");
        $end !== false || throw new RuntimeException('This is not a ZIP file.');
        ['size' => $size, 'offset' => $offset] = unpack('Vsize/Voffset', $tail, $end + 12);
        $offset !== 0xFFFFFFFF || throw new RuntimeException('ZIP files above 4 GB are not supported.');
        $directory = $this->range($offset.'-'.($offset + $size - 1))->body();

        $members = [];
        for ($at = 0; substr($directory, $at, 4) === "PK\1\2"; $at += 46 + $h['name'] + $h['extra'] + $h['comment']) {
            $h = unpack('vmethod/vtime/vdate/Vcrc/Vpacked/Vsize/vname/vextra/vcomment/vdisk/vinternal/Vexternal/Voffset', $directory, $at + 10);
            $members[substr($directory, $at + 46, $h['name'])] = ['method' => $h['method'], 'crc' => sprintf('%08x', $h['crc']), 'packed' => $h['packed'], 'size' => $h['size'], 'offset' => $h['offset']];
        }
        $this->members = $members;
        $this->modified = $response->header('Last-Modified') ?: null;
        $this->address = strtok((string) ($response->effectiveUri() ?? $this->url), '?');
    }

    /** Writes one member to $target; a broken download leaves nothing behind. */
    public function extract(string $name, string $target): void
    {
        $member = $this->members[$name];
        $local = unpack('vname/vextra', $this->range(($member['offset'] + 26).'-'.($member['offset'] + 29))->body());
        $start = $member['offset'] + 30 + $local['name'] + $local['extra'];
        $packed = $target.'.packed';
        $part = $target.'.part';

        try {
            $member['packed'] > 0 ? $this->range($start.'-'.($start + $member['packed'] - 1), $packed) : touch($packed);
            $in = fopen($packed, 'rb');
            $out = fopen($part, 'wb');
            $hash = hash_init('crc32b');
            $inflate = $member['method'] === 8 ? inflate_init(ZLIB_ENCODING_RAW) : null;
            $written = 0;
            while (! feof($in)) {
                $chunk = (string) fread($in, 1 << 20);
                $chunk = $inflate ? inflate_add($inflate, $chunk) : $chunk;
                $written += strlen($chunk);
                $written <= $member['size'] || throw new RuntimeException("{$name} is larger than the ZIP says.");
                hash_update($hash, $chunk);
                fwrite($out, $chunk);
            }
            fclose($in);
            fclose($out);
            hash_final($hash) === $member['crc'] || throw new RuntimeException("{$name} arrived damaged. Run the command again.");
            rename($part, $target);
        } finally {
            foreach ([$packed, $part] as $file) {
                is_file($file) && @unlink($file);
            }
        }
    }

    private function range(string $bytes, ?string $sink = null): \Illuminate\Http\Client\Response
    {
        $request = Http::withHeaders(['User-Agent' => $this->agent, 'Range' => 'bytes='.$bytes])->connectTimeout(20)->timeout(3600);
        $response = ($sink === null ? $request : $request->sink($sink))->get($this->url);
        $response->status() === 206 || throw new RuntimeException("The server answered {$response->status()} instead of a part of the file.");
        $sink === null || $response->toPsrResponse()->getBody()->close(); // Windows does not delete an open file

        return $response;
    }
}
