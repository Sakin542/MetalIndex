<?php

namespace App\Http\Controllers\Api\V1\Laboratory;

use App\Enums\LaboratoryReportState as State;
use App\Http\Requests\Laboratory\SaveLaboratoryReportRequest;
use App\Http\Resources\Laboratory\LaboratoryReportResource;
use App\Http\Responses\ApiResponse;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\LaboratoryMethodVersion;
use App\Models\LaboratoryReport;
use App\Models\LaboratoryReportItem;
use App\Models\LaboratoryReportMessage;
use App\Models\LaboratoryStateChange;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\LaboratoryAccess;
use App\Services\Laboratory\LaboratoryFiles;
use App\Services\Laboratory\LaboratoryReports;
use App\Support\Csv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\Response;

/** Reports that laboratories issued, as documents. Results are not entered here. */
class LaboratoryReportController extends LaboratoryPages
{
    public function __construct(ActivityLogger $activity, private readonly LaboratoryReports $reports)
    {
        parent::__construct($activity);
    }

    /** GET laboratory-reports?laboratory_id=&project_id=&state=&search= */
    public function index(Request $request): JsonResponse
    {
        $this->laboratories();
        $page = $this->rows($request)->orderByDesc('id')->paginate(25);

        return $this->answer(LaboratoryReportResource::collection($page)->resolve(), meta: self::page($page));
    }

    public function ofLaboratory(Request $request, Laboratory $laboratory): JsonResponse
    {
        $request->merge(['laboratory_id' => $laboratory->id]);

        return $this->index($request);
    }

    /** @return Builder<LaboratoryReport> */
    private function rows(Request $request): Builder
    {
        $f = $request->validate(['laboratory_id' => ['nullable', 'integer'], 'project_id' => ['nullable', 'integer'], 'state' => ['nullable', Rule::in(['to_review', ...array_column(State::cases(), 'value')])], 'search' => ['nullable', 'string', 'max:100'], 'page' => ['nullable', 'integer', 'min:1']]);

        return LaboratoryReport::query()->visibleTo($this->user())->with(LaboratoryReportResource::RELATIONS)->when($f['laboratory_id'] ?? null, fn ($q, $v) => $q->where('laboratory_id', $v))->when($f['project_id'] ?? null, fn ($q, $v) => $q->where('project_id', $v))
            ->when($f['state'] ?? null, fn ($q, $v) => $v === 'to_review' ? $q->whereIn('state', State::TO_REVIEW) : $q->where('state', $v))->when($f['search'] ?? null, fn ($q, $text) => $q->where(fn ($any) => $any->whereLike('number', "%{$text}%")->orWhereLike('customer', "%{$text}%")));
    }

    public function export(Request $request): Response
    {
        $this->laboratories();
        $rows = $this->rows($request)->orderBy('id')->limit(10000)->get()->map(function (LaboratoryReport $r) use ($request) {
            $d = (new LaboratoryReportResource($r))->resolve($request);

            return [$d['number'], $d['laboratory']['name'], $d['project']['name'] ?? '', $d['customer'], $d['state_label'], $d['received_on'], $d['analysed_from'], $d['analysed_until'], $d['issued_on'], $d['authorized_by'], $d['file']['sha256'] ?? '', $d['replaces']['number'] ?? '', $d['replaced_by']['number'] ?? ''];
        })->all();
        $this->activity->log('laboratory', 'laboratory_reports_exported', 'Exported a list of '.count($rows).' laboratory reports');

        return Csv::download('laboratory-reports-'.now()->toDateString().'.csv', ['number', 'laboratory', 'project', 'customer', 'state', 'received_on', 'analysed_from', 'analysed_until', 'issued_on', 'authorized_by', 'sha256', 'replaces', 'replaced_by'], $rows);
    }

    /** GET laboratories/{laboratory}/report-options: what came to it, and its methods */
    public function options(Laboratory $laboratory): JsonResponse
    {
        $this->laboratories()->works($laboratory->id) || LaboratoryAccess::refuse();

        return $this->answer([
            'containers' => $this->reports->choices($this->user(), $laboratory),
            'methods' => LaboratoryMethodVersion::query()->where('laboratory_id', $laboratory->id)->whereIn('state', ['approved', 'replaced'])->with('method')->orderByDesc('id')->get()->map(self::method(...))->all(),
        ]);
    }

    /** @return array<string, mixed> */
    private static function method(LaboratoryMethodVersion $v): array
    {
        return ['id' => $v->id, 'method_id' => $v->laboratory_method_id, 'code' => $v->method->code, 'name' => $v->method->name, 'number' => $v->number, 'state' => $v->state->value, 'metal_ids' => $v->metal_ids];
    }

    public function store(SaveLaboratoryReportRequest $request, Laboratory $laboratory): JsonResponse
    {
        $v = $request->values();

        return ApiResponse::created($this->detail($this->reports->create($this->user(), $laboratory, $v, $v['request_key'])), 'Draft saved. Add the PDF and give it in.');
    }

    public function show(LaboratoryReport $report): JsonResponse
    {
        $this->laboratories();

        return $this->answer($this->detail($report));
    }

    public function update(SaveLaboratoryReportRequest $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->values();

        return $this->answer($this->detail($this->reports->update($this->user(), $report, $v, (int) $v['version'])), 'Saved.');
    }

    /** POST laboratory-reports/{report}/file */
    public function upload(Request $request, LaboratoryReport $report): JsonResponse
    {
        $request->validate(['file' => LaboratoryFiles::rules(pdfOnly: true)], LaboratoryFiles::messages(pdfOnly: true));

        return $this->answer($this->detail($this->reports->upload($this->user(), $report, $request->file('file'))), 'File saved.');
    }

    public function file(LaboratoryReport $report): Response
    {
        $this->laboratories();

        return $this->reports->file($report);
    }

    public function submit(Request $request, LaboratoryReport $report): JsonResponse
    {
        return $this->answer($this->detail($this->reports->submit($this->user(), $report, (int) $request->validate(self::VERSION)['version'])), 'Given in. It is not changed any more.');
    }

    public function review(Request $request, LaboratoryReport $report): JsonResponse
    {
        return $this->answer($this->detail($this->reports->review($this->user(), $report, (int) $request->validate(self::VERSION)['version'])), 'Review started.');
    }

    /** PUT laboratory-reports/{report}/checks {item, answer, note?} */
    public function mark(Request $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->validate(['item' => ['required', Rule::in(array_keys(LaboratoryReports::ITEMS))], 'answer' => ['required', Rule::in(LaboratoryReports::ANSWERS)], 'note' => ['nullable', 'string', 'max:500']]);

        return $this->answer($this->detail($this->reports->mark($this->user(), $report, $v['item'], $v['answer'], $v['note'] ?? null)), 'Saved.');
    }

    /** POST laboratory-reports/{report}/accept {version, confirmed?} */
    public function accept(Request $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->validate([...self::VERSION, 'confirmed' => ['sometimes', 'boolean']]);

        return $this->answer($this->detail($this->reports->accept($this->user(), $report, (bool) ($v['confirmed'] ?? false), (int) $v['version'])), 'Accepted.');
    }

    public function question(Request $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'text' => ['required', 'string', 'max:2000']]);

        return $this->answer($this->detail($this->reports->question($this->user(), $report, $v['text'], $v['request_key'])), 'Question sent.');
    }

    /** POST laboratory-reports/{report}/answer {text} */
    public function reply(Request $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'text' => ['required', 'string', 'max:2000']]);

        return $this->answer($this->detail($this->reports->answer($this->user(), $report, $v['text'], $v['request_key'])), 'Answer sent.');
    }

    public function withdraw(Request $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->validate([...self::VERSION, ...self::REASON]);

        return $this->answer($this->detail($this->reports->withdraw($this->user(), $report, $v['reason'], (int) $v['version'])), 'Withdrawn.');
    }

    /** POST laboratory-reports/{report}/replace {number, reason} */
    public function replace(Request $request, LaboratoryReport $report): JsonResponse
    {
        $v = $request->validate([...self::KEY, ...self::REASON, 'number' => ['required', 'string', 'max:100']]);

        return ApiResponse::created($this->detail($this->reports->replace($this->user(), $report, $v['number'], $v['reason'], $v['request_key'])), 'Draft of the correction started. The old report stays as it is until you give this one in.');
    }

    /** @return array<string, mixed> */
    private function detail(LaboratoryReport $report): array
    {
        $r = LaboratoryReport::query()->with([...LaboratoryReportResource::RELATIONS, 'checks.user:id,name', 'messages' => fn ($q) => $q->orderBy('id'), 'messages.user:id,name', 'items.transfer:id,organization_id,number,completed_at', 'items.container' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'sample_id', 'number']), 'items.container.sample' => fn ($q) => $q->withTrashed()->select(['id', 'organization_id', 'sample_code', 'sample_type'])])->findOrFail($report->id);
        $access = LaboratoryAccess::of($this->access());
        $me = $this->user();
        $works = $access->works($r->laboratory_id);
        $reviews = LaboratoryReports::mayReview($me, $r);
        $next = $r->state->next();
        $checks = $r->checks->keyBy('item');

        return [
            ...(new LaboratoryReportResource($r))->resolve(request()), 'metals' => HeavyMetal::query()->whereKey($r->metal_ids ?? [])->inOrder()->get(HeavyMetal::BRIEF)->map->only(['id', 'symbol', 'name'])->all(),
            'methods' => LaboratoryMethodVersion::query()->whereKey($r->method_version_ids ?? [])->with('method')->get()->map(self::method(...))->all(), 'accreditation' => $r->accreditation ?? [],
            'items' => $r->items->sortBy('id')->map(fn (LaboratoryReportItem $i) => ['id' => $i->id, 'container_id' => $i->sample_container_id, 'container' => $i->container->number, 'sample_id' => $i->sample_id, 'sample_code' => $i->container->sample->sample_code, 'sample_type' => $i->container->sample->sample_type->value, 'transfer' => $i->transfer?->number])->values()->all(),
            'checks' => collect(LaboratoryReports::ITEMS)->map(fn (string $label, string $item) => ['item' => $item, 'label' => $label, 'answer' => $checks[$item]->answer ?? null, 'note' => $checks[$item]->note ?? null, 'by' => $checks->get($item)?->user?->name, 'at' => $checks->get($item)?->updated_at?->toIso8601String()])->values()->all(),
            'findings' => $this->reports->findings($r), 'messages' => $r->messages->map(fn (LaboratoryReportMessage $m) => ['id' => $m->id, 'kind' => $m->kind, 'text' => $m->text, 'by' => $m->user?->name, 'at' => $m->created_at->toIso8601String()])->all(),
            'history' => LaboratoryStateChange::query()->where('subject_type', $r->getMorphClass())->where('subject_id', $r->id)->with('user:id,name')->orderBy('id')->get()->map(fn (LaboratoryStateChange $c) => LaboratoryController::change($c, State::class))->all(),
            'can' => [
                'update' => $works && $r->state === State::Draft, 'submit' => $works && $r->state === State::Draft, 'review' => $reviews && in_array(State::InReview, $next, true), 'check' => $reviews && $r->state === State::InReview,
                'accept' => $reviews && $r->state === State::InReview && ! in_array($me->id, [$r->uploaded_by, $r->created_by], true), 'own' => in_array($me->id, [$r->uploaded_by, $r->created_by], true),
                'question' => $reviews && ($r->state === State::Questioned || in_array(State::Questioned, $next, true)), 'answer' => ($works || $reviews) && in_array($r->state, [State::Questioned, State::InReview], true),
                'withdraw' => in_array(State::Withdrawn, $next, true) && ($access->reviews($r->laboratory_id) || ($r->state === State::Draft && $works && $r->created_by === $me->id)), 'replace' => $works && in_array(State::Replaced, $next, true) && $r->replacement === null,
            ],
        ];
    }
}
