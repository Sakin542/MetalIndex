<?php

namespace App\Support\Organizations;

use App\Enums\ConcentrationUnit;
use App\Enums\FieldReading;
use App\Enums\OrganizationRole;
use App\Services\Samples\SampleIds;
use Closure;
use Illuminate\Validation\Rule;

/** Every setting an organization can have: its safe default and its validation rules. */
final class SettingsCatalogue
{
    public const DATE_FORMATS = ['DD/MM/YYYY', 'YYYY-MM-DD', 'MM/DD/YYYY', 'DD MMM YYYY'];

    /** 1,234.56 | 1.234,56 | 1 234.56 | 12,34,567.89 */
    public const NUMBER_FORMATS = ['comma_dot', 'dot_comma', 'space_dot', 'south_asian'];

    public const WATER_UNITS = [ConcentrationUnit::MilligramPerLitre->value, ConcentrationUnit::MicrogramPerLitre->value, ConcentrationUnit::NanogramPerLitre->value];

    public const SOIL_UNITS = [ConcentrationUnit::MilligramPerKilogram->value, ConcentrationUnit::MicrogramPerKilogram->value];

    /** Of a witness or team leader, besides that of the collector */
    public const SECOND_SIGNATURE = ['off', 'optional', 'required'];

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
            'sample_id_format' => SampleIds::DEFAULT,
            // Metres between a sample and its site before the person is asked to look again.
            'sample_gps_warning_m' => 100,
            // Hours before the end of a holding time.
            'holding_warning_hours' => 48,
            // Hours without a custody event before a container is shown as a gap.
            'custody_gap_hours' => 24,
            // Hours after sending until both are reminded that a transfer is not accepted.
            'transfer_reminder_hours' => 24,
            // Hours after the planned arrival.
            'transfer_late_hours' => 2,
            // Degrees Celsius, when a laboratory has no range of its own. Empty: no range is set.
            'arrival_temperature_min' => null,
            'arrival_temperature_max' => null,
            // Days after the collection. Empty: no date. Nothing is ever disposed of by itself.
            'sample_keep_days' => null,
            'safety_procedure_url' => null,
            // Days before a calibration or an authorization ends.
            'laboratory_warning_days' => 30,
            'accreditation_warning_days' => 90,
            // Days after a person looked at the page of the accreditation body, until they are asked to look again.
            'accreditation_recheck_days' => 180,
            // Reports before the median time from receipt to report is shown.
            'laboratory_median_reports' => 5,
            // Metres. Empty: the accuracy is shown, but nobody is warned about it.
            'field_gps_accuracy_m' => null,
            // Days after the last sync until a prepared visit is removed from the phone. What was not sent stays.
            'field_keep_days' => 7,
            'field_second_signature' => 'optional',
            // {parameter: {unit: [low, high]}}: outside of it the person is asked to look again.
            'field_reading_limits' => array_map(fn (FieldReading $r) => array_map(fn (array $l) => $l['likely'], $r->units()), array_column(FieldReading::cases(), null, 'value')),
            'field_limits_source' => null,
        ];
    }

    /** @return array<string, array<int, mixed>> */
    /** The keys that a Project Manager can change too. @return list<string> */
    public static function field(): array
    {
        return array_values(array_filter(array_keys(self::defaults()), fn (string $key) => str_starts_with($key, 'field_')));
    }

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
            'sample_id_format' => ['string', 'max:40', function (string $name, mixed $value, Closure $fail) {
                if (substr_count((string) $value, '{number}') !== 1) {
                    $fail('The format needs {number} once: it keeps every sample ID different.');
                } elseif (preg_match('/^[A-Za-z0-9._-]*$/D', str_replace(SampleIds::TOKENS, '', (string) $value)) !== 1) {
                    $fail('Use letters, digits, dots, hyphens and '.implode(', ', SampleIds::TOKENS).'.');
                }
            }],
            'sample_gps_warning_m' => ['integer', 'between:5,100000'],
            'holding_warning_hours' => ['integer', 'between:1,2000'],
            'custody_gap_hours' => ['integer', 'between:1,2000'],
            'transfer_reminder_hours' => ['integer', 'between:1,2000'],
            'transfer_late_hours' => ['integer', 'between:0,2000'],
            'arrival_temperature_min' => ['nullable', 'numeric', 'decimal:0,2', 'between:-200,100', 'required_with:arrival_temperature_max'],
            'arrival_temperature_max' => ['nullable', 'numeric', 'decimal:0,2', 'between:-200,100', 'required_with:arrival_temperature_min', 'gte:arrival_temperature_min'],
            'sample_keep_days' => ['nullable', 'integer', 'between:1,36500'],
            'safety_procedure_url' => ['nullable', 'url:https,http', 'max:500'],
            'laboratory_warning_days' => ['integer', 'between:1,365'],
            'accreditation_warning_days' => ['integer', 'between:1,730'],
            'accreditation_recheck_days' => ['integer', 'between:1,1095'],
            'laboratory_median_reports' => ['integer', 'between:2,100'],
            'field_gps_accuracy_m' => ['nullable', 'integer', 'between:1,10000'],
            'field_keep_days' => ['integer', 'between:1,90'],
            'field_second_signature' => ['string', Rule::in(self::SECOND_SIGNATURE)],
            'field_reading_limits' => ['array:'.implode(',', FieldReading::values()), function (string $name, mixed $value, Closure $fail) {
                foreach (FieldReading::cases() as $reading) {
                    foreach ($reading->units() as $unit => $limits) {
                        $pair = $value[$reading->value][$unit] ?? null;
                        if (! is_array($pair) || array_keys($pair) !== [0, 1] || ! is_numeric($pair[0]) || ! is_numeric($pair[1]) || $pair[0] >= $pair[1] || $pair[0] < $limits['possible'][0] || $pair[1] > $limits['possible'][1]) {
                            $fail("{$reading->label()}: enter a low and a high value between {$limits['possible'][0]} and ".FieldReading::text($limits['possible'][1], $unit).'.');
                        }
                    }
                }
            }],
            'field_limits_source' => ['nullable', 'string', 'max:500'],
        ];
    }
}
