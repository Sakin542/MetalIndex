<?php

namespace App\Http\Controllers\Api\V1\Custody;

use App\Enums\ItemResult;
use App\Enums\CustodyCondition;
use App\Enums\ProjectMemberRole;
use App\Enums\LaboratoryState;
use App\Enums\TransferState;
use App\Enums\TransferType;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\FieldSignature;
use App\Models\HeavyMetal;
use App\Models\Laboratory;
use App\Models\LaboratoryMember;
use App\Models\OrganizationMember;
use App\Models\Project;
use App\Models\ProjectMember;
use App\Models\SampleContainer;
use App\Models\SampleTransfer;
use App\Models\StoragePlace;
use App\Models\User;
use App\Rules\MetalChoice;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\TransferChecks;
use App\Services\Custody\TransferPhotos;
use App\Services\Custody\Transfers;
use App\Support\Custody\TransferView;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Transfers of containers, from the draft to the acceptance. What a laboratory does on arrival: ReceiptController. */
class TransferController extends CustodyPages
{
    /** GET projects/{project}/transfers?state=&type=&laboratory_id=&person=&search= */
    public function index(Request $request, Project $project): JsonResponse
    {
        $this->requireView('samples.view');
        $f = $request->validate([
            'state' => ['nullable', Rule::enum(TransferState::class)], 'type' => ['nullable', Rule::enum(TransferType::class)], 'laboratory_id' => ['nullable', 'integer'], 'person' => ['nullable', 'integer'], 'search' => ['nullable', 'string', 'max:50'],
        ]);
        $page = TransferView::load(SampleTransfer::query()->visibleTo($this->user())->where('project_id', $project->id)->whereNotNull('number'))
            ->when($f['state'] ?? null, fn ($q, $v) => $q->where('state', $v))->when($f['type'] ?? null, fn ($q, $v) => $q->where('type', $v))
            ->when($f['laboratory_id'] ?? null, fn ($q, $v) => $q->where(fn ($any) => $any->where('to_laboratory_id', $v)->orWhere('from_laboratory_id', $v)))
            ->when($f['person'] ?? null, fn ($q, $v) => $q->where(fn ($any) => $any->where('transferred_by', $v)->orWhere('to_user_id', $v)))
            ->when($f['search'] ?? null, fn ($q, $v) => $q->where('number', 'like', '%'.addcslashes($v, '%_\\').'%'))->orderByDesc('id')->paginate(25);

        return $this->answer($page->getCollection()->map(app(TransferView::class)->row(...))->all(), meta: self::page($page));
    }

    /** GET transfer-options?container_id=: to whom and where these containers can go. */
    public function options(Request $request): JsonResponse
    {
        $id = $request->validate(['container_id' => ['required', 'integer']])['container_id'];
        $container = SampleContainer::query()->visibleTo($this->user())->with('sample:id,organization_id,project_id')->findOrFail($id);
        $laboratory = $container->laboratory_id;
        $this->mayPrepare($container->sample->project_id, $laboratory);
        $people = fn ($ids) => User::query()->whereIn('id', $ids)->whereKeyNot($this->user()->id)->where('status', 'active')->orderBy('name')->get(['id', 'name'])->map->only(['id', 'name'])->all();
        $team = $people(ProjectMember::query()->select('user_id')->where('project_id', $container->sample->project_id)->whereIn('member_role', [ProjectMemberRole::Manager, ProjectMemberRole::Researcher]));

        return $this->answer([
            'types' => array_map(fn (TransferType $t) => ['value' => $t->value, 'label' => $t->label()], $laboratory === null ? [TransferType::Person, TransferType::Storage, TransferType::Laboratory] : [TransferType::Return, TransferType::BetweenLaboratories, TransferType::Person, TransferType::Storage]),
            'team' => $team, 'people' => $laboratory === null ? $team : $people(LaboratoryMember::query()->select('user_id')->where('laboratory_id', $laboratory)),
            'laboratories' => Laboratory::query()->where('status', LaboratoryState::Active)->whereKeyNot($laboratory)->withCount('openMembers')->orderBy('name')->get()->map(fn (Laboratory $l) => ['id' => $l->id, 'name' => $l->name, 'without_account' => $l->open_members_count === 0])->all(),
            'places' => StoragePlace::query()->visibleTo($this->user())->where('is_active', true)->where('laboratory_id', $laboratory)->with('responsible:id,name')->orderBy('path')->get()->map(fn (StoragePlace $p) => ['id' => $p->id, 'path' => $p->path, 'responsible' => $p->responsible->only(['id', 'name'])])->all(),
            'metals' => HeavyMetal::query()->active()->orderBy('symbol')->get(HeavyMetal::BRIEF)->map->only(['id', 'symbol', 'name'])->all(), 'max' => TransferChecks::MAX,
        ]);
    }

    /** POST projects/{project}/transfers, and POST transfers for a laboratory that is not part of the project. */
    public function store(Request $request, Transfers $transfers, ?Project $project = null): JsonResponse
    {
        [$values, $containers] = $this->content($request);
        $first = SampleContainer::query()->visibleTo($this->user())->with('sample:id,organization_id,project_id')->find($containers[0]['id']) ?? throw ValidationException::withMessages(['containers' => ['Sample not found, or it belongs to another project.']]);
        $project?->exists && $first->sample->project_id !== $project->id && throw ValidationException::withMessages(['containers' => ['Sample not found, or it belongs to another project.']]);

        return ApiResponse::created($this->detail($transfers->save($this->user(), $first->sample->project_id, null, $values, $containers, null, $request->string('request_key'))), 'Draft saved.');
    }

    public function show(SampleTransfer $transfer): JsonResponse
    {
        $this->requireView('samples.view');

        return $this->answer($this->detail($transfer));
    }

    public function update(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        [$values, $containers] = $this->content($request);
        $version = (int) $request->validate(['version' => ['required', 'integer']])['version'];

        return $this->answer($this->detail($transfers->save($this->user(), $transfer->project_id, $transfer, $values, $containers, $version, $request->string('request_key'))), 'Draft saved.');
    }

    /** POST transfers/{transfer}/check: what keeps it from being sent, and what to think about. */
    public function check(SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $transfer->transferred_by === $this->user()->id || CustodyAccess::refuse('Only the sender can check this transfer.');

        return $this->answer($transfers->check($transfer));
    }

    public function send(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([...self::signature(), ...self::KEY, 'version' => ['required', 'integer'], 'seals' => ['nullable', 'array', 'list', 'max:20'], 'seals.*' => ['required', 'string', 'max:50', 'distinct'], 'warning_reason' => ['nullable', 'string', 'max:500']]);

        return $this->done($transfers->send($this->user(), $transfer, $v['version'], $v['signature'], $v['seals'] ?? [], $v['warning_reason'] ?? null, $v['request_key']), 'Transfer sent.');
    }

    public function pickUp(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'carrier_name' => ['required', 'string', 'max:150'], 'carrier_person' => ['required', 'string', 'max:150'], 'carrier_proof' => ['required', 'string', 'max:500'], 'tracking_number' => ['nullable', 'string', 'max:100'], 'at' => ['nullable', 'date']]);

        return $this->done($transfers->pickUp($this->user(), $transfer, $v, $v['request_key']), 'Pick-up saved. Not verified by login.');
    }

    public function handOver(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'outside_name' => ['required', 'string', 'max:150'], 'outside_organization' => ['required', 'string', 'max:150'], 'outside_proof' => ['required', 'string', 'max:500'], 'at' => ['nullable', 'date']]);

        return $this->done($transfers->handOver($this->user(), $transfer, $v, $v['request_key']), 'Handover saved. Not verified by login.');
    }

    /** {items: [{container_id, result: accepted|refused|missing, reason?, condition?, temperature?}], signature, version} */
    public function accept(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([
            ...self::signature(), ...self::KEY, 'version' => ['required', 'integer'], 'items' => ['required', 'array', 'list', 'max:'.TransferChecks::MAX], 'items.*.container_id' => ['required', 'integer', 'distinct'],
            'items.*.result' => ['required', Rule::in([ItemResult::Accepted->value, ItemResult::Refused->value, ItemResult::Missing->value])], 'items.*.reason' => ['nullable', 'string', 'max:500'],
            'items.*.condition' => ['nullable', Rule::enum(CustodyCondition::class)], 'items.*.temperature' => ['nullable', 'numeric', 'between:-100,100'],
        ]);

        return $this->done($transfers->accept($this->user(), $transfer, $v['version'], array_column($v['items'], null, 'container_id'), $v['signature'], $v['request_key']), 'Answer saved.');
    }

    public function refuse(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'reason' => ['required', 'string', 'max:500']]);

        return $this->done($transfers->refuse($this->user(), $transfer, $v['reason'], $v['request_key']), 'Transfer refused.');
    }

    public function cancel(Request $request, SampleTransfer $transfer, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'reason' => ['nullable', 'string', 'max:500']]);

        return $this->done($transfers->cancel($this->user(), $transfer, $v['reason'] ?? null, $v['request_key']), 'Transfer cancelled.');
    }

    /** POST transfers/{transfer}/items/{container}/resolve {what: lost|not_sent, reason} */
    public function resolve(Request $request, SampleTransfer $transfer, int $container, Transfers $transfers): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'what' => ['required', Rule::in(['lost', 'not_sent'])], 'reason' => ['required', 'string', 'max:500']]);

        return $this->done($transfers->resolve($this->user(), $transfer, $container, $v['what'], $v['reason'], $v['request_key']), 'Saved.');
    }

    public function addPhoto(Request $request, SampleTransfer $transfer, TransferPhotos $photos): JsonResponse
    {
        $v = $request->validate([...self::KEY, 'photo' => PhotoFile::rules(), 'caption' => ['nullable', 'string', 'max:255']], PhotoFile::messages());
        $photos->add($this->user(), $transfer, $request->file('photo'), $v['caption'] ?? null, $v['request_key']);

        return ApiResponse::created($this->detail($transfer), 'Photo added.');
    }

    public function photo(Request $request, SampleTransfer $transfer, int $photo): StreamedResponse
    {
        $this->requireView('samples.view');
        $file = Attachment::query()->where('attachable_type', $transfer->getMorphClass())->where('attachable_id', $transfer->id)->findOrFail($photo);

        return TenantFiles::picture($request->query('size') === 'thumb' ? $file->thumbnail_path : $file->file_path);
    }

    /** The picture of a signature: only for people who work with the samples. */
    public function signatureImage(SampleTransfer $transfer, int $signature): StreamedResponse
    {
        CustodyAccess::of($this->access())->seesInternal($transfer->project_id, $transfer->from_laboratory_id, $transfer->to_laboratory_id) || CustodyAccess::refuse();
        $picture = TenantFiles::picture(FieldSignature::query()->where('sample_transfer_id', $transfer->id)->whereNotNull('image_path')->findOrFail($signature)->image_path);
        $picture->headers->set('Cache-Control', 'no-store, private');

        return $picture;
    }

    /** @return array{array<string, mixed>, list<array{id: int, cooler?: ?string}>} */
    private function content(Request $request): array
    {
        $type = $request->input('type');
        $v = $request->validate([
            ...self::KEY, 'type' => ['required', Rule::enum(TransferType::class)], 'containers' => ['required', 'array', 'list', 'min:1', 'max:'.TransferChecks::MAX], 'containers.*.id' => ['required', 'integer', 'distinct'], 'containers.*.cooler' => ['nullable', 'string', 'max:50'],
            'to_user_id' => ['nullable', 'integer'], 'to_laboratory_id' => ['nullable', 'integer', Rule::in(Laboratory::query()->whereKey($request->integer('to_laboratory_id'))->pluck('id'))], 'to_storage_place_id' => ['nullable', 'integer', Rule::in(StoragePlace::query()->visibleTo($this->user())->whereKey($request->integer('to_storage_place_id'))->pluck('id'))],
            'from_location' => ['nullable', 'string', 'max:255'], 'to_location' => ['nullable', 'string', 'max:255'], 'reason' => ['nullable', 'string', 'max:500'], 'planned_departure_at' => ['nullable', 'date'], 'planned_arrival_at' => ['nullable', 'date', ...($request->filled('planned_departure_at') ? ['after:planned_departure_at'] : [])],
            'transport_method' => ['nullable', 'string', 'max:100'], 'carrier_name' => ['nullable', 'string', 'max:150'], 'tracking_number' => ['nullable', 'string', 'max:100'], 'cooler' => ['nullable', 'string', 'max:50'], 'cooling_method' => ['nullable', 'string', 'max:100'],
            'departure_temperature' => ['nullable', 'numeric', 'between:-100,100'], 'metal_ids' => ['nullable', 'array', 'list', 'max:100', MetalChoice::active($request->route('transfer')->metal_ids ?? [])], 'metal_ids.*' => ['integer', 'distinct'], 'notes' => ['nullable', 'string', 'max:2000'],
        ], ['containers.required' => 'Add at least one container.', 'type.required' => 'Choose the type of the transfer.', 'to_laboratory_id.in' => 'This laboratory does not exist.', 'to_storage_place_id.in' => 'This storage place does not exist.']);
        $person = $v['to_user_id'] ?? null;
        $person === null || OrganizationMember::query()->where('user_id', $person)->exists() || throw ValidationException::withMessages(['to_user_id' => ['This person does not exist.']]);

        // Only the receiver that fits the type is kept.
        $to = ['to_user_id' => in_array($type, ['person', 'return'], true), 'to_laboratory_id' => TransferType::from($type)->toLaboratory(), 'to_storage_place_id' => $type === TransferType::Storage->value];
        foreach ($to as $field => $fits) {
            $v[$field] = $fits ? ($v[$field] ?? null) : null;
        }

        return [array_diff_key($v, ['containers' => 0, 'request_key' => 0]), $v['containers']];
    }

    private function mayPrepare(int $project, ?int $laboratory): void
    {
        CustodyAccess::of($this->access())->sends($project, $laboratory) || CustodyAccess::refuse();
    }

    private function done(SampleTransfer $transfer, string $message): JsonResponse
    {
        return $this->answer($this->detail($transfer), $message);
    }

    /** @return array<string, mixed> */
    private function detail(SampleTransfer $transfer): array
    {
        return app(TransferView::class)->detail($transfer);
    }
}
