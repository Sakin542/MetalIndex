<?php

namespace App\Support\Tenancy;

/** What organization_id means for a model that uses BelongsToOrganization. */
enum Tenancy
{
    /** Always one organization's own. Without a current organization every query fails. */
    case Owned;

    /** A catalogue. NULL = shared with everybody, and read-only for organizations. */
    case Shared;

    /** NULL = belongs to the platform. An organization sees its own rows only, the platform only those without one. */
    case Platform;

    /** NULL = personal. The owner sees personal rows and those of the current organization. */
    case Personal;
}
