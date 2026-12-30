<?php

namespace App\Services\Tracking;

use App\Enums\CustodyCondition;
use App\Enums\CustodyEventType;
use App\Exceptions\ApiException;
use App\Models\CustodyEvent;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Projects\ProjectHistory;
use App\Services\Projects\ProjectTransaction;
use App\Services\Research\Notifier;
use App\Support\Projects\ProjectAccess;
use App\Support\Sites\PhotoFile;
use App\Support\Tenancy\TenantFiles;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Writes down what people do with containers. The row of the project is locked, so two people
 * who take one container at the same moment are saved one after the other, and the second one
 * is told who has it now.
 */
class CustodyService
{
    /** A device clock that is further away than this is written down as well. */
    private const CLOCK_SECONDS = 60;

    /** Messages for people, sent together at the end. @var list<array{user: User, kind: string, title: string, what: string, text: string, path: string}> */
    private array $messages = [];

    /** Whether several entries are written as one action. */
    private bool $together = false;

    public function __construct(private readonly TrackingLive $live, private readonly ProjectHistory $history, private readonly Notifier $notifier) {}

    /**
     * @param  array<string, mixed>  $values  Validated by CustodyRequest
     * @param  ?int  $seen  Who had the container on the screen of the person
     * @param  ?Carbon  $done  When it was done on a phone without a connection
     */
    public function record(User $actor, SampleContainer $container, array $values, ?int $seen, string $key, ?UploadedFile $photo = null, ?Carbon $done = null): CustodyEvent
    {
        return $this->withPhoto($photo, fn (array $files) => $this->save($actor, $container->sample()->firstOrFail(), $key, function (Sample $sample) use ($actor, $container, $values, $seen, $files, $done) {
            $container = SampleContainer::query()->with('holder:id,name')->find($container->id) ?? throw ApiException::conflict('This container was removed.');
            $type = CustodyEventType::from($values['type']);
            // Somebody wrote down something newer meanwhile. The late entry belongs to the history, but it does not say who has the container now.
            $late = $done !== null && $container->last_event_at !== null && ($container->custodyEvents()->reorder()->latest('id')->first(['id', 'device_at', 'occurred_at']))?->happenedAt()->gt($done);
            $other = ! $late && $container->holder_id !== null && $container->holder_id !== $actor->id ? $container->holder : null;
            if ($other !== null) {
                $other->id === $seen || throw new ApiException("{$other->name} has this container now. Look at it again and confirm.", 409, errorCode: 'holder_changed');
                self::filled($values['note'] ?? null) || throw ValidationException::withMessages(['note' => ["{$other->name} has this container. Say why you have it."]]);
            }
            $type->needsLocation() && ! self::filled($values['location'] ?? null) && throw ValidationException::withMessages(['location' => ['Say where it is now.']]);

            return [$container, [...$values, 'occurred_at' => now(), 'previous_holder_id' => $other?->id, 'is_late' => $late, ...$files]];
        }));
    }

    /**
     * The same for many containers, each on its own: one that is refused does not stop the
     * others. Open pages get one message, and so does each person.
     *
     * @param  array<int, ?int>  $seen  Container => who had it on the screen
     * @param  array<string, mixed>  $values
     * @return list<array{container_id: int, ok: bool, code: ?string, message: ?string}>
     */
    public function batch(User $actor, array $seen, array $values, string $key): array
    {
        $found = SampleContainer::query()->visibleTo($actor)->with('sample.project')->whereKey(array_keys($seen))->get()->keyBy('id');
        $isOpen = $this->together;
        $this->together = true;
        try {
            return $this->live->group(function () use ($actor, $seen, $values, $key, $found) {
                $results = array_map(function (int $id) use ($actor, $seen, $values, $key, $found) {
                    $waiting = $this->messages;
                    $refused = fn (string $message, ?string $code = null) => ['container_id' => $id, 'ok' => false, 'code' => $code, 'message' => $message];
                    if (! isset($found[$id])) {
                        return $refused('Sample not found.', 'sample_not_found');
                    }
                    try {
                        $this->record($actor, $found[$id], $values, $seen[$id], "{$key}:{$id}");
                    } catch (ApiException $e) {
                        $this->messages = $waiting;

                        return $refused($e->getMessage(), $e->errorCode());
                    } catch (AuthorizationException|ValidationException $e) {
                        $this->messages = $waiting;

                        return $refused($e->getMessage());
                    }

                    return ['container_id' => $id, 'ok' => true, 'code' => null, 'message' => null];
                }, array_keys($seen));
                DB::transaction($this->deliver(...));

                return $results;
            });
        } finally {
            $this->together = $isOpen;
            $this->messages = [];
        }
    }

    /** A new entry that says what is wrong with an older one. The older one stays as it is. @param  array<string, mixed>  $values */
    public function correct(User $actor, CustodyEvent $wrong, array $values, string $key): CustodyEvent
    {
        return $this->save($actor, $wrong->sample()->firstOrFail(), $key, function (Sample $sample) use ($actor, $wrong, $values) {
            $wrong->corrects_id === null || throw ApiException::conflict('This is a correction. Correct the first entry again instead.');
            $wrong->user_id === $actor->id || ProjectAccess::for($actor)->manages($sample->project_id) || throw ApiException::forbidden('Only the person who made the entry, or a Project Manager, can correct it.');
            $wrong->type->needsLocation() && ! ($values['did_not_happen'] ?? false) && ! self::filled($values['location'] ?? $wrong->location) && throw ValidationException::withMessages(['location' => ['Say where it was.']]);

            return [SampleContainer::query()->withTrashed()->findOrFail($wrong->sample_container_id), [...$values, 'type' => $wrong->type, 'occurred_at' => now(), 'corrects_id' => $wrong->id]];
        });
    }

    /** @param  \Closure(Sample): array{SampleContainer, array<string, mixed>}  $prepare */
    private function save(User $actor, Sample $sample, string $key, \Closure $prepare): CustodyEvent
    {
        $key = "{$actor->id}:{$key}";

        return ProjectTransaction::run($actor, $sample->project, 'create', function () use ($actor, $sample, $key, $prepare) {
            $before = CustodyEvent::query()->where('request_key', $key)->first();
            if ($before !== null) {
                return $before; // sent twice
            }
            [$container, $values] = $prepare($sample);
            $condition = isset($values['condition']) ? CustodyCondition::from($values['condition']) : null;
            $condition?->isProblem() && ! self::filled($values['note'] ?? null) && throw ValidationException::withMessages(['note' => ["Describe what is wrong: {$condition->label()}."]]);
            $device = isset($values['device_at']) ? Carbon::parse($values['device_at']) : null;
            $values['device_at'] = $device !== null && abs($device->diffInSeconds(now())) > self::CLOCK_SECONDS ? $device : null;

            $event = CustodyEvent::query()->create([...$values, 'project_id' => $sample->project_id, 'sample_id' => $sample->id, 'sample_container_id' => $container->id, 'user_id' => $actor->id, 'request_key' => $key]);
            $this->workOut($container, $event);
            $this->tell($actor, $sample, $container, $event, $condition);
            $this->together || $this->deliver();

            return $event;
        }, (new CustodyEvent)->fill(['project_id' => $sample->project_id, 'sample_id' => $sample->id]));
    }

    /** Who has it and where it is, from all entries that count. */
    private function workOut(SampleContainer $container, CustodyEvent $newest): void
    {
        $events = $newest->corrects_id === null && $container->last_event_id === null ? collect([$newest]) : $container->custodyEvents()->get();
        $corrections = $events->whereNotNull('corrects_id')->keyBy('corrects_id'); // the newest one of each
        $state = ['holder_id' => null, 'last_location' => null, 'last_condition' => null, 'last_event_at' => null];
        foreach ($events->whereNull('corrects_id')->where('is_late', false) as $event) {
            $fix = $corrections[$event->id] ?? null;
            if ($fix?->did_not_happen) {
                continue;
            }
            $state = [
                'holder_id' => $event->type->holder($state['holder_id'], $event->user_id),
                'last_location' => $fix?->location ?? $event->location ?? $state['last_location'],
                'last_condition' => $fix?->condition ?? $event->condition ?? $state['last_condition'],
                'last_event_at' => $event->occurred_at,
            ];
        }
        $container->forceFill([...$state, 'last_event_id' => $newest->id])->save();
    }

    private function tell(User $actor, Sample $sample, SampleContainer $container, CustodyEvent $event, ?CustodyCondition $condition): void
    {
        $what = "Container {$container->number} of {$sample->sample_code}";
        $this->history->add($sample, $event->corrects_id === null ? 'custody_event_added' : 'custody_event_corrected', $event->corrects_id === null ? "{$what}: {$event->type->label()}" : "{$what}: corrected \"{$event->type->label()}\"",
            null, array_filter(['location' => $event->location, 'condition' => $condition?->label(), 'temperature' => $event->temperature, 'did_not_happen' => $event->did_not_happen ? 'yes' : null]), $event->note);
        $this->live->note($sample->project_id, 'custody', $sample->id, $event->id);

        $path = "/dashboard/samples/{$sample->id}?tab=timeline";
        $told = [];
        if ($event->previous_holder_id !== null) {
            $this->messages[] = ['user' => $event->previousHolder, 'kind' => 'custody_conflict', 'title' => "{$actor->name} has a container that you had", 'what' => $what, 'text' => "{$event->type->label()}. Reason: {$event->note}", 'path' => $path];
            $told[] = $event->previous_holder_id;
        }
        if ($condition?->isProblem()) {
            foreach ($sample->project->activeManagers()->whereKeyNot($actor->id)->get() as $manager) {
                $this->messages[] = ['user' => $manager, 'kind' => 'container_problem', 'title' => "Container problem: {$condition->label()}", 'what' => $what, 'text' => (string) $event->note, 'path' => $path];
                $told[] = $manager->id;
            }
        }
        $told === [] || $this->live->note($sample->project_id, 'notice', null, $event->id, array_values(array_unique($told)));
    }

    /** One message for each person and kind, however many containers it is about. */
    private function deliver(): void
    {
        foreach (collect($this->messages)->groupBy(fn (array $m) => "{$m['user']->id}|{$m['kind']}") as $some) {
            $m = $some->first();
            $more = $some->count() - 1;
            $this->notifier->send($m['user'], $m['kind'], $m['title'], $m['what'].($more === 0 ? '' : " and {$more} more").": {$m['text']}", $m['path']);
        }
        $this->messages = [];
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
            return $event = $save($files);
        } finally {
            $event?->photo_path === $files['photo_path'] || array_map(TenantFiles::delete(...), $files);
        }
    }

    private static function filled(?string $text): bool
    {
        return trim((string) $text) !== '';
    }
}
