<?php

namespace App\Models\Scopes;

use App\Support\OfficeScope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/** Limits a model to the signed-in person's office (see OfficeScope). */
class OfficeOwned implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        OfficeScope::apply($builder, $model->getTable().'.office_id');
    }
}
