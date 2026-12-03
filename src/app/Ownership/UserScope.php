<?php

namespace App\Ownership;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Global scope of every domain model: only the current owner's rows.
 * Without an owner it throws (fails closed), it never returns every row.
 */
class UserScope implements Scope
{
    /**
     * @param  Builder<Model>  $builder
     */
    public function apply(Builder $builder, Model $model): void
    {
        $builder->where($model->qualifyColumn('user_id'), Owner::requireId());
    }
}
