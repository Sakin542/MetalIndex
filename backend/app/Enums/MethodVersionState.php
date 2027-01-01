<?php

namespace App\Enums;

use App\Enums\Concerns\HasLabels;

/** Every allowed change of a version of a laboratory method is in next(). */
enum MethodVersionState: string
{
    use HasLabels;

    case Draft = 'draft';
    case InReview = 'in_review';
    case Approved = 'approved';
    case Replaced = 'replaced';

    /** What people outside the laboratory see. */
    public const FINISHED = [self::Approved, self::Replaced];

    /** @return list<self> */
    public function next(): array
    {
        return match ($this) {
            self::Draft => [self::InReview],
            self::InReview => [self::Approved, self::Draft],
            self::Approved => [self::Replaced],
            self::Replaced => [],
        };
    }
}
