<?php

namespace App\Services\Samples;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\Sample;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Photos of a sample, cleaned like those of a site: the saved picture has no hidden place in it. */
class SamplePhotos
{
    public const MAX = 10;

    public function __construct(private readonly ProjectHistory $history, private readonly SampleLive $live) {}

    /** @param  array<string, mixed>  $field  More columns of a photo from the field, see FieldPhotos */
    public function add(User $actor, Sample $sample, UploadedFile $upload, ?string $caption, array $field = [], ?PhotoFile $photo = null): Attachment
    {
        $photo ??= PhotoFile::from($upload); // before the lock: this takes a moment
        $path = TenantFiles::put($photo->image, 'sample-photos', $photo->extension);
        $thumbnail = TenantFiles::put($photo->thumbnail, 'sample-photos', 'jpg');

        try {
            return ProjectTransaction::run($actor, $sample->project, 'update', function (Project $project, Sample $sample) use ($actor, $upload, $caption, $photo, $path, $thumbnail, $field) {
                $sample->photos()->count() < self::MAX || throw ApiException::conflict('A sample can have '.self::MAX.' photos. Remove one first.');
                $file = Attachment::query()->create([
                    'user_id' => $actor->getKey(), 'project_id' => $project->getKey(), 'attachable_type' => $sample->getMorphClass(), 'attachable_id' => $sample->getKey(),
                    'file_name' => basename($path), 'original_name' => mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 0, 200).'.'.$photo->extension,
                    'file_path' => $path, 'thumbnail_path' => $thumbnail, 'mime_type' => $photo->mime, 'file_size' => strlen($photo->image), 'file_category' => 'image',
                    'description' => $caption, 'taken_on' => $photo->takenOn, ...$field,
                ]);
                $this->said($sample, 'sample_photo_added', "Added a photo to {$sample->sample_code}", $caption);

                return $file;
            }, $sample);
        } catch (\Throwable $e) {
            TenantFiles::delete($path);
            TenantFiles::delete($thumbnail);
            throw $e;
        }
    }

    /** Whoever uploaded it, and the managers. */
    public function remove(User $actor, Sample $sample, Attachment $photo): void
    {
        ProjectTransaction::run($actor, $sample->project, $photo->user_id === $actor->getKey() ? 'update' : 'delete', function (Project $project, Sample $sample) use ($photo) {
            $photo = $sample->photos()->with('visit')->findOrFail($photo->getKey());
            $photo->visit?->requireUnlocked();
            $photo->delete();
            $this->said($sample, 'sample_photo_removed', "Removed a photo of {$sample->sample_code}", $photo->description);
            DB::afterCommit(fn () => array_map(TenantFiles::delete(...), [$photo->file_path, $photo->thumbnail_path]));
        }, $sample);
    }

    /** The version stays: a photo is no reason to refuse what somebody else is typing. */
    private function said(Sample $sample, string $action, string $text, ?string $caption): void
    {
        $this->history->add($sample, $action, $text, null, $caption === null ? null : ['caption' => $caption]);
        $this->live->note($sample, 'updated');
    }
}
