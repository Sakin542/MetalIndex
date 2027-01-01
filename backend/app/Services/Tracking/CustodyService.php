<?php

namespace App\Services\Tracking;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType;
use App\Enums\CustodyProblemKind;
use App\Exceptions\ApiException;
use App\Models\CustodyEvent;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Custody\CustodyAccess;
use App\Services\Custody\Ledger;
use App\Services\Custody\StorageService;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * What people write down with a scan: taken, moved, stored, checked. Nobody takes a container
 * from another person this way: that needs a transfer, which the other one accepts.
 */
class CustodyService
{
    public function __construct(private readonly Ledger $ledger, private readonly ProjectHistory $history, private readonly StorageService $storage) {}

    /**
     * @param  array<string, mixed>  $values  Validated by CustodyRequest
     * @param  ?Carbon  $done  When it was done on a phone without a connection
     */
    public function record(User $actor, SampleContainer $container, array $values, string $key, ?UploadedFile $photo = null, ?Carbon $done = null): CustodyEvent
    {
        $type = CustodyEventType::from($values['type']);
        $sample = $container->sample()->firstOrFail();

        return $this->withPhoto($photo, fn (array $files) => $this->save($actor, $sample, $container, $key, function (SampleContainer $c, string $key) use ($actor, $values, $type, $files, $done) {
            CustodyAccess::for(ProjectTransaction::answering($actor))->handles($c) || CustodyAccess::refuse();
            $c->trashed() && throw ApiException::conflict('This container was removed.');
            // Somebody wrote down something newer meanwhile. The late entry belongs to the history, but it does not say who has the container now.
            $late = $done !== null && $c->last_event_at !== null && $c->custodyEvents()->whereNull('corrects_id')->reorder()->latest('id')->first()?->happenedAt()->gt($done);
            $handover = $type !== CustodyEventType::Checked;
            $left = $handover && $c->holder_id !== null && $c->holder_id !== $actor->id && $this->hasLeft($actor, $c);
            $left && ! self::filled($values['note'] ?? null) && throw ValidationException::withMessages(['note' => ["{$c->holder->name} does not work here any more. Say how you got the container."]]);
            if ($handover && ! $left && $c->holder_id !== null && $c->holder_id !== $actor->id) {
                throw new ApiException("{$c->holder->name} has this container now. It can only go to you with a transfer that you accept.", 409, errorCode: 'holder_changed');
            }
            ! $late && $type === CustodyEventType::Moved && $c->storage_place_id !== null && throw new ApiException("This container is stored in {$c->place->path}. Take it out, or move it to another storage place.", 409, errorCode: 'custody_not_allowed');
            $placed = $type === CustodyEventType::Stored && ($values['storage_place_id'] ?? null) !== null;
            if ($placed) {
                $c->outside_holder === null || throw new ApiException("{$c->outside_holder} has it. Take it into custody first.", 409, errorCode: 'holder_changed');
                [$place, $warnings] = $this->storage->admit($actor, $c, (int) $values['storage_place_id'], (bool) ($values['confirmed'] ?? false));
                $values = [...$values, 'location' => $place->path, 'note' => trim(($values['note'] ?? '').' '.$warnings) ?: null];
            } else {
                unset($values['storage_place_id']);
            }
            $type->needsLocation() && ! self::filled($values['location'] ?? null) && throw ValidationException::withMessages(['location' => ['Say where it is now.']]);
            $left && $this->ledger->problem(CustodyProblemKind::NotAccepted, "{$actor->name} took it over from {$c->holder->name}, who does not work here any more and did not hand it over.", "left:{$actor->id}:{$key}", $c);

            // A carrier brought it back to the laboratory that sent it.
            $laboratory = $type === CustodyEventType::Taken && $c->outside_holder !== null && CustodyAccess::for($actor)->inLaboratory($c->laboratory_id) && ! CustodyAccess::for($actor)->inTeam($c->sample->project_id) ? $c->laboratory_id : null;

            return $this->ledger->write($actor, $c, $type, [...array_diff_key($values, ['confirmed' => 0]), 'laboratory_id' => $laboratory, 'is_late' => $late, 'request_key' => $key, ...$files]);
        }, $values));
    }

    /** A phone could not save its entry because another person has the container. The phone shows it; the history says that two people claim the container. */
    public function claimed(User $actor, SampleContainer $container, string $type, Carbon $done, string $key): void
    {
        $this->ledger->run($actor, $container->sample()->firstOrFail()->project_id, function () use ($actor, $container, $type, $done, $key) {
            $c = $this->ledger->lock([$container->id])->first();
            $c->holder_id === null || $this->ledger->problem(CustodyProblemKind::HolderConflict, "{$actor->name} wrote down \"".CustodyEventType::from($type)->label()."\" without a connection at {$done->copy()->utc()->format('Y-m-d H:i')} UTC, but {$c->holder->name} has the container.", "conflict:{$actor->id}:{$key}", $c);
        });
    }

    /** Nobody can send a transfer any more when the holder left, so a manager takes the container over. */
    private function hasLeft(User $actor, SampleContainer $c): bool
    {
        return CustodyAccess::for($actor)->manages($c->sample->project_id) && ! CustodyAccess::for($c->holder)->handles($c);
    }

    /**
     * The same for many containers, each on its own: one that is refused does not stop the others.
     *
     * @param  list<int>  $ids
     * @param  array<string, mixed>  $values
     * @return list<array{container_id: int, ok: bool, code: ?string, message: ?string}>
     */
    public function batch(User $actor, array $ids, array $values, string $key): array
    {
        $found = SampleContainer::query()->visibleTo($actor)->whereKey($ids)->get()->keyBy('id');

        return $this->ledger->together(fn () => array_map(function (int $id) use ($actor, $values, $key, $found) {
            $refused = fn (string $message, ?string $code = null) => ['container_id' => $id, 'ok' => false, 'code' => $code, 'message' => $message];
            if (! isset($found[$id])) {
                return $refused('Sample not found.', 'sample_not_found');
            }
            try {
                $this->record($actor, $found[$id], $values, "{$key}:{$id}");
            } catch (ApiException $e) {
                return $refused($e->getMessage(), $e->errorCode());
            } catch (ValidationException $e) {
                return $refused($e->getMessage());
            }

            return ['container_id' => $id, 'ok' => true, 'code' => null, 'message' => null];
        }, $ids));
    }

    /** A new entry that says what is wrong with an older one. The older one stays as it is. @param  array<string, mixed>  $values */
    public function correct(User $actor, CustodyEvent $wrong, array $values, string $key): CustodyEvent
    {
        $container = SampleContainer::query()->withTrashed()->findOrFail($wrong->sample_container_id);

        return $this->save($actor, $wrong->sample()->firstOrFail(), $container, $key, function (SampleContainer $c, string $key) use ($actor, $wrong, $values) {
            $access = CustodyAccess::for($actor);
            $wrong->corrects_id === null || throw ApiException::conflict('This is a correction. Correct the first entry again instead.');
            $access->manages($wrong->project_id) || $access->handles($c) || CustodyAccess::refuse();
            $wrong->user_id === $actor->id || $access->manages($wrong->project_id) || CustodyAccess::refuse('Only the person who made the entry, or a Project Manager, can correct it.');
            $wrong->type !== CustodyEventType::Collected || throw ApiException::conflict('This entry comes from the field record. Correct the sample instead.');
            if ($values['did_not_happen'] ?? false) {
                $this->mayBeUndone($c, $wrong);
            } elseif ($wrong->type->needsLocation() && ! self::filled($values['location'] ?? $wrong->location)) {
                throw ValidationException::withMessages(['location' => ['Say where it was.']]);
            }

            return $this->ledger->write($actor, $c, $wrong->type, [...$values, 'corrects_id' => $wrong->id, 'request_key' => $key]);
        }, $values);
    }

    /** What another person confirmed afterwards cannot lose its beginning. */
    private function mayBeUndone(SampleContainer $c, CustodyEvent $wrong): void
    {
        $byHand = CustodyEventType::BY_HAND;
        in_array($wrong->type, $byHand, true) || throw ApiException::conflict("\"{$wrong->type->label()}\" belongs to another action, so it cannot be taken back here. Add what is wrong as a note.");
        $c->open_transfer_id === null || throw ApiException::conflict("This container is in the transfer {$c->openTransfer->number}. Cancel it first.");
        $c->custodyEvents()->where('id', '>', $wrong->id)->whereNull('corrects_id')->whereNotIn('type', [...$byHand, CustodyEventType::Sealed, CustodyEventType::HoldSet, CustodyEventType::HoldReleased, CustodyEventType::Cancelled, CustodyEventType::Refused, CustodyEventType::Sent])->doesntExist()
            || throw ApiException::conflict('The container was handed over after this entry, so it cannot be taken back. Add what is wrong as a note.');
    }

    /**
     * @param  \Closure(SampleContainer, string): CustodyEvent  $write
     * @param  array<string, mixed>  $values
     */
    private function save(User $actor, Sample $sample, SampleContainer $container, string $key, \Closure $write, array $values): CustodyEvent
    {
        $key = "{$actor->id}:{$key}";

        return $this->ledger->run($actor, $sample->project_id, function () use ($actor, $sample, $container, $key, $write, $values) {
            $before = CustodyEvent::query()->where('request_key', $key)->first();
            if ($before !== null) {
                return $before; // sent twice
            }
            $condition = isset($values['condition']) ? CustodyCondition::from($values['condition']) : null;
            $condition?->isProblem() && ! self::filled($values['note'] ?? null) && throw ValidationException::withMessages(['note' => ["Describe what is wrong: {$condition->label()}."]]);
            $c = $this->ledger->lock([$container->id])->first();
            $event = $write($c, $key);
            $what = Ledger::name($c);
            $this->history->add($sample, $event->corrects_id === null ? 'custody_event_added' : 'custody_event_corrected', $event->corrects_id === null ? "{$what}: {$event->type->label()}" : "{$what}: corrected \"{$event->type->label()}\"",
                null, array_filter(['location' => $event->location, 'condition' => $condition?->label(), 'temperature' => $event->temperature, 'did_not_happen' => $event->did_not_happen ? 'yes' : null]), $event->note);

            return $event;
        });
    }

    /** The picture is made before the lock, because that takes a moment, and removed when nothing is saved. */
    private function withPhoto(?UploadedFile $upload, \Closure $save): CustodyEvent
    {
        if ($upload === null) {
            return $save([]);
        }
        $photo = PhotoFile::from($upload);
        $files = ['photo_path' => TenantFiles::put($photo->image, 'custody-photos', $photo->extension), 'photo_thumbnail_path' => TenantFiles::put($photo->thumbnail, 'custody-photos', 'jpg')];
        $event = null;
        try {
            return $event = $save([...$files, 'photo_sha256' => hash('sha256', $photo->image)]);
        } finally {
            $event?->photo_path === $files['photo_path'] || array_map(TenantFiles::delete(...), $files);
        }
    }

    private static function filled(?string $text): bool
    {
        return trim((string) $text) !== '';
    }
}
