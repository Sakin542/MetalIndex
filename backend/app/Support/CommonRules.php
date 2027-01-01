<?php

namespace App\Support;

use App\Enums\ConcentrationUnit;
use App\Rules\Concentration;
use App\Rules\Latitude;
use App\Rules\Longitude;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\Rules\Password;

/**
 * Reusable validation rule sets, so every Form Request validates the same
 * kind of value the same way. Combine with presence rules, e.g.
 *
 *     'latitude' => ['required', ...CommonRules::latitude()],
 */
final class CommonRules
{
    /** @return array<int, mixed> */
    public static function email(): array
    {
        // rfc + strict: syntax only, no DNS lookup, so validation works offline.
        return ['string', 'email:rfc,strict', 'max:255'];
    }

    /**
     * Strength policy from AppServiceProvider (12+ chars, mixed case, numbers,
     * symbols; breach check in production). Add 'confirmed' where needed.
     *
     * @return array<int, mixed>
     */
    public static function password(): array
    {
        return ['string', Password::defaults()];
    }

    /**
     * A person's or organization's name: printable text, no control characters.
     *
     * @return array<int, mixed>
     */
    public static function personName(): array
    {
        return ['string', 'min:2', 'max:255', 'regex:/^[^\p{C}<>]+$/u'];
    }

    /**
     * ISO 3166-1 alpha-2 country code, e.g. "BD". Normalise to upper case first.
     *
     * @return array<int, mixed>
     */
    public static function countryCode(): array
    {
        return ['string', 'size:2', 'regex:/^[A-Z]{2}$/'];
    }

    /** @return array<int, mixed> */
    public static function latitude(): array
    {
        return ['numeric', new Latitude];
    }

    /** @return array<int, mixed> */
    public static function longitude(): array
    {
        return ['numeric', new Longitude];
    }

    /** @return array<int, mixed> */
    public static function concentration(bool $allowZero = true): array
    {
        return [new Concentration($allowZero)];
    }

    /** @return array<int, mixed> */
    public static function concentrationUnit(): array
    {
        return ['string', Rule::enum(ConcentrationUnit::class)->only(ConcentrationUnit::stored())];
    }

    /**
     * A calendar date (YYYY-MM-DD) that is not in the future, e.g. a sampling
     * or publication date.
     *
     * @return array<int, mixed>
     */
    public static function pastDate(): array
    {
        return ['date_format:Y-m-d', 'before_or_equal:today'];
    }

    /**
     * A dataset upload (CSV / Excel) within the configured size limit.
     *
     * @return array<int, mixed>
     */
    public static function datasetFile(): array
    {
        return [
            'file',
            File::types(config('metalindex.uploads.dataset_types'))
                ->max(config('metalindex.uploads.max_kb')),
        ];
    }

    /**
     * Pagination query parameter.
     *
     * @return array<int, mixed>
     */
    public static function perPage(): array
    {
        return ['integer', 'min:1', 'max:'.config('metalindex.api.max_per_page')];
    }
}
