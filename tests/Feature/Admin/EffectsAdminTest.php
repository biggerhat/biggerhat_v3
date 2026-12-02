<?php

use App\Enums\PermissionEnum;
use App\Models\Ability;
use App\Models\Action;
use App\Models\Trigger;
use App\Models\User;
use App\Support\Tabletop\Effects;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(\Illuminate\Foundation\Testing\RefreshDatabase::class);

beforeEach(function () {
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
    $this->admin = User::factory()->create(['email_verified_at' => now()]);
    $this->admin->assignRole(Role::firstOrCreate(['name' => 'super_admin'])->syncPermissions(Permission::all()));
});

/** The fields every ability needs, plus the effects under test. */
function abilityBody(array $effects): array
{
    return ['name' => 'Unimpeded', 'game_mode_type' => 'standard', 'costs_stone' => false, 'description' => 'This model is unaffected by severe and hazardous terrain.', 'effects' => $effects];
}

it('cleans effects to the stored shape and fills the defaults', function () {
    expect(Effects::clean(null))->toBeNull()
        ->and(Effects::clean([]))->toBeNull()
        ->and(Effects::clean([['type' => 'nonsense']]))->toBeNull()
        ->and(Effects::clean([['type' => 'hand_size', 'delta' => '1', 'applies_to' => 'self', 'junk' => 'x']]))
        ->toBe([['type' => 'hand_size', 'delta' => 1, 'applies_to' => 'self', 'stacks' => false]])
        ->and(Effects::clean([['type' => 'ignores_terrain', 'scope' => 'always', 'traits' => ['hazardous', 'severe', 'bogus']]]))
        ->toBe([['type' => 'ignores_terrain', 'traits' => ['hazardous', 'severe'], 'scope' => 'always']])
        ->and(Effects::clean([['type' => 'creates_terrain', 'radius' => 2, 'traits' => ['hazardous']]]))
        ->toBe([['type' => 'creates_terrain', 'radius' => 2.0, 'traits' => ['hazardous'], 'friendly_immune' => false]]);
});

it('saves an ability with effects and gives them back as a list', function () {
    $effects = [
        ['type' => 'ignores_terrain', 'traits' => ['severe', 'hazardous'], 'scope' => 'always'],
        ['type' => 'hand_size', 'delta' => 1, 'applies_to' => 'self', 'stacks' => false],
    ];

    $this->actingAs($this->admin)->post(route('admin.abilities.store'), abilityBody($effects))->assertRedirect(route('admin.abilities.index'));

    $ability = Ability::where('name', 'Unimpeded')->firstOrFail();
    expect($ability->effects)->toHaveCount(2)
        ->and($ability->effects[0]['traits'])->toBe(['hazardous', 'severe'])
        ->and($ability->effects[1])->toMatchArray(['type' => 'hand_size', 'delta' => 1, 'applies_to' => 'self']);

    // an edit with none clears them, and an ability with none reads as an empty list
    $this->actingAs($this->admin)->post(route('admin.abilities.update', $ability->slug), abilityBody([]))->assertRedirect();
    expect($ability->fresh()->effects)->toBe([]);
});

it('saves effects on an action and a trigger too', function () {
    $this->actingAs($this->admin)->post(route('admin.triggers.store'), [
        'name' => 'Lightfooted', 'stone_cost' => 0, 'description' => 'May ignore terrain.',
        'effects' => [['type' => 'ignores_terrain', 'traits' => ['dense'], 'scope' => 'action']],
    ])->assertRedirect();
    expect(Trigger::where('name', 'Lightfooted')->firstOrFail()->effects[0]['scope'])->toBe('action');

    $action = Action::factory()->create(['name' => 'Clamber']);
    $this->actingAs($this->admin)->post(route('admin.actions.update', $action->slug), [
        'name' => 'Clamber', 'game_mode_type' => 'standard', 'type' => $action->type->value, 'is_signature' => false, 'stone_cost' => 0,
        'description' => 'Move, ignoring models and terrain.',
        'effects' => [['type' => 'ignores_terrain', 'traits' => ['blocking', 'dense'], 'scope' => 'action']],
    ])->assertRedirect();
    expect($action->fresh()->effects[0]['traits'])->toBe(['blocking', 'dense']);
});

it('refuses effects that are not whole', function (array $effects, string $field) {
    $this->actingAs($this->admin)->post(route('admin.abilities.store'), abilityBody($effects))->assertSessionHasErrors($field);
    expect(Ability::where('name', 'Unimpeded')->exists())->toBeFalse();
})->with([
    'unknown type' => [[['type' => 'teleports']], 'effects.0.type'],
    'hand size without a change' => [[['type' => 'hand_size', 'applies_to' => 'self']], 'effects.0.delta'],
    'hand size of zero' => [[['type' => 'hand_size', 'delta' => 0, 'applies_to' => 'self']], 'effects.0.delta'],
    'hand size too large' => [[['type' => 'hand_size', 'delta' => 9, 'applies_to' => 'self']], 'effects.0.delta'],
    'hand size without a target' => [[['type' => 'hand_size', 'delta' => 1]], 'effects.0.applies_to'],
    'hand size with a bad target' => [[['type' => 'hand_size', 'delta' => 1, 'applies_to' => 'everyone']], 'effects.0.applies_to'],
    'ignores without traits' => [[['type' => 'ignores_terrain', 'scope' => 'always', 'traits' => []]], 'effects.0.traits'],
    'ignores a made-up trait' => [[['type' => 'ignores_terrain', 'scope' => 'always', 'traits' => ['sticky']]], 'effects.0.traits.0'],
    'ignores without a scope' => [[['type' => 'ignores_terrain', 'traits' => ['dense']]], 'effects.0.scope'],
    'creates without a radius' => [[['type' => 'creates_terrain', 'traits' => ['dense']]], 'effects.0.radius'],
    'creates with a huge radius' => [[['type' => 'creates_terrain', 'traits' => ['dense'], 'radius' => 40]], 'effects.0.radius'],
    'too many on one card' => [array_fill(0, 9, ['type' => 'hand_size', 'delta' => 1, 'applies_to' => 'self']), 'effects'],
]);

it('hands the admin forms the options the editor needs, and the API the effects', function () {
    foreach (['admin.abilities.create', 'admin.actions.create', 'admin.triggers.create'] as $route) {
        $this->actingAs($this->admin)->get(route($route))->assertInertia(fn ($p) => $p->where('effect_options.max', Effects::MAX_PER_CARD)->has('effect_options.types', count(Effects::TYPES)));
    }

    $ability = Ability::factory()->create(['effects' => [['type' => 'hand_size', 'delta' => -1, 'applies_to' => 'opponent']]]);
    $this->getJson("/api/v1/abilities/{$ability->slug}")->assertOk()
        ->assertJsonPath('data.effects.0.applies_to', 'opponent')
        ->assertJsonPath('data.effects.0.stacks', false);
});
