<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Http\Responses\ApiResponse;
use App\Models\AnalysisUse;
use App\Models\Disposal;
use App\Models\SampleContainer;
use App\Rules\MetalChoice;
use App\Services\Custody\AnalysisUses;
use App\Services\Custody\Disposals;
use App\Support\Custody\Amount;
use App\Support\Custody\CustodyRecord;
use App\Support\Samples\SampleLists;
use App\Support\Tracking\TrackedContainer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** What is done with a container: taken for analysis, divided, sealed, kept, disposed of. No results here. */
class ContainerWorkController extends CustodyPages
{
    /** POST containers/{container}/analysis-use {metal_ids, reason?, laboratory_method_version_id?, instrument_id?} */
    public function startAnalysis(Request $request, SampleContainer $container, AnalysisUses $uses): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'metal_ids' => ['required', 'array', 'list', 'min:1', 'max:100', MetalChoice::active()], 'metal_ids.*' => ['integer', 'distinct'], 'reason' => ['nullable', 'string', 'max:500'],
            'laboratory_method_version_id' => ['nullable', 'integer'], 'instrument_id' => ['nullable', 'integer']], ['metal_ids.required' => 'Choose at least one metal.']);
        $use = $uses->start($this->user(), $container, array_map(intval(...), $v['metal_ids']), $v['reason'] ?? null, $v['request_key'], $v['laboratory_method_version_id'] ?? null, $v['instrument_id'] ?? null);

        return ApiResponse::created($this->use($use), 'Taken for analysis.');
    }

    /** POST analysis-uses/{use}/end {outcome: returned|used_up, amount, unit, storage_place_id?, confirmed?, note?} */
    public function endAnalysis(Request $request, AnalysisUse $use, AnalysisUses $uses): JsonResponse
    {
        $v = $request->validate([
            ...self::KEY, 'outcome' => ['required', Rule::in(['returned', 'used_up'])], 'amount' => ['nullable', 'numeric', 'gt:0', 'max:1000000'], 'unit' => ['nullable', 'required_with:amount', Rule::in(Amount::NAMES)],
            'storage_place_id' => ['nullable', 'integer'], 'confirmed' => ['sometimes', 'boolean'], 'note' => ['nullable', 'string', 'max:500'],
        ]);

        return $this->answer($this->use($uses->end($this->user(), $use, array_diff_key($v, ['request_key' => 0]), $v['request_key'])), $v['outcome'] === 'returned' ? 'Returned from the analysis.' : 'Used up.');
    }

    /** POST containers/{container}/sub-samples {parts: [{sub_kind, type, amount, unit, purpose, taken, taken_unit}]} */
    public function divide(Request $request, SampleContainer $container, AnalysisUses $uses, TrackedContainer $present): JsonResponse
    {
        $amount = ['nullable', 'numeric', 'gt:0', 'max:1000000'];
        $v = $request->validate([
            ...self::KEY, 'parts' => ['required', 'array', 'list', 'min:1', 'max:50'], 'parts.*.sub_kind' => ['required', Rule::in(['aliquot', 'digest', 'other'])], 'parts.*.type' => ['nullable', Rule::in(SampleLists::CONTAINERS)], 'parts.*.amount' => $amount, 'parts.*.unit' => ['nullable', 'required_with:parts.*.amount', Rule::in(Amount::NAMES)],
            'parts.*.purpose' => ['nullable', 'string', 'max:255'], 'parts.*.taken' => $amount, 'parts.*.taken_unit' => ['nullable', 'required_with:parts.*.taken', Rule::in(Amount::NAMES)],
        ]);
        $made = $uses->divide($this->user(), $container, $v['parts'], $v['request_key']);

        return ApiResponse::created(TrackedContainer::load(SampleContainer::query()->whereKey(array_map(fn (SampleContainer $c) => $c->id, $made)))->orderBy('number')->get()->map($present->row(...))->all(), count($made) === 1 ? 'Sub-sample made.' : count($made).' sub-samples made.');
    }

    public function seal(Request $request, SampleContainer $container, Disposals $work): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'number' => ['required', 'string', 'max:50']]);
        $work->seal($this->user(), $container, $v['number'], $v['request_key']);

        return ApiResponse::success(message: 'Seal saved.');
    }

    /** PUT containers/{container}/hold {on, reason}: "Hold, do not dispose". */
    public function hold(Request $request, SampleContainer $container, Disposals $work): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'on' => ['required', 'boolean'], 'reason' => ['required', 'string', 'max:500']]);
        $work->hold($this->user(), $container, (bool) $v['on'], $v['reason'], $v['request_key']);

        return ApiResponse::success(message: $v['on'] ? 'Marked: hold, do not dispose.' : 'The hold mark was removed.');
    }

    /** GET disposals?state=&project_id= */
    public function disposals(Request $request): JsonResponse
    {
        $this->requireView('samples.view');
        $f = $request->validate(['state' => ['nullable', Rule::in(['requested', 'approved', 'refused', 'done'])], 'project_id' => ['nullable', 'integer']]);
        $page = Disposal::query()->visibleTo($this->user())->when($f['state'] ?? null, fn ($q, $v) => $q->where('state', $v))->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->with(['requester:id,name', 'decider:id,name', 'disposer:id,name', 'container.sample' => fn ($q) => $q->withTrashed()])->orderByDesc('id')->paginate(25);

        return $this->answer($page->getCollection()->map(CustodyRecord::disposal(...))->all(), meta: self::page($page));
    }

    public function requestDisposal(Request $request, SampleContainer $container, Disposals $disposals): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'reason' => ['required', 'string', 'max:500']]);

        return ApiResponse::created($this->disposal($disposals->request($this->user(), $container, $v['reason'], $v['request_key'])), 'Disposal requested. Another person has to approve it.');
    }

    /** POST disposals/{disposal}/decide {approve, note?, version} */
    public function decide(Request $request, Disposal $disposal, Disposals $disposals): JsonResponse
    {
        $v = $request->validate(['approve' => ['required', 'boolean'], 'note' => ['nullable', 'required_if:approve,false', 'string', 'max:500'], 'version' => ['required', 'integer']], ['note.required_if' => 'Say why it is refused.']);

        return $this->answer($this->disposal($disposals->decide($this->user(), $disposal, (bool) $v['approve'], $v['note'] ?? null, $v['version'])), $v['approve'] ? 'Disposal approved.' : 'Disposal refused.');
    }

    /** POST disposals/{disposal}/finish {method, at?, note?, version} */
    public function finishDisposal(Request $request, Disposal $disposal, Disposals $disposals): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'method' => ['required', 'string', 'max:150'], 'at' => ['nullable', 'date', 'before_or_equal:now'], 'note' => ['nullable', 'string', 'max:500'], 'version' => ['required', 'integer']]);

        return $this->answer($this->disposal($disposals->finish($this->user(), $disposal, $v, $v['version'], $v['request_key'])), 'Disposal saved.');
    }

    /** @return array<string, mixed> */
    private function use(AnalysisUse $use): array
    {
        return CustodyRecord::uses(AnalysisUse::query()->whereKey($use->id))[0];
    }

    /** @return array<string, mixed> */
    private function disposal(Disposal $disposal): array
    {
        return CustodyRecord::disposal($disposal->refresh()->load(['requester:id,name', 'decider:id,name', 'disposer:id,name', 'container.sample']));
    }
}
