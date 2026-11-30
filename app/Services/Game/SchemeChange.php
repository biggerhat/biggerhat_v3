<?php

namespace App\Services\Game;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameTurn;
use App\Models\Scheme;

/**
 * Correcting the scheme a player goes on holding (a wrong pick on the Submit Turn screen). The choices are the player's current pool and, when the
 * last submitted turn switched schemes, the follow-ups of the scheme that turn started with (what they should have been offered).
 */
class SchemeChange
{
    /** The player's latest turn, if it is this turn or the one just finished and it switched to the scheme they now hold. */
    public function switchedTurn(Game $game, GamePlayer $player): ?GameTurn
    {
        $turn = GameTurn::where('game_id', $game->id)->where('game_player_id', $player->id)
            ->where('turn_number', '>=', $game->current_turn - 1)->orderByDesc('turn_number')->first();

        return $turn && $turn->next_scheme_id && $turn->scheme_id && $player->current_scheme_id === $turn->next_scheme_id ? $turn : null;
    }

    /** @return list<int> */
    public function allowedIds(Game $game, GamePlayer $player): array
    {
        $allowed = $player->scheme_pool ?? [];
        if ($turn = $this->switchedTurn($game, $player)) {
            $allowed = array_merge($allowed, $this->followUpIds(Scheme::find($turn->scheme_id)));
        }

        return array_values(array_unique($allowed));
    }

    /** @return list<int> */
    public function followUpIds(?Scheme $scheme): array
    {
        return $scheme ? array_values(array_filter([
            $scheme->next_scheme_one_id, $scheme->next_scheme_two_id, $scheme->next_scheme_three_id, $scheme->next_scheme_four_id,
        ])) : [];
    }

    /** @param  array<string, mixed>|null  $notes */
    public function apply(Game $game, GamePlayer $player, int $schemeId, ?array $notes): bool
    {
        if (! in_array($schemeId, $this->allowedIds($game, $player), true)) {
            return false;
        }
        $switched = $this->switchedTurn($game, $player);
        $pool = $this->followUpIds(Scheme::find($schemeId));

        $player->update([
            'current_scheme_id' => $schemeId,
            'scheme_pool' => ! empty($pool) ? $pool : ($player->scheme_pool ?? $game->scheme_pool ?? []),
            'scheme_notes' => ! empty($notes) && array_filter($notes) ? $notes : null,
        ]);
        $switched?->update(['next_scheme_id' => $schemeId]);

        return true;
    }
}
