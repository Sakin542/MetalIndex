<?php

namespace App\Exceptions;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Thrown when code tries to change or delete a record that is part of the
 * scientific history (approved measurements, versions, transfers, audit logs).
 * Rendered as 409 Conflict by ApiExceptionRenderer.
 */
class ImmutableRecordException extends LogicException
{
    /**
     * @param  list<string>  $columns
     */
    public static function forColumns(Model $model, array $columns): self
    {
        return new self(sprintf(
            '%s #%s is part of the scientific record; %s cannot be changed. Create a new record or version instead.',
            class_basename($model), $model->getKey(), implode(', ', $columns),
        ));
    }

    public static function forDeletion(Model $model): self
    {
        return new self(sprintf(
            '%s #%s is part of the scientific record and cannot be deleted.',
            class_basename($model), $model->getKey(),
        ));
    }
}
