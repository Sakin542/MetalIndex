<?php

namespace Tests\Unit\Tracking;

use App\Support\Tracking\CodeFormat;
use PHPUnit\Framework\TestCase;

class CodeFormatTest extends TestCase
{
    public function test_codes_are_different_and_use_only_clear_characters(): void
    {
        $codes = array_map(fn () => CodeFormat::make(), range(1, 5000));
        $this->assertCount(5000, array_unique($codes));
        foreach ($codes as $code) {
            $this->assertMatchesRegularExpression('/^[2-9A-HJKMNP-Z]{11}$/D', $code);
            $this->assertSame($code, CodeFormat::read($code));
        }
        $this->assertDoesNotMatchRegularExpression('/[01OIL]/', CodeFormat::ALPHABET);
    }

    public function test_every_single_wrong_character_and_swapped_neighbours_are_found(): void
    {
        foreach (range(1, 40) as $_) {
            $code = CodeFormat::make();
            for ($i = 0; $i < CodeFormat::LENGTH; $i++) {
                foreach (str_split(CodeFormat::ALPHABET) as $other) {
                    $other === $code[$i] || $this->assertNull(CodeFormat::read(substr_replace($code, $other, $i, 1)));
                }
                if ($i > 0 && $i < CodeFormat::LENGTH - 1 && $code[$i] !== $code[$i - 1]) {
                    $this->assertNull(CodeFormat::read(substr_replace($code, $code[$i].$code[$i - 1], $i - 1, 2)));
                }
            }
        }
    }

    public function test_typed_codes_are_read_and_other_text_is_not(): void
    {
        $code = CodeFormat::make();
        $this->assertSame($code, CodeFormat::read(' '.strtolower(substr($code, 0, 4).'-'.substr($code, 4)).' '));
        foreach (['', 'https://example.org/s/'.$code, $code.'2', substr($code, 1), "{$code}\0", 'MI-2026-001-SW-0001'] as $text) {
            $this->assertNull(CodeFormat::read($text));
        }
    }
}
