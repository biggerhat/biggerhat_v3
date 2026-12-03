<?php

use App\Enums\GameSystemEnum;
use App\Models\Lore;
use App\Models\Package;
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
