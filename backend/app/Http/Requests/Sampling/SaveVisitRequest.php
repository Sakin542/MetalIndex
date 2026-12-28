<?php

namespace App\Http\Requests\Sampling;

use App\Http\Requests\ApiRequest;
use App\Support\Sampling\Recurrence;
use Closure;
use Illuminate\Validation\Rule;

/** POST /sampling-plans/{plan}/visits, and PUT …/visits/{visit} with its version and, when a repeated visit moves, scope. */
class SaveVisitRequest extends ApiRequest
{
    public function rules(): array
    {
        $day = function (string $attribute, mixed $value, Closure $fail) {
            // 29 February is a day of some years.
            is_string($value) && preg_match('/^(\d\d)-(\d\d)$/D', $value, $m) === 1 && checkdate((int) $m[1], (int) $m[2], 2024) || $fail('Enter the day as month and day, e.g. 03-01.');
        };

        return [
            'start_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before:2100-01-01'],
            'end_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:start_date', 'before:2100-01-01'],
            'point_ids' => ['nullable', 'array', 'list', 'max:5000'], 'point_ids.*' => ['integer'],
            'members' => ['nullable', 'array', 'list', 'max:50'], 'members.*' => ['integer'],
            'leader_id' => ['nullable', 'integer'],
            'equipment' => ['nullable', 'array', 'list', 'max:50'], 'equipment.*' => ['string', 'max:100'],
            'notes' => ['nullable', 'string', 'max:5000'],
            ...($this->route('visit') !== null
                ? ['version' => ['required', 'integer'], 'scope' => ['nullable', Rule::in(['one', 'following'])]]
                : [
                    'every' => ['nullable', Rule::in(Recurrence::EVERY)], 'count' => ['nullable', 'integer', 'between:1,'.Recurrence::MAX], 'until' => ['nullable', 'date_format:Y-m-d'],
                    'seasons' => ['nullable', 'array', 'list', 'max:12'], 'seasons.*.name' => ['required', 'string', 'max:50', 'distinct'], 'seasons.*.from' => ['required', $day], 'seasons.*.to' => ['required', $day],
                ]),
        ];
    }

    public function messages(): array
    {
        return ['end_date.after_or_equal' => 'The last day must not be before the first day.'];
    }
}
