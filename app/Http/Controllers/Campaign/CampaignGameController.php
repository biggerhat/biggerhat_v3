<?php

namespace App\Http\Controllers\Campaign;

use App\Enums\Campaign\CampaignStatusEnum;
use App\Enums\DeploymentEnum;
use App\Enums\GameFormatEnum;
use App\Enums\GameRoleEnum;
use App\Enums\GameStatusEnum;
use App\Enums\MessageTypeEnum;
use App\Enums\PoolSeasonEnum;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\CampaignGameStoreSoloRequest;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\Scheme;
use App\Models\Strategy;
use App\Models\User;
use App\Notifications\Campaign\CampaignGameStarted;
use App\Services\CampaignRules;
use App\Traits\Campaign\AuthorizesCampaignAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Creates a campaign-context Game record + wrapping `campaign_games` row, then
 * hands off to the existing `/games/{uuid}` tracker. The tracker reads Game
 * data unchanged; campaign-specific overlays (CR + ss-pool bonus banner)
 * attach via a sibling Inertia prop in a later iteration.
 *
 * Hiring constraint to arsenal contents is enforced at submit time only — the
 * existing CrewSelect step in GameSetupController doesn't know about campaigns,
 * so the constraint will land in a follow-up that hooks the campaign overlay
 * into that step.
 */
class CampaignGameController extends Controller
{
    use AuthorizesCampaignAccess;

    public function create(Request $request, Campaign $campaign)
    {
        $this->ensureCampaignMember($request, $campaign);

        $myCrew = CampaignCrew::query()
            ->where('campaign_id', $campaign->id)
            ->where('user_id', $request->user()->id)
            ->first();

        $opponents = CampaignCrew::query()
            ->where('campaign_id', $campaign->id)
            ->where('user_id', '!=', $request->user()->id)
            ->with('user:id,name')
            ->get(['id', 'campaign_id', 'user_id', 'share_code', 'name', 'faction', 'scrip'])
            ->map(fn (CampaignCrew $c) => [...$c->toArray(), 'arsenal_ss' => $this->arsenalSs($c)]);

        $myArsenalSs = $myCrew ? $this->arsenalSs($myCrew) : 0;

        return inertia('Campaigns/NewGame', [
            'campaign' => $campaign->only(['id', 'name', 'status', 'current_week', 'length_weeks']),
            'my_crew' => $myCrew,
            'opponents' => $opponents,
            'my_arsenal_ss' => $myArsenalSs,
            'my_cr' => $myCrew?->campaignRating() ?? 0,
        ]);
    }

    public function store(Request $request, Campaign $campaign)
    {
        $this->ensureCampaignMember($request, $campaign);

        if ($campaign->status !== CampaignStatusEnum::Active) {
            return redirect()->back()->withMessage(
                'Campaign must be active to start a game.',
                null,
                MessageTypeEnum::error,
            );
        }

        // Solo campaigns route through logSolo() — they don't pair against an
        // opponent crew and bypass the live game tracker entirely.
        if ($campaign->is_solo) {
            abort(404);
        }

        $data = $request->validate([
            'opponent_crew_id' => ['required', 'integer', Rule::exists('campaign_crews', 'id')->where('campaign_id', $campaign->id)],
            'name' => ['nullable', 'string', 'max:255'],
            // Players may agree to play smaller than the max (pg 19); never
            // larger — the max itself is re-derived server-side from current
            // arsenal contents, ignoring any client-supplied ceiling.
            'encounter_size' => ['nullable', 'integer', 'min:10'],
        ]);

        $myCrew = CampaignCrew::query()
            ->where('campaign_id', $campaign->id)
            ->where('user_id', $request->user()->id)
            ->firstOrFail();
        $opponentCrew = CampaignCrew::query()->whereKey($data['opponent_crew_id'])->firstOrFail();

        if ($myCrew->id === $opponentCrew->id) {
            abort(422, 'Cannot play against yourself.');
        }

        $arsenalA = $this->arsenalSs($myCrew);
        $arsenalB = $this->arsenalSs($opponentCrew);
        $maxEncounterSize = CampaignRules::maxEncounterSize($arsenalA, $arsenalB);
        $encounterSize = isset($data['encounter_size']) ? min($data['encounter_size'], $maxEncounterSize) : $maxEncounterSize;

        $crA = $myCrew->campaignRating();
        $crB = $opponentCrew->campaignRating();
        // Bonus goes to the LOWER-rated crew (pg 19). We store ssBonus as the
        // amount, with the receiving crew determined at use-site by comparing crA/crB.
        $ssBonus = $crA <= $crB
            ? CampaignRules::ssPoolBonusForLower($crA, $crB)
            : CampaignRules::ssPoolBonusForLower($crB, $crA);

        // Generate scenario triple just like the standard flow (pg 19 — campaign
        // games use scenario).
        $seasonEnum = PoolSeasonEnum::defaultSeason();
        [$strategy, $deployment, $schemePool] = $this->resolveScenario($seasonEnum);

        $game = DB::transaction(function () use ($campaign, $data, $myCrew, $opponentCrew, $encounterSize, $crA, $crB, $ssBonus, $strategy, $deployment, $schemePool, $seasonEnum, $request) {
            $game = Game::create([
                'name' => $data['name'] ?? null,
                'encounter_size' => $encounterSize,
                'season' => $seasonEnum->value,
                'format' => GameFormatEnum::Campaign->value,
                'strategy_id' => $strategy?->id,
                'deployment' => $deployment->value,
                'scheme_pool' => $schemePool,
                // Both players are already known — skip Setup (waiting for join)
                // and FactionSelect (faction comes from the crew). Start directly
                // at MasterSelect so the Game Tracker is immediately playable.
                'status' => GameStatusEnum::MasterSelect,
                'started_at' => now(),
                'creator_id' => $request->user()->id,
                'is_solo' => false,
            ]);

            $roles = collect([GameRoleEnum::Attacker->value, GameRoleEnum::Defender->value])->shuffle();

            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $request->user()->id,
                'slot' => 1,
                'role' => $roles[0],
                'faction' => $myCrew->faction,
            ]);
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $opponentCrew->user_id,
                'slot' => 2,
                'role' => $roles[1],
                'faction' => $opponentCrew->faction,
            ]);

            CampaignGame::create([
                'campaign_id' => $campaign->id,
                'week_number' => $campaign->current_week,
                'crew_a_id' => $myCrew->id,
                'crew_b_id' => $opponentCrew->id,
                'base_game_id' => $game->id,
                'encounter_size' => $encounterSize,
                'cr_a' => $crA,
                'cr_b' => $crB,
                'ss_bonus_to_lower' => $ssBonus,
                'status' => 'setup',
            ]);

            return $game;
        });

        User::find($opponentCrew->user_id)?->notify(new CampaignGameStarted($game, $request->user()->name));

        return redirect()->route('games.show', $game->uuid)
            ->withMessage("Campaign game created (encounter size {$encounterSize}ss).");
    }

    /**
     * Starts a live Game Tracker session for a solo campaign — the eager,
     * unambiguous counterpart to store()'s duel flow. Solo games previously
     * launched through the generic /games/create page (GameController::store()),
     * which has no campaign awareness and never links a CampaignGame row;
     * the crew then had to be guessed after the fact by matching
     * user_id+faction, which breaks when a player has more than one crew
     * sharing a faction. This creates the Game + GamePlayer(s) +
     * CampaignGame atomically, exactly like store() does for duel, with a
     * generic stand-in opponent (no real second crew to pick).
     */
    public function playLive(Request $request, Campaign $campaign)
    {
        $this->ensureCampaignMember($request, $campaign);
        abort_unless($campaign->is_solo, 404);

        if ($campaign->status !== CampaignStatusEnum::Active) {
            return redirect()->route('campaigns.show', $campaign)->withMessage(
                'Campaign must be active to start a game.',
                null,
                MessageTypeEnum::error,
            );
        }

        // Self-heal, same as createSolo()/storeSolo() — a solo campaign
        // created before the auto-crew patch shouldn't 404 here either.
        $myCrew = CampaignCrew::firstOrCreate(
            ['campaign_id' => $campaign->id, 'user_id' => $request->user()->id],
            ['name' => $request->user()->name."'s Crew"],
        );

        $arsenalA = $this->arsenalSs($myCrew);
        // Solo games skip the encounter-size negotiation, same formula storeSolo() uses.
        $encounterSize = max(20, min(50, $arsenalA + 6));
        $crA = $myCrew->campaignRating();

        $seasonEnum = PoolSeasonEnum::defaultSeason();
        [$strategy, $deployment, $schemePool] = $this->resolveScenario($seasonEnum);

        $game = DB::transaction(function () use ($campaign, $myCrew, $encounterSize, $crA, $strategy, $deployment, $schemePool, $seasonEnum, $request) {
            $game = Game::create([
                'encounter_size' => $encounterSize,
                'season' => $seasonEnum->value,
                'format' => GameFormatEnum::Campaign->value,
                'strategy_id' => $strategy?->id,
                'deployment' => $deployment->value,
                'scheme_pool' => $schemePool,
                // Faction is already known from the crew — skip Setup and
                // FactionSelect, same as duel's store().
                'status' => GameStatusEnum::MasterSelect,
                'started_at' => now(),
                'creator_id' => $request->user()->id,
                'is_solo' => true,
            ]);

            $roles = collect([GameRoleEnum::Attacker->value, GameRoleEnum::Defender->value])->shuffle();

            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => $request->user()->id,
                'slot' => 1,
                'role' => $roles[0],
                'faction' => $myCrew->faction,
            ]);
            // Generic stand-in opponent — no real second crew for solo play.
            // Faction mirrors the player's own, same as submitFaction()'s
            // existing solo-Campaign auto-fill treats the phantom opponent.
            GamePlayer::create([
                'game_id' => $game->id,
                'user_id' => null,
                'slot' => 2,
                'opponent_name' => 'Opponent',
                'role' => $roles[1],
                'faction' => $myCrew->faction,
            ]);

            CampaignGame::create([
                'campaign_id' => $campaign->id,
                'week_number' => $campaign->current_week,
                'crew_a_id' => $myCrew->id,
                'crew_b_id' => null,
                'base_game_id' => $game->id,
                'encounter_size' => $encounterSize,
                'cr_a' => $crA,
                'cr_b' => 0,
                'ss_bonus_to_lower' => 0,
                'status' => 'setup',
            ]);

            return $game;
        });

        return redirect()->route('games.show', $game->uuid)
            ->withMessage("Campaign game started (encounter size {$encounterSize}ss).");
    }

    /**
     * Manual game log form. The user plays a game offline (or on a vTT) and
     * comes back here to record the result so the Aftermath wizard can mutate
     * their arsenal. No live tracker, no opponent crew — one-sided by design
     * even in a multiplayer campaign: this only ever affects the logging
     * player's own crew/CR/scrip, never an opponent's, since there's no
     * paired live session to also update the other side.
     */
    public function createSolo(Request $request, Campaign $campaign)
    {
        $this->ensureCampaignMember($request, $campaign);

        if ($campaign->status !== CampaignStatusEnum::Active) {
            return redirect()->route('campaigns.show', $campaign)->withMessage(
                'Campaign must be active to log a game.',
                null,
                MessageTypeEnum::error,
            );
        }

        // Self-heal: solo campaigns created before the auto-crew patch (or by a
        // future code path that forgets to mint one) get a crew stub here so
        // the page never 404s on the firstOrFail below.
        $myCrew = CampaignCrew::firstOrCreate(
            ['campaign_id' => $campaign->id, 'user_id' => $request->user()->id],
            ['name' => $request->user()->name."'s Crew"],
        );

        return inertia('Campaigns/LogGame', [
            'campaign' => $campaign->only(['id', 'name', 'status', 'current_week', 'length_weeks', 'is_solo']),
            'my_crew' => $myCrew,
            'my_arsenal_ss' => $this->arsenalSs($myCrew),
            'my_cr' => $myCrew->campaignRating(),
        ]);
    }

    public function storeSolo(CampaignGameStoreSoloRequest $request, Campaign $campaign)
    {
        $this->ensureCampaignMember($request, $campaign);

        if ($campaign->status !== CampaignStatusEnum::Active) {
            return redirect()->back()->withMessage(
                'Campaign must be active to log a game.',
                null,
                MessageTypeEnum::error,
            );
        }

        $data = $request->validated();

        $myCrew = CampaignCrew::firstOrCreate(
            ['campaign_id' => $campaign->id, 'user_id' => $request->user()->id],
            ['name' => $request->user()->name."'s Crew"],
        );

        // A logged game that is still mid-Aftermath is the one being reported. Going back to this form (the browser's Back button) and saving
        // again would log a second game, so open the unfinished Aftermath instead: Payday has the VP and the win to correct.
        $unfinished = CampaignAftermath::query()
            ->where('campaign_crew_id', $myCrew->id)
            ->where('status', 'open')
            ->whereHas('campaignGame', fn ($g) => $g->where('campaign_id', $campaign->id)->whereNull('base_game_id')->whereNull('crew_b_id'))
            ->latest('id')
            ->first();
        if ($unfinished) {
            return redirect()->route('campaigns.aftermaths.show', $unfinished->id)->withMessage(
                'That game is still in its Aftermath, so it was not logged again. Finish it here (Payday lets you correct the VP), then log the next one.',
                null,
                MessageTypeEnum::error,
            );
        }

        $crA = $myCrew->campaignRating();
        $arsenalA = $this->arsenalSs($myCrew);
        // Solo games skip the encounter-size negotiation. Use the arsenal size
        // directly so downstream UI has a reasonable number for the record.
        $encounterSize = max(20, min(50, $arsenalA + 6));

        $aftermath = DB::transaction(function () use ($campaign, $data, $myCrew, $encounterSize, $crA) {
            $won = (bool) ($data['won'] ?? false);

            $campaignGame = CampaignGame::create([
                'campaign_id' => $campaign->id,
                'week_number' => $campaign->current_week,
                'crew_a_id' => $myCrew->id,
                'crew_b_id' => null,
                'base_game_id' => null,
                'encounter_size' => $encounterSize,
                'cr_a' => $crA,
                'cr_b' => (int) ($data['opponent_cr'] ?? 0),
                'ss_bonus_to_lower' => 0,
                'winner_crew_id' => $won ? $myCrew->id : null,
                'withdrew_crew_id' => ! empty($data['withdrew']) ? $myCrew->id : null,
                'withdrew_turn' => $data['withdrew_turn'] ?? null,
                'vp_a' => $data['vp_self'],
                'vp_b' => $data['vp_opponent'] ?? 0,
                'schemes_completed_a' => $data['schemes_completed'],
                'schemes_completed_b' => 0,
                'status' => 'aftermath',
            ]);

            // GameObserver normally increments total_wins on game completion,
            // but solo games never create a base Game row — do it inline so
            // the campaign-hub Wins stat works in solo competitive mode too.
            if ($won) {
                CampaignCrew::query()->whereKey($myCrew->id)->increment('total_wins');
            }

            // Spawn the aftermath inline so the post-log redirect lands on a
            // GET (Aftermath show) rather than the POST `aftermaths.start`.
            return CampaignAftermath::create([
                'campaign_game_id' => $campaignGame->id,
                'campaign_crew_id' => $myCrew->id,
                'current_phase' => 1,
                'status' => 'open',
            ]);
        });

        return redirect()->route('campaigns.aftermaths.show', $aftermath->id)
            ->withMessage('Game logged. Walking through Aftermath now.');
    }

    private function arsenalSs(CampaignCrew $crew): int
    {
        $officialCost = (int) CampaignArsenalModel::query()
            ->where('campaign_arsenal_models.campaign_crew_id', $crew->id)
            ->whereNull('campaign_arsenal_models.annihilated_at')
            ->whereNull('campaign_arsenal_models.removed_at')
            ->whereNotNull('character_id')
            ->join('characters', 'characters.id', '=', 'campaign_arsenal_models.character_id')
            ->sum('characters.cost');

        $customCost = (int) CampaignArsenalModel::query()
            ->where('campaign_arsenal_models.campaign_crew_id', $crew->id)
            ->whereNull('campaign_arsenal_models.annihilated_at')
            ->whereNull('campaign_arsenal_models.removed_at')
            ->whereNotNull('custom_character_id')
            ->join('custom_characters', 'custom_characters.id', '=', 'campaign_arsenal_models.custom_character_id')
            ->sum('custom_characters.cost');

        // An injury flagged as adding soulstone cost (Headstrong, pg 34) raises the model's cost by 1, and the arsenal total is a sum of costs.
        $headstrong = (int) DB::table('campaign_arsenal_model_injuries as i')
            ->join('campaign_arsenal_models as m', 'm.id', '=', 'i.campaign_arsenal_model_id')
            ->join('upgrades as u', 'u.id', '=', 'i.injury_upgrade_id')
            ->where('m.campaign_crew_id', $crew->id)
            ->whereNull('m.annihilated_at')
            ->whereNull('m.removed_at')
            ->where('u.campaign_adds_soulstone_cost', true)
            ->count();

        return $officialCost + $customCost + $headstrong;
    }

    /**
     * Random scenario triple (pg 19 — campaign games use scenario), shared
     * between the duel and solo-live game-creation flows.
     *
     * @return array{0: Strategy|null, 1: DeploymentEnum, 2: array<int, int>}
     */
    private function resolveScenario(PoolSeasonEnum $seasonEnum): array
    {
        $strategies = Strategy::forSeason($seasonEnum)->get();
        $schemes = Scheme::forSeason($seasonEnum)->get();
        $deployments = DeploymentEnum::cases();

        $strategy = $strategies->isNotEmpty() ? $strategies->random() : null;
        $deployment = $deployments[array_rand($deployments)];
        $schemePool = $schemes->count() >= 3
            ? $schemes->random(3)->pluck('id')->toArray()
            : $schemes->pluck('id')->toArray();

        return [$strategy, $deployment, $schemePool];
    }
}
