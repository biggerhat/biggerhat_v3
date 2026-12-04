<?php

namespace App\Services\ReleaseStatus;

use App\Enums\ReleaseStatusEnum;
use App\Models\Action;
use App\Models\Character;
use App\Models\Contracts\ReleaseStatusContent;
use App\Models\Scopes\ReleaseStatusScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * What an item brings with it. A character is not much use without its miniatures, abilities, actions (and their triggers), keywords,
 * upgrades, tokens and markers, so promoting it offers to promote whatever of those is less released than the target.
 */
class ReleaseDependencies
{
    /**
     * Related items that are less released than $to, each once, in the order they should be promoted (the things an item needs first).
     *
     * @return Collection<int, Model>
     */
    public function lessReleased(Model $model, ReleaseStatusEnum $to): Collection
    {
        $found = collect();

        foreach ($this->related($model) as $relation) {
            foreach ($relation->withoutGlobalScope(ReleaseStatusScope::class)->get() as $item) {
                $found->put($item::class.':'.$item->getKey(), $item);
            }
        }

        $lessReleased = collect();
        foreach ($found as $item) {
            if ($item instanceof ReleaseStatusContent && $item->releaseStatus()->rank() < $to->rank()) {
                $lessReleased->push($item);
            }
        }

        return $lessReleased;
    }

    /** @return list<Relation<Model, Model, mixed>> */
    private function related(Model $model): array
    {
        if ($model instanceof Character) {
            $relations = [
                $model->miniatures(), $model->keywords(), $model->abilities(), $model->actions(),
                $model->upgrades(), $model->tokens(), $model->markers(),
            ];
            // An action's triggers belong with it.
            foreach ($model->actions()->withoutGlobalScope(ReleaseStatusScope::class)->get() as $action) {
                if (! $action instanceof Action) {
                    continue;
                }
                $relations[] = $action->triggers();
            }

            return $relations;
        }

        if ($model instanceof Action) {
            return [$model->triggers()];
        }

        return [];
    }
}
