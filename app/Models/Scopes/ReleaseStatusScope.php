<?php

namespace App\Models\Scopes;

use App\Enums\ReleaseStatusEnum;
use App\Support\ReleaseStatus\ReleaseAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides Beta rows from anyone who may not see them. Global on purpose: it also applies through relations, whereHas, find() and route
 * binding, so a Beta keyword on a released character quietly drops out for the public. Spoiler rows are public, so they pass.
 * Bypass it with `Model::withAllReleaseStatuses()`.
 */
class ReleaseStatusScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        if (app(ReleaseAudience::class)->canSeeBeta()) {
            return;
        }

        $builder->where($model->qualifyColumn('release_status'), '!=', ReleaseStatusEnum::Beta->value);
    }
}
