<?php

namespace App\Http\Controllers\Api\V1\Site;

use App\Enums\PhotoDirection;
use App\Http\Controllers\Controller;
use App\Http\Resources\Site\SitePhotoResource;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\SamplingSite;
use App\Services\Sites\SitePhotos;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photos of a sampling site. A {photo} is looked up among those of the {site}. */
class SitePhotoController extends Controller
{
    public function __construct(private readonly SitePhotos $photos) {}

    public function index(SamplingSite $site): JsonResponse
    {
        return ApiResponse::success(SitePhotoResource::collection($site->photos()->with('user:id,name')->get())->resolve(), meta: ['max' => SitePhotos::MAX, 'max_kb' => PhotoFile::MAX_KB]);
    }

    public function store(Request $request, SamplingSite $site): JsonResponse
    {
        $values = $request->validate(['photo' => PhotoFile::rules(), ...$this->rules()], PhotoFile::messages());
        $photo = $this->photos->add($request->user(), $site, $request->file('photo'), $values);

        return ApiResponse::created(new SitePhotoResource($photo->load('user:id,name')), 'Photo added.');
    }

    public function update(Request $request, SamplingSite $site, Attachment $photo): JsonResponse
    {
        $values = $request->validate([...$this->rules(), 'is_cover' => ['sometimes', 'accepted']]);

        return ApiResponse::success(new SitePhotoResource($this->photos->change($request->user(), $site, $photo, $values)->load('user:id,name')), 'Photo saved.');
    }

    public function destroy(Request $request, SamplingSite $site, Attachment $photo): JsonResponse
    {
        $this->photos->remove($request->user(), $site, $photo);

        return ApiResponse::success(message: 'Photo removed.');
    }

    /** GET .../image?size=thumb, or ?download=1. The file has no hidden place or device in it. */
    public function image(Request $request, SamplingSite $site, Attachment $photo): StreamedResponse
    {
        return match (true) {
            $request->query('size') === 'thumb' => TenantFiles::picture($photo->thumbnail_path),
            $request->boolean('download') => TenantFiles::download($photo->file_path, $photo->original_name),
            default => TenantFiles::picture($photo->file_path),
        };
    }

    /** @return array<string, list<mixed>> */
    private function rules(): array
    {
        return [
            'caption' => ['sometimes', 'nullable', 'string', 'max:255'], 'direction' => ['sometimes', 'nullable', Rule::enum(PhotoDirection::class)],
            'taken_on' => ['sometimes', 'nullable', 'date_format:Y-m-d', 'before_or_equal:tomorrow'],
        ];
    }
}
