<?php

namespace App\Services\Campaign;

use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use Illuminate\Support\Facades\DB;

/**
 * Takes a game out of a campaign's record. The scrip the game paid and the win it counted are taken back (never below 0); what the Aftermath
 * already changed on the arsenal (injuries, equipment, advancements, XP) stays, because those are corrected on the Arsenal sheet and may have been
 * spent or built on since. Used by the Recap (a player or the organizer) and by Admin → Campaign games.
 */
class CampaignGameRemover
{
    public function remove(CampaignGame $game): void
    {
        DB::transaction(function () use ($game) {
            $scripByCrew = CampaignAftermath::query()->where('campaign_game_id', $game->id)->get(['campaign_crew_id', 'scrip_earned'])
                ->groupBy('campaign_crew_id')->map(fn ($rows) => (int) $rows->sum('scrip_earned'));

            foreach ($scripByCrew as $crewId => $earned) {
                $crew = CampaignCrew::query()->lockForUpdate()->find($crewId);
                $crew?->update(['scrip' => max(0, $crew->scrip - $earned)]);
            }

            if ($game->winner_crew_id) {
                $winner = CampaignCrew::query()->lockForUpdate()->find($game->winner_crew_id);
                $winner?->update(['total_wins' => max(0, $winner->total_wins - 1)]);
            }

            // The Aftermath's phase records go with it (their foreign keys cascade); injuries, equipment and advancements it granted only lose the link.
            CampaignAftermath::query()->where('campaign_game_id', $game->id)->delete();
            $game->delete();
        });
    }
}
