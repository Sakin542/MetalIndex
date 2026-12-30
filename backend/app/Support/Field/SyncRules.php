<?php

namespace App\Support\Field;

use App\Enums\FieldPhotoCategory;
use App\Enums\FieldRecordKind;
use App\Enums\FieldSiteStatus;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Enums\SiteType;
use App\Http\Requests\Tracking\CustodyRequest;
use App\Models\FieldNote;
use App\Support\Samples\SampleLists;
use App\Support\Samples\SampleRules;
use App\Support\Sites\SiteRules;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** What a phone may send for each kind of record. Whether it fits together is decided by the services. */
final class SyncRules
{
    /** The UUID a phone gave, or #ID of a record it got from the server */
    private const REF = ['string', 'regex:/^(#\d{1,18}|[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})$/D'];

    /** @param  array<string, mixed>  $values  @return array<string, mixed> Checked; throws a ValidationException */
    public static function check(FieldRecordKind $kind, array $values): array
    {
        $messages = [];
        if ($kind === FieldRecordKind::Sample) {
            $values = SampleRules::prepare($values);
            $messages = SampleRules::messages();
        } elseif ($kind === FieldRecordKind::Site) {
            $values = SiteRules::prepare($values);
            $messages = [...SiteRules::messages(), 'reason.required' => 'Say why this site is needed.'];
        }

        try {
            return Validator::make($values, self::of($kind, $values), $messages, $kind === FieldRecordKind::Sample ? SampleRules::attributes() : ($kind === FieldRecordKind::Site ? SiteRules::attributes() : []))->validate();
        } catch (ValidationException $e) {
            $refs = is_array($values['containers'] ?? null) ? array_column(array_filter($values['containers'], is_array(...)), 'ref') : [];
            throw ValidationException::withMessages(self::byRef($e->errors(), $refs));
        }
    }

    /** The app says "containers.0.type"; the phone looks for the container by its own name. @param  array<string, list<string>>  $errors  @param  list<mixed>  $refs  @return array<string, list<string>> */
    public static function byRef(array $errors, array $refs): array
    {
        return collect($errors)->mapWithKeys(fn (array $messages, string $key) => [preg_replace_callback('/^containers\.(\d+)/', fn (array $m) => 'containers.'.(is_string($refs[(int) $m[1]] ?? null) ? $refs[(int) $m[1]] : $m[1]), $key) => $messages])->all();
    }

    /** @param  array<string, mixed>  $values  @return array<string, list<mixed>> */
    private static function of(FieldRecordKind $kind, array $values): array
    {
        $moment = ['required', 'date'];
        $reason = ['nullable', 'string', 'max:500'];
        $ref = ['required', ...self::REF];
        $maybe = ['nullable', ...self::REF];

        return match ($kind) {
            FieldRecordKind::Visit => ['action' => ['required', Rule::in(['start', 'pause', 'resume'])], 'at' => $moment],
            FieldRecordKind::Site => [
                ...array_intersect_key(SiteRules::all(SiteType::tryFrom(self::text($values, 'site_type'))), array_flip(['site_name', 'site_type', 'type_description', 'sampling_environment', 'description', 'latitude', 'longitude', 'coordinate_source', 'coordinate_accuracy', 'coordinates_captured_at'])),
                'reason' => ['required', 'string', 'max:500'],
            ],
            FieldRecordKind::SiteProgress => ['site' => $ref, 'status' => ['required', Rule::enum(FieldSiteStatus::class)], 'reason' => $reason],
            FieldRecordKind::Sample => self::sample($values),
            FieldRecordKind::Status => ['sample' => $ref, 'from' => ['required', Rule::enum(SampleStatus::class)], 'to' => ['required', Rule::enum(SampleStatus::class)], 'reason' => $reason],
            FieldRecordKind::Code => ['container' => $ref, 'code' => ['required', 'string', 'max:200'], 'reason' => $reason],
            FieldRecordKind::Custody => ['container' => $ref, ...array_diff_key(CustodyRequest::event(), ['request_key' => 0, 'device_at' => 0]), 'holder_seen' => ['nullable', 'integer']],
            FieldRecordKind::Note => [
                'kind' => ['required', Rule::in(['note', 'correction', 'comment'])], 'parent' => $maybe, 'site' => $maybe, 'sample' => $maybe, 'version' => ['nullable', 'integer'],
                'body' => ['nullable', 'string', 'max:5000'], 'mark' => ['nullable', Rule::in(['important', 'problem'])],
                'choices' => ['nullable', 'array:'.implode(',', array_keys(FieldNote::CHOICES))],
                ...collect(FieldNote::CHOICES)->flatMap(fn (array $all, string $key) => ["choices.{$key}" => ['nullable', 'array', 'list'], "choices.{$key}.*" => [Rule::in($all), 'distinct']])->all(),
            ],
            FieldRecordKind::Finish => ['at' => $moment, 'reasons' => ['nullable', 'array', 'max:500'], 'reasons.*' => ['string', 'max:500']],
            FieldRecordKind::Signature => [
                'role' => ['required', Rule::in(['collector', 'leader', 'witness'])], 'printed_name' => ['required', 'string', 'max:150'], 'method' => ['required', Rule::in(['drawn', 'typed'])],
                // 500 KB of picture as text
                'image' => ['nullable', 'required_if:method,drawn', 'string', 'max:700000'], 'fingerprint' => ['required', 'regex:/^[0-9a-f]{64}$/D'], 'consent' => ['accepted'], 'signed_at' => $moment,
            ],
            FieldRecordKind::Photo => [
                'size' => ['required', 'integer', 'min:1'], 'sha256' => ['required', 'regex:/^[0-9a-f]{64}$/D'], 'name' => ['nullable', 'string', 'max:200'],
                'category' => ['required', Rule::enum(FieldPhotoCategory::class)], 'source' => ['required', Rule::in(['camera', 'gallery'])], 'captured_at' => ['nullable', 'date'], 'caption' => ['nullable', 'string', 'max:255'],
                'site' => $maybe, 'sample' => $maybe,
                'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'], 'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'], 'gps_accuracy' => ['nullable', 'numeric', 'between:0,99999'],
            ],
        };
    }

    /** @param  array<string, mixed>  $values  @return array<string, list<mixed>> */
    private static function sample(array $values): array
    {
        return [
            ...SampleRules::all(SampleType::tryFrom(self::text($values, 'sample_type'))),
            'sampling_site_id' => ['required', ...self::REF], 'original_sample_id' => ['nullable', ...self::REF], 'sampling_visit_id' => ['prohibited'],
            'sample' => ['nullable', ...self::REF], 'status' => ['required', Rule::in(['collected'])], 'version' => ['nullable', 'integer'], 'reason' => ['nullable', 'string', 'max:500'], 'confirm_details' => ['sometimes', 'boolean'],
            'containers.*.ref' => ['required', ...self::REF], 'removed_containers' => ['nullable', 'array', 'list', 'max:'.SampleLists::MAX_CONTAINERS], 'removed_containers.*' => self::REF,
            // What the person chose when somebody else had changed the same field.
            'conflicts' => ['nullable', 'array', 'list', 'max:60'], 'conflicts.*.field' => ['required', 'string', 'max:100'], 'conflicts.*.kept' => ['nullable', 'string', 'max:5000'], 'conflicts.*.lost' => ['nullable', 'string', 'max:5000'],
        ];
    }

    /** @param  array<string, mixed>  $values */
    private static function text(array $values, string $key): string
    {
        return is_string($values[$key] ?? null) ? $values[$key] : '';
    }
}
