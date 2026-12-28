<?php

namespace App\Support\Sampling;

use Random\Engine\Xoshiro256StarStar;

/**
 * Random numbers that a seed gives again exactly: xoshiro256**, its state filled from the seed
 * with SplitMix64, and the upper 53 bits of every value. Never change this without a new
 * Generator::VERSION: saved plans are repeated with it.
 */
final class SeededRandom
{
    public const MAX_SEED = 2_147_483_647;

    private readonly Xoshiro256StarStar $engine;

    public function __construct(int $seed)
    {
        $this->engine = new Xoshiro256StarStar($seed);
    }

    /** From 0 up to, but not including, 1. */
    public function next(): float
    {
        return ((unpack('P', $this->engine->generate())[1] >> 11) & 0x1FFFFFFFFFFFFF) / 2 ** 53;
    }
}
