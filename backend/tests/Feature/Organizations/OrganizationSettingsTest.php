<?php

namespace Tests\Feature\Organizations;

use App\Enums\OrganizationRole;
use PHPUnit\Framework\Attributes\DataProvider;

class OrganizationSettingsTest extends OrganizationTestCase
{
    public function test_defaults_are_safe_and_changes_are_stored_and_logged(): void
    {
        $this->as(OrganizationRole::Admin);
        $this->getJson($this->url('/settings'))->assertOk()->assertJsonPath('data.settings', [
            'timezone' => 'UTC', 'language' => 'en', 'date_format' => 'DD/MM/YYYY', 'number_format' => 'comma_dot',
            'water_unit' => 'mg/L', 'soil_sediment_unit' => 'mg/kg',
            'allowed_email_domains' => [], 'invitation_expiry_days' => 7, 'default_member_role' => 'member',
            'sample_id_format' => '{project}-{type}-{number}', 'sample_gps_warning_m' => 100, 'holding_warning_hours' => 48, 'custody_gap_hours' => 24, 'safety_procedure_url' => null,
        ]);

        $this->putJson($this->url('/settings'), ['language' => 'bn', 'timezone' => 'Asia/Dhaka', 'water_unit' => 'ug/L', 'soil_sediment_unit' => 'ug/kg', 'date_format' => 'DD/MM/YYYY'])
            ->assertOk()->assertJsonPath('data.settings.language', 'bn')->assertJsonPath('data.settings.number_format', 'comma_dot');
        $log = $this->lastLog('settings_updated');
        $this->assertEquals(['language' => 'en', 'timezone' => 'UTC', 'water_unit' => 'mg/L', 'soil_sediment_unit' => 'mg/kg'], $log->old_values);
        $this->assertSame('bn', $log->new_values['language']);
        // Everyone in the organization needs the display settings.
        $this->as(OrganizationRole::Member);
        $this->getJson($this->url())->assertJsonPath('data.organization.preferences.water_unit', 'ug/L')->assertJsonMissingPath('data.organization.preferences.allowed_email_domains');
    }

    #[DataProvider('invalid')]
    public function test_invalid_settings_are_refused(array $input, string $field): void
    {
        $this->actAs($this->owner);
        $this->putJson($this->url('/settings'), $input)->assertUnprocessable()->assertJsonValidationErrors($field);
        $this->assertDatabaseCount('organization_settings', 0);
    }

    /** Browsers still list some older names, so the settings page offers them. */
    public function test_older_time_zone_names_are_accepted(): void
    {
        $this->actAs($this->owner);
        $this->putJson($this->url('/settings'), ['timezone' => 'Asia/Calcutta'])->assertOk()->assertJsonPath('data.settings.timezone', 'Asia/Calcutta');
    }

    public static function invalid(): array
    {
        return [
            [['theme' => 'dark'], 'theme'],
            [['language' => 'fr'], 'language'],
            [['timezone' => 'Mars/Base'], 'timezone'],
            [['water_unit' => 'mg/kg'], 'water_unit'],
            [['soil_sediment_unit' => 'mg/L'], 'soil_sediment_unit'],
            [['date_format' => '<b>'], 'date_format'],
            [['invitation_expiry_days' => 0], 'invitation_expiry_days'],
            [['invitation_expiry_days' => 365], 'invitation_expiry_days'],
            [['default_member_role' => 'owner'], 'default_member_role'],
            [['allowed_email_domains' => ['not a domain']], 'allowed_email_domains.0'],
        ];
    }

    #[DataProvider('readers')]
    public function test_department_heads_and_members_cannot_open_the_settings(OrganizationRole $role): void
    {
        $this->as($role);
        $this->getJson($this->url('/settings'))->assertForbidden();
        $this->putJson($this->url('/settings'), ['language' => 'bn'])->assertForbidden();
    }

    public static function readers(): array
    {
        return [[OrganizationRole::DepartmentHead], [OrganizationRole::Member]];
    }
}
