<?php

namespace App\Enums;

/**
 * Kind of organization. The values are older than the list people choose from, so
 * existing records keep theirs: see selectable().
 */
enum OrganizationType: string
{
    case University = 'university';
    case ResearchInstitute = 'research_institute';
    case Laboratory = 'laboratory';
    case GovernmentOrganization = 'government_organization';
    case Ngo = 'ngo';
    case PrivateResearchOrganization = 'private_research_organization';
    case EnvironmentalAgency = 'environmental_agency';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::University => 'University',
            self::ResearchInstitute => 'Research institute',
            self::Laboratory => 'Laboratory',
            self::GovernmentOrganization => 'Government',
            self::Ngo => 'NGO',
            self::PrivateResearchOrganization => 'Company',
            self::EnvironmentalAgency => 'Environmental agency',
            self::Other => 'Other',
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /** @return list<self> Offered for new organizations. */
    public static function selectable(): array
    {
        return [self::University, self::ResearchInstitute, self::Laboratory, self::GovernmentOrganization, self::Ngo, self::PrivateResearchOrganization];
    }
}
