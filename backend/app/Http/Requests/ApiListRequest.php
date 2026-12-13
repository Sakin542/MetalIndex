<?php

namespace App\Http\Requests;

use App\Support\CommonRules;

/**
 * Base class for paginated list endpoints (?page=&per_page=).
 */
abstract class ApiListRequest extends ApiRequest
{
    /** @return array<string, array<int, mixed>> Filter rules of the specific endpoint. */
    abstract protected function filterRules(): array;

    public function rules(): array
    {
        return [
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', ...CommonRules::perPage()],
            ...$this->filterRules(),
        ];
    }

    /** Validated filter values, without pagination keys. */
    public function filters(): array
    {
        return collect($this->validated())->only(array_keys($this->filterRules()))->all();
    }

    public function perPage(): int
    {
        return (int) ($this->validated('per_page') ?? config('metalindex.api.per_page'));
    }
}
