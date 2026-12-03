<?php

namespace App\Http\Middleware;

use App\Enums\ReleaseStatusEnum;
use App\Models\Game;
use App\Support\ReleaseStatus\ReleaseAudience;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * A game that uses Beta cards is only ever started by people with beta access. If one of them later loses it, the game they are in must still open
 * (its models would otherwise vanish under them), so for a game labelled Beta its creator and players see Beta content inside that game.
 * Anyone else gets the usual rule. Runs after SetReleaseAudience; only routes with a `{game}` parameter are looked at.
 */
class AllowBetaForGameParticipants
{
    public function __construct(private readonly ReleaseAudience $audience) {}

    public function handle(Request $request, Closure $next): Response
    {
        $param = $request->route()?->parameter('game');
        $user = $request->user();

        if ($param !== null && $user !== null && ! $this->audience->canSeeBeta()) {
            $game = $param instanceof Game ? $param : Game::query()->where('uuid', $param)->first();

            if ($game && $game->releaseStatus() === ReleaseStatusEnum::Beta
                && ($game->creator_id === $user->id || $game->players()->where('user_id', $user->id)->exists())) {
                $this->audience->allowBeta();
            }
        }

        return $next($request);
    }
}
