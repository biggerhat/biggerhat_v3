<?php

namespace App\Support\Tabletop;

use App\Models\Character;
use App\Models\Upgrade;
use Illuminate\Database\Eloquent\Relations\Relation;

/**
 * What a model's card lets the tabletop offer, read from the `effects` on its abilities, actions and triggers (App\Support\Tabletop\Effects),
 * ready to put on its token when the model is added to a table, so the board never reads a card while you play.
 *
 * - `moves`: what changes a move: terrain it ignores, Sp it gains or loses, models or height it passes. `scope` activation/action ones are
 *   offered as a choice for the move being made; `always` ones (`auto`) are applied without asking. Terrain it always ignores is not
 *   here: that is {@see TerrainDefaults}.
 * - `auras`: an area around the model that is terrain (Storm of Steel: 2" of hazardous terrain), offered as an aura to add. Only the traits an
 *   aura can carry are kept; an ability that creates blocking or impassable terrain is left to the text.
 */
class CardEffects
{
    /** The aura traits the board supports (App\Support\Tabletop and lib/tabletop/geometry.ts AURA_TRAITS). */
    private const AURA_TRAITS = ['concealing', 'dense', 'hazardous', 'severe'];

    /**
     * The relations a character needs loaded to be read without queries. Only the columns used.
     *
     * @return array<string, \Closure(Relation<*, *, *>): mixed>
     */
    public static function with(): array
    {
        return [
            'abilities' => fn ($q) => $q->select('abilities.id', 'abilities.name', 'abilities.description', 'abilities.effects'),
            'actions' => fn ($q) => $q->select('actions.id', 'actions.name', 'actions.effects'),
            'actions.triggers' => fn ($q) => $q->select('triggers.id', 'triggers.name', 'triggers.effects'),
        ];
    }

    /**
     * The relations an upgrade needs loaded to be read without queries (`Upgrade::with(CardEffects::withUpgrade())`): the same cards a character has.
     *
     * @return array<string, \Closure(Relation<*, *, *>): mixed>
     */
    public static function withUpgrade(): array
    {
        return [
            ...self::with(),
            'triggers' => fn ($q) => $q->select('triggers.id', 'triggers.name', 'triggers.effects'),
        ];
    }

    /**
     * @param  iterable<Upgrade>  $upgrades  Upgrades on the model (loaded with {@see withUpgrade()}): what their abilities, actions and triggers
     *                                       say counts like the model's own.
     * @return array{moves: list<array{id: string, source: string, scope: string, traits: list<string>, speed: int, during: string, passes: list<string>, auto: bool}>, auras: list<array{id: string, source: string, radius: float, traits: list<string>, friendly_immune: bool}>}
     */
    public static function for(Character $character, iterable $upgrades = []): array
    {
        $moves = [];
        $auras = [];

        $read = function (string $kind, $card, bool $canCreate) use (&$moves, &$auras) {
            foreach ($card->effects as $i => $effect) {
                $id = "{$kind}{$card->id}-{$i}";
                $type = $effect['type'] ?? null;
                $scope = $effect['scope'] ?? 'always';
                $move = ['id' => $id, 'source' => $card->name, 'scope' => $scope, 'traits' => [], 'speed' => 0, 'during' => 'both', 'passes' => [], 'auto' => $scope === 'always'];
                if ($type === Effects::IGNORES_TERRAIN && $scope !== 'always') {
                    $moves[] = ['traits' => array_values($effect['traits'] ?? [])] + $move;
                } elseif ($type === Effects::SPEED) {
                    $moves[] = ['speed' => (int) ($effect['delta'] ?? 0), 'during' => $effect['during'] ?? 'both'] + $move;
                } elseif ($type === Effects::IGNORES_MOVEMENT) {
                    $moves[] = ['passes' => array_values($effect['passes'] ?? [])] + $move;
                }
                if ($canCreate && ($effect['type'] ?? null) === Effects::CREATES_TERRAIN) {
                    $traits = array_values(array_intersect(self::AURA_TRAITS, $effect['traits'] ?? []));
                    if ($traits !== []) {
                        $auras[] = ['id' => $id, 'source' => $card->name, 'radius' => (float) $effect['radius'], 'traits' => $traits, 'friendly_immune' => (bool) ($effect['friendly_immune'] ?? false)];
                    }
                }
            }
        };

        foreach ($character->abilities as $ability) {
            $read('a', $ability, true);
        }
        foreach ($character->actions as $action) {
            $read('c', $action, false);
            foreach ($action->triggers as $trigger) {
                $read('t', $trigger, false);
            }
        }

        foreach ($upgrades as $upgrade) {
            foreach ($upgrade->abilities as $ability) {
                $read('ua', $ability, true);
            }
            foreach ($upgrade->actions as $action) {
                $read('uc', $action, false);
                foreach ($action->triggers as $trigger) {
                    $read('ut', $trigger, false);
                }
            }
            foreach ($upgrade->triggers as $trigger) {
                $read('ux', $trigger, false);
            }
        }

        return ['moves' => $moves, 'auras' => $auras];
    }

    /**
     * The hand-size effects on a model's abilities and its upgrades' (Arcane Reservoir: +1 to the owner), for the sandbox's practice deck,
     * which has no game to read them from. A game reads them itself ({@see HandSize::deltas()}).
     *
     * @param  iterable<Upgrade>  $upgrades
     * @return list<array{delta: int, applies_to: string, stacks: bool}>
     */
    public static function handSize(Character $character, iterable $upgrades = []): array
    {
        $sources = collect($character->abilities);
        foreach ($upgrades as $upgrade) {
            $sources = $sources->concat($upgrade->abilities);
        }

        return $sources
            ->flatMap(fn ($ability) => collect($ability->effects ?? []))
            ->filter(fn ($effect) => ($effect['type'] ?? null) === Effects::HAND_SIZE)
            ->map(fn ($effect) => ['delta' => (int) $effect['delta'], 'applies_to' => $effect['applies_to'] ?? 'self', 'stacks' => (bool) ($effect['stacks'] ?? false)])
            ->values()
            ->all();
    }

    /** Whether there is anything to offer: the board skips the section (and the payload) when there is not. */
    public static function isEmpty(array $effects): bool
    {
        return $effects['moves'] === [] && $effects['auras'] === [];
    }
}
