<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Base class for every API Form Request.
 *
 * A failed validation throws ValidationException, which the central renderer
 * (App\Exceptions\ApiExceptionRenderer) turns into:
 *
 *   422 { "success": false, "message": "Validation failed", "errors": { field: [..] } }
 */
abstract class ApiRequest extends FormRequest
{
    /**
     * Authentication and authorization are enforced by route middleware
     * (auth:sanctum, verified, can:...). STEP 05 may add policy checks here.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Input value only if it is a scalar, for use inside query-building rules
     * (e.g. Rule::unique()->where()) that must never receive arrays.
     */
    protected function scalarInput(string $key, mixed $default = null): mixed
    {
        $value = $this->input($key, $default);

        return is_scalar($value) ? $value : $default;
    }
}
