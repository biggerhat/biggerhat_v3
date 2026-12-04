<?php

namespace App\Models\Scopes;

use App\Enums\ReleaseStatusEnum;
use App\Support\ReleaseStatus\ReleaseAudience;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Scope;

/**
 * Hides Beta rows from anyone who may not see them, and Spoiler rows from a public API caller who did not ask for them. Global on purpose: it also applies through relations, whereHas, find() and route
 * binding, so a Beta keyword on a released character quietly drops out for the public. On the site Spoiler rows are public, so they pass.
 * Bypass it with `Model::withAllReleaseStatuses()`.
 */
class ReleaseStatusScope implements Scope
{
    public function apply(Builder $builder, Model $model): void
    {
        $audience = app(ReleaseAudience::class);

        $hidden = [];
        if (! $audience->canSeeBeta()) {
            $hidden[] = ReleaseStatusEnum::Beta->value;
        }
        if (! $audience->canSeeSpoiler()) {
            $hidden[] = ReleaseStatusEnum::Spoiler->value;
        }

        if ($hidden !== []) {
            $builder->whereNotIn($model->qualifyColumn('release_status'), $hidden);
        }
    }
}
