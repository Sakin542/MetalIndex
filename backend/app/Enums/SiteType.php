<?php

namespace App\Enums;

/** What kind of place a sampling site is. It decides the environment and which extra fields the site has. */
enum SiteType: string
{
    case River = 'river';
    case Canal = 'canal';
    case Lake = 'lake';
    case Pond = 'pond';
    case Wetland = 'wetland';
    case Coastal = 'coastal';
    case TubeWell = 'tube_well';
    case DugWell = 'dug_well';
    case AgriculturalField = 'agricultural_field';
    case IndustrialArea = 'industrial_area';
    case UrbanArea = 'urban_area';
    case Roadside = 'roadside';
    case Landfill = 'landfill';
    case Riverbed = 'riverbed';
    case Lakebed = 'lakebed';
    case Other = 'other';

    public const FLOW_DIRECTIONS = ['north', 'north_east', 'east', 'south_east', 'south', 'south_west', 'west', 'north_west'];

    public const WELL_USES = ['drinking', 'domestic', 'irrigation', 'industrial', 'monitoring', 'not_used', 'other'];

    public const WELL_OWNERS = ['private', 'government', 'community', 'institution', 'company', 'other'];

    /** The twelve classes of the USDA soil texture triangle */
    public const SOIL_TEXTURES = ['sand', 'loamy_sand', 'sandy_loam', 'loam', 'silt_loam', 'silt', 'sandy_clay_loam', 'clay_loam', 'silty_clay_loam', 'sandy_clay', 'silty_clay', 'clay'];

    public function label(): string
    {
        return match ($this) {
            self::TubeWell => 'Tube well',
            self::DugWell => 'Dug well',
            self::AgriculturalField => 'Agricultural soil',
            self::IndustrialArea => 'Industrial soil',
            self::UrbanArea => 'Urban soil',
            self::Roadside => 'Roadside soil',
            self::Landfill => 'Landfill soil',
            self::Riverbed => 'Riverbed sediment',
            self::Lakebed => 'Lakebed sediment',
            default => ucfirst($this->value),
        };
    }

    /** NULL for "other": the person says which. */
    public function medium(): ?EnvironmentalMedium
    {
        return match ($this) {
            self::River, self::Canal, self::Lake, self::Pond, self::Wetland, self::Coastal, self::TubeWell, self::DugWell => EnvironmentalMedium::Water,
            self::AgriculturalField, self::IndustrialArea, self::UrbanArea, self::Roadside, self::Landfill => EnvironmentalMedium::Soil,
            self::Riverbed, self::Lakebed => EnvironmentalMedium::Sediment,
            self::Other => null,
        };
    }

    /** Extra fields of this type (column `details`) and their rules. @return array<string, list<mixed>> */
    public function fields(): array
    {
        return match (true) {
            in_array($this, [self::River, self::Canal], true) => [
                'water_name' => ['string', 'max:255'], 'flow_direction' => ['in:'.implode(',', self::FLOW_DIRECTIONS)], 'distance_from_source_km' => ['numeric', 'between:0,10000'],
            ],
            in_array($this, [self::TubeWell, self::DugWell], true) => [
                'total_depth_m' => ['numeric', 'between:0,2000'], 'well_use' => ['in:'.implode(',', self::WELL_USES)],
                'owner_type' => ['in:'.implode(',', self::WELL_OWNERS)], 'installation_year' => ['integer', 'between:1800,'.date('Y')],
            ],
            $this->medium() === EnvironmentalMedium::Soil => ['crop' => ['string', 'max:255'], 'soil_texture' => ['in:'.implode(',', self::SOIL_TEXTURES)]],
            default => [],
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
