<?php

namespace App\Support\Custody;

use App\Enums\CustodyEventType as Type;
use App\Enums\CustodyState as State;

/**
 * The one place that says which custody event may follow in which state, and what a container
 * is like afterwards. Who may do it is decided by the services.
 */
final class CustodyRules
{
    /** What is worked out from the events of a container, before the first one. */
    public const START = [
        'custody_state' => null, 'holder_id' => null, 'storage_place_id' => null, 'outside_holder' => null, 'laboratory_id' => null, 'was_sent' => false, 'open_transfer_id' => null, 'on_hold' => false,
        'last_location' => null, 'last_condition' => null, 'last_event_at' => null,
    ];

    private const ACTIVE = [State::Held, State::Stored, State::Received, State::Rejected];

    /**
     * Event => the states it may follow; null in a list: no event yet.
     *
     * @return list<?State>
     */
    public static function after(Type $type): array
    {
        return match ($type) {
            Type::Collected, Type::SubSampled => [null],
            Type::Taken, Type::Moved, Type::Stored => [null, ...self::ACTIVE],
            Type::Checked, Type::Sealed => [null, ...self::ACTIVE, State::InAnalysis],
            Type::Sent, Type::PickedUp, Type::Accepted, Type::Refused, Type::Cancelled, Type::Missing, Type::Received, Type::Rejected => self::ACTIVE,
            Type::AnalysisStarted => [State::Received],
            Type::AnalysisReturned, Type::UsedUp => [State::InAnalysis],
            Type::HoldSet, Type::HoldReleased => [null, ...self::ACTIVE, State::InAnalysis, State::UsedUp],
            Type::Lost => [null, ...self::ACTIVE, State::InAnalysis],
            Type::Disposed => [...self::ACTIVE, State::UsedUp],
        };
    }

    /** Only while the container is in a sent transfer. All others are refused then: it is locked. */
    private const IN_TRANSFER = [Type::PickedUp, Type::Accepted, Type::Refused, Type::Cancelled, Type::Missing, Type::Received, Type::Rejected];

    /** Why this event cannot follow now; NULL when it can. @param  array<string, mixed>  $now  See START */
    public static function refuse(Type $type, array $now, ?string $transfer = null): ?string
    {
        $state = $now['custody_state'];
        $state = $state === null || $state instanceof State ? $state : State::from($state);
        $locked = $now['open_transfer_id'] !== null;
        $needs = in_array($type, self::IN_TRANSFER, true);

        return match (true) {
            ! in_array($state, self::after($type), true) => $state === null ? 'This container has no custody event yet. Record who has it first.' : "\"{$type->label()}\" is not possible: this container is {$state->label()}.",
            $locked && ! $needs && $type !== Type::Lost => 'This container is locked in '.($transfer === null ? 'a sent transfer' : "the transfer {$transfer}").'. It must be accepted, refused or cancelled first.',
            ! $locked && $needs => 'This container is not in a sent transfer.',
            default => null,
        };
    }

    /**
     * The container after one event.
     *
     * @param  array<string, mixed>  $now  See START
     * @param  array<string, mixed>  $e  The columns of the event
     * @return array<string, mixed>
     */
    public static function apply(array $now, array $e): array
    {
        $type = $e['type'] instanceof Type ? $e['type'] : Type::from($e['type']);
        $state = $now['custody_state'] instanceof State ? $now['custody_state']->value : $now['custody_state'];
        $atLaboratory = ($e['laboratory_id'] ?? null) ?? $now['laboratory_id'];
        // The state of somebody or a place having it. A rejected one stays rejected wherever it lies.
        $rest = fn (?int $laboratory, bool $inPlace) => match (true) {
            $state === State::Rejected->value && $laboratory !== null => $state,
            $laboratory !== null => State::Received->value,
            default => $inPlace ? State::Stored->value : State::Held->value,
        };
        $with = fn (?int $person, ?int $place = null, ?string $outside = null) => ['holder_id' => $person, 'storage_place_id' => $place, 'outside_holder' => $outside];
        $to = $e['to_user_id'] ?? null;
        $place = $e['storage_place_id'] ?? null;
        $by = (int) $e['user_id'];

        $change = match ($type) {
            Type::Collected => ['custody_state' => State::Held->value, ...$with($to ?? $by)],
            // Back from somebody outside: to the laboratory that the entry names, or to the team.
            Type::Taken => ($now['outside_holder'] !== null
                ? ['custody_state' => $rest($e['laboratory_id'] ?? null, false), 'laboratory_id' => $e['laboratory_id'] ?? null] : ['custody_state' => $rest($now['laboratory_id'], false)]) + $with($by),
            Type::Moved => $now['holder_id'] === null && $now['storage_place_id'] === null ? ['custody_state' => $rest($now['laboratory_id'], false), ...$with($by)] : [],
            // Without a place that is set up, the person stays responsible and the text says where it is.
            Type::Stored => ['custody_state' => $rest($now['laboratory_id'], true), ...$with($place === null ? ($now['holder_id'] ?? $by) : null, $place)],
            Type::Sent => ['open_transfer_id' => $e['sample_transfer_id']],
            Type::PickedUp => $with(null, null, $e['outside_holder']),
            Type::Accepted => ['open_transfer_id' => null, 'laboratory_id' => $e['laboratory_id'] ?? null, 'custody_state' => $rest($e['laboratory_id'] ?? null, $place !== null), ...$with($to, $place)],
            Type::Received, Type::Rejected => ['open_transfer_id' => null, 'laboratory_id' => $e['laboratory_id'] ?? null, 'was_sent' => true, 'custody_state' => $type->value, ...$with($to, $place, $e['outside_holder'] ?? null)],
            Type::Refused, Type::Cancelled => ['open_transfer_id' => null],
            Type::AnalysisStarted => ['custody_state' => State::InAnalysis->value, ...$with($by)],
            Type::AnalysisReturned => ['custody_state' => State::Received->value, ...$with($by)],
            Type::UsedUp => ['custody_state' => State::UsedUp->value, ...$with(null)],
            Type::SubSampled => ['laboratory_id' => $atLaboratory, 'custody_state' => $atLaboratory === null ? State::Held->value : State::Received->value, 'was_sent' => $atLaboratory !== null, ...$with($by)],
            Type::HoldSet => ['on_hold' => true],
            Type::HoldReleased => ['on_hold' => false],
            Type::Lost, Type::Disposed => ['custody_state' => $type->value, 'open_transfer_id' => null, 'on_hold' => false, ...$with(null)],
            Type::Checked, Type::Sealed, Type::Missing => [],
        };

        return [...$now, ...$change,
            'last_location' => $e['location'] ?? $now['last_location'], 'last_condition' => $e['condition'] ?? $now['last_condition'], 'last_event_at' => $e['occurred_at'],
        ];
    }

    /**
     * The container after all of its events. Late ones belong to the history and change nothing;
     * a correction is put in the place of the entry it corrects.
     *
     * @param  list<array<string, mixed>>  $events  By sequence
     * @return array<string, mixed>
     */
    public static function replay(array $events): array
    {
        $fixes = [];
        foreach ($events as $e) {
            $e['corrects_id'] === null || $fixes[$e['corrects_id']] = $e; // the newest one of each
        }
        $now = self::START;
        foreach ($events as $e) {
            if ($e['corrects_id'] !== null || $e['is_late'] || ($fixes[$e['id']]['did_not_happen'] ?? false)) {
                continue;
            }
            $fix = $fixes[$e['id']] ?? [];
            foreach (['location', 'condition', 'to_user_id'] as $column) {
                $e[$column] = $fix[$column] ?? $e[$column] ?? null;
            }
            ($fix['type'] ?? null) === Type::Collected->value && $e['occurred_at'] = $fix['occurred_at'];
            $now = self::apply($now, $e);
        }

        return $now;
    }
}
