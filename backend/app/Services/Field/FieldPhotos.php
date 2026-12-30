<?php

namespace App\Services\Field;

use App\Enums\FieldPhotoCategory;
use App\Enums\FieldRecordKind;
use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\FieldDevice;
use App\Models\FieldSession;
use App\Models\FieldSyncRecord;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SamplingSite;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Samples\SamplePhotos;
use App\Services\Sites\SitePhotos;
use App\Support\Field\FieldText;
use App\Support\Field\SyncRules;
use App\Support\Sites\Coordinate;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Photos of the field. They arrive in pieces, so that an upload goes on where it stopped,
 * and become photos of the visit, a site or a sample by the same way as everywhere else.
 */
class FieldPhotos
{
    /** Of one visit itself, besides those of its sites and samples. */
    public const MAX = 50;

    public const MAX_PIECE = 1_048_576;

    public function __construct(private readonly FieldSync $sync, private readonly SitePhotos $sites, private readonly SamplePhotos $samples, private readonly ProjectHistory $history, private readonly FieldLive $live, private readonly OrganizationSettingsService $settings) {}

    /** Asks how much of the photo is here; the first time there is nothing yet. @param  array<string, mixed>  $item  @return array<string, mixed> */
    public function start(User $user, FieldDevice $device, array $item): array
    {
        $v = SyncRules::check(FieldRecordKind::Photo, $item['values']);
        $v['size'] <= PhotoFile::MAX_KB * 1024 || throw ValidationException::withMessages(['size' => ['A photo can be 10 MB at most.']]);
        $row = FieldSyncRecord::query()->where('user_id', $user->id)->where('request_key', $item['key'])->first();
        if ($row === null) {
            $visit = SamplingVisit::query()->with(['plan', 'team'])->find($item['visit_id']);
            // Who has no right to it, and never had the visit on the phone, gets the answer at once, without sending the photo.
            if ($visit === null || (! Gate::forUser($user)->inspect('collect', $visit)->allowed() && FieldSession::query()->where('sampling_visit_id', $visit->id)->where('user_id', $user->id)->doesntExist())) {
                return $this->sync->take($user, $device, $item, fn () => throw ApiException::conflict('Send the photo first.'));
            }
            // Two tabs can ask at the same moment.
            $row = FieldSyncRecord::query()->createOrFirst(['user_id' => $user->id, 'request_key' => $item['key']], ['project_id' => $visit->projectId(), 'sampling_visit_id' => $visit->id, 'field_device_id' => $device->id, 'uuid' => $item['uuid'], 'kind' => FieldRecordKind::Photo, 'status' => 'uploading', 'payload' => $v, 'recorded_at' => $item['recorded_at']]);
        }
        $row->uuid === $item['uuid'] && $row->kind === FieldRecordKind::Photo || throw ApiException::conflict('This key was used for something else.');
        if (! in_array($row->status, ['uploading', 'attention'], true)) {
            return $this->sync->answers($user, [$row->request_key])[0];
        }
        // What is written about the photo may have been corrected since.
        $row->payload == $v || $row->update(['payload' => $v]);

        return $this->state($user, $device, $row, $item);
    }

    /** The next piece. @param  array<string, mixed>  $item  @return array<string, mixed> */
    public function append(User $user, FieldDevice $device, string $key, int $offset, string $piece): array
    {
        $row = DB::transaction(function () use ($user, $key, $offset, $piece) {
            $row = FieldSyncRecord::query()->where('user_id', $user->id)->where('request_key', $key)->whereIn('status', ['uploading', 'attention'])->lockForUpdate()->first() ?? throw new ApiException('There is no upload with this key.', 404);
            $row->file_path ??= TenantFiles::put('', 'field-uploads', 'part');
            $path = TenantFiles::path($row->file_path);
            clearstatcache(true, $path);
            $there = (int) filesize($path);
            // An answer that got lost: the phone goes on from what is here.
            if ($there !== $offset) {
                return $row;
            }
            $piece !== '' && strlen($piece) <= self::MAX_PIECE && $there + strlen($piece) <= $row->payload['size'] || throw ApiException::unprocessable('This piece does not fit to the photo.');
            file_put_contents($path, $piece, FILE_APPEND) === strlen($piece) || throw new ApiException('The photo could not be saved. Please try again.', 500);
            $row->save();

            return $row;
        });

        return $this->state($user, $device, $row, ['key' => $row->request_key, 'uuid' => $row->uuid, 'kind' => 'photo', 'visit_id' => $row->sampling_visit_id, 'recorded_at' => $row->recorded_at->toIso8601String(), 'values' => $row->payload]);
    }

    /** @param  array<string, mixed>  $item  @return array<string, mixed> */
    private function state(User $user, FieldDevice $device, FieldSyncRecord $row, array $item): array
    {
        $path = $row->file_path === null ? null : TenantFiles::path($row->file_path);
        $path === null || clearstatcache(true, $path);
        $there = $path === null ? 0 : (int) filesize($path);
        if ($there < $row->payload['size']) {
            return ['key' => $row->request_key, 'uuid' => $row->uuid, 'kind' => 'photo', 'status' => 'uploading', 'received' => $there];
        }
        if (! hash_equals($row->payload['sha256'], hash_file('sha256', $path))) {
            TenantFiles::delete($row->file_path);
            $row->update(['file_path' => null]);

            return ['key' => $row->request_key, 'uuid' => $row->uuid, 'kind' => 'photo', 'status' => 'uploading', 'received' => 0];
        }
        // Drawing it again takes a moment, so before the project is locked.
        $photo = rescue(fn () => $this->read($row->payload, $row->file_path), fn (\Throwable $e) => $e, false);
        $answer = $this->sync->together(fn () => $this->sync->take($user, $device, $item, fn (SamplingVisit $visit) => $photo instanceof \Throwable ? throw $photo : $this->attach($user, $visit, $row->uuid, $row->payload, $row->file_path, $photo), $row->file_path));
        if ($answer['status'] === 'saved') {
            TenantFiles::delete($row->file_path);
            FieldSyncRecord::query()->whereKey($row->id)->update(['file_path' => null]);
        }

        return $answer;
    }

    private function read(array $v, string $path): PhotoFile
    {
        $upload = self::upload($v, $path);
        Validator::make(['photo' => $upload], ['photo' => PhotoFile::rules()], PhotoFile::messages())->validate();

        return PhotoFile::from($upload);
    }

    /** @param  array<string, mixed>  $v */
    private static function upload(array $v, string $path): UploadedFile
    {
        return new UploadedFile(TenantFiles::path($path), FieldText::clean($v['name'] ?? null) ?? 'photo.jpg', null, null, true);
    }

    /** @param  array<string, mixed>  $v  Checked with SyncRules  @return array{id: int} */
    public function attach(User $user, SamplingVisit $visit, string $uuid, array $v, string $path, ?PhotoFile $photo = null): array
    {
        $visit->requireUnlocked();
        $before = Attachment::query()->where('field_uuid', $uuid)->first();
        if ($before !== null) {
            $before->sampling_visit_id === $visit->id || throw ApiException::conflict('This photo belongs to another visit.');

            return ['id' => $before->id];
        }
        $photo ??= $this->read($v, $path);
        $at = isset($v['captured_at']) ? FieldVisits::atMost(Carbon::parse($v['captured_at'])) : null;
        // 0, 0 is what broken devices say.
        $hasPlace = isset($v['latitude'], $v['longitude']) && ((float) $v['latitude'] !== 0.0 || (float) $v['longitude'] !== 0.0);
        $caption = FieldText::clean($v['caption'] ?? null);
        $field = [
            'field_uuid' => $uuid, 'sampling_visit_id' => $visit->id, 'field_category' => FieldPhotoCategory::from($v['category']), 'photo_source' => $v['source'], 'captured_at' => $at,
            'latitude' => $hasPlace ? $v['latitude'] : null, 'longitude' => $hasPlace ? $v['longitude'] : null, 'gps_accuracy' => $hasPlace ? $v['gps_accuracy'] ?? null : null, 'original_sha256' => $v['sha256'],
            'taken_on' => $at?->copy()->setTimezone($this->settings->all(TenantContext::current()->organization())['timezone'])->toDateString() ?? $photo->takenOn,
        ];
        $upload = self::upload($v, $path);
        if (isset($v['sample'])) {
            $file = $this->samples->add($user, $this->sync->find(Sample::class, $v['sample'], $visit), $upload, $caption, $field, $photo);
        } elseif (isset($v['site'])) {
            $site = $this->sync->find(SamplingSite::class, $v['site'], $visit);
            $file = $this->sites->add($user, $site, $upload, ['caption' => $caption], [...$field, ...($hasPlace ? ['distance_m' => (int) round(Coordinate::metres((float) $v['latitude'], (float) $v['longitude'], $site->latitude, $site->longitude))] : [])], $photo);
        } else {
            $file = $this->ofVisit($user, $visit, $upload, $caption, $field, $photo);
        }
        $this->live->note($visit, 'photo');

        return ['id' => $file->id];
    }

    /** @param  array<string, mixed>  $field */
    private function ofVisit(User $user, SamplingVisit $visit, UploadedFile $upload, ?string $caption, array $field, PhotoFile $photo): Attachment
    {
        $path = TenantFiles::put($photo->image, 'visit-photos', $photo->extension);
        $thumbnail = TenantFiles::put($photo->thumbnail, 'visit-photos', 'jpg');
        try {
            return ProjectTransaction::run($user, $visit->plan->project, 'collect', function (Project $project, SamplingVisit $visit) use ($user, $upload, $caption, $field, $photo, $path, $thumbnail) {
                $visit->photos()->count() < self::MAX || throw ApiException::conflict('A visit can have '.self::MAX.' photos of its own.');
                $file = Attachment::query()->create([
                    'user_id' => $user->id, 'project_id' => $project->id, 'attachable_type' => $visit->getMorphClass(), 'attachable_id' => $visit->id,
                    'file_name' => basename($path), 'original_name' => mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 0, 200).'.'.$photo->extension,
                    'file_path' => $path, 'thumbnail_path' => $thumbnail, 'mime_type' => $photo->mime, 'file_size' => strlen($photo->image), 'file_category' => 'image', 'description' => $caption, ...$field,
                ]);
                $this->history->add($visit->plan, 'field_photo_added', "Added a photo to the visit of {$visit->start_date->toDateString()}");

                return $file;
            }, $visit);
        } catch (\Throwable $e) {
            TenantFiles::delete($path);
            TenantFiles::delete($thumbnail);
            throw $e;
        }
    }

    /** Whoever took it, and the managers, until the visit is signed. */
    public function remove(User $user, SamplingVisit $visit, Attachment $photo): void
    {
        $record = $photo->attachable()->first();
        match (true) {
            $record instanceof Sample => $this->samples->remove($user, $record, $photo),
            $record instanceof SamplingSite => $this->sites->remove($user, $record, $photo),
            default => ProjectTransaction::run($user, $visit->plan->project, $photo->user_id === $user->id ? 'collect' : 'manageField', function (Project $project, SamplingVisit $visit) use ($photo) {
                $visit->requireUnlocked();
                $visit->photos()->findOrFail($photo->id)->delete();
                $this->history->add($visit->plan, 'field_photo_removed', "Removed a photo from the visit of {$visit->start_date->toDateString()}");
                DB::afterCommit(fn () => array_map(TenantFiles::delete(...), [$photo->file_path, $photo->thumbnail_path]));
            }, $visit),
        };
        $this->live->note($visit, 'photo');
    }
}
