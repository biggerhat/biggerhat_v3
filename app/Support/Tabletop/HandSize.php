<?php

namespace App\Support\Tabletop;

use App\Models\Ability;
use App\Models\Character;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\Upgrade;

/**
 * How the `hand_size` effects on a game's crews change each player's maximum hand size (Arcane Reservoir: +1 to the owner; Unseen
 * Manipulator: -1 to the opponent). Read from the abilities of each player's living models and of the upgrades attached to them, when the
 * Fate deck's state is built or a hand is refilled: a few small queries, nothing on the board's path.
 *
 * Pooling (docs/plans/vtt-terrain-and-rules.md): for one player, among the effects that do not stack only the strongest increase and the
 * strongest decrease count (so two copies of +1 are +1, and a +1 and a -1 both apply); effects that stack add in full.
 */
class HandSize
{
    /**
     * The total change to a hand limit from the effects aimed at one player.
     *
     * @param  list<array{delta: int, stacks: bool}>  $effects
     */
    public static function pool(array $effects): int
    {
        $best = 0;
        $worst = 0;
        $added = 0;
        foreach ($effects as $effect) {
            if ($effect['stacks']) {
                $added += $effect['delta'];
            } elseif ($effect['delta'] > 0) {
                $best = max($best, $effect['delta']);
            } else {
                $worst = min($worst, $effect['delta']);
            }
        }

        return $best + $worst + $added;
    }

    /**
     * The change to each player's hand limit in a game, by game_player id. A player no effect is aimed at is 0.
     *
     * @return array<int, int>
     */
    public static function deltas(Game $game): array
    {
        $members = GameCrewMember::query()
            ->where('game_id', $game->id)
            ->where('is_killed', false)
            ->get(['game_player_id', 'character_id', 'attached_upgrades']);
        $playerIds = $game->players()->pluck('id')->all();
        $deltas = array_fill_keys($playerIds, 0);
        if ($members->isEmpty()) {
            return $deltas;
        }

        $abilityEffects = fn ($q) => $q->whereNotNull('abilities.effects')->select('abilities.id', 'abilities.effects');
        $characters = Character::query()->whereIn('id', $members->pluck('character_id')->unique())->with(['abilities' => $abilityEffects])->get(['id'])->keyBy('id');
        // real upgrades only: loot cards are stored beside them with ids far above any upgrade's
        $upgradeIds = $members->flatMap(fn ($m) => collect($m->attached_upgrades ?? [])->pluck('id'))->filter(fn ($id) => is_int($id) && $id < 1_000_000_000)->unique();
        $upgrades = $upgradeIds->isEmpty() ? collect() : Upgrade::query()->whereIn('id', $upgradeIds)->with(['abilities' => $abilityEffects])->get(['id'])->keyBy('id');

        /** @var array<int, list<array{delta: int, stacks: bool}>> $aimed */
        $aimed = array_fill_keys($playerIds, []);
        foreach ($members as $member) {
            $sources = $characters->get($member->character_id)->abilities ?? collect();
            foreach (collect($member->attached_upgrades ?? [])->pluck('id') as $upgradeId) {
                $sources = $sources->concat($upgrades->get($upgradeId)->abilities ?? []);
            }
            /** @var Ability $ability */
            foreach ($sources as $ability) {
                foreach ($ability->effects as $effect) {
                    if (($effect['type'] ?? null) !== Effects::HAND_SIZE) {
                        continue;
                    }
                    $entry = ['delta' => (int) $effect['delta'], 'stacks' => (bool) ($effect['stacks'] ?? false)];
                    foreach ($playerIds as $target) {
                        if (($effect['applies_to'] ?? 'self') === 'self' ? $target === $member->game_player_id : $target !== $member->game_player_id) {
                            $aimed[$target][] = $entry;
                        }
                    }
                }
            }
        }

        foreach ($aimed as $playerId => $effects) {
            $deltas[$playerId] = self::pool($effects);
        }

        return $deltas;
    }
}
