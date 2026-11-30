<?php

use App\Enums\FactionEnum;
use App\Enums\GameFormatEnum;
use App\Enums\GameStatusEnum;
use App\Enums\PermissionEnum;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Models\Campaign\CampaignPlayer;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\CustomCharacter;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
    Role::firstOrCreate(['name' => 'super_admin'])->syncPermissions(Permission::all());
});

function cintUser(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(PermissionEnum::UseCampaignMode->value);

    return $user;
}

function campaignGameSetup(): array
{
    $userA = cintUser();
    $userB = cintUser();
    $campaign = Campaign::factory()->active()->create([
        'organizer_user_id' => $userA->id,
        'current_week' => 2,
    ]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $userA->id]);
    CampaignPlayer::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $userB->id]);
    $crewA = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $userA->id, 'faction' => FactionEnum::Arcanists->value]);
    $crewB = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $userB->id, 'faction' => FactionEnum::Guild->value]);
    $game = Game::factory()->create([
        'format' => GameFormatEnum::Campaign->value,
        'status' => GameStatusEnum::CrewSelect->value,
        'creator_id' => $userA->id,
    ]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $userA->id, 'slot' => 1]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $userB->id, 'slot' => 2]);
    CampaignGame::factory()->create([
        'campaign_id' => $campaign->id,
        'crew_a_id' => $crewA->id,
        'crew_b_id' => $crewB->id,
        'base_game_id' => $game->id,
        'cr_a' => 1,
        'cr_b' => -2,
        'ss_bonus_to_lower' => 3,
        'encounter_size' => 50,
        'week_number' => 2,
    ]);

    return [$userA, $userB, $campaign, $crewA, $crewB, $game];
}

// ───── /games/{uuid} campaign banner ─────

it('Games/Show payload includes campaign_context when format=Campaign', function () {
    [$userA, , $campaign, $crewA] = campaignGameSetup();
    $game = Game::first();

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Games/Show')
            ->where('campaign_context.campaign.name', $campaign->name)
            ->where('campaign_context.crew_a.id', $crewA->id)
            ->where('campaign_context.cr_a', 1)
            ->where('campaign_context.cr_b', -2)
            ->where('campaign_context.ss_bonus_to_lower', 3)
        );
});

it('Games/Show campaign_context exposes each crew\'s starter + borrowed Crew Card effects', function () {
    [$userA, , $campaign, $crewA] = campaignGameSetup();
    $game = Game::first();

    $starter = \App\Models\Campaign\CampaignCrewCard::factory()->create([
        'name' => 'Fire in the Hole',
        'description' => 'Starter body text.',
    ]);
    $crewA->update([
        'crew_card_effect_id' => $starter->id,
        'crew_card_front_image' => 'campaign-crews/1/crew-card.png',
        'crew_card_back_image' => 'campaign-crews/1/crew-card-back.png',
        'crew_card_generated_at' => now()->subMinute(),
    ]);
    $generatedAt = $crewA->fresh()->crew_card_generated_at;

    $borrowedEffect = \App\Models\Campaign\CampaignCrewCard::factory()->create(['name' => 'Borrowed Boon']);
    \App\Models\Campaign\CampaignCrewCardAdvancement::create([
        'campaign_crew_id' => $crewA->id,
        'crew_card_effect_id' => $borrowedEffect->id,
        'crew_card_effect_type' => \App\Models\Campaign\CampaignCrewCard::class,
    ]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_context.crew_a_card.effect.name', 'Fire in the Hole')
            ->where('campaign_context.crew_a_card.effect.body', 'Starter body text.')
            // No card art column exists on the shared CampaignCrewCard catalog —
            // front_image is only ever populated for an Upgrade-sourced effect.
            ->where('campaign_context.crew_a_card.effect.front_image', null)
            ->where('campaign_context.crew_a_card.borrowed.0.effect.name', 'Borrowed Boon')
            ->where('campaign_context.crew_a_card.front_image', 'campaign-crews/1/crew-card.png')
            ->where('campaign_context.crew_a_card.back_image', 'campaign-crews/1/crew-card-back.png')
            // Cache-bust signal for the two fields above (see GameController::
            // campaignCrewCardPayload()) — without it a regenerated combined
            // crew card (fixed filename) would keep showing a stale browser cache.
            ->where('campaign_context.crew_a_card.card_generated_at', $generatedAt->toJSON())
            ->where('campaign_context.crew_b_card.effect', null)
            ->where('campaign_context.crew_b_card.back_image', null)
            ->where('campaign_context.crew_b_card.card_generated_at', null)
        );
});

it('Games/Show campaign_context falls back to the player\'s own crew card for a solo game with no CampaignGame link', function () {
    // Regression check for a reported QA bug: "new crew, new game — not
    // getting a crew card." Root cause: buildCampaignContext() only ever
    // resolved crews via a CampaignGame row linked to the base Game, but a
    // solo game started outside the campaign hub never gets one — the whole
    // campaign_context (crew card included) silently came back null.
    $user = cintUser();
    $campaign = Campaign::factory()->active()->create(['organizer_user_id' => $user->id]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $crew = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'faction' => FactionEnum::Arcanists->value]);
    $starter = \App\Models\Campaign\CampaignCrewCard::factory()->create(['name' => 'Solo Starter Effect']);
    $crew->update(['crew_card_effect_id' => $starter->id]);

    $game = Game::factory()->create([
        'format' => GameFormatEnum::Campaign->value,
        'status' => GameStatusEnum::CrewSelect->value,
        'creator_id' => $user->id,
        'is_solo' => true,
    ]);
    GamePlayer::factory()->create([
        'game_id' => $game->id,
        'user_id' => $user->id,
        'slot' => 1,
        'faction' => FactionEnum::Arcanists->value,
    ]);
    // No CampaignGame::create() at all — this is the exact gap being fixed.
    expect(CampaignGame::where('base_game_id', $game->id)->exists())->toBeFalse();

    $this->actingAs($user)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_context.campaign.id', $campaign->id)
            ->where('campaign_context.crew_a.id', $crew->id)
            ->where('campaign_context.crew_a_card.effect.name', 'Solo Starter Effect')
            ->where('campaign_context.crew_b', null)
        );
});

it('Games/Show campaign_context handles a linked solo game (crew_b_id null) without crashing', function () {
    // Regression check: buildCampaignContext()'s "CampaignGame row exists"
    // branch had only ever seen duel games (crewA + crewB both real crews)
    // before CampaignGameController::playLive() started eagerly linking
    // solo games too — crew_b_id is null there, and the code unconditionally
    // called applyCrewCardSignatureFlags($wrap->crewB) and read
    // $wrap->crewB->only(...), both of which throw a TypeError on null.
    $user = cintUser();
    $campaign = Campaign::factory()->active()->create(['organizer_user_id' => $user->id, 'is_solo' => true]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $crew = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'faction' => FactionEnum::Arcanists->value]);
    $starter = \App\Models\Campaign\CampaignCrewCard::factory()->create(['name' => 'Linked Solo Starter']);
    $crew->update(['crew_card_effect_id' => $starter->id]);

    $game = Game::factory()->create([
        'format' => GameFormatEnum::Campaign->value,
        'status' => GameStatusEnum::MasterSelect->value,
        'creator_id' => $user->id,
        'is_solo' => true,
    ]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $user->id, 'slot' => 1, 'faction' => FactionEnum::Arcanists->value]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => null, 'slot' => 2, 'faction' => FactionEnum::Arcanists->value]);
    CampaignGame::factory()->create([
        'campaign_id' => $campaign->id,
        'crew_a_id' => $crew->id,
        'crew_b_id' => null,
        'base_game_id' => $game->id,
        'cr_b' => 0,
    ]);

    $this->actingAs($user)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_context.crew_a.id', $crew->id)
            ->where('campaign_context.crew_a_card.effect.name', 'Linked Solo Starter')
            ->where('campaign_context.crew_b', null)
            ->where('campaign_context.crew_b_card.effect', null)
            ->where('campaign_context.crew_b_card.borrowed', [])
        );
});

it('Games/Show resolves the correct crew for a solo live game when the user has two crews sharing a faction', function () {
    // The actual reported bug: a user with more than one CampaignCrew
    // sharing a faction got the WRONG one resolved by the old
    // user_id+faction guessing fallback. CampaignGameController::playLive()
    // fixes this by linking the CampaignGame row eagerly at game-creation
    // time, so buildCampaignContext() never needs to guess.
    $user = cintUser();

    // An OLDER, incomplete crew in a different campaign, same faction, no
    // starter effect set — this is exactly what the old fallback could
    // wrongly resolve to (an incomplete sibling crew).
    $staleCampaign = Campaign::factory()->active()->create(['organizer_user_id' => $user->id, 'is_solo' => true]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $staleCampaign->id, 'user_id' => $user->id]);
    CampaignCrew::factory()->create([
        'campaign_id' => $staleCampaign->id,
        'user_id' => $user->id,
        'faction' => FactionEnum::Arcanists->value,
        'crew_card_effect_id' => null,
    ]);

    // The REAL, fully set-up crew for the game actually being played.
    $campaign = Campaign::factory()->active()->create(['organizer_user_id' => $user->id, 'is_solo' => true, 'current_week' => 1]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $realCrew = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'faction' => FactionEnum::Arcanists->value]);
    $starter = \App\Models\Campaign\CampaignCrewCard::factory()->create(['name' => 'Specialized Tools']);
    $realCrew->update(['crew_card_effect_id' => $starter->id]);

    $this->actingAs($user)->post(route('campaigns.games.play', $campaign))->assertRedirect();
    $game = Game::query()->where('creator_id', $user->id)->latest('id')->firstOrFail();

    $this->actingAs($user)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_context.crew_a.id', $realCrew->id)
            ->where('campaign_context.crew_a_card.effect.name', 'Specialized Tools')
        );
});

it('Games/Show payload campaign_context is null for non-campaign games', function () {
    $user = cintUser();
    $game = Game::factory()->create([
        'format' => GameFormatEnum::Standard->value,
        'status' => GameStatusEnum::InProgress->value,
        'creator_id' => $user->id,
    ]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $user->id, 'slot' => 1]);

    $this->actingAs($user)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('campaign_context', null));
});

// ───── Arsenal-constraint enforcement at crew select ─────

// ───── /games/{uuid}/summary campaign recap ─────

it('games.summary exposes campaign_aftermath_recap to the owning crew\'s own player, with named injuries/advancements/equipment', function () {
    [$userA, , $campaign, $crewA, , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::Completed->value]);
    $campaignGame = CampaignGame::where('base_game_id', $game->id)->firstOrFail();

    $aftermath = CampaignAftermath::factory()->create([
        'campaign_game_id' => $campaignGame->id,
        'campaign_crew_id' => $crewA->id,
        'status' => 'locked',
        'story_entry' => 'We won, barely.',
    ]);

    $character = Character::factory()->create(['name' => 'Rank and File', 'title' => null]);
    $arsenalModel = CampaignArsenalModel::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'character_id' => $character->id,
    ]);
    $injury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Concussed']);
    \App\Models\Campaign\CampaignArsenalModelInjury::create([
        'campaign_arsenal_model_id' => $arsenalModel->id,
        'injury_upgrade_id' => $injury->id,
        'acquired_aftermath_id' => $aftermath->id,
    ]);

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Recap Trinket']);
    \App\Models\Campaign\CampaignEquipment::create([
        'campaign_crew_id' => $crewA->id,
        'equipment_upgrade_id' => $equipmentUpgrade->id,
        'source' => 'barter',
        'acquired_aftermath_id' => $aftermath->id,
    ]);

    $this->actingAs($userA)
        ->get(route('games.summary', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Games/Show')
            ->where('campaign_aftermath_recap.aftermath_id', $aftermath->id)
            ->where('campaign_aftermath_recap.crew_name', $crewA->name)
            ->where('campaign_aftermath_recap.story_entry', 'We won, barely.')
            ->where('campaign_aftermath_recap.injuries.0.model_name', 'Rank and File')
            ->where('campaign_aftermath_recap.injuries.0.injury_name', 'Concussed')
            ->where('campaign_aftermath_recap.equipment_purchased.0.name', 'Recap Trinket')
        );
});

it('games.summary campaign_aftermath_recap is null for the opponent (no aftermath logged for their crew)', function () {
    [$userA, $userB, , $crewA, , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::Completed->value]);
    $campaignGame = CampaignGame::where('base_game_id', $game->id)->firstOrFail();
    CampaignAftermath::factory()->create([
        'campaign_game_id' => $campaignGame->id,
        'campaign_crew_id' => $crewA->id,
        'status' => 'locked',
        'story_entry' => 'Only crew A logged this.',
    ]);

    $this->actingAs($userB)
        ->get(route('games.summary', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('campaign_aftermath_recap', null));
});

it('games.summary campaign_aftermath_recap is null for a non-campaign game', function () {
    $user = cintUser();
    $game = Game::factory()->create(['status' => GameStatusEnum::Completed->value, 'creator_id' => $user->id]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $user->id, 'slot' => 1]);

    $this->actingAs($user)
        ->get(route('games.summary', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('campaign_aftermath_recap', null));
});

it('submitCrew rejects characters not in the player crew arsenal', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    // Stock the arsenal with the allowed character + the master so the only
    // non-arsenal pick is the forbidden one. Otherwise faker's random master
    // name leaks into the error string and breaks the exact-match assertion.
    $allowed = Character::factory()->create(['cost' => 6]);
    $master = Character::factory()->create();
    CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $allowed->id]);
    CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $master->id]);

    // Build a crew including an outside character. title: null pins
    // display_name — CharacterObserver::creating() always recomputes it from
    // name+title, so a random Faker title here (~5% of factory calls) would
    // otherwise make the exact-match assertion below flaky.
    $forbidden = Character::factory()->create(['cost' => 7, 'name' => 'Disallowed Model', 'title' => null]);
    $build = CrewBuild::create([
        'user_id' => $userA->id,
        'master_id' => $master->id,
        'name' => 'Test',
        'faction' => FactionEnum::Arcanists->value,
        'crew_data' => [$allowed->id, $forbidden->id],
    ]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.crew', $game->uuid), [
            'crew_build_id' => $build->id,
            'slot' => 1,
        ])
        ->assertStatus(422)
        ->assertJsonFragment(['error' => 'Campaign games must hire from your arsenal — these are not in it: Disallowed Model']);
});

it('submitCrew accepts a crew composed entirely of arsenal characters', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $char = Character::factory()->create(['cost' => 6]);
    CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $char->id]);

    $master = Character::factory()->create();
    $build = CrewBuild::create([
        'user_id' => $userA->id,
        'master_id' => $master->id,
        'name' => 'Legit Crew',
        'faction' => FactionEnum::Arcanists->value,
        'crew_data' => [$char->id],
    ]);

    // Set up master select state expected by submitCrew.
    $this->actingAs($userA)
        ->postJson(route('games.setup.crew', $game->uuid), [
            'crew_build_id' => $build->id,
            'slot' => 1,
        ])
        ->assertOk();
});

it('submitCrew arsenal check is a no-op for non-campaign games', function () {
    $user = cintUser();
    $game = Game::factory()->create([
        'format' => GameFormatEnum::Standard->value,
        'status' => GameStatusEnum::CrewSelect->value,
        'creator_id' => $user->id,
    ]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $user->id, 'slot' => 1, 'faction' => FactionEnum::Guild->value]);

    $char = Character::factory()->create();
    $master = Character::factory()->create();
    $build = CrewBuild::create([
        'user_id' => $user->id,
        'master_id' => $master->id,
        'name' => 'Standard Crew',
        'faction' => FactionEnum::Guild->value,
        'crew_data' => [$char->id],
    ]);

    $this->actingAs($user)
        ->postJson(route('games.setup.crew', $game->uuid), [
            'crew_build_id' => $build->id,
            'slot' => 1,
        ])
        ->assertOk();
});

it('Master Select for a campaign game offers the player campaign leader', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup(); // format=Campaign, CrewSelect (a master-prop status)

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-001',
        'name' => 'Mortimer Vance',
        'display_name' => 'Mortimer Vance',
        'slug' => 'mortimer-vance',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('masters', [])
            ->where('campaign_leader_option.name', 'Mortimer Vance')
        );
});

it('campaign_arsenal exposes each model\'s nickname, injuries, and Lucky-Miss-granted abilities for the crew-select picker', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-arsenal1',
        'name' => 'Mortimer Vance',
        'display_name' => 'Mortimer Vance',
        'slug' => 'mortimer-vance-arsenal',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    // CharacterObserver::creating() derives display_name from `name` (+ title)
    // unconditionally on every create, ignoring any explicit display_name
    // override — so `name` (not display_name) is what must be set here, and
    // `title` must be pinned to null since the factory otherwise gives it a
    // random 5% chance of appending a title and breaking this assertion.
    $character = \App\Models\Character::factory()->create(['name' => 'Rusty Alyce', 'title' => null, 'faction' => FactionEnum::Arcanists->value]);
    $model = \App\Models\Campaign\CampaignArsenalModel::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'character_id' => $character->id,
        'label' => 'Old Bessie',
    ]);

    $injury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Lingering Wound 1']);
    $model->attachInjury($injury);

    $ability = \App\Models\Ability::factory()->create(['name' => 'Undying']);
    $luckyMiss = \App\Models\Campaign\LuckyMiss::factory()->create(['name' => 'Lucky Miss 8', 'ability_id' => $ability->id]);
    $model->applyLuckyMiss($luckyMiss->id);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_arsenal', function ($arsenal) {
                $row = collect($arsenal)->firstWhere('label', 'Old Bessie');

                return $row
                    && $row['name'] === 'Rusty Alyce'
                    && $row['injuries'][0]['name'] === 'Lingering Wound 1'
                    && $row['gained_abilities'][0]['name'] === 'Undying'
                    // Raw name is still in the payload (dedup against
                    // gained_abilities happens client-side, same as the
                    // Arsenal Sheet).
                    && $row['lucky_miss'] === ['Lucky Miss 8'];
            })
        );
});

it('campaign_arsenal includes card images and doesn\'t crash for a custom-character-hired unit', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $custom = \App\Models\CustomCharacter::create([
        'user_id' => $userA->id,
        'name' => 'Homebrew Ally',
        'display_name' => 'Homebrew Ally',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 6, 'defense' => 4, 'willpower' => 4, 'speed' => 5, 'base' => 30, 'cost' => 6,
        'front_image' => 'custom/front.png',
        'back_image' => 'custom/back.png',
        'card_image_generated_at' => now()->subMinute(),
    ]);
    $generatedAt = $custom->fresh()->card_image_generated_at;
    \App\Models\Campaign\CampaignArsenalModel::create([
        'campaign_crew_id' => $crewA->id,
        'custom_character_id' => $custom->id,
        'label' => 'Homebrew Hire',
    ]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_arsenal', function ($arsenal) use ($generatedAt) {
                $row = collect($arsenal)->firstWhere('label', 'Homebrew Hire');

                return $row
                    && $row['name'] === 'Homebrew Ally'
                    && $row['front_image'] === 'custom/front.png'
                    && $row['back_image'] === 'custom/back.png'
                    // Cache-bust signal for the two fields above — a real
                    // catalog miniature's art never sets this (see the
                    // sibling test below), only ever a Custom Character.
                    && $row['card_image_generated_at'] === $generatedAt->toJSON();
            })
        );
});

it('campaign_arsenal includes card images for an official-catalog-hired unit', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $character = \App\Models\Character::factory()->create(['name' => 'Rusty Alyce', 'title' => null, 'faction' => FactionEnum::Arcanists->value]);
    \App\Models\Miniature::factory()->create([
        'character_id' => $character->id,
        'version' => \App\Enums\SculptVersionEnum::FirstEdition->value,
        'front_image' => 'char/front.png',
        'back_image' => 'char/back.png',
    ]);
    \App\Models\Campaign\CampaignArsenalModel::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'character_id' => $character->id,
        'label' => 'Old Bessie',
    ]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_arsenal', function ($arsenal) {
                $row = collect($arsenal)->firstWhere('label', 'Old Bessie');

                return $row
                    && $row['front_image'] === 'char/front.png'
                    && $row['back_image'] === 'char/back.png'
                    // A real catalog miniature's art is static — no cache-bust needed.
                    && $row['card_image_generated_at'] === null;
            })
        );
});

it('exposes Leader/Totem injuries in the crew-select payload, not just hired models', function () {
    // Regression: buildCampaignArsenalProp only ever covered hired
    // CampaignArsenalModel rows — the Leader/Totem are CustomCharacter rows
    // and were structurally excluded, so their injuries never rendered as
    // badges during crew select despite them playing every game.
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $leader = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-injury1',
        'name' => 'Injured Leader',
        'display_name' => 'Injured Leader',
        'slug' => 'injured-leader-arsenal',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);
    $totem = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_totem' => true,
        'current' => true,
        'share_code' => 'ttm-injury1',
        'name' => 'Injured Totem',
        'display_name' => 'Injured Totem',
        'slug' => 'injured-totem-arsenal',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 4, 'defense' => 4, 'willpower' => 4, 'speed' => 5,
    ]);
    $injury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Concussed']);
    \Illuminate\Support\Facades\DB::table('campaign_arsenal_model_injuries')->insert([
        ['custom_character_id' => $leader->id, 'injury_upgrade_id' => $injury->id, 'created_at' => now(), 'updated_at' => now()],
        ['custom_character_id' => $totem->id, 'injury_upgrade_id' => $injury->id, 'created_at' => now(), 'updated_at' => now()],
    ]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('campaign_leader.name', 'Injured Leader')
            ->where('campaign_leader.injuries.0.name', 'Concussed')
            ->where('campaign_totem.name', 'Injured Totem')
            ->where('campaign_totem.injuries.0.name', 'Concussed')
        );
});

it('submitCampaignCrew copies the selected arsenal models into game_crew_members, not just leader/totem', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-002',
        'name' => 'Mortimer Vance',
        'display_name' => 'Mortimer Vance',
        'slug' => 'mortimer-vance-2',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();

    expect(\App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->pluck('display_name')->all())
        ->toContain($hired->display_name)
        ->and(\App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->where('hiring_category', 'leader')->exists())
        ->toBeTrue();
});

it('submitCampaignCrew copies a Card Creator homebrew-sourced arsenal row into game_crew_members', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-hire1',
        'name' => 'Mortimer Vance',
        'display_name' => 'Mortimer Vance',
        'slug' => 'mortimer-vance-custom-hire',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);
    $homebrew = CustomCharacter::create([
        'user_id' => $userA->id,
        'name' => 'Homebrew Ally', 'display_name' => 'Homebrew Ally',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 6, 'defense' => 4, 'willpower' => 4, 'speed' => 5, 'base' => 30, 'cost' => 6,
    ]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => null, 'custom_character_id' => $homebrew->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $member = \App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)
        ->where('custom_character_id', $homebrew->id)->first();

    expect($member)->not->toBeNull()
        ->and($member->display_name)->toBe('Homebrew Ally')
        ->and($member->character_id)->toBeNull()
        ->and($member->cost)->toBe(6)
        ->and((bool) $member->is_custom)->toBeTrue();
});

it('submitCampaignCrew uses the arsenal row\'s campaign nickname as the tracked crew member\'s display name', function () {
    // Regression: createCrewMember() previously always fell back to the
    // miniature/catalog display name, ignoring the label the player gave
    // this specific hire at Starting Arsenal / Weekly Hire time.
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-003',
        'name' => 'Mortimer Vance',
        'display_name' => 'Mortimer Vance',
        'slug' => 'mortimer-vance-3',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value, 'display_name' => 'Zombie']);
    $arsenalModel = CampaignArsenalModel::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'character_id' => $hired->id,
        'label' => 'Zombie A',
    ]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();

    expect(\App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->pluck('display_name')->all())
        ->toContain('Zombie A')
        ->not->toContain('Zombie');
});

it('submitCampaignCrew hires exactly the selected arsenal row when the crew owns several copies of the same model', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-006',
        'name' => 'Mortimer Vance',
        'display_name' => 'Mortimer Vance',
        'slug' => 'mortimer-vance-6',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    // Three separate owned copies of the same catalog model — each its own
    // CampaignArsenalModel row (no count column; that's how ownership of
    // multiples is represented). Only one gets injured.
    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $copy1 = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);
    $copy2 = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);
    CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $injury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Broken Arm']);
    \App\Models\Campaign\CampaignArsenalModelInjury::create([
        'campaign_arsenal_model_id' => $copy2->id,
        'injury_upgrade_id' => $injury->id,
    ]);

    // Hire only copy1 — not "every copy of Guild Guard the crew owns".
    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$copy1->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $hiredMembers = \App\Models\GameCrewMember::where('game_id', $game->id)
        ->where('game_player_id', $player->id)
        ->where('display_name', $hired->display_name)
        ->get();

    // Exactly one hire, not three.
    expect($hiredMembers)->toHaveCount(1);
    // And it's copy1's injuries that carried over, not copy2's or copy3's.
    expect(collect($hiredMembers->first()->attached_upgrades)->pluck('name')->all())->toBe([]);
});

it('Games/Show exposes the Campaign Leader\'s actions/abilities via custom_character, since it has no card art', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-004',
        'name' => 'Card-less Leader',
        'display_name' => 'Card-less Leader',
        'slug' => 'card-less-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
        'actions' => [['name' => 'Immolate', 'type' => 'attack']],
        'abilities' => [['name' => 'Cast to Cinders']],
    ]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), ['arsenal_model_ids' => []])
        ->assertOk();

    $game->update(['status' => GameStatusEnum::InProgress->value]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where(
                'game.players.0.crew_members',
                fn ($members) => collect($members)->firstWhere('hiring_category', 'leader')['custom_character']['actions'][0]['name'] === 'Immolate'
                    && collect($members)->firstWhere('hiring_category', 'leader')['custom_character']['abilities'][0]['name'] === 'Cast to Cinders',
            ));
});

it('Games/Show exposes the Leader\'s card_image_generated_at, the cache-bust signal for its generated card art', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $leader = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-005',
        'name' => 'Carded Leader',
        'display_name' => 'Carded Leader',
        'slug' => 'carded-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
        'front_image' => 'custom-characters/1/front.png',
        'back_image' => 'custom-characters/1/back.png',
        'card_image_generated_at' => now()->subMinute(),
    ]);
    $generatedAt = $leader->fresh()->card_image_generated_at;
    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), ['arsenal_model_ids' => []])->assertOk();
    $game->update(['status' => GameStatusEnum::InProgress->value]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where(
            'game.players.0.crew_members',
            fn ($members) => collect($members)->firstWhere('hiring_category', 'leader')['custom_character']['card_image_generated_at']
                === $generatedAt->toJSON(),
        ));
});

it('submitCampaignCrew carries injuries from a previous aftermath onto the leader and hired models', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $leader = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-003',
        'name' => 'Injured Leader',
        'display_name' => 'Injured Leader',
        'slug' => 'injured-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);
    $leaderInjury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Leadfooted']);
    \App\Models\Campaign\CampaignArsenalModelInjury::create([
        'custom_character_id' => $leader->id,
        'injury_upgrade_id' => $leaderInjury->id,
    ]);

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);
    $modelInjury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Severe Amputation']);
    \App\Models\Campaign\CampaignArsenalModelInjury::create([
        'campaign_arsenal_model_id' => $arsenalModel->id,
        'injury_upgrade_id' => $modelInjury->id,
    ]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $members = \App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->get();

    $leaderMember = $members->firstWhere('hiring_category', 'leader');
    $hiredMember = $members->firstWhere('display_name', $hired->display_name);

    expect(collect($leaderMember->attached_upgrades)->pluck('name')->all())->toBe(['Leadfooted'])
        ->and(collect($hiredMember->attached_upgrades)->pluck('name')->all())->toBe(['Severe Amputation']);
});

it('submitCampaignCrew carries an injury\'s granted actions/abilities into attached_upgrades, not just the description', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $injuryUpgrade = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Rattled Nerves']);
    $action = \App\Models\Action::factory()->create(['name' => 'Flinch']);
    $ability = \App\Models\Ability::factory()->create(['name' => 'Shaky Hands']);
    $injuryUpgrade->actions()->attach($action->id, ['is_signature_action' => false]);
    $injuryUpgrade->abilities()->attach($ability->id);
    \App\Models\Campaign\CampaignArsenalModelInjury::create([
        'campaign_arsenal_model_id' => $arsenalModel->id,
        'injury_upgrade_id' => $injuryUpgrade->id,
    ]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $hiredMember = \App\Models\GameCrewMember::where('game_id', $game->id)
        ->where('game_player_id', $player->id)
        ->firstWhere('display_name', $hired->display_name);

    $injury = collect($hiredMember->attached_upgrades)->firstWhere('name', 'Rattled Nerves');
    expect(collect($injury['actions'])->pluck('name')->all())->toBe(['Flinch']);
    expect(collect($injury['abilities'])->pluck('name')->all())->toBe(['Shaky Hands']);
});

it('submitCampaignCrew assigns owned equipment to the Leader or a specific hire (pg 19)', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-test-005',
        'name' => 'Equipped Leader',
        'display_name' => 'Equipped Leader',
        'slug' => 'equipped-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Owned Trinket']);
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => (string) $arsenalModel->id],
            ],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $members = \App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->get();
    $hiredMember = $members->firstWhere('display_name', $hired->display_name);
    $leaderMember = $members->firstWhere('hiring_category', 'leader');

    expect(collect($hiredMember->attached_upgrades)->pluck('name')->all())->toBe(['Owned Trinket']);
    expect($leaderMember->attached_upgrades)->toBeEmpty();
});

it('submitCampaignCrew copies base + Campaign-gained characteristics onto the leader and hired models', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $leader = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-char-001',
        'name' => 'Characterful Leader',
        'display_name' => 'Characterful Leader',
        'slug' => 'characterful-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
        'characteristics' => ['Living', 'Unique'],
    ]);

    $living = \App\Models\Characteristic::factory()->create(['name' => 'Living']);
    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $hired->characteristics()->attach($living);
    $arsenalModel = CampaignArsenalModel::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'character_id' => $hired->id,
        'gained_characteristics' => ['Undead'],
    ]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $members = \App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->get();
    $hiredMember = $members->firstWhere('display_name', $hired->display_name);
    $leaderMember = $members->firstWhere('hiring_category', 'leader');

    expect($leaderMember->characteristics)->toBe(['Living', 'Unique'])
        ->and($hiredMember->characteristics)->toBe(['Living', 'Undead']);
});

it('submitCampaignCrew carries equipment actions/abilities into attached_upgrades, not just description', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Rules-Text Trinket']);
    $action = \App\Models\Action::factory()->create(['name' => 'Zap']);
    $ability = \App\Models\Ability::factory()->create(['name' => 'Static Charge']);
    $equipmentUpgrade->actions()->attach($action->id, ['is_signature_action' => false]);
    $equipmentUpgrade->abilities()->attach($ability->id);
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => (string) $arsenalModel->id],
            ],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $hiredMember = \App\Models\GameCrewMember::where('game_id', $game->id)
        ->where('game_player_id', $player->id)
        ->firstWhere('display_name', $hired->display_name);

    $trinket = collect($hiredMember->attached_upgrades)->firstWhere('name', 'Rules-Text Trinket');
    expect(collect($trinket['actions'])->pluck('name')->all())->toBe(['Zap']);
    expect(collect($trinket['abilities'])->pluck('name')->all())->toBe(['Static Charge']);
});

it('submitCampaignCrew merges a Trigger-type Attack Mod advancement into the equipment action\'s own triggers, not just the base catalog', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $leader = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'name' => 'Eq Leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6, 'base' => 30,
    ]);

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Advanced Trinket']);
    $action = \App\Models\Action::factory()->create(['name' => 'Granted Slash', 'type' => 'attack']);
    $equipmentUpgrade->actions()->attach($action->id, ['is_signature_action' => false]);
    $equipment = \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $realTrigger = \App\Models\Trigger::factory()->create(['name' => 'Vicious Cut', 'description' => 'Push the target 3".']);
    $advancementRow = \App\Models\Campaign\AdvancementAttackMod::factory()->create(['trigger_id' => $realTrigger->id, 'flip_value' => 5]);
    \App\Models\Campaign\CampaignLeaderAdvancement::create([
        'custom_character_id' => $leader->id,
        'source_table' => \App\Enums\Campaign\AdvancementTableEnum::AttackMod->value,
        'advancement_catalog_id' => $advancementRow->id,
        'from_equipment_id' => $equipment->id,
        'applied_to_action_id' => $action->id,
        'applied_to_action_index' => -1,
        'position_in_xp_track' => 0,
        'acquired_at' => now(),
    ]);

    // Assigned to the Leader, not the hired model — this equipment now has
    // an advancement tied to it (pg 31), so it can only go to Leader/Totem.
    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => 'leader'],
            ],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $leaderMember = \App\Models\GameCrewMember::where('game_id', $game->id)
        ->where('game_player_id', $player->id)
        ->where('hiring_category', 'leader')
        ->first();

    $trinket = collect($leaderMember->attached_upgrades)->firstWhere('name', 'Advanced Trinket');
    $grantedAction = collect($trinket['actions'])->firstWhere('name', 'Granted Slash');
    expect(collect($grantedAction['triggers'])->pluck('name')->all())->toContain('Vicious Cut');
    expect(collect($grantedAction['triggers'])->firstWhere('name', 'Vicious Cut')['description'])->toBe('Push the target 3".');
});

it('submitCampaignCrew rejects an equipment_assignments target outside the Leader/hired set', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create();
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);
    $notHired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => (string) $notHired->id],
            ],
        ])
        ->assertStatus(422);

    expect(\App\Models\GameCrewMember::where('game_id', $game->id)->exists())->toBeFalse();
});

it('submitCampaignCrew rejects assigning advancement-tied equipment to a hired model, but allows the Leader (pg 31)', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $leader = CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'name' => 'Advanced Eq Leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6, 'base' => 30,
    ]);

    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Locked Trinket']);
    $action = \App\Models\Action::factory()->create(['name' => 'Granted Slash', 'type' => 'attack']);
    $equipmentUpgrade->actions()->attach($action->id, ['is_signature_action' => false]);
    $equipment = \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $advancementRow = \App\Models\Campaign\AdvancementAttackMod::factory()->create(['flip_value' => 5]);
    \App\Models\Campaign\CampaignLeaderAdvancement::create([
        'custom_character_id' => $leader->id,
        'source_table' => \App\Enums\Campaign\AdvancementTableEnum::AttackMod->value,
        'advancement_catalog_id' => $advancementRow->id,
        'from_equipment_id' => $equipment->id,
        'applied_to_action_id' => $action->id,
        'applied_to_action_index' => -1,
        'position_in_xp_track' => 0,
        'acquired_at' => now(),
    ]);

    // Rejected: assigning to the hired model instead of the Leader.
    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => (string) $arsenalModel->id],
            ],
        ])
        ->assertStatus(422);
    expect(\App\Models\GameCrewMember::where('game_id', $game->id)->exists())->toBeFalse();

    // Allowed: assigning to the Leader.
    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModel->id],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => 'leader'],
            ],
        ])
        ->assertOk();
});

it('submitCampaignCrew assigns owned equipment to a Tier-3 Totem', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_totem' => true,
        'current' => true,
        'share_code' => 'totem-t1',
        'name' => 'Test Totem',
        'display_name' => 'Test Totem',
        'slug' => 'test-totem',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 6, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Totem Trinket']);
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => 'totem'],
            ],
        ])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $totemMember = \App\Models\GameCrewMember::where('game_id', $game->id)
        ->where('game_player_id', $player->id)
        ->where('hiring_category', 'totem')
        ->first();

    expect($totemMember)->not->toBeNull();
    expect(collect($totemMember->attached_upgrades)->pluck('name')->all())->toBe(['Totem Trinket']);
});

it('submitCampaignCrew rejects a totem equipment assignment when the crew has no Totem yet', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create();
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => 'totem'],
            ],
        ])
        ->assertStatus(422);

    expect(\App\Models\GameCrewMember::where('game_id', $game->id)->exists())->toBeFalse();
});

it('submitCampaignCrew rejects assigning more copies of an equipment than the crew owns', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    $hiredA = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $hiredB = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $arsenalModelA = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hiredA->id]);
    $arsenalModelB = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hiredB->id]);

    // Only one copy owned.
    $equipmentUpgrade = \App\Models\Upgrade::factory()->campaignEquipment()->create();
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $equipmentUpgrade->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => [$arsenalModelA->id, $arsenalModelB->id],
            'equipment_assignments' => [
                ['equipment_id' => $equipmentUpgrade->id, 'target' => (string) $arsenalModelA->id],
                ['equipment_id' => $equipmentUpgrade->id, 'target' => (string) $arsenalModelB->id],
            ],
        ])
        ->assertStatus(422);

    expect(\App\Models\GameCrewMember::where('game_id', $game->id)->exists())->toBeFalse();
});

it('solo Campaign setup auto-fills a generic opponent — no opponent faction/master picker required', function () {
    $user = cintUser();
    $campaign = \App\Models\Campaign\Campaign::factory()->active()->create(['organizer_user_id' => $user->id]);
    \App\Models\Campaign\CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $crew = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'faction' => FactionEnum::Arcanists->value]);
    CustomCharacter::create([
        'user_id' => $user->id,
        'campaign_crew_id' => $crew->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-solo-001',
        'name' => 'Solo Leader',
        'display_name' => 'Solo Leader',
        'slug' => 'solo-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    $this->actingAs($user)
        ->postJson(route('games.store'), [
            'season' => \App\Enums\PoolSeasonEnum::cases()[0]->value,
            'encounter_size' => 50,
            'format' => GameFormatEnum::Campaign->value,
            'is_solo' => true,
        ])
        ->assertRedirect();

    $game = Game::where('format', GameFormatEnum::Campaign->value)->where('creator_id', $user->id)->firstOrFail();
    expect($game->status)->toBe(GameStatusEnum::FactionSelect);

    // Player 1 submits faction alone — no opponent faction submission needed.
    $this->actingAs($user)
        ->postJson(route('games.setup.faction', $game->uuid), ['faction' => FactionEnum::Arcanists->value, 'slot' => 1])
        ->assertOk()
        ->assertJson(['both_done' => true]);

    $game->refresh();
    expect($game->status)->toBe(GameStatusEnum::MasterSelect);
    $opponent = $game->players()->where('slot', 2)->first();
    expect($opponent->faction)->not->toBeNull();

    // Player 1 submits master alone — opponent auto-fills to a generic placeholder.
    $this->actingAs($user)
        ->postJson(route('games.setup.master', $game->uuid), ['master_name' => 'Solo Leader', 'slot' => 1])
        ->assertOk()
        ->assertJson(['both_done' => true]);

    $game->refresh();
    expect($game->status)->toBe(GameStatusEnum::CrewSelect);
    $opponent->refresh();
    expect($opponent->master_name)->toBe('Opponent Campaign Leader');

    // Player 1 confirms their campaign crew alone — opponent auto-skips too,
    // advancing straight to Scheme Select with no further interaction needed.
    $this->actingAs($user)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), ['arsenal_model_ids' => []])
        ->assertOk()
        ->assertJson(['both_done' => true]);

    $game->refresh();
    expect($game->status)->toBe(GameStatusEnum::SchemeSelect);
    $opponent->refresh();
    expect($opponent->crew_skipped)->toBeTrue();
});

it('character_upgrades at InProgress offers the full campaign Equipment catalog, not just what\'s owned', function () {
    // QA: attaching equipment mid-game should work like the standard
    // tracker's self-reported "attach anything" freedom, not be limited to
    // gear the crew has already earned (that restriction is still correct
    // for pre-game setup — see buildCampaignEquipmentProp()/CrewSelect).
    [$userA, , , $crewA, , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::InProgress->value]);

    $owned = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Owned Trinket', 'plentiful' => 2]);
    \App\Models\Campaign\CampaignEquipment::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'equipment_upgrade_id' => $owned->id,
    ]);
    // Unowned equipment from the catalog now DOES appear — that's the fix.
    $unowned = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Unowned Trinket']);
    // The Red Joker "Those Who Thirst" entry is a special reflip-table
    // result, not a normal selectable pickup — excluded either way.
    \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Those Who Thirst', 'campaign_is_red_joker_entry' => true]);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('character_upgrades', function ($upgrades) use ($owned) {
                $names = collect($upgrades)->pluck('name');
                $ownedRow = collect($upgrades)->firstWhere('id', $owned->id);

                return $names->contains('Owned Trinket')
                    && $names->contains('Unowned Trinket')
                    && ! $names->contains('Those Who Thirst')
                    && $ownedRow['plentiful'] === 2;
            })
        );
});

it('character_upgrades at InProgress carries the equipment\'s granted actions/abilities in full, not just the description', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::InProgress->value]);

    $owned = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Owned Trinket']);
    \App\Models\Campaign\CampaignEquipment::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'equipment_upgrade_id' => $owned->id,
    ]);
    $action = \App\Models\Action::factory()->create(['name' => 'Granted Slash', 'type' => 'attack', 'stat' => 5]);
    $owned->actions()->attach($action->id, ['is_signature_action' => true]);
    $ability = \App\Models\Ability::factory()->create(['name' => 'Granted Ward']);
    $owned->abilities()->attach($ability->id);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('character_upgrades.0.actions.0.name', 'Granted Slash')
            ->where('character_upgrades.0.actions.0.is_signature', true)
            ->where('character_upgrades.0.abilities.0.name', 'Granted Ward')
        );
});

it('character_injuries at InProgress offers the full Injury catalog (pg 34-36), unlike equipment it\'s not scoped to owned copies', function () {
    [$userA, , , , , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::InProgress->value]);

    $injury = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Lingering Wound 1']);
    // A generic Equipment upgrade must not leak into the injury picker.
    \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Not An Injury']);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('character_injuries', [[
                'id' => $injury->id,
                'name' => 'Lingering Wound 1',
                'front_image' => $injury->front_image,
                'back_image' => $injury->back_image,
                'plentiful' => null,
                'description' => $injury->description,
                'actions' => [],
                'abilities' => [],
            ]])
        );
});

it('character_injuries is empty for a non-Campaign game', function () {
    $userA = cintUser();
    $game = Game::factory()->create([
        'format' => GameFormatEnum::Standard,
        'status' => GameStatusEnum::InProgress,
        'creator_id' => $userA->id,
    ]);
    GamePlayer::factory()->create(['game_id' => $game->id, 'user_id' => $userA->id, 'slot' => 1]);
    \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Lingering Wound 1']);

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('character_injuries', []));
});

it('Campaigns/Show exposes active_multiplayer_games for an in-progress game, campaign-wide (not just to its own two players)', function () {
    [$userA, $userB, $campaign, , , $game] = campaignGameSetup();
    $bystander = cintUser();
    CampaignPlayer::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $bystander->id]);

    $this->actingAs($bystander)
        ->get(route('campaigns.show', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('active_multiplayer_games.0.game_uuid', $game->uuid)
            ->where('active_multiplayer_games.0.status', 'crew_select')
            ->where('active_multiplayer_games.0.week_number', 2)
            ->where('active_multiplayer_games.0.crew_a_name', $userA->name)
            ->where('active_multiplayer_games.0.crew_b_name', $userB->name)
        );

    // Once the game is completed, it drops off the active list.
    $game->update(['status' => GameStatusEnum::Completed->value]);

    $this->actingAs($userA)
        ->get(route('campaigns.show', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('active_multiplayer_games', []));
});

it('Campaigns/Show never exposes active_multiplayer_games for a solo campaign', function () {
    $user = cintUser();
    $campaign = Campaign::factory()->create(['organizer_user_id' => $user->id, 'is_solo' => true, 'status' => \App\Enums\Campaign\CampaignStatusEnum::Active]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);

    $this->actingAs($user)
        ->get(route('campaigns.show', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('active_multiplayer_games', []));
});

// ───── Finishing a live multiplayer game reaches Aftermath ─────
// Previously nothing synced a finished tracked game's score back onto its
// CampaignGame row, and nothing in the tracker linked to
// campaigns.aftermaths.start at all — a finished multiplayer Campaign game
// was a dead end with no way to reach Aftermath.

it('finalizing a multiplayer Campaign game syncs VP + winner onto the linked CampaignGame row', function () {
    [$userA, $userB, , $crewA, , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::InProgress->value]);
    GamePlayer::where('game_id', $game->id)->where('user_id', $userA->id)->update(['total_points' => 8]);
    GamePlayer::where('game_id', $game->id)->where('user_id', $userB->id)->update(['total_points' => 5]);

    $this->actingAs($userA)->postJson(route('games.play.complete', $game->uuid))->assertOk();
    $this->actingAs($userB)->postJson(route('games.play.complete', $game->uuid))->assertOk();

    $campaignGame = CampaignGame::where('base_game_id', $game->id)->firstOrFail();
    expect($campaignGame->vp_a)->toBe(8)
        ->and($campaignGame->vp_b)->toBe(5)
        ->and($campaignGame->winner_crew_id)->toBe($crewA->id)
        ->and($campaignGame->status)->toBe('aftermath');
});

it('records a tie (no winner_crew_id) when both players finish with equal VP', function () {
    [$userA, $userB, , , , $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::InProgress->value]);
    GamePlayer::where('game_id', $game->id)->where('user_id', $userA->id)->update(['total_points' => 6]);
    GamePlayer::where('game_id', $game->id)->where('user_id', $userB->id)->update(['total_points' => 6]);

    $this->actingAs($userA)->postJson(route('games.play.complete', $game->uuid))->assertOk();
    $this->actingAs($userB)->postJson(route('games.play.complete', $game->uuid))->assertOk();

    $campaignGame = CampaignGame::where('base_game_id', $game->id)->firstOrFail();
    expect($campaignGame->winner_crew_id)->toBeNull();
});

it('lets each player reach their own Aftermath from a finished multiplayer Campaign game, prefilled from the synced score', function () {
    [$userA, $userB, , $crewA, $crewB, $game] = campaignGameSetup();
    $game->update(['status' => GameStatusEnum::InProgress->value]);
    GamePlayer::where('game_id', $game->id)->where('user_id', $userA->id)->update(['total_points' => 8]);
    GamePlayer::where('game_id', $game->id)->where('user_id', $userB->id)->update(['total_points' => 5]);
    $this->actingAs($userA)->postJson(route('games.play.complete', $game->uuid))->assertOk();
    $this->actingAs($userB)->postJson(route('games.play.complete', $game->uuid))->assertOk();

    $campaignGame = CampaignGame::where('base_game_id', $game->id)->firstOrFail();

    $this->actingAs($userA)->post(route('campaigns.aftermaths.start', $campaignGame))->assertRedirect();
    $aftermathA = CampaignAftermath::where('campaign_game_id', $campaignGame->id)->where('campaign_crew_id', $crewA->id)->firstOrFail();
    expect($aftermathA->status)->toBe('open');

    $this->actingAs($userB)->post(route('campaigns.aftermaths.start', $campaignGame))->assertRedirect();
    $aftermathB = CampaignAftermath::where('campaign_game_id', $campaignGame->id)->where('campaign_crew_id', $crewB->id)->firstOrFail();
    expect($aftermathB->status)->toBe('open');

    $this->actingAs($userA)
        ->get(route('campaigns.aftermaths.show', $aftermathA))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('prefill.vp_self', 8)
            ->where('prefill.vp_opponent', 5)
            ->where('prefill.won', true)
        );
});

it('exposes campaign_context.id on the tracker so the client can reach campaigns.aftermaths.start', function () {
    [$userA, , , , , $game] = campaignGameSetup();

    $campaignGame = CampaignGame::where('base_game_id', $game->id)->firstOrFail();

    $this->actingAs($userA)
        ->get(route('games.show', $game->uuid))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->where('campaign_context.id', $campaignGame->id));
});

function equipmentRulesFixture(): array
{
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id,
        'campaign_crew_id' => $crewA->id,
        'is_campaign_leader' => true,
        'current' => true,
        'share_code' => 'ldr-rules1',
        'name' => 'Rules Leader',
        'display_name' => 'Rules Leader',
        'slug' => 'rules-leader',
        'faction' => FactionEnum::Arcanists->value,
        'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);

    return [$userA, $crewA, $game];
}

it('submitCampaignCrew keeps leader-only equipment on the Leader (pg 23)', function () {
    [$userA, $crewA, $game] = equipmentRulesFixture();
    $hired = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);
    $vow = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Vengeful Vow', 'campaign_leader_only' => true]);
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $vow->id]);

    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), [
        'arsenal_model_ids' => [$model->id],
        'equipment_assignments' => [['equipment_id' => $vow->id, 'target' => (string) $model->id]],
    ])->assertStatus(422)->assertJsonPath('error', 'Vengeful Vow may only be attached to your Leader.');

    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), [
        'arsenal_model_ids' => [$model->id],
        'equipment_assignments' => [['equipment_id' => $vow->id, 'target' => 'leader']],
    ])->assertOk();
});

it('submitCampaignCrew keeps non-unique-only equipment off unique models and the Leader (pg 23)', function () {
    [$userA, $crewA, $game] = equipmentRulesFixture();
    $unique = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $unique->characteristics()->attach(\App\Models\Characteristic::factory()->create(['name' => 'Unique']));
    $plain = Character::factory()->create(['cost' => 5, 'faction' => FactionEnum::Arcanists->value]);
    $uniqueModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $unique->id]);
    $plainModel = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $plain->id]);
    $pod = \App\Models\Upgrade::factory()->campaignEquipment()->create(['name' => 'Strange Seed Pod', 'campaign_non_unique_only' => true]);
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $pod->id]);
    $ids = [$uniqueModel->id, $plainModel->id];

    foreach ([(string) $uniqueModel->id, 'leader'] as $badTarget) {
        $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), [
            'arsenal_model_ids' => $ids,
            'equipment_assignments' => [['equipment_id' => $pod->id, 'target' => $badTarget]],
        ])->assertStatus(422);
    }

    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), [
        'arsenal_model_ids' => $ids,
        'equipment_assignments' => [['equipment_id' => $pod->id, 'target' => (string) $plainModel->id]],
    ])->assertOk();
});

it('submitCampaignCrew requires Omen\'s Mark to be attached every game (pg 30)', function () {
    [$userA, $crewA, $game] = equipmentRulesFixture();
    $omen = \App\Models\Upgrade::factory()->campaignEquipmentTtw()->create(['name' => 'Omen\'s Mark', 'campaign_is_omens_mark' => true, 'campaign_cc' => 0]);
    \App\Models\Campaign\CampaignEquipment::factory()->create(['campaign_crew_id' => $crewA->id, 'equipment_upgrade_id' => $omen->id]);

    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), ['arsenal_model_ids' => []])
        ->assertStatus(422)->assertJsonPath('error', 'Omen\'s Mark is mandatory — attach it to a model this game (pg 30).');

    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), [
        'arsenal_model_ids' => [],
        'equipment_assignments' => [['equipment_id' => $omen->id, 'target' => 'leader']],
    ])->assertOk();
});

it('a Corrupted Pawns item travels with its model and is annihilated with it (pg 146)', function () {
    [$userA, $crewA, $game] = equipmentRulesFixture();
    $hired = Character::factory()->create(['cost' => 5, 'faction' => FactionEnum::Arcanists->value]);
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $hired->id]);
    $ttw = \App\Models\Upgrade::factory()->campaignEquipmentTtw()->create(['name' => 'Medusa']);
    $item = \App\Models\Campaign\CampaignEquipment::factory()->create([
        'campaign_crew_id' => $crewA->id,
        'equipment_upgrade_id' => $ttw->id,
        'source' => 'starting_corrupted_pawns',
        'bound_arsenal_model_id' => $model->id,
    ]);

    $this->actingAs($userA)->postJson(route('games.setup.campaign-crew', $game->uuid), ['arsenal_model_ids' => [$model->id]])->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $member = \App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->firstWhere('display_name', $hired->display_name);
    expect(collect($member->attached_upgrades)->pluck('name')->all())->toBe(['Medusa']);

    $model->update(['annihilated_at' => now()]);
    expect($item->fresh()->annihilated_at)->not->toBeNull();

    $model->update(['annihilated_at' => null]);
    expect($item->fresh()->annihilated_at)->toBeNull();
});

it('submitCampaignCrew adds 1 to the cost of a model holding an injury flagged as adding soulstone cost', function () {
    [$userA, , , $crewA, , $game] = campaignGameSetup();

    CustomCharacter::create([
        'user_id' => $userA->id, 'campaign_crew_id' => $crewA->id, 'is_campaign_leader' => true, 'current' => true,
        'share_code' => 'ldr-cost-01', 'name' => 'Mortimer Vance', 'display_name' => 'Mortimer Vance', 'slug' => 'mortimer-vance-cost',
        'faction' => FactionEnum::Arcanists->value, 'health' => 14, 'defense' => 5, 'willpower' => 5, 'speed' => 6,
    ]);
    $stubborn = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $plain = Character::factory()->create(['cost' => 6, 'faction' => FactionEnum::Arcanists->value]);
    $withInjury = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $stubborn->id]);
    $without = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crewA->id, 'character_id' => $plain->id]);

    // One injury is flagged (and not called Headstrong); a Headstrong-named row without the flag adds nothing.
    $flagged = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Stubborn', 'campaign_adds_soulstone_cost' => true]);
    $named = \App\Models\Upgrade::factory()->campaignInjury()->create(['name' => 'Headstrong']);
    \App\Models\Campaign\CampaignArsenalModelInjury::create(['campaign_arsenal_model_id' => $withInjury->id, 'injury_upgrade_id' => $flagged->id]);
    \App\Models\Campaign\CampaignArsenalModelInjury::create(['campaign_arsenal_model_id' => $without->id, 'injury_upgrade_id' => $named->id]);

    $this->actingAs($userA)
        ->postJson(route('games.setup.campaign-crew', $game->uuid), ['arsenal_model_ids' => [$withInjury->id, $without->id]])
        ->assertOk();

    $player = $game->players()->where('user_id', $userA->id)->first();
    $costs = \App\Models\GameCrewMember::where('game_id', $game->id)->where('game_player_id', $player->id)->whereIn('character_id', [$stubborn->id, $plain->id])->pluck('cost', 'character_id');

    // Neither shares a keyword with the leader, so both carry the out-of-keyword +1 (6 + 1); the flagged injury adds one more.
    expect($costs[$plain->id])->toBe(7)->and($costs[$stubborn->id])->toBe(8);
});
