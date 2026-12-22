<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/**
 * Kind of organization.
 */
enum OrganizationType: string
{
    use HasLabels;

    case University = 'university';
    case ResearchInstitute = 'research_institute';
    case GovernmentOrganization = 'government_organization';
    case EnvironmentalAgency = 'environmental_agency';
    case Laboratory = 'laboratory';
    case PrivateResearchOrganization = 'private_research_organization';
    case Ngo = 'ngo';
    case Other = 'other';
}
