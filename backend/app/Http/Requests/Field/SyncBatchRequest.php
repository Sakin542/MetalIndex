<?php

namespace App\Http\Requests\Field;

use App\Enums\FieldRecordKind;
use App\Http\Requests\ApiRequest;
use App\Services\Field\FieldSync;
use Illuminate\Validation\Rule;

/** POST /sync/batch: what a phone sends together. Each record is checked on its own, see SyncRules. */
class SyncBatchRequest extends ApiRequest
{
    /** @return array<string, list<mixed>> */
    public static function item(string $prefix, array $kinds): array
    {
        return [
            "{$prefix}key" => ['required', 'uuid'], "{$prefix}uuid" => ['required', 'uuid'], "{$prefix}kind" => ['required', Rule::in($kinds)],
            "{$prefix}visit_id" => ['required', 'integer'], "{$prefix}recorded_at" => ['required', 'date', 'after:2000-01-01'], "{$prefix}values" => ['present', 'array'],
        ];
    }

    public function rules(): array
    {
        $kinds = array_diff(array_column(FieldRecordKind::cases(), 'value'), [FieldRecordKind::Photo->value]);

        return [
            'device' => ['required', 'uuid'], 'sent_at' => ['required', 'date'],
            'items' => ['present', 'array', 'list', 'max:'.FieldSync::BATCH], ...self::item('items.*.', $kinds),
            // What stays on the phone after this batch.
            'visits' => ['present', 'array', 'list', 'max:100'], 'visits.*.visit_id' => ['required', 'integer', 'distinct'], 'visits.*.waiting' => ['required', 'integer', 'between:0,1000000'], 'visits.*.drafts' => ['required', 'integer', 'between:0,1000000'],
        ];
    }

    /** With everything in values: a rule of its own for each key would drop the others. @return list<array<string, mixed>> */
    public function items(): array
    {
        return array_map(fn (array $item, array $checked) => [...$checked, 'visit_id' => (int) $checked['visit_id'], 'key' => strtolower($checked['key']), 'uuid' => strtolower($checked['uuid']), 'values' => $item['values']], $this->input('items'), $this->validated('items'));
    }
}
