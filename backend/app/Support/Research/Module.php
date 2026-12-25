<?php

namespace App\Support\Research;

use App\Support\Projects\ProjectAccess;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** How one kind of research record is listed, checked and saved. The list of them: ResearchModules. */
final readonly class Module
{
    /**
     * @param  class-string<Model>  $model
     * @param  list<string>  $with  Relations sent along
     * @param  list<string>  $search  Columns, or relation.column
     * @param  list<string>  $filters  Columns that can be filtered by an exact value
     * @param  Closure(?Model): array<string, mixed>  $rules  For a new record; on update every field is optional
     * @param  list<string>  $fixed  Fields that never change after creation
     * @param  array{0: string, 1: string}|null  $code  [column, prefix]: made up when it is left empty
     * @param  (Closure(Builder, ProjectAccess): void)|null  $limit  What else is hidden from some people
     * @param  string|null  $author  Column that gets the signed-in person
     */
    public function __construct(
        public string $model,
        public string $label,
        public array $with,
        public array $search,
        public array $filters,
        public Closure $rules,
        public array $fixed = [],
        public ?array $code = null,
        public ?Closure $limit = null,
        public ?string $author = null,
    ) {}

    public function key(): string
    {
        return (new $this->model)->getMorphClass();
    }

    /** Whether the records follow a project (laboratories belong to the organization). */
    public function inProject(): bool
    {
        return method_exists($this->model, 'projectId');
    }

    /** Everything of this kind that the person can see now. */
    public function query(ProjectAccess $access): Builder
    {
        return $this->model::query()
            ->when($this->inProject(), fn (Builder $q) => $q->visibleTo($access->user))
            ->when($this->limit !== null, fn (Builder $q) => ($this->limit)($q, $access));
    }

    /** The next free code, e.g. S-0007. Archived records keep theirs. */
    public function nextCode(): string
    {
        [$column, $prefix] = $this->code;
        $query = fn () => $this->model::query()->when(method_exists($this->model, 'trashed'), fn (Builder $q) => $q->withTrashed());

        for ($number = $query()->count() + 1; ; $number++) {
            $code = sprintf('%s-%04d', $prefix, $number);

            if ($query()->where($column, $code)->doesntExist()) {
                return $code;
            }
        }
    }
}
