<?php

namespace App\Http\Controllers\Campaign;

use App\Http\Controllers\Controller;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModelInjury;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Models\User;
use App\Traits\Campaign\AuthorizesCampaignAccess;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Collection as SupportCollection;
use Illuminate\Support\Facades\DB;

/**
 * Campaign recap: standings plus a week-by-week list of the games played so far, from which a player or the organizer can delete a game
 * that should not be on the record (a duplicate, a wrongly logged result).
 */
class CampaignRecapController extends Controller
{
    use AuthorizesCampaignAccess;

    public function show(Request $request, Campaign $campaign)
    {
        $this->ensureCampaignMember($request, $campaign);

        /** @var Collection<int, CampaignCrew> $crews */
        $crews = $campaign->crews()->with('user:id,name')->get();
        $crewById = $crews->keyBy('id');

        $games = CampaignGame::query()
            ->where('campaign_id', $campaign->id)
            ->where('status', '!=', 'setup')
            ->with('baseGame:id,started_at')
            ->orderBy('week_number')
            ->orderBy('id')
            ->get();

        $aftermaths = CampaignAftermath::query()
            ->whereIn('campaign_game_id', $games->pluck('id'))
            ->get(['id', 'campaign_game_id', 'campaign_crew_id', 'story_entry'])
            ->groupBy('campaign_game_id');

        $injuriesByAftermath = CampaignArsenalModelInjury::query()
            ->whereIn('acquired_aftermath_id', $aftermaths->flatten(1)->pluck('id'))
            ->with(['arsenalModel.character:id,display_name', 'customCharacter', 'injury:id,name'])
            ->get()
            ->groupBy('acquired_aftermath_id');

        $crewName = fn (?int $id): ?string => $id ? ($crewById[$id]->name ?? null) : null;

        $user = $request->user();
        // Where a crew's Arsenal sheet lives: the name in the standings and in each result links to it.
        $crewCode = fn (?int $id): ?string => $id ? ($crewById[$id]->share_code ?? null) : null;

        $weeks = $games->groupBy('week_number')->map(fn ($weekGames, $week) => [
            'week' => (int) $week,
            'games' => $weekGames->map(fn (CampaignGame $g) => [
                'id' => $g->id,
                'crew_a' => $crewName($g->crew_a_id),
                'crew_a_code' => $crewCode($g->crew_a_id),
                'crew_b' => $crewName($g->crew_b_id) ?? 'Solo',
                'crew_b_code' => $crewCode($g->crew_b_id),
                // When it was played: the live game's start, else when it was logged.
                'played_at' => ($g->baseGame->started_at ?? $g->created_at)?->toIso8601String(),
                'can_delete' => $this->canDeleteGame($user, $campaign, $g, $crewById),
                'vp_a' => $g->vp_a,
                'vp_b' => $g->vp_b,
                'winner' => $crewName($g->winner_crew_id),
                'withdrew' => $crewName($g->withdrew_crew_id),
                'stories' => $this->storiesFor($aftermaths->get($g->id, collect()), $crewName),
                'injuries' => $this->injuriesFor($aftermaths->get($g->id, collect()), $injuriesByAftermath, $crewName),
            ])->values()->all(),
        ])->values()->all();

        $played = $games->flatMap(fn (CampaignGame $g) => array_filter([$g->crew_a_id, $g->crew_b_id]))->countBy();

        $standings = $crews
            ->map(fn (CampaignCrew $crew) => [
                'id' => $crew->id,
                'share_code' => $crew->share_code,
                'name' => $crew->name,
                'player' => $crew->user?->name,
                'wins' => (int) $crew->total_wins,
                'games' => (int) ($played[$crew->id] ?? 0),
                'scrip' => (int) $crew->scrip,
            ])
            ->sortBy([['wins', 'desc'], ['games', 'asc'], ['name', 'asc']])
            ->values()
            ->all();

        return inertia('Campaigns/Recap', [
            'campaign' => $campaign->only(['id', 'name', 'status', 'current_week', 'length_weeks']),
            'standings' => $standings,
            'weeks' => $weeks,
        ]);
    }

    /**
     * Delete a game from the record. The players of the game and the campaign organizer may. The scrip the game paid and the win it counted are
     * taken back (never below 0); what the Aftermath already changed on the arsenal (injuries, equipment, advancements, XP) stays, because those
     * are corrected on the Arsenal sheet and may have been spent or built on since.
     */
    public function destroyGame(Request $request, Campaign $campaign, CampaignGame $game)
    {
        abort_unless($game->campaign_id === $campaign->id, 404);
        $this->ensureCampaignMember($request, $campaign);

        /** @var Collection<int, CampaignCrew> $crewById */
        $crewById = $campaign->crews()->get()->keyBy('id');
        abort_unless($this->canDeleteGame($request->user(), $campaign, $game, $crewById), 403);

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

        return redirect()->route('campaigns.recap', $campaign)->withMessage('Game deleted.');
    }

    /**
     * @param  SupportCollection<int, CampaignCrew>|Collection<int, CampaignCrew>  $crewById
     */
    private function canDeleteGame(?User $user, Campaign $campaign, CampaignGame $game, $crewById): bool
    {
        if (! $user) {
            return false;
        }

        $playerIds = collect([$game->crew_a_id, $game->crew_b_id])->filter()->map(fn ($id) => $crewById[$id]->user_id ?? null);

        return $user->hasRole('super_admin') || $campaign->organizer_user_id === $user->id || $playerIds->contains($user->id);
    }

    /**
     * @param  SupportCollection<int, CampaignAftermath>  $aftermaths
     * @return list<array{crew: string|null, text: string}>
     */
    private function storiesFor(SupportCollection $aftermaths, callable $crewName): array
    {
        return $aftermaths
            ->filter(fn (CampaignAftermath $a) => trim((string) $a->story_entry) !== '')
            ->map(fn (CampaignAftermath $a) => ['crew' => $crewName($a->campaign_crew_id), 'text' => trim((string) $a->story_entry)])
            ->values()
            ->all();
    }

    /**
     * @param  SupportCollection<int, CampaignAftermath>  $aftermaths
     * @param  SupportCollection<int, Collection<int, CampaignArsenalModelInjury>>  $injuriesByAftermath
     * @return list<array{crew: string|null, model: string, injury: string}>
     */
    private function injuriesFor(SupportCollection $aftermaths, SupportCollection $injuriesByAftermath, callable $crewName): array
    {
        $rows = [];
        foreach ($aftermaths as $aftermath) {
            foreach ($injuriesByAftermath->get($aftermath->id, []) as $injury) {
                $rows[] = [
                    'crew' => $crewName($aftermath->campaign_crew_id),
                    'model' => $injury->arsenalModel->character->display_name ?? $injury->customCharacter->display_name ?? 'Model',
                    'injury' => $injury->injury->name ?? 'Injury',
                ];
            }
        }

        return $rows;
    }
}
