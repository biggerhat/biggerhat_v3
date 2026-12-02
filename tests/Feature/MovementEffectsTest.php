<?php

use App\Console\Commands\BackfillMovementEffects;
use App\Enums\PermissionEnum;
use App\Models\Ability;
use App\Models\Character;
use App\Models\User;
use App\Support\Tabletop\CardEffects;
use App\Support\Tabletop\Effects;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

function movementBody(array $effects): array
{
    return ['name' => 'Charger', 'game_mode_type' => 'standard', 'costs_stone' => false, 'description' => 'Fast.', 'effects' => $effects];
}

function adminUser(): User
{
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin'])->syncPermissions(Permission::all()));

    return $admin;
}

it('cleans speed and movement effects to the stored shape', function () {
    expect(Effects::clean([['type' => 'speed', 'delta' => '2', 'scope' => 'action', 'during' => 'charge', 'junk' => 1]]))
        ->toBe([['type' => 'speed', 'delta' => 2, 'scope' => 'action', 'during' => 'charge']])
        ->and(Effects::clean([['type' => 'speed', 'delta' => 1, 'scope' => 'always']]))
        ->toBe([['type' => 'speed', 'delta' => 1, 'scope' => 'always', 'during' => 'both']])
        ->and(Effects::clean([['type' => 'ignores_movement', 'scope' => 'always', 'passes' => ['vertical', 'bogus', 'models']]]))
        ->toBe([['type' => 'ignores_movement', 'passes' => ['models', 'vertical'], 'scope' => 'always']]);
});

it('validates speed and movement effects in the admin', function (array $effect, bool $valid) {
    $response = $this->actingAs(adminUser())->post(route('admin.abilities.store'), movementBody([$effect]));
    $valid ? $response->assertSessionDoesntHaveErrors() : $response->assertSessionHasErrors();
})->with([
    'plus two on a charge' => [['type' => 'speed', 'delta' => 2, 'scope' => 'action', 'during' => 'charge'], true],
    'minus four' => [['type' => 'speed', 'delta' => -4, 'scope' => 'always', 'during' => 'both'], true],
    'five is too much' => [['type' => 'speed', 'delta' => 5, 'scope' => 'always', 'during' => 'both'], false],
    'zero does nothing' => [['type' => 'speed', 'delta' => 0, 'scope' => 'always', 'during' => 'both'], false],
    'no scope' => [['type' => 'speed', 'delta' => 1, 'during' => 'both'], false],
    'unknown during' => [['type' => 'speed', 'delta' => 1, 'scope' => 'always', 'during' => 'sometimes'], false],
    'hand size still stops at three' => [['type' => 'hand_size', 'delta' => 4, 'applies_to' => 'self'], false],
    'passes models' => [['type' => 'ignores_movement', 'passes' => ['models'], 'scope' => 'activation'], true],
    'passes nothing' => [['type' => 'ignores_movement', 'passes' => [], 'scope' => 'activation'], false],
    'passes something unknown' => [['type' => 'ignores_movement', 'passes' => ['walls'], 'scope' => 'activation'], false],
]);

it('puts speed and passes effects on the move list, always-on ones applied without asking', function () {
    $ability = Ability::factory()->create(['name' => 'Charger', 'effects' => [
        ['type' => 'speed', 'delta' => 2, 'scope' => 'action', 'during' => 'charge'],
        ['type' => 'speed', 'delta' => 1, 'scope' => 'always', 'during' => 'both'],
        ['type' => 'ignores_movement', 'passes' => ['models', 'vertical'], 'scope' => 'always'],
        ['type' => 'ignores_terrain', 'traits' => ['severe'], 'scope' => 'activation'],
        ['type' => 'ignores_terrain', 'traits' => ['dense'], 'scope' => 'always'],
    ]]);
    $character = Character::factory()->create();
    $character->abilities()->attach($ability->id);
    $character->load(CardEffects::with());

    $moves = CardEffects::for($character)['moves'];

    expect($moves)->toHaveCount(4)
        ->and($moves[0])->toMatchArray(['speed' => 2, 'during' => 'charge', 'scope' => 'action', 'auto' => false, 'source' => 'Charger'])
        ->and($moves[1])->toMatchArray(['speed' => 1, 'during' => 'both', 'auto' => true])
        ->and($moves[2])->toMatchArray(['speed' => 0, 'passes' => ['models', 'vertical'], 'auto' => true])
        ->and($moves[3])->toMatchArray(['traits' => ['severe'], 'speed' => 0, 'auto' => false]);
});

it('reads the plain movement sentences and leaves the rest to a person', function (string $name, string $text, array $expected) {
    expect(BackfillMovementEffects::effectsFor($name, $text))->toBe($expected);
})->with([
    'linked grid' => ['Linked Grid', 'This model gains +1 Sp.', [['type' => 'speed', 'delta' => 1, 'scope' => 'always', 'during' => 'both']]],
    'breakneck pace' => ['Breakneck Pace', 'During this model’s activation, increase its Sp by +2, and it is unaffected by severe terrain.', [
        ['type' => 'speed', 'delta' => 2, 'scope' => 'activation', 'during' => 'both'],
        ['type' => 'ignores_terrain', 'traits' => ['severe'], 'scope' => 'activation'],
    ]],
    'flight' => ['Flight', 'This model ignores terrain and other models while moving.', [['type' => 'ignores_movement', 'passes' => ['models', 'vertical'], 'scope' => 'always']]],
    'expert climber' => ['Expert Climber', 'Once per activation. This model may ignore vertical distance while resolving the Walk or Charge action.', [['type' => 'ignores_movement', 'passes' => ['vertical'], 'scope' => 'activation']]],
    'conditional speed' => ['Weightless Soul', 'This model has +2 Sp and may not be moved by enemy effects. If this model is not a master, discard this upgrade.', []],
    'an aura' => ['Take It Easy', 'Enemy models that activate within 6" suffer -2 Sp until the end of their activation.', []],
]);

it('lists what it would flag and saves only with --write', function () {
    Ability::factory()->create(['name' => 'Linked Grid', 'description' => 'This model gains +1 Sp.']);
    Ability::factory()->create(['name' => 'Weightless Soul', 'description' => 'This model has +2 Sp and may not be moved by enemy effects.']);

    $this->artisan('effects:backfill-movement')->expectsOutputToContain('Would flag 1 abilities')->expectsOutputToContain('Weightless Soul')->assertSuccessful();
    expect(Ability::where('name', 'Linked Grid')->first()->effects)->toBe([]);

    $this->artisan('effects:backfill-movement', ['--write' => true])->assertSuccessful();
    expect(Ability::where('name', 'Linked Grid')->first()->effects)->toBe([['type' => 'speed', 'delta' => 1, 'scope' => 'always', 'during' => 'both']]);
});

test('a card offers its hand-size effects for the practice deck, from abilities only', function () {
    $ability = Ability::factory()->create(['name' => 'Arcane Reservoir', 'effects' => [
        ['type' => 'hand_size', 'delta' => 1, 'applies_to' => 'self', 'stacks' => false],
        ['type' => 'ignores_terrain', 'traits' => ['dense'], 'scope' => 'always'],
    ]]);
    $character = Character::factory()->create();
    $character->abilities()->attach($ability->id);
    $character->load(CardEffects::with());

    expect(CardEffects::handSize($character))->toBe([['delta' => 1, 'applies_to' => 'self', 'stacks' => false]])
        ->and(CardEffects::handSize(Character::factory()->create()->load(CardEffects::with())))->toBe([]);
});
