<?php

namespace App\Http\Requests\Map;

use App\Enums\MapLayerCategory;
use App\Http\Requests\ApiRequest;
use Illuminate\Validation\Rule;

/** Details of an uploaded layer; with `file` when it is new or gets another file. */
class SaveLayerRequest extends ApiRequest
{
    public function rules(): array
    {
        $isNew = $this->isMethod('POST');

        return [
            'name' => [$isNew ? 'required' : 'sometimes', 'string', 'max:150'],
            'category' => [$isNew ? 'required' : 'sometimes', Rule::enum(MapLayerCategory::class)],
            'source' => ['nullable', 'string', 'max:255'],
            'source_url' => ['nullable', 'url:http,https', 'max:500'],
            'license' => ['nullable', 'string', 'max:255'],
            'license_url' => ['nullable', 'url:http,https', 'max:500'],
            'attribution' => ['nullable', 'string', 'max:500'],
            'data_date' => ['nullable', 'string', 'regex:/^\d{4}(-(0[1-9]|1[0-2])(-(0[1-9]|[12]\d|3[01]))?)?$/D'],
            'resolution' => ['nullable', 'string', 'max:255'],
            'limitations' => ['nullable', 'string', 'max:2000'],
            'name_field' => ['nullable', 'string', 'max:100'],
            'color' => ['nullable', 'string', 'regex:/^#[0-9a-fA-F]{6}$/D'],
            'min_zoom' => ['nullable', 'integer', 'between:0,18'],
            'file' => $isNew ? self::fileRules() : ['prohibited'],
            'version' => [$isNew ? 'nullable' : 'required', 'integer'],
        ];
    }

    /** @return list<mixed> */
    public static function fileRules(): array
    {
        // The content is checked while it is read; the type a browser sends for these files says nothing.
        return ['required', 'file', 'extensions:geojson,json,kml', 'max:'.config('map.limits.upload_mb') * 1024];
    }

    public static function fileMessages(): array
    {
        return [
            'file.required' => 'Choose a file.',
            'file.extensions' => 'Use a GeoJSON or KML file. Save a Shapefile or KMZ as GeoJSON in WGS 84 first, for example in QGIS.',
            'file.max' => 'The file is larger than '.config('map.limits.upload_mb').' MB.',
            'file.uploaded' => 'The file could not be uploaded. It may be larger than the server allows.',
        ];
    }

    public function messages(): array
    {
        return [...self::fileMessages(), 'data_date.regex' => 'Write the date of the data as 2024, 2024-05 or 2024-05-31.'];
    }

    /** @return array<string, mixed> */
    public function values(): array
    {
        $values = collect($this->validated())->except(['file', 'version', 'color'])->all();
        array_key_exists('min_zoom', $values) && $values['min_zoom'] ??= 0;

        return $this->filled('color') ? [...$values, 'style' => ['color' => strtolower($this->validated('color')), 'classes' => []]] : $values;
    }
}
