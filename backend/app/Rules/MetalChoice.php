<?php

namespace App\Rules;

use App\Enums\MetalState;
use App\Models\HeavyMetal;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * A metal, or a list of metals, from a request. It has to be one that the organization sees:
 * a standard metal or one of its own. For something new only an active one can be chosen;
 * what was chosen before stays valid, also after the metal was archived.
 *
 * One query for a whole list: put the rule on the list, not on "list.*".
 */
final class MetalChoice implements ValidationRule
{
    /** @param  iterable<int|string|null>  $already  IDs the record has now */
    private function __construct(private readonly bool $anyState, private readonly bool $byCode, private readonly iterable $already = []) {}

    /** To be saved with a record. @param  iterable<int|string|null>  $already */
    public static function active(iterable $already = []): self
    {
        return new self(false, false, $already);
    }

    /** To look at what was recorded, e.g. in a filter. */
    public static function any(): self
    {
        return new self(true, false);
    }

    /** HeavyMetal::code(), to look at what was recorded. */
    public static function code(): self
    {
        return new self(true, true);
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if ($this->byCode) {
            is_string($value) && HeavyMetal::query()->coded($value)->exists() || $fail('The selected metal is invalid.');

            return;
        }
        // Whether each one is a number is said by the rules of the field itself.
        $ids = array_values(array_unique(array_map(intval(...), array_filter(is_array($value) ? $value : [$value], is_numeric(...)))));
        $found = HeavyMetal::query()->whereKey($ids)->get(HeavyMetal::BRIEF)->keyBy('id');
        $already = array_map(intval(...), [...$this->already]);
        foreach ($ids as $id) {
            $metal = $found->get($id);
            if ($metal === null) {
                $fail('The selected metal is invalid.');
            } elseif (! $this->anyState && $metal->state !== MetalState::Active && ! in_array($id, $already, true)) {
                $fail("{$metal->name} ({$metal->symbol}) is ".($metal->state === MetalState::Draft ? 'still a draft' : 'archived').' and cannot be chosen.');
            }
        }
    }
}
