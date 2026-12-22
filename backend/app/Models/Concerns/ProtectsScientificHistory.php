<?php

namespace App\Models\Concerns;

use App\Exceptions\ImmutableRecordException;

/**
 * Makes a model append-only or partially immutable at the Eloquent level.
 *
 * By default nothing may change after creation and nothing may be deleted.
 * A model can open specific columns (mutableColumns) or lock only after a
 * condition (historyIsLocked / deletionIsLocked), e.g. once approved.
 *
 * Mass query-builder updates (Model::where()->update()) bypass model events;
 * application code must use model instances for these tables.
 */
trait ProtectsScientificHistory
{
    public static function bootProtectsScientificHistory(): void
    {
        static::updating(function (self $model) {
            if (! $model->historyIsLocked()) {
                return;
            }

            $blocked = array_values(array_diff(
                array_keys($model->getDirty()),
                [...$model->mutableColumns(), $model->getUpdatedAtColumn()],
            ));

            if ($blocked !== []) {
                throw ImmutableRecordException::forColumns($model, $blocked);
            }
        });

        static::deleting(function (self $model) {
            if ($model->deletionIsLocked()) {
                throw ImmutableRecordException::forDeletion($model);
            }
        });
    }

    /**
     * Columns that may still change while the history is locked.
     *
     * @return list<string>
     */
    protected function mutableColumns(): array
    {
        return [];
    }

    /** Whether the record's protected columns are currently frozen. */
    protected function historyIsLocked(): bool
    {
        return true;
    }

    protected function deletionIsLocked(): bool
    {
        return true;
    }
}
