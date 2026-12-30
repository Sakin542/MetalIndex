<?php

namespace App\Http\Controllers\Api\V1\Field;

use App\Enums\FieldRecordKind;
use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\FieldNote;
use App\Models\FieldSignature;
use App\Models\FieldSyncRecord;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Policies\RecordPolicy;
use App\Services\Access\ActivityLogger;
use App\Services\Field\FieldChecks;
use App\Services\Field\FieldDevices;
use App\Services\Field\FieldMonitor;
use App\Services\Field\FieldNotes;
use App\Services\Field\FieldPhotos;
use App\Services\Field\FieldRecordPdf;
use App\Services\Field\FieldRows;
use App\Services\Field\FieldSync;
use App\Services\Field\FieldVisits;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The field record of a visit. Changes go the same way as those of a phone; who may make them is said by the services. */
class FieldVisitController extends ResearchController
{
    public function __construct(ActivityLogger $activity, private readonly FieldRows $rows, private readonly FieldSync $sync, private readonly FieldVisits $visits)
    {
        parent::__construct($activity);
    }

    /** GET visits/{visit}/offline-package?device= */
    public function package(Request $request, SamplingVisit $visit, FieldDevices $devices): JsonResponse
    {
        $device = $devices->of($request, $request->validate(['device' => ['required', 'uuid']])['device']);
        $package = $this->rows->package($request, $visit->load(['plan.project', 'team']));
        $devices->prepared($device, $visit);

        return ApiResponse::success([...$package, 'device_id' => $device->id]);
    }

    /** GET visits/{visit}/field-record */
    public function show(Request $request, SamplingVisit $visit): JsonResponse
    {
        $visit->load(['plan.project', 'team']);
        $monitors = RecordPolicy::monitors($this->access(), $visit->projectId());

        return ApiResponse::success([
            ...$this->rows->record($request, $visit), 'monitors' => $monitors, 'can_export' => $this->isFieldTeam($visit),
            'phones' => $monitors ? FieldMonitor::phones($visit->fieldSessions()->with(['user:id,name', 'device'])->get()) : [],
            'held' => $monitors ? FieldSyncRecord::query()->with('user:id,name')->where('sampling_visit_id', $visit->id)->where('status', 'held')->orderBy('id')->limit(500)->get()->map(fn (FieldSyncRecord $r) => [
                'id' => $r->id, 'kind' => $r->kind->value, 'user' => $r->user->only(['id', 'name']), 'code' => $r->code, 'message' => $r->message, 'values' => array_diff_key($r->payload ?? [], ['image' => 0, 'sha256' => 0, 'fingerprint' => 0]),
                'recorded_at' => $r->recorded_at->toIso8601String(), 'received_at' => $r->created_at->toIso8601String(),
            ])->all() : [],
        ]);
    }

    /** POST visits/{visit}/start, /pause and /resume */
    public function run(Request $request, SamplingVisit $visit): JsonResponse
    {
        $action = Str::afterLast($request->route()->getName(), '.');
        $this->save($request, $visit, FieldRecordKind::Visit, ['action' => $action, 'at' => now()->toIso8601String()]);

        return $this->answer($request, $visit, 'Visit saved.');
    }

    public function finish(Request $request, SamplingVisit $visit): JsonResponse
    {
        $this->save($request, $visit, FieldRecordKind::Finish, [...$request->only('reasons'), 'at' => now()->toIso8601String()]);

        return $this->answer($request, $visit, 'Visit finished.');
    }

    public function reopen(Request $request, SamplingVisit $visit): JsonResponse
    {
        $reason = $request->validate(['reason' => ['required', 'string', 'max:500']], ['reason.required' => 'Say why the visit is reopened.'])['reason'];
        $this->visits->reopen($request->user(), $visit, $reason);

        return $this->answer($request, $visit, 'Visit reopened.');
    }

    /** PUT visits/{visit}/sites/{site}/status {status, reason?} */
    public function progress(Request $request, SamplingVisit $visit, int $site): JsonResponse
    {
        $this->save($request, $visit, FieldRecordKind::SiteProgress, [...$request->only(['status', 'reason']), 'site' => "#{$site}"]);

        return $this->answer($request, $visit, 'Site saved.');
    }

    /** POST visits/{visit}/sites/{site}/decision {approve, reason?, replace_with?} */
    public function decideSite(Request $request, SamplingVisit $visit, int $site): JsonResponse
    {
        $values = $request->validate(['approve' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:500'], 'replace_with' => ['nullable', 'integer']]);
        $this->visits->decideSite($request->user(), $visit, SamplingSite::query()->where('proposed_in_visit_id', $visit->id)->findOrFail($site), (bool) $values['approve'], $values['reason'] ?? null, isset($values['replace_with']) ? (int) $values['replace_with'] : null);

        return $this->answer($request, $visit, $values['approve'] ? 'Site approved.' : 'Site not approved.');
    }

    public function notes(Request $request, SamplingVisit $visit): JsonResponse
    {
        return ApiResponse::success($this->rows->record($request, $visit)['notes']);
    }

    /** POST visits/{visit}/notes {uuid, kind, body, choices, mark, parent, site, sample, version}, also to change one */
    public function saveNote(Request $request, SamplingVisit $visit): JsonResponse
    {
        $uuid = strtolower($request->validate(['uuid' => ['required', 'uuid']])['uuid']);
        $this->save($request, $visit, FieldRecordKind::Note, $request->except(['uuid']), $uuid);

        return ApiResponse::success($this->rows->notes($visit)->firstWhere('uuid', $uuid), 'Note saved.');
    }

    /** PUT visits/{visit}/notes/{note}/closed {closed} */
    public function closeNote(Request $request, SamplingVisit $visit, int $note, FieldNotes $notes): JsonResponse
    {
        $note = $notes->close($request->user(), $visit, FieldNote::query()->where('sampling_visit_id', $visit->id)->findOrFail($note), (bool) $request->validate(['closed' => ['required', 'boolean']])['closed']);

        return ApiResponse::success($this->rows->notes($visit)->firstWhere('id', $note->id), 'Problem saved.');
    }

    public function signatures(SamplingVisit $visit): JsonResponse
    {
        return ApiResponse::success($this->rows->signatures($visit));
    }

    /** POST visits/{visit}/signatures {uuid, role, printed_name, method, image, fingerprint, consent, signed_at} */
    public function sign(Request $request, SamplingVisit $visit): JsonResponse
    {
        $this->save($request, $visit, FieldRecordKind::Signature, $request->except(['uuid']), strtolower($request->validate(['uuid' => ['required', 'uuid']])['uuid']));

        return ApiResponse::created($this->rows->signatures($visit), 'Field record signed.');
    }

    /** The picture of a signature: not for viewers, and not for the laboratory. */
    public function signatureImage(SamplingVisit $visit, int $signature): StreamedResponse
    {
        $this->requireFieldTeam($visit);
        $image = FieldSignature::query()->where('sampling_visit_id', $visit->id)->whereNotNull('image_path')->findOrFail($signature)->image_path;

        $picture = TenantFiles::picture($image);
        $picture->headers->set('Cache-Control', 'no-store, private');

        return $picture;
    }

    /** GET visits/{visit}/validation: worked out now. */
    public function validation(SamplingVisit $visit, FieldChecks $checks): JsonResponse
    {
        $this->requireFieldTeam($visit);
        $rows = $checks->of($visit);

        return ApiResponse::success(['problems' => $rows, 'open' => count(FieldChecks::blocking($rows))]);
    }

    /** GET visits/{visit}/photos/{photo}/image?size=thumb */
    public function photo(Request $request, SamplingVisit $visit, int $photo): StreamedResponse
    {
        $photo = $visit->fieldPhotos()->findOrFail($photo);
        ! $this->rows->isLimited($this->access(), $visit->projectId()) || ($photo->attachable_type === 'sample' && Sample::query()->visibleTo($request->user())->whereKey($photo->attachable_id)->exists()) || abort(404);

        return TenantFiles::picture($request->query('size') === 'thumb' ? $photo->thumbnail_path : $photo->file_path);
    }

    public function removePhoto(Request $request, SamplingVisit $visit, int $photo, FieldPhotos $photos): JsonResponse
    {
        $photos->remove($request->user(), $visit->load('plan.project'), $visit->fieldPhotos()->findOrFail($photo));

        return ApiResponse::success(message: 'Photo removed.');
    }

    public function makePdf(Request $request, SamplingVisit $visit, FieldRecordPdf $pdf): JsonResponse
    {
        $this->requireFieldTeam($visit);
        $pdf->start($request->user(), $visit->load('plan'));

        return ApiResponse::success(['status' => $visit->refresh()->record_pdf_status], 'The PDF is being made.', 202);
    }

    public function pdf(SamplingVisit $visit): StreamedResponse
    {
        $this->requireFieldTeam($visit);
        $visit->record_pdf_status === 'completed' || throw new ApiException('There is no PDF of this visit yet.', 404);

        return TenantFiles::download($visit->record_pdf_path, "field-record-{$visit->start_date->toDateString()}-{$visit->id}.pdf");
    }

    /** GET projects/{project}/field-monitor */
    public function monitor(Project $project, FieldMonitor $monitor): JsonResponse
    {
        return ApiResponse::success($monitor->of($project));
    }

    /** POST projects/{project}/held-records {ids, accept, reason?} */
    public function decideHeld(Request $request, Project $project, FieldPhotos $photos): JsonResponse
    {
        $values = $request->validate(['ids' => ['required', 'array', 'list', 'max:500'], 'ids.*' => ['integer', 'distinct'], 'accept' => ['required', 'boolean'], 'reason' => ['nullable', 'string', 'max:500']]);

        return ApiResponse::success($this->sync->decide($request->user(), $project, $values['ids'], (bool) $values['accept'], $values['reason'] ?? null, $photos), 'Decision saved.');
    }

    private function requireFieldTeam(SamplingVisit $visit): void
    {
        $this->isFieldTeam($visit) || throw ApiException::forbidden('Your role in this project does not allow this.');
    }

    private function isFieldTeam(SamplingVisit $visit): bool
    {
        $access = $this->access();

        return $access->seesInternal($visit->projectId()) && ! $this->rows->isLimited($access, $visit->projectId());
    }

    /** @param  array<string, mixed>  $values */
    private function save(Request $request, SamplingVisit $visit, FieldRecordKind $kind, array $values, ?string $uuid = null): void
    {
        $this->sync->together(fn () => $this->sync->apply($request->user(), $visit->load(['plan.project', 'team']), $kind, ['uuid' => $uuid ?? (string) Str::uuid(), 'recorded_at' => now()->toIso8601String(), 'values' => $values]));
    }

    private function answer(Request $request, SamplingVisit $visit, string $message): JsonResponse
    {
        $this->access(fresh: true);

        return ApiResponse::success($this->rows->record($request, SamplingVisit::query()->findOrFail($visit->id)), $message);
    }
}
