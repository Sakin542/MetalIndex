<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Enums\CustodyCondition;
use App\Enums\ItemResult;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Services\Access\ActivityLogger;
use App\Services\Custody\Receipts;
use App\Services\Custody\TransferChecks;
use App\Support\Custody\TransferView;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A laboratory receives a transfer: several people can count and check together, and one signs. */
class ReceiptController extends CustodyPages
{
    public function __construct(ActivityLogger $activity, private readonly Receipts $receipts)
    {
        parent::__construct($activity);
    }

    /** POST transfers/{transfer}/scans {code} */
    public function scan(Request $request, SampleTransfer $transfer): JsonResponse
    {
        $found = $this->receipts->scan($this->user(), $transfer, $request->validate(['code' => ['required', 'string', 'max:300']])['code']);
        $c = $found['container_id'] === null ? null : SampleContainer::query()->withTrashed()->with(['sample' => fn ($q) => $q->withTrashed()])->find($found['container_id']);

        return $this->answer(['result' => $found['result'], 'container' => $c === null ? null : ['id' => $c->id, 'number' => $c->number, 'sample_code' => $c->sample->sample_code], 'transfer' => $this->detail($transfer)], $found['message']);
    }

    public function uncount(SampleTransfer $transfer, int $container): JsonResponse
    {
        $this->receipts->uncount($this->user(), $transfer, $container);

        return $this->answer($this->detail($transfer), 'Scan removed.');
    }

    /** PUT transfers/{transfer}/items {containers: [ids], ...what was looked at}. What is not sent stays as it is. */
    public function check(Request $request, SampleTransfer $transfer): JsonResponse
    {
        $yes = ['sometimes', 'nullable', 'boolean'];
        $v = $request->validate([
            'containers' => ['required', 'array', 'list', 'min:1', 'max:'.TransferChecks::MAX], 'containers.*' => ['integer', 'distinct'],
            'condition' => ['sometimes', 'nullable', Rule::enum(CustodyCondition::class)], 'seal_state' => ['sometimes', 'nullable', Rule::in(['intact', 'none', 'broken', 'missing', 'different'])], 'label_readable' => $yes, 'amount_enough' => $yes, 'container_correct' => $yes, 'preservation_ok' => $yes,
            'ph' => ['sometimes', 'nullable', 'numeric', 'between:0,14'], 'arrival_temperature' => ['sometimes', 'nullable', 'numeric', 'between:-100,100'], 'thermometer' => ['sometimes', 'nullable', 'required_with:arrival_temperature', 'string', 'max:50'],
            'reason' => ['sometimes', 'nullable', 'string', 'max:500'], 'laboratory_number' => ['sometimes', 'nullable', 'string', 'max:50'], 'result' => ['sometimes', 'nullable', Rule::in(array_column(ItemResult::OF_LABORATORY, 'value'))],
        ], ['thermometer.required_with' => 'Write which thermometer was used.']);
        $this->receipts->check($this->user(), $transfer, $v['containers'], array_diff_key($v, ['containers' => 0]));

        return $this->answer($this->detail($transfer), 'Saved.');
    }

    public function temperature(Request $request, SampleTransfer $transfer): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'cooler' => ['nullable', 'string', 'max:50'], ...self::reading()]);
        $this->receipts->temperature($this->user(), $transfer, array_diff_key($v, ['request_key' => 0]), $v['request_key']);

        return $this->answer($this->detail($transfer), 'Temperature saved.');
    }

    /** POST transfers/{transfer}/receive {signature, version, storage_place_id?} */
    public function finish(Request $request, SampleTransfer $transfer): JsonResponse
    {
        $v = $request->validate([...self::signature(), ...self::KEY, 'version' => ['required', 'integer'], 'storage_place_id' => ['nullable', 'integer']]);

        return $this->answer($this->detail($this->receipts->finish($this->user(), $transfer, $v['version'], $v['storage_place_id'] ?? null, $v['signature'], $v['request_key'])), 'Receipt signed.');
    }

    /** One reading of a thermometer, typed by hand. @return array<string, list<mixed>> */
    public static function reading(): array
    {
        return ['value' => ['required', 'numeric', 'between:-100,100'], 'thermometer' => ['required', 'string', 'max:50'], 'measured_at' => ['required', 'date', 'before_or_equal:'.now()->addMinutes(2)->toIso8601String()], 'note' => ['nullable', 'string', 'max:500']];
    }

    /** @return array<string, mixed> */
    private function detail(SampleTransfer $transfer): array
    {
        return app(TransferView::class)->detail($transfer);
    }
}
