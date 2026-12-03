<?php

use App\Enums\GameSystemEnum;
use App\Models\Lore;
use App\Models\Package;
use App\Models\TOS\Allegiance;
use App\Models\TOS\Deployment;
use App\Models\TOS\Operation;
use App\Models\TOS\Unit;

it('lists and shows TOS operations, filtering by search and source', function () {
    $op = Operation::factory()->create(['name' => 'Fields of Glory', 'source' => 'Core Rulebook']);
    Operation::factory()->create(['name' => 'Other Op', 'source' => 'Elsewhere']);

    $this->getJson('/api/v1/tos/operations')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/tos/operations?search=Glory')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson('/api/v1/tos/operations?source=Elsewhere')->assertOk()->assertJsonCount(1, 'data');
    $this->getJson("/api/v1/tos/operations/{$op->slug}")->assertOk()->assertJsonPath('data.name', 'Fields of Glory');
});

it('lists and shows TOS deployments, filtering by suit', function () {
    $r = Deployment::factory()->create(['name' => 'Confrontation', 'suit' => 'R']);
    Deployment::factory()->create(['name' => 'Ambush', 'suit' => 'C']);

    $this->getJson('/api/v1/tos/deployments')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/tos/deployments?suit=r')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'Confrontation');
    $this->getJson("/api/v1/tos/deployments/{$r->slug}")->assertOk()->assertJsonPath('data.suit', 'R');
});

it('lists only TOS and both-system packages under tos/packages', function () {
    $tos = Package::factory()->create(['game_system' => GameSystemEnum::Tos]);
    $both = Package::factory()->create(['game_system' => GameSystemEnum::Both]);
    $mx = Package::factory()->create(['game_system' => GameSystemEnum::Malifaux]);

    $ids = collect($this->getJson('/api/v1/tos/packages')->assertOk()->json('data'))->pluck('id');
    expect($ids->all())->toContain($tos->id, $both->id)->not->toContain($mx->id);

    $this->getJson("/api/v1/tos/packages/{$tos->slug}")->assertOk()->assertJsonPath('data.id', $tos->id);
    $this->getJson("/api/v1/tos/packages/{$mx->slug}")->assertNotFound();
});

it('keeps TOS packages out of the Malifaux packages endpoint', function () {
    $tos = Package::factory()->create(['game_system' => GameSystemEnum::Tos]);
    $mx = Package::factory()->create(['game_system' => GameSystemEnum::Malifaux]);

    $ids = collect($this->getJson('/api/v1/packages')->assertOk()->json('data'))->pluck('id');
    expect($ids->all())->toContain($mx->id)->not->toContain($tos->id);

    $this->getJson("/api/v1/packages/{$tos->slug}")->assertNotFound();
    $this->getJson("/api/v1/packages/{$mx->slug}")->assertOk();
});

it('ranks exact TOS unit name matches before substring matches', function () {
    Unit::factory()->create(['name' => 'Big Earth Elemental', 'scrip' => 1]);
    $exact = Unit::factory()->create(['name' => 'Earth Elemental', 'scrip' => 9]);

    $this->getJson('/api/v1/tos/units?search=Earth Elemental')
        ->assertOk()
        ->assertJsonPath('data.0.id', $exact->id);
});

it('exposes linked TOS units on lore and filters by them', function () {
    $unit = Unit::factory()->create();
    $linked = Lore::factory()->create();
    $linked->tosUnits()->attach($unit);
    Lore::factory()->create();

    $this->getJson("/api/v1/lore?tos_unit={$unit->slug}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.tos_units.0.slug', $unit->slug);
});

it('refuses array-valued query parameters on the new endpoints', function (string $url) {
    $this->getJson($url)->assertStatus(422);
})->with([
    '/api/v1/tos/deployments?suit[]=r',
    '/api/v1/tos/operations?source[]=x',
    '/api/v1/lore?tos_unit[]=x',
    '/api/v1/tos/units?search[]=x',
]);

it('runs the unit search ranking for input containing LIKE wildcards', function () {
    Unit::factory()->create(['name' => '100% Earth_Elemental']);

    // The ranking escapes `%` and `_` with ESCAPE '!'; this guards that the query stays valid on the test database.
    $this->getJson('/api/v1/tos/units?search='.urlencode('100%'))->assertOk();
    $this->getJson('/api/v1/tos/units?search=_')->assertOk();
});

it('filters TOS packages by allegiance and lists their units and store links', function () {
    $unit = Unit::factory()->create();
    $allegiance = Allegiance::factory()->create();
    $unit->allegiances()->attach($allegiance);
    $with = Package::factory()->create(['game_system' => GameSystemEnum::Tos]);
    $with->tosUnits()->attach($unit, ['quantity' => 2]);
    $with->storeLinks()->create(['store_name' => 'Wyrd', 'url' => 'https://example.com/box', 'sort_order' => 0]);
    Package::factory()->create(['game_system' => GameSystemEnum::Tos]);

    $this->getJson("/api/v1/tos/packages?allegiance={$allegiance->slug}")
        ->assertOk()
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $with->id);

    $this->getJson("/api/v1/tos/packages/{$with->slug}")
        ->assertOk()
        ->assertJsonPath('data.units.0.slug', $unit->slug)
        ->assertJsonPath('data.units.0.quantity', 2)
        ->assertJsonPath('data.store_links.0.store_name', 'Wyrd');
});

it('includes both-system packages on the Malifaux packages endpoint', function () {
    $both = Package::factory()->create(['game_system' => GameSystemEnum::Both]);

    $this->getJson('/api/v1/packages')->assertOk()->assertJsonFragment(['id' => $both->id]);
    $this->getJson("/api/v1/packages/{$both->slug}")->assertOk();
});

it('returns 404 for unknown operation and deployment slugs', function () {
    $this->getJson('/api/v1/tos/operations/nope')->assertNotFound();
    $this->getJson('/api/v1/tos/deployments/nope')->assertNotFound();
});
