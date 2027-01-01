<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Enums\CustodyState;
use App\Enums\StorageKind;
use App\Http\Controllers\Api\V1\Tracking\CheckListController;
use App\Http\Responses\ApiResponse;
use App\Models\CheckList;
use App\Models\Laboratory;
use App\Models\LaboratoryMember;
use App\Models\OrganizationMember;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\StoragePlace;
use App\Models\TemperatureEntry;
use App\Models\User;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\Receipts;
use App\Services\Custody\StorageService;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Tracking\CheckLists;
use App\Services\Tracking\Labels;
use App\Support\Custody\CustodyRecord;
use App\Support\Tenancy\TenantContext;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Validation\Rule;

/** Storage places, what lies in them, and their temperatures. Put in, move and take out are custody events. */
class StorageController extends CustodyPages
{
    /** GET storage-places: all of them, ordered so that the page can draw the tree. */
    public function index(): JsonResponse
    {
        $this->requireView('samples.view');
        $places = StoragePlace::query()->visibleTo($this->user())->with(['responsible:id,name', 'laboratory:id,organization_id,name'])->orderBy('path')->get();
        $here = SampleContainer::query()->toBase()->whereNotNull('storage_place_id')->groupBy('storage_place_id')->selectRaw('storage_place_id, COUNT(*) AS n')->pluck('n', 'storage_place_id');
        $last = TemperatureEntry::query()->whereIn('id', TemperatureEntry::query()->whereNotNull('storage_place_id')->groupBy('storage_place_id')->selectRaw('MAX(id)'))->get()->keyBy('storage_place_id');
        $access = CustodyAccess::of($this->access());
        $tree = $places->groupBy('parent_id');
        $inside = function (StoragePlace $p) use (&$inside, $tree, $here): int {
            return (int) ($here[$p->id] ?? 0) + ($tree[$p->id] ?? collect())->sum(fn (StoragePlace $child) => $inside($child));
        };

        return $this->answer([
            'places' => $places->map(fn (StoragePlace $p) => [
                ...$this->row($p), 'here' => (int) ($here[$p->id] ?? 0), 'inside' => $inside($p), 'range' => $this->range($p, $places),
                'last_temperature' => isset($last[$p->id]) ? self::entry($last[$p->id]) : null, 'can' => ['work' => StorageService::works($access, $p), 'set_up' => StorageService::setsUp($access, $p->laboratory_id)],
            ])->all(),
            'kinds' => array_map(fn (StorageKind $k) => ['value' => $k->value, 'label' => $k->label()], StorageKind::cases()),
            'can_add' => ['organization' => StorageService::setsUp($access, null), 'laboratories' => Laboratory::query()->orderBy('name')->get(['id', 'name'])->filter(fn (Laboratory $l) => StorageService::setsUp($access, $l->id))->map->only(['id', 'name'])->values()->all()],
        ]);
    }

    /** GET storage-places/people?laboratory_id=: who can answer for a place. */
    public function people(Request $request): JsonResponse
    {
        $laboratory = $request->validate(['laboratory_id' => ['nullable', 'integer']])['laboratory_id'] ?? null;
        $laboratory === null || Laboratory::query()->findOrFail($laboratory);
        StorageService::setsUp(CustodyAccess::of($this->access()), $laboratory === null ? null : (int) $laboratory) || CustodyAccess::refuse();
        $place = new StoragePlace(['laboratory_id' => $laboratory]);
        $people = User::query()->whereIn('id', $laboratory === null ? OrganizationMember::query()->select('user_id') : LaboratoryMember::query()->select('user_id')->where('laboratory_id', $laboratory))->orWhere('id', $this->user()->id)->orderBy('name')->get();

        return $this->answer($people->filter(fn (User $u) => $u->isActive() && StorageService::works(CustodyAccess::for($u), $place))->map->only(['id', 'name'])->values()->all());
    }

    public function store(Request $request, StorageService $storage): JsonResponse
    {
        $place = $storage->save($this->user(), null, $this->content($request), null);

        return ApiResponse::created($this->row($place->load(['responsible:id,name', 'laboratory:id,organization_id,name'])), 'Storage place added.');
    }

    public function update(Request $request, StoragePlace $place, StorageService $storage): JsonResponse
    {
        $version = (int) $request->validate(['version' => ['required', 'integer']])['version'];

        return $this->answer($this->row($storage->save($this->user(), $place, $this->content($request), $version)->load(['responsible:id,name', 'laboratory:id,organization_id,name'])), 'Storage place saved.');
    }

    /** GET storage-places/{place}: what lies there, also in the places inside it. */
    public function show(Request $request, StoragePlace $place, TrackedContainer $present, StorageService $storage): JsonResponse
    {
        $this->requireView('samples.view');
        $all = $storage->affected($place)->count();
        $page = TrackedContainer::load($storage->affected($place)->visibleTo($this->user()))->orderBy('sample_id')->orderBy('number')->paginate(50);
        [$min, $max] = StorageService::range($place);

        return $this->answer([
            'place' => [...$this->row($place->load(['responsible:id,name', 'laboratory:id,organization_id,name'])), 'range' => self::words($min, $max)], 'containers' => $page->getCollection()->map($present->row(...))->all(), 'hidden' => $all - $page->total(),
            'temperatures' => $place->temperatures()->with('user:id,name')->limit(50)->get()->map(self::entry(...))->all(),
            'stock_checks' => CheckList::query()->where('storage_place_id', $place->id)->with('creator:id,name')->orderByDesc('id')->limit(20)->get()->map(fn (CheckList $l) => [...$l->only(['id', 'name', 'status', 'version']), 'created_by' => $l->creator->name, 'created_at' => $l->created_at->toIso8601String(), 'closed_at' => $l->closed_at?->toIso8601String(), 'counts' => CheckLists::counts($l)])->all(),
            'can' => ['work' => StorageService::works(CustodyAccess::of($this->access()), $place), 'set_up' => StorageService::setsUp(CustodyAccess::of($this->access()), $place->laboratory_id)],
        ], meta: self::page($page));
    }

    /** POST storage-places/{place}/temperatures: typed by a person; nothing is measured automatically. */
    public function temperature(Request $request, StoragePlace $place, StorageService $storage): JsonResponse
    {
        $v = $request->validate([...self::KEY, ...ReceiptController::reading()]);
        $entry = $storage->temperature($this->user(), $place, array_diff_key($v, ['request_key' => 0]), $v['request_key'])->load('user:id,name');
        $affected = $entry->is_outside ? TrackedContainer::load($storage->affected($place)->visibleTo($this->user()))->limit(200)->get()->map(app(TrackedContainer::class)->row(...))->all() : [];

        return ApiResponse::created(['entry' => self::entry($entry), 'affected' => $affected, 'affected_count' => $entry->is_outside ? $storage->affected($place)->count() : 0], $entry->is_outside ? 'Saved. This temperature is outside the range.' : 'Temperature saved.');
    }

    /** POST storage-places/{place}/stock-checks {name}. Scanning and closing: check-lists/{list}. */
    public function stockCheck(Request $request, StoragePlace $place, CheckLists $lists): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'name' => ['required', 'string', 'max:100']], ['name.required' => 'Give the stock check a name.']);
        $list = $lists->ofPlace($this->user(), $place, $v['name'], $v['request_key']);

        return app(CheckListController::class)->show($list)->setStatusCode(201);
    }

    /** GET storage-places/{place}/label?symbol=qr|barcode */
    public function label(Request $request, StoragePlace $place, Labels $labels): Response
    {
        $this->requireView('samples.print_labels', 'storage.manage');
        $symbol = $request->validate(['symbol' => ['required', Rule::in(['qr', 'barcode'])]])['symbol'];

        return response($labels->draw(['task' => 'symbol', 'symbol' => $symbol, 'format' => 'svg', 'code' => $place->code, 'url' => $place->code]), 200, [
            'Content-Type' => 'image/svg+xml', 'X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store', 'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'",
        ]);
    }

    /** GET storage-ending: samples whose time to keep them is over or ends within 30 days. Nothing is disposed of automatically. */
    public function ending(TrackedContainer $present, CustodyRecord $record, OrganizationSettingsService $settings): JsonResponse
    {
        $this->requireView('samples.view');
        $days = $settings->all(TenantContext::current()->organization())['sample_keep_days'];
        if ($days === null) {
            return $this->answer([], meta: ['keep_days' => null, 'total' => 0]);
        }
        $rows = SampleContainer::query()->visibleTo($this->user())->whereNotNull('custody_state')->whereNotIn('custody_state', CustodyState::ENDED)
            ->whereIn('sample_id', Sample::query()->select('samples.id')->whereDate('collection_date', '<=', now()->addDays(30)->subDays((int) $days)->toDateString()));
        $page = TrackedContainer::load($rows)->orderBy(Sample::query()->select('collection_date')->whereColumn('samples.id', 'sample_containers.sample_id'))->orderBy('sample_containers.id')->paginate(50);

        return $this->answer($page->getCollection()->map(fn (SampleContainer $c) => [...$present->row($c), 'keep_until' => $record->keepUntil($c->sample)])->all(), meta: [...self::page($page), 'keep_days' => (int) $days]);
    }

    /** @return array<string, mixed> */
    private function content(Request $request): array
    {
        return $request->validate([
            'laboratory_id' => ['nullable', 'integer'], 'parent_id' => ['nullable', 'integer'], 'kind' => ['required', Rule::enum(StorageKind::class)], 'code' => ['required', 'string', 'max:40', 'regex:/^[A-Za-z0-9][A-Za-z0-9._-]*$/'], 'name' => ['required', 'string', 'max:100'],
            'responsible_id' => ['required', 'integer'], 'capacity' => ['nullable', 'integer', 'between:1,1000000'], 'temperature_min' => ['nullable', 'numeric', 'between:-200,100'], 'temperature_max' => ['nullable', 'numeric', 'between:-200,100', ...($request->filled('temperature_min') ? ['gte:temperature_min'] : [])], 'is_active' => ['sometimes', 'boolean'],
        ], ['code.regex' => 'Use letters, numbers, dots, dashes and underscores.', 'responsible_id.required' => 'Choose who is responsible for this place.', 'temperature_max.gte' => 'The highest temperature is below the lowest one.']);
    }

    /** @return array<string, mixed> */
    private function row(StoragePlace $p): array
    {
        $number = fn ($v) => $v === null ? null : (float) $v;

        return [
            ...$p->only(['id', 'parent_id', 'laboratory_id', 'code', 'name', 'path', 'capacity', 'is_active', 'version']), 'kind' => $p->kind->value, 'kind_label' => $p->kind->label(), 'responsible' => $p->responsible->only(['id', 'name']), 'laboratory' => $p->laboratory?->only(['id', 'name']),
            'temperature_min' => $number($p->temperature_min), 'temperature_max' => $number($p->temperature_max),
        ];
    }

    /** Like StorageService::range(), from the places that are loaded already. @param  Collection<int, StoragePlace>  $all */
    private function range(StoragePlace $place, Collection $all): string
    {
        $byId = $all->keyBy('id');
        for ($p = $place; $p !== null && $p->temperature_min === null && $p->temperature_max === null;) {
            $p = $byId[$p->parent_id] ?? null;
        }

        return self::words($p?->temperature_min, $p?->temperature_max);
    }

    private static function words(?string $min, ?string $max): string
    {
        return Receipts::words($min, $max);
    }

    /** @return array<string, mixed> */
    private static function entry(TemperatureEntry $e): array
    {
        return ['id' => $e->id, 'value' => (float) $e->value, 'thermometer' => $e->thermometer, 'measured_at' => $e->measured_at->toIso8601String(), 'is_outside' => $e->is_outside, 'range' => self::words($e->range_min, $e->range_max), 'note' => $e->note, 'person' => $e->relationLoaded('user') ? $e->user->name : null];
    }
}
