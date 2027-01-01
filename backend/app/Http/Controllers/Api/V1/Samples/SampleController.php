<?php

namespace App\Http\Controllers\Api\V1\Samples;

use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Requests\Samples\ListSamplesRequest;
use App\Http\Requests\Samples\SaveSampleRequest;
use App\Http\Resources\Organization\OrganizationActivityResource;
use App\Http\Resources\Samples\SampleDetailResource;
use App\Http\Resources\Samples\SampleResource;
use App\Http\Responses\ApiResponse;
use App\Models\ActivityLog;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\SamplingVisit;
use App\Services\Access\ActivityLogger;
use App\Services\Samples\SampleChecks;
use App\Services\Samples\SampleLive;
use App\Services\Samples\SampleNumbers;
use App\Services\Samples\SampleOptions;
use App\Services\Samples\SampleService;
use App\Support\Research\Present;
use App\Support\Samples\SampleRules;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Samples and what belongs to them. The routes check the policy (RecordPolicy); SampleService holds the rules. */
class SampleController extends ResearchController
{
    private const CARDS = 25;

    public function __construct(ActivityLogger $activity, private readonly SampleService $samples, private readonly SampleChecks $checks)
    {
        parent::__construct($activity);
    }

    /** GET /samples, /projects/{project}/samples and /visits/{visit}/samples. The request reads both; they are named here so that Laravel looks them up. */
    public function index(ListSamplesRequest $request, ?Project $project = null, ?SamplingVisit $visit = null): JsonResponse
    {
        $this->requireView('samples.view');
        $page = SampleResource::load($request->rows())->paginate($request->perPage());

        return ApiResponse::success(SampleResource::collection($page->getCollection())->resolve($request), meta: [
            'current_page' => $page->currentPage(), 'per_page' => $page->perPage(), 'total' => $page->total(), 'last_page' => $page->lastPage(),
            'from' => $page->firstItem(), 'to' => $page->lastItem(), 'can_create' => $this->mayCreate($request),
        ]);
    }

    /** GET /samples/summary and /projects/{project}/samples/summary */
    public function summary(ListSamplesRequest $request, SampleNumbers $numbers, ?Project $project = null): JsonResponse
    {
        $this->requireView('samples.view');

        return ApiResponse::success($numbers->of($request->matching()));
    }

    /** GET /samples/board: how many have each status, and the newest of them. */
    public function board(ListSamplesRequest $request): JsonResponse
    {
        $this->requireView('samples.view');
        $counts = $request->matching()->toBase()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        return ApiResponse::success(array_map(fn (SampleStatus $status) => [
            'status' => $status->value, 'count' => (int) ($counts[$status->value] ?? 0),
            'samples' => isset($counts[$status->value]) ? SampleResource::collection(SampleResource::load($request->matching())->where('samples.status', $status)->orderByDesc('updated_at')->orderByDesc('id')->limit(self::CARDS)->get())->resolve($request) : [],
        ], SampleStatus::cases()), meta: ['shown' => self::CARDS, 'can_create' => $this->mayCreate($request)]);
    }

    /** GET /samples/options and /projects/{project}/samples/options */
    public function options(Request $request, SampleOptions $options, ?Project $project = null): JsonResponse
    {
        $this->requireView('samples.view');

        return ApiResponse::success($project === null ? $options->general() : [...$options->ofProject($request->user(), $project), 'can_create' => $this->mayCreate($request)]);
    }

    public function store(SaveSampleRequest $request, Project $project): JsonResponse
    {
        $sample = $this->samples->create($request->user(), $project, $request->values());

        return ApiResponse::created($this->detail($request, $sample), "Sample {$sample->sample_code} saved.");
    }

    /** POST /projects/{project}/samples/check: what looks wrong, while the form is filled in. Nothing is saved. */
    public function check(SaveSampleRequest $request, Project $project): JsonResponse
    {
        $id = $request->validated('sample_id');
        $sample = $id === null ? null : Sample::query()->visibleTo($request->user())->where('project_id', $project->id)->findOrFail($id);
        $values = $request->values();
        $draft = $this->samples->draft($project, $sample, $values);
        $containers = array_map(fn (array $c) => new SampleContainer($c), $values['containers'] ?? []);

        return ApiResponse::success([
            'errors' => (object) [...$this->checks->errors($draft, $project), ...$this->checks->readingErrors($draft->sample_type, $values['readings'] ?? [])],
            'warnings' => $this->checks->warnings($draft, $project, $values['readings'] ?? [], $containers), 'site_distance_m' => $draft->site_distance_m,
        ]);
    }

    public function show(Request $request, Sample $sample): JsonResponse
    {
        if (! $this->access()->seesProject($sample->project_id)) {
            return ApiResponse::success(SampleDetailResource::forLaboratory($sample));
        }

        return ApiResponse::success([...$this->detail($request, $sample), 'transfers' => $sample->transfers()->with(['sender:id,name', 'receiver:id,name'])->latest('id')->get()->map(fn ($t) => Present::row($t))->all()]);
    }

    public function update(SaveSampleRequest $request, Sample $sample): JsonResponse
    {
        return ApiResponse::success($this->detail($request, $this->samples->update($request->user(), $sample, $request->values())), 'Sample saved.');
    }

    public function destroy(Request $request, Sample $sample): JsonResponse
    {
        $this->samples->delete($request->user(), $sample);

        return ApiResponse::success(message: 'Sample deleted.');
    }

    /** PUT /samples/{sample}/status {status, reason?, version} */
    public function status(Request $request, Sample $sample): JsonResponse
    {
        $values = $request->validate(['status' => ['required', Rule::enum(SampleStatus::class)], 'reason' => ['nullable', 'string', 'max:500'], 'version' => ['required', 'integer']]);
        $sample = $this->samples->changeStatus($request->user(), $sample, SampleStatus::from($values['status']), $values['reason'] ?? null, (int) $values['version']);

        return ApiResponse::success($this->detail($request, $sample), "{$sample->sample_code} is {$sample->status->label()} now.");
    }

    /** POST /samples/bulk {action: store|cancel, ids, reason?}: each on its own, and one message to the open pages. */
    public function bulk(Request $request, SampleLive $live): JsonResponse
    {
        $values = $request->validate(['action' => ['required', Rule::in(['store', 'cancel'])], 'ids' => ['required', 'array', 'list', 'min:1', 'max:200'], 'ids.*' => ['integer', 'distinct'], 'reason' => ['nullable', 'required_if:action,cancel', 'string', 'max:500']], ['reason.required_if' => 'Say why the samples are cancelled.']);
        $to = $values['action'] === 'store' ? SampleStatus::Stored : SampleStatus::Cancelled;
        $found = Sample::query()->visibleTo($request->user())->with('project')->whereKey($values['ids'])->get()->keyBy('id');

        $results = $live->group(fn () => array_map(function (int $id) use ($request, $found, $to, $values) {
            $sample = $found[$id] ?? null;
            $result = ['id' => $id, 'sample_code' => $sample?->sample_code];
            if ($sample === null) {
                return [...$result, 'ok' => false, 'message' => 'This sample was not found.'];
            }
            try {
                $this->samples->changeStatus($request->user(), $sample, $to, $values['reason'] ?? null, $sample->version);
            } catch (ApiException|AuthorizationException|ValidationException $e) {
                return [...$result, 'ok' => false, 'message' => $e->getMessage()];
            }

            return [...$result, 'ok' => true, 'message' => null];
        }, array_map(intval(...), $values['ids'])));
        $done = count(array_filter($results, fn (array $r) => $r['ok']));

        return ApiResponse::success($results, "{$done} of ".count($results).' samples '.($values['action'] === 'store' ? 'stored.' : 'cancelled.'), meta: ['done' => $done, 'failed' => count($results) - $done]);
    }

    public function storeContainer(Request $request, Sample $sample): JsonResponse
    {
        return $this->saveContainer($request, $sample, null);
    }

    public function updateContainer(Request $request, Sample $sample, SampleContainer $container): JsonResponse
    {
        return $this->saveContainer($request, $sample, $container);
    }

    private function saveContainer(Request $request, Sample $sample, ?SampleContainer $container): JsonResponse
    {
        $rules = SampleRules::container();
        $container === null || array_unshift($rules['type'], 'sometimes');
        $values = $request->validate([...$rules, 'version' => ['required', 'integer'], 'reason' => ['nullable', 'string', 'max:500']], ['type.required' => 'Choose the type of the container.'], SampleRules::attributes());
        $this->samples->saveContainer($request->user(), $sample, $container, array_diff_key($values, ['version' => 0, 'reason' => 0]), (int) $values['version'], $values['reason'] ?? null);

        return $container === null ? ApiResponse::created($this->detail($request, $sample), 'Container added.') : ApiResponse::success($this->detail($request, $sample), 'Container saved.');
    }

    public function destroyContainer(Request $request, Sample $sample, SampleContainer $container): JsonResponse
    {
        $values = $request->validate(['version' => ['required', 'integer'], 'reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the container is removed.']);
        $this->samples->removeContainer($request->user(), $sample, $container, (int) $values['version'], $values['reason']);

        return ApiResponse::success($this->detail($request, $sample), 'Container removed.');
    }

    /** PUT /samples/{sample}/readings {readings, version}: the whole list. */
    public function saveReadings(Request $request, Sample $sample): JsonResponse
    {
        $rules = SampleRules::readings();
        $rules['readings'] = ['present', 'array', ...array_slice($rules['readings'], 2)];
        $values = $request->validate([...$rules, 'version' => ['required', 'integer']], SampleRules::messages(), SampleRules::attributes());

        return ApiResponse::success($this->detail($request, $this->samples->saveReadings($request->user(), $sample, $values['readings'], (int) $values['version'])), 'Readings saved.');
    }

    /** GET /samples/{sample}/history: every change with its old and new values. */
    public function history(Request $request, Sample $sample): JsonResponse
    {
        $request->validate(['page' => ['integer', 'min:1']]);

        return ApiResponse::paginated(ActivityLog::query()->with('user:id,name')->where('subject_type', $sample->getMorphClass())->where('subject_id', $sample->getKey())->latest('id')->paginate(20), OrganizationActivityResource::class);
    }

    /** POST /visits/{visit}/samples {sample_type?}: the planned samples of the visit, only once for each point. */
    public function prepare(Request $request, SamplingVisit $visit, SampleLive $live): JsonResponse
    {
        $type = $request->validate(['sample_type' => ['nullable', Rule::in(array_column(SampleType::OFFERED, 'value'))]])['sample_type'] ?? null;
        $result = $live->group(fn () => $this->samples->prepare($request->user(), $visit, $type === null ? null : SampleType::from($type)));
        $made = count($result['created']);

        return ApiResponse::success([...$result, 'created' => $made], $made === 0 ? 'No new samples were prepared.' : ($made === 1 ? '1 sample prepared.' : "{$made} samples prepared."));
    }

    /** @return array<string, mixed> */
    private function detail(Request $request, Sample $sample): array
    {
        $this->access(fresh: true);
        $sample = SampleDetailResource::load(Sample::query())->findOrFail($sample->getKey());
        $readings = $sample->readings->map(fn ($r) => ['parameter' => $r->parameter->value, 'value' => (float) $r->value, 'unit' => $r->unit])->all();

        return [...(new SampleDetailResource($sample))->resolve($request), 'warnings' => $this->checks->warnings($sample, $sample->project()->firstOrFail(), $readings, $sample->containers)];
    }

    /** In this project; without one, in any project of the person. */
    private function mayCreate(Request $request): bool
    {
        $access = $this->access();
        if (! $access->may('samples.create')) {
            return false;
        }
        $open = fn (int $id) => $access->worksIn($id) && $access->stoppedAs($id) === null;
        $project = $request->route('project');

        return $project instanceof Project ? $open($project->id) : Project::query()->visibleTo($this->user())->pluck('id')->contains($open);
    }
}
