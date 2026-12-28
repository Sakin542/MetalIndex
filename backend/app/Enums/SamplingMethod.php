<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** How the points of a sampling plan are chosen. */
enum SamplingMethod: string
{
    use HasLabels;

    case Grid = 'grid';
    case Random = 'random';
    case Stratified = 'stratified';
    case Line = 'line';
    case Manual = 'manual';

    public function sentence(): string
    {
        return match ($this) {
            self::Grid => 'systematic grid sampling',
            self::Random => 'simple random sampling',
            self::Stratified => 'stratified sampling',
            self::Line => 'sampling along a line',
            self::Manual => 'locations chosen by the researchers',
        };
    }
}
