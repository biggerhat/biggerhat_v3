<?php

use App\Models\Ability;
use App\Models\Action;
use App\Models\Character;
use App\Models\Keyword;
use App\Models\Marker;
use App\Models\Miniature;
use App\Models\Token;
use App\Models\Trigger;
use App\Models\Upgrade;
use App\Models\User;
use Spatie\Permission\Models\Permission;

function releaseAdminWith(string ...$permissions): User
{
    foreach ($permissions as $p) {
        Permission::firstOrCreate(['name' => $p]);
    }

    return User::factory()->create(['email_verified_at' => now()])->givePermissionTo($permissions);
}

// --- admin index pages carry the status

it('sends release_status with each admin index row, Beta included', function (string $route, string $prop, string $model, string $permission) {
    // An upgrade's domain is random in the factory; this index lists character upgrades.
    $row = match ($model) {
        Miniature::class => $model::factory()->for(Character::factory())->beta()->create(),
        Upgrade::class => $model::factory()->beta()->create(['domain' => 'character']),
        default => $model::factory()->beta()->create(),
    };

    $rows = $this->actingAs(releaseAdminWith($permission))->get(route($route))->assertOk()->viewData('page')['props'][$prop];

    expect(collect($rows)->firstWhere('id', $row->id)['release_status'])->toBe('beta');
})->with([
    'characters' => ['admin.characters.index', 'characters', Character::class, 'view_character'],
    'keywords' => ['admin.keywords.index', 'keywords', Keyword::class, 'view_keyword'],
    'abilities' => ['admin.abilities.index', 'abilities', Ability::class, 'view_ability'],
    'actions' => ['admin.actions.index', 'actions', Action::class, 'view_action'],
    'triggers' => ['admin.triggers.index', 'triggers', Trigger::class, 'view_trigger'],
    'miniatures' => ['admin.miniatures.index', 'miniatures', Miniature::class, 'view_miniature'],
    'tokens' => ['admin.tokens.index', 'tokens', Token::class, 'view_token'],
    'markers' => ['admin.markers.index', 'markers', Marker::class, 'view_marker'],
    'upgrades' => ['admin.upgrades.index', 'upgrades', Upgrade::class, 'view_upgrade'],
]);

it('sends release_status with the crew card index', function () {
    $upgrade = Upgrade::factory()->beta()->create(['domain' => 'crew']);

    $rows = $this->actingAs(releaseAdminWith('view_crew'))->get(route('admin.crews.index'))->assertOk()->viewData('page')['props']['upgrades'];

    expect(collect($rows)->firstWhere('id', $upgrade->id)['release_status'])->toBe('beta');
});

// --- the API

it('no longer returns is_beta from the public API', function () {
    $character = Character::factory()->released()->create(['is_hidden' => false]);

    $json = $this->getJson("/api/v1/characters/{$character->slug}")->assertOk()->json('data');

    expect($json)->toHaveKey('release_status')->not->toHaveKey('is_beta');
});

it('documents the include parameter in api.json', function () {
    $doc = json_decode(file_get_contents(base_path('api.json')), true);
    $params = collect($doc['paths']['/characters']['get']['parameters'] ?? [])->pluck('name');

    expect($params)->toContain('include');
});

// --- search

it('finds Spoilers with is:spoiler', function () {
    $spoiler = Character::factory()->spoiler()->create(['is_hidden' => false, 'name' => 'Spoiler Finder', 'title' => null]);
    Miniature::factory()->for($spoiler)->create();
    $released = Character::factory()->released()->create(['is_hidden' => false, 'name' => 'Plain Finder', 'title' => null]);
    Miniature::factory()->for($released)->create();

    $props = $this->get('/advanced?is=spoiler')->assertOk()->viewData('page')['props'];

    expect(json_encode($props))->toContain('Spoiler Finder')->not->toContain('Plain Finder');
});
