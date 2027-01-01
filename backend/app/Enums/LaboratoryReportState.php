<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Every allowed change of a report of a laboratory is in next(). */
enum LaboratoryReportState: string
{
    use HasLabels;

    case Draft = 'draft';
    case Received = 'received';
    case InReview = 'in_review';
    case Accepted = 'accepted';
    case Questioned = 'questioned';
    case Replaced = 'replaced';
    case Withdrawn = 'withdrawn';

    /** Somebody still has to look at it. */
    public const TO_REVIEW = [self::Received, self::InReview, self::Questioned];

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::Received, self::Withdrawn],
            self::Received => [self::InReview, self::Replaced, self::Withdrawn],
            self::InReview => [self::Accepted, self::Questioned, self::Replaced, self::Withdrawn],
            self::Questioned => [self::InReview, self::Replaced, self::Withdrawn],
            self::Accepted => [self::Questioned, self::Replaced, self::Withdrawn],
            self::Replaced, self::Withdrawn => [],
        };
    }
}
