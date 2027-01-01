<?php

namespace App\Enums;

/** From the outside to the inside: a place stands in one that comes before it. */
enum StorageKind: string
{
    case Building = 'building';
    case Room = 'room';
    case Fridge = 'fridge';
    case Freezer = 'freezer';
    case Shelf = 'shelf';
    case Box = 'box';
    case Position = 'position';

    public function label(): string
    {
        return ucfirst($this->value);
    }

    public function depth(): int
    {
        return match ($this) {
            self::Building => 0, self::Room => 1, self::Fridge, self::Freezer => 2, self::Shelf => 3, self::Box => 4, self::Position => 5
        };
    }
}
