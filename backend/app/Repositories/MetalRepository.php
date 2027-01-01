<?php

namespace App\Repositories;

use App\Enums\MetalField;
use App\Models\HeavyMetal;
use App\Support\Tenancy\TenantContext;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;

/**
 * Lists of metals. Inside an organization: the standard metals and its own, in the order the
 * organization chose. Outside of one: only the standard metals.
 */
class MetalRepository
{
    /** @param  array<string, mixed>  $filters  ListMetalsRequest  @param  (callable(): list<int>)|null  $used  IDs of the metals in use, asked only for that filter */
    public function paginate(array $filters, int $perPage, ?callable $used = null): LengthAwarePaginator
    {
        return $this->query($filters, $used)->paginate($perPage)->withQueryString();
    }

    /** @return Builder<HeavyMetal> */
    public function query(array $filters = [], ?callable $used = null): Builder
    {
        $given = fn (string $key) => ($filters[$key] ?? null) !== null;
        $yes = fn (string $key) => filter_var($filters[$key], FILTER_VALIDATE_BOOL);
        $organization = TenantContext::current()->id();

        return HeavyMetal::query()->select('heavy_metals.*')
            ->with(['values', 'parent:'.implode(',', HeavyMetal::BRIEF), 'verifier:id,name'])->withCount('standardLimits')
            ->when($given('search'), function (Builder $query) use ($filters) {
                $term = '%'.addcslashes(trim($filters['search']), '%_\\').'%';
                $query->where(fn (Builder $q) => $q->where('symbol', 'like', $term)->orWhere('name', 'like', $term)->orWhere('name_bn', 'like', $term)->orWhere('cas_number', 'like', $term));
            })
            ->when($given('is_active'), fn (Builder $q) => $q->where('is_active', $yes('is_active')))
            ->when($given('list'), fn (Builder $q) => $filters['list'] === 'standard' ? $q->whereNull('heavy_metals.organization_id') : $q->whereNotNull('heavy_metals.organization_id'))
            ->when($given('type'), fn (Builder $q) => $q->where('type', $filters['type']))
            ->when($given('state'), fn (Builder $q) => $q->where('state', $filters['state']))
            ->when($given('verified'), fn (Builder $q) => $yes('verified')
                ? $q->where(fn (Builder $q) => $q->whereNull('heavy_metals.organization_id')->orWhereNotNull('verified_at'))
                : $q->whereNotNull('heavy_metals.organization_id')->whereNull('verified_at'))
            ->when($given('missing'), fn (Builder $q) => $this->missing($q, $filters['missing']))
            ->when($given('in_use') && $used !== null, fn (Builder $q) => $yes('in_use') ? $q->whereKey($used()) : $q->whereKeyNot($used()))
            ->when($organization !== null, fn (Builder $q) => $q
                ->leftJoin('organization_metals as chosen', fn ($join) => $join->on('chosen.heavy_metal_id', '=', 'heavy_metals.id')->where('chosen.organization_id', $organization))
                ->when($given('favourite') && $yes('favourite'), fn (Builder $q) => $q->where('chosen.is_favourite', true))
                ->orderByRaw('chosen.position IS NULL')->orderBy('chosen.position'))
            ->inOrder();
    }

    /** "any", or the name of one value that has no source yet. @param  Builder<HeavyMetal>  $query */
    private function missing(Builder $query, string $what): void
    {
        $without = fn (Builder $q, MetalField $field) => $q->whereDoesntHave('values', fn (Builder $v) => $v->where('field', $field->value)->whereNotNull('source_name'));
        $query->where(function (Builder $any) use ($what, $without) {
            foreach (MetalField::cases() as $field) {
                if ($what === 'any' || $what === $field->value) {
                    // A form is not an element, so it has no atomic number to miss.
                    $any->orWhere(fn (Builder $q) => $without($q, $field)->when($field === MetalField::AtomicNumber, fn (Builder $q) => $q->whereNull('parent_id')));
                }
            }
        });
    }
}
