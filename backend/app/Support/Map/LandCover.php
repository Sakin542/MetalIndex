<?php

namespace App\Support\Map;

use RuntimeException;

/**
 * ESA WorldCover: a picture of 3 x 3 degrees in each file, one byte (the class) for each
 * 10 m cell, WGS 84. Read directly from the original files: tiled TIFF, deflate, with
 * smaller copies for small scales (overviews).
 */
final class LandCover
{
    private const DEGREES = 3;

    /** Blocks of 1024 x 1024 cells, about 1 MB each, kept in memory. */
    private const KEEP = 24;

    /** @var array<string, array{file: resource, levels: list<array{width: int, tile: int, offsets: list<int>, lengths: list<int>}>}|null> */
    private array $files = [];

    /** @var array<string, string> */
    private array $blocks = [];

    public function __construct(private readonly string $folder) {}

    /** The class at a place; NULL: no data there. */
    public function at(float $longitude, float $latitude): ?int
    {
        [$file, $x, $y] = $this->cell($longitude, $latitude);
        $value = $file === null ? 0 : ord($this->row($file, 0, $y, $x, $x));

        return $value === 0 ? null : $value;
    }

    /**
     * Share of every class within a circle, from the 10 m cells whose centre is inside.
     *
     * @return array<int, float> class => percent, the largest first; empty: no data
     */
    public function shares(float $longitude, float $latitude, float $metres): array
    {
        $cell = self::DEGREES / 36000;
        $perLatitude = 111_320.0;
        $perLongitude = $perLatitude * cos(deg2rad($latitude));
        $counts = [];
        $half = $metres / $perLatitude;
        for ($lat = floor(($latitude - $half) / $cell) * $cell + $cell / 2; $lat <= $latitude + $half; $lat += $cell) {
            $dy = ($lat - $latitude) * $perLatitude;
            if (abs($dy) > $metres) {
                continue;
            }
            $dx = sqrt($metres ** 2 - $dy ** 2) / $perLongitude;
            for ($west = $longitude - $dx, $east = $longitude + $dx; $west < $east; $west = $next) {
                $next = min($east, (floor(($west + 1e-9) / self::DEGREES) + 1) * self::DEGREES);
                [$file, $x0, $y] = $this->cell($west, $lat);
                if ($file === null) {
                    continue;
                }
                $x1 = min(35999, $x0 + max(0, (int) round(($next - $west) / $cell) - 1));
                foreach (count_chars($this->row($file, 0, $y, $x0, $x1), 1) as $class => $n) {
                    $counts[$class] = ($counts[$class] ?? 0) + $n;
                }
            }
        }
        unset($counts[0]);
        $total = array_sum($counts);
        arsort($counts);

        return array_map(fn (int $n) => round($n * 100 / $total, 1), $counts);
    }

    /** One picture of a web map, 256 x 256. @param  array<int, string>  $colors  class => #rrggbb */
    public function tile(int $z, int $x, int $y, array $colors): string
    {
        $image = imagecreate(256, 256);
        imagecolortransparent($image, imagecolorallocate($image, 255, 255, 255));
        $palette = [];
        foreach ($colors as $class => $hex) {
            $palette[$class] = imagecolorallocate($image, ...sscanf($hex, '#%02x%02x%02x'));
        }
        $degrees = 360 / 2 ** $z / 256;
        $level = max(0, min(6, (int) floor(log($degrees / (self::DEGREES / 36000), 2) + 0.01)));
        $lng = [];
        for ($i = 0; $i < 256; $i++) {
            $lng[$i] = ($x * 256 + $i + 0.5) * $degrees - 180;
        }
        for ($j = 0; $j < 256; $j++) {
            $lat = rad2deg(atan(sinh(M_PI * (1 - 2 * ($y + ($j + 0.5) / 256) / 2 ** $z))));
            $rows = [];
            for ($i = 0; $i < 256; $i++) {
                $west = (int) floor($lng[$i] / self::DEGREES);
                $rows[$west] ??= $this->line($lng[$i], $lat, $level, $lng[0], $lng[255]);
                if ($rows[$west] === false) {
                    continue;
                }
                [$bytes, $first, $width] = $rows[$west];
                $class = ord($bytes[(int) (($lng[$i] - $west * self::DEGREES) / self::DEGREES * $width) - $first]);
                isset($palette[$class]) && imagesetpixel($image, $i, $j, $palette[$class]);
            }
        }
        ob_start();
        imagepng($image, null, 6);

        return (string) ob_get_clean();
    }

    /** The cells of one row that a picture needs from one file. @return array{string, int, int}|false */
    private function line(float $longitude, float $latitude, int $level, float $from, float $to): array|false
    {
        $file = $this->file($longitude, $latitude);
        if ($file === null) {
            return false;
        }
        $width = $this->files[$file]['levels'][$level]['width'];
        $west = floor($longitude / self::DEGREES) * self::DEGREES;
        $north = (floor($latitude / self::DEGREES) + 1) * self::DEGREES;
        $first = max(0, (int) (($from - $west) / self::DEGREES * $width));
        $last = min($width - 1, (int) (($to - $west) / self::DEGREES * $width));

        return [$this->row($file, $level, min($width - 1, (int) (($north - $latitude) / self::DEGREES * $width)), $first, $last), $first, $width];
    }

    /** @return array{string|null, int, int} File, column and row of the 10 m cell */
    private function cell(float $longitude, float $latitude): array
    {
        $west = floor($longitude / self::DEGREES) * self::DEGREES;
        $north = (floor($latitude / self::DEGREES) + 1) * self::DEGREES;

        return [$this->file($longitude, $latitude), min(35999, (int) (($longitude - $west) * 12000)), min(35999, (int) (($north - $latitude) * 12000))];
    }

    private function row(string $file, int $level, int $y, int $from, int $to): string
    {
        $size = $this->files[$file]['levels'][$level]['tile'];
        $bytes = '';
        for ($block = intdiv($from, $size); $block <= intdiv($to, $size); $block++) {
            $start = max($from, $block * $size) - $block * $size;
            $end = min($to, $block * $size + $size - 1) - $block * $size;
            $bytes .= substr($this->block($file, $level, $block, intdiv($y, $size)), ($y % $size) * $size + $start, $end - $start + 1);
        }

        return $bytes;
    }

    private function block(string $file, int $level, int $column, int $row): string
    {
        $key = "{$file}/{$level}/{$column}/{$row}";
        if (! isset($this->blocks[$key])) {
            ['width' => $width, 'tile' => $size, 'offsets' => $offsets, 'lengths' => $lengths] = $this->files[$file]['levels'][$level];
            $index = $row * (int) ceil($width / $size) + $column;
            count($this->blocks) < self::KEEP || array_shift($this->blocks);
            if ($lengths[$index] === 0) {
                return $this->blocks[$key] = str_repeat("\0", $size * $size);
            }
            fseek($this->files[$file]['file'], $offsets[$index]);
            $data = gzuncompress((string) fread($this->files[$file]['file'], $lengths[$index]), $size * $size);
            strlen((string) $data) === $size * $size || throw new RuntimeException("{$file} is damaged. Download it again.");
            $this->blocks[$key] = $data;
        }

        return $this->blocks[$key];
    }

    private function file(float $longitude, float $latitude): ?string
    {
        $south = (int) floor($latitude / self::DEGREES) * self::DEGREES;
        $west = (int) floor($longitude / self::DEGREES) * self::DEGREES;
        $name = sprintf('%s%02d%s%03d', $south < 0 ? 'S' : 'N', abs($south), $west < 0 ? 'W' : 'E', abs($west));
        if (! array_key_exists($name, $this->files)) {
            $path = glob("{$this->folder}/*_{$name}_Map.tif")[0] ?? null;
            $this->files[$name] = $path === null ? null : $this->open($path);
        }

        return $this->files[$name] === null ? null : $name;
    }

    private function open(string $path): array
    {
        $file = fopen($path, 'rb');
        $head = (string) fread($file, 8);
        substr($head, 0, 4) === "II*\0" || throw new RuntimeException(basename($path).' is not a TIFF file this reader knows.');
        $levels = [];
        for ($at = unpack('V', $head, 4)[1]; $at !== 0; $at = unpack('V', (string) fread($file, 4))[1]) {
            fseek($file, $at);
            $count = unpack('v', (string) fread($file, 2))[1];
            $entries = (string) fread($file, $count * 12);
            $tags = [];
            for ($i = 0; $i < $count; $i++) {
                ['tag' => $tag, 'type' => $type, 'n' => $n] = unpack('vtag/vtype/Vn', $entries, $i * 12);
                $tags[$tag] = [$type, $n, substr($entries, $i * 12 + 8, 4)];
            }
            $back = ftell($file);
            $values = function (int $tag) use ($tags, $file): array {
                [$type, $n, $raw] = $tags[$tag];
                [$size, $code] = $type === 3 ? [2, 'v'] : [4, 'V'];
                if ($n * $size > 4) {
                    fseek($file, unpack('V', $raw)[1]);
                    $raw = (string) fread($file, $n * $size);
                }

                return array_values(unpack($code.$n, $raw));
            };
            // One byte per cell, deflate, no predictor.
            $values(258) === [8] && $values(259) === [8] && (! isset($tags[317]) || $values(317) === [1])
                || throw new RuntimeException(basename($path).' is packed in a way this reader does not know.');
            $levels[] = ['width' => $values(256)[0], 'tile' => $values(322)[0], 'offsets' => $values(324), 'lengths' => $values(325)];
            fseek($file, $back);
        }

        return ['file' => $file, 'levels' => $levels];
    }
}
