<?php

namespace App\Http\Controllers\Campaign;

use App\Enums\Campaign\BackAlleyDoctorOutcomeEnum;
use App\Enums\Campaign\LeaderTagEnum;
use App\Enums\GameModeTypeEnum;
use App\Enums\MessageTypeEnum;
use App\Events\CampaignCrewUpdated;
use App\Http\Controllers\Campaign\Concerns\BroadcastsCampaignEvents;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\CampaignAftermathAdvanceLeaderRequest;
use App\Http\Requests\Campaign\CampaignAftermathBarterRequest;
use App\Http\Requests\Campaign\CampaignAftermathDoctorRequest;
use App\Http\Requests\Campaign\CampaignAftermathDrawHandRequest;
use App\Http\Requests\Campaign\CampaignAftermathFinalizeRequest;
use App\Http\Requests\Campaign\CampaignAftermathPaydayRequest;
use App\Http\Requests\Campaign\CampaignAftermathUpdateStoryRequest;
use App\Models\Ability;
use App\Models\Action;
use App\Models\Campaign\BackAlleyDoctorResult;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignEquipment;
use App\Models\Campaign\CampaignGame;
use App\Models\Campaign\CampaignLeaderAdvancement;
use App\Models\Campaign\LuckyMiss;
use App\Models\CustomCharacter;
use App\Models\Upgrade;
use App\Services\Campaign\LeaderAdvancementService;
use App\Services\CampaignRules;
use App\Support\Campaign\AftermathCatalog;
use App\Traits\Campaign\AuthorizesCampaignAccess;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Six-phase Aftermath wizard per rulebook pg 20–36:
 *
 *   1. Draw Aftermath Hand   — server snapshots a hand from the fate deck
 *   2. Payday                — auto-computes scrip from VP + win bonus + CR diff
 *   3. Barter                — equipment purchases (BR + suit-pool eligibility)
 *   4. Advance Leader        — server-computed XP + advancement picks (tier-gated)
 *   5. Back-Alley Doctor     — pay scrip per attempt; resolve doctor table + jokers
 *   6. Determine Injuries    — injury flips per killed model, incl. jokers
 *
 * Each phase has its own handler that mutates arsenal state (injuries, equipment,
 * advancements, Lucky Miss / Traitor / Doppelganger). The `advance()` endpoint is
 * the explicit "nothing to record this phase" skip for the optional phases.
 */
class CampaignAftermathController extends Controller
{
    use AuthorizesCampaignAccess;
    use BroadcastsCampaignEvents;

    public function start(Request $request, CampaignGame $campaignGame)
    {
        $this->ensureGameMember($request, $campaignGame);

        $crew = $this->crewFor($request, $campaignGame);

        // Lucky Upstart's free starter equipment is never permanently lost
        // (pg 17): "If this equipment is annihilated, add it back to your
        // arsenal after the game." Restore it here, at the start of
        // Aftermath (i.e. right after the game ends), regardless of how it
        // was removed (e.g. the owner's manual "Remove Equipment" action).
        CampaignEquipment::query()
            ->where('campaign_crew_id', $crew->id)
            ->where('source', 'starting_lucky_upstart')
            ->whereNotNull('annihilated_at')
            ->update(['annihilated_at' => null]);

        // Strategic Withdrawal on turn ≤ 2 (pg 20): crew gets no VP, no
        // barter, no hand, no payday — they skip the entire aftermath EXCEPT
        // the injury flip. Jump them straight to Phase 6.
        $initialPhase = ($campaignGame->withdrew_crew_id === $crew->id
            && $campaignGame->withdrew_turn !== null
            && $campaignGame->withdrew_turn <= 2)
            ? 6
            : 1;

        $aftermath = CampaignAftermath::firstOrCreate(
            ['campaign_game_id' => $campaignGame->id, 'campaign_crew_id' => $crew->id],
            ['current_phase' => $initialPhase, 'status' => 'open'],
        );

        return redirect()->route('campaigns.aftermaths.show', $aftermath);
    }

    public function show(Request $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        $aftermath->load([
            'campaignGame.campaign:id,name,status,current_week,length_weeks',
            'campaignGame.baseGame:id,uuid,name,encounter_size,season,format,status',
            'crew:id,share_code,name,faction,scrip,user_id,crew_card_effect_id,keyword_1_id,keyword_2_id',
        ]);

        return inertia('Campaigns/Aftermath', [
            'aftermath' => $aftermath,
            'is_owner' => $request->user()->id === $aftermath->crew->user_id,
            // Always the crew's full active non-peon roster (pg 34) — even
            // when a tracker run detected deaths, the player can still flip
            // for a model the tracker missed or retag one it got wrong. Each
            // row's `tracker_killed` flags the auto-detected ones so the UI
            // can highlight them as a starting point, not a locked-in list.
            'killed_models' => $this->killedNonPeonModelsForCrew($aftermath),
            // True only when the list's `tracker_killed` flags come from a
            // real linked tracker run — lets the UI say "these were
            // auto-detected" vs "no tracker data, pick who died yourself."
            'kills_are_authoritative' => $aftermath->campaignGame->base_game_id !== null,
            // Phase-gated lazy props. Inertia evaluates closures on full visits,
            // so gating on `current_phase` keeps each phase's catalog query off
            // the others. Read-side queries live in AftermathCatalog.
            'equipment_catalog' => fn () => $aftermath->current_phase === 3 ? AftermathCatalog::equipment() : null,
            'ttw_catalog' => fn () => $aftermath->current_phase === 3 ? AftermathCatalog::thoseWhoThirst($aftermath->campaign_crew_id) : null,
            // Phase 6: Omen's Mark passes to the enemy that kills its carrier (pg 30).
            'omens_mark' => fn () => $aftermath->current_phase === 6 ? $this->omensMarkState($aftermath) : null,
            'crew_injuries' => fn () => $aftermath->current_phase === 5 ? AftermathCatalog::crewInjuries($aftermath->campaign_crew_id) : null,
            'doctor_results' => fn () => $aftermath->current_phase === 5 ? AftermathCatalog::doctorResults() : null,
            // Phase 5 needs it too for the doctor "Oops" added-injury pick.
            'injury_catalog' => fn () => in_array($aftermath->current_phase, [5, 6], true) ? AftermathCatalog::injuries() : null,
            // Destinations for a Traitor (black joker) defector — the campaign's
            // other crews. Solo-logged games have no opponent on the game row,
            // so the player picks here. Only needed during Determine Injuries.
            'traitor_target_crews' => fn () => $aftermath->current_phase === 6
                ? CampaignCrew::query()
                    ->where('campaign_id', $aftermath->campaignGame->campaign_id)
                    ->where('id', '!=', $aftermath->campaign_crew_id)
                    ->orderBy('name')
                    ->get(['id', 'name'])
                : null,
            'xp_track' => fn () => $aftermath->current_phase === 4 ? $this->loadXpTrackForCrew($aftermath) : null,
            'advancement_catalogs' => fn () => $aftermath->current_phase === 4 ? AftermathCatalog::advancementCatalogs($aftermath->crew) : null,
            'crew_card_choice_options' => fn () => $aftermath->current_phase === 4 ? AftermathCatalog::crewCardChoiceOptions($aftermath->crew) : null,
            // Phase 6 review screen: a rundown of what Phases 1-5 already
            // committed, so the player can sanity-check before the final,
            // locking submit.
            'phase_summary' => fn () => $aftermath->current_phase === 6 ? AftermathCatalog::phaseSummary($aftermath) : null,
            // Pre-fill the draw-hand (schemes / withdrawal) and payday (VP / win /
            // CR) forms from the logged game so the player confirms, not re-enters.
            'prefill' => $this->aftermathPrefill($aftermath),
        ]);
    }

    /**
     * Lightweight read-only recap for a manually-logged game (solo, or —
     * since manual logging opened up to multiplayer campaigns too —
     * duel campaigns with no live-tracked session). These never get a
     * `base_game_id` (there's no Game Tracker row to link), so "View Game
     * Log" can't route to `games.summary` like it does for a real tracked
     * game; it lands here instead. Sourced directly from the CampaignGame's
     * own stored VP/schemes/win/withdraw fields and the Aftermath's story
     * entry + tallies — no attempt to force this into the tracker's summary
     * view, which expects data (crew members, turn log) that simply doesn't
     * exist for a game that was never tracked live.
     */
    public function recap(Request $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        $aftermath->load([
            'campaignGame.campaign:id,name,current_week,length_weeks',
            'crew:id,share_code,name,faction',
        ]);

        // QA: the recap only ever showed a raw injury COUNT and nothing about
        // advancements or equipment purchased — resolve all three to named
        // details. Shared with GameController's Summary-page campaign recap.
        $recap = AftermathCatalog::recapPayload($aftermath);

        return inertia('Campaigns/GameRecap', [
            'aftermath_id' => $aftermath->id,
            'campaign' => $aftermath->campaignGame->campaign->only(['id', 'name', 'current_week', 'length_weeks']),
            'crew' => $aftermath->crew->only(['id', 'share_code', 'name', 'faction']),
            'week_number' => $aftermath->campaignGame->week_number,
            'story_entry' => $recap['story_entry'],
            'locked' => $aftermath->status === 'locked',
            'result' => $this->aftermathPrefill($aftermath),
            'injuries' => $recap['injuries'],
            'advancements' => $recap['advancements'],
            'equipment_purchased' => $recap['equipment_purchased'],
            'tally' => $recap['tally'],
        ]);
    }

    /**
     * The scoring the player already supplied when logging the game, mapped to
     * this crew's perspective, so the Aftermath's draw-hand + payday steps come
     * pre-filled. Tracked games that haven't scored yet just yield zeros.
     *
     * @return array<string, int|bool>
     */
    private function aftermathPrefill(CampaignAftermath $aftermath): array
    {
        $game = $aftermath->campaignGame;
        $isCrewA = $game->crew_a_id === $aftermath->campaign_crew_id;

        return [
            'vp_self' => (int) ($isCrewA ? $game->vp_a : $game->vp_b),
            'vp_opponent' => (int) ($isCrewA ? $game->vp_b : $game->vp_a),
            'schemes_completed' => (int) ($isCrewA ? $game->schemes_completed_a : $game->schemes_completed_b),
            'won' => $game->winner_crew_id === $aftermath->campaign_crew_id,
            'withdrew' => $game->withdrew_crew_id === $aftermath->campaign_crew_id,
            'crew_cr' => (int) ($isCrewA ? $game->cr_a : $game->cr_b),
            'opponent_cr' => (int) ($isCrewA ? $game->cr_b : $game->cr_a),
        ];
    }

    public function drawHand(CampaignAftermathDrawHandRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase !== 1 || $aftermath->hand_drawn) {
            return redirect()->back();
        }

        $data = $request->validated();

        $size = CampaignRules::aftermathHandSize(
            $data['completed_without_withdrawing'],
            $data['schemes_completed'],
        );

        // The player draws their own aftermath hand from their physical fate
        // deck (pg 20) — we record only the entitled size so the wizard can tell
        // them how many to draw, rather than dealing cards for them.
        $advanced = $this->lockAndAdvance($aftermath, 1, function (CampaignAftermath $locked) use ($size) {
            if ($locked->hand_drawn) {
                return;
            }
            $locked->update([
                'hand_drawn' => ['size' => $size],
                'current_phase' => 2,
            ]);
        });

        if (! $advanced) {
            return redirect()->route('campaigns.aftermaths.show', $aftermath);
        }

        return redirect()->route('campaigns.aftermaths.show', $aftermath)
            ->withMessage(sprintf('Draw %d card(s) from your fate deck. On to Payday.', $size));
    }

    public function payday(CampaignAftermathPaydayRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase !== 2) {
            return redirect()->back();
        }

        $data = $request->validated();

        // The campaign ratings start from the per-game snapshot (both crews' CRs when the game was set up) and are what the Payday form shows,
        // but the player may correct them: a logged game has no opposing crew to read a rating from, and a rating can change between the game
        // and its Aftermath. Only this crew's own scrip depends on them, and the organizer can already adjust scrip freely.
        $game = $aftermath->campaignGame;
        $crew = $aftermath->crew;
        $isCrewA = $game->crew_a_id === $crew->id;
        $crewCr = $data['crew_cr'] ?? ($isCrewA ? $game->cr_a : $game->cr_b);
        $opponentCr = $data['opponent_cr'] ?? ($isCrewA ? $game->cr_b : $game->cr_a);

        // Strategic Withdrawal turn 3+ (pg 20): the opposing crew counts as
        // scoring +1 VP higher than the withdrawing crew when the withdrawing
        // crew has ≥ opponent VP. Each crew runs its own aftermath, so we resolve
        // BOTH sides here off this crew's claimed VP + the other crew's recorded
        // game VP — whether this crew withdrew or its opponent did.
        $vp = $data['vp'];
        $otherCrewVp = $isCrewA ? $game->vp_b : $game->vp_a;
        $withdrewTurn = $game->withdrew_turn;

        if ($withdrewTurn !== null && $withdrewTurn >= 3 && $game->withdrew_crew_id !== null) {
            if ($game->withdrew_crew_id === $crew->id) {
                // This crew withdrew — cap its own scoring credit.
                $vp = CampaignRules::withdrawalAdjustedVp($vp, $otherCrewVp, $withdrewTurn)['withdrew_vp'];
            } else {
                // The opponent withdrew — this crew counts as scoring +1 over the
                // withdrawer when the withdrawer had ≥ this crew's VP.
                $vp = CampaignRules::withdrawalAdjustedVp($otherCrewVp, $vp, $withdrewTurn)['opponent_vp'];
            }
        }

        $scrip = $data['scrip_override'] ?? CampaignRules::scripFromGame(
            vp: $vp,
            won: $data['won'],
            crewCr: $crewCr,
            opponentCr: $opponentCr,
        );

        $advanced = $this->lockAndAdvance($aftermath, 2, function (CampaignAftermath $locked) use ($scrip, $game, $isCrewA, $crewCr, $opponentCr) {
            // Keep the corrected ratings on the game, so going back to Payday shows them and the Recap reads the same numbers. The opponent's side
            // is only rewritten when there is no opposing crew (their own Aftermath owns it otherwise).
            $game->update($isCrewA
                ? ['cr_a' => $crewCr] + ($game->crew_b_id === null ? ['cr_b' => $opponentCr] : [])
                : ['cr_b' => $crewCr]);
            $locked->update([
                'scrip_earned' => $scrip,
                'current_phase' => 3,
            ]);
            $locked->crew()->increment('scrip', $scrip);
        });

        if (! $advanced) {
            return redirect()->route('campaigns.aftermaths.show', $aftermath);
        }

        return redirect()->route('campaigns.aftermaths.show', $aftermath)
            ->withMessage("Earned {$scrip} scrip. On to Barter.");
    }

    /**
     * Phase 3 — Barter (pg 21–30). One flip determines which equipment the
     * crew may buy from the catalog. Items are eligible iff:
     *   - is_always_available, OR
     *   - br === flip_value (exact match) AND the flipped suit matches one of
     *     the item's own two-suit flip pool (campaign_pool_suit_a/b) — this
     *     pool belongs to the equipment itself, not the crew's keywords.
     * A red joker adds one pick from the Those Who Thirst sub-table
     * (`ttw_pickup`, pg 29-30).
     *
     * Purchases deduct cc from crew.scrip; insufficient scrip is rejected.
     */
    public function barter(CampaignAftermathBarterRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase !== 3) {
            return redirect()->back();
        }

        $data = $request->validated();

        $crew = $aftermath->crew;
        $purchaseIds = $data['purchases'] ?? [];

        // The barter flip + BR/suit eligibility is resolved at the table by the
        // player (pg 21-30); the app just records what they bought. Look up the
        // chosen equipment by id, tally cc, and charge scrip.
        $items = Upgrade::query()
            ->where('game_mode_type', GameModeTypeEnum::Campaign->value)
            ->where('campaign_upgrade_kind', 'equipment')
            ->whereIn('id', $purchaseIds)
            ->get();

        // Those Who Thirst items are a separate red-joker sub-table pick
        // (pg 30) — not purchasable via the normal barter list.
        $ttwItem = $items->firstWhere('campaign_ttw_only', true);
        if ($ttwItem) {
            return redirect()->back()->withMessage(
                "{$ttwItem->name} is a Those Who Thirst item and can't be bartered normally.",
                null,
                MessageTypeEnum::error,
            );
        }

        // Red-joker pickup from the Those Who Thirst table (pg 29-30).
        $ttwPickup = null;
        if (! empty($data['ttw_pickup'])) {
            $ttwPickup = Upgrade::query()
                ->where('game_mode_type', GameModeTypeEnum::Campaign->value)
                ->where('campaign_upgrade_kind', 'equipment')
                ->where('campaign_ttw_only', true)
                ->find($data['ttw_pickup']);
            if (! $ttwPickup) {
                return redirect()->back()->withMessage('That is not a Those Who Thirst item.', null, MessageTypeEnum::error);
            }

            // A crew may hold one TTW item at a time (Omen's Mark excepted); a second flip is simply ignored.
            $ownedTtw = CampaignEquipment::query()
                ->where('campaign_crew_id', $crew->id)
                ->active()
                // A Corrupted Pawns starting item doesn't count against the limit (pg 146).
                ->where('source', '!=', StartingArsenalController::CORRUPTED_PAWNS_SOURCE)
                ->whereHas('catalog', fn ($q) => $q->where('campaign_ttw_only', true));
            $blocked = $ttwPickup->campaign_is_omens_mark
                ? (clone $ownedTtw)->where('equipment_upgrade_id', $ttwPickup->id)->exists()
                : (clone $ownedTtw)->whereHas('catalog', fn ($q) => $q->where('campaign_is_omens_mark', false))->exists();
            if ($blocked) {
                return redirect()->back()->withMessage(
                    $ttwPickup->campaign_is_omens_mark
                        ? "Your crew already carries {$ttwPickup->name}."
                        : 'Your crew already has a Those Who Thirst item — ignore this result (pg 29).',
                    null,
                    MessageTypeEnum::error,
                );
            }
        }

        // Unique equipment (pg 21) — a crew may only ever hold one active
        // instance at a time.
        $ownedUniqueIds = CampaignEquipment::query()
            ->where('campaign_crew_id', $crew->id)
            ->active()
            ->whereIn('equipment_upgrade_id', $items->where('campaign_is_unique', true)->pluck('id'))
            ->pluck('equipment_upgrade_id')
            ->all();
        $duplicateUnique = $items->first(fn (Upgrade $u) => $u->campaign_is_unique && in_array($u->id, $ownedUniqueIds, true));
        if ($duplicateUnique) {
            return redirect()->back()->withMessage(
                "{$duplicateUnique->name} is unique — your crew already has one.",
                null,
                MessageTypeEnum::error,
            );
        }

        $totalCc = (int) $items->sum('campaign_cc') + (int) ($ttwPickup ? $ttwPickup->campaign_cc : 0);

        if ($totalCc > $crew->scrip) {
            return redirect()->back()->withMessage(
                "Not enough scrip — needs {$totalCc}, have {$crew->scrip}.",
                null,
                MessageTypeEnum::error,
            );
        }

        // Not enforced in this pass: campaign_leader_only, campaign_non_unique_only,
        // campaign_is_omens_mark, campaign_annihilate_after_game — these require a
        // per-model equipment-attachment step this schema doesn't have (equipment
        // is a crew-level bucket, not tied to a specific arsenal model/leader).

        $advanced = $this->lockAndAdvance($aftermath, 3, function (CampaignAftermath $locked) use ($crew, $items, $ttwPickup, $totalCc) {
            if ($ttwPickup) {
                CampaignEquipment::create([
                    'campaign_crew_id' => $crew->id,
                    'equipment_upgrade_id' => $ttwPickup->id,
                    'source' => 'joker',
                    'acquired_aftermath_id' => $locked->id,
                ]);
            }

            foreach ($items as $eq) {
                CampaignEquipment::create([
                    'campaign_crew_id' => $crew->id,
                    // Post-consolidation FK points at upgrades.id.
                    'equipment_upgrade_id' => $eq->id,
                    'source' => $eq->campaign_ttw_only ? 'joker' : 'barter',
                    'acquired_aftermath_id' => $locked->id,
                ]);
            }

            if ($totalCc > 0) {
                $crew->decrement('scrip', $totalCc);
            }

            $locked->update(['current_phase' => 4]);
        });

        if (! $advanced) {
            return redirect()->route('campaigns.aftermaths.show', $aftermath);
        }

        return redirect()->route('campaigns.aftermaths.show', $aftermath)
            ->withMessage($items->isEmpty() && ! $ttwPickup
                ? 'Barter skipped. On to Advance Leader.'
                : 'Bartered '.($items->count() + ($ttwPickup ? 1 : 0)).' item(s) for '.$totalCc.' scrip. On to Advance Leader.');
    }

    /**
     * Phase 5 — Back-Alley Doctor (pg 33). Per-injury attempt: pay 1 scrip,
     * flip, resolve to a doctor result, apply the outcome. The doctor keeps
     * the scrip regardless of outcome (pg 33 explicit).
     *
     * Outcomes:
     *   - no_effect: do nothing
     *   - removed: detach the injury pivot row
     *   - added_injury: insert a NEW injury (Oops — "attach an injury upgrade")
     *   - gained_undead / gained_construct: detach + add characteristic
     *   - lucky_miss_reflip: detach + remove, follow-up reflip on Lucky Miss
     *     table is deferred to next iteration
     */
    public function doctor(CampaignAftermathDoctorRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase !== 5) {
            return redirect()->back();
        }

        // No Injuries optional rule (pg 146): Phase 5 (Doctor) + Phase 6
        // (Determine Injuries) are skipped. Lock the aftermath here.
        if ($this->skipInjuryPhases($aftermath)) {
            $this->lockAndAdvance($aftermath, 5, function (CampaignAftermath $locked) {
                $locked->update(['current_phase' => 7, 'status' => 'locked']);
            });

            return redirect()->route('campaigns.crews.arsenal.show', [
                $aftermath->campaignGame->campaign_id, $aftermath->crew->share_code,
            ])->withMessage('No Injuries optional rule — Phases 5 + 6 skipped, aftermath complete.');
        }

        $data = $request->validated();

        $attempts = $data['attempts'] ?? [];
        $crew = $aftermath->crew;
        $scripCost = count($attempts);

        // Ownership check on every targeted injury pivot. Cross-crew references
        // are rejected up front rather than silently dropped — otherwise the
        // scrip cost gets charged for attempts that never actually fire.
        // A pivot targets exactly one of a standard arsenal model or a
        // leader/totem CustomCharacter, so ownership is checked across both.
        if (! empty($attempts)) {
            $pivotIds = array_map(fn ($a) => (int) $a['injury_pivot_id'], $attempts);
            $ownedCount = DB::table('campaign_arsenal_model_injuries as ami')
                ->leftJoin('campaign_arsenal_models as cam', 'cam.id', '=', 'ami.campaign_arsenal_model_id')
                ->leftJoin('custom_characters as cc', 'cc.id', '=', 'ami.custom_character_id')
                ->whereIn('ami.id', $pivotIds)
                ->where(function ($q) use ($crew) {
                    $q->where('cam.campaign_crew_id', $crew->id)
                        ->orWhere('cc.campaign_crew_id', $crew->id);
                })
                ->count();
            if ($ownedCount !== count($pivotIds)) {
                return redirect()->back()->withMessage(
                    'One or more doctor attempts target an injury that does not belong to your crew.',
                    null,
                    MessageTypeEnum::error,
                );
            }
        }

        if ($scripCost > $crew->scrip) {
            return redirect()->back()->withMessage(
                "Not enough scrip — doctor attempts cost {$scripCost}, have {$crew->scrip}.",
                null,
                MessageTypeEnum::error,
            );
        }

        $advanced = $this->lockAndAdvance($aftermath, 5, function (CampaignAftermath $locked) use ($crew, $attempts, $scripCost) {
            foreach ($attempts as $attempt) {
                $pivot = DB::table('campaign_arsenal_model_injuries')
                    ->where('id', $attempt['injury_pivot_id'])
                    ->first();
                if (! $pivot) {
                    continue;
                }

                if ($pivot->custom_character_id !== null) {
                    $this->resolveDoctorAttemptForCustomChar($pivot, $attempt, $crew, $locked);

                    continue;
                }

                $model = CampaignArsenalModel::query()->whereKey($pivot->campaign_arsenal_model_id)->lockForUpdate()->first();
                if (! $model || $model->campaign_crew_id !== $crew->id) {
                    continue;
                }

                // The player picked the result row they flipped at the table.
                $result = BackAlleyDoctorResult::query()->whereKey($attempt['result_id'])->first();

                $outcome = $result ? $result->outcome_kind : BackAlleyDoctorOutcomeEnum::NoEffect;

                // Outcomes that annihilate the targeted injury. RemovedAndReflip
                // (flip 9) removes it AND then reflips for a fresh one below.
                $removesInjury = in_array($outcome, [
                    BackAlleyDoctorOutcomeEnum::Removed,
                    BackAlleyDoctorOutcomeEnum::RemovedAndReflip,
                    BackAlleyDoctorOutcomeEnum::GainedUndead,
                    BackAlleyDoctorOutcomeEnum::GainedConstruct,
                    BackAlleyDoctorOutcomeEnum::LuckyMissReflip,
                ], true);
                if ($removesInjury) {
                    DB::table('campaign_arsenal_model_injuries')->where('id', $pivot->id)->delete();
                }

                // GainedUndead / GainedConstruct: append the characteristic to
                // the model's gained_characteristics JSON column.
                if ($outcome === BackAlleyDoctorOutcomeEnum::GainedUndead || $outcome === BackAlleyDoctorOutcomeEnum::GainedConstruct) {
                    $newCharacteristic = $outcome === BackAlleyDoctorOutcomeEnum::GainedUndead ? 'Undead' : 'Construct';
                    $current = $model->gained_characteristics ?? [];
                    if (! in_array($newCharacteristic, $current, true)) {
                        $current[] = $newCharacteristic;
                        $model->update(['gained_characteristics' => $current]);
                    }
                }

                // AddedInjury ("Oops", original stays) and RemovedAndReflip (flip
                // 9, original already removed above) both attach a NEW injury from
                // the client-supplied reflip. attachInjury() enforces flesh-wound /
                // duplicate / 3-injury annihilation / titled-cascade rules.
                $addedInjuryPivotId = null;
                if ($outcome === BackAlleyDoctorOutcomeEnum::AddedInjury || $outcome === BackAlleyDoctorOutcomeEnum::RemovedAndReflip) {
                    $newInjuryId = $attempt['added_injury_upgrade_id'] ?? null;
                    if ($newInjuryId !== null) {
                        $newInjury = Upgrade::query()
                            ->where('game_mode_type', GameModeTypeEnum::Campaign->value)
                            ->where('campaign_upgrade_kind', 'injury')
                            ->whereKey($newInjuryId)
                            ->first();
                        if ($newInjury && $model->attachInjury($newInjury, $locked->id)) {
                            $addedInjuryPivotId = DB::table('campaign_arsenal_model_injuries')
                                ->where('campaign_arsenal_model_id', $model->id)
                                ->where('injury_upgrade_id', $newInjury->id)
                                ->orderByDesc('id')
                                ->value('id');
                        }
                    }
                }

                // LuckyMissReflip (red joker, pg 33): the injury was annihilated
                // above; the model then flips on the Lucky Miss table and keeps
                // the result. An any-joker Lucky Miss flip is Doppelganger — a
                // free copy joins this crew's arsenal (pg 36).
                $createdCopyModelId = null;
                if ($outcome === BackAlleyDoctorOutcomeEnum::LuckyMissReflip) {
                    if (! empty($attempt['lucky_miss_is_joker'])) {
                        $createdCopyModelId = $model->copyForCampaign($model->campaign_crew_id, 'doppelganger', ignoredForLimits: true)->id;
                    } else {
                        $luckyMiss = LuckyMiss::query()
                            ->where('flip_value', $attempt['lucky_miss_flip_value'] ?? null)
                            ->where('is_doppelganger', false)
                            ->first();
                        if ($luckyMiss) {
                            $model->applyLuckyMiss($luckyMiss->id);
                        }
                    }
                }

                // NoEffect and AddedInjury leave the original injury attached.

                DB::table('campaign_aftermath_doctor')->insert([
                    'campaign_aftermath_id' => $locked->id,
                    'target_arsenal_model_id' => $model->id,
                    'target_custom_character_id' => null,
                    // A "removed" outcome already deleted the injury pivot above,
                    // so the audit row keeps a null reference (FK is nullOnDelete)
                    // rather than a dangling id that fails the FK in MySQL.
                    'target_injury_id' => $removesInjury ? null : $pivot->id,
                    // Captured so "go back a phase" can restore/delete exactly
                    // what this outcome removed/added.
                    'removed_injury_upgrade_id' => $removesInjury ? $pivot->injury_upgrade_id : null,
                    'added_injury_pivot_id' => $addedInjuryPivotId,
                    'created_copy_model_id' => $createdCopyModelId,
                    // No raw flip value any more — the player records the chosen
                    // result row, not a flip number (column is nullable).
                    'flip_value' => null,
                    'cheated' => (bool) ($attempt['cheated'] ?? false),
                    'outcome' => $outcome->value,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($scripCost > 0) {
                $crew->decrement('scrip', $scripCost);
            }

            $locked->update(['current_phase' => 6]);
        });

        if (! $advanced) {
            return redirect()->route('campaigns.aftermaths.show', $aftermath);
        }

        return redirect()->route('campaigns.aftermaths.show', $aftermath)
            ->withMessage('Doctor attempts resolved ('.$scripCost.' scrip spent).');
    }

    /**
     * Skip the current phase with a "no action this game" annotation. Every
     * phase has its own dedicated handler now (draw-hand, payday, barter,
     * advance-leader, doctor, determine-injuries), so this endpoint is the
     * intentional skip path — the player declares "nothing to record" for
     * this phase.
     *
     * We log the skip on `hand_used` so the aftermath history shows the
     * choice rather than silently advancing.
     */
    public function advance(Request $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        // Phase 2 (Payday) is mandatory and cannot be skipped (pg 21).
        if ($aftermath->current_phase < 1 || $aftermath->current_phase >= 6 || $aftermath->current_phase === 2) {
            return redirect()->back();
        }

        $this->lockAndAdvance($aftermath, $aftermath->current_phase, function (CampaignAftermath $locked) {
            $skipped = $locked->hand_used ?? [];
            $skipped[] = [
                'phase' => $locked->current_phase,
                'used_for' => 'skip',
                'notes' => 'Player intentionally skipped this phase.',
                'at' => now()->toISOString(),
            ];

            $locked->update([
                'current_phase' => $locked->current_phase + 1,
                'hand_used' => $skipped,
            ]);
        });

        return redirect()->route('campaigns.aftermaths.show', $aftermath);
    }

    /**
     * Undo whatever the previous phase wrote and step `current_phase` back by
     * one — lets the player fix a mistyped answer instead of living with it
     * for the rest of the campaign. Each phase persists immediately on
     * submit (see `lockAndAdvance()`), so "going back" means mechanically
     * reversing that phase's specific writes, not just re-showing a form.
     *
     * Reversible through Phase 6 (i.e. up to and including undoing Phase 5,
     * Back-Alley Doctor) while `status` is still 'open' — once Phase 6's own
     * `determineInjuries()` submit locks the aftermath, `goBack()` refuses
     * (the review screen in Phase 6 is the guard against a mistake there;
     * see Aftermath.vue's review sub-step).
     */
    public function goBack(Request $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase <= 1 || $aftermath->current_phase > 6 || $aftermath->status !== 'open') {
            return redirect()->back();
        }

        $reverted = $this->lockAndRevert($aftermath, $aftermath->current_phase, function (CampaignAftermath $locked) {
            match ($locked->current_phase) {
                2 => $this->revertToDrawHand($locked),
                3 => $this->revertToPayday($locked),
                4 => $this->revertToBarter($locked),
                5 => $this->revertToAdvanceLeader($locked),
                6 => $this->revertToDoctor($locked),
                default => null,
            };
        });

        if (! $reverted) {
            return redirect()->route('campaigns.aftermaths.show', $aftermath);
        }

        return redirect()->route('campaigns.aftermaths.show', $aftermath)
            ->withMessage('Went back a phase — pick up where you left off.');
    }

    /** Reverse Phase 1 (Draw Hand) — clears the recorded hand size. */
    private function revertToDrawHand(CampaignAftermath $locked): void
    {
        $locked->update([
            'hand_drawn' => null,
            'hand_used' => $this->popSkipEntry($locked, 1),
            'current_phase' => 1,
        ]);
    }

    /**
     * Reverse Phase 2 (Payday) — refunds the scrip it granted. Payday can't
     * be skipped (see `advance()`'s guard), so this is always a real refund.
     */
    private function revertToPayday(CampaignAftermath $locked): void
    {
        if ($locked->scrip_earned > 0) {
            $locked->crew()->decrement('scrip', $locked->scrip_earned);
        }
        $locked->update([
            'scrip_earned' => 0,
            'current_phase' => 2,
        ]);
    }

    /** Reverse Phase 3 (Barter) — deletes the purchases and refunds their cc. */
    private function revertToBarter(CampaignAftermath $locked): void
    {
        $items = CampaignEquipment::query()
            ->where('acquired_aftermath_id', $locked->id)
            ->whereIn('source', ['barter', 'joker'])
            ->with('catalog:id,campaign_cc')
            ->get();

        $refund = (int) $items->sum(fn (CampaignEquipment $e) => $e->catalog->campaign_cc ?? 0);
        if ($items->isNotEmpty()) {
            CampaignEquipment::query()->whereIn('id', $items->pluck('id'))->delete();
        }
        if ($refund > 0) {
            $locked->crew()->increment('scrip', $refund);
        }

        $locked->update([
            'hand_used' => $this->popSkipEntry($locked, 3),
            'current_phase' => 3,
        ]);
    }

    /**
     * Reverse Phase 4 (Advance Leader) — deletes every advancement this
     * aftermath granted (via the same per-row reversal `LeaderAdvancement
     * Controller::destroy()` uses, so both stay in sync) and unfills exactly
     * the XP-track boxes this aftermath's game filled.
     */
    private function revertToAdvanceLeader(CampaignAftermath $locked): void
    {
        $locked->loadMissing('crew.leader');
        $crew = $locked->crew;
        $leader = $crew->leader;

        if ($leader) {
            $advancementService = app(LeaderAdvancementService::class);
            $advancements = CampaignLeaderAdvancement::query()
                ->where('custom_character_id', $leader->id)
                ->where('source_aftermath_id', $locked->id)
                ->get();
            foreach ($advancements as $advancement) {
                $advancementService->revertAdvancement($leader, $advancement, $crew);
                $advancement->delete();
            }

            // Unfill the LAST N filled boxes, N = xp_earned — safe because
            // fills always happen in ascending index order and nothing else
            // fills boxes between this aftermath's Phase 4 submit and an
            // immediate undo.
            $toUnfill = $locked->xp_earned ?? 0;
            if ($toUnfill > 0) {
                $track = $leader->xp_track ?? [];
                for ($i = count($track) - 1; $i >= 0 && $toUnfill > 0; $i--) {
                    if (! empty($track[$i]['filled'])) {
                        $track[$i]['filled'] = false;
                        $toUnfill--;
                    }
                }
                $leader->update(['xp_track' => $track]);
            }
        }

        $locked->update([
            'xp_earned' => null,
            'current_phase' => 4,
        ]);
    }

    /**
     * Reverse Phase 5 (Back-Alley Doctor) — walks each attempt newest-first
     * and undoes exactly what it did, using the `removed_injury_upgrade_id`
     * / `added_injury_pivot_id` / `created_copy_model_id` captured at
     * write-time (see `doctor()`), then refunds the 1-scrip-per-attempt cost.
     *
     * Known limitation, accepted as a narrow edge case: if the reflipped
     * injury a doctor attempt added was itself self-annihilating ("Killed
     * Off"), `attachInjury()`/`attachInjuryToCustomChar()` annihilate the
     * target directly and store no pivot row at all — there's nothing here
     * to detect and reverse that specific annihilation. The far more common
     * "this doctor attempt's own added injury pushed the model to 3 and
     * annihilated it" case IS reversed below.
     */
    private function revertToDoctor(CampaignAftermath $locked): void
    {
        $rows = DB::table('campaign_aftermath_doctor')
            ->where('campaign_aftermath_id', $locked->id)
            ->orderByDesc('id')
            ->get();

        foreach ($rows as $row) {
            $outcome = BackAlleyDoctorOutcomeEnum::from($row->outcome);

            if ($row->removed_injury_upgrade_id !== null) {
                DB::table('campaign_arsenal_model_injuries')->insert([
                    'campaign_arsenal_model_id' => $row->target_arsenal_model_id,
                    'custom_character_id' => $row->target_custom_character_id,
                    'injury_upgrade_id' => $row->removed_injury_upgrade_id,
                    'acquired_aftermath_id' => $locked->id,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            if ($outcome === BackAlleyDoctorOutcomeEnum::GainedUndead || $outcome === BackAlleyDoctorOutcomeEnum::GainedConstruct) {
                $this->removeGainedCharacteristic($row, $outcome === BackAlleyDoctorOutcomeEnum::GainedUndead ? 'Undead' : 'Construct');
            }

            if ($row->added_injury_pivot_id !== null) {
                DB::table('campaign_arsenal_model_injuries')->where('id', $row->added_injury_pivot_id)->delete();
                $this->reviveIfNoLongerOverInjured($row);
            }

            if ($row->created_copy_model_id !== null) {
                CampaignArsenalModel::query()->whereKey($row->created_copy_model_id)->delete();
            }

            // A Lucky Miss (not Doppelganger) always appends the LAST entry
            // in gained_lucky_miss_ids — popping it here, in strict reverse-
            // chronological order across this aftermath's own rows, undoes
            // exactly that append without needing to store which id it was.
            if ($outcome === BackAlleyDoctorOutcomeEnum::LuckyMissReflip && $row->created_copy_model_id === null && $row->target_arsenal_model_id !== null) {
                $model = CampaignArsenalModel::find($row->target_arsenal_model_id);
                if ($model) {
                    $ids = $model->gained_lucky_miss_ids ?? [];
                    array_pop($ids);
                    $model->update(['gained_lucky_miss_ids' => $ids]);
                }
            }
        }

        DB::table('campaign_aftermath_doctor')->where('campaign_aftermath_id', $locked->id)->delete();

        if ($rows->count() > 0) {
            $locked->crew()->increment('scrip', $rows->count());
        }

        $locked->update(['current_phase' => 5]);
    }

    private function removeGainedCharacteristic(object $row, string $characteristic): void
    {
        if ($row->target_arsenal_model_id !== null) {
            $model = CampaignArsenalModel::find($row->target_arsenal_model_id);
            if ($model) {
                $model->update(['gained_characteristics' => array_values(array_diff($model->gained_characteristics ?? [], [$characteristic]))]);
            }

            return;
        }

        $char = CustomCharacter::find($row->target_custom_character_id);
        if ($char) {
            $char->update(['characteristics' => array_values(array_diff($char->characteristics ?? [], [$characteristic]))]);
        }
    }

    /**
     * If deleting this row's added injury pivot brought the target back
     * under the 3-injury annihilation threshold, and it's currently marked
     * annihilated, revive it — the most common way a Doctor attempt
     * annihilates a target is its own "Oops" injury being the third one.
     */
    private function reviveIfNoLongerOverInjured(object $row): void
    {
        if ($row->target_arsenal_model_id !== null) {
            $model = CampaignArsenalModel::find($row->target_arsenal_model_id);
            if ($model && $model->annihilated_at !== null && $model->injuries()->count() < 3) {
                $model->update(['annihilated_at' => null]);
            }

            return;
        }

        $char = CustomCharacter::find($row->target_custom_character_id);
        if ($char && $char->annihilated_at !== null) {
            $count = DB::table('campaign_arsenal_model_injuries')->where('custom_character_id', $char->id)->count();
            if ($count < 3) {
                $char->update(['annihilated_at' => null]);
            }
        }
    }

    /**
     * Pops the trailing `hand_used` skip-marker for $phase, if the phase we're
     * reversing away from was actually reached via `advance()`'s skip path
     * rather than a real submission — keeps the skip-history clean rather
     * than leaving a stale "skipped phase 3" entry after the player goes
     * back and actually bartered something.
     *
     * @return array<int, array<string, mixed>>
     */
    private function popSkipEntry(CampaignAftermath $locked, int $phase): array
    {
        $entries = $locked->hand_used ?? [];
        $last = end($entries);
        if ($last && ($last['phase'] ?? null) === $phase && ($last['used_for'] ?? null) === 'skip') {
            array_pop($entries);
        }

        return array_values($entries);
    }

    /**
     * Phase 4 — Advance Leader (pg 31–32). Two things happen:
     *
     *   1. XP earned this game (cap 3 per CampaignRules::xpFromGame) fills the
     *      next N unfilled boxes on the Leadership Experience track.
     *   2. For each numbered box reached, the player picks an advancement
     *      (table + catalog row). We write a `campaign_leader_advancements`
     *      row per pick; the renderer composes the final action/ability list
     *      by walking these.
     *
     * This iteration accepts the picks at face value — full flip-value validation
     * + auto action-attachment for triggers/Skl-boosts are deferred until the
     * catalog data is fully entered and the picker UI can preview the
     * composed Leader card.
     */
    public function advanceLeader(CampaignAftermathAdvanceLeaderRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase !== 4) {
            return redirect()->back();
        }

        $data = $request->validated();

        $aftermath->loadMissing('crew');
        $leader = $aftermath->crew->leader;

        if (! $leader) {
            return redirect()->back()->withMessage(
                'No active leader for this crew — build one first.',
                null,
                MessageTypeEnum::error,
            );
        }

        // Compute XP from the canonical rule (pg 31), gating the conditional
        // bonuses on the Leader's actual tag. A leader with no tag earns only
        // the play (+1) and lost (+1) points.
        $tag = LeaderTagEnum::tryFrom((string) ($leader->tag ?? ''));
        $xpEarned = $tag === null
            ? min(3, 1 + ($data['lost'] ? 1 : 0))
            : CampaignRules::xpFromGame(
                tag: $tag,
                bruiserKilledNonPeon: $data['bruiser_killed_non_peon'],
                strategistInteractedInEnemyDz: $data['strategist_interacted'],
                lost: $data['lost'],
            );

        // "3 XP per game (outside of optional rules, equipment, etc.)" (pg 31): effects like Cruel Lessons (pg 40,
        // +1 XP in the aftermath after killing the enemy leader) sit on top of that cap.
        $xpEarned += (int) ($data['bonus_xp'] ?? 0);

        // Rule enforcement before we mutate state. Reject the batch if any
        // advancement violates a rule — better than partial application.
        $advancementService = app(LeaderAdvancementService::class);
        $rejection = $advancementService->validate($leader, $data['advancements'] ?? []);
        if ($rejection !== null) {
            return redirect()->back()->withMessage($rejection, null, MessageTypeEnum::error);
        }

        $advanced = $this->lockAndAdvance($aftermath, 4, function (CampaignAftermath $locked) use ($leader, $data, $xpEarned, $advancementService) {
            // Lazy-init the XP track to the canonical 39-box layout the first
            // time we touch it.
            $track = $leader->xp_track ?? CustomCharacter::defaultXpTrack();
            $toFill = $xpEarned;
            foreach ($track as $i => $box) {
                if ($toFill <= 0) {
                    break;
                }
                if (! $box['filled']) {
                    $track[$i]['filled'] = true;
                    $toFill--;
                }
            }
            $leader->update(['xp_track' => $track]);

            $advancementService->create($leader, $data['advancements'] ?? [], $locked->id);

            // The actual boxes filled (not the requested $xpEarned) — the
            // track could already have fewer unfilled boxes left than that.
            // Recorded so "go back a phase" unfills exactly this many.
            $locked->update(['current_phase' => 5, 'xp_earned' => $xpEarned - $toFill]);
        });

        if (! $advanced) {
            return redirect()->route('campaigns.aftermaths.show', $aftermath);
        }

        return redirect()->route('campaigns.aftermaths.show', $aftermath)
            ->withMessage("Advanced Leader: {$xpEarned} XP, ".count($data['advancements'] ?? []).' advancement(s).');
    }

    /**
     * Phase 6 — Determine Injuries. Accepts a list of `{ model_id, flip_value,
     * suit }` from the client (which flipped the deck) and writes injury rows.
     * Annihilation logic: if a model has 3+ injuries after this phase, mark it
     * annihilated.
     */
    public function determineInjuries(Request $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        if ($aftermath->current_phase !== 6) {
            return redirect()->back();
        }

        $data = $request->validate([
            'flips' => ['nullable', 'array'],
            // Exactly one of arsenal_model_id / custom_character_id must be set.
            // arsenal_model_id → standard crew model; custom_character_id → leader/totem.
            'flips.*.arsenal_model_id' => ['nullable', 'integer', 'exists:campaign_arsenal_models,id'],
            'flips.*.custom_character_id' => ['nullable', 'integer', 'exists:custom_characters,id'],
            // A red-joker kill is a "Close Call" → the model flips on the Lucky
            // Miss table instead of taking an injury (pg 35-36). A black joker is
            // "Traitor" → the model defects (pg 34). flip_value / suit_pool are
            // only required for a normal injury flip.
            'flips.*.is_red_joker' => ['nullable', 'boolean'],
            'flips.*.is_black_joker' => ['nullable', 'boolean'],
            // A cheated Red Joker doesn't earn the Lucky Miss reflip (pg 35) —
            // only an honestly-flipped Red Joker triggers that table.
            'flips.*.cheated' => ['nullable', 'boolean'],
            // Set when the Lucky Miss flip itself is a joker → Doppelganger.
            'flips.*.lucky_miss_is_joker' => ['nullable', 'boolean'],
            // The injury is now chosen directly (the player resolves the flip at
            // the table and picks the matching injury); absent for joker flips.
            'flips.*.injury_upgrade_id' => ['nullable', 'integer', 'exists:upgrades,id'],
            'flips.*.lucky_miss_flip_value' => ['nullable', 'integer', 'min:1', 'max:13'],
            // The crew a Traitor (black joker) defector joins. Defaults to the
            // game's opponent, but solo-logged games have no opponent crew
            // (crew_b_id is null), so the player picks a destination crew from
            // the campaign. Must be another crew in the same campaign.
            'flips.*.traitor_target_crew_id' => ['nullable', 'integer', Rule::exists('campaign_crews', 'id')
                ->where('campaign_id', $aftermath->campaignGame->campaign_id)],
            // Optional freeform journal entry for this game (pg n/a — not a
            // rules mechanic), shown chronologically on the Arsenal Sheet.
            'story_entry' => ['nullable', 'string', 'max:5000'],
            // The Omen's Mark carrier was killed by an enemy → the mark moves to that enemy's crew (pg 30).
            'omens_mark_killed' => ['nullable', 'boolean'],
        ]);

        $flips = $data['flips'] ?? [];

        // Traitor (black joker) doesn't make sense for a leader/totem — it
        // can't defect and keep leading the opponent's crew. The book's fix is
        // a reflip (pg 34). The server can't reflip a physically-flipped card
        // itself, so reject up front (before touching scrip/injuries) and tell
        // the player to reflip at the table and resubmit with the new result.
        foreach ($flips as $f) {
            if (! empty($f['custom_character_id']) && ! empty($f['is_black_joker'])) {
                return redirect()->back()->withMessage(
                    'A black joker on your Leader/Totem is a reflip, not a Traitor result — flip again and resubmit.',
                    null,
                    MessageTypeEnum::error,
                );
            }
        }

        // Opponent crew (if any) receives Traitor defectors by default.
        $game = $aftermath->campaignGame;
        $opponentCrewId = $game->crew_a_id === $aftermath->campaign_crew_id ? $game->crew_b_id : $game->crew_a_id;

        $storyEntry = $data['story_entry'] ?? null;

        $omensMarkKilled = (bool) ($data['omens_mark_killed'] ?? false);

        $this->lockAndAdvance($aftermath, 6, function (CampaignAftermath $locked) use ($flips, $opponentCrewId, $storyEntry, $omensMarkKilled) {
            if ($omensMarkKilled) {
                $this->passOmensMark($locked, $opponentCrewId);
            }

            foreach ($flips as $f) {
                $customCharId = ! empty($f['custom_character_id']) ? (int) $f['custom_character_id'] : null;
                $arsenalModelId = ! empty($f['arsenal_model_id']) ? (int) $f['arsenal_model_id'] : null;

                if ($customCharId !== null) {
                    // ── Leader / Totem path ──────────────────────────────────
                    $char = CustomCharacter::query()
                        ->whereKey($customCharId)
                        ->where('campaign_crew_id', $locked->campaign_crew_id)
                        ->lockForUpdate()
                        ->first();
                    if (! $char || $char->annihilated_at !== null) {
                        continue;
                    }

                    // Rejected up front (see above) — a black joker on a leader/
                    // totem is a reflip, never reaches this point. Safety net only.
                    if (! empty($f['is_black_joker'])) {
                        continue;
                    }

                    // Red joker (Close Call): the leader/totem survives with no
                    // injury taken. Doppelganger doesn't apply to a one-of-a-kind
                    // leader/totem (no duplicate arsenal copy), so this is a plain
                    // reprieve rather than a Lucky Miss table flip.
                    if (! empty($f['is_red_joker'])) {
                        continue;
                    }

                    if (empty($f['injury_upgrade_id'])) {
                        continue;
                    }
                    $injury = Upgrade::query()
                        ->where('game_mode_type', GameModeTypeEnum::Campaign->value)
                        ->where('campaign_upgrade_kind', 'injury')
                        ->whereKey($f['injury_upgrade_id'])
                        ->first();
                    if (! $injury) {
                        continue;
                    }

                    $this->attachInjuryToCustomChar($char, $injury, $locked->id);

                    continue;
                }

                if ($arsenalModelId === null) {
                    continue;
                }

                // ── Standard arsenal model path ──────────────────────────────
                // Pessimistic lock so the dup-check + count + annihilation in
                // attachInjury() is atomic against concurrent submissions.
                $model = CampaignArsenalModel::query()
                    ->whereKey($arsenalModelId)
                    ->lockForUpdate()
                    ->first();
                if (! $model || $model->campaign_crew_id !== $locked->campaign_crew_id) {
                    continue;
                }

                // Black joker (Traitor): the model defects. It's annihilated from
                // this crew and, if an opponent crew is recorded, joins theirs
                // with its injuries (pg 34). Solo / no-opponent → just annihilate.
                if (! empty($f['is_black_joker'])) {
                    // Player-chosen destination wins, else the game's opponent.
                    // Never let a model defect back to its own crew.
                    $targetCrewId = $f['traitor_target_crew_id'] ?? $opponentCrewId;
                    if ($targetCrewId !== null && (int) $targetCrewId !== $model->campaign_crew_id) {
                        $model->copyForCampaign((int) $targetCrewId, 'traitor');
                    }
                    $model->update(['annihilated_at' => now()]);

                    continue;
                }

                // Red joker (Close Call): flip on the Lucky Miss table instead of
                // taking an injury. An any-joker Lucky Miss result is Doppelganger:
                // a free copy of the model joins this crew's arsenal, ignored for
                // model limits (pg 36). A CHEATED red joker doesn't earn this
                // reflip — it just avoids the injury with no bonus (pg 35).
                if (! empty($f['is_red_joker'])) {
                    if (! empty($f['cheated'])) {
                        continue;
                    }

                    if (! empty($f['lucky_miss_is_joker'])) {
                        $model->copyForCampaign($model->campaign_crew_id, 'doppelganger', ignoredForLimits: true);

                        continue;
                    }

                    $luckyMiss = LuckyMiss::query()
                        ->where('flip_value', $f['lucky_miss_flip_value'] ?? null)
                        ->where('is_doppelganger', false)
                        ->first();
                    if ($luckyMiss) {
                        $model->applyLuckyMiss($luckyMiss->id);
                    }

                    continue;
                }

                // The injury is chosen directly from the catalog now (the player
                // resolves the flip at the table). No pick → nothing to attach.
                if (empty($f['injury_upgrade_id'])) {
                    continue;
                }
                $injury = Upgrade::query()
                    ->where('game_mode_type', GameModeTypeEnum::Campaign->value)
                    ->where('campaign_upgrade_kind', 'injury')
                    ->whereKey($f['injury_upgrade_id'])
                    ->first();

                if (! $injury) {
                    continue;
                }

                // Peon / flesh-wound / duplicate / annihilation / titled-cascade
                // rules all live in the model helper now.
                $model->attachInjury($injury, $locked->id);
            }

            $locked->update([
                'current_phase' => 6,
                'status' => 'locked',
                'story_entry' => $storyEntry,
            ]);
        });

        return redirect()->route('campaigns.crews.arsenal.show', [
            $aftermath->campaignGame->campaign_id, $aftermath->crew->share_code,
        ])->withMessage('Aftermath complete.');
    }

    public function finalize(CampaignAftermathFinalizeRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        $data = $request->validated();

        $aftermath->update([
            'status' => 'locked',
            'story_entry' => $data['story_entry'] ?? null,
        ]);

        $this->broadcastToCampaign($aftermath->campaignGame->campaign, new CampaignCrewUpdated($aftermath->crew));

        return redirect()->route('campaigns.crews.arsenal.show', [
            $aftermath->campaignGame->campaign_id, $aftermath->crew->share_code,
        ])->withMessage('Aftermath closed.');
    }

    /**
     * QA: story_entry was write-once (set only by determineInjuries()/
     * finalize() during the wizard, pg 34-35) with no way to fix a typo or
     * add a detail remembered later. Editable afterward regardless of lock
     * status — the wizard itself is locked, but the freeform recap text
     * isn't a game-state field, just narrative.
     */
    public function updateStory(CampaignAftermathUpdateStoryRequest $request, CampaignAftermath $aftermath)
    {
        $this->ensureAftermathOwner($request, $aftermath);

        $data = $request->validated();

        $aftermath->update(['story_entry' => $data['story_entry'] ?? null]);

        return redirect()->back()->withMessage('Story updated.');
    }

    /**
     * Omen's Mark (pg 30): "When this model is killed by an enemy model, annihilate this equipment,
     * then attach an equipment of the same name to the model that received kill credit."
     *
     * @return array{owned: int, carrier_killed: bool}
     */
    private function omensMarkState(CampaignAftermath $aftermath): array
    {
        $marks = CampaignEquipment::query()
            ->where('campaign_crew_id', $aftermath->campaign_crew_id)
            ->active()
            ->whereHas('catalog', fn ($q) => $q->where('campaign_is_omens_mark', true))
            ->get(['id', 'equipment_upgrade_id']);

        if ($marks->isEmpty()) {
            return ['owned' => 0, 'carrier_killed' => false];
        }

        // With a linked tracker game, pre-tick it when one of this player's killed models carried the mark.
        $carrierKilled = false;
        $baseGameId = $aftermath->campaignGame->base_game_id ?? null;
        if ($baseGameId) {
            $userId = $aftermath->crew->user_id;
            $markIds = $marks->pluck('equipment_upgrade_id')->all();
            $carrierKilled = DB::table('game_crew_members as m')
                ->join('game_players as p', 'p.id', '=', 'm.game_player_id')
                ->where('m.game_id', $baseGameId)
                ->where('m.is_killed', true)
                ->where('p.user_id', $userId)
                ->pluck('m.attached_upgrades')
                ->contains(fn ($json) => collect(json_decode((string) $json, true) ?: [])->pluck('id')->intersect($markIds)->isNotEmpty());
        }

        return ['owned' => $marks->count(), 'carrier_killed' => $carrierKilled];
    }

    /** Annihilate this crew's Omen's Mark and hand a fresh one to the opposing crew, if the game had one. */
    private function passOmensMark(CampaignAftermath $locked, ?int $opponentCrewId): void
    {
        $mark = CampaignEquipment::query()
            ->where('campaign_crew_id', $locked->campaign_crew_id)
            ->active()
            ->whereHas('catalog', fn ($q) => $q->where('campaign_is_omens_mark', true))
            ->lockForUpdate()
            ->first();
        if (! $mark) {
            return;
        }

        $mark->update(['annihilated_at' => now()]);

        if ($opponentCrewId) {
            CampaignEquipment::create([
                'campaign_crew_id' => $opponentCrewId,
                'equipment_upgrade_id' => $mark->equipment_upgrade_id,
                'source' => 'joker',
            ]);
        }
    }

    /**
     * Always the crew's full active non-peon roster (arsenal + leader/totem)
     * — a model isn't excluded just because the tracker didn't flag it dead.
     * When a base game is linked, each row also carries `tracker_killed` so
     * the UI can highlight the auto-detected kills as a starting point, but
     * the player can still add an injury flip for any other model the
     * tracker missed or got wrong (see `kills_are_authoritative` on the
     * Aftermath show payload — it now only means "we have a tracker signal
     * to highlight," not "this list is pre-filtered").
     */
    private function killedNonPeonModelsForCrew(CampaignAftermath $aftermath): \Illuminate\Support\Collection
    {
        $baseGameId = $aftermath->campaignGame->base_game_id ?? null;

        $trackerKilledCharacterIds = [];
        $trackerKilledCustomCharIds = [];
        if ($baseGameId) {
            $trackerKilledCharacterIds = DB::table('game_crew_members')
                ->where('game_id', $baseGameId)
                ->where('is_killed', true)
                ->whereNotNull('character_id')
                ->pluck('character_id')
                ->all();

            $trackerKilledCustomCharIds = DB::table('game_crew_members')
                ->where('game_id', $baseGameId)
                ->where('is_killed', true)
                ->whereNotNull('custom_character_id')
                ->pluck('custom_character_id')
                ->all();
        }

        $arsenalRows = CampaignArsenalModel::query()
            ->where('campaign_crew_id', $aftermath->campaign_crew_id)
            ->active()
            ->where('is_peon', false)
            ->with(['character:id,display_name,station,faction', 'customCharacter:id,display_name,station'])
            ->get(['id', 'campaign_crew_id', 'character_id', 'custom_character_id', 'label'])
            ->map(fn ($m) => $this->arsenalModelRow($m, in_array($m->character_id, $trackerKilledCharacterIds, true)))
            ->toBase();

        $customCharRows = $this->customCharacterKillRows($aftermath->campaign_crew_id, $trackerKilledCustomCharIds);

        return $arsenalRows->merge($customCharRows)->values();
    }

    /**
     * Back-Alley Doctor (pg 33) resolution for a leader/totem injury pivot.
     * Mirrors the standard-model branch above, but characteristics are gained
     * on CustomCharacter.characteristics (not gained_characteristics), and
     * LuckyMissReflip is a plain reprieve — no Doppelganger, since a leader/
     * totem is one-of-a-kind and can't spawn a duplicate arsenal copy.
     */
    private function resolveDoctorAttemptForCustomChar(object $pivot, array $attempt, CampaignCrew $crew, CampaignAftermath $locked): void
    {
        $char = CustomCharacter::query()->whereKey($pivot->custom_character_id)->lockForUpdate()->first();
        if (! $char || $char->campaign_crew_id !== $crew->id) {
            return;
        }

        $result = BackAlleyDoctorResult::query()->whereKey($attempt['result_id'])->first();
        $outcome = $result ? $result->outcome_kind : BackAlleyDoctorOutcomeEnum::NoEffect;

        $removesInjury = in_array($outcome, [
            BackAlleyDoctorOutcomeEnum::Removed,
            BackAlleyDoctorOutcomeEnum::RemovedAndReflip,
            BackAlleyDoctorOutcomeEnum::GainedUndead,
            BackAlleyDoctorOutcomeEnum::GainedConstruct,
            BackAlleyDoctorOutcomeEnum::LuckyMissReflip,
        ], true);
        if ($removesInjury) {
            DB::table('campaign_arsenal_model_injuries')->where('id', $pivot->id)->delete();
        }

        if ($outcome === BackAlleyDoctorOutcomeEnum::GainedUndead || $outcome === BackAlleyDoctorOutcomeEnum::GainedConstruct) {
            $newCharacteristic = $outcome === BackAlleyDoctorOutcomeEnum::GainedUndead ? 'Undead' : 'Construct';
            $current = $char->characteristics ?? [];
            if (! in_array($newCharacteristic, $current, true)) {
                $current[] = $newCharacteristic;
                $char->update(['characteristics' => $current]);
            }
        }

        $addedInjuryPivotId = null;
        if ($outcome === BackAlleyDoctorOutcomeEnum::AddedInjury || $outcome === BackAlleyDoctorOutcomeEnum::RemovedAndReflip) {
            $newInjuryId = $attempt['added_injury_upgrade_id'] ?? null;
            if ($newInjuryId !== null) {
                $newInjury = Upgrade::query()
                    ->where('game_mode_type', GameModeTypeEnum::Campaign->value)
                    ->where('campaign_upgrade_kind', 'injury')
                    ->whereKey($newInjuryId)
                    ->first();
                if ($newInjury) {
                    $addedInjuryPivotId = $this->attachInjuryToCustomChar($char, $newInjury, $locked->id);
                }
            }
        }

        // LuckyMissReflip: the injury was already removed above. No Doppelganger
        // branch here (see method docblock) — the reprieve is the entire effect.

        DB::table('campaign_aftermath_doctor')->insert([
            'campaign_aftermath_id' => $locked->id,
            'target_arsenal_model_id' => null,
            'target_custom_character_id' => $char->id,
            'target_injury_id' => $removesInjury ? null : $pivot->id,
            'removed_injury_upgrade_id' => $removesInjury ? $pivot->injury_upgrade_id : null,
            'added_injury_pivot_id' => $addedInjuryPivotId,
            'created_copy_model_id' => null,
            'flip_value' => null,
            'cheated' => (bool) ($attempt['cheated'] ?? false),
            'outcome' => $outcome->value,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Attach an injury upgrade to a leader or totem CustomCharacter.
     * Mirrors CampaignArsenalModel::attachInjury() but stores via custom_character_id.
     * Three distinct injuries → annihilate (set annihilated_at). Returns the
     * created pivot's id (so a Doctor undo can find and delete it), or null
     * when nothing was actually attached.
     */
    private function attachInjuryToCustomChar(CustomCharacter $char, Upgrade $injury, int $aftermathId): ?int
    {
        // Self-annihilating (Killed Off): attempt annihilation, respecting
        // Miraculous Recovery (pg 24) — no row stored either way.
        if ($injury->campaign_annihilates_model) {
            $char->attemptAnnihilation();

            return null;
        }

        // Purely cosmetic "Just a Flesh Wound" results attach nothing.
        if (str_contains(strtolower((string) $injury->name), 'flesh wound')) {
            return null;
        }

        $existingCount = DB::table('campaign_arsenal_model_injuries')
            ->where('custom_character_id', $char->id)
            ->count();

        // No duplicates: ignore if this injury is already attached.
        $alreadyHas = DB::table('campaign_arsenal_model_injuries')
            ->where('custom_character_id', $char->id)
            ->where('injury_upgrade_id', $injury->id)
            ->exists();
        if ($alreadyHas) {
            return null;
        }

        $pivotId = DB::table('campaign_arsenal_model_injuries')->insertGetId([
            'campaign_arsenal_model_id' => null,
            'custom_character_id' => $char->id,
            'injury_upgrade_id' => $injury->id,
            'acquired_aftermath_id' => $aftermathId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        if ($existingCount + 1 >= 3) {
            $char->attemptAnnihilation();
        }

        return $pivotId;
    }

    /**
     * Shape a CampaignArsenalModel as the unified killed-model payload.
     * `custom_character_id` here always stays null — that field means
     * "injuries route via the Leader/Totem custom_character_id column"
     * (see the flips validation docblock below), which never applies to a
     * hired arsenal model regardless of whether it was hired from the
     * official Character catalog or the owner's own CustomCharacter
     * homebrew; both route via `arsenal_model_id` (this row's own `id`).
     * `displayName()` is what resolves the name for either source (plus a
     * label fallback) — using `$m->character?->display_name` directly here
     * left every hired homebrew model showing blank/'—'.
     */
    private function arsenalModelRow(CampaignArsenalModel $m, bool $trackerKilled = false): array
    {
        return [
            'id' => $m->id,
            'campaign_crew_id' => $m->campaign_crew_id,
            'character_id' => $m->character_id,
            'custom_character_id' => null,
            'label' => $m->label,
            'display_name' => $m->displayName(),
            'character' => $m->character ? [
                'id' => $m->character->id,
                'display_name' => $m->character->display_name,
                'station' => $m->character->getRawOriginal('station') ?? '',
            ] : null,
            'tracker_killed' => $trackerKilled,
        ];
    }

    /**
     * Current leader/totem custom characters for this crew — always the full
     * set (regardless of tracker data), each flagged with whether the tracker
     * detected it as killed this game.
     *
     * @param  int[]  $trackerKilledIds
     */
    private function customCharacterKillRows(int $crewId, array $trackerKilledIds = []): \Illuminate\Support\Collection
    {
        return CustomCharacter::query()
            ->where('campaign_crew_id', $crewId)
            ->where('current', true)
            ->whereNull('annihilated_at')
            ->where(fn ($q) => $q->where('is_campaign_leader', true)->orWhere('is_campaign_totem', true))
            ->get(['id', 'name', 'station', 'is_campaign_leader', 'is_campaign_totem'])
            ->map(fn ($c) => [
                'id' => $c->id,
                'campaign_crew_id' => $crewId,
                'character_id' => null,
                'custom_character_id' => $c->id,
                'label' => null,
                'display_name' => $c->name.($c->is_campaign_leader ? ' (Leader)' : ' (Totem)'),
                'character' => null,
                'tracker_killed' => in_array($c->id, $trackerKilledIds, true),
            ]);
    }

    private function loadXpTrackForCrew(CampaignAftermath $aftermath): ?array
    {
        $aftermath->loadMissing('crew');
        $leader = $aftermath->crew->leader;

        if (! $leader) {
            return null;
        }

        // Attack/Tactical Mod advancement targets (pg 31, 38-43): the Totem
        // shares the leader's own actions[] mechanism, Equipment doesn't (see
        // AftermathCatalog::ownedEquipment).
        $totem = $aftermath->crew->totem;

        return [
            'leader_id' => $leader->id,
            'leader_name' => $leader->name,
            'tag' => $leader->tag,
            'track' => $leader->xp_track ?? CustomCharacter::defaultXpTrack(),
            'leader_actions' => collect($leader->actions ?? [])->values()->map(fn ($a, $i) => [
                'index' => $i,
                'name' => $a['name'] ?? '',
                'category' => $a['category'] ?? $a['type'] ?? '',
                'stat' => $a['stat'] ?? null,
            ])->all(),
            'totem_id' => $totem?->id,
            'totem_name' => $totem?->name,
            'totem_actions' => $totem
                ? collect($totem->actions ?? [])->values()->map(fn ($a, $i) => [
                    'index' => $i,
                    'name' => $a['name'] ?? '',
                    'category' => $a['category'] ?? $a['type'] ?? '',
                    'stat' => $a['stat'] ?? null,
                ])->all()
                : [],
            'equipment' => AftermathCatalog::ownedEquipment($aftermath->crew, $leader),
        ];
    }

    /**
     * Run $work inside a transaction with a pessimistic lock on the aftermath
     * row, re-checking `current_phase` against $expectedPhase after the lock.
     *
     * Guards against double-clicks / concurrent advances racing past the early
     * `if ($aftermath->current_phase !== X) return back();` check at the top
     * of each phase handler. The closure runs only if the lock confirms the
     * expected phase; returns whether it executed so the controller can branch
     * on "stale request — just redirect back" vs "advanced successfully."
     *
     * @param  \Closure(CampaignAftermath): void  $work
     */
    private function lockAndAdvance(CampaignAftermath $aftermath, int $expectedPhase, \Closure $work): bool
    {
        $advanced = false;
        DB::transaction(function () use ($aftermath, $expectedPhase, $work, &$advanced) {
            $locked = CampaignAftermath::query()
                ->whereKey($aftermath->id)
                ->lockForUpdate()
                ->first();

            // Locked aftermaths are terminal — refuse all further mutations
            // even if a stale handler thinks it's still at the right phase.
            if (! $locked || $locked->current_phase !== $expectedPhase || $locked->status !== 'open') {
                return;
            }

            $work($locked);
            $advanced = true;
        });

        return $advanced;
    }

    /**
     * Symmetric counterpart to `lockAndAdvance()` for `goBack()` — same
     * pessimistic-lock-then-recheck shape, just named for the reverse
     * direction so intent reads clearly at each call site.
     *
     * @param  \Closure(CampaignAftermath): void  $work
     */
    private function lockAndRevert(CampaignAftermath $aftermath, int $expectedPhase, \Closure $work): bool
    {
        $reverted = false;
        DB::transaction(function () use ($aftermath, $expectedPhase, $work, &$reverted) {
            $locked = CampaignAftermath::query()
                ->whereKey($aftermath->id)
                ->lockForUpdate()
                ->first();

            if (! $locked || $locked->current_phase !== $expectedPhase || $locked->status !== 'open') {
                return;
            }

            $work($locked);
            $reverted = true;
        });

        return $reverted;
    }

    /**
     * Whether the campaign has the No Injuries optional rule enabled (pg 146).
     */
    private function skipInjuryPhases(CampaignAftermath $aftermath): bool
    {
        $rules = $aftermath->campaignGame->campaign->optional_rules ?? [];

        return (bool) ($rules['no_injuries'] ?? false);
    }

    private function crewFor(Request $request, CampaignGame $campaignGame): CampaignCrew
    {
        $userId = $request->user()->id;
        $crew = CampaignCrew::query()
            ->where('campaign_id', $campaignGame->campaign_id)
            ->where('user_id', $userId)
            ->first();

        if (! $crew) {
            abort(403);
        }

        return $crew;
    }
}
