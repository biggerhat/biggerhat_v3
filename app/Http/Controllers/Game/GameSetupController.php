<?php

namespace App\Http\Controllers\Game;

use App\Enums\CharacterStationEnum;
use App\Enums\CrewUpgradeModeEnum;
use App\Enums\GameFormatEnum;
use App\Enums\GameStatusEnum;
use App\Enums\ReleaseStatusEnum;
use App\Events\GameSetupStepCompleted;
use App\Events\GameStatusChanged;
use App\Http\Controllers\Controller;
use App\Http\Requests\Games\GameSetupSubmitCampaignCrewRequest;
use App\Http\Requests\Games\SkipCrewRequest;
use App\Http\Requests\Games\SubmitCrewRequest;
use App\Http\Requests\Games\SubmitFactionRequest;
use App\Http\Requests\Games\SubmitMasterRequest;
use App\Http\Requests\Games\SubmitSchemeRequest;
use App\Http\Requests\Games\SwapRolesRequest;
use App\Http\Requests\Games\UpdateOpponentNameRequest;
use App\Models\Ability;
use App\Models\Action;
use App\Models\Campaign\AdvancementAbility;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignArsenalModelInjury;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\CustomCharacter;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\GamePlayer;
use App\Models\Scheme;
use App\Models\Trigger;
use App\Models\Upgrade;
use App\Services\CampaignRules;
use App\Services\LootDeckService;
use App\Support\Campaign\AftermathCatalog;
use App\Support\Game\GameSetupFlow;
use App\Support\Game\SafeBroadcast;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class GameSetupController extends Controller
{
    public function submitFaction(SubmitFactionRequest $request, Game $game): JsonResponse
    {
        $player = $this->getPlayer($game, $request->integer('slot'));

        if ($game->status !== GameStatusEnum::FactionSelect) {
            return response()->json(['error' => 'Invalid game state'], 422);
        }

        $validated = $request->validated();

        $player->update(['faction' => $validated['faction']]);

        // Solo Campaign games track a generic opponent (their real campaign leader
        // isn't in this app) — auto-fill the opponent's faction with the same pick
        // so the step advances on a single submission instead of prompting for an
        // opponent faction that has no real meaning here.
        if ($game->is_solo && $game->format === GameFormatEnum::Campaign && $player->slot === 1) {
            $game->players()->where('slot', 2)->whereNull('faction')->update(['faction' => $validated['faction']]);
        }

        // Pessimistic lock: prevent two concurrent submissions from both
        // seeing "2 of 2 done" and advancing the status twice. Bonanza is
        // force-solo personal-tracking, so slot-1 alone counts as "done".
        $bothDone = DB::transaction(function () use ($game) {
            /** @var Game $locked */
            $locked = Game::lockForUpdate()->find($game->id);
            $done = $locked->format === GameFormatEnum::BonanzaBrawl
                ? $locked->players()->where('slot', 1)->whereNotNull('faction')->exists()
                : $locked->players()->whereNotNull('faction')->count() === 2;
            if ($done) {
                GameSetupFlow::advance($locked, GameStatusEnum::FactionSelect);
            }

            return $done;
        });

        if (! $game->is_solo) {
            if ($bothDone) {
                SafeBroadcast::send(fn () => broadcast(new GameStatusChanged($game))->toOthers());
            }
            SafeBroadcast::send(fn () => broadcast(new GameSetupStepCompleted($game, $player, 'faction'))->toOthers());
        }

        return response()->json(['success' => true, 'both_done' => $bothDone]);
    }

    public function submitMaster(SubmitMasterRequest $request, Game $game): JsonResponse
    {
        $player = $this->getPlayer($game, $request->integer('slot'));

        // Allow changing title during crew_select (before crew is locked in)
        if (! in_array($game->status, [GameStatusEnum::MasterSelect, GameStatusEnum::CrewSelect])) {
            return response()->json(['error' => 'Invalid game state'], 422);
        }

        $validated = $request->validated();

        // Find master character by display_name or name + faction. Bonanza Brawl
        // hires any model (not just masters), so for that format we drop the
        // station=master filter; the buildBonanzaCharactersProp() method
        // already gates the picker by 11ss-affordable models.
        $masterQuery = Character::standard()
            ->where(function ($q) use ($player) {
                $q->where('faction', $player->faction)
                    ->orWhere('second_faction', $player->faction);
            })
            ->where(function ($q) use ($validated) {
                $q->where('display_name', $validated['master_name'])
                    ->orWhere('name', $validated['master_name']);
            });

        if ($game->format !== GameFormatEnum::BonanzaBrawl) {
            $masterQuery->where('station', CharacterStationEnum::Master->value);
        }

        $master = $masterQuery->first();

        // Bonanza fields the picked model itself: a name that matches nothing would start the game with no model to track.
        if ($game->format === GameFormatEnum::BonanzaBrawl && ! $master) {
            return response()->json(['error' => 'Unknown model for this faction'], 422);
        }

        $player->update([
            'master_name' => $validated['master_name'],
            'master_id' => $master?->id,
        ]);

        // Solo Campaign games track a generic opponent — no catalog master stands
        // in for a real player's built leader, so skip the opponent master picker
        // entirely and auto-fill a placeholder once the solo player locks in theirs.
        if ($game->is_solo && $game->format === GameFormatEnum::Campaign && $player->slot === 1) {
            $game->players()->where('slot', 2)->whereNull('master_name')->update(['master_name' => 'Opponent Campaign Leader']);
        }

        [$bothDone, $statusChanged] = DB::transaction(function () use ($game) {
            /** @var Game $locked */
            $locked = Game::lockForUpdate()->find($game->id);
            // Bonanza is force-solo personal-tracking only: the user only ever
            // submits their own master, and the slot-2 GamePlayer stays empty.
            // So "done" for Bonanza means slot 1 has a pick, not both slots.
            $done = $locked->format === GameFormatEnum::BonanzaBrawl
                ? $locked->players()->where('slot', 1)->whereNotNull('master_name')->exists()
                : $locked->players()->whereNotNull('master_name')->count() === 2;
            $changed = false;
            if ($done && $locked->status === GameStatusEnum::MasterSelect) {
                // Bonanza Brawl has no Crew or Scheme select — the user fields a
                // single model, so we auto-create one GameCrewMember for slot 1
                // and jump straight to InProgress.
                if ($locked->format === GameFormatEnum::BonanzaBrawl) {
                    /** @var GamePlayer|null $slotOne */
                    $slotOne = $locked->players()->where('slot', 1)->first();
                    if ($slotOne && $slotOne->master_id) {
                        $this->createBonanzaCrewMember($locked, $slotOne);
                        $slotOne->update(['soulstone_pool' => 0]);
                    }
                    // Seed the loot deck once at InProgress transition. Initialized
                    // here (vs lazily in draw()) so observers + opponents see the
                    // deck size even before the first card is drawn, and so a
                    // re-trigger of submitMaster doesn't reshuffle mid-game.
                    $lootState = $locked->loot_state ?? null;
                    $needsInit = ! is_array($lootState)
                        || (empty($lootState['deck']) && empty($lootState['discard']) && empty($lootState['dropped_markers']));
                    if ($needsInit) {
                        $locked->update(['loot_state' => app(LootDeckService::class)->initialState()]);
                    }
                }
                // Bonanza goes on to play, everything else to the crew step: the flow knows which.
                GameSetupFlow::advance($locked, GameStatusEnum::MasterSelect, $locked->format === GameFormatEnum::BonanzaBrawl ? ['started_at' => $locked->started_at ?? now()] : []);
                $changed = true;
            }

            return [$done, $changed];
        });

        if (! $game->is_solo) {
            if ($statusChanged) {
                SafeBroadcast::send(fn () => broadcast(new GameStatusChanged($game))->toOthers());
            }
            SafeBroadcast::send(fn () => broadcast(new GameSetupStepCompleted($game, $player, 'master'))->toOthers());
        }

        return response()->json(['success' => true, 'both_done' => $bothDone]);
    }

    public function submitCrew(SubmitCrewRequest $request, Game $game): JsonResponse
    {
        $player = $this->getPlayer($game, $request->integer('slot'));

        if ($game->status !== GameStatusEnum::CrewSelect) {
            return response()->json(['error' => 'Invalid game state'], 422);
        }

        $validated = $request->validated();

        $crewBuild = CrewBuild::findOrFail($validated['crew_build_id']);

        // Verify ownership (solo mode can use any of the user's crews for either slot)
        if ($crewBuild->user_id !== Auth::id()) {
            return response()->json(['error' => 'Not your crew'], 403);
        }

        // A crew with Beta cards is for testers: the person bringing it, and everyone else who plays in this game (they would see its cards).
        // Spoiler cards need nothing; they are flagged for the table instead.
        if ($crewBuild->isHiddenFromAudience()) {
            return response()->json(['error' => 'That crew uses beta content, which you do not have access to.'], 403);
        }
        if ($crewBuild->releaseStatus() === ReleaseStatusEnum::Beta) {
            $noAccess = $game->players()->with('user')->get()
                ->filter(fn (GamePlayer $p) => $p->user !== null && $p->user_id !== Auth::id() && ! $p->user->canUseBetaContent());
            if ($noAccess->isNotEmpty()) {
                return response()->json(['error' => 'That crew uses beta content, and '.$noAccess->map(fn (GamePlayer $p) => $p->user?->name)->implode(', ').' does not have beta access to play against it.'], 422);
            }
        }

        // A tracked tournament game follows the event's rule on unreleased cards (Beta never, Spoiler only if the organizer allows it).
        $tournament = $game->tournamentGame?->round?->tournament;
        if ($tournament && ($objection = $tournament->releaseObjection($crewBuild))) {
            return response()->json(['error' => $objection], 422);
        }

        // Campaign-format games: every model in the crew_build must be in the
        // player's campaign arsenal. Master is exempt (always counted as part
        // of the arsenal via the leader CustomCharacter); models picked from
        // crew_data are validated. Out-of-arsenal hires are rejected here
        // rather than silently allowed.
        if ($game->format === GameFormatEnum::Campaign) {
            $arsenalError = $this->validateCampaignArsenalHires($game, $crewBuild);
            if ($arsenalError !== null) {
                return response()->json(['error' => $arsenalError], 422);
            }
        }

        // A crew has to belong to the faction the player picked (a master may also be hired by its second faction).
        // Campaign games take their leader from the campaign, so their builds are not compared.
        if ($game->format !== GameFormatEnum::Campaign && $player->faction !== null) {
            $crewMaster = $crewBuild->master;
            $crewFactions = array_filter([$crewBuild->faction, $crewMaster ? $crewMaster->faction : null, $crewMaster ? $crewMaster->second_faction : null]);
            if ($crewFactions !== [] && ! in_array($player->faction, $crewFactions, true)) {
                return response()->json(['error' => "That crew is not a {$player->faction->label()} crew"], 422);
            }
        }

        DB::transaction(function () use ($player, $game, $crewBuild) {
            // Update crew selection and lock in the master title from the crew build.
            // Campaign games: the master IS the campaign leader (CustomCharacter) set
            // during MasterSelect — don't let the crew build's standard character
            // overwrite master_name/master_id that were already recorded there.
            $isCampaign = $game->format === GameFormatEnum::Campaign;
            $crewMaster = $crewBuild->master;
            // For swappable masters, default to first crew upgrade; for select_one, use the build's selection
            $activeUpgradeId = $crewBuild->crew_upgrade_id;
            if ($crewMaster && $crewMaster->crew_upgrade_mode === CrewUpgradeModeEnum::Swappable) {
                /** @var \App\Models\Upgrade|null $firstUpgrade */
                $firstUpgrade = $crewMaster->crewUpgrades()->first();
                $activeUpgradeId = $activeUpgradeId ?? $firstUpgrade?->id;
            }

            $player->update([
                'crew_build_id' => $crewBuild->id,
                'master_name' => $isCampaign ? $player->master_name : ($crewMaster ? $crewMaster->display_name : $player->master_name),
                'master_id' => $isCampaign ? $player->master_id : ($crewMaster ? $crewMaster->id : $player->master_id),
                'active_crew_upgrade_id' => $activeUpgradeId,
            ]);

            // Copy crew into game_crew_members
            $this->copyCrewToGame($game, $player, $crewBuild);

            // Calculate soulstone pool from inserted crew
            $totalSpent = GameCrewMember::where('game_id', $game->id)
                ->where('game_player_id', $player->id)
                ->sum('cost');
            $remaining = $game->encounter_size - $totalSpent;
            $pool = $remaining > 6 ? 6 : max(0, $remaining);
            $player->update(['soulstone_pool' => $pool]);

            // The game is as unreleased as the cards on either crew; players and the opponent's header read it.
            $game->syncReleaseStatus();
        });

        // In solo, opponent crew is optional — check with skip support.
        // Pessimistic lock to prevent double-advance.
        $bothDone = DB::transaction(function () use ($game) {
            /** @var Game $locked */
            $locked = Game::lockForUpdate()->find($game->id);
            $done = $locked->players()
                ->where(fn ($q) => $q->whereNotNull('crew_build_id')->orWhere('crew_skipped', true))
                ->count() === 2;
            if ($done) {
                GameSetupFlow::advance($locked, GameStatusEnum::CrewSelect);
            }

            return $done;
        });

        if (! $game->is_solo) {
            if ($bothDone) {
                SafeBroadcast::send(fn () => broadcast(new GameStatusChanged($game))->toOthers());
            }
            SafeBroadcast::send(fn () => broadcast(new GameSetupStepCompleted($game, $player, 'crew'))->toOthers());
        }

        return response()->json(['success' => true, 'both_done' => $bothDone]);
    }

    /**
     * Campaign-specific crew submission: accepts an array of character IDs from
     * the player's campaign arsenal instead of a pre-built CrewBuild. Sets
     * crew_skipped = true (the "done" marker) rather than creating a synthetic
     * CrewBuild — campaign crew builds have no catalog master_id.
     */
    public function submitCampaignCrew(GameSetupSubmitCampaignCrewRequest $request, Game $game): JsonResponse
    {
        if ($game->format !== GameFormatEnum::Campaign) {
            return response()->json(['error' => 'Not a Campaign game'], 422);
        }

        $player = $this->getPlayer($game);

        if ($game->status !== GameStatusEnum::CrewSelect) {
            return response()->json(['error' => 'Invalid game state'], 422);
        }

        $validated = $request->validated();

        $arsenalModelIds = array_map('intval', $validated['arsenal_model_ids']);

        $userId = Auth::id();
        $campaignGame = CampaignGame::query()
            ->where('base_game_id', $game->id)
            ->with(['crewA', 'crewB'])
            ->first();

        $campaignCrew = null;

        if ($campaignGame) {
            if ($campaignGame->crewA && $campaignGame->crewA->user_id === $userId) {
                $campaignCrew = $campaignGame->crewA;
            } elseif ($campaignGame->crewB && $campaignGame->crewB->user_id === $userId) {
                $campaignCrew = $campaignGame->crewB;
            }
        } else {
            // Solo Campaign game created outside the campaign hub — no CampaignGame link.
            // Match the crew by the faction the user picked for this game.
            if ($game->is_solo) {
                $myGamePlayer = $game->players()->where('user_id', $userId)->first();
                if ($myGamePlayer?->faction) {
                    $campaignCrew = CampaignCrew::query()
                        ->where('user_id', $userId)
                        ->where('faction', $myGamePlayer->getRawOriginal('faction'))
                        ->latest('id')
                        ->first();
                }
            }
        }

        if (! $campaignCrew) {
            return response()->json(['error' => 'Campaign crew not found — ensure you have an active campaign with a built leader for your faction.'], 422);
        }

        $ownedArsenalModels = CampaignArsenalModel::query()
            ->where('campaign_crew_id', $campaignCrew->id)
            ->active()
            ->get(['id', 'character_id'])
            ->keyBy('id');

        if (! empty($arsenalModelIds)) {
            $outside = array_diff($arsenalModelIds, $ownedArsenalModels->keys()->all());
            if (! empty($outside)) {
                $names = CampaignArsenalModel::whereIn('id', $outside)->with('character:id,display_name')->get()
                    ->map(fn ($m) => $m->character->display_name ?? "#{$m->id}")
                    ->implode(', ');

                return response()->json(['error' => "Not in your campaign arsenal: {$names}"], 422);
            }
        }

        $faction = $campaignCrew->faction;
        if (! $faction) {
            return response()->json(['error' => 'Build your campaign leader before selecting crew'], 422);
        }

        $equipmentByTarget = $this->resolveEquipmentAssignments($campaignCrew, $arsenalModelIds, $validated['equipment_assignments'] ?? []);
        if (is_string($equipmentByTarget)) {
            return response()->json(['error' => $equipmentByTarget], 422);
        }

        DB::transaction(function () use ($player, $game, $arsenalModelIds, $equipmentByTarget) {
            $player->update(['crew_skipped' => true]);
            $this->copyCrewToGame($game, $player, null, $arsenalModelIds, $equipmentByTarget);

            $totalSpent = GameCrewMember::where('game_id', $game->id)
                ->where('game_player_id', $player->id)
                ->sum('cost');
            $remaining = $game->encounter_size - $totalSpent;
            $pool = $remaining > 6 ? 6 : max(0, $remaining);
            $player->update(['soulstone_pool' => $pool]);

            // Solo Campaign games track a generic opponent (no real second player
            // will ever submit a crew for them) — auto-skip their crew step too,
            // mirroring the faction/master auto-fill in submitFaction()/submitMaster().
            if ($game->is_solo) {
                $game->players()->whereNull('user_id')->update(['crew_skipped' => true]);
            }
        });

        $bothDone = DB::transaction(function () use ($game) {
            /** @var Game $locked */
            $locked = Game::lockForUpdate()->find($game->id);
            $done = $locked->players()
                ->where(fn ($q) => $q->whereNotNull('crew_build_id')->orWhere('crew_skipped', true))
                ->count() === 2;
            if ($done) {
                GameSetupFlow::advance($locked, GameStatusEnum::CrewSelect);
            }

            return $done;
        });

        if (! $game->is_solo) {
            if ($bothDone) {
                SafeBroadcast::send(fn () => broadcast(new GameStatusChanged($game))->toOthers());
            }
            SafeBroadcast::send(fn () => broadcast(new GameSetupStepCompleted($game, $player, 'crew'))->toOthers());
        }

        return response()->json(['success' => true, 'both_done' => $bothDone]);
    }

    /**
     * "Track points only": mark a crew as not tracked (no models, HP or tokens, just VP, schemes and turns).
     * A player skips their own crew; in a solo game the slot says which side, and with no slot the solo opponent
     * (the null-user player, which may be slot 1 or 2 in tournament-created tracker games) is skipped.
     */
    public function skipCrew(SkipCrewRequest $request, Game $game): JsonResponse
    {
        if ($game->is_solo && ! $request->has('slot')) {
            if ($game->creator_id !== Auth::id()) {
                return response()->json(['error' => 'Not the solo game owner'], 403);
            }
            /** @var GamePlayer|null $player */
            $player = $game->players()->whereNull('user_id')->first();
            if (! $player) {
                return response()->json(['error' => 'Opponent slot not found'], 422);
            }
        } else {
            $player = $this->getPlayer($game, $request->integer('slot'));
        }

        if ($game->format === GameFormatEnum::Campaign) {
            return response()->json(['error' => 'Campaign crews come from the arsenal'], 422);
        }

        $bothDone = DB::transaction(function () use ($game, $player) {
            /** @var Game $locked */
            $locked = Game::lockForUpdate()->find($game->id);
            if ($locked->status !== GameStatusEnum::CrewSelect) {
                return null;
            }

            /** @var GamePlayer $lockedPlayer */
            $lockedPlayer = $locked->players()->whereKey($player->id)->first();
            if ($lockedPlayer->crew_build_id) {
                return null;
            }
            // Same starting pool a built crew gets when it spends little; a real player can adjust it in play.
            $lockedPlayer->update(['crew_skipped' => true, 'soulstone_pool' => $lockedPlayer->user_id ? min(6, $locked->encounter_size) : $lockedPlayer->soulstone_pool]);

            $done = $locked->players()
                ->where(fn ($q) => $q->whereNotNull('crew_build_id')->orWhere('crew_skipped', true))
                ->count() === 2;
            if ($done) {
                GameSetupFlow::advance($locked, GameStatusEnum::CrewSelect);
            }

            return $done;
        });

        if ($bothDone === null) {
            return response()->json(['error' => 'Invalid game state'], 422);
        }

        if (! $game->is_solo) {
            if ($bothDone) {
                SafeBroadcast::send(fn () => broadcast(new GameStatusChanged($game))->toOthers());
            }
            SafeBroadcast::send(fn () => broadcast(new GameSetupStepCompleted($game, $player, 'crew'))->toOthers());
        }

        return response()->json(['success' => true, 'both_done' => $bothDone]);
    }

    public function submitScheme(SubmitSchemeRequest $request, Game $game): JsonResponse
    {
        $player = $this->getPlayer($game, $request->integer('slot'));

        // Allow scheme selection during in_progress for solo opponent (hidden scheme)
        $allowedStatuses = [GameStatusEnum::SchemeSelect];
        if ($game->is_solo) {
            $allowedStatuses[] = GameStatusEnum::InProgress;
        }

        if (! in_array($game->status, $allowedStatuses)) {
            return response()->json(['error' => 'Invalid game state'], 422);
        }

        $validated = $request->validated();

        // Verify scheme is in the pool or in the next schemes chain
        $validSchemeIds = $game->scheme_pool ?? [];
        if (! in_array($validated['scheme_id'], $validSchemeIds)) {
            // Also allow next schemes from current scheme chain
            if ($player->current_scheme_id) {
                $currentScheme = Scheme::find($player->current_scheme_id);
                if ($currentScheme) {
                    $validSchemeIds = array_merge($validSchemeIds, array_filter([
                        $currentScheme->next_scheme_one_id,
                        $currentScheme->next_scheme_two_id,
                        $currentScheme->next_scheme_three_id,
                        $currentScheme->next_scheme_four_id,
                    ]));
                }
            }
            if (! in_array($validated['scheme_id'], $validSchemeIds)) {
                return response()->json(['error' => 'Scheme not in pool'], 422);
            }
        }

        // Set scheme and derive the initial pool (follow-ups of the chosen scheme)
        $chosenScheme = Scheme::find($validated['scheme_id']);
        $newPool = $chosenScheme ? array_values(array_filter([
            $chosenScheme->next_scheme_one_id,
            $chosenScheme->next_scheme_two_id,
            $chosenScheme->next_scheme_three_id,
            $chosenScheme->next_scheme_four_id,
        ])) : [];

        $playerUpdate = [
            'current_scheme_id' => $validated['scheme_id'],
            'scheme_pool' => ! empty($newPool) ? $newPool : ($game->scheme_pool ?? []),
        ];
        // Persist scheme requirements only when at least one field has content
        // — a blank object would wipe previously-saved notes on re-submit.
        if (! empty($validated['scheme_notes']) && array_filter($validated['scheme_notes'])) {
            $playerUpdate['scheme_notes'] = $validated['scheme_notes'];
        }
        $player->update($playerUpdate);

        // Only advance status during scheme_select phase
        if ($game->status === GameStatusEnum::SchemeSelect) {
            // Solo: advance immediately when the user picks their own scheme — opponent scheme is set during gameplay
            if ($game->is_solo) {
                DB::transaction(function () use ($game) {
                    GameSetupFlow::advance(Game::lockForUpdate()->findOrFail($game->id), GameStatusEnum::SchemeSelect);
                });
                // Initialize opponent's scheme pool to the game pool. Using model
                // update() (vs query builder) so the 'array' cast handles encoding.
                $opponent = $game->players()->where('slot', 2)->first();
                $opponent?->update(['scheme_pool' => $game->scheme_pool ?? []]);
            } else {
                $bothDone = DB::transaction(function () use ($game) {
                    /** @var Game $locked */
                    $locked = Game::lockForUpdate()->find($game->id);
                    $done = $locked->players()->whereNotNull('current_scheme_id')->count() === 2;
                    if ($done) {
                        GameSetupFlow::advance($locked, GameStatusEnum::SchemeSelect);
                    }

                    return $done;
                });
                if ($bothDone) {
                    SafeBroadcast::send(fn () => broadcast(new GameStatusChanged($game->fresh()))->toOthers());
                }
                SafeBroadcast::send(fn () => broadcast(new GameSetupStepCompleted($game, $player, 'scheme'))->toOthers());
            }
        }

        return response()->json(['success' => true]);
    }

    public function updateOpponentName(UpdateOpponentNameRequest $request, Game $game): RedirectResponse
    {
        $validated = $request->validated();

        $game->players()->where('slot', 2)->update(['opponent_name' => $validated['opponent_name']]);

        return back();
    }

    public function swapRoles(SwapRolesRequest $request, Game $game): RedirectResponse
    {
        // Attacker/Defender decides deployment, so it is fixed once the game is under way.
        if (in_array($game->status, [GameStatusEnum::InProgress, GameStatusEnum::Completed, GameStatusEnum::Abandoned], true)) {
            return back()->withMessage('Roles can only be swapped before the game starts.');
        }

        /** @var GamePlayer|null $p1 */
        $p1 = $game->players()->where('slot', 1)->first();
        /** @var GamePlayer|null $p2 */
        $p2 = $game->players()->where('slot', 2)->first();

        if ($p1 && $p2) {
            $r1 = $p1->role;
            $p1->update(['role' => $p2->role]);
            $p2->update(['role' => $r1]);
        }

        return back();
    }

    /**
     * Validate that every character in a CrewBuild belongs to the player's
     * campaign arsenal. Returns null on pass, an error message on fail.
     *
     * Only meaningful for `GameFormatEnum::Campaign` games. Master picks
     * (already enforced by the campaign Leader Builder) are exempt — only the
     * crew_data ids are checked.
     */
    private function validateCampaignArsenalHires(Game $game, CrewBuild $crewBuild): ?string
    {
        $wrap = CampaignGame::query()
            ->where('base_game_id', $game->id)
            ->first();
        if (! $wrap) {
            // Defensive: campaign-format game with no wrapping campaign_games row.
            // Shouldn't happen but fail open rather than break the tracker.
            return null;
        }

        $userId = Auth::id();
        $crew = null;
        if ($wrap->crewA && $wrap->crewA->user_id === $userId) {
            $crew = $wrap->crewA;
        } elseif ($wrap->crewB && $wrap->crewB->user_id === $userId) {
            $crew = $wrap->crewB;
        }
        if (! $crew) {
            return 'Could not match your user to a crew in this campaign game.';
        }

        $arsenalCharacterIds = CampaignArsenalModel::query()
            ->where('campaign_crew_id', $crew->id)
            ->active()
            ->pluck('character_id')
            ->all();

        $crewCharIds = array_map('intval', $crewBuild->crew_data ?? []);
        $outside = array_diff($crewCharIds, $arsenalCharacterIds);
        if (! empty($outside)) {
            $names = Character::query()
                ->whereIn('id', $outside)
                ->pluck('display_name')
                ->all();

            return 'Campaign games must hire from your arsenal — these are not in it: '.implode(', ', $names);
        }

        return null;
    }

    private function getPlayer(Game $game, ?int $slot = null): GamePlayer
    {
        // $request->integer() returns 0 when key is absent — treat as null
        if ($slot === 0) {
            $slot = null;
        }

        // Validate slot parameter
        if ($slot !== null && ! in_array($slot, [1, 2], true)) {
            abort(422, 'Slot must be 1 or 2');
        }

        // In solo mode with a slot specified, return that slot's player
        if ($game->is_solo && $slot) {
            // Verify the caller is the game creator
            if ($game->creator_id !== Auth::id()) {
                abort(403, 'Not the solo game owner');
            }
            /** @var GamePlayer|null $player */
            $player = $game->players()->where('slot', $slot)->first();
        } else {
            /** @var GamePlayer|null $player */
            $player = $game->players()->where('user_id', Auth::id())->first();
        }

        if (! $player) {
            abort(403, 'Not a participant in this game');
        }

        return $player;
    }

    /**
     * @param  array<int, int>  $campaignArsenalModelIds  CampaignArsenalModel row ids — one per
     *                                                    physical model hired, so owning several
     *                                                    copies of the same catalog Character
     *                                                    hires exactly the ones selected rather
     *                                                    than every owned copy.
     * @param  array<int|string, array<int, array<string, mixed>>>  $equipmentByTarget  keyed by 'leader', 'totem', or a CampaignArsenalModel id
     */
    private function copyCrewToGame(Game $game, GamePlayer $player, ?CrewBuild $crewBuild, array $campaignArsenalModelIds = [], array $equipmentByTarget = []): void
    {
        // Delete existing crew members for this player (in case of re-selection)
        GameCrewMember::where('game_id', $game->id)
            ->where('game_player_id', $player->id)
            ->delete();

        $sortOrder = 0;

        // Campaign games: the "master" is the crew's CustomCharacter campaign leader
        // (not the crew build's standard Character). Add the leader and totem from
        // the campaign crew, then fall through to the shared crew/custom-crew logic.
        if ($game->format === GameFormatEnum::Campaign) {
            $userId = \Illuminate\Support\Facades\Auth::id();
            $campaignGame = CampaignGame::query()
                ->where('base_game_id', $game->id)
                ->with(['crewA.leader', 'crewA.totem', 'crewB.leader', 'crewB.totem'])
                ->first();

            $campaignCrew = null;
            if ($campaignGame?->crewA && $campaignGame->crewA->user_id === $userId) {
                $campaignCrew = $campaignGame->crewA;
            } elseif ($campaignGame?->crewB && $campaignGame->crewB->user_id === $userId) {
                $campaignCrew = $campaignGame->crewB;
            } elseif (! $campaignGame && $game->is_solo) {
                // Solo Campaign game with no CampaignGame link — find the crew by faction.
                $myGamePlayer = $game->players()->where('user_id', $userId)->first();
                if ($myGamePlayer?->faction) {
                    $campaignCrew = CampaignCrew::query()
                        ->where('user_id', $userId)
                        ->where('faction', $myGamePlayer->getRawOriginal('faction'))
                        ->with(['leader', 'totem'])
                        ->latest('id')
                        ->first();
                }
            }

            $campaignLeader = $campaignCrew?->leader;
            if ($campaignLeader) {
                GameCrewMember::create([
                    'game_id' => $game->id,
                    'game_player_id' => $player->id,
                    'character_id' => null,
                    'custom_character_id' => $campaignLeader->id,
                    'display_name' => $campaignLeader->name,
                    'faction' => $campaignLeader->getRawOriginal('faction'),
                    'current_health' => $campaignLeader->health,
                    'max_health' => $campaignLeader->health,
                    'defense' => $campaignLeader->defense,
                    'willpower' => $campaignLeader->willpower,
                    'speed' => $campaignLeader->speed,
                    'size' => $campaignLeader->size,
                    'characteristics' => $campaignLeader->characteristics ?? [],
                    'cost' => 0,
                    'station' => 'master',
                    'hiring_category' => 'leader',
                    'front_image' => null,
                    'back_image' => null,
                    'is_custom' => true,
                    // Injuries (pg 34) are permanent and "must always be attached
                    // to the model when it is hired" — carried over every game.
                    // Equipment (pg 19) is an optional pick made at CrewSelect.
                    'attached_upgrades' => array_merge(
                        $this->injuryUpgrades('custom_character_id', $campaignLeader->id),
                        $equipmentByTarget['leader'] ?? [],
                    ),
                    'attached_tokens' => [],
                    'attached_markers' => [],
                    'sort_order' => $sortOrder++,
                ]);
            }

            $campaignTotem = $campaignCrew?->totem;
            if ($campaignTotem) {
                GameCrewMember::create([
                    'game_id' => $game->id,
                    'game_player_id' => $player->id,
                    'character_id' => null,
                    'custom_character_id' => $campaignTotem->id,
                    'display_name' => $campaignTotem->name,
                    'faction' => $campaignTotem->getRawOriginal('faction'),
                    'current_health' => $campaignTotem->health,
                    'max_health' => $campaignTotem->health,
                    'defense' => $campaignTotem->defense,
                    'willpower' => $campaignTotem->willpower,
                    'speed' => $campaignTotem->speed,
                    'size' => $campaignTotem->size,
                    'characteristics' => $campaignTotem->characteristics ?? [],
                    'cost' => 0,
                    'station' => null,
                    'hiring_category' => 'totem',
                    'front_image' => null,
                    'back_image' => null,
                    'is_custom' => true,
                    'attached_upgrades' => array_merge(
                        $this->injuryUpgrades('custom_character_id', $campaignTotem->id),
                        $equipmentByTarget['totem'] ?? [],
                    ),
                    'attached_tokens' => [],
                    'attached_markers' => [],
                    'sort_order' => $sortOrder++,
                ]);
            }

            // Keyword slugs come from the campaign leader's JSON field
            // ([{id, name}, ...]) — convert names to slugs for classification.
            $leaderKeywordSlugs = collect($campaignLeader !== null ? ($campaignLeader->keywords ?? []) : [])
                ->pluck('name')
                ->map(fn ($n) => Str::slug($n))
                ->toArray();

            // Campaign crews hire from CampaignArsenalModel (real Character catalog
            // rows), never a CrewBuild — the selected arsenal row IDs come in
            // directly from submitCampaignCrew rather than $crewBuild->crew_data.
            // Keyed by the arsenal row's own id (not character_id) so owning
            // several copies of the same catalog Character hires exactly the
            // rows the player selected, each with its own injuries.
            $arsenalModels = $campaignCrew
                ? CampaignArsenalModel::query()
                    ->where('campaign_crew_id', $campaignCrew->id)
                    ->whereIn('id', $campaignArsenalModelIds)
                    ->active()
                    ->get()
                    ->keyBy('id')
                : collect();

            $crewCharacters = Character::with('miniatures', 'keywords', 'characteristics')
                ->whereIn('id', $arsenalModels->pluck('character_id')->unique())
                ->get()
                ->keyBy('id');

            $miniatureSelections = [];
            $miniatureIndexes = [];

            foreach ($campaignArsenalModelIds as $arsenalModelId) {
                $arsenalModel = $arsenalModels->get($arsenalModelId);
                if (! $arsenalModel) {
                    continue;
                }

                $injuryUpgrades = $this->injuryUpgrades('campaign_arsenal_model_id', $arsenalModel->id);
                // A model's bound Corrupted Pawns item (pg 146) always travels with it.
                $boundEquipment = array_map(
                    fn (array $e) => $this->attachedEquipmentShape($e),
                    AftermathCatalog::ownedEquipmentForAttachment($campaignCrew, null, $arsenalModel->id),
                );
                // Abilities this model took from the leader ability advancement table (Mutagen Injector, pg 27) are permanent, so they come along
                // as an attached upgrade carrying the ability's text. The negative id keeps them apart from real Upgrade ids.
                $mutagenAbilities = $arsenalModel->mutagenAbilities()->with('ability')->get()->map(function (AdvancementAbility $a) {
                    $shape = $a->displayShape();

                    return [
                        'id' => -$a->id,
                        'name' => $shape['name'],
                        'front_image' => null,
                        'back_image' => null,
                        'description' => $shape['description'],
                        'actions' => [],
                        'abilities' => [[
                            'name' => $shape['name'],
                            'suits' => $shape['suits'],
                            'defensive_ability_type' => $shape['defensive_ability_type'],
                            'costs_stone' => $shape['costs_stone'],
                            'description' => $shape['description'],
                        ]],
                    ];
                })->values()->all();
                $attachedUpgrades = array_merge($injuryUpgrades, $mutagenAbilities, $boundEquipment, $equipmentByTarget[$arsenalModel->id] ?? []);

                // Hired from the owner's own Card Creator homebrew instead of the
                // official catalog — no keywords/characteristics relations to check
                // against (it was added via the unrestricted "Add Unit" flow, so
                // there's no cost cap/OOK surcharge to enforce here either).
                if ($arsenalModel->custom_character_id) {
                    $customCharacter = CustomCharacter::find($arsenalModel->custom_character_id);
                    if (! $customCharacter) {
                        continue;
                    }

                    GameCrewMember::create([
                        'game_id' => $game->id,
                        'game_player_id' => $player->id,
                        'character_id' => null,
                        'custom_character_id' => $customCharacter->id,
                        'display_name' => $arsenalModel->label ?: $customCharacter->display_name,
                        'faction' => $customCharacter->getRawOriginal('faction'),
                        'current_health' => $customCharacter->health,
                        'max_health' => $customCharacter->health,
                        'defense' => $customCharacter->defense,
                        'willpower' => $customCharacter->willpower,
                        'speed' => $customCharacter->speed,
                        'size' => $customCharacter->size,
                        'characteristics' => array_merge($customCharacter->characteristics ?? [], $arsenalModel->gained_characteristics ?? []),
                        'cost' => ($customCharacter->cost ?? 0) + CampaignRules::injuryCostBonus($injuryUpgrades),
                        'station' => $customCharacter->getRawOriginal('station'),
                        'hiring_category' => 'in-keyword',
                        'front_image' => null,
                        'back_image' => null,
                        'is_custom' => true,
                        'attached_upgrades' => $attachedUpgrades,
                        'attached_tokens' => [],
                        'attached_markers' => [],
                        'sort_order' => $sortOrder++,
                    ]);

                    continue;
                }

                $character = $crewCharacters->get($arsenalModel->character_id);
                if (! $character) {
                    continue;
                }

                $sharesKeyword = $character->keywords->pluck('slug')->intersect($leaderKeywordSlugs)->isNotEmpty();
                $isVersatile = $character->characteristics->pluck('name')->map(fn ($n) => strtolower($n))->contains('versatile');
                $category = $sharesKeyword ? 'in-keyword' : ($isVersatile ? 'versatile' : 'ook');
                // An injury flagged as adding soulstone cost (Headstrong, pg 34) adds 1 to the model's cost.
                $effectiveCost = ($category === 'ook' ? ($character->cost + 1) : $character->cost)
                    + CampaignRules::injuryCostBonus($injuryUpgrades);

                $this->createCrewMember(
                    $game,
                    $player,
                    $character,
                    $category,
                    $effectiveCost,
                    $sortOrder++,
                    $miniatureSelections,
                    $miniatureIndexes,
                    $attachedUpgrades,
                    $arsenalModel->gained_characteristics ?? [],
                    $arsenalModel->label,
                );
            }

            return;
        }

        if (! $crewBuild) {
            return;
        }

        $master = Character::with('miniatures', 'keywords', 'characteristics')
            ->find($crewBuild->master_id);

        if (! $master) {
            return;
        }

        $miniatureSelections = $crewBuild->miniature_selections ?? [];
        $miniatureIndexes = []; // Tracks per-character consumption index for multi-copy models
        $leaderKeywordSlugs = $master->keywords->pluck('slug')->toArray();

        // Add leader(s) — masters with count > 1 (e.g. pair models) come as
        // multiple physical models on the table, so we need a GameCrewMember
        // per copy. Mirrors the totem-count loop directly below and the
        // Crew Builder's leader handling.
        $leaderCount = max(1, $master->count ?? 1);
        for ($i = 0; $i < $leaderCount; $i++) {
            $this->createCrewMember($game, $player, $master, 'leader', 0, $sortOrder++, $miniatureSelections, $miniatureIndexes);
        }

        // Add totem
        if ($master->has_totem_id) {
            $totem = Character::with('miniatures', 'characteristics')->find($master->has_totem_id);
            if ($totem) {
                $totemCount = max(1, $totem->count ?? 1);
                for ($i = 0; $i < $totemCount; $i++) {
                    $this->createCrewMember($game, $player, $totem, 'totem', 0, $sortOrder++, $miniatureSelections, $miniatureIndexes);
                }
            }
        }

        // Add crew members
        $crewCharacterIds = $crewBuild->crew_data ?? [];
        $crewCharacters = Character::with('miniatures', 'keywords', 'characteristics')
            ->whereIn('id', $crewCharacterIds)
            ->get()
            ->keyBy('id');

        foreach ($crewCharacterIds as $charId) {
            $character = $crewCharacters->get($charId);
            if (! $character) {
                continue;
            }

            $sharesKeyword = $character->keywords->pluck('slug')->intersect($leaderKeywordSlugs)->isNotEmpty();
            $isVersatile = $character->characteristics->pluck('name')->map(fn ($n) => strtolower($n))->contains('versatile');
            $category = $sharesKeyword ? 'in-keyword' : ($isVersatile ? 'versatile' : 'ook');
            $effectiveCost = $category === 'ook' ? ($character->cost + 1) : $character->cost;

            $this->createCrewMember($game, $player, $character, $category, $effectiveCost, $sortOrder++, $miniatureSelections, $miniatureIndexes);
        }

        // Add custom crew members
        foreach ($crewBuild->custom_crew_data ?? [] as $customEntry) {
            $customKeywords = collect($customEntry['keywords'] ?? [])
                ->pluck('name')
                ->map(fn ($n) => Str::slug($n))
                ->toArray();

            $sharesKeyword = ! empty(array_intersect($customKeywords, $leaderKeywordSlugs));
            $isVersatile = in_array('versatile', array_map('strtolower', $customEntry['characteristics'] ?? []));
            $category = $sharesKeyword ? 'in-keyword' : ($isVersatile ? 'versatile' : 'ook');
            $baseCost = $customEntry['cost'] ?? 0;
            $effectiveCost = $category === 'ook' ? ($baseCost + 1) : $baseCost;

            GameCrewMember::create([
                'game_id' => $game->id,
                'game_player_id' => $player->id,
                'character_id' => null,
                'custom_character_id' => $customEntry['custom_character_id'] ?? null,
                'display_name' => $customEntry['display_name'] ?? 'Custom Character',
                'faction' => $customEntry['faction'] ?? $player->getRawOriginal('faction'),
                'current_health' => $customEntry['health'] ?? 1,
                'max_health' => $customEntry['health'] ?? 1,
                'defense' => $customEntry['defense'] ?? null,
                'willpower' => $customEntry['willpower'] ?? null,
                'speed' => $customEntry['speed'] ?? null,
                'size' => $customEntry['size'] ?? null,
                'characteristics' => $customEntry['characteristics'] ?? [],
                'cost' => $effectiveCost,
                'station' => $customEntry['station'] ?? null,
                'hiring_category' => $category,
                'front_image' => $customEntry['front_image'] ?? null,
                'back_image' => $customEntry['back_image'] ?? null,
                'is_custom' => true,
                'attached_upgrades' => [],
                'attached_tokens' => [],
                'attached_markers' => [],
                'sort_order' => $sortOrder++,
            ]);
        }
    }

    /**
     * Validates + resolves equipment_assignments into a target => [attached
     * upgrade entries] map ready to merge into GameCrewMember.attached_upgrades
     * (pg 19: "any equipment in your arsenal may be attached to any model in
     * your crew... without cost"). Returns an error string instead of the map
     * if any assignment is invalid.
     *
     * @param  array<int, int>  $arsenalModelIds  CampaignArsenalModel row ids being hired this game
     * @param  array<int, array{equipment_id: int, target: string}>  $assignments
     * @return array<int|string, array<int, array<string, mixed>>>|string
     */
    private function resolveEquipmentAssignments(CampaignCrew $crew, array $arsenalModelIds, array $assignments): array|string
    {
        $owned = collect(AftermathCatalog::ownedEquipmentForAttachment($crew, $crew->leader))->keyBy('id');

        // Omen's Mark is "free and mandatory" (pg 30): every owned copy must be attached to a model each encounter.
        $mandatory = $owned->filter(fn (array $e) => $e['is_omens_mark']);
        if (empty($assignments) && $mandatory->isEmpty()) {
            return [];
        }

        // Uniqueness of each hired model, for "may only be attached to a non-unique model" equipment (pg 23).
        $uniqueModelIds = CampaignArsenalModel::query()
            ->whereIn('id', $arsenalModelIds)
            ->with('character.characteristics:id,name')
            ->get()
            ->filter(fn (CampaignArsenalModel $m) => $m->character?->characteristics->contains(fn ($c) => strtolower($c->name) === 'unique'))
            ->pluck('id')
            ->all();

        $usedCounts = [];
        $byTarget = [];

        foreach ($assignments as $a) {
            $equipmentId = (int) $a['equipment_id'];
            $target = in_array($a['target'], ['leader', 'totem'], true) ? $a['target'] : (int) $a['target'];

            $entry = $owned->get($equipmentId);
            if (! $entry) {
                return "One or more assigned equipment pieces aren't in your crew's owned equipment.";
            }

            if ($target === 'totem') {
                if (! $crew->totem) {
                    return "Equipment can't be assigned to a Totem — this crew hasn't unlocked one yet.";
                }
            } elseif ($target !== 'leader' && ! in_array($target, $arsenalModelIds, true)) {
                return 'Equipment can only be assigned to the Leader, Totem, or a model you\'re hiring this game.';
            }

            // Pg 31: once an Attack/Tactical Mod advancement targets an
            // equipment-granted action, that equipment is tied to the Leader
            // (or Totem) going forward — no longer assignable to another
            // hired model.
            if ($entry['is_advanced'] && $target !== 'leader' && $target !== 'totem') {
                return "{$entry['name']} has an advancement tied to it and can only be assigned to the Leader or Totem.";
            }

            if ($entry['leader_only'] && $target !== 'leader') {
                return "{$entry['name']} may only be attached to your Leader.";
            }

            if ($entry['non_unique_only'] && ($target === 'leader' || $target === 'totem' || in_array($target, $uniqueModelIds, true))) {
                return "{$entry['name']} may only be attached to a non-unique model.";
            }

            $usedCounts[$equipmentId] = ($usedCounts[$equipmentId] ?? 0) + 1;
            if ($usedCounts[$equipmentId] > $entry['plentiful']) {
                return "You don't own enough copies of {$entry['name']} for that many assignments.";
            }

            $byTarget[$target][] = $this->attachedEquipmentShape($entry);
        }

        foreach ($mandatory as $id => $entry) {
            if (($usedCounts[$id] ?? 0) < $entry['plentiful']) {
                return "{$entry['name']} is mandatory — attach it to a model this game (pg 30).";
            }
        }

        return $byTarget;
    }

    /**
     * @param  array<string, mixed>  $entry  a row from AftermathCatalog::ownedEquipmentForAttachment()
     * @return array<string, mixed>
     */
    private function attachedEquipmentShape(array $entry): array
    {
        return [
            'id' => $entry['id'],
            'name' => $entry['name'],
            'front_image' => $entry['front_image'],
            'back_image' => $entry['back_image'],
            'description' => $entry['description'],
            'actions' => $entry['actions'],
            'abilities' => $entry['abilities'],
        ];
    }

    /**
     * Injury upgrades (pg 34) attached to a specific arsenal model or
     * leader/totem, shaped to drop straight into a GameCrewMember's
     * `attached_upgrades`. Unlike equipment these are permanent and carried
     * into every game the model is hired for — never an optional pick.
     *
     * Includes full actions/abilities (same shape as ownedEquipmentForAttachment())
     * so the in-play attached-upgrade drawer can render the injury's real
     * effect instead of falling back to just its flavor description.
     *
     * @return array<int, array{id: int, name: string, front_image: string|null, back_image: string|null, description: string|null, actions: array<int, array<string, mixed>>, abilities: array<int, array<string, mixed>>}>
     */
    private function injuryUpgrades(string $column, int $id): array
    {
        return CampaignArsenalModelInjury::query()
            ->where($column, $id)
            ->with([
                'injury:id,name,front_image,back_image,description,campaign_adds_soulstone_cost',
                'injury.actions' => fn ($q) => $q->with('triggers:id,name,suits,stone_cost,description'),
                'injury.abilities',
            ])
            ->get()
            ->pluck('injury')
            ->filter()
            ->map(function (Upgrade $u) {
                $u->actions->each(
                    fn (Action $a) => $a->is_signature = (bool) $a->pivot->is_signature_action, // @phpstan-ignore property.notFound (pivot from MorphToMany)
                );

                return [
                    'id' => $u->id,
                    'name' => $u->name,
                    'front_image' => $u->front_image,
                    'back_image' => $u->back_image,
                    'description' => $u->description,
                    'adds_soulstone_cost' => (bool) $u->campaign_adds_soulstone_cost,
                    'actions' => $u->actions->map(fn (Action $a) => [
                        'name' => $a->name,
                        'type' => $a->type,
                        'is_signature' => $a->is_signature,
                        'stone_cost' => $a->stone_cost,
                        'range' => $a->range,
                        'range_type' => $a->range_type,
                        'stat' => $a->stat,
                        'stat_suits' => $a->stat_suits,
                        'stat_modifier' => $a->stat_modifier,
                        'resisted_by' => $a->resisted_by,
                        'target_number' => $a->target_number,
                        'target_suits' => $a->target_suits,
                        'damage' => $a->damage,
                        'description' => $a->description,
                        'triggers' => $a->triggers->map(fn (Trigger $t) => [
                            'name' => $t->name,
                            'suits' => $t->suits,
                            'stone_cost' => $t->stone_cost,
                            'description' => $t->description,
                        ])->all(),
                    ])->all(),
                    'abilities' => $u->abilities->map(fn (Ability $a) => [
                        'name' => $a->name,
                        'suits' => $a->suits,
                        'defensive_ability_type' => $a->defensive_ability_type,
                        'costs_stone' => $a->costs_stone,
                        'description' => $a->description,
                    ])->all(),
                ];
            })
            ->values()
            ->all();
    }

    /**
     * Create the single GameCrewMember used by Bonanza Brawl. The format hires
     * one model per player, picked at MasterSelect — there's no Crew Select,
     * no totem, no scheme pool. Marked with the `lone` hiring_category so the
     * UI can flag it as "your single model" rather than treating it as a
     * Leader (Bonanza models are explicitly NOT Leaders per rulebook).
     */
    private function createBonanzaCrewMember(Game $game, GamePlayer $player): void
    {
        if (! $player->master_id) {
            return;
        }

        // Wipe existing rows in case the player re-picked their character.
        GameCrewMember::where('game_id', $game->id)
            ->where('game_player_id', $player->id)
            ->delete();

        $character = Character::with('miniatures', 'characteristics')->find($player->master_id);
        if (! $character) {
            return;
        }

        // createCrewMember takes $miniatureIndexes by reference; supply an
        // empty array so PHP can bind it.
        $miniatureIndexes = [];
        $this->createCrewMember($game, $player, $character, 'lone', 0, 0, [], $miniatureIndexes);
    }

    /**
     * @param  array<int, string>  $extraCharacteristics  Campaign-gained characteristics (pg 34) to merge with the character's base ones — e.g. CampaignArsenalModel::gained_characteristics.
     */
    private function createCrewMember(Game $game, GamePlayer $player, Character $character, string $category, int $cost, int $sortOrder, array $miniatureSelections = [], array &$miniatureIndexes = [], array $attachedUpgrades = [], array $extraCharacteristics = [], ?string $displayNameOverride = null): void
    {
        // Use the miniature selected in the Crew Builder, or fall back to first.
        // miniature_selections can be { "charId": miniatureId } (single) or { "charId": [id1, id2, ...] } (multi).
        // For multi, consume in order using the index counter.
        $charKey = (string) $character->id;
        $selection = $miniatureSelections[$charKey] ?? null;
        $selectedMiniId = null;

        if (is_array($selection)) {
            $idx = $miniatureIndexes[$charKey] ?? 0;
            $selectedMiniId = $selection[$idx] ?? null;
            $miniatureIndexes[$charKey] = $idx + 1;
        } elseif ($selection) {
            $selectedMiniId = $selection;
        }

        $miniature = $selectedMiniId
            ? $character->miniatures->firstWhere('id', $selectedMiniId) ?? $character->miniatures->first()
            : $character->miniatures->first();

        GameCrewMember::create([
            'game_id' => $game->id,
            'game_player_id' => $player->id,
            'character_id' => $character->id,
            // Campaign hires use the label the player gave this specific model at
            // hire time (e.g. "Zombie A") over the generic miniature/catalog name.
            'display_name' => $displayNameOverride ?: ($miniature ? $miniature->display_name : $character->display_name),
            'faction' => $character->getRawOriginal('faction'),
            'current_health' => $character->health,
            'max_health' => $character->health,
            'defense' => $character->defense,
            'willpower' => $character->willpower,
            'speed' => $character->speed,
            'size' => $character->size,
            'characteristics' => $character->characteristics->pluck('name')->merge($extraCharacteristics)->unique()->values()->all(),
            'cost' => $cost,
            'station' => $character->station?->value,
            'hiring_category' => $category,
            'front_image' => $miniature?->front_image,
            'back_image' => $miniature?->back_image,
            'attached_upgrades' => $attachedUpgrades,
            'attached_tokens' => [],
            'attached_markers' => [],
            'sort_order' => $sortOrder,
        ]);
    }
}
