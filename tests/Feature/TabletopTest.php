<?php

use App\Enums\PermissionEnum;
use App\Enums\RoleEnum;
use App\Models\Ability;
use App\Models\Character;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Pennant\Feature;
use Spatie\Permission\Models\Permission;

it('hides the tabletop until its feature flag is on', function () {
    $this->get(route('tools.tabletop'))->assertNotFound();
});

it('renders the tabletop page when the flag is on, with the tokens a model can carry', function () {
    Feature::for(null)->activate('experiment-tabletop');
    \App\Models\Token::factory()->create(['name' => 'Shielded']);

    $this->get(route('tools.tabletop'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Tools/Tabletop')->where('token_options.0.name', 'Shielded'));
});

it('lets a beta tester open the tabletop while the flag is off, and nobody else', function () {
    $tester = User::factory()->create();
    $tester->givePermissionTo(PermissionEnum::UseTabletopBeta->value);

    $this->actingAs(User::factory()->create())->get(route('tools.tabletop'))->assertNotFound();
    $this->actingAs($tester)->get(route('tools.tabletop'))->assertOk()->assertInertia(fn (Assert $page) => $page->component('Tools/Tabletop'));
});

it('gives super admins beta access without the flag', function () {
    $this->seed([RoleSeeder::class, PermissionSeeder::class]);
    $admin = User::factory()->create();
    $admin->assignRole(RoleEnum::SuperAdmin->value);

    $this->actingAs($admin)->get(route('tools.tabletop'))->assertOk();
});

it('has the beta permission after migrating', function () {
    expect(Permission::where('name', 'use_tabletop_beta')->exists())->toBeTrue();
});

it('searches character cards for the sandbox with base, Sz and Sp', function () {
    Feature::for(null)->activate('experiment-tabletop');
    Character::factory()->create(['name' => 'Pandora', 'title' => 'Gifted Lady', 'base' => 40, 'size' => 2, 'speed' => 6]);
    Character::factory()->create(['name' => 'Lady Justice', 'title' => null, 'base' => 50, 'size' => 3, 'speed' => 5]);
    Character::factory()->create(['name' => 'Silurid', 'title' => null, 'base' => 30]);
    Character::factory()->create(['name' => 'Hidden Lady', 'title' => null, 'is_hidden' => true]);

    $this->getJson(route('tools.tabletop.characters', ['q' => 'lady']))
        ->assertOk()
        ->assertJsonCount(2, 'characters')
        ->assertJsonPath('characters.0.name', 'Lady Justice')
        ->assertJsonPath('characters.0.base_mm', 50)
        ->assertJsonPath('characters.0.sz', 3)
        ->assertJsonPath('characters.0.sp', 5)
        ->assertJsonPath('characters.1.name', 'Pandora, Gifted Lady');
    $this->getJson(route('tools.tabletop.characters', ['q' => 'gifted pandora']))->assertJsonCount(1, 'characters');
    $this->getJson(route('tools.tabletop.characters', ['q' => 'silurid']))->assertJsonPath('characters.0.health', fn ($h) => is_int($h));
    $this->getJson(route('tools.tabletop.characters', ['q' => 'silurid']))
        ->assertJsonStructure(['characters' => [['faction_key', 'station', 'df', 'wp', 'front_image', 'back_image']]]);
    $this->getJson(route('tools.tabletop.characters', ['q' => 'nobody']))->assertJsonCount(0, 'characters');
});

it('refuses short or missing search text', function () {
    Feature::for(null)->activate('experiment-tabletop');

    $this->getJson(route('tools.tabletop.characters', ['q' => 'a']))->assertUnprocessable();
    $this->getJson(route('tools.tabletop.characters'))->assertUnprocessable();
});

it('hides the character search until the flag is on, or for beta testers', function () {
    $this->getJson(route('tools.tabletop.characters', ['q' => 'lady']))->assertNotFound();

    $tester = User::factory()->create();
    $tester->givePermissionTo(PermissionEnum::UseTabletopBeta->value);
    $this->actingAs($tester)->getJson(route('tools.tabletop.characters', ['q' => 'lady']))->assertOk();
});

it('offers the built-in table surfaces and terrain textures, with active uploads added to them', function () {
    Feature::for(null)->activate('experiment-tabletop');
    \App\Models\TabletopImage::factory()->create(['name' => 'Marble floor', 'image_path' => 'tabletop/marble.webp']);
    \App\Models\TabletopImage::factory()->inactive()->create(['name' => 'Hidden floor']);

    $this->get(route('tools.tabletop'))->assertInertia(fn (Assert $page) => $page
        ->has('table_images', 7)
        ->where('table_images.0', ['key' => 'grass', 'name' => 'Grass', 'url' => '/images/tabletop/tables/grass.svg', 'fit' => 'tile'])
        ->where('table_images.6.name', 'Marble floor')
        ->where('table_images.6.fit', 'cover')
        ->where('terrain_images.tower', '/images/tabletop/terrain/tower.svg')
        ->has('terrain_images', 21));
});

it('lets an uploaded terrain texture replace the built-in one for its kind, unless inactive', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $granite = \App\Models\TabletopImage::factory()->terrain('tower')->create(['image_path' => 'tabletop/granite.webp']);
    \App\Models\TabletopImage::factory()->terrain('wall')->inactive()->create(['image_path' => 'tabletop/off.webp']);

    $this->get(route('tools.tabletop'))->assertInertia(fn (Assert $page) => $page
        ->where('terrain_images.tower', fn ($url) => str_ends_with($url, 'tabletop/granite.webp'))
        ->where('terrain_images.wall', '/images/tabletop/terrain/wall.svg'));

    $granite->update(['is_active' => false]);
    $this->get(route('tools.tabletop'))->assertInertia(fn (Assert $page) => $page->where('terrain_images.tower', '/images/tabletop/terrain/tower.svg'));
});

it('ships a built-in image file for every table surface and terrain kind', function () {
    foreach (array_keys(\App\Support\Tabletop\TabletopImages::DEFAULT_TABLES) as $key) {
        expect(file_exists(public_path("images/tabletop/tables/{$key}.svg")))->toBeTrue("missing table {$key}");
    }
    foreach (array_keys(\App\Support\Tabletop\TabletopImages::TERRAIN_KINDS) as $key) {
        expect(file_exists(public_path("images/tabletop/terrain/{$key}.svg")))->toBeTrue("missing terrain {$key}");
    }
});

it('tells the tabletop which markers are Strategy markers', function () {
    Feature::for(null)->activate('experiment-tabletop');
    \App\Models\Marker::factory()->strategy()->create(['name' => 'Turf Marker']);
    \App\Models\Marker::factory()->create(['name' => 'Scheme Marker']);

    $this->get(route('tools.tabletop'))->assertInertia(fn (Assert $page) => $page
        ->where('markers', fn ($markers) => collect($markers)->firstWhere('name', 'Turf Marker')['strategy'] === true
            && collect($markers)->firstWhere('name', 'Scheme Marker')['strategy'] === false));
});

it('has a texture the server accepts for every terrain preset', function () {
    // A preset's `kind` (or its key) is saved with the piece; one the server does not list fails the whole layout save.
    preg_match_all("/^        key: '(\w+)',\n(?:        kind: '(\w+)',\n)?/m", file_get_contents(base_path('resources/js/lib/tabletop/terrainPresets.ts')), $m, PREG_SET_ORDER);
    expect($m)->not->toBeEmpty();
    foreach ($m as $row) {
        $kind = ($row[2] ?? '') !== '' ? $row[2] : $row[1];
        expect(isset(\App\Support\Tabletop\TabletopImages::TERRAIN_KINDS[$kind]))->toBeTrue("preset {$row[1]} uses kind {$kind}, which the server does not accept");
    }
});

it('gives a character the terrain its Unimpeded or Incorporeal ability says it ignores', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $gwyll = Character::factory()->create(['name' => 'Gwyll', 'title' => null]);
    $gwyll->abilities()->attach(Ability::factory()->create(['name' => 'Unimpeded', 'description' => 'This model ignores Severe terrain and may move through Impassable terrain.'])->id);
    $plain = Character::factory()->create(['name' => 'Gwynn', 'title' => null]);
    $plain->abilities()->attach(Ability::factory()->create(['name' => 'Flight', 'description' => 'Ignores Severe terrain.'])->id);

    $this->getJson(route('tools.tabletop.characters', ['q' => 'gwyll']))->assertJsonPath('characters.0.ignores', ['severe', 'impassable']);
    // Flight is a move, not a terrain default
    $this->getJson(route('tools.tabletop.characters', ['q' => 'gwynn']))->assertJsonPath('characters.0.ignores', []);
});

it('offers what a card lets a move ignore for one action, and the terrain areas it creates', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $model = Character::factory()->create(['name' => 'Gutter Runner', 'title' => null]);
    $model->abilities()->attach([
        Ability::factory()->create(['name' => 'Storm of Steel', 'effects' => [['type' => 'creates_terrain', 'radius' => 2, 'traits' => ['hazardous', 'impassable'], 'friendly_immune' => true]]])->id,
        Ability::factory()->create(['name' => 'Breakneck Pace', 'effects' => [['type' => 'ignores_terrain', 'traits' => ['severe'], 'scope' => 'activation']]])->id,
        Ability::factory()->create(['name' => 'Always Light', 'effects' => [['type' => 'ignores_terrain', 'traits' => ['dense'], 'scope' => 'always']]])->id,
    ]);
    $action = App\Models\Action::factory()->create(['name' => 'Clamber', 'effects' => [['type' => 'ignores_terrain', 'traits' => ['blocking', 'dense'], 'scope' => 'action']]]);
    $trigger = App\Models\Trigger::factory()->create(['name' => 'Lightfooted', 'effects' => [['type' => 'ignores_terrain', 'traits' => ['hazardous'], 'scope' => 'action']]]);
    $action->triggers()->attach($trigger->id);
    $model->actions()->attach($action->id);

    $found = $this->getJson(route('tools.tabletop.characters', ['q' => 'gutter']))->assertOk()->json('characters.0');

    // always-on terrain is a default, not a choice
    expect($found['ignores'])->toBe(['dense'])
        ->and(collect($found['effects']['moves'])->pluck('source')->all())->toBe(['Breakneck Pace', 'Clamber', 'Lightfooted'])
        ->and(collect($found['effects']['moves'])->pluck('scope')->all())->toBe(['activation', 'action', 'action'])
        // an aura carries only the traits the board supports: impassable is left to the text
        ->and($found['effects']['auras'])->toHaveCount(1)
        ->and($found['effects']['auras'][0])->toMatchArray(['source' => 'Storm of Steel', 'radius' => 2, 'traits' => ['hazardous'], 'friendly_immune' => true]);
});

it('has an empty effects list for a character whose card gives the board nothing', function () {
    Feature::for(null)->activate('experiment-tabletop');
    Character::factory()->create(['name' => 'Plain Jane', 'title' => null]);

    $this->getJson(route('tools.tabletop.characters', ['q' => 'plain']))->assertJsonPath('characters.0.effects', ['moves' => [], 'auras' => []]);
});

it('lists the signed-in players own saved crews for the sandbox, not archived or other players', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $user = User::factory()->create();
    $master = Character::factory()->create(['count' => 1, 'has_totem_id' => null]);
    \App\Models\CrewBuild::factory()->create(['user_id' => $user->id, 'name' => 'Mine', 'master_id' => $master->id, 'crew_data' => [1, 2]]);
    \App\Models\CrewBuild::factory()->archived()->create(['user_id' => $user->id, 'name' => 'Old', 'master_id' => $master->id]);
    \App\Models\CrewBuild::factory()->create(['name' => 'Theirs', 'master_id' => $master->id]);

    $this->getJson(route('tools.tabletop.crews'))->assertUnauthorized();
    $this->actingAs($user)->getJson(route('tools.tabletop.crews'))
        ->assertOk()
        ->assertJsonCount(1, 'crews')
        ->assertJsonPath('crews.0.name', 'Mine')
        ->assertJsonPath('crews.0.models', 3);
});

it('gives the cards of a saved crew in table order: master, totem, then each hire as often as it was taken', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $user = User::factory()->create();
    $totem = Character::factory()->create(['name' => 'Totem Guy', 'title' => null, 'count' => 1]);
    $master = Character::factory()->create(['name' => 'Master Guy', 'title' => null, 'count' => 1, 'has_totem_id' => $totem->id]);
    $hire = Character::factory()->create(['name' => 'Hired Hand', 'title' => null, 'base' => 30]);
    $build = \App\Models\CrewBuild::factory()->create([
        'user_id' => $user->id, 'master_id' => $master->id, 'crew_data' => [$hire->id, $hire->id, 999999],
        'custom_crew_data' => [['name' => 'Homebrew']],
    ]);

    $this->actingAs($user)->getJson(route('tools.tabletop.crews.show', $build))
        ->assertOk()
        ->assertJsonPath('skipped', 1)
        ->assertJsonCount(4, 'characters')
        ->assertJsonPath('characters.0.name', 'Master Guy')
        ->assertJsonPath('characters.1.name', 'Totem Guy')
        ->assertJsonPath('characters.2.name', 'Hired Hand')
        ->assertJsonPath('characters.3.name', 'Hired Hand')
        ->assertJsonPath('characters.2.base_mm', 30)
        ->assertJsonStructure(['characters' => [['sp', 'sz', 'health', 'ignores', 'effects']]]);
});

it('does not give out another players crew, or any crew while the tabletop is hidden', function () {
    $owner = User::factory()->create();
    $build = \App\Models\CrewBuild::factory()->create(['user_id' => $owner->id]);

    $this->actingAs($owner)->getJson(route('tools.tabletop.crews.show', $build))->assertNotFound();
    Feature::for(null)->activate('experiment-tabletop');
    $this->actingAs(User::factory()->create())->getJson(route('tools.tabletop.crews.show', $build))->assertNotFound();
    $this->actingAs($owner)->getJson(route('tools.tabletop.crews.show', $build))->assertOk();
});

it('puts the crew upgrade of a saved crew on its master', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $user = User::factory()->create();
    $master = Character::factory()->create(['name' => 'Master Guy', 'title' => null, 'count' => 1, 'has_totem_id' => null]);
    $hire = Character::factory()->create(['name' => 'Hired Hand', 'title' => null]);
    $upgrade = \App\Models\Upgrade::factory()->create(['name' => 'Forced March']);
    $upgrade->abilities()->attach(Ability::factory()->create(['name' => 'Forced March', 'effects' => [['type' => 'speed', 'delta' => 2, 'scope' => 'activation', 'during' => 'both']]])->id);
    $action = App\Models\Action::factory()->create(['name' => 'Rally', 'effects' => [['type' => 'ignores_terrain', 'traits' => ['severe'], 'scope' => 'action']]]);
    $upgrade->actions()->attach($action->id);
    $build = \App\Models\CrewBuild::factory()->create(['user_id' => $user->id, 'master_id' => $master->id, 'crew_data' => [$hire->id], 'crew_upgrade_id' => $upgrade->id]);

    $cards = $this->actingAs($user)->getJson(route('tools.tabletop.crews.show', $build))->assertOk()->json('characters');

    expect(collect($cards[0]['effects']['moves'])->pluck('source')->all())->toBe(['Forced March', 'Rally'])
        ->and($cards[0]['effects']['moves'][0]['speed'])->toBe(2)
        ->and($cards[1]['effects']['moves'])->toBe([]);
});

it('gives a crew upgrade only to the models its cards are for', function () {
    Feature::for(null)->activate('experiment-tabletop');
    $user = User::factory()->create();
    $evs = \App\Models\Keyword::factory()->create(['name' => 'EVS']);
    $unique = \App\Models\Characteristic::factory()->create(['name' => 'Unique']);
    $master = Character::factory()->create(['name' => 'Master Guy', 'title' => null, 'count' => 1, 'has_totem_id' => null]);
    $master->keywords()->attach($evs->id);
    $plain = Character::factory()->create(['name' => 'Plain Member', 'title' => null]);
    $plain->keywords()->attach($evs->id);
    $star = Character::factory()->create(['name' => 'Unique Member', 'title' => null]);
    $star->keywords()->attach($evs->id);
    $star->characteristics()->attach($unique->id);
    $outsider = Character::factory()->create(['name' => 'Outsider', 'title' => null]);

    $upgrade = \App\Models\Upgrade::factory()->create(['name' => 'Age of Inspiration']);
    $upgrade->keywords()->attach($evs->id);
    $upgrade->abilities()->attach(Ability::factory()->create(['name' => 'All Hands', 'effects' => [['type' => 'speed', 'delta' => 1, 'scope' => 'always', 'during' => 'both']]])->id, ['restriction' => 'friendly_keyword']);
    $upgrade->abilities()->attach(Ability::factory()->create(['name' => 'Stars Only', 'effects' => [['type' => 'speed', 'delta' => 2, 'scope' => 'always', 'during' => 'both']]])->id, ['restriction' => 'friendly_unique_keyword']);
    $upgrade->abilities()->attach(Ability::factory()->create(['name' => 'Leader Only', 'effects' => [['type' => 'speed', 'delta' => 3, 'scope' => 'always', 'during' => 'both']]])->id);
    $build = \App\Models\CrewBuild::factory()->create(['user_id' => $user->id, 'master_id' => $master->id, 'crew_data' => [$plain->id, $star->id, $outsider->id], 'crew_upgrade_id' => $upgrade->id]);

    $cards = collect($this->actingAs($user)->getJson(route('tools.tabletop.crews.show', $build))->assertOk()->json('characters'))->keyBy('name');
    $sources = fn (string $name) => $cards[$name]['effects']['moves'] === [] ? [] : collect($cards[$name]['effects']['moves'])->pluck('source')->all();

    expect($sources('Master Guy'))->toBe(['All Hands', 'Leader Only'])
        ->and($sources('Plain Member'))->toBe(['All Hands'])
        ->and($sources('Unique Member'))->toBe(['All Hands', 'Stars Only'])
        ->and($sources('Outsider'))->toBe([]);
});
