<?php

namespace App\Services\Metals;

use App\Enums\MetalState;
use App\Models\HeavyMetal;
use App\Models\MetalVersion;
use App\Models\User;
use App\Support\Metals\StandardMetals;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Brings the standard metals of this release into the database. Safe to run any number of
 * times: metals that exist are found by CAS number and symbol and keep their ID and name,
 * what a person changed is never written over, and a second run changes nothing.
 */
class MetalInstaller
{
    public function __construct(private readonly MetalRecorder $recorder) {}

    /** @return list<string> What was done, in words; empty: everything was there already */
    public function run(?User $checker = null): array
    {
        return TenantContext::current()->platform(fn () => DB::transaction(function () use ($checker) {
            $report = [];
            $ids = [];
            foreach (StandardMetals::all() as $data) {
                $metal = $this->find($data['symbol'], collect($data['values'])->firstWhere('field', 'cas_number')['value']);
                $parent = $data['parent'] === null ? null : $ids[$data['parent']];
                [$changed, $kept] = $this->install($metal, [...$data, 'parent_id' => $parent], $checker);
                $ids[$data['symbol']] = $metal->id;
                $changed && $report[] = "{$data['symbol']}: ".($metal->version === 1 ? 'added' : "updated to version {$metal->version}");
                $kept === [] || $report[] = "{$data['symbol']}: kept what a person had changed (".implode(', ', $kept).')';
            }

            return $report;
        }));
    }

    /** Two entries that could both be this metal are never merged: a person has to look at them. */
    private function find(string $symbol, string $cas): HeavyMetal
    {
        $found = HeavyMetal::query()->with('values')->where(fn ($q) => $q->where('symbol', $symbol)->orWhere('cas_number', $cas))->orderBy('id')->get();
        $found->count() > 1 && throw new RuntimeException("Two standard metals look like {$symbol} ({$cas}): ".$found->map(fn (HeavyMetal $m) => "ID {$m->id} {$m->name} ({$m->symbol}, {$m->cas_number})")->implode(' and ').'. Nothing was changed. Decide which one is right first.');

        return $found->first() ?? new HeavyMetal;
    }

    /** @param  array<string, mixed>  $data  @return array{bool, list<string>} */
    private function install(HeavyMetal $metal, array $data, ?User $checker): array
    {
        $byPeople = $metal->exists ? $metal->versions()->where('action', '!=', MetalVersion::RELEASE)->get()->flatMap(fn (MetalVersion $v) => array_keys($v->changes))->unique()->all() : [];
        $values = collect($data['values'])->keyBy(fn (array $v) => rtrim("{$v['field']}: {$v['subject']}", ': '));
        $kept = [];

        if ($metal->exists) {
            // Before sources were kept nobody noted who typed a weight; one that MetalIndex never shipped came from a person.
            $typed = $metal->atomic_mass !== null && ! $metal->values->contains(fn ($v) => $v->field->value === 'atomic_weight') && $metal->atomic_mass !== StandardMetals::OLD_WEIGHTS[$data['symbol']];
            $typed && $byPeople[] = 'atomic_weight';
            foreach ($metal->values as $own) {
                if (in_array($own->key(), $byPeople, true) || ! $values->has($own->key())) {
                    $values[$own->key()] = $own->parts();
                }
            }
            foreach ($byPeople as $key) {
                if ($values->has($key) && ! $metal->values->contains(fn ($v) => $v->key() === $key)) {
                    $typed && $key === 'atomic_weight' ? $values[$key] = ['field' => $key, 'value' => rtrim(rtrim($metal->atomic_mass, '0'), '.')] : $values->forget($key); // a person removed it
                }
                $kept[] = $key;
            }
        }
        foreach (['symbol', 'name', 'name_bn', 'atomic_number', 'type', 'chemical_group', 'parent_id', 'default_units'] as $key) {
            // Of an entry that was there before, only what is empty is filled in.
            if (! $metal->exists || ($metal->getAttribute($key) === null && ! in_array($key, $byPeople, true))) {
                $metal->setAttribute($key, $data[$key]);
            }
        }
        $metal->exists || $metal->state = MetalState::Active;

        return [$this->recorder->save($metal, $values->values()->all(), MetalVersion::RELEASE, 'Values and sources of MetalIndex, see METALS.md', $checker), $kept];
    }
}
