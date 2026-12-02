<?php

namespace App\Support\Tabletop;

use App\Models\Character;
use App\Models\Upgrade;
use App\Support\Campaign\CrewCardUpgradeMatcher;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Collection;

/**
 * A crew upgrade does not reach every model: each of its abilities, actions and triggers carries a restriction on the card ("Friendly
 * Gamin models gain...", "Friendly unique EVS models gain..."), stored on the `upgradeables` pivot. This keeps only the ones that apply to a
 * given model, as a copy of the upgrade that {@see CardEffects::for()} and {@see TerrainDefaults::for()} can read like any other.
 *
 * The rule is {@see CrewCardUpgradeMatcher} (the Campaign's), fed with the upgrade's own keywords as the crew's keyword. An entry with no
 * restriction is read as the master's own (the card says nothing wider), and one the matcher cannot place does not apply.
 */
class CrewUpgradeScope
{
    /**
     * What a model needs loaded to be tested: its keywords and characteristics (and size and station, which are columns).
     *
     * @return array<string, \Closure(Relation<*, *, *>): mixed>
     */
    public static function characterWith(): array
    {
        return [
            'keywords' => fn ($q) => $q->select('keywords.id', 'keywords.name'),
            'characteristics' => fn ($q) => $q->select('characteristics.id', 'characteristics.name'),
        ];
    }

    /** The relations a crew upgrade needs loaded: the cards, with their restrictions, and the upgrade's own keywords. */
    public static function upgradeWith(): array
    {
        return [...CardEffects::withUpgrade(), 'keywords' => fn ($q) => $q->select('keywords.id', 'keywords.name')];
    }

    /** The crew upgrade as it applies to this model (its cards that qualify), or null if none do. */
    public static function for(Upgrade $upgrade, Character $character, bool $isMaster): ?Upgrade
    {
        $crewKeywords = $upgrade->keywords->pluck('name')->all();
        $modelKeywords = $character->keywords->pluck('name')->all();
        $characteristics = $character->characteristics->pluck('name')->all();
        $station = $character->station?->value;

        $applies = fn ($card) => ($restriction = $card->pivot->restriction ?? null) === null
            ? $isMaster
            : CrewCardUpgradeMatcher::matches($restriction, $crewKeywords, $modelKeywords, $characteristics, $station, $character->size, 'hire');

        $scoped = $upgrade->replicate();
        $scoped->setRelation('abilities', $upgrade->abilities->filter($applies)->values());
        $scoped->setRelation('actions', $upgrade->actions->filter($applies)->values());
        $scoped->setRelation('triggers', $upgrade->triggers->filter($applies)->values());

        return $scoped->abilities->isEmpty() && $scoped->actions->isEmpty() && $scoped->triggers->isEmpty() ? null : $scoped;
    }

    /**
     * @param  Collection<int, Upgrade|null>  $upgrades
     * @return list<Upgrade>
     */
    public static function compact(Collection $upgrades): array
    {
        return $upgrades->filter()->values()->all();
    }
}
