<?php

namespace App\Services\Sites;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\Project;
use App\Models\SamplingSite;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sites\Coordinate;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/** Photos of a site: attachments that were cleaned (PhotoFile) and have a thumbnail. One of them is the cover. */
class SitePhotos
{
    public const MAX = 20;

    /** From this distance on the person is told that the photo was taken somewhere else. */
    public const FAR_M = 500;

    public function __construct(private readonly ProjectHistory $history) {}

    /** @param  array<string, mixed>  $values  caption, direction, taken_on  @param  array<string, mixed>  $field  More columns of a photo from the field */
    public function add(User $actor, SamplingSite $site, UploadedFile $upload, array $values, array $field = [], ?PhotoFile $photo = null): Attachment
    {
        $photo ??= PhotoFile::from($upload); // before the lock: this takes a moment
        $path = TenantFiles::put($photo->image, 'site-photos', $photo->extension);
        $thumbnail = TenantFiles::put($photo->thumbnail, 'site-photos', 'jpg');

        try {
            return ProjectTransaction::run($actor, $site->project, 'update', function (Project $project, SamplingSite $site) use ($actor, $upload, $values, $photo, $path, $thumbnail, $field) {
                SiteService::requireNotArchived($site);
                $count = $site->photos()->count();
                $count < self::MAX || throw ApiException::conflict('A site can have '.self::MAX.' photos. Remove one first.');

                $file = Attachment::query()->create([
                    'user_id' => $actor->getKey(), 'project_id' => $project->getKey(), 'attachable_type' => $site->getMorphClass(), 'attachable_id' => $site->getKey(),
                    'file_name' => basename($path), 'original_name' => mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 0, 200).'.'.$photo->extension,
                    'file_path' => $path, 'thumbnail_path' => $thumbnail, 'mime_type' => $photo->mime, 'file_size' => strlen($photo->image), 'file_category' => 'image',
                    'description' => $values['caption'] ?? null, 'direction' => $values['direction'] ?? null, 'taken_on' => $values['taken_on'] ?? $photo->takenOn,
                    'is_cover' => $count === 0 || $site->cover()->doesntExist(),
                    'distance_m' => $photo->place === null ? null : min(4_000_000_000, (int) round(Coordinate::metres($photo->place[0], $photo->place[1], $site->latitude, $site->longitude))),
                    ...$field,
                ]);
                $this->history->add($site, 'site_photo_added', "Added a photo to {$site->site_code}", null, $this->readable($file));

                return $file;
            }, $site);
        } catch (\Throwable $e) {
            TenantFiles::delete($path);
            TenantFiles::delete($thumbnail);
            throw $e;
        }
    }

    /** @param  array<string, mixed>  $values  caption, direction, taken_on, is_cover: true */
    public function change(User $actor, SamplingSite $site, Attachment $photo, array $values): Attachment
    {
        return ProjectTransaction::run($actor, $site->project, 'update', function (Project $project, SamplingSite $site) use ($photo, $values) {
            SiteService::requireNotArchived($site);
            $photo = $site->photos()->with('visit')->findOrFail($photo->getKey());
            $photo->visit?->requireUnlocked();
            $before = $this->readable($photo);
            array_key_exists('caption', $values) && $photo->description = $values['caption'];
            $photo->fill(array_intersect_key($values, ['direction' => 0, 'taken_on' => 0]));
            $newCover = ($values['is_cover'] ?? false) && ! $photo->is_cover;
            if ($newCover) {
                $site->photos()->where('is_cover', true)->get()->each->update(['is_cover' => false]);
                $photo->is_cover = true;
            }
            if ($photo->isDirty()) {
                $photo->save();
                $after = $this->readable($photo);
                $this->history->add($site, 'site_photo_changed', $newCover ? "Chose the cover photo of {$site->site_code}" : "Changed a photo of {$site->site_code}", array_diff_assoc($before, $after), array_diff_assoc($after, $before));
            }

            return $photo;
        }, $site);
    }

    /** Whoever uploaded it, and people who may remove things from the site. The next photo becomes the cover. */
    public function remove(User $actor, SamplingSite $site, Attachment $photo): void
    {
        ProjectTransaction::run($actor, $site->project, $photo->user_id === $actor->getKey() ? 'update' : 'delete', function (Project $project, SamplingSite $site) use ($photo) {
            SiteService::requireNotArchived($site);
            $photo = $site->photos()->with('visit')->findOrFail($photo->getKey());
            $photo->visit?->requireUnlocked();
            $photo->delete();
            $photo->is_cover && $site->photos()->first()?->update(['is_cover' => true]);
            $this->history->add($site, 'site_photo_removed', "Removed a photo of {$site->site_code}", $this->readable($photo));
            DB::afterCommit(fn () => array_map(TenantFiles::delete(...), [$photo->file_path, $photo->thumbnail_path]));
        }, $site);
    }

    /** @return array<string, string> */
    private function readable(Attachment $photo): array
    {
        return array_filter(['caption' => $photo->description, 'direction' => $photo->direction?->value, 'taken_on' => $photo->taken_on?->toDateString()]);
    }
}
