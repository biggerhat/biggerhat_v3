<?php

use App\Enums\CharacterStationEnum;
use App\Enums\ReleaseStatusEnum;
use App\Events\ReleaseStatusChanged;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Upgrade;
use App\Models\User;
use App\Services\ReleaseStatus\ReleaseStatusTransitioner;
use App\Support\ReleaseStatus\ReleaseAudience;

function releaseCrewMaster(string $state = 'released'): Character
{
    return Character::factory()->{$state}()->create(['station' => CharacterStationEnum::Master, 'is_hidden' => false]);
}

function releaseCrewHire(string $state = 'released'): Character
{
    return Character::factory()->{$state}()->create(['station' => CharacterStationEnum::Minion, 'cost' => 5, 'is_hidden' => false]);
}

function releaseCrewFor(Character $master, array $hires = [], array $attrs = []): CrewBuild
{
    return CrewBuild::factory()->create(['master_id' => $master->id, 'crew_data' => array_map(fn ($h) => $h->id, $hires), ...$attrs]);
}

// --- the label

it('labels a crew by the least released card in it', function () {
    expect(releaseCrewFor(releaseCrewMaster())->releaseStatus())->toBe(ReleaseStatusEnum::Released)
        ->and(releaseCrewFor(releaseCrewMaster('spoiler'))->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler)
        ->and(releaseCrewFor(releaseCrewMaster(), [releaseCrewHire('spoiler')])->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler)
        ->and(releaseCrewFor(releaseCrewMaster(), [releaseCrewHire('spoiler'), releaseCrewHire('beta')])->releaseStatus())->toBe(ReleaseStatusEnum::Beta)
        ->and(releaseCrewFor(releaseCrewMaster('beta'), [releaseCrewHire('spoiler')])->releaseStatus())->toBe(ReleaseStatusEnum::Beta);
});

it('counts the master\'s totem and the crew upgrade', function () {
    $totem = Character::factory()->beta()->create(['is_hidden' => false]);
    $master = Character::factory()->released()->create(['station' => CharacterStationEnum::Master, 'has_totem_id' => $totem->id, 'is_hidden' => false]);
    expect(releaseCrewFor($master)->releaseStatus())->toBe(ReleaseStatusEnum::Beta);

    $upgrade = Upgrade::factory()->spoiler()->create();
    expect(releaseCrewFor(releaseCrewMaster(), [], ['crew_upgrade_id' => $upgrade->id])->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler);
});

it('relabels when the crew changes, not when only its name does', function () {
    $beta = releaseCrewHire('beta');
    $crew = releaseCrewFor(releaseCrewMaster(), [$beta]);
    expect($crew->releaseStatus())->toBe(ReleaseStatusEnum::Beta);

    $crew->update(['crew_data' => []]);
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released);

    // A rename leaves a label alone, even one an admin has since changed under it.
    $crew->update(['crew_data' => [$beta->id]]);
    CrewBuild::whereKey($crew->id)->toBase()->update(['release_status' => 'released']);
    $crew->fresh()->update(['name' => 'Renamed']);
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released);
});

it('does not let who is asking change the label', function () {
    $crew = releaseCrewFor(releaseCrewMaster(), [releaseCrewHire('beta')], ['is_public' => true]);
    app(ReleaseAudience::class)->restrictTo(null);

    $again = CrewBuild::withoutGlobalScopes()->find($crew->id);
    $again->update(['crew_data' => $again->crew_data, 'name' => 'x']);
    $again->update(['master_id' => $again->master_id, 'crew_data' => [...$again->crew_data]]);

    expect($again->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Beta);
});

it('relabels crews when a card is promoted', function () {
    $hire = releaseCrewHire('beta');
    $crew = releaseCrewFor(releaseCrewMaster('spoiler'), [$hire]);
    $other = releaseCrewFor(releaseCrewMaster());
    expect($crew->releaseStatus())->toBe(ReleaseStatusEnum::Beta);

    $admin = User::factory()->create();
    app(ReleaseStatusTransitioner::class)->change('character', $hire->id, ReleaseStatusEnum::Spoiler, $admin);
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler);

    app(ReleaseStatusTransitioner::class)->change('character', $hire->id, ReleaseStatusEnum::Released, $admin);
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler);

    app(ReleaseStatusTransitioner::class)->change('character', $crew->master_id, ReleaseStatusEnum::Released, $admin);
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released)
        ->and($other->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released);
});

it('relabels on an upgrade promotion too, and ignores other kinds of content', function () {
    $upgrade = Upgrade::factory()->beta()->create();
    $crew = releaseCrewFor(releaseCrewMaster(), [], ['crew_upgrade_id' => $upgrade->id]);
    expect($crew->releaseStatus())->toBe(ReleaseStatusEnum::Beta);

    ReleaseStatusChanged::dispatch($upgrade, ReleaseStatusEnum::Beta, ReleaseStatusEnum::Released);
    // The listener has not seen the upgrade change in the database yet, so the label stays.
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Beta);

    app(ReleaseStatusTransitioner::class)->change('upgrade', $upgrade->id, ReleaseStatusEnum::Released, User::factory()->create());
    expect($crew->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released);
});

it('reports how many crews relabelAll changed', function () {
    $crew = releaseCrewFor(releaseCrewMaster(), [releaseCrewHire('beta')]);
    CrewBuild::whereKey($crew->id)->toBase()->update(['release_status' => 'released']);

    expect(CrewBuild::relabelAll())->toBe(1)->and(CrewBuild::relabelAll())->toBe(0);
});

// --- who sees which crews

it('lists public crews, hiding Beta ones from anyone without beta access', function () {
    $released = releaseCrewFor(releaseCrewMaster(), [], ['is_public' => true, 'name' => 'Released Crew']);
    $spoiler = releaseCrewFor(releaseCrewMaster('spoiler'), [], ['is_public' => true, 'name' => 'Spoiler Crew']);
    $beta = releaseCrewFor(releaseCrewMaster('beta'), [], ['is_public' => true, 'name' => 'Beta Crew']);

    $names = fn () => collect($this->get(route('tools.crew_builder.index'))->assertOk()->viewData('page')['props']['crews']['data'])->pluck('name')->sort()->values()->all();

    expect($names())->toBe(['Released Crew', 'Spoiler Crew']);

    $this->actingAs(betaTester());
    expect($names())->toBe(['Beta Crew', 'Released Crew', 'Spoiler Crew']);
});

it('flags a Spoiler crew in the browse list', function () {
    releaseCrewFor(releaseCrewMaster('spoiler'), [], ['is_public' => true]);

    $row = $this->get(route('tools.crew_builder.index'))->viewData('page')['props']['crews']['data'][0];

    expect($row['release_status'])->toBe('spoiler');
});

it('shows a Spoiler crew to anyone, with its label', function () {
    $crew = releaseCrewFor(releaseCrewMaster('spoiler'), [], ['is_public' => true]);

    $page = $this->get(route('tools.crew_builder.share', $crew->share_code))->assertOk()->viewData('page');

    expect($page['component'])->toBe('Tools/CrewBuilder/View')->and($page['props']['build']['release_status'])->toBe('spoiler');
});

it('tells someone without beta access that a Beta crew uses beta content', function () {
    $crew = releaseCrewFor(releaseCrewMaster('beta'), [], ['is_public' => true]);

    expect($this->get(route('tools.crew_builder.share', $crew->share_code))->assertOk()->viewData('page')['component'])->toBe('Tools/CrewBuilder/BetaOnly');
    $this->get(route('tools.crew_builder.quick_ref', $crew->share_code))->assertNotFound();

    $this->actingAs(betaTester());
    expect($this->get(route('tools.crew_builder.share', $crew->share_code))->assertOk()->viewData('page')['component'])->toBe('Tools/CrewBuilder/View');
    $this->get(route('tools.crew_builder.quick_ref', $crew->share_code))->assertOk();
});

it('gives the owner the same gate on their own Beta crew when they have no beta access', function () {
    $owner = User::factory()->create();
    $crew = releaseCrewFor(releaseCrewMaster('beta'), [], ['user_id' => $owner->id]);

    expect($this->actingAs($owner)->get(route('tools.crew_builder.share', $crew->share_code))->viewData('page')['component'])->toBe('Tools/CrewBuilder/BetaOnly');
});

it('sends the label with the owner\'s saved builds', function () {
    $owner = betaTester();
    releaseCrewFor(releaseCrewMaster('beta'), [], ['user_id' => $owner->id]);

    $builds = $this->actingAs($owner)->get(route('tools.crew_builder.editor'))->viewData('page')['props']['savedBuilds'];

    expect($builds[0]['release_status'])->toBe('beta');
});

it('sends the status with the cards in the builder', function () {
    releaseCrewMaster('spoiler');
    releaseCrewMaster('beta');

    $statuses = collect($this->get(route('tools.crew_builder.editor'))->viewData('page')['props']['characters'])->pluck('release_status')->all();

    expect($statuses)->toContain('spoiler')->not->toContain('beta');
});

// --- the public API

it('lists crews from the public API: released only unless Spoilers are asked for, never Beta', function () {
    $released = releaseCrewFor(releaseCrewMaster(), [], ['is_public' => true]);
    $spoiler = releaseCrewFor(releaseCrewMaster('spoiler'), [], ['is_public' => true]);
    $beta = releaseCrewFor(releaseCrewMaster('beta'), [], ['is_public' => true]);

    $codes = fn (string $q = '') => collect($this->getJson("/api/v1/crews{$q}")->assertOk()->json('data'))->pluck('share_code')->sort()->values()->all();

    expect($codes())->toBe([$released->share_code])
        ->and($codes('?include=spoiler'))->toBe(collect([$released->share_code, $spoiler->share_code])->sort()->values()->all());

    $this->getJson("/api/v1/crews/{$spoiler->share_code}")->assertNotFound();
    $this->getJson("/api/v1/crews/{$spoiler->share_code}?include=spoiler")->assertOk()->assertJsonPath('release_status', 'spoiler');
    $this->getJson("/api/v1/crews/{$beta->share_code}?include=spoiler")->assertNotFound();
});

// --- putting cards in a crew

it('lets a tester save a crew with Beta cards and labels it', function () {
    $tester = betaTester();
    $master = releaseCrewMaster();
    $beta = releaseCrewHire('beta');

    $this->actingAs($tester)->postJson(route('tools.crew_builder.store'), [
        'name' => 'Beta Crew', 'faction' => $master->faction->value, 'master_id' => $master->id, 'encounter_size' => 50, 'crew_data' => [$beta->id],
    ])->assertOk();

    expect(CrewBuild::where('name', 'Beta Crew')->first()->releaseStatus())->toBe(ReleaseStatusEnum::Beta);
});

it('does not let anyone else put a Beta card in a crew, even by guessing its id', function () {
    $user = User::factory()->create();
    $master = releaseCrewMaster();
    $beta = releaseCrewHire('beta');

    $payload = ['name' => 'Sneaky', 'faction' => $master->faction->value, 'master_id' => $master->id, 'encounter_size' => 50];

    $this->actingAs($user)->postJson(route('tools.crew_builder.store'), [...$payload, 'crew_data' => [$beta->id]])->assertJsonValidationErrors('crew_data');
    $this->actingAs($user)->postJson(route('tools.crew_builder.store'), [...$payload, 'crew_data' => [], 'master_id' => releaseCrewMaster('beta')->id])->assertJsonValidationErrors('master_id');
    $this->actingAs($user)->postJson(route('tools.crew_builder.store'), [...$payload, 'crew_data' => [], 'crew_upgrade_id' => Upgrade::factory()->beta()->create()->id])->assertJsonValidationErrors('crew_upgrade_id');

    expect(CrewBuild::where('name', 'Sneaky')->count())->toBe(0);
});

it('lets anyone put a Spoiler card in a crew', function () {
    $user = User::factory()->create();
    $master = releaseCrewMaster();

    $this->actingAs($user)->postJson(route('tools.crew_builder.store'), [
        'name' => 'Spoiler Crew', 'faction' => $master->faction->value, 'master_id' => $master->id, 'encounter_size' => 50, 'crew_data' => [releaseCrewHire('spoiler')->id],
    ])->assertOk();

    expect(CrewBuild::where('name', 'Spoiler Crew')->first()->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler);
});

it('does not let a non-owner change a crew to Beta cards through update', function () {
    $user = User::factory()->create();
    $crew = releaseCrewFor(releaseCrewMaster(), [], ['user_id' => $user->id]);

    $this->actingAs($user)->putJson(route('tools.crew_builder.update', $crew), ['crew_data' => [releaseCrewHire('beta')->id]])->assertJsonValidationErrors('crew_data');
});

// --- cached and shared data

it('keeps Beta crews out of the cached faction crew counts even when a tester builds the cache', function () {
    $master = releaseCrewMaster();
    releaseCrewFor($master, [], ['is_public' => true, 'faction' => $master->faction->value]);
    releaseCrewFor(releaseCrewMaster('beta'), [], ['is_public' => true, 'faction' => $master->faction->value]);
    Illuminate\Support\Facades\Cache::flush();

    $props = $this->actingAs(betaTester())->get('/factions/'.$master->faction->value)->viewData('page')['props'];

    expect(json_encode($props))->toContain('"total":1');
});

it('flags Spoiler cards in the tabletop sandbox search and leaves Beta ones out', function () {
    Character::factory()->spoiler()->create(['name' => 'Spoiler Zed', 'title' => null, 'is_hidden' => false]);
    Character::factory()->beta()->create(['name' => 'Beta Zed', 'title' => null, 'is_hidden' => false]);
    Laravel\Pennant\Feature::for(null)->activate('experiment-tabletop');

    $rows = $this->getJson(route('tools.tabletop.characters', ['q' => 'zed']))->assertOk()->json('characters');

    expect(collect($rows)->pluck('name', 'release_status')->all())->toBe(['spoiler' => 'Spoiler Zed']);
});
