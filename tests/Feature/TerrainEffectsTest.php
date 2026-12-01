<?php

use App\Models\Ability;
use App\Models\Character;
use App\Support\Tabletop\TerrainDefaults;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function modelWith(Ability ...$abilities): Character
{
    $character = Character::factory()->create();
    $character->abilities()->attach(collect($abilities)->pluck('id')->all());

    return $character->load('abilities');
}

it('reads the terrain an ability always ignores from its flag, not its name', function () {
    $ability = Ability::factory()->create([
        'name' => 'Walks the Wild',
        'description' => 'Moves freely.',
        'effects' => [['type' => 'ignores_terrain', 'traits' => ['dense', 'hazardous'], 'scope' => 'always']],
    ]);

    expect(TerrainDefaults::for(modelWith($ability)))->toBe(['dense', 'hazardous']);
});

it('does not make a one-activation or one-action ignore a default', function () {
    $ability = Ability::factory()->create(['name' => 'Breakneck Pace', 'effects' => [
        ['type' => 'ignores_terrain', 'traits' => ['severe'], 'scope' => 'activation'],
        ['type' => 'ignores_terrain', 'traits' => ['dense'], 'scope' => 'action'],
    ]]);

    expect(TerrainDefaults::for(modelWith($ability)))->toBe([]);
});

it('falls back to the text of Unimpeded until the ability is flagged, and the flag wins once it is', function () {
    $unflagged = Ability::factory()->create(['name' => 'Unimpeded', 'description' => 'This model is unaffected by severe and hazardous terrain.']);
    expect(TerrainDefaults::for(modelWith($unflagged)))->toBe(['hazardous', 'severe']);

    $unflagged->update(['effects' => [['type' => 'ignores_terrain', 'traits' => ['severe'], 'scope' => 'always']]]);
    expect(TerrainDefaults::for(modelWith($unflagged->fresh())))->toBe(['severe']);
});

it('only reads a plain, unconditional sentence as always ignored', function (string $text, array $traits) {
    expect(TerrainDefaults::alwaysIgnored($text))->toBe($traits);
})->with([
    'unimpeded' => ['This model is unaffected by severe and hazardous terrain.', ['hazardous', 'severe']],
    'with a movement clause' => ['This model is unaffected by severe and hazardous terrain and may move through other models.', ['hazardous', 'severe']],
    'during an activation' => ['During this model\'s activation, increase its Sp by +2, and it is unaffected by severe terrain.', []],
    'conditional' => ['This model is unaffected by severe terrain while it has a Burning token.', []],
    'an aura for others' => ['The area within 2" of this model is hazardous terrain. Friendly models are unaffected by this terrain.', []],
    'damage, not terrain' => ['Reduce damage dealt to this model by 1.', []],
]);

it('lists what it would flag and saves only with --write', function () {
    Ability::factory()->create(['name' => 'Towering Figure', 'description' => 'This model is unaffected by severe and hazardous terrain and may move through other models.']);
    Ability::factory()->create(['name' => 'Breakneck Pace', 'description' => 'During this model\'s activation, it is unaffected by severe terrain.']);
    Ability::factory()->create(['name' => 'Already Done', 'description' => 'This model is unaffected by dense terrain.', 'effects' => [['type' => 'ignores_terrain', 'traits' => ['blocking'], 'scope' => 'always']]]);

    $this->artisan('effects:backfill-terrain')->expectsOutputToContain('Would flag 1 abilities')->assertSuccessful();
    expect(Ability::where('name', 'Towering Figure')->first()->effects)->toBe([]);

    $this->artisan('effects:backfill-terrain', ['--write' => true])->assertSuccessful();
    expect(Ability::where('name', 'Towering Figure')->first()->effects)->toMatchArray([['type' => 'ignores_terrain', 'traits' => ['hazardous', 'severe'], 'scope' => 'always']])
        ->and(Ability::where('name', 'Breakneck Pace')->first()->effects)->toBe([])
        ->and(Ability::where('name', 'Already Done')->first()->effects[0]['traits'])->toBe(['blocking']);
});
