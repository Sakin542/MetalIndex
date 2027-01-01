<?php

namespace App\Services\Laboratory;

use App\Exceptions\ApiException;
use App\Models\Laboratory;
use App\Models\LaboratoryMember;
use App\Models\LaboratoryStateChange;
use App\Models\OrganizationMember;
use App\Models\User;
use App\Enums\LaboratoryRole;
use App\Enums\OrganizationRole;
use App\Services\Access\ActivityLogger;
use App\Services\Research\Notifier;
use BackedEnum;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * What every change in a laboratory has in common: the laboratory is locked first, so two
 * people are never in the middle of something at the same time and a request that was sent
 * twice finds what the first one saved.
 */
class LaboratoryWork
{
    public function __construct(public readonly ActivityLogger $activity, public readonly LaboratoryLive $live, private readonly Notifier $notifier) {}

    /**
     * @template T
     *
     * @param  Closure(Laboratory): T  $change
     * @return T
     */
    public function in(int $laboratory, Closure $change): mixed
    {
        return DB::transaction(fn () => $change(Laboratory::query()->withTrashed()->lockForUpdate()->findOrFail($laboratory)));
    }

    /** Names of the request keys: the same key of another person is another request. */
    public static function key(User $actor, string $key): string
    {
        return "{$actor->id}:{$key}";
    }

    /** @param  class-string<Model>  $model */
    public static function repeated(string $model, string $key): ?Model
    {
        return $model::query()->where('request_key', $key)->first();
    }

    /** Refuses a change that next() does not list, and writes down the others. */
    public function move(Model $subject, int $laboratory, string $column, BackedEnum $to, ?string $reason, ?User $actor): void
    {
        $from = $subject->getAttribute($column);
        in_array($to, $from->next(), true) || throw new ApiException("It is {$this->words($from)} and cannot become {$this->words($to)}.", 409, errorCode: 'state_not_allowed');
        $subject->setAttribute($column, $to)->save();
        $this->changed($subject, $laboratory, $from, $to, $reason, $actor);
    }

    public function changed(Model $subject, int $laboratory, ?BackedEnum $from, BackedEnum $to, ?string $reason, ?User $actor): void
    {
        LaboratoryStateChange::query()->create(['laboratory_id' => $laboratory, 'subject_type' => $subject->getMorphClass(), 'subject_id' => $subject->getKey(), 'from_state' => $from?->value, 'to_state' => $to->value, 'reason' => $reason, 'user_id' => $actor?->id]);
    }

    private function words(BackedEnum $state): string
    {
        return mb_strtolower($state->label());
    }

    /** @param  array<string, mixed>|null  $old  @param  array<string, mixed>|null  $new */
    public function log(string $action, string $text, Model $subject, ?array $old = null, ?array $new = null, ?string $reason = null): void
    {
        $this->activity->log('laboratory', $action, $text, $subject, $old, $new, $reason);
    }

    /** Saves and logs only what is different. @param  array<string, mixed>  $values */
    public function save(Model $record, array $values, string $action, string $text): bool
    {
        $new = $record->fill($values)->getDirty();
        if ($new === []) {
            return false;
        }
        $old = array_intersect_key($record->getRawOriginal(), $new);
        $record->save();
        // Contact details of a person stay out of the log of the organization.
        $hide = fn (array $row) => $record instanceof LaboratoryMember ? array_diff_key($row, array_flip(LaboratoryMember::PERSONAL)) : $row;
        $this->log($action, $text, $record, $hide($old), $hide(array_diff_key($new, ['version' => 0])));

        return true;
    }

    /** Who looks after a laboratory; without a manager those who run the organization. @return Collection<int, User> */
    public function managers(Laboratory $laboratory): Collection
    {
        $found = LaboratoryMember::query()->where('laboratory_id', $laboratory->id)->whereNotNull('open_user_id')->where('role', LaboratoryRole::Manager)->with(['user', 'laboratory'])->get()
            ->filter(fn (LaboratoryMember $m) => $m->isCurrent() && $m->user->isActive())->map->user->values();

        return $found->isNotEmpty() ? $found : User::query()->whereIn('id', OrganizationMember::query()->whereIn('role', [OrganizationRole::Owner, OrganizationRole::Admin])->select('user_id'))->get()->filter->isActive()->values();
    }

    /** @param  iterable<User>  $people */
    public function tell(iterable $people, string $kind, string $title, string $text, string $path, ?User $except = null): void
    {
        foreach (collect($people)->unique('id') as $person) {
            $except !== null && $person->is($except) || $this->notifier->send($person, $kind, $title, $text, $path);
        }
    }
}
