<?php

namespace App\Support\Map;

/** The common list of land classes. Every source keeps its own class beside it. */
final class LandClasses
{
    /** key => [label, color] */
    public const ALL = [
        'residential' => ['Residential', '#d98f8f'], 'commercial' => ['Commercial', '#c96fa0'], 'industrial' => ['Industrial', '#8d6bb0'],
        'agriculture' => ['Agriculture', '#e3c565'], 'orchard' => ['Orchards', '#a9b84a'], 'forest' => ['Forest', '#4f8f4a'],
        'grass' => ['Grass and scrub', '#a8cf8e'], 'recreation' => ['Parks and recreation', '#7cc6a4'], 'military' => ['Military', '#a08a78'],
        'quarry' => ['Quarries', '#8a8a8a'], 'landfill' => ['Landfills', '#6b5a4a'], 'cemetery' => ['Cemeteries', '#9fb5a9'],
    ];

    /** OpenStreetMap landuse => common class */
    public const OSM = [
        'residential' => 'residential', 'commercial' => 'commercial', 'retail' => 'commercial', 'industrial' => 'industrial',
        'farmland' => 'agriculture', 'farmyard' => 'agriculture', 'allotments' => 'agriculture', 'orchard' => 'orchard', 'vineyard' => 'orchard',
        'forest' => 'forest', 'grass' => 'grass', 'meadow' => 'grass', 'scrub' => 'grass', 'heath' => 'grass',
        'park' => 'recreation', 'recreation_ground' => 'recreation', 'military' => 'military', 'quarry' => 'quarry', 'landfill' => 'landfill', 'cemetery' => 'cemetery',
    ];

    /** ESA WorldCover: value => [name, color]. Land cover, not land use. Own colors: the red of the ESA legend for built-up land would look like a warning here. */
    public const COVER = [
        10 => ['Tree cover', '#4f8f4a'], 20 => ['Shrubland', '#b9a24a'], 30 => ['Grassland', '#a8cf8e'], 40 => ['Cropland', '#e3c565'],
        50 => ['Built-up', '#b7a3ad'], 60 => ['Bare or sparse vegetation', '#d6cfc4'], 70 => ['Snow and ice', '#f0f0f0'], 80 => ['Permanent water', '#4a90d9'],
        90 => ['Herbaceous wetland', '#5fae9b'], 95 => ['Mangroves', '#2f7f6a'], 100 => ['Moss and lichen', '#dfe0b0'],
    ];
}
