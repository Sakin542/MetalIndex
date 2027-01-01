<?php

namespace App\Support\Tracking;

use App\Enums\CustodyCondition;
use App\Enums\CustodyState;
use App\Enums\LaboratoryStatus;
use App\Enums\SampleStatus;
use App\Enums\SampleType;
use App\Models\Project;
use App\Models\Sample;
use App\Models\SampleContainer;
use App\Models\User;
use App\Services\Organizations\OrganizationSettingsService;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;

/** Containers of a project: for the tracking board, for labels and for what a check list expects. */
final class ContainerFilter
{
    /** Containers of one request, e.g. on a check list. */
    public const MAX = 2000;

    /** @return array<string, list<mixed>> */
    public static function rules(): array
    {
        return [
            'container_ids' => ['nullable', 'array', 'list', 'max:'.self::MAX], 'container_ids.*' => ['integer', 'distinct'],
            'sample_ids' => ['nullable', 'array', 'list', 'max:'.self::MAX], 'sample_ids.*' => ['integer', 'distinct'],
            'sampling_visit_id' => ['nullable', 'integer'], 'sampling_site_id' => ['nullable', 'integer'],
            'sample_type' => ['nullable', Rule::enum(SampleType::class)], 'status' => ['nullable', Rule::enum(SampleStatus::class)], 'laboratory' => ['nullable', Rule::enum(LaboratoryStatus::class)],
            // "none": nobody has it, e.g. because it is in storage.
            'holder' => ['nullable', 'regex:/^(none|\d{1,18})$/D'], 'location' => ['nullable', 'string', 'max:255'],
            'only' => ['nullable', Rule::in(['gap', 'holding', 'problems', 'untracked', 'unprinted'])],
            'search' => ['nullable', 'string', 'max:100'],
        ];
    }

    /** @param  array<string, mixed>  $f  Checked with rules()  @return Builder<SampleContainer> */
    public static function query(User $user, Project $project, array $f): Builder
    {
        $f = array_filter($f, fn ($value) => $value !== null && $value !== '');
        $samples = Sample::query()->visibleTo($user)->where('samples.project_id', $project->id);
        foreach (['sampling_visit_id', 'sampling_site_id', 'sample_type', 'status'] as $column) {
            isset($f[$column]) && $samples->where("samples.{$column}", $f[$column]);
        }
        isset($f['laboratory']) && $samples->whereIn('samples.status', LaboratoryStatus::from($f['laboratory'])->statuses());
        isset($f['sample_ids']) && $samples->whereIn('samples.id', $f['sample_ids']);
        if (isset($f['search'])) {
            $like = '%'.addcslashes($f['search'], '%_\\').'%';
            $samples->where(fn (Builder $any) => $any->whereLike('sample_code', $like)->orWhereLike('samples.field_code', $like));
        }

        $rows = SampleContainer::query()->whereIn('sample_containers.sample_id', $samples->select('samples.id'));
        isset($f['container_ids']) && $rows->whereKey($f['container_ids']);
        isset($f['location']) && $rows->where('last_location', $f['location']);
        isset($f['holder']) && ($f['holder'] === 'none' ? $rows->whereNull('holder_id') : $rows->where('holder_id', (int) $f['holder']));
        match ($f['only'] ?? null) {
            'gap' => self::gaps($rows), 'holding' => self::holdingSoon($rows), 'problems' => self::problems($rows), 'untracked' => $rows->whereNull('last_event_id'),
            'unprinted' => $rows->whereDoesntHave('codes', fn (Builder $q) => $q->where('prints', '>', 0)), default => null,
        };

        return $rows;
    }

    /** No custody gap in these statuses: not collected yet, or finished. */
    public const UNWATCHED = [SampleStatus::Planned, ...TrackedContainer::ENDED];

    /** Samples that somebody still waits for. @param  Builder<SampleContainer>  $rows */
    public static function current(Builder $rows): void
    {
        $rows->whereIn('sample_containers.sample_id', Sample::query()->select('samples.id')->whereNotIn('status', self::UNWATCHED));
    }

    /** A person has it, and nobody wrote anything down for longer than the organization allows; without any event since the collection. In storage and in a laboratory it may stay. @param  Builder<SampleContainer>  $rows */
    public static function gaps(Builder $rows): void
    {
        self::current($rows);
        $rows->where(fn (Builder $any) => $any->whereNull('custody_state')->orWhere('custody_state', CustodyState::Held));
        $since = now('UTC')->subHours(self::gapHours());
        $rows->where(fn (Builder $any) => $any->where('last_event_at', '<', $since)->orWhere(fn (Builder $q) => $q->whereNull('last_event_at')
            ->whereIn('sample_containers.sample_id', Sample::query()->select('samples.id')->whereRaw('COALESCE(collected_at, entered_at) < ?', [$since]))));
    }

    /** Ends soon, or has ended. @param  Builder<SampleContainer>  $rows */
    public static function holdingSoon(Builder $rows): void
    {
        $rows->whereIn('sample_containers.sample_id', Sample::query()->select('samples.id')->whereIn('status', SampleStatus::HOLDING)->where('holding_ends_at', '<=', now('UTC')->addHours((int) self::settings()['holding_warning_hours'])));
    }

    /** @param  Builder<SampleContainer>  $rows */
    public static function problems(Builder $rows): void
    {
        $rows->where(fn (Builder $any) => $any->whereIn('last_condition', CustodyCondition::PROBLEMS)->orWhereIn('sample_containers.sample_id', Sample::query()->select('samples.id')->whereIn('status', SampleStatus::PROBLEMS)));
    }

    public static function gapHours(): int
    {
        return (int) self::settings()['custody_gap_hours'];
    }

    /** @return array<string, mixed> */
    private static function settings(): array
    {
        return app(OrganizationSettingsService::class)->all(TenantContext::current()->organization());
    }
}
