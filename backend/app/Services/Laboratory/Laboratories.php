<?php

namespace App\Services\Laboratory;

use App\Enums\LaboratoryRole;
use App\Enums\LaboratoryState as State;
use App\Enums\MethodVersionState;
use App\Enums\TransferState;
use App\Exceptions\ApiException;
use App\Models;
use App\Models\Laboratory;
use App\Models\User;
use App\Services\Tracking\TrackingLive;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** The profile of a laboratory and its state. */
class Laboratories
{
    public function __construct(private readonly LaboratoryWork $work, private readonly TrackingLive $tracking) {}

    /** Only a person decides whether two laboratories are the same one. @param  array<string, mixed>  $values  @return list<array<string, mixed>> */
    public function similar(array $values, ?int $except = null): array
    {
        $plain = fn (?string $text) => trim((string) preg_replace('/[^\p{L}\p{M}\p{N}]+/u', ' ', mb_strtolower((string) $text)));
        [$name, $registration, $address] = [$plain($values['name'] ?? null), $plain($values['registration_number'] ?? null), $plain($values['address'] ?? null)];

        return Laboratory::query()->when($except !== null, fn ($q) => $q->whereKeyNot($except))->orderBy('name')->get()->map(function (Laboratory $l) use ($plain, $name, $registration, $address) {
            similar_text($name, $plain($l->name), $percent);
            $why = array_keys(array_filter([
                'name' => $name !== '' && $percent >= 85, 'registration number' => $registration !== '' && $registration === $plain($l->registration_number), 'address' => mb_strlen($address) >= 8 && $address === $plain($l->address),
            ]));

            return $why === [] ? null : [...$l->only(['id', 'name', 'laboratory_code', 'registration_number', 'address', 'city']), 'status' => $l->status->value, 'same' => $why];
        })->filter()->values()->all();
    }

    /** @param  array<string, mixed>  $values  With "confirmed" when similar ones were looked at */
    public function create(User $actor, array $values): Laboratory
    {
        LaboratoryAccess::for($actor)->runs() || LaboratoryAccess::refuse('Only an owner or admin of the organization can add a laboratory.');

        return DB::transaction(function () use ($actor, $values) {
            $this->decided($values);
            unset($values['confirmed']);
            $laboratory = (new Laboratory)->fill($values);
            $laboratory->status = State::Draft;
            $laboratory->created_by = $actor->id;
            $laboratory->laboratory_code ??= $this->nextCode();
            $laboratory->save();
            $this->work->changed($laboratory, $laboratory->id, null, State::Draft, null, $actor);
            $this->work->log('laboratory_created', "Added the laboratory {$laboratory->name}", $laboratory, null, $laboratory->only(['name', 'laboratory_code']));
            $this->note($laboratory, 'created');

            return $laboratory;
        });
    }

    /** @param  array<string, mixed>  $values */
    public function update(User $actor, Laboratory $laboratory, array $values, int $version): Laboratory
    {
        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $values, $version) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            $l->requireVersion($version);
            $l->status !== State::Archived || throw ApiException::conflict('This laboratory is archived. Restore it first.');
            array_intersect_key($values, array_flip(['name', 'registration_number', 'address'])) !== [] && array_diff_assoc(array_intersect_key($values, array_flip(['name', 'registration_number', 'address'])), $l->only(['name', 'registration_number', 'address'])) !== [] && $this->decided($values, $l->id);
            unset($values['confirmed']);
            $this->work->save($l, $values, 'laboratory_updated', "Changed the profile of {$l->name}") && $this->note($l, 'updated');

            return $l;
        });
    }

    /** @param  array<string, mixed>  $values */
    private function decided(array $values, ?int $except = null): void
    {
        if (! ($values['confirmed'] ?? false) && ($similar = $this->similar($values, $except)) !== []) {
            throw new ApiException('There may be a laboratory like this already: '.implode(', ', array_map(fn (array $l) => "{$l['name']} (same ".implode(' and ', $l['same']).')', $similar)).'. Look at it, and save again if this is another one.', 409, errorCode: 'possible_duplicate');
        }
    }

    public function move(User $actor, Laboratory $laboratory, State $to, ?string $reason, int $version): Laboratory
    {
        LaboratoryAccess::for($actor)->runs() || LaboratoryAccess::refuse('Only an owner or admin of the organization can change the state of a laboratory.');

        return $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $to, $reason, $version) {
            $l->requireVersion($version);
            $from = $l->status;
            $to !== State::Suspended || trim((string) $reason) !== '' || throw ValidationException::withMessages(['reason' => ['Say why the laboratory is suspended.']]);
            if ($to === State::Archived && in_array($to, $from->next(), true) && ($open = $this->open($l)) !== []) {
                throw new ApiException('It still has '.implode(', ', $open).'. Finish that first.', 409, errorCode: 'laboratory_in_use');
            }
            $l->state_reason = $reason;
            $this->work->move($l, $l->id, 'status', $to, $reason, $actor);
            $this->work->log('laboratory_state_changed', "{$l->name}: {$from->label()} to {$to->label()}", $l, ['status' => $from->value], ['status' => $to->value], $reason);
            $this->note($l, 'state');
            $to === State::Suspended && $this->tellSenders($l, (string) $reason, $actor);

            return $l;
        });
    }

    /** Projects with samples on their way: whoever sent them, and who leads the project. */
    private function tellSenders(Laboratory $l, string $reason, User $actor): void
    {
        foreach ($this->moving($l)->with(['sender', 'project.managers'])->get()->groupBy('project_id') as $transfers) {
            $project = $transfers->first()->project;
            $people = $transfers->pluck('sender')->concat($project->managers)->filter();
            $this->work->tell($people, 'laboratory_state', "{$l->name} was suspended", "{$project->name}: {$transfers->count()} open transfers go there. It gets no new ones; what was sent can still be received or returned. Reason: {$reason}", '/dashboard/custody/transfers', $actor);
            $this->tracking->note($project->id, 'notice', null, TrackingLive::now(), $people->pluck('id')->unique()->values()->all());
        }
    }

    private function moving(Laboratory $l)
    {
        return Models\SampleTransfer::query()->where('to_laboratory_id', $l->id)->whereIn('state', TransferState::MOVING)->whereNull('completed_at');
    }

    /** @return list<string> */
    private function open(Laboratory $l): array
    {
        return array_keys(array_filter([
            'transfers on their way' => $this->moving($l)->exists() || Models\SampleTransfer::query()->where('from_laboratory_id', $l->id)->whereIn('state', TransferState::MOVING)->whereNull('completed_at')->exists(),
            'samples' => Models\SampleContainer::query()->where('laboratory_id', $l->id)->whereNotIn('custody_state', \App\Enums\CustodyState::ENDED)->exists(),
            'open analyses' => Models\AnalysisUse::query()->where('laboratory_id', $l->id)->whereNull('ended_at')->exists(),
        ]));
    }

    /** Only a draft that nothing points to. */
    public function delete(User $actor, Laboratory $laboratory): void
    {
        LaboratoryAccess::for($actor)->runs() || LaboratoryAccess::refuse('Only an owner or admin of the organization can delete a laboratory.');
        $this->work->in($laboratory->id, function (Laboratory $l) {
            $used = $l->status !== State::Draft || collect([Models\LaboratoryMember::class, Models\Instrument::class, Models\LaboratoryMethod::class, Models\Accreditation::class, Models\LaboratoryReport::class, Models\StoragePlace::class, Models\Measurement::class, Models\AnalysisUse::class])->contains(fn (string $model) => $model::query()->where('laboratory_id', $l->id)->exists())
                || Models\SampleTransfer::query()->where(fn ($q) => $q->where('to_laboratory_id', $l->id)->orWhere('from_laboratory_id', $l->id))->exists();
            $used && throw new ApiException('This laboratory is in use, so it cannot be deleted. Archive it instead.', 409, errorCode: 'laboratory_in_use');
            $l->delete();
            $this->work->log('laboratory_deleted', "Deleted the draft of {$l->name}", $l);
            $this->note($l, 'deleted');
        });
    }

    /** Its own logo, drawn again. Never the mark of an accreditation body. */
    public function logo(User $actor, Laboratory $laboratory, ?UploadedFile $file): void
    {
        $picture = $file === null ? null : PhotoFile::from($file);
        $old = $this->work->in($laboratory->id, function (Laboratory $l) use ($actor, $picture) {
            LaboratoryAccess::for($actor)->manages($l->id) || LaboratoryAccess::refuse();
            $old = $l->logo_path;
            $l->logo_path = $picture === null ? null : TenantFiles::put($picture->thumbnail, 'laboratory', 'jpg');
            $l->save();
            $this->work->log('laboratory_logo_changed', ($picture === null ? 'Removed' : 'Changed')." the logo of {$l->name}", $l);
            $this->note($l, 'updated');

            return $old;
        });
        TenantFiles::delete($old);
    }

    /** What is still missing. A list of facts, never a score. @return list<array{key: string, label: string, done: bool}> */
    public function readiness(Laboratory $l): array
    {
        $contacts = $l->contacts ?? [];
        $row = fn (string $key, string $label, bool $done) => compact('key', 'label', 'done');

        return [
            $row('address', 'Address', trim((string) $l->address) !== ''),
            $row('contact', 'Contact for samples', filled($contacts['samples']['email'] ?? null) || filled($contacts['samples']['phone'] ?? null) || filled($l->email) || filled($l->phone)),
            $row('sample_types', 'Sample types it accepts', ($l->sample_types ?? []) !== []),
            $row('manager', 'Laboratory manager', $l->openMembers()->where('role', LaboratoryRole::Manager)->exists()),
            $row('analyst', 'Analyst', $l->members()->whereNull('ended_at')->where('role', LaboratoryRole::Analyst)->exists()),
            $row('instrument', 'Instrument', $l->instruments()->where('operational_status', '!=', 'retired')->exists()),
            $row('method', 'Approved method', Models\LaboratoryMethodVersion::query()->where('laboratory_id', $l->id)->where('state', MethodVersionState::Approved)->exists()),
            $row('accreditation', 'Accreditation document', Models\Attachment::query()->whereIn('purpose', ['certificate', 'scope'])->where('attachable_type', 'accreditation')->whereIn('attachable_id', $l->accreditations()->select('id'))->exists()),
        ];
    }

    private function note(Laboratory $l, string $type): void
    {
        $this->work->live->note($l->id, 'laboratory', $l->id, $type, $l->version);
        $this->tracking->note(null, 'laboratory', $l->id, TrackingLive::now());
    }

    private function nextCode(): string
    {
        for ($n = Laboratory::query()->withTrashed()->count() + 1; ; $n++) {
            if (Laboratory::query()->withTrashed()->where('laboratory_code', $code = sprintf('LAB-%04d', $n))->doesntExist()) {
                return $code;
            }
        }
    }
}
