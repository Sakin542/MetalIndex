<?php

namespace App\Services\Custody;

use App\Exceptions\ApiException;
use App\Models\Attachment;
use App\Models\SampleTransfer;
use App\Models\User;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;

/** Photos of a transfer: the packed box, or what was broken on arrival. */
class TransferPhotos
{
    public const MAX = 10;

    public function __construct(private readonly Transfers $transfers) {}

    public function add(User $actor, SampleTransfer $transfer, UploadedFile $upload, ?string $caption, string $key): void
    {
        $photo = PhotoFile::from($upload); // before the lock: this takes a moment
        $path = TenantFiles::put($photo->image, 'custody-photos', $photo->extension);
        $thumbnail = TenantFiles::put($photo->thumbnail, 'custody-photos', 'jpg');
        $saved = false;
        try {
            $this->transfers->act($actor, $transfer, $key, function (SampleTransfer $t) use ($actor, $upload, $caption, $photo, $path, $thumbnail, &$saved) {
                $access = CustodyAccess::for($actor);
                $t->completed_at === null || throw new ApiException("The transfer {$t->number} is finished.", 409, errorCode: 'transfer_state');
                ($t->transferred_by === $actor->id && $access->sends($t->project_id, $t->from_laboratory_id)) || $access->manages($t->project_id) || ($t->isMoving() && $access->receives($t)) || CustodyAccess::refuse('Only the sender and the receiver can add photos.');
                Attachment::query()->where('attachable_type', $t->getMorphClass())->where('attachable_id', $t->id)->count() < self::MAX || throw ApiException::conflict('A transfer can have '.self::MAX.' photos.');
                Attachment::query()->create([
                    'user_id' => $actor->id, 'project_id' => $t->project_id, 'attachable_type' => $t->getMorphClass(), 'attachable_id' => $t->id, 'file_name' => basename($path),
                    'original_name' => mb_substr(pathinfo($upload->getClientOriginalName(), PATHINFO_FILENAME), 0, 200).'.'.$photo->extension,
                    'file_path' => $path, 'thumbnail_path' => $thumbnail, 'mime_type' => $photo->mime, 'file_size' => strlen($photo->image), 'file_category' => 'image', 'description' => $caption, 'taken_on' => $photo->takenOn,
                ]);
                $this->transfers->note($t, 'transfer_photo_added', "Added a photo to the transfer {$t->number}");
                $saved = true;
            });
        } catch (\Throwable $e) {
            $saved = false;
            throw $e;
        } finally {
            $saved || array_map(TenantFiles::delete(...), [$path, $thumbnail]);
        }
    }
}
