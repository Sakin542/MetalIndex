<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Enums\InstrumentLogKind;
use App\Enums\InstrumentStatus;
use App\Http\Requests\Laboratory\SaveCalibrationRequest;
use App\Http\Requests\Laboratory\SaveInstrumentRequest;
use App\Http\Resources\Laboratory\InstrumentLogResource;
use App\Http\Resources\Laboratory\InstrumentResource;
use App\Http\Responses\ApiResponse;
use App\Models\AnalysisUse;
use App\Models\CalibrationPermit;
use App\Models\Instrument;
use App\Models\InstrumentCalibration;
use App\Models\InstrumentLog;
use App\Models\Laboratory;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\Instruments;
use App\Services\Laboratory\LaboratoryFiles;
use App\Services\Tracking\Labels;
use App\Support\Csv;
use App\Support\Tracking\LabelLayout;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Instruments, as people write them down. MetalIndex is not connected to any of them. */
class InstrumentController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly Instruments $instruments, private readonly LaboratoryFiles $files)
    {
        parent::__construct($activity);
    }

    /** GET laboratories/{laboratory}/instruments?state=&search= */
    public function index(Request $request, Laboratory $laboratory): JsonResponse
    {
        $this->laboratories();
        $f = $request->validate(['state' => ['nullable', Rule::enum(InstrumentStatus::class)], 'search' => ['nullable', 'string', 'max:100']]);
        $rows = $laboratory->instruments()->when($f['state'] ?? null, fn ($q, $v) => $q->where('operational_status', $v), fn ($q) => $q->where('operational_status', '!=', InstrumentStatus::Retired))
            ->when($f['search'] ?? null, fn ($q, $text) => $q->where(fn ($any) => $any->whereLike('name', "%{$text}%")->orWhereLike('instrument_code', "%{$text}%")->orWhereLike('serial_number', "%{$text}%")))->with(InstrumentResource::RELATIONS)->orderBy('name')->orderBy('id')->limit(500)->get();

        return $this->answer(InstrumentResource::collection($rows)->resolve());
    }

    public function store(SaveInstrumentRequest $request, Laboratory $laboratory): JsonResponse
    {
        return ApiResponse::created($this->one($this->instruments->create($this->user(), $laboratory, $request->validated())), 'Instrument added.');
    }

    public function show(Instrument $instrument): JsonResponse
    {
        $this->laboratories();

        return $this->answer($this->one($instrument));
    }

    public function update(SaveInstrumentRequest $request, Instrument $instrument): JsonResponse
    {
        $v = $request->validated();

        return $this->answer($this->one($this->instruments->update($this->user(), $instrument, array_diff_key($v, ['version' => 0]), (int) $v['version'])), 'Saved.');
    }

    /** PUT instruments/{instrument}/state {state, reason, version} */
    public function state(Request $request, Instrument $instrument): JsonResponse
    {
        $v = $request->validate(['state' => ['required', Rule::enum(InstrumentStatus::class)], ...self::REASON, ...self::VERSION]);

        return $this->answer($this->one($this->instruments->move($this->user(), $instrument, InstrumentStatus::from($v['state']), $v['reason'], (int) $v['version'])), 'State changed.');
    }

    /** GET instruments/{instrument}/logs?kind= */
    public function logs(Request $request, Instrument $instrument): JsonResponse
    {
        $this->inside($instrument->laboratory_id);
        $kind = $request->validate(['kind' => ['nullable', Rule::enum(InstrumentLogKind::class)]])['kind'] ?? null;
        $page = $instrument->logs()->when($kind, fn ($q) => $q->where('kind', $kind))->with('user:id,name')->orderByDesc('happened_at')->orderByDesc('id')->paginate(25);

        return $this->answer(InstrumentLogResource::collection($page)->resolve(), meta: self::page($page));
    }

    /** POST instruments/{instrument}/logs {kind, text, happened_at?, corrects_id?} */
    public function write(Request $request, Instrument $instrument): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'kind' => ['required_without:corrects_id', Rule::in(array_map(fn (InstrumentLogKind $k) => $k->value, InstrumentLogKind::BY_HAND))], 'text' => ['required', 'string', 'max:2000'], 'happened_at' => ['nullable', 'date', 'before_or_equal:now'], 'corrects_id' => ['nullable', 'integer']]);

        return ApiResponse::created((new InstrumentLogResource($this->instruments->write($this->user(), $instrument, array_diff_key($v, ['request_key' => 0]), $v['request_key'])->load('user:id,name')))->resolve($request), 'Written in the logbook.');
    }

    public function exportLogs(Instrument $instrument): Response
    {
        $this->inside($instrument->laboratory_id);
        $zone = $instrument->laboratory->zone();
        $rows = $instrument->logs()->with('user:id,name')->orderBy('happened_at')->orderBy('id')->limit(20000)->get()->map(fn (InstrumentLog $e) => [
            $e->id, $e->happened_at->copy()->setTimezone($zone)->format('Y-m-d H:i:s'), $zone, $e->kind->label(), $e->text, $e->from_state, $e->to_state, $e->user?->name, $e->created_at->copy()->setTimezone($zone)->format('Y-m-d H:i:s'), $e->corrects_id,
        ])->all();
        $this->activity->log('laboratory', 'instrument_log_exported', "Exported the logbook of {$instrument->name}", $instrument, null, ['entries' => count($rows)]);

        return Csv::download('logbook-'.preg_replace('/[^\w.-]+/u', '-', $instrument->instrument_code).'.csv', ['entry', 'date_time', 'time_zone', 'kind', 'text', 'from_state', 'to_state', 'person', 'written_at', 'corrects_entry'], $rows);
    }

    /** GET instruments/{instrument}/calibrations: with the analyses to look at again after one that failed */
    public function calibrations(Request $request, Instrument $instrument): JsonResponse
    {
        $this->inside($instrument->laboratory_id);
        $rows = $instrument->calibrations()->with(['user:id,name', 'laboratory'])->orderByDesc('done_on')->orderByDesc('id')->limit(200)->get();
        $files = $this->files->listed($this->user(), $rows);
        $newest = $rows->firstWhere('kind', 'calibration');

        return $this->answer([
            'calibrations' => $rows->map(fn (InstrumentCalibration $c) => [...self::calibration($c), 'files' => $files[$c->id] ?? [], 'to_review' => $c->kind === 'calibration' && $c->result === 'failed' ? $this->instruments->toReview($c)->with(['container:id,organization_id,sample_id,number', 'container.sample' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'sample_code']), 'taker:id,name'])->orderBy('taken_at')->limit(200)->get()
                ->map(fn (AnalysisUse $u) => ['id' => $u->id, 'sample_code' => $u->container->sample->sample_code, 'container' => $u->container->number, 'taken_at' => $u->taken_at->toIso8601String(), 'by' => $u->taker?->name])->all() : null])->all(),
            'permits' => CalibrationPermit::query()->where('instrument_id', $instrument->id)->with(['granter:id,name', 'user:id,name'])->orderByDesc('id')->limit(100)->get()->map(fn (CalibrationPermit $p) => ['id' => $p->id, 'reason' => $p->reason, 'was_due_on' => $p->was_due_on?->toDateString(), 'by' => $p->granter?->name, 'at' => $p->created_at->toIso8601String(), 'used_at' => $p->used_at?->toIso8601String(), 'used_by' => $p->user?->name])->all(),
            'newest_failed' => $newest?->result === 'failed',
        ]);
    }

    public function calibrate(SaveCalibrationRequest $request, Instrument $instrument): JsonResponse
    {
        $v = $request->validated();

        return ApiResponse::created(self::calibration($this->instruments->calibrate($this->user(), $instrument, array_diff_key($v, ['request_key' => 0]), $v['request_key'])->load('user:id,name')), $v['result'] === 'failed' ? 'Written down. After a failed calibration the instrument is out of service.' : 'Written down.');
    }

    /** @return array<string, mixed> */
    private static function calibration(InstrumentCalibration $c): array
    {
        return [...$c->only(['id', 'kind', 'done_by', 'result', 'certificate_number', 'note']), 'done_on' => $c->done_on->toDateString(), 'next_due_on' => $c->next_due_on?->toDateString(), 'written_by' => $c->user?->name, 'written_at' => $c->created_at->toIso8601String()];
    }

    /** POST instruments/{instrument}/permits {reason}: one use although the calibration is late */
    public function permit(Request $request, Instrument $instrument): JsonResponse
    {
        $v = $request->validate([...self::KEY, ...self::REASON]);
        $this->instruments->permit($this->user(), $instrument, $v['reason'], $v['request_key']);

        return ApiResponse::created($this->one($instrument->refresh()), 'One use is allowed.');
    }

    /** GET instruments/{instrument}/label: the QR code of its label */
    public function label(Instrument $instrument, Labels $labels): Response
    {
        $this->laboratories();
        $code = $instrument->code()->firstOrFail();

        return response($labels->draw(['task' => 'symbol', 'symbol' => 'qr', 'format' => 'svg', 'code' => $code->code, 'url' => LabelLayout::url($code->code)]), 200, [
            'Content-Type' => 'image/svg+xml', 'Content-Disposition' => 'attachment; filename="qr.svg"', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** POST instruments/{instrument}/code {reason}: a new label; the old code is not valid any more */
    public function relabel(Request $request, Instrument $instrument): JsonResponse
    {
        $this->instruments->relabel($this->user(), $instrument, $request->validate(self::REASON)['reason']);

        return $this->answer($this->one($instrument->refresh()), 'New code made. Print the label again.');
    }

    /** @return array<string, mixed> */
    private function one(Instrument $i): array
    {
        $i->load([...InstrumentResource::RELATIONS, 'code']);

        return [...(new InstrumentResource($i))->resolve(request()), 'code' => $i->code?->code, 'files' => $this->files->listed($this->user(), [$i])[$i->id] ?? []];
    }
}
