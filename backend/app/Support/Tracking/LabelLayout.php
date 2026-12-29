<?php

namespace App\Support\Tracking;

use App\Exceptions\ApiException;
use App\Support\FrontendUrl;

/**
 * Where everything on a label is, in millimetres. The text has a box of its own, so it can
 * never cover a code. labels/worker.py only draws what is decided here.
 */
final class LabelLayout
{
    /** key => [name, width, height] of one label */
    public const SIZES = ['small' => ['Small label', 50, 25], 'bottle' => ['Bottle label', 100, 50], 'a4' => ['A4 sheet with 21 labels', 63.5, 38.1], 'custom' => ['Custom size', null, null]];

    /** 3 columns and 7 rows, e.g. Avery L7160. */
    private const A4 = ['width' => 210, 'height' => 297, 'columns' => 3, 'rows' => 7, 'left' => 7.25, 'top' => 15.15, 'step_x' => 66, 'step_y' => 38.1];

    public const LIMITS = ['width' => [20, 210], 'height' => [10, 297]];

    public const SYMBOLS = ['qr', 'barcode', 'both'];

    public const FIELDS = ['container', 'type', 'date', 'preservation'];

    /** Below these widths of one module a normal phone or scanner has trouble. */
    private const QR_MODULE = 0.25;

    private const BAR_MODULE = 0.19;

    private const BAR_HEIGHT = 5;

    /** Start, 11 characters, check digit and stop; and ten white modules on each side. */
    private const BAR_MODULES = 13 * 11 + 13 + 20;

    /** Bytes that fit into QR version 1, 2, 3 … with error correction M. */
    private const QR_BYTES = [14, 26, 42, 62, 84, 106, 122, 152, 180, 213];

    private function __construct(public readonly float $width, public readonly float $height, private readonly array $settings) {}

    /** @param  array<string, mixed>  $settings  {size, width?, height?, symbols, fields} */
    public static function of(array $settings): self
    {
        [, $width, $height] = self::SIZES[$settings['size']];

        return new self((float) ($width ?? $settings['width']), (float) ($height ?? $settings['height']), $settings);
    }

    /** @return array<string, float|int> */
    public function sheet(): array
    {
        return $this->settings['size'] === 'a4' ? self::A4
            : ['width' => $this->width, 'height' => $this->height, 'columns' => 1, 'rows' => 1, 'left' => 0, 'top' => 0, 'step_x' => 0, 'step_y' => 0];
    }

    public function perSheet(): int
    {
        return $this->sheet()['columns'] * $this->sheet()['rows'];
    }

    /** @return array<string, mixed> */
    public function boxes(): array
    {
        $margin = min(2.5, max(1, 0.06 * $this->height));
        [$w, $h] = [$this->width - 2 * $margin, $this->height - 2 * $margin];
        $box = fn (float $x, float $y, float $w, float $h) => ['x' => round($margin + $x, 3), 'y' => round($margin + $y, 3), 'w' => round($w, 3), 'h' => round($h, 3)];
        $symbols = $this->settings['symbols'];
        $line = min(3.4, max(1.8, 0.11 * $this->height)); // the code in letters
        $qr = $bar = null;
        $above = $h;

        if ($symbols !== 'qr') {
            $bars = $symbols === 'both' ? min(12, max(4, 0.26 * $h)) : min(18, max(4, 0.42 * $h));
            $above = $h - $bars - $line - 0.8;
            $bar = [...$box(0, $h - $bars - $line, $w, $bars), 'module' => round(min(0.5, $w / self::BAR_MODULES), 4)];
            $code = $box(0, $h - $line, $w, $line);
        }
        $text = $box(0, 0, $w, $above);
        if ($symbols !== 'barcode') {
            $wide = $w >= 1.35 * $above;
            $side = $wide ? min($above, 0.5 * $w) : min($w, 0.62 * $above);
            $qr = [...$box($wide ? 0 : ($w - $side) / 2, 0, $side, $side), 'side' => round($side, 3)];
            $text = $wide ? $box($side + 0.8, 0, $w - $side - 0.8, $above) : $box(0, $side + 0.5, $w, $above - $side - 0.5);
            if ($symbols === 'qr') { // the code in letters is the last line of the text
                $code = ['x' => $text['x'], 'y' => round($text['y'] + $text['h'] - $line, 3), 'w' => $text['w'], 'h' => $line];
                $text['h'] = round($text['h'] - $line - 0.3, 3);
            }
        }

        return ['width' => $this->width, 'height' => $this->height, 'qr' => $qr, 'bar' => $bar, 'code' => $code, 'text' => $text];
    }

    /** What to know before printing. @return list<array{code: string, message: string}> */
    public function warnings(): array
    {
        $boxes = $this->boxes();
        $found = self::addressWarnings();
        if ($boxes['qr'] !== null && $boxes['qr']['side'] / (self::qrModules(self::url(str_repeat('2', CodeFormat::LENGTH))) + 8) < self::QR_MODULE) {
            $found[] = ['code' => 'qr_small', 'message' => 'The QR code is too small for a normal phone or scanner. Choose a larger label, or only one kind of code.'];
        }
        if ($boxes['bar'] !== null && ($boxes['bar']['module'] < self::BAR_MODULE || $boxes['bar']['h'] < self::BAR_HEIGHT)) {
            $found[] = ['code' => 'barcode_small', 'message' => 'The barcode is too small for a normal scanner. Choose a wider label, or only the QR code.'];
        }
        if ($boxes['text']['h'] < 2.1 * (($boxes['text']['w'] < 22 ? 2 : 1) + count($this->settings['fields'] ?? []))) {
            $found[] = ['code' => 'text_small', 'message' => 'Not all of the text fits on this label. Choose fewer fields or a larger label.'];
        }

        return $found;
    }

    public function requireRoom(): void
    {
        $text = $this->boxes()['text'];
        $text['h'] >= 1.9 && $text['w'] >= 8 || throw ApiException::unprocessable('This label is too small for a code and the sample ID.', ['size' => ['This label is too small for a code and the sample ID.']]);
    }

    /** The address in the QR codes is printed for years. @return list<array{code: string, message: string}> */
    private static function addressWarnings(): array
    {
        $url = (string) config('metalindex.frontend_url');
        $host = (string) parse_url($url, PHP_URL_HOST);
        $found = [];
        if ($host === 'localhost' || str_ends_with($host, '.localhost') || str_starts_with($host, '127.') || $host === '[::1]') {
            $found[] = ['code' => 'address_local', 'message' => "The QR codes would lead to {$host}, which only works on this computer. Set FRONTEND_URL to the public address first."];
        }
        if (parse_url($url, PHP_URL_SCHEME) !== 'https') {
            $found[] = ['code' => 'address_not_https', 'message' => 'The address in the QR codes does not start with https://. Phones do not open the camera on such a page.'];
        }

        return $found;
    }

    public static function url(string $code): string
    {
        return FrontendUrl::to("s/{$code}");
    }

    private static function qrModules(string $url): int
    {
        foreach (self::QR_BYTES as $i => $bytes) {
            if (strlen($url) <= $bytes) {
                return 21 + 4 * $i;
            }
        }

        return 21 + 4 * count(self::QR_BYTES);
    }
}
