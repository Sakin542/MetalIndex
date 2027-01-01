<?php

namespace App\Http\Requests\Tracking;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType;
use App\Http\Requests\ApiRequest;
use App\Support\Sites\PhotoFile;
use Illuminate\Validation\Rule;

/** What a person writes down about a container. Who and when is said by the server. */
class CustodyRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public static function details(): array
    {
        return [
            'location' => ['nullable', 'string', 'max:255'], 'condition' => ['nullable', Rule::enum(CustodyCondition::class)], 'temperature' => ['nullable', 'numeric', 'between:-100,100'],
            'note' => ['nullable', 'string', 'max:1000'], 'device_at' => ['nullable', 'date'],
        ];
    }

    /** @return array<string, list<mixed>> */
    public static function event(): array
    {
        return [
            'type' => ['required', Rule::enum(CustodyEventType::class)->only(CustodyEventType::BY_HAND)], ...self::details(),
            // For "stored": a place that is set up. "confirmed": although it is full or does not fit the preservation.
            'storage_place_id' => ['nullable', 'integer'], 'confirmed' => ['sometimes', 'boolean'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'], 'gps_accuracy' => ['nullable', 'numeric', 'between:0,99999'],
            // Made by the browser for each action, so that sending twice makes one entry.
            'request_key' => ['required', 'uuid'],
        ];
    }

    public function rules(): array
    {
        return [...self::event(), 'holder_seen' => ['nullable', 'integer'], 'photo' => ['nullable', ...array_slice(PhotoFile::rules(), 1)]];
    }

    public function messages(): array
    {
        return ['type.required' => 'Choose what you did.', ...PhotoFile::messages()];
    }

    /** @param  array<string, mixed>  $checked  @return array<string, mixed> */
    public static function values(array $checked): array
    {
        return array_diff_key($checked, array_flip(['holder_seen', 'photo', 'request_key', 'items']));
    }
}
