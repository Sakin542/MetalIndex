<?php

namespace App\Support\Organizations;

use App\Enums\ConcentrationUnit;
use App\Enums\OrganizationRole;
use Illuminate\Validation\Rule;

/** Every setting an organization can have: its safe default and its validation rules. */
final class SettingsCatalogue
{
    public const DATE_FORMATS = ['DD/MM/YYYY', 'YYYY-MM-DD', 'MM/DD/YYYY', 'DD MMM YYYY'];

    /** 1,234.56 | 1.234,56 | 1 234.56 | 12,34,567.89 */
    public const NUMBER_FORMATS = ['comma_dot', 'dot_comma', 'space_dot', 'south_asian'];

    public const WATER_UNITS = [ConcentrationUnit::MilligramPerLitre->value, ConcentrationUnit::MicrogramPerLitre->value];

    /** ug/kg is a display choice; converting to it arrives with the unit conversion step. */
    public const SOIL_UNITS = [ConcentrationUnit::MilligramPerKilogram->value, 'ug/kg'];

    /** Settings every member needs to show dates, numbers and results. */
    public const PREFERENCES = ['timezone', 'language', 'date_format', 'number_format', 'water_unit', 'soil_sediment_unit'];

    /** @return array<string, mixed> */
    public static function defaults(): array
    {
        return [
            'timezone' => 'UTC',
            'language' => 'en',
            'date_format' => 'DD/MM/YYYY',
            'number_format' => 'comma_dot',
            'water_unit' => ConcentrationUnit::MilligramPerLitre->value,
            'soil_sediment_unit' => ConcentrationUnit::MilligramPerKilogram->value,
            // Empty: every domain is allowed.
            'allowed_email_domains' => [],
            'invitation_expiry_days' => config('metalindex.auth.invitation_expire_days'),
            'default_member_role' => OrganizationRole::Member->value,
        ];
    }

    /** @return array<string, array<int, mixed>> */
    public static function rules(): array
    {
        return [
            'timezone' => ['string', 'timezone:all_with_bc'],
            'language' => ['string', Rule::in(['en', 'bn'])],
            'date_format' => ['string', Rule::in(self::DATE_FORMATS)],
            'number_format' => ['string', Rule::in(self::NUMBER_FORMATS)],
            'water_unit' => ['string', Rule::in(self::WATER_UNITS)],
            'soil_sediment_unit' => ['string', Rule::in(self::SOIL_UNITS)],
            'allowed_email_domains' => ['array', 'list', 'max:50'],
            'allowed_email_domains.*' => ['string', 'max:253', 'distinct', 'regex:/^([a-z0-9]([a-z0-9-]*[a-z0-9])?\.)+[a-z]{2,63}$/'],
            'invitation_expiry_days' => ['integer', 'between:1,30'],
            'default_member_role' => ['string', Rule::in(array_column(OrganizationRole::assignable(), 'value'))],
        ];
    }
}
