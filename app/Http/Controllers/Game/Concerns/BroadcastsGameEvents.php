<?php

namespace App\Http\Controllers\Game\Concerns;

use App\Models\Game;
use App\Support\Game\SafeBroadcast;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

trait BroadcastsGameEvents
{
    /**
     * Broadcast a game event to everyone else listening: the other player, people watching, and the same person's other tabs (the game
     * tracker and the board open side by side keep each other up to date, in a solo game too). A failed send (websocket server down) is
     * logged, not thrown: the change is saved.
     */
    protected function broadcastToOpponents(Game $game, ShouldBroadcast $event): void
    {
        SafeBroadcast::send(fn () => broadcast($event)->toOthers());
    }
}
