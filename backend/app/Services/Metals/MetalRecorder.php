<?php

namespace App\Services\Metals;

use App\Enums\MetalField;
use App\Models\HeavyMetal;
use App\Models\MetalValue;
use App\Models\MetalVersion;
use App\Models\User;
use App\Support\Metals\PeriodicTable;
use BackedEnum;
use Illuminate\Support\Facades\DB;

/**
 * The only way a metal is written. Together, in one transaction: the metal, its values with
 * their sources, and a version that says what changed, who did it and why.
 */
class MetalRecorder
{
    /** What a version remembers of the metal itself; the rest is in its values. */
    private const IDENTITY = ['symbol', 'name', 'name_bn', 'atomic_number', 'type', 'parent_id', 'chemical_group', 'state', 'default_units'];

    public function __construct(private readonly MetalLive $live) {}

    /**
     * Saves what changed on $metal. Without a change nothing is written.
     *
     * @param  list<array<string, mixed>>|null  $values  All values the metal has from now on (MetalValue::PARTS); null: they stay
     */
    public function save(HeavyMetal $metal, ?array $values, string $action, ?string $reason, ?User $actor): bool
    {
        return DB::transaction(function () use ($metal, $values, $action, $reason, $actor) {
            $isNew = ! $metal->exists;
            $old = $isNew ? [] : $metal->values()->get()->keyBy->key()->all();
            // Before rows(): that changes the same objects.
            $partsBefore = array_map(fn (MetalValue $v) => $v->parts(), $old);
            $new = $values === null ? $old : $this->rows($metal, $values, $old, $actor);

            if ($values !== null) {
                // The columns are what calculations and the unique rules read; they always repeat the values.
                $metal->atomic_mass = ($new['atomic_weight'] ?? null)?->value;
                $metal->cas_number = ($new['cas_number'] ?? null)?->value;
            }
            $changes = [];
            foreach ($isNew ? self::IDENTITY : array_intersect(self::IDENTITY, array_keys($metal->getDirty())) as $key) {
                [$before, $after] = [$isNew ? null : self::plain($metal->getOriginal($key)), self::plain($metal->getAttribute($key))];
                $before === $after || $changes[$key] = ['old' => $before, 'new' => $after];
            }
            foreach (array_keys([...$old, ...$new]) as $key) {
                [$before, $after] = [$partsBefore[$key] ?? null, ($new[$key] ?? null)?->parts()];
                $before === $after || $changes[$key] = ['old' => $before, 'new' => $after];
            }
            if ($changes === [] && ! $metal->isDirty() && ! $isNew) {
                return false;
            }

            $isNew || $metal->version = $metal->getRawOriginal('version') + 1; // also when only a value changed
            $metal->save();
            foreach (array_diff_key($old, $new) as $gone) {
                $gone->delete();
            }
            foreach ($new as $row) {
                $row->heavy_metal_id = $metal->id;
                $row->save();
            }
            $metal->unsetRelation('values');

            MetalVersion::query()->create([
                'heavy_metal_id' => $metal->id, 'version' => $metal->version, 'action' => $action, 'changes' => $changes, 'reason' => $reason, 'created_by' => $actor?->id,
                'snapshot' => [...array_map(self::plain(...), $metal->only(self::IDENTITY)), 'values' => array_map(fn (MetalValue $v) => $v->parts(), array_values($new))],
            ]);
            $this->live->metal($metal, $action);

            return true;
        });
    }

    /**
     * Values that did not change keep who checked them and when.
     *
     * @param  list<array<string, mixed>>  $values
     * @param  array<string, MetalValue>  $old
     * @return array<string, MetalValue>
     */
    private function rows(HeavyMetal $metal, array $values, array $old, ?User $actor): array
    {
        $values = array_filter($values, fn (array $v) => $v['field'] !== MetalField::AtomicNumber->value);
        if ($metal->atomic_number !== null && ! $metal->isForm() && PeriodicTable::number($metal->symbol) === $metal->atomic_number) {
            $values[] = ['field' => MetalField::AtomicNumber->value, 'value' => (string) $metal->atomic_number, ...PeriodicTable::SOURCE, 'by_table' => true];
        }
        $rows = [];
        foreach ($values as $value) {
            $row = new MetalValue([...array_intersect_key($value, array_flip(MetalValue::PARTS)), 'subject' => $value['subject'] ?? '', 'unit' => MetalField::from($value['field'])->unit()]);
            $sourced = $row->source_name !== null;
            $sourced ? $row->checked_on ??= today() : $row->checked_on = null;
            $same = $old[$row->key()] ?? null;
            if ($same === null || $same->parts() !== $row->parts()) {
                $row->checked_by = $sourced && ! isset($value['by_table']) ? $actor?->id : null;
                $row->checked_by_name = match (true) {
                    ! $sourced => null,
                    isset($value['by_table']) => 'MetalIndex, by the table of elements',
                    default => $actor?->name ?? 'MetalIndex release, see METALS.md',
                };
                $same === null ? $same = $row : $same->fill([...$row->parts(), 'checked_by' => $row->checked_by, 'checked_by_name' => $row->checked_by_name]);
            }
            $rows[$row->key()] = $same;
        }

        return $rows;
    }

    private static function plain(mixed $value): mixed
    {
        return $value instanceof BackedEnum ? $value->value : $value;
    }
}
