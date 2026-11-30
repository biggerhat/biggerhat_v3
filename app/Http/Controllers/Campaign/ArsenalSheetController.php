<?php

namespace App\Http\Controllers\Campaign;

use App\Enums\Campaign\AdvancementTableEnum;
use App\Enums\CharacterStationEnum;
use App\Enums\MessageTypeEnum;
use App\Events\CampaignCrewUpdated;
use App\Http\Controllers\Campaign\Concerns\BroadcastsCampaignEvents;
use App\Http\Controllers\Controller;
use App\Http\Requests\Campaign\AddCrewCardItemRequest;
use App\Http\Requests\Campaign\AddLeaderTotemInjuryRequest;
use App\Http\Requests\Campaign\AddManualArsenalModelRequest;
use App\Http\Requests\Campaign\AddManualEquipmentRequest;
use App\Http\Requests\Campaign\AddManualInjuryRequest;
use App\Http\Requests\Campaign\AddMutagenAbilityRequest;
use App\Http\Requests\Campaign\AdjustLeaderXpRequest;
use App\Http\Requests\Campaign\AdjustScripRequest;
use App\Http\Requests\Campaign\RemoveArsenalModelRequest;
use App\Http\Requests\Campaign\RemoveCrewCardItemRequest;
use App\Http\Requests\Campaign\RemoveEquipmentRequest;
use App\Http\Requests\Campaign\RemoveLeaderTotemInjuryRequest;
use App\Http\Requests\Campaign\RemoveManualInjuryRequest;
use App\Http\Requests\Campaign\RemoveMutagenAbilityRequest;
use App\Http\Requests\Campaign\UpdateArsenalModelRequest;
use App\Http\Requests\Campaign\UpdateCrewStoryNoteRequest;
use App\Jobs\Campaign\GenerateCombinedCrewCardImage;
use App\Models\Ability;
use App\Models\Campaign\AdvancementAbility;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignArsenalModelInjury;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignEquipment;
use App\Models\Campaign\CampaignLeaderAdvancement;
use App\Models\Campaign\LuckyMiss;
use App\Models\CardArt;
use App\Models\Character;
use App\Models\CustomCharacter;
use App\Models\CustomUpgrade;
use App\Models\Marker;
use App\Models\Token;
use App\Models\Upgrade;
use App\Services\CampaignRules;
use App\Support\Campaign\AftermathCatalog;
use App\Support\Campaign\CombinedCrewCardEffects;
use App\Support\Campaign\CrewCardUpgradeMatcher;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Renders a crew's Arsenal Sheet — the canonical public artifact described on
 * pg 56 of Index of the Untold. Two entry points:
 *
 *   /campaigns/{campaign}/crews/{crew}              — authed, requires membership
 *   /a/{share_code}                                  — public read-only, no auth
 *
 * The Vue layer is the same; the controller just toggles `is_owner` / `is_member`
 * flags so edit affordances stay hidden on the public path.
 */
class ArsenalSheetController extends Controller
{
    use BroadcastsCampaignEvents;

    public function show(Request $request, Campaign $campaign, CampaignCrew $crew)
    {
        if ($crew->campaign_id !== $campaign->id) {
            abort(404);
        }

        $user = $request->user();
        $isMember = $user && (
            $user->hasRole('super_admin')
            || $campaign->players()->where('user_id', $user->id)->exists()
        );

        if (! $isMember) {
            abort(403);
        }

        return $this->render(
            $campaign,
            $crew,
            isMember: true,
            isOwner: $user && $user->id === $crew->user_id,
            isOrganizer: $user !== null && $user->can('update', $campaign),
        );
    }

    /**
     * Flat, black-and-white print reference for the crew's Leader/Totem
     * stat blocks + arsenal roster + equipment locker, laid out for a
     * browser Print/Save-as-PDF dialog — same `window.print()` +
     * Tailwind `print:` pattern as CrewBuilderController::quickRef()'s
     * identical non-Campaign reference sheet, so there's no new PDF
     * pipeline to maintain alongside it. Public like share() — anyone with
     * the Arsenal Sheet link can already view the same data; the printable
     * version exists specifically for viewers without the app (pg n/a,
     * QA request), so it deliberately isn't gated to campaign membership.
     */
    public function print(Campaign $campaign, CampaignCrew $crew)
    {
        if ($crew->campaign_id !== $campaign->id) {
            abort(404);
        }

        $leader = $crew->leader;
        $totem = $crew->totem;

        $crew->load(['arsenalModels' => fn ($q) => $q->active()->with([ // @phpstan-ignore method.notFound
            'character:id,display_name,cost,station',
            'customCharacter:id,display_name,cost,station',
        ])]);
        $models = $crew->arsenalModels->map(function (CampaignArsenalModel $m) {
            $source = $m->character ?? $m->customCharacter;

            return [
                'name' => $m->displayName(),
                'cost' => $source?->cost,
                'station' => $source?->station?->value,
            ];
        })->values();

        return inertia('Campaigns/ArsenalPrint', [
            'campaign' => $campaign->only(['id']),
            'crew' => $crew->only(['id', 'share_code', 'name', 'faction']),
            'leader' => $leader ? $this->shapeCustomCharacterForPrint($leader) : null,
            'totem' => $totem ? $this->shapeCustomCharacterForPrint($totem) : null,
            'models' => $models,
            'equipment' => collect(AftermathCatalog::ownedEquipment($crew, $leader))
                ->map(fn (array $e) => ['name' => $e['name'], 'br' => $e['br'], 'cc' => $e['cc'], 'description' => $e['description']])
                ->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function shapeCustomCharacterForPrint(CustomCharacter $c): array
    {
        return [
            'name' => $c->name,
            'health' => $c->campaign_health,
            'defense' => $c->campaign_df,
            'willpower' => $c->campaign_wp,
            'speed' => $c->campaign_sp,
            'size' => $c->size,
            'characteristics' => $c->displayCharacteristics(),
            'abilities' => $c->abilities ?? [],
            'actions' => $c->actions ?? [],
        ];
    }

    /**
     * Ad-hoc arsenal model add — for something that happened at the table
     * outside the normal Starting Arsenal/Weekly Hire flow (e.g. a summoned
     * or otherwise gained model). No hireability restriction and no scrip
     * cost by design — the crew owner self-reports what already occurred.
     */
    public function addManualArsenalModel(AddManualArsenalModelRequest $request, Campaign $campaign, CampaignCrew $crew)
    {
        $validated = $request->validated();

        if (! empty($validated['custom_character_id'])) {
            $customCharacter = CustomCharacter::select('id', 'display_name', 'station')->findOrFail($validated['custom_character_id']);

            CampaignArsenalModel::create([
                'campaign_crew_id' => $crew->id,
                'custom_character_id' => $customCharacter->id,
                'label' => $validated['label'] ?? null,
                'is_peon' => $customCharacter->station === CharacterStationEnum::Peon,
                'acquired_week' => $campaign->current_week,
                'acquired_via' => 'manual',
            ]);

            $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

            return redirect()->back()->withMessage("{$customCharacter->display_name} added to the arsenal.");
        }

        $character = Character::select('id', 'display_name', 'station')->findOrFail($validated['character_id']);

        CampaignArsenalModel::create([
            'campaign_crew_id' => $crew->id,
            'character_id' => $character->id,
            'label' => $validated['label'] ?? null,
            'is_peon' => $character->station === CharacterStationEnum::Peon,
            'acquired_week' => $campaign->current_week,
            'acquired_via' => 'manual',
        ]);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$character->display_name} added to the arsenal.");
    }

    /**
     * Rename an already-hired Arsenal Model — sets/clears its `label`
     * nickname. Owner-only (see UpdateArsenalModelRequest).
     */
    public function updateArsenalModel(UpdateArsenalModelRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignArsenalModel $model)
    {
        $validated = $request->validated();
        $model->update(['label' => $validated['label'] ?? null]);

        return redirect()->back()->withMessage('Nickname updated.');
    }

    /**
     * Remove a model hired in error (wrong pick, bought a Unique twice, hired before the week advanced).
     * Soft-removed via removed_at — same flag Starting Anew uses — so history survives but active() skips it.
     * Equipment bound to the model (Corrupted Pawns item) goes with it, like an annihilation.
     */
    public function removeArsenalModel(RemoveArsenalModelRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignArsenalModel $model)
    {
        DB::transaction(function () use ($model, $crew) {
            $model->update(['removed_at' => now()]);
            CampaignEquipment::query()
                ->where('campaign_crew_id', $crew->id)
                ->where('bound_arsenal_model_id', $model->id)
                ->whereNull('annihilated_at')
                ->update(['annihilated_at' => now()]);
        });

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage('Model removed from the arsenal.');
    }

    /**
     * Freeform injury add — a manual correction for injuries that happened outside the Aftermath flow.
     * Goes through attachInjury() so duplicate and titled-sibling rules hold, but refuses anything that
     * would annihilate the model (a third injury, Killed Off): that is a real loss and belongs in the Aftermath.
     */
    public function addManualInjury(AddManualInjuryRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignArsenalModel $model)
    {
        $injury = Upgrade::query()->findOrFail($request->validated('injury_upgrade_id'));

        if ($model->is_peon || $model->annihilated_at !== null || $model->removed_at !== null) {
            return redirect()->back()->withMessage('That model can\'t take injuries.', null, MessageTypeEnum::error);
        }
        if ($injury->campaign_annihilates_model || $model->injuries()->count() >= 2) {
            return redirect()->back()->withMessage(
                'That would annihilate this model. Log it through a game\'s Aftermath instead (or remove the model).',
                null,
                MessageTypeEnum::error,
            );
        }

        DB::transaction(fn () => $model->attachInjury($injury));

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$injury->name} added.");
    }

    /**
     * An ability a model gained from the leader ability advancement table, which the Mutagen Injector's red joker gives to any friendly model, not
     * only the Leader (pg 27: "flip on the leader ability advancement table and apply one ability to the model... mark it on your arsenal").
     * Owner-only manual entry: the flip happens at the table. A model can hold a given ability once.
     */
    public function addMutagenAbility(AddMutagenAbilityRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignArsenalModel $model)
    {
        if ($model->annihilated_at !== null || $model->removed_at !== null) {
            return redirect()->back()->withMessage('That model is out of the arsenal.', null, MessageTypeEnum::error);
        }

        // The Leader and Totem take advancements through their own track (pg 31); this is for the other models.
        if ($model->customCharacter?->isCampaignManaged()) {
            return redirect()->back()->withMessage('The Leader and Totem take their advancements from the experience track.', null, MessageTypeEnum::error);
        }

        if (! $this->crewHasAdvancementAbilityEquipment($crew)) {
            return redirect()->back()->withMessage('This crew has no Mutagen Injector, the equipment that gives a model an ability from the leader advancement table.', null, MessageTypeEnum::error);
        }

        $row = AdvancementAbility::query()->with('ability')->findOrFail($request->validated('advancement_ability_id'));

        if ($model->mutagenAbilities()->whereKey($row->id)->exists()) {
            return redirect()->back()->withMessage('Already has '.$row->displayShape()['name'].'.', null, MessageTypeEnum::error);
        }

        $model->mutagenAbilities()->attach($row->id, ['source' => 'mutagen_injector']);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage($row->displayShape()['name'].' added.');
    }

    /**
     * Whether the crew holds equipment flagged `campaign_grants_advancement_ability` (the Mutagen Injector, pg 27) that is still in the locker.
     * It is the flag on the equipment's row that counts, not its name.
     */
    private function crewHasAdvancementAbilityEquipment(CampaignCrew $crew): bool
    {
        return CampaignEquipment::query()
            ->active()
            ->where('campaign_crew_id', $crew->id)
            ->whereHas('catalog', fn ($q) => $q->where('campaign_grants_advancement_ability', true))
            ->exists();
    }

    public function removeMutagenAbility(RemoveMutagenAbilityRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignArsenalModel $model, AdvancementAbility $ability)
    {
        $model->mutagenAbilities()->detach($ability->id);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage('Ability removed.');
    }

    /**
     * Freeform injury removal (wrongly logged, or healed off-app). Titled models share injuries (pg 18), so
     * the same injury is removed from every sibling.
     */
    public function removeManualInjury(RemoveManualInjuryRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignArsenalModel $model, Upgrade $injury)
    {
        $modelIds = $model->title_group_key !== null
            ? CampaignArsenalModel::query()->where('campaign_crew_id', $crew->id)->where('title_group_key', $model->title_group_key)->pluck('id')
            : collect([$model->id]);

        CampaignArsenalModelInjury::query()
            ->whereIn('campaign_arsenal_model_id', $modelIds)
            ->where('injury_upgrade_id', $injury->id)
            ->delete();

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$injury->name} removed.");
    }

    /**
     * Freeform injury on the Leader or Totem. Same guard rails as arsenal models: duplicates, Killed Off and
     * a third injury (which would annihilate) go through the Aftermath, which knows about Miraculous Recovery.
     */
    public function addLeaderTotemInjury(AddLeaderTotemInjuryRequest $request, Campaign $campaign, CampaignCrew $crew, CustomCharacter $character)
    {
        $injury = Upgrade::query()->findOrFail($request->validated('injury_upgrade_id'));

        $held = CampaignArsenalModelInjury::query()->where('custom_character_id', $character->id)->pluck('injury_upgrade_id');
        if ($injury->campaign_annihilates_model || $held->count() >= 2) {
            return redirect()->back()->withMessage(
                'That could annihilate this character. Log it through a game\'s Aftermath instead, which handles Miraculous Recovery.',
                null,
                MessageTypeEnum::error,
            );
        }
        if ($held->contains($injury->id)) {
            return redirect()->back()->withMessage("Already has {$injury->name}.", null, MessageTypeEnum::error);
        }

        CampaignArsenalModelInjury::create([
            'campaign_arsenal_model_id' => null,
            'custom_character_id' => $character->id,
            'injury_upgrade_id' => $injury->id,
        ]);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$injury->name} added.");
    }

    public function removeLeaderTotemInjury(RemoveLeaderTotemInjuryRequest $request, Campaign $campaign, CampaignCrew $crew, CustomCharacter $character, Upgrade $injury)
    {
        CampaignArsenalModelInjury::query()
            ->where('custom_character_id', $character->id)
            ->where('injury_upgrade_id', $injury->id)
            ->delete();

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$injury->name} removed.");
    }

    public function updateStoryNote(UpdateCrewStoryNoteRequest $request, Campaign $campaign, CampaignCrew $crew)
    {
        $note = trim((string) $request->validated('story_note'));
        $crew->update(['story_note' => $note !== '' ? $note : null]);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage('Crew story saved.');
    }

    /**
     * Pin a token/marker to the Crew Card. The derived list (arsenal characters + crew card effects) can miss
     * grants, so owners can add anything from the catalog; the card back is regenerated to show it.
     */
    public function addCrewCardItem(AddCrewCardItemRequest $request, Campaign $campaign, CampaignCrew $crew)
    {
        ['type' => $type, 'id' => $id] = $request->validated();
        $column = $type === 'marker' ? 'manual_marker_ids' : 'manual_token_ids';

        $ids = collect($crew->{$column} ?? [])->push((int) $id)->unique()->values()->all();
        $crew->update([$column => $ids]);

        GenerateCombinedCrewCardImage::dispatch($crew->id)->afterCommit();
        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage('Added to the Crew Card.');
    }

    public function removeCrewCardItem(RemoveCrewCardItemRequest $request, Campaign $campaign, CampaignCrew $crew, string $type, int $id)
    {
        abort_unless(in_array($type, ['token', 'marker'], true), 404);
        $column = $type === 'marker' ? 'manual_marker_ids' : 'manual_token_ids';

        $ids = collect($crew->{$column} ?? [])->reject(fn ($v) => (int) $v === $id)->values()->all();
        $crew->update([$column => $ids !== [] ? $ids : null]);

        GenerateCombinedCrewCardImage::dispatch($crew->id)->afterCommit();
        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage('Removed from the Crew Card.');
    }

    /**
     * Ad-hoc equipment add — mirrors addManualArsenalModel() for equipment
     * gained outside the normal Barter/Aftermath flow.
     */
    public function addManualEquipment(AddManualEquipmentRequest $request, Campaign $campaign, CampaignCrew $crew)
    {
        $validated = $request->validated();
        $equipment = CampaignEquipment::create([
            'campaign_crew_id' => $crew->id,
            'equipment_upgrade_id' => $validated['equipment_upgrade_id'],
            'source' => 'manual',
        ]);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$equipment->catalog?->name} added to the equipment locker.");
    }

    /**
     * Remove an owned equipment instance — owner-only, ad-hoc (mid-game loss,
     * a wrongly-logged Barter pick, etc.). Soft-removed via annihilated_at,
     * same as an arsenal model, so it's excluded from active()/CR going
     * forward but the row survives for history. Refused while an Attack/
     * Tactical Mod advancement is tied to this specific instance (pg 31) —
     * the same "🔒 Locked" condition the Arsenal Sheet already displays.
     */
    public function removeEquipment(RemoveEquipmentRequest $request, Campaign $campaign, CampaignCrew $crew, CampaignEquipment $equipment)
    {
        // Lucky Upstart's free starter equipment (pg 17) isn't a normal
        // pickup — it's re-derived from the leader's own build on every
        // Leader Builder save (LeaderBuilderController::update()), so
        // removing it here would just have it reappear on the next edit.
        if ($equipment->source === 'starting_lucky_upstart') {
            return redirect()->back()->withMessage(
                "Lucky Upstart's starter equipment can't be removed here — change it from the Leader Builder instead.",
                null,
                MessageTypeEnum::error,
            );
        }

        // Corrupted Pawns (pg 146): the starting item "cannot be discarded or stolen" — it leaves only with its model.
        if ($equipment->source === StartingArsenalController::CORRUPTED_PAWNS_SOURCE) {
            return redirect()->back()->withMessage(
                'The Corrupted Pawns item stays on its model — it is only annihilated with that model.',
                null,
                MessageTypeEnum::error,
            );
        }

        $isLocked = CampaignLeaderAdvancement::query()
            ->where('from_equipment_id', $equipment->id)
            ->exists();

        if ($isLocked) {
            return redirect()->back()->withMessage(
                'This equipment has an advancement attached and can\'t be removed here.',
                null,
                MessageTypeEnum::error,
            );
        }

        $equipment->update(['annihilated_at' => now()]);

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        return redirect()->back()->withMessage("{$equipment->catalog?->name} removed from the equipment locker.");
    }

    /**
     * Freeform scrip adjustment — organizer-only manual correction (a table
     * ruling, a missed award, etc.) that every other scrip-mutating path
     * (Weekly Hire, Starting Arsenal, Aftermath) has no room for. `amount`
     * is a signed delta, not an absolute value, to avoid clobbering a
     * concurrent scrip change made by one of those other paths.
     */
    public function adjustScrip(AdjustScripRequest $request, Campaign $campaign, CampaignCrew $crew)
    {
        $validated = $request->validated();

        DB::transaction(function () use ($crew, $validated) {
            $locked = CampaignCrew::lockForUpdate()->find($crew->id);
            $locked->update(['scrip' => max(0, $locked->scrip + $validated['amount'])]);
        });

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        $sign = $validated['amount'] > 0 ? '+' : '';
        // No dedicated audit trail for this — the reason (if given) only
        // surfaces in this one-time flash message, not persisted anywhere.
        $reasonSuffix = ! empty($validated['reason']) ? " ({$validated['reason']})" : '';

        return redirect()->back()->withMessage("Scrip adjusted by {$sign}{$validated['amount']}{$reasonSuffix}.");
    }

    /**
     * Freeform Leadership Experience correction (QA: "before adding
     * advancement can set experience") — a signed delta in xp_track boxes,
     * same self-service/owner-gated tier as taking an advancement (see
     * AdjustLeaderXpRequest's docblock for why this isn't organizer-only
     * like adjustScrip above). Positive fills the first N unfilled boxes in
     * ascending order (mirrors CampaignAftermathController::advanceLeader()'s
     * auto-fill); negative unfills the last N filled boxes in descending
     * order, skipping any box that already has an advancement logged
     * against it — unfilling a box out from under a taken advancement would
     * leave that advancement's position_in_xp_track dangling.
     */
    public function adjustLeaderXp(AdjustLeaderXpRequest $request, Campaign $campaign, CampaignCrew $crew)
    {
        $amount = (int) $request->validated()['amount'];

        $leader = CustomCharacter::query()
            ->where('campaign_crew_id', $crew->id)
            ->where('is_campaign_leader', true)
            ->where('current', true)
            ->first();
        if (! $leader) {
            return redirect()->back()->withMessage('No active leader.', null, MessageTypeEnum::error);
        }

        $changed = 0;
        DB::transaction(function () use ($leader, $amount, &$changed) {
            $locked = CustomCharacter::lockForUpdate()->find($leader->id);
            $track = $locked->xp_track ?? CustomCharacter::defaultXpTrack();

            if ($amount > 0) {
                $remaining = $amount;
                for ($i = 0; $i < count($track) && $remaining > 0; $i++) {
                    if (empty($track[$i]['filled'])) {
                        $track[$i]['filled'] = true;
                        $remaining--;
                        $changed++;
                    }
                }
            } else {
                $remaining = abs($amount);
                $takenPositions = CampaignLeaderAdvancement::query()
                    ->where('custom_character_id', $locked->id)
                    ->pluck('position_in_xp_track')
                    ->all();
                for ($i = count($track) - 1; $i >= 0 && $remaining > 0; $i--) {
                    if (! empty($track[$i]['filled']) && ! in_array($track[$i]['index'], $takenPositions, true)) {
                        $track[$i]['filled'] = false;
                        $remaining--;
                        $changed++;
                    }
                }
            }

            $locked->update(['xp_track' => $track]);
        });

        $this->broadcastToCampaign($campaign, new CampaignCrewUpdated($crew));

        $sign = $amount > 0 ? '+' : '';

        return redirect()->back()->withMessage("Experience adjusted by {$sign}{$amount} ({$changed} box(es) changed).");
    }

    /**
     * Public share — anyone with the share_code can view.
     */
    public function share(Request $request, string $shareCode)
    {
        $crew = CampaignCrew::query()->where('share_code', $shareCode)->firstOrFail();
        $campaign = $crew->campaign;

        return $this->render($campaign, $crew, isMember: false, isOwner: false, isOrganizer: false);
    }

    private function render(Campaign $campaign, CampaignCrew $crew, bool $isMember, bool $isOwner, bool $isOrganizer)
    {
        // Single load picks up leader + totem via the dedicated relations on
        // CampaignCrew; both hit the composite (campaign_crew_id, flag, current)
        // index so two narrow queries replace the prior two open ones.
        $crew->load([
            'leader',
            'totem',
            // Keywords have no faction column — the crew's faction is separate.
            'keywordOne:id,name',
            'keywordTwo:id,name',
            'arsenalModels' => fn ($q) => $q->active()->with([ // @phpstan-ignore method.notFound
                'character:id,slug,display_name,cost,faction,station,size',
                // First standard miniature provides the card image for CharacterCardView.
                'character.standardMiniatures:id,display_name,front_image,back_image,character_id,slug',
                // Needed to resolve which currently-held Crew Card actions/
                // abilities this specific model qualifies for (see
                // CrewCardUpgradeMatcher) — not otherwise displayed directly.
                'character.keywords:id,name',
                'character.characteristics:id,name',
                // A hired unit sourced from the owner's own Card Creator homebrew
                // instead of the official catalog — exactly one of character/
                // customCharacter is set per row.
                'customCharacter:id,slug,display_name,cost,faction,station,front_image,back_image,size,keywords,characteristics,card_image_generated_at',
                'injuries.injury:id,name,description,front_image,back_image,plentiful',
                'injuries.injury.actions' => fn ($q) => $q->with('triggers:id,name,suits,stone_cost,description'),
                'injuries.injury.abilities',
                // Real Abilities gained permanently outside the base
                // Character catalog row (currently only via Lucky Miss, pg 36).
                'gainedAbilities:id,name,suits,defensive_ability_type,costs_stone,description',
                'mutagenAbilities.ability',
            ]),
        ]);
        // Starter + Tier-4 borrowed effects (pg 32, 54) — full action/trigger
        // data so ActionCard/AbilityCard/TriggerCard can render properly, and
        // (for a real Upgrade source) triggers loaded via morphWith(), since
        // CampaignCrewCard has no triggers() relation to call uniformly.
        CombinedCrewCardEffects::eagerLoad($crew);

        // Propagate crew card action pivot signature flag so `is_signature` on
        // each serialized action reflects the crew-card-specific value.
        $crew->crewCardEffect?->actions->each(
            fn ($a) => $a->is_signature = (bool) $a->pivot->is_signature_action, // @phpstan-ignore property.notFound (pivot from BelongsToMany)
        );
        $crew->crewCardAdvancements->each(
            fn ($adv) => $adv->crewCardEffect->actions->each(
                fn ($a) => $a->is_signature = (bool) $a->pivot->is_signature_action, // @phpstan-ignore property.notFound (pivot from BelongsToMany)
            ),
        );

        // Resolve gained Lucky Miss ids to names for display.
        $luckyMissNames = LuckyMiss::query()->pluck('name', 'id');

        // Which currently-held Crew Card actions/abilities each hired Unit
        // qualifies for (pg 15-16) — computed per model, not stored. Only
        // action/ability items apply here; standalone triggers and flavor
        // text aren't "upgrades" granted to a model card.
        $crewKeywordNames = array_values(array_filter([$crew->keywordOne?->name, $crew->keywordTwo?->name]));
        $crewCardActionAbilityItems = collect(CombinedCrewCardEffects::build($crew))
            ->filter(fn (array $item) => in_array($item['type'], ['action', 'ability'], true))
            ->values();

        $leader = $crew->leader;
        $totem = $crew->totem;

        // Library art picked for the Leader/Totem card (CardArt), shipped as a plain path for the card renderer.
        foreach ([$leader, $totem] as $custom) {
            if ($custom) {
                $custom->setAttribute('card_art_path', $custom->cardArt?->image_path);
                $custom->unsetRelation('cardArt');
            }
        }

        // Display-only characteristic additions on the live card — see
        // CustomCharacter::displayCharacteristics(), shared with the card
        // image capture export and the print sheet.
        if ($leader) {
            $leader->setAttribute('characteristics', $leader->displayCharacteristics());
        }

        // Leader/Totem injuries (pg 33-34) — same table as arsenal model
        // injuries, keyed by custom_character_id instead. Neither
        // CustomCharacter has an `injuries` array in its own columns, so this
        // rides along as a separate attribute rather than a raw relation dump.
        $leaderTotemIds = array_filter([$leader?->id, $totem?->id]);
        if (! empty($leaderTotemIds)) {
            $injuriesByCharacter = CampaignArsenalModelInjury::query()
                ->whereIn('custom_character_id', $leaderTotemIds)
                ->with([
                    'injury:id,name,description,front_image,back_image,plentiful',
                    'injury.actions' => fn ($q) => $q->with('triggers:id,name,suits,stone_cost,description'),
                    'injury.abilities',
                ])
                ->get()
                ->groupBy('custom_character_id');

            $leader?->setAttribute(
                'injury_names',
                ($injuriesByCharacter->get($leader->id) ?? collect())->map(fn ($i) => $this->shapeInjury($i))->filter()->values()->all(),
            );
            $totem?->setAttribute(
                'injury_names',
                ($injuriesByCharacter->get($totem->id) ?? collect())->map(fn ($i) => $this->shapeInjury($i))->filter()->values()->all(),
            );
        }

        // Campaign Rating (pg 19): equipment + leader/totem advancements − injuries.
        // All three counters come from the consolidated post-refactor sources:
        // campaign_equipment, campaign_leader_advancements, campaign_arsenal_model_injuries.
        $equipmentCount = $crew->activeEquipmentCount();
        $advancementCount = $crew->activeLeaderAdvancementCount();
        $injuryCount = $crew->activeInjuryCount();
        $cr = CampaignRules::campaignRating($equipmentCount, $advancementCount, $injuryCount);

        // "Edit Crew Card" (owner-only) opens the same Card Creator record
        // StartingArsenalController::saveCrewCardToCardCreator() saves the
        // starter effect into — not the shared CampaignCrewCard catalog row,
        // which is admin-only content. Only exists once the player has named
        // (and thus saved) their crew card at least once.
        $crewCardCustomUpgrade = $isOwner
            ? CustomUpgrade::query()->where('campaign_crew_id', $crew->id)->where('is_campaign_crew_card', true)->first(['id', 'display_name'])
            : null;
        $crewCardCustomUpgradeId = $crewCardCustomUpgrade?->id;
        // Canonical crew card display name: the player's own name if they've
        // saved one, falling back to the shared catalog row's name — the
        // Arsenal Sheet header and the "Edit Crew Card" view previously read
        // two different records here and could legitimately show two
        // different names for the same crew card.
        $crewCardDisplayName = $crewCardCustomUpgrade?->display_name ?? $crew->crewCardEffect?->name; // @phpstan-ignore nullsafe.neverNull ($crewCardCustomUpgrade is genuinely nullable — see its ternary above)

        $arsenalModelsPayload = $crew->arsenalModels->map(fn ($m) => [
            'id' => $m->id,
            'character_id' => $m->character_id,
            'label' => $m->label,
            'is_peon' => $m->is_peon,
            'ignored_for_limits' => $m->ignored_for_limits,
            'acquired_via' => $m->acquired_via,
            'character' => $m->character ? [
                ...$m->character->only(['id', 'slug', 'display_name', 'cost', 'faction', 'station']),
                'standard_miniature' => $m->character->standardMiniatures->first()?->only(['id', 'display_name', 'front_image', 'back_image', 'character_id', 'slug']),
            ] : null,
            'custom_character' => $m->customCharacter ? [
                'id' => $m->customCharacter->id,
                'slug' => $m->customCharacter->slug,
                'display_name' => $m->customCharacter->display_name,
                'cost' => $m->customCharacter->cost,
                'faction' => $m->customCharacter->getRawOriginal('faction'),
                'station' => $m->customCharacter->getRawOriginal('station'),
                'front_image' => $m->customCharacter->front_image,
                'back_image' => $m->customCharacter->back_image,
                // Cache-bust signal for the two fields above — set only
                // when LeaderCardImageGenerator::generate() finishes.
                'card_image_generated_at' => $m->customCharacter->card_image_generated_at,
            ] : null,
            'injuries' => $m->injuries->map(fn ($i) => $this->shapeInjury($i))->filter()->values()->all(),
            'gained_characteristics' => $m->gained_characteristics ?? [],
            'lucky_miss' => collect($m->gained_lucky_miss_ids ?? [])
                ->map(fn ($id) => $luckyMissNames[$id] ?? null)
                ->filter()
                ->values(),
            // Real Abilities gained permanently from a Lucky Miss
            // result (pg 36) — additive to the model's base Character abilities.
            'gained_abilities' => $m->gainedAbilities->map(fn (Ability $a) => $this->shapeGainedAbility($a))->values()->all(),
            // Abilities from the leader ability advancement table given to this model (the Mutagen Injector's red joker, pg 27).
            'mutagen_abilities' => $m->mutagenAbilities->map(fn (AdvancementAbility $a) => $a->displayShape())->values()->all(),
            // Currently-held Crew Card actions/abilities this specific
            // model qualifies for (pg 15-16) — see CrewCardUpgradeMatcher.
            // @phpstan-ignore argument.type (Collection<TValue> is invariant in Larastan; the filtered shape here is correct at runtime)
            'upgrades' => $this->resolveCrewCardUpgradesFor($m, $crewKeywordNames, $crewCardActionAbilityItems),
        ]);

        return inertia('Campaigns/ArsenalSheet', [
            // Library art the owner can choose for the Leader / Totem card.
            'card_arts' => fn () => CardArt::pickerOptions(),
            'campaign' => $campaign->only(['id', 'name', 'status', 'length_weeks', 'current_week']),
            // Deduplicated union of every unit's qualifying Crew Card
            // upgrades (pg 15-16) — the per-model badges below only ever show
            // this scattered across each Arsenal Model card, so there was no
            // single place to see "everything the crew's units currently
            // qualify for" at a glance.
            'available_crew_upgrades' => $arsenalModelsPayload->pluck('upgrades')->flatten(1)->unique(fn (array $u) => "{$u['type']}-{$u['id']}")->values(),
            'crew' => array_merge(
                $crew->only(['id', 'share_code', 'name', 'faction', 'scrip', 'total_wins', 'story_note', 'crew_card_choice', 'crew_card_front_image', 'crew_card_back_image', 'crew_card_generated_at']),
                [
                    'keyword_one' => $crew->keywordOne,
                    'keyword_two' => $crew->keywordTwo,
                    // Explicit mapping: the CampaignCrewCard model column is
                    // `description`, but the Vue layer (and all display components)
                    // expect `body` for the card's main text. Abilities/actions are
                    // serialized as loaded relations; their `description` column
                    // matches what ActionCard/AbilityCard expect.
                    'crew_card_effect' => $crew->crewCardEffect
                        ? array_merge($crew->crewCardEffect->toArray(), ['body' => $crew->crewCardEffect->description, 'triggers' => []])
                        : null,
                    'crew_card_custom_upgrade_id' => $crewCardCustomUpgradeId,
                    'crew_card_display_name' => $crewCardDisplayName,
                    // Tier-4 borrowed effects (pg 32, 54) — stack alongside the
                    // starter. Resolves to the single picked item (pg 32) for a
                    // new-style crew_upgrade pick, or the whole card otherwise —
                    // see CombinedCrewCardEffects::advancementEffectRow().
                    'crew_card_advancements' => $crew->crewCardAdvancements->map(fn ($adv) => [
                        'id' => $adv->id,
                        'effect' => CombinedCrewCardEffects::advancementEffectRow($adv),
                    ])->all(),
                    'arsenal_models' => $arsenalModelsPayload,
                ],
            ),
            'leader' => $leader,
            // Resolved Leadership Experience track (pg 31) — filled boxes come
            // from logged-game XP via the Aftermath flow. Falls back to the
            // empty canonical layout so a freshly built leader still renders.
            'leader_xp_track' => $leader ? ($leader->xp_track ?? CustomCharacter::defaultXpTrack()) : null,
            // Advancements already logged against this leader, keyed for display
            // against the catalog (resolved to names client-side).
            'leader_advancements' => $leader
                ? CampaignLeaderAdvancement::query()
                    ->where('custom_character_id', $leader->id)
                    ->orderBy('position_in_xp_track')
                    ->get()
                    ->map(function (CampaignLeaderAdvancement $a) {
                        // Any Joker (Action/Ability, pg 49/51) free-picks an
                        // ally's own action/ability — resolve the ally's name
                        // so the log reads as "from Rusty Alyce", not a bare id.
                        $freeChoiceSourceName = null;
                        $sourceCharacterId = $a->free_choice['source_character_id'] ?? null;
                        if ($sourceCharacterId && in_array($a->source_table, [AdvancementTableEnum::Action, AdvancementTableEnum::Ability], true)) {
                            $freeChoiceSourceName = Character::query()->whereKey($sourceCharacterId)->value('display_name');
                        }

                        return [
                            'id' => $a->id,
                            'position_in_xp_track' => $a->position_in_xp_track,
                            'source_table' => $a->source_table->value,
                            'free_choice' => $a->free_choice,
                            'free_choice_source_name' => $freeChoiceSourceName,
                            // Attack/Tac Mod: Mod > Action > Unit/Equipment;
                            // Action/Ability/Summoning: Effect > Unit; Totem:
                            // the crew's actual totem name; Crew Card: the
                            // picked Ability/Action/Trigger's own name.
                            'context_chain' => AftermathCatalog::advancementContextChain($a),
                            'acquired_at' => $a->acquired_at,
                        ];
                    })
                : [],
            // Advancement-table catalogs (same source the Aftermath uses) — used
            // to resolve taken-advancement names for everyone and to drive the
            // owner's pick-an-advancement UI.
            'advancement_catalogs' => $leader ? AftermathCatalog::advancementCatalogs($crew) : null,
            'crew_card_choice_options' => $leader ? AftermathCatalog::crewCardChoiceOptions($crew) : null,
            'totem' => $totem,
            // The crew's earned equipment (pg 20 Barter) — attachable to any
            // model when hiring. Shown on the arsenal sheet below the models,
            // and selectable as an Attack/Tactical Mod advancement target (pg 31).
            'equipment' => AftermathCatalog::ownedEquipment($crew, $leader),
            'campaign_rating' => [
                'value' => $cr,
                'equipment_count' => $equipmentCount,
                'advancement_count' => $advancementCount,
                'injury_count' => $injuryCount,
            ],
            // Optional per-game journal entries (not a rules mechanic) —
            // written at the end of the Aftermath's Log Game flow, shown here
            // in chronological order, each with an auto-computed tally of
            // what actually changed that week (pulled from tables that are
            // already per-aftermath-linked — no new schema needed).
            'story_log' => $this->storyLog($crew),
            // Only the owner can add equipment ad hoc — no need to load the
            // full catalog for viewers/the public share link.
            'equipment_catalog' => $isOwner ? fn () => AftermathCatalog::equipment() : null,
            // Tokens/markers shown on the Crew Card back (derived + owner-pinned) and the catalog to pin from.
            'crew_card_items' => fn () => CombinedCrewCardEffects::arsenalTokensAndMarkers($crew),
            'token_marker_catalog' => $isOwner ? fn () => [
                'tokens' => Token::query()->orderBy('name')->get(['id', 'name']),
                'markers' => Marker::query()->orderBy('name')->get(['id', 'name']),
            ] : null,
            // Owner-only, for the freeform "add injury" picker on the model drawer.
            'injury_catalog' => $isOwner ? fn () => AftermathCatalog::injuries() : null,
            // Owner-only, and only while the crew holds a Mutagen Injector (pg 27), for the "add ability" picker: the leader ability advancement table.
            'mutagen_ability_options' => $isOwner && $this->crewHasAdvancementAbilityEquipment($crew) ? fn () => AdvancementAbility::query()->with('ability')->orderBy('talent_name')->get()
                ->map(fn (AdvancementAbility $a) => $a->displayShape())->sortBy('name')->values()->all() : null,
            'view_mode' => [
                'is_member' => $isMember,
                'is_owner' => $isOwner,
                'is_organizer' => $isOrganizer,
                'share_url' => route('campaigns.crews.arsenal.share', $crew->share_code),
            ],
        ]);
    }

    /**
     * Shapes an injury pivot's loaded `injury` relation for display — the
     * description is what lets the Arsenal Sheet's injury badges open a
     * "what does this do" viewer instead of just showing the bare name.
     *
     * @return array{id: int, name: string, description: string|null}|null
     */
    /**
     * @return array<string, mixed>|null
     */
    private function shapeInjury(CampaignArsenalModelInjury $pivot): ?array
    {
        $injury = $pivot->injury;
        if (! $injury) {
            return null;
        }

        // Full card shape (image + actions/abilities) so "view" opens a real
        // card like equipment does, not a description-only dialog.
        return AftermathCatalog::shapeUpgradeCard($injury);
    }

    /**
     * @return array{id: int, name: string, suits: string|null, defensive_ability_type: string|null, costs_stone: bool, description: string|null}
     */
    private function shapeGainedAbility(Ability $ability): array
    {
        return [
            'id' => $ability->id,
            'name' => $ability->name,
            'suits' => $ability->suits,
            'defensive_ability_type' => $ability->defensive_ability_type,
            'costs_stone' => (bool) $ability->costs_stone,
            'description' => $ability->description,
        ];
    }

    /**
     * Filters the crew's currently-held Crew Card actions/abilities down to
     * the ones this specific model qualifies for, per CrewCardUpgradeMatcher.
     *
     * @param  array<int, string>  $crewKeywordNames
     * @param  Collection<int, array{type: 'action'|'ability', qualifier: string|null, restriction: string|null, data: array<string, mixed>}>  $items  Pre-filtered by the caller to 'action'/'ability' only.
     * @return array<int, array{id: int, type: string, name: string}>
     */
    private function resolveCrewCardUpgradesFor(CampaignArsenalModel $m, array $crewKeywordNames, Collection $items): array
    {
        if ($m->customCharacter) {
            $modelKeywordNames = collect($m->customCharacter->keywords ?? [])->pluck('name')->all();
            $modelCharacteristics = $m->customCharacter->characteristics ?? [];
            $station = $m->customCharacter->getRawOriginal('station');
            $size = $m->customCharacter->size;
        } elseif ($m->character) {
            $modelKeywordNames = $m->character->keywords->pluck('name')->all();
            $modelCharacteristics = $m->character->characteristics->pluck('name')->all();
            $station = $m->character->getRawOriginal('station');
            $size = $m->character->size;
        } else {
            return [];
        }

        return $items
            ->filter(fn (array $item) => CrewCardUpgradeMatcher::matches(
                $item['restriction'],
                $crewKeywordNames,
                $modelKeywordNames,
                $modelCharacteristics,
                $station,
                $size,
                $m->acquired_via,
            ))
            ->map(fn (array $item) => ['id' => $item['data']['id'], 'type' => $item['type'], 'name' => $item['data']['name']])
            ->values()
            ->all();
    }

    /**
     * Optional per-game journal (not a rules mechanic) — written at the end
     * of the Aftermath's Log Game flow, shown chronologically. Each entry
     * gets an auto-computed tally of what changed that week — injuries,
     * Back-Alley Doctor attempts/outcomes, Lucky Misses, and Those Who
     * Thirst pickups — all pulled from tables that already carry a
     * `campaign_aftermath_id`/`acquired_aftermath_id` link, so no new schema
     * is needed. Batched (not per-row) to avoid an N+1 across every week.
     *
     * @return array<int, array<string, mixed>>
     */
    private function storyLog(CampaignCrew $crew): array
    {
        $aftermaths = CampaignAftermath::query()
            ->where('campaign_crew_id', $crew->id)
            ->with([
                'campaignGame:id,week_number,crew_a_id,crew_b_id,base_game_id',
                'campaignGame.baseGame:id,uuid,status',
            ])
            ->orderBy('created_at')
            ->get();

        $aftermathIds = $aftermaths->pluck('id');

        $injuryCounts = CampaignArsenalModelInjury::query()
            ->whereIn('acquired_aftermath_id', $aftermathIds)
            ->selectRaw('acquired_aftermath_id, count(*) as total')
            ->groupBy('acquired_aftermath_id')
            ->pluck('total', 'acquired_aftermath_id');

        $doctorRows = DB::table('campaign_aftermath_doctor')
            ->whereIn('campaign_aftermath_id', $aftermathIds)
            ->get(['campaign_aftermath_id', 'outcome']);
        $doctorCounts = $doctorRows->countBy('campaign_aftermath_id');
        $luckyMissCounts = $doctorRows->where('outcome', 'lucky_miss_reflip')->countBy('campaign_aftermath_id');

        $ttwCounts = CampaignEquipment::query()
            ->whereIn('acquired_aftermath_id', $aftermathIds)
            ->where('source', 'joker')
            ->selectRaw('acquired_aftermath_id, count(*) as total')
            ->groupBy('acquired_aftermath_id')
            ->pluck('total', 'acquired_aftermath_id');

        // QA: regular Barter purchases (the common case) were never tallied —
        // only Those Who Thirst joker pickups were counted above.
        $equipmentPurchasedCounts = CampaignEquipment::query()
            ->whereIn('acquired_aftermath_id', $aftermathIds)
            ->where('source', 'barter')
            ->selectRaw('acquired_aftermath_id, count(*) as total')
            ->groupBy('acquired_aftermath_id')
            ->pluck('total', 'acquired_aftermath_id');

        return $aftermaths->map(function (CampaignAftermath $a) use ($injuryCounts, $doctorCounts, $luckyMissCounts, $ttwCounts, $equipmentPurchasedCounts) {
            $baseGame = $a->campaignGame->baseGame;

            return [
                'id' => $a->id,
                'week_number' => $a->campaignGame->week_number,
                'story_entry' => $a->story_entry,
                'created_at' => $a->created_at,
                // "View Game Log" links straight to the actual completed game's
                // results (games.summary) when one exists, instead of the
                // Aftermath wizard — which shows nothing but a one-line
                // "Aftermath Complete" banner once locked (no story, kills, or
                // advancements).
                'game_uuid' => $baseGame && in_array($baseGame->status->value, ['completed', 'abandoned'], true) ? $baseGame->uuid : null,
                // Manually-logged games (solo, or a duel campaign game logged
                // without a live tracker session) never get a base_game_id, so
                // "View Game Log" can't route to games.summary — once locked,
                // it routes to the lightweight recap instead (the Aftermath
                // wizard itself shows nothing useful once locked).
                'locked' => $a->status === 'locked',
                'tally' => [
                    'injuries' => (int) ($injuryCounts[$a->id] ?? 0),
                    'doctor_attempts' => (int) ($doctorCounts[$a->id] ?? 0),
                    'lucky_misses' => (int) ($luckyMissCounts[$a->id] ?? 0),
                    'ttw_pickups' => (int) ($ttwCounts[$a->id] ?? 0),
                    'equipment_purchased' => (int) ($equipmentPurchasedCounts[$a->id] ?? 0),
                ],
            ];
        })->all();
    }
}
