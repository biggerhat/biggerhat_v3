<?php

namespace App\Http\Controllers\Admin\Campaign;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\RemoveCampaignGameRequest;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Services\Campaign\CampaignGameRemover;
use App\Services\Campaign\CampaignStandings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

/**
 * Admin → Campaign games: every campaign's games, grouped by the players in it, and a way to take a game out of a campaign. Behind
 * `role_or_permission:super_admin|manage_campaign_games` (routes/admin.php).
 */
class CampaignGamesAdminController extends Controller
{
    public function index(Request $request)
    {
        $search = trim((string) $request->query('search', ''));

        $campaigns = Campaign::query()
            ->with('organizer:id,name')
            ->withCount(['players', 'crews'])
            ->when($search !== '', fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhereHas('players.user', fn ($u) => $u->where('name', 'like', "%{$search}%")))
            ->orderByDesc('id')
            ->paginate(30)
            ->withQueryString()
            ->through(fn (Campaign $c) => [
                'id' => $c->id,
                'name' => $c->name,
                'status' => $c->status->value,
                'current_week' => $c->current_week,
                'length_weeks' => $c->length_weeks,
                'organizer' => $c->organizer?->name,
                'players_count' => $c->players_count,
                'games_count' => CampaignGame::query()->where('campaign_id', $c->id)->count(),
            ]);

        return inertia('Admin/Campaign/Games/Index', ['campaigns' => $campaigns, 'filters' => ['search' => $search]]);
    }

    public function show(Campaign $campaign)
    {
        $campaign->load(['players.user:id,name', 'crews.user:id,name']);
        /** @var Collection<int, CampaignCrew> $crews */
        $crews = $campaign->crews;
        $crewById = $crews->keyBy('id');

        $games = CampaignGame::query()->where('campaign_id', $campaign->id)->with('baseGame:id,uuid,started_at')->orderBy('week_number')->orderBy('id')->get();
        $scrip = CampaignAftermath::query()->whereIn('campaign_game_id', $games->pluck('id'))->get(['campaign_game_id', 'campaign_crew_id', 'scrip_earned']);

        $crewName = fn (?int $id): ?string => $id ? ($crewById[$id]->name ?? null) : null;
        $describe = fn (CampaignGame $g) => [
            'id' => $g->id,
            'week' => $g->week_number,
            'status' => $g->status,
            'crew_a' => $crewName($g->crew_a_id),
            'crew_b' => $crewName($g->crew_b_id) ?? 'Solo (no opposing crew)',
            'vp_a' => $g->vp_a,
            'vp_b' => $g->vp_b,
            'winner' => $crewName($g->winner_crew_id),
            'played_at' => ($g->baseGame->started_at ?? $g->created_at)?->toIso8601String(),
            'game_uuid' => $g->baseGame?->uuid,
            // how it went for each crew, scored the way the standings score it; a game still in setup is not counted
            'counted' => $g->status !== 'setup',
            'results' => collect([$g->crew_a_id, $g->crew_b_id])->filter()->map(fn (int $id) => ['crew' => $crewName($id), 'result' => CampaignStandings::resultFor($g, $id)])->values()->all(),
            'scrip_paid' => (int) $scrip->where('campaign_game_id', $g->id)->sum('scrip_earned'),
        ];

        $players = $campaign->players->map(function ($player) use ($crews, $games, $describe) {
            $mine = $crews->where('user_id', $player->user_id)->pluck('id');

            return [
                'user_id' => $player->user_id,
                'name' => $player->user->name ?? 'Unknown',
                'role' => $player->role->value,
                'crews' => $crews->whereIn('id', $mine)->pluck('name')->values()->all(),
                'games' => $games->filter(fn (CampaignGame $g) => $mine->contains($g->crew_a_id) || $mine->contains($g->crew_b_id))->map($describe)->values()->all(),
            ];
        })->values()->all();

        return inertia('Admin/Campaign/Games/Show', [
            'campaign' => $campaign->only(['id', 'name', 'status', 'current_week', 'length_weeks']),
            'players' => $players,
            'unassigned' => $games->filter(fn (CampaignGame $g) => ! $crews->pluck('id')->contains($g->crew_a_id) && ! $crews->pluck('id')->contains($g->crew_b_id))->map($describe)->values()->all(),
        ]);
    }

    public function destroy(RemoveCampaignGameRequest $request, Campaign $campaign, CampaignGame $game): RedirectResponse
    {
        app(CampaignGameRemover::class)->remove($game);

        return redirect()->route('admin.campaign.games.show', $campaign)->withMessage('Game removed from the campaign.');
    }
}
