<?php

namespace App\Models\Concerns;

/**
 * Human-readable reference codes such as CMP-0012 or APP-2026-0007.
 *
 * The code is built from the row's own id right after it is inserted, so two
 * requests sent at the same moment can never receive the same code.
 * A model using this trait defines referencePrefix().
 */
trait HasReference
{
    protected static function bootHasReference(): void
    {
        static::created(function ($model) {
            if (! $model->ref) {
                $model->ref = $model->referencePrefix().str_pad((string) $model->id, 4, '0', STR_PAD_LEFT);
                $model->saveQuietly();
            }
        });
    }

    abstract public function referencePrefix(): string;
}
