<?php

namespace App\Services\Access;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Notifications\Auth\EmailChangedNotification;
use App\Notifications\Auth\VerifyNewEmailNotification;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Throwable;

/**
 * The parts of the own profile that need more than saving a field: photo and
 * email address.
 */
class ProfileService
{
    /** Private disk: photos are only served through the API, after a permission check. */
    public const DISK = 'local';

    private const FOLDER = 'profile-photos';

    private const INVALID_LINK = 'This confirmation link is not valid any more. Please request the email change again.';

    public function __construct(private readonly ActivityLogger $activity) {}

    public function storePhoto(User $user, UploadedFile $photo): User
    {
        // store() makes up a random name and takes the extension from the content.
        $path = $photo->store(self::FOLDER, self::DISK);

        if ($path === false) {
            throw new ApiException('The photo could not be saved. Please try again.', 500);
        }

        $this->replacePhoto($user, $path);

        return $user;
    }

    public function deletePhoto(User $user): User
    {
        $this->replacePhoto($user, null);

        return $user;
    }

    /** Sends a link to the new address. The current one stays in use until it is confirmed. */
    public function requestEmailChange(User $user, string $email): User
    {
        $user->forceFill(['pending_email' => $email])->save();

        try {
            Notification::route('mail', $email)->notify(new VerifyNewEmailNotification($user));
        } catch (Throwable $e) {
            report($e);

            throw new ApiException('The confirmation email could not be sent right now. Please try again in a few minutes.', 503);
        }

        return $user;
    }

    public function cancelEmailChange(User $user): User
    {
        $user->forceFill(['pending_email' => null])->save();

        return $user;
    }

    /** Public: the signed link itself is the proof, like the registration link. */
    public function confirmEmailChange(Request $request, string $id, string $hash): User
    {
        if (! URL::hasCorrectSignature($request, absolute: false) || ! URL::signatureHasNotExpired($request)) {
            throw ApiException::forbidden(self::INVALID_LINK);
        }

        [$user, $oldEmail] = DB::transaction(function () use ($id, $hash) {
            $user = User::query()->lockForUpdate()->find($id);

            if ($user?->pending_email === null || $user->isBlocked() || ! hash_equals(sha1($user->pending_email), $hash)) {
                throw ApiException::forbidden(self::INVALID_LINK);
            }

            if (User::withTrashed()->where('email', $user->pending_email)->exists()) {
                throw ApiException::conflict('Another account already uses this email address.');
            }

            $old = $user->email;
            $new = $user->pending_email;
            $user->forceFill(['email' => $new, 'pending_email' => null]);
            $user->markEmailAsVerified();

            DB::table(config('auth.passwords.users.table'))->where('email', $old)->delete();
            $this->activity->log(
                'users', 'email_changed', "{$user->name} changed their email address",
                $user, ['email' => $old], ['email' => $new], actor: $user,
            );

            return [$user, $old];
        });

        try {
            Notification::route('mail', $oldEmail)->notify(new EmailChangedNotification($user->name));
        } catch (Throwable $e) {
            report($e);
        }

        return $user;
    }

    private function replacePhoto(User $user, ?string $path): void
    {
        $old = $user->profile_photo_path;
        $user->forceFill(['profile_photo_path' => $path])->save();

        if ($old !== null && preg_match('#^'.self::FOLDER.'/[A-Za-z0-9]+\.[a-z]+$#', $old) === 1) {
            Storage::disk(self::DISK)->delete($old);
        }
    }
}
