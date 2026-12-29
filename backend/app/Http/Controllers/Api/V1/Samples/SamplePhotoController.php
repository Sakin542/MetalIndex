<?php

namespace App\Http\Controllers\Api\V1\Samples;

use App\Http\Controllers\Controller;
use App\Http\Responses\ApiResponse;
use App\Models\Attachment;
use App\Models\Sample;
use App\Policies\RecordPolicy;
use App\Services\Samples\SamplePhotos;
use App\Support\Projects\ProjectAccess;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Photos of a sample. A {photo} is looked up among those of the {sample}. */
class SamplePhotoController extends Controller
{
    public function __construct(private readonly SamplePhotos $photos) {}

    public function index(Request $request, Sample $sample): JsonResponse
    {
        ['update' => $update, 'delete' => $delete] = app(RecordPolicy::class)->abilities(ProjectAccess::ofRequest($request), $sample);

        return ApiResponse::success($sample->photos()->with('user:id,name')->get()->map(fn (Attachment $p) => [
            ...$this->row($p), 'can_delete' => $delete || ($update && $p->user_id === $request->user()->getKey()),
        ])->all(), meta: ['max' => SamplePhotos::MAX, 'max_kb' => PhotoFile::MAX_KB]);
    }

    public function store(Request $request, Sample $sample): JsonResponse
    {
        $values = $request->validate(['photo' => PhotoFile::rules(), 'caption' => ['nullable', 'string', 'max:255']], PhotoFile::messages());

        return ApiResponse::created($this->row($this->photos->add($request->user(), $sample, $request->file('photo'), $values['caption'] ?? null)->load('user:id,name')), 'Photo added.');
    }

    public function destroy(Request $request, Sample $sample, Attachment $photo): JsonResponse
    {
        $this->photos->remove($request->user(), $sample, $photo);

        return ApiResponse::success(message: 'Photo removed.');
    }

    /** GET .../image?size=thumb, or ?download=1 */
    public function image(Request $request, Sample $sample, Attachment $photo): StreamedResponse
    {
        return match (true) {
            $request->query('size') === 'thumb' => TenantFiles::picture($photo->thumbnail_path),
            $request->boolean('download') => TenantFiles::download($photo->file_path, $photo->original_name),
            default => TenantFiles::picture($photo->file_path),
        };
    }

    /** @return array<string, mixed> */
    private function row(Attachment $photo): array
    {
        return [
            'id' => $photo->id, 'caption' => $photo->description, 'name' => $photo->original_name, 'size' => $photo->file_size, 'taken_on' => $photo->taken_on?->toDateString(),
            'uploaded_by' => $photo->user?->name, 'created_at' => $photo->created_at?->toIso8601String(),
        ];
    }
}
