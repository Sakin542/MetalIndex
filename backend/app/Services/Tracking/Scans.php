<?php

namespace App\Services\Tracking;

use App\Exceptions\ApiException;
use App\Models\Instrument;
use App\Models\Project;
use App\Models\SampleContainer;
use App\Models\TrackingCode;
use App\Models\User;
use App\Services\Access\ActivityLogger;
use App\Services\Laboratory\LaboratoryAccess;
use App\Support\Tracking\CodeFormat;
use Illuminate\Support\Facades\RateLimiter;

/** From a scanned code to its container, for a person who may see it. */
class Scans
{
    /** Wrong codes within the time below before the person has to wait. */
    public const MAX_WRONG = 20;

    public const LOG_AT = 10;

    private const SECONDS = 600;

    public function __construct(private readonly ActivityLogger $activity) {}

    /** Every reason gives the same answer, so nobody learns which codes exist. */
    public function find(User $user, string $text): TrackingCode
    {
        $key = "tracking-scan|{$user->id}";
        if (RateLimiter::tooManyAttempts($key, self::MAX_WRONG)) {
            throw ApiException::tooManyRequests('Too many codes that were not found. Wait a few minutes and try again.', RateLimiter::availableIn($key));
        }
        $code = CodeFormat::read($text);
        $found = $code === null ? null : TrackingCode::query()->where('code', $code)->first();
        if ($found !== null && $this->sees($user, $found)) {
            return $found;
        }
        // Not the code itself: a typing mistake says nothing, and a real one should not be spread.
        RateLimiter::hit($key, self::SECONDS) === self::LOG_AT && $this->activity->log('samples', 'scan_failures', self::LOG_AT.' scanned codes within ten minutes were not found or not allowed', $user);

        throw self::notFound();
    }

    public static function notFound(): ApiException
    {
        return new ApiException('Sample not found.', 404, errorCode: 'sample_not_found');
    }

    private function sees(User $user, TrackingCode $code): bool
    {
        if ($code->instrument_id !== null) {
            return Instrument::query()->visibleTo($user)->whereKey($code->instrument_id)->exists() && LaboratoryAccess::for($user)->reads();
        }

        return $code->sample_container_id === null
            ? Project::query()->visibleTo($user)->whereKey($code->project_id)->exists()
            : SampleContainer::query()->withTrashed()->visibleTo($user)->whereKey($code->sample_container_id)->exists();
    }
}
