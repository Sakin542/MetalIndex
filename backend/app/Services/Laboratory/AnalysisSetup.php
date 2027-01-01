<?php

namespace App\Services\Laboratory;

use App\Enums\MethodVersionState;
use App\Exceptions\ApiException;
use App\Models\AnalysisUse;
use App\Models\Instrument;
use App\Models\Laboratory;
use App\Models\LaboratoryMethodVersion;
use App\Models\SampleContainer;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/** The instrument and method version that a container is analysed with. Everything is asked at the moment it is taken. */
class AnalysisSetup
{
    public function __construct(private readonly LaboratoryWork $work, private readonly Instruments $instruments, private readonly People $people) {}

    /** In the transaction of the analysis. @param  list<int>  $metals  @return array<string, int|null> Columns of AnalysisUse */
    public function prepare(User $actor, SampleContainer $c, array $metals, ?int $versionId, ?int $instrumentId): array
    {
        if ($versionId === null && $instrumentId === null) {
            return [];
        }

        return $this->work->in($c->laboratory_id, function (Laboratory $l) use ($actor, $c, $metals, $versionId, $instrumentId) {
            $instrument = $instrumentId === null ? null : (Instrument::query()->where('laboratory_id', $l->id)->lockForUpdate()->find($instrumentId) ?? throw ValidationException::withMessages(['instrument_id' => ['Choose an instrument of this laboratory.']]));
            $version = $versionId === null ? null : (LaboratoryMethodVersion::query()->where('laboratory_id', $l->id)->with('method')->find($versionId) ?? throw ValidationException::withMessages(['laboratory_method_version_id' => ['Choose a method of this laboratory.']]));
            $authorization = null;
            if ($version !== null) {
                $c->loadMissing('sample');
                $type = $c->sample->sample_type->value;
                $version->state === MethodVersionState::Approved || throw new ApiException("Version {$version->number} of {$version->method->code} is not the approved one. Choose the method again.", 409, errorCode: 'version_not_approved');
                $version->method->kind === 'measurement' || throw ValidationException::withMessages(['laboratory_method_version_id' => ['This method prepares a sample; it does not measure.']]);
                array_diff($metals, $version->metal_ids) === [] || throw ValidationException::withMessages(['metal_ids' => ["{$version->method->code} is not a method for all of these metals."]]);
                in_array($type, $version->sample_types, true) || throw ValidationException::withMessages(['laboratory_method_version_id' => ["{$version->method->code} is not for ".str_replace('_', ' ', $type).'.']]);
                $of = $version->instruments()->pluck('instruments.id')->all();
                $of === [] || $instrument !== null || throw ValidationException::withMessages(['instrument_id' => ['Choose the instrument for this method.']]);
                $of === [] || in_array($instrument->id, $of, true) || throw ValidationException::withMessages(['instrument_id' => ["{$instrument->name} is not an instrument of {$version->method->code}."]]);
                $authorization = $this->people->authorizationFor($actor, $l, $version->laboratory_method_id, $instrument?->id, $type, 'analyse')
                    ?? throw new ApiException("You have no valid authorization to analyse this with {$version->method->code}. A laboratory manager can give one.", 403, errorCode: 'not_authorized');
            }
            $permit = $instrument === null ? null : $this->instruments->useNow($instrument, $l, $actor);

            return ['instrument_id' => $instrument?->id, 'laboratory_method_version_id' => $version?->id, 'laboratory_authorization_id' => $authorization?->id, 'calibration_permit_id' => $permit?->id];
        });
    }

    public function done(User $actor, AnalysisUse $use, string $container): void
    {
        $use->instrument_id === null || $this->instruments->used($use->instrument, $use, $actor, "Analysis of {$container}".($use->methodVersion === null ? '' : " with {$use->methodVersion->method->code} version {$use->methodVersion->number}").($use->calibration_permit_id === null ? '' : '. The calibration was late; a manager allowed this one use.'));
    }

    /** What this person can choose for a container. Methods for other metals are not offered. @param  list<int>  $metals  @return array<string, mixed> */
    public function options(User $actor, Laboratory $l, string $sampleType, array $metals): array
    {
        $today = $l->today();
        $versions = LaboratoryMethodVersion::query()->where('laboratory_id', $l->id)->where('state', MethodVersionState::Approved)->whereJsonContains('sample_types', $sampleType)->whereHas('method', fn ($q) => $q->where('kind', 'measurement'))->with(['method', 'instruments:id'])->get()
            ->filter(fn (LaboratoryMethodVersion $v) => $metals === [] || array_diff($metals, $v->metal_ids) === []);

        return [
            'methods' => $versions->map(fn (LaboratoryMethodVersion $v) => ['id' => $v->id, 'code' => $v->method->code, 'name' => $v->method->name, 'number' => $v->number, 'metal_ids' => $v->metal_ids, 'instrument_ids' => $v->instruments->modelKeys(),
                'authorized' => $this->people->authorizationFor($actor, $l, $v->laboratory_method_id, null, $sampleType, 'analyse') !== null || $v->instruments->contains(fn (Instrument $i) => $this->people->authorizationFor($actor, $l, $v->laboratory_method_id, $i->id, $sampleType, 'analyse') !== null)])->sortBy('code')->values()->all(),
            'instruments' => $l->instruments()->where('operational_status', '!=', 'retired')->with('openPermit')->orderBy('name')->get()->map(fn (Instrument $i) => [...$i->only(['id', 'name', 'instrument_code']), 'state' => $i->operational_status->value, 'late' => $i->calibrationIsLate($today), 'permit' => $i->openPermit !== null,
                'usable' => $i->operational_status->works() && $i->last_calibration_result !== 'failed' && (! $i->calibrationIsLate($today) || $i->openPermit !== null)])->all(),
        ];
    }
}
