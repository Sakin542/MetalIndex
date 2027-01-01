<?php

namespace App\Enums;

enum CustodyProblemKind: string
{
    case Gap = 'gap';
    case NotAccepted = 'not_accepted';
    case Late = 'late';
    case BrokenSeal = 'broken_seal';
    case Temperature = 'temperature';
    case TimeOrder = 'time_order';
    case HolderConflict = 'holder_conflict';
    case Condition = 'condition';
    case Missing = 'missing';
    case Unexpected = 'unexpected';
    case Rejected = 'rejected';
    case Accepted = 'accepted_problem';

    public function label(): string
    {
        return match ($this) {
            self::Gap => 'Custody gap', self::NotAccepted => 'Not accepted in time', self::Late => 'Transfer is late', self::BrokenSeal => 'Seal problem', self::Temperature => 'Temperature outside the range',
            self::TimeOrder => 'Times in the wrong order', self::HolderConflict => 'Holder conflict', self::Condition => 'Damaged or leaking', self::Missing => 'Container missing',
            self::Unexpected => 'Unexpected container', self::Rejected => 'Rejected by the laboratory', self::Accepted => 'Accepted with a problem',
        };
    }
}
