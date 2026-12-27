<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\ApiException;
use App\Http\Controllers\Api\V1\Research\ResearchController;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\Organization;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\User;
use App\Policies\RecordPolicy;
use App\Services\Sites\SiteService;
use App\Support\Organizations\OrganizationAccess;
use App\Support\Projects\ProjectAccess;
use App\Support\Research\ResearchModules;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads of private files. A browser cannot send the organization header when it opens
 * a link, so the link itself says who opens what in which organization, and is signed.
 */
class AttachmentController extends ResearchController
{
    /** GET /attachments?type=sample&id=1: the files of a record this person can see. */
    public function index(Request $request): JsonResponse
    {
        [$record] = $this->target($request);
        $files = Attachment::query()->visibleTo($this->user())->where('attachable_type', $record->getMorphClass())->where('attachable_id', $record->getKey())
            ->whereNull('thumbnail_path') // photos of a site have their own list
            ->with('user:id,name')->latest('id')->get();

        return ApiResponse::success($files->map($this->presentFile(...))->all(), meta: ['can_upload' => $this->mayAttach($record)]);
    }

    /** POST /attachments {type, id, file} */
    public function store(Request $request): JsonResponse
    {
        [$record, $type] = $this->target($request);
        $record instanceof SamplingSite ? $this->requireOpenSite($record) : null;
        $this->mayAttach($record) || $this->access()->refuse($record->projectId());
        $values = $request->validate([
            'file' => ['required', File::types(['pdf', 'jpg', 'jpeg', 'png', 'webp', 'csv', 'txt', 'xlsx', 'docx'])->max(config('metalindex.uploads.max_kb'))],
            'description' => ['nullable', 'string', 'max:1000'],
        ]);
        $file = $request->file('file');
        if ($record instanceof SamplingSite && str_starts_with((string) $file->getMimeType(), 'image/')) {
            throw ValidationException::withMessages(['file' => ['Add pictures of a site to its photos. Place and device details are removed from them there.']]);
        }
        $path = TenantFiles::store($file, 'attachments');
        $attachment = Attachment::query()->create([
            'user_id' => $this->user()->getKey(), 'project_id' => $record->projectId(), 'file_name' => basename($path), 'original_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'file_path' => $path,
            'mime_type' => $file->getMimeType(), 'file_size' => $file->getSize(), 'file_category' => str_starts_with((string) $file->getMimeType(), 'image/') ? 'image' : 'document',
            'attachable_type' => $type, 'attachable_id' => $record->getKey(), 'description' => $values['description'] ?? null,
        ]);
        $this->log($record, 'file_added', new: ['file_size' => $attachment->file_size]);

        return ApiResponse::created($this->presentFile($attachment->load('user:id,name')), 'File uploaded.');
    }

    /** DELETE /attachments/{attachment}: who uploaded it, and managers of the project. */
    public function destroy(Attachment $attachment): JsonResponse
    {
        abort_if($attachment->isSitePhoto(), 404);
        if ($attachment->attachable_type === 'sampling_site') {
            $this->requireOpenSite($attachment->attachable()->firstOrFail());
        }
        $this->mayDelete($attachment) || $this->access()->refuse($attachment->projectId(), 'Only the person who uploaded this file or a manager can delete it.');
        $attachment->delete();
        TenantFiles::delete($attachment->file_path);
        $this->log($attachment, 'deleted');

        return ApiResponse::success(message: 'File deleted.');
    }

    private function requireOpenSite(SamplingSite $site): void
    {
        $stopped = $this->access()->stoppedAs($site->project_id);
        $stopped === null || throw ApiException::conflict(ProjectAccess::readOnly($stopped));
        SiteService::requireNotArchived($site);
    }

    /** @return array{Model, string} */
    private function target(Request $request): array
    {
        $types = [];
        foreach (ResearchModules::NAMES as $name) {
            $module = ResearchModules::get($name);
            $module->inProject() && $types[$module->key()] = $name;
        }
        $values = $request->validate(['type' => ['required', Rule::in(array_keys($types))], 'id' => ['required', 'integer']]);
        $record = $this->find($types[$values['type']], (int) $values['id']);
        $this->requireView(RecordPolicy::PERMISSIONS[$record::class][0]);

        return [$record, $values['type']];
    }

    /** Files belong to work in the project: whoever may add such a record may add files to it. */
    private function mayAttach(Model $record): bool
    {
        return $record instanceof Project
            ? $this->access()->worksIn($record->getKey())
            : app(RecordPolicy::class)->create($this->user(), $record)->allowed();
    }

    private function mayDelete(Attachment $file): bool
    {
        $access = $this->access();

        return $access->isOpen($file->projectId())
            && ($file->user_id === $this->user()->getKey() || ($file->projectId() !== null && $access->manages($file->projectId())));
    }

    private function presentFile(Attachment $file): array
    {
        return ['id' => $file->id, 'name' => $file->original_name, 'size' => $file->file_size, 'mime_type' => $file->mime_type, 'category' => $file->file_category->value, 'description' => $file->description,
            'uploaded_by' => $file->user?->name, 'created_at' => $file->created_at?->toIso8601String(), 'can' => ['delete' => $this->mayDelete($file)]];
    }

    /** GET /attachments/{attachment}/link: only for files of visible projects (route binding). */
    public function link(Request $request, Attachment $attachment): JsonResponse
    {
        $expires = now()->addMinutes(config('metalindex.organizations.file_link_minutes'));
        $url = URL::temporarySignedRoute('api.v1.attachments.download', $expires, [
            'organizationId' => $attachment->organization_id, 'userId' => $request->user()->getKey(), 'attachmentId' => $attachment->getKey(),
        ], absolute: false);

        // Below the API base URL, like photos and logos.
        return ApiResponse::success(['url' => Str::after($url, '/api/v1'), 'expires_at' => $expires->toIso8601String()], 'Link created');
    }

    /** The signature proves the link is ours; access may have ended since, so it is checked again. */
    public function download(int $organizationId, int $userId, int $attachmentId): StreamedResponse
    {
        $user = User::query()->find($userId);
        $organization = Organization::query()->find($organizationId);
        abort_unless($user?->isActive() && $organization !== null && OrganizationAccess::for($user, $organization)->mayEnter(), 404);

        return TenantContext::current()->run($organization, function () use ($user, $attachmentId) {
            $attachment = Attachment::query()->visibleTo($user)->findOrFail($attachmentId);

            return TenantFiles::download($attachment->file_path, $attachment->original_name);
        });
    }
}
