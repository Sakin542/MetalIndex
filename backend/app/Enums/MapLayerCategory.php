<?php

namespace App\Enums;

/** Groups of the layer panel, in this order. */
enum MapLayerCategory: string
{
    case Boundaries = 'boundaries';
    case Water = 'water';
    case Transport = 'transport';
    case Industry = 'industry';
    case Agriculture = 'agriculture';
    case LandUse = 'land_use';
    case Nature = 'nature';
    case Places = 'places';
    case Other = 'other';
}
