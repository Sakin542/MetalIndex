<?php

namespace App\Services\Field;

use App\Exceptions\ApiException;
use App\Http\Responses\ApiResponse;
use App\Models\FieldSignature;
use App\Models\Project;
use App\Models\SamplingVisit;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Field\FieldText;
use App\Support\Projects\ProjectAccess;
use App\Support\Tenancy\TenantContext;
use App\Support\Tenancy\TenantFiles;
use GdImage;
use Illuminate\Http\Exceptions\HttpResponseException;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * The field record signature. The phone sends the fingerprint of what the person saw; the
 * server writes the record itself, and only signs when both are the same. It is not a
 * certified electronic signature.
 */
class FieldSignatures
{
    private const MAX_PIXELS = 4_000_000;

    public function __construct(private readonly ProjectHistory $history, private readonly FieldLive $live, private readonly FieldVisits $visits, private readonly OrganizationSettingsService $settings) {}

    /** @param  array<string, mixed>  $v  Checked with SyncRules */
    public function sign(User $actor, SamplingVisit $visit, string $uuid, array $v, ?int $deviceId = null): FieldSignature
    {
        $picture = $v['method'] === 'drawn' ? self::picture((string) $v['image']) : null;
        $path = null;

        try {
            return ProjectTransaction::run($actor, $visit->plan->project, 'collect', function (Project $project, SamplingVisit $visit) use ($actor, $uuid, $v, $picture, $deviceId, &$path) {
                $before = FieldSignature::query()->where('uuid', $uuid)->first();
                if ($before !== null) {
                    $before->sampling_visit_id === $visit->id && $before->recorded_by === $actor->id || throw ApiException::conflict('This signature belongs to another record.');

                    return $before; // sent twice
                }
                $visit->finished_at !== null || throw new ApiException('Finish the visit before it is signed.', 409, errorCode: 'visit_not_ready');
                $this->requireRole($actor, $visit, $v['role']);
                $this->visits->requireReady($visit, $deviceId);
                $name = FieldText::clean($v['printed_name']) ?? throw ValidationException::withMessages(['printed_name' => ['Write the name of the person who signs.']]);
                $record = $this->record($visit);
                hash_equals(FieldText::fingerprint($record), $v['fingerprint']) || throw new HttpResponseException(ApiResponse::error('The record on the server is not the one that was signed. Send everything, look at the summary again and sign once more.', 409, code: 'record_differs', data: ['record' => $record]));

                $path = $picture === null ? null : TenantFiles::put($picture, 'field-signatures', 'png');
                $signature = FieldSignature::query()->create([
                    'project_id' => $project->id, 'sampling_visit_id' => $visit->id, 'uuid' => $uuid, 'revision' => $visit->field_revision, 'role' => $v['role'],
                    'user_id' => $v['role'] === 'witness' ? null : $actor->id, 'recorded_by' => $actor->id, 'printed_name' => $name, 'method' => $v['method'], 'image_path' => $path,
                    'signed_at' => FieldVisits::atMost(Carbon::parse($v['signed_at'])), 'fingerprint' => $v['fingerprint'], 'record' => $record,
                ]);
                if ($v['role'] === 'collector') {
                    $visit->forceFill(['locked_at' => now()])->save();
                }
                $this->history->add($visit->plan, 'field_record_signed', "Signed the field record of the visit of {$visit->start_date->toDateString()} as {$v['role']}".($v['role'] === 'witness' ? ' (not verified by login)' : ''), null, ['fingerprint' => $v['fingerprint'], 'revision' => $visit->field_revision]);
                $this->live->note($visit, 'signature');

                return $signature;
            }, $visit);
        } catch (\Throwable $e) {
            TenantFiles::delete($path);
            throw $e;
        }
    }

    public function record(SamplingVisit $visit): string
    {
        return FieldText::of($visit->fresh(['plan', 'team', 'siteProgress.site' => fn ($q) => $q->withTrashed(), 'samples.containers', 'samples.readings', 'samples.samplingSite' => fn ($q) => $q->withTrashed(), 'samples.original', 'fieldNotes', 'fieldPhotos']));
    }

    /** The collector first. Everybody signs with their own login; a witness has none. */
    private function requireRole(User $actor, SamplingVisit $visit, string $role): void
    {
        $signed = $visit->signatures()->where('status', 'valid')->get();
        if ($role === 'collector') {
            $visit->locked_at === null && ! $signed->contains('role', 'collector') || throw new ApiException('The field record is signed already.', 409, errorCode: 'field_record_signed');

            return;
        }
        $this->settings->all(TenantContext::current()->organization())['field_second_signature'] !== 'off' || throw ApiException::conflict('This organization does not use a second signature.');
        $signed->contains('role', 'collector') || throw ApiException::conflict('The collector signs first.');
        ! $signed->contains('role', $role) || throw ApiException::conflict("The {$role} signed already.");
        if ($role === 'leader') {
            $signed->firstWhere('role', 'collector')->user_id !== $actor->id || throw ApiException::conflict('The second signature is from another person than the collector.');
            $visit->team()->where('user_id', $actor->id)->where('is_leader', true)->exists() || ProjectAccess::for($actor)->manages($visit->projectId()) || throw ApiException::forbidden('Only the leader of the team or a Project Manager signs as leader.');
        }
    }

    /** Drawn again from its pixels, so that it is a picture and nothing else. */
    private static function picture(string $text): string
    {
        $fail = fn (string $why) => throw ValidationException::withMessages(['image' => [$why]]);
        $raw = base64_decode((string) preg_replace('#^data:image/png;base64,#', '', $text), true) ?: $fail('The signature is not a picture that can be read.');
        $size = @getimagesizefromstring($raw);
        $size !== false && $size[2] === IMAGETYPE_PNG && $size[0] * $size[1] <= self::MAX_PIXELS || $fail('The signature is not a picture that can be read.');
        $image = @imagecreatefromstring($raw) ?: $fail('The signature is not a picture that can be read.');
        self::isEmpty($image) && $fail('The signature is empty. Sign once more.');
        imagesavealpha($image, true);
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    /** Whether every place has the same colour. */
    private static function isEmpty(GdImage $image): bool
    {
        [$width, $height] = [imagesx($image), imagesy($image)];
        $first = imagecolorat($image, 0, 0);
        for ($y = 0; $y < $height; $y++) {
            for ($x = 0; $x < $width; $x++) {
                if (imagecolorat($image, $x, $y) !== $first) {
                    return false;
                }
            }
        }

        return true;
    }
}
