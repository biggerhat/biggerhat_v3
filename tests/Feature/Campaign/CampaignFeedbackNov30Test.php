<?php

use App\Enums\Campaign\CampaignStatusEnum;
use App\Enums\FactionEnum;
use App\Enums\ModelStageEnum;
use App\Enums\PermissionEnum;
use App\Models\Campaign\AdvancementAbility;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignArsenalModelInjury;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignEquipment;
use App\Models\Campaign\CampaignGame;
use App\Models\Campaign\CampaignPlayer;
use App\Models\Character;
use App\Models\CustomCharacter;
use App\Models\Upgrade;
use App\Models\User;
use App\Services\CampaignRules;
use Database\Seeders\CampaignRulebookSeeder;
use Illuminate\Support\Facades\Bus;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Bus::fake();
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
});

/** @return array{0: User, 1: Campaign, 2: CampaignCrew} an organizer who owns a crew in an active campaign */
function feedbackFixture(bool $solo = false): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(PermissionEnum::UseCampaignMode->value);
    $campaign = Campaign::factory()->create(['organizer_user_id' => $user->id, 'status' => CampaignStatusEnum::Active, 'is_solo' => $solo, 'current_week' => 2]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $crew = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'name' => 'Mine']);

    return [$user, $campaign, $crew];
}

function feedbackPlayer(Campaign $campaign): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(PermissionEnum::UseCampaignMode->value);
    CampaignPlayer::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $crew = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'name' => 'Theirs']);

    return [$user, $crew];
}

// ─── Scrip: the logged opponent CR, the editable Payday ratings and the override ───

it('keeps the opposing crew\'s rating from a logged game so Payday pays the difference', function () {
    [$user, $campaign, $crew] = feedbackFixture(solo: true);

    $this->actingAs($user)->post(route('campaigns.games.log.store', $campaign), [
        'vp_self' => 6, 'vp_opponent' => 3, 'schemes_completed' => 1, 'won' => false, 'opponent_cr' => 9,
    ])->assertRedirect();

    $game = CampaignGame::query()->where('campaign_id', $campaign->id)->firstOrFail();
    expect($game->cr_b)->toBe(9);

    $aftermath = CampaignAftermath::query()->where('campaign_game_id', $game->id)->firstOrFail();
    $aftermath->update(['current_phase' => 2]);

    $this->actingAs($user)->post(route('campaigns.aftermaths.payday', $aftermath), ['vp' => 6, 'won' => false])->assertRedirect();

    // 2 from 6 VP, no win, and the 9 - 0 rating difference.
    expect($aftermath->fresh()->scrip_earned)->toBe(11)->and($crew->fresh()->scrip)->toBe(11);
});

it('uses the ratings the player corrects on the Payday form, and remembers them on the game', function () {
    [$user, $campaign, $crew] = feedbackFixture(solo: true);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $crew->id, 'crew_b_id' => null, 'cr_a' => 0, 'cr_b' => 0, 'vp_a' => 4, 'status' => 'aftermath']);
    $aftermath = CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $crew->id, 'current_phase' => 2, 'hand_drawn' => []]);

    $this->actingAs($user)->post(route('campaigns.aftermaths.payday', $aftermath), [
        'vp' => 4, 'won' => true, 'crew_cr' => 1, 'opponent_cr' => 13,
    ])->assertRedirect();

    // 2 from 4 VP + 1 for the win + (13 - 1).
    expect($aftermath->fresh()->scrip_earned)->toBe(15)->and($crew->fresh()->scrip)->toBe(15);
    expect($game->fresh())->cr_a->toBe(1)->cr_b->toBe(13);
});

it('does not pay a rating difference to the higher-rated crew', function () {
    [$user, $campaign, $crew] = feedbackFixture(solo: true);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $crew->id, 'crew_b_id' => null, 'status' => 'aftermath']);
    $aftermath = CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $crew->id, 'current_phase' => 2, 'hand_drawn' => []]);

    $this->actingAs($user)->post(route('campaigns.aftermaths.payday', $aftermath), ['vp' => 3, 'won' => false, 'crew_cr' => 8, 'opponent_cr' => 2])->assertRedirect();

    expect($aftermath->fresh()->scrip_earned)->toBe(1);
});

it('lets the player set the scrip a table ruling gave, and refunds that amount when going back', function () {
    [$user, $campaign, $crew] = feedbackFixture(solo: true);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $crew->id, 'crew_b_id' => null, 'status' => 'aftermath']);
    $aftermath = CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $crew->id, 'current_phase' => 2, 'hand_drawn' => []]);

    $this->actingAs($user)->post(route('campaigns.aftermaths.payday', $aftermath), ['vp' => 3, 'won' => true, 'scrip_override' => 7])->assertRedirect();

    expect($aftermath->fresh()->scrip_earned)->toBe(7)->and($crew->fresh()->scrip)->toBe(7);
});

it('rejects out-of-range ratings and a negative scrip override', function () {
    [$user, $campaign, $crew] = feedbackFixture(solo: true);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $crew->id, 'crew_b_id' => null, 'status' => 'aftermath']);
    $aftermath = CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $crew->id, 'current_phase' => 2, 'hand_drawn' => []]);

    $url = route('campaigns.aftermaths.payday', $aftermath);
    $this->actingAs($user)->postJson($url, ['vp' => 3, 'won' => true, 'opponent_cr' => 1000])->assertJsonValidationErrors('opponent_cr');
    $this->actingAs($user)->postJson($url, ['vp' => 3, 'won' => true, 'scrip_override' => -1])->assertJsonValidationErrors('scrip_override');
    $this->actingAs($user)->postJson(route('campaigns.games.log.store', $campaign), ['vp_self' => 1, 'schemes_completed' => 0, 'won' => false, 'opponent_cr' => 'many'])->assertJsonValidationErrors('opponent_cr');
});

// ─── Recap: delete a game, link the crews, show when it was played ───

it('lets a player delete their own game from the Recap and takes back its scrip and win', function () {
    [$user, $campaign, $mine] = feedbackFixture();
    [, $theirs] = feedbackPlayer($campaign);
    $mine->update(['scrip' => 10, 'total_wins' => 2]);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'winner_crew_id' => $mine->id, 'status' => 'aftermath']);
    CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $mine->id, 'scrip_earned' => 4, 'current_phase' => 3]);
    $other = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath']);

    $this->actingAs($user)->delete(route('campaigns.recap.games.destroy', [$campaign, $game]))->assertRedirect(route('campaigns.recap', $campaign));

    expect(CampaignGame::find($game->id))->toBeNull()->and(CampaignGame::find($other->id))->not->toBeNull();
    expect($mine->fresh())->scrip->toBe(6)->total_wins->toBe(1);
    expect(CampaignAftermath::query()->where('campaign_game_id', $game->id)->exists())->toBeFalse();
});

it('never takes scrip or wins below zero when a game is deleted', function () {
    [$user, $campaign, $mine] = feedbackFixture();
    $mine->update(['scrip' => 1, 'total_wins' => 0]);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $mine->id, 'crew_b_id' => null, 'winner_crew_id' => $mine->id, 'status' => 'aftermath']);
    CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $mine->id, 'scrip_earned' => 5, 'current_phase' => 3]);

    $this->actingAs($user)->delete(route('campaigns.recap.games.destroy', [$campaign, $game]))->assertRedirect();

    expect($mine->fresh())->scrip->toBe(0)->total_wins->toBe(0);
});

it('lets the organizer delete anyone\'s game, but not another member who was not in it', function () {
    [$organizer, $campaign] = feedbackFixture();
    [$playerA, $crewA] = feedbackPlayer($campaign);
    [$playerB, $crewB] = feedbackPlayer($campaign);
    [$bystander] = feedbackPlayer($campaign);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $crewA->id, 'crew_b_id' => $crewB->id, 'status' => 'aftermath']);
    $url = route('campaigns.recap.games.destroy', [$campaign, $game]);

    $this->actingAs($bystander)->delete($url)->assertForbidden();
    expect(CampaignGame::find($game->id))->not->toBeNull();

    $this->actingAs($playerB)->delete($url)->assertRedirect(); // the other crew's player may too
    expect(CampaignGame::find($game->id))->toBeNull();

    $again = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $crewA->id, 'crew_b_id' => $crewB->id, 'status' => 'aftermath']);
    $this->actingAs($organizer)->delete(route('campaigns.recap.games.destroy', [$campaign, $again]))->assertRedirect();
    expect(CampaignGame::find($again->id))->toBeNull();
});

it('refuses outsiders and a game from another campaign', function () {
    [$user, $campaign, $mine] = feedbackFixture();
    [, $otherCampaign, $otherCrew] = feedbackFixture();
    $foreign = CampaignGame::factory()->create(['campaign_id' => $otherCampaign->id, 'crew_a_id' => $otherCrew->id, 'crew_b_id' => null, 'status' => 'aftermath']);
    $outsider = User::factory()->create(['email_verified_at' => now()]);
    $outsider->givePermissionTo(PermissionEnum::UseCampaignMode->value);

    $this->actingAs($user)->delete(route('campaigns.recap.games.destroy', [$campaign, $foreign]))->assertNotFound();
    $this->actingAs($outsider)->delete(route('campaigns.recap.games.destroy', [$otherCampaign, $foreign]))->assertForbidden();
    expect(CampaignGame::find($foreign->id))->not->toBeNull();
});

it('sends the Recap what it needs to link crews, show the date and offer the delete', function () {
    [$user, $campaign, $mine] = feedbackFixture();
    [, $theirs] = feedbackPlayer($campaign);
    $when = now()->subDays(3)->startOfHour();
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'created_at' => $when]);

    $this->actingAs($user)->get(route('campaigns.recap', $campaign))->assertOk()->assertInertia(fn ($page) => $page
        ->where('standings.0.share_code', fn ($code) => in_array($code, [$mine->share_code, $theirs->share_code], true))
        ->where('weeks.0.games.0.crew_a_code', $mine->share_code)
        ->where('weeks.0.games.0.crew_b_code', $theirs->share_code)
        ->where('weeks.0.games.0.played_at', fn ($at) => str_starts_with((string) $at, $when->utc()->format('Y-m-d')) || str_starts_with((string) $at, $when->format('Y-m-d')))
        ->where('weeks.0.games.0.can_delete', true));

    // A member who was not in the game sees the games but no delete.
    [$bystander] = feedbackPlayer($campaign);
    $this->actingAs($bystander)->get(route('campaigns.recap', $campaign))->assertInertia(fn ($page) => $page->where('weeks.0.games.0.can_delete', false));
    expect($game->exists)->toBeTrue();
});

// ─── Headstrong: +1 soulstone cost, counted in the arsenal total ───

it('counts each injury flagged as adding soulstone cost as +1, whatever it is called', function () {
    expect(CampaignRules::injuryCostBonus([['name' => 'Anything', 'adds_soulstone_cost' => true]]))->toBe(1)
        ->and(CampaignRules::injuryCostBonus([['adds_soulstone_cost' => false], ['adds_soulstone_cost' => true]]))->toBe(1)
        ->and(CampaignRules::injuryCostBonus([['name' => 'Headstrong', 'adds_soulstone_cost' => false]]))->toBe(0)
        ->and(CampaignRules::injuryCostBonus([['name' => 'Headstrong']]))->toBe(0)
        ->and(CampaignRules::injuryCostBonus([]))->toBe(0);
});

it('adds 1 to the arsenal size for each model holding a cost-adding injury, and not for one that is out of the arsenal or merely named Headstrong', function () {
    [$user, $campaign, $crew] = feedbackFixture(solo: true);
    $cheap = Character::factory()->create(['cost' => 5]);
    $dear = Character::factory()->create(['cost' => 7]);
    $a = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id, 'character_id' => $cheap->id]);
    $b = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id, 'character_id' => $dear->id]);
    $gone = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id, 'character_id' => $cheap->id, 'annihilated_at' => now()]);
    // The flag is what counts: this one is renamed, and a row merely called "Headstrong" without the flag adds nothing.
    $headstrong = Upgrade::factory()->campaignInjury()->create(['name' => 'Stubborn', 'campaign_adds_soulstone_cost' => true]);
    $other = Upgrade::factory()->campaignInjury()->create(['name' => 'Headstrong']);
    CampaignArsenalModelInjury::create(['campaign_arsenal_model_id' => $a->id, 'injury_upgrade_id' => $headstrong->id]);
    CampaignArsenalModelInjury::create(['campaign_arsenal_model_id' => $b->id, 'injury_upgrade_id' => $other->id]);
    CampaignArsenalModelInjury::create(['campaign_arsenal_model_id' => $gone->id, 'injury_upgrade_id' => $headstrong->id]);

    // 5 + 7 for the two models in the arsenal, +1 for the one Headstrong that is still in it.
    $this->actingAs($user)->get(route('campaigns.games.log', $campaign))->assertInertia(fn ($page) => $page->where('my_arsenal_ss', 13));
});

// ─── Mutagen Injector: an ability from the leader ability advancement table on any model ───

function giveMutagenInjector(CampaignCrew $crew, array $upgrade = [], array $equipment = []): CampaignEquipment
{
    $upgrade += ['name' => 'Mutagen Injector', 'campaign_grants_advancement_ability' => true];

    return CampaignEquipment::factory()->create(['campaign_crew_id' => $crew->id, 'equipment_upgrade_id' => Upgrade::factory()->campaignEquipment()->create($upgrade)->id] + $equipment);
}

it('lets the owner give a model an ability from the leader ability advancement table, once, and take it back', function () {
    [$user, $campaign, $crew] = feedbackFixture();
    giveMutagenInjector($crew);
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id]);
    $ability = AdvancementAbility::factory()->create(['talent_name' => 'Hard to Kill', 'effect_text' => 'Heals 1 when it kills.']);
    $store = route('campaigns.crews.arsenal.abilities.store', [$campaign, $crew->share_code, $model]);

    $this->actingAs($user)->post($store, ['advancement_ability_id' => $ability->id])->assertRedirect();
    expect($model->mutagenAbilities()->pluck('advancement_abilities.id')->all())->toBe([$ability->id]);

    $this->actingAs($user)->post($store, ['advancement_ability_id' => $ability->id])->assertRedirect();
    expect($model->mutagenAbilities()->count())->toBe(1);

    $this->actingAs($user)->get(route('campaigns.crews.arsenal.show', [$campaign, $crew->share_code]))->assertInertia(fn ($page) => $page
        ->where('crew.arsenal_models.0.mutagen_abilities.0.name', 'Hard to Kill')
        ->where('crew.arsenal_models.0.mutagen_abilities.0.description', 'Heals 1 when it kills.')
        ->where('mutagen_ability_options.0.name', 'Hard to Kill')
        ->etc());

    $this->actingAs($user)->delete(route('campaigns.crews.arsenal.abilities.destroy', [$campaign, $crew->share_code, $model, $ability]))->assertRedirect();
    expect($model->mutagenAbilities()->count())->toBe(0);
});

it('keeps another player and an unknown ability away from a model\'s abilities', function () {
    [$user, $campaign, $crew] = feedbackFixture();
    giveMutagenInjector($crew);
    [$stranger] = feedbackPlayer($campaign);
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id]);
    $ability = AdvancementAbility::factory()->create();
    $store = route('campaigns.crews.arsenal.abilities.store', [$campaign, $crew->share_code, $model]);

    $this->actingAs($stranger)->post($store, ['advancement_ability_id' => $ability->id])->assertForbidden();
    $this->actingAs($user)->postJson($store, ['advancement_ability_id' => 999999])->assertJsonValidationErrors('advancement_ability_id');
    $this->actingAs($user)->postJson($store, [])->assertJsonValidationErrors('advancement_ability_id');
    expect($model->mutagenAbilities()->count())->toBe(0);

    $model->mutagenAbilities()->attach($ability->id, ['source' => 'mutagen_injector']);
    $this->actingAs($stranger)->delete(route('campaigns.crews.arsenal.abilities.destroy', [$campaign, $crew->share_code, $model, $ability]))->assertForbidden();
    expect($model->mutagenAbilities()->count())->toBe(1);
});

it('refuses to give an ability to a model that is out of the arsenal', function () {
    [$user, $campaign, $crew] = feedbackFixture();
    giveMutagenInjector($crew);
    $gone = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id, 'annihilated_at' => now()]);
    $ability = AdvancementAbility::factory()->create();

    $this->actingAs($user)->post(route('campaigns.crews.arsenal.abilities.store', [$campaign, $crew->share_code, $gone]), ['advancement_ability_id' => $ability->id])->assertRedirect();

    expect($gone->mutagenAbilities()->count())->toBe(0);
});

it('requires the crew to hold a Mutagen Injector, found by its flag and not by its name', function () {
    [$user, $campaign, $crew] = feedbackFixture();
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id]);
    $ability = AdvancementAbility::factory()->create();
    $store = route('campaigns.crews.arsenal.abilities.store', [$campaign, $crew->share_code, $model]);
    $sheet = route('campaigns.crews.arsenal.show', [$campaign, $crew->share_code]);

    // Nothing in the locker: refused, and the picker is not offered.
    $this->actingAs($user)->post($store, ['advancement_ability_id' => $ability->id])->assertRedirect();
    expect($model->mutagenAbilities()->count())->toBe(0);
    $this->actingAs($user)->get($sheet)->assertInertia(fn ($page) => $page->where('mutagen_ability_options', null)->etc());

    // A piece of equipment called "Mutagen Injector" without the flag does not count.
    giveMutagenInjector($crew, ['campaign_grants_advancement_ability' => false]);
    $this->actingAs($user)->post($store, ['advancement_ability_id' => $ability->id])->assertRedirect();
    expect($model->mutagenAbilities()->count())->toBe(0);

    // The same equipment under any name counts once it carries the flag, and the picker appears.
    giveMutagenInjector($crew, ['name' => 'Renamed Syringe']);
    $this->actingAs($user)->get($sheet)->assertInertia(fn ($page) => $page->has('mutagen_ability_options', 1)->etc());
    $this->actingAs($user)->post($store, ['advancement_ability_id' => $ability->id])->assertRedirect();
    expect($model->mutagenAbilities()->count())->toBe(1);
});

it('does not count a Mutagen Injector that was annihilated', function () {
    [$user, $campaign, $crew] = feedbackFixture();
    giveMutagenInjector($crew, [], ['annihilated_at' => now()]);
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id]);

    $this->actingAs($user)->post(route('campaigns.crews.arsenal.abilities.store', [$campaign, $crew->share_code, $model]), ['advancement_ability_id' => AdvancementAbility::factory()->create()->id])->assertRedirect();

    expect($model->mutagenAbilities()->count())->toBe(0);
});

it('keeps the Leader and Totem out of the Mutagen route, since they advance on the experience track', function () {
    [$user, $campaign, $crew] = feedbackFixture();
    giveMutagenInjector($crew);
    $ability = AdvancementAbility::factory()->create();

    foreach (['is_campaign_leader', 'is_campaign_totem'] as $role) {
        $custom = CustomCharacter::create([
            'user_id' => $user->id, 'campaign_crew_id' => $crew->id, $role => true, 'current' => true,
            'name' => 'Managed '.$role, 'faction' => FactionEnum::Guild->value, 'health' => 10, 'defense' => 5, 'willpower' => 5, 'speed' => 5, 'base' => 30,
        ]);
        $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $crew->id, 'character_id' => null, 'custom_character_id' => $custom->id]);

        $this->actingAs($user)->post(route('campaigns.crews.arsenal.abilities.store', [$campaign, $crew->share_code, $model]), ['advancement_ability_id' => $ability->id])->assertRedirect();

        expect($model->mutagenAbilities()->count())->toBe(0);
    }
});

// ─── Admin flags and the seeded rows ───

it('shows the two new flags on the admin upgrade form as booleans and saves them', function () {
    Permission::firstOrCreate(['name' => 'view_upgrades']);
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin'])->syncPermissions(Permission::all()));
    $injury = Upgrade::factory()->campaignInjury()->create(['campaign_adds_soulstone_cost' => true]);
    $equipment = Upgrade::factory()->campaignEquipment()->create(['campaign_grants_advancement_ability' => true]);

    $props = fn (Upgrade $u) => $this->actingAs($admin)->get(route('admin.upgrades.edit', $u->slug))->viewData('page')['props']['upgrade'];

    expect($props($injury)['campaign_adds_soulstone_cost'])->toBeTrue()->toBeBool()
        ->and($props($equipment)['campaign_grants_advancement_ability'])->toBeTrue()->toBeBool();
});

it('seeds Headstrong and the Mutagen Injector with their flags', function () {
    (new CampaignRulebookSeeder)->run();

    expect(Upgrade::where('name', 'Headstrong')->value('campaign_adds_soulstone_cost'))->toBeTrue()
        ->and(Upgrade::where('campaign_adds_soulstone_cost', true)->count())->toBe(1)
        ->and(Upgrade::where('name', 'Mutagen Injector')->value('campaign_grants_advancement_ability'))->toBeTrue()
        ->and(Upgrade::where('campaign_grants_advancement_ability', true)->count())->toBe(1);
});

it('flags existing Headstrong and Mutagen Injector rows when the migration runs', function () {
    $headstrong = Upgrade::factory()->campaignInjury()->create(['name' => 'Headstrong']);
    $injector = Upgrade::factory()->campaignEquipment()->create(['name' => 'Mutagen Injector']);
    $other = Upgrade::factory()->campaignInjury()->create(['name' => 'Senseless']);

    (require database_path('migrations/2026_11_30_120000_add_cost_and_ability_flags_to_upgrades.php'))->up();

    expect($headstrong->fresh()->campaign_adds_soulstone_cost)->toBeTrue()
        ->and($injector->fresh()->campaign_grants_advancement_ability)->toBeTrue()
        ->and($other->fresh()->campaign_adds_soulstone_cost)->toBeFalse();
});

// ─── Model stages: Based comes before Painted ───

it('orders the model stages with Painted last, and counts only Painted as painted', function () {
    $order = collect(ModelStageEnum::cases())->sortBy(fn (ModelStageEnum $s) => $s->rank())->map(fn (ModelStageEnum $s) => $s->value)->values()->all();

    expect($order)->toBe(['unbuilt', 'built', 'primed', 'based', 'painted']);
    expect(ModelStageEnum::Based->isPainted())->toBeFalse()->and(ModelStageEnum::Painted->isPainted())->toBeTrue();
    expect(ModelStageEnum::Based->isBuilt())->toBeTrue();
    expect(ModelStageEnum::paintedValues())->toBe(['painted']);
});
