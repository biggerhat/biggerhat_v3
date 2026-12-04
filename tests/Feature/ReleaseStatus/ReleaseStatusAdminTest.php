<?php

use App\Enums\PermissionEnum;
use App\Enums\ReleaseStatusEnum;
use App\Events\ReleaseStatusChanged;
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
use Illuminate\Support\Facades\Event;
use Spatie\Activitylog\Models\Activity;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
});

function releaseManager(array $extra = []): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo([PermissionEnum::ManageReleaseStatus->value, PermissionEnum::ViewKeyword->value, PermissionEnum::EditKeyword->value, ...$extra]);

    return $user;
}

function releaseSuperAdmin(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->assignRole(Role::firstOrCreate(['name' => 'super_admin'])->syncPermissions(Permission::all()));

    return $user;
}

function setStatus(string $type, int $id, ReleaseStatusEnum $status, array $extra = [])
{
    return test()->post(route('admin.release_status.update', ['type' => $type, 'id' => $id]), ['status' => $status->value, ...$extra]);
}

// --- who may do it

it('keeps the release status screens behind manage_release_status', function () {
    $keyword = Keyword::factory()->beta()->create();
    $editor = User::factory()->create(['email_verified_at' => now()]);
    $editor->givePermissionTo([PermissionEnum::ViewKeyword->value, PermissionEnum::EditKeyword->value]);

    $this->actingAs($editor);
    $this->get(route('admin.release_status.index'))->assertForbidden();
    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Released)->assertForbidden();
    $this->post(route('admin.release_status.bulk'), ['status' => 'released', 'items' => [['type' => 'keyword', 'id' => $keyword->id]]])->assertForbidden();
    $this->getJson(route('admin.release_status.dependencies', ['type' => 'keyword', 'id' => $keyword->id]))->assertForbidden();

    expect($keyword->fresh()->release_status)->toBe(ReleaseStatusEnum::Beta);
});

it('turns away guests', function () {
    $keyword = Keyword::factory()->beta()->create();

    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Released)->assertRedirect();
    expect($keyword->fresh()->release_status)->toBe(ReleaseStatusEnum::Beta);
});

it('404s a type that is not release content', function () {
    $this->actingAs(releaseManager())->post('/admin/release-status/scheme/1', ['status' => 'released'])->assertNotFound();
});

// --- single changes

it('moves an item forward, stamps released_at, logs it and fires an event', function () {
    Event::fake([ReleaseStatusChanged::class]);
    $keyword = Keyword::factory()->beta()->create();
    $manager = releaseManager();

    $this->actingAs($manager);
    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Spoiler)->assertRedirect();
    expect($keyword->fresh()->release_status)->toBe(ReleaseStatusEnum::Spoiler)->and($keyword->fresh()->released_at)->toBeNull();

    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Released, ['note' => 'Book is out'])->assertRedirect();
    $fresh = $keyword->fresh();
    expect($fresh->release_status)->toBe(ReleaseStatusEnum::Released)->and($fresh->released_at)->not->toBeNull();

    $log = Activity::query()->where('log_name', 'release_status')->latest('id')->first();
    expect($log->causer_id)->toBe($manager->id)
        ->and($log->subject_id)->toBe($keyword->id)
        ->and($log->properties['from'])->toBe('spoiler')
        ->and($log->properties['to'])->toBe('released')
        ->and($log->properties['note'])->toBe('Book is out');
    Event::assertDispatchedTimes(ReleaseStatusChanged::class, 2);
});

it('refuses a move backwards and leaves the item alone', function (ReleaseStatusEnum $from, ReleaseStatusEnum $to) {
    Event::fake([ReleaseStatusChanged::class]);
    $keyword = Keyword::factory()->create(['release_status' => $from]);

    $this->actingAs(releaseManager());
    setStatus('keyword', $keyword->id, $to)->assertRedirect()->assertSessionHas('message');

    expect($keyword->fresh()->release_status)->toBe($from);
    Event::assertNotDispatched(ReleaseStatusChanged::class);
})->with([
    'spoiler to beta' => [ReleaseStatusEnum::Spoiler, ReleaseStatusEnum::Beta],
    'released to spoiler' => [ReleaseStatusEnum::Released, ReleaseStatusEnum::Spoiler],
]);

it('treats asking for the current status as nothing to do', function () {
    Event::fake([ReleaseStatusChanged::class]);
    $keyword = Keyword::factory()->spoiler()->create();

    $this->actingAs(releaseManager());
    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Spoiler)->assertRedirect();

    Event::assertNotDispatched(ReleaseStatusChanged::class);
    expect(Activity::where('log_name', 'release_status')->count())->toBe(0);
});

it('survives an item that was deleted while the page was open', function () {
    $this->actingAs(releaseManager());

    setStatus('keyword', 999999, ReleaseStatusEnum::Released)->assertRedirect();
});

it('lets only a super admin withdraw a Released item, and only with a note', function () {
    $keyword = Keyword::factory()->released()->create();

    $this->actingAs(releaseManager());
    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Beta, ['note' => 'oops'])->assertRedirect();
    expect($keyword->fresh()->release_status)->toBe(ReleaseStatusEnum::Released);

    $this->actingAs(releaseSuperAdmin());
    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Beta)->assertRedirect();
    expect($keyword->fresh()->release_status)->toBe(ReleaseStatusEnum::Released);

    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Beta, ['note' => 'Released by mistake'])->assertRedirect();
    $fresh = $keyword->fresh();
    expect($fresh->release_status)->toBe(ReleaseStatusEnum::Beta)->and($fresh->released_at)->toBeNull();
    expect(Activity::where('log_name', 'release_status')->latest('id')->first()->properties['withdraw'])->toBeTrue();
});

it('validates the status', function () {
    $keyword = Keyword::factory()->beta()->create();

    $this->actingAs(releaseManager());
    setStatus('keyword', $keyword->id, ReleaseStatusEnum::Released, ['status' => 'nonsense'])->assertSessionHasErrors('status');
});

it('works for every kind of content', function (string $type, string $model) {
    $row = $model === Miniature::class
        ? Miniature::factory()->for(Character::factory())->beta()->create()
        : $model::factory()->beta()->create();

    $this->actingAs(releaseManager());
    setStatus($type, $row->id, ReleaseStatusEnum::Released)->assertRedirect();

    expect($row->fresh()->release_status)->toBe(ReleaseStatusEnum::Released);
})->with([
    ['character', Character::class], ['miniature', Miniature::class], ['keyword', Keyword::class], ['ability', Ability::class],
    ['action', Action::class], ['trigger', Trigger::class], ['upgrade', Upgrade::class], ['token', Token::class], ['marker', Marker::class],
]);

// --- dependencies

function betaCharacterWithEverything(): Character
{
    $character = Character::factory()->beta()->create();
    $miniature = Miniature::factory()->for($character)->beta()->create();
    $ability = Ability::factory()->beta()->create();
    $action = Action::factory()->beta()->create();
    $trigger = Trigger::factory()->beta()->create();
    $keyword = Keyword::factory()->beta()->create();
    $token = Token::factory()->beta()->create();
    $marker = Marker::factory()->beta()->create();
    $upgrade = Upgrade::factory()->beta()->create();
    $already = Keyword::factory()->released()->create();

    $character->abilities()->attach($ability);
    $character->actions()->attach($action);
    $action->triggers()->attach($trigger);
    $character->keywords()->attach([$keyword->id, $already->id]);
    $character->tokens()->attach($token);
    $character->markers()->attach($marker);
    $character->upgrades()->attach($upgrade);

    return $character;
}

it('lists what a character brings along that is less released than the target', function () {
    $character = betaCharacterWithEverything();

    $this->actingAs(releaseManager());
    $items = $this->getJson(route('admin.release_status.dependencies', ['type' => 'character', 'id' => $character->id, 'status' => 'released']))
        ->assertOk()->json('items');

    expect(collect($items)->pluck('type')->sort()->values()->all())
        ->toBe(['ability', 'action', 'keyword', 'marker', 'miniature', 'token', 'trigger', 'upgrade']);
});

it('lists nothing already at or past the target', function () {
    $character = Character::factory()->beta()->create();
    $character->keywords()->attach(Keyword::factory()->spoiler()->create());

    $this->actingAs(releaseManager());
    $this->getJson(route('admin.release_status.dependencies', ['type' => 'character', 'id' => $character->id, 'status' => 'spoiler']))
        ->assertOk()->assertJsonCount(0, 'items');
});

it('promotes a character with everything it needs in one go', function () {
    $character = betaCharacterWithEverything();

    $this->actingAs(releaseManager());
    setStatus('character', $character->id, ReleaseStatusEnum::Released, ['with_dependencies' => true])->assertRedirect();

    foreach ([Character::class, Miniature::class, Ability::class, Action::class, Trigger::class, Keyword::class, Token::class, Marker::class, Upgrade::class] as $model) {
        expect($model::withAllReleaseStatuses()->where('release_status', '!=', 'released')->count())->toBe(0, $model);
    }
});

it('moves only the character when dependencies are not asked for', function () {
    $character = betaCharacterWithEverything();

    $this->actingAs(releaseManager());
    setStatus('character', $character->id, ReleaseStatusEnum::Released)->assertRedirect();

    expect($character->fresh()->release_status)->toBe(ReleaseStatusEnum::Released)
        ->and(Ability::withAllReleaseStatuses()->where('release_status', 'beta')->count())->toBe(1);
});

// --- bulk

it('moves several items of different kinds, skipping the ones that cannot move', function () {
    $beta = Keyword::factory()->beta()->create();
    $spoiler = Ability::factory()->spoiler()->create();
    $released = Token::factory()->released()->create();

    $this->actingAs(releaseManager());
    $this->post(route('admin.release_status.bulk'), [
        'status' => 'released',
        'items' => [['type' => 'keyword', 'id' => $beta->id], ['type' => 'ability', 'id' => $spoiler->id], ['type' => 'token', 'id' => $released->id]],
    ])->assertRedirect()->assertSessionHas('message', fn ($m) => str_contains($m, 'Moved 2 items to Released'));

    expect($beta->fresh()->release_status)->toBe(ReleaseStatusEnum::Released)
        ->and($spoiler->fresh()->release_status)->toBe(ReleaseStatusEnum::Released)
        ->and($released->fresh()->release_status)->toBe(ReleaseStatusEnum::Released);
});

it('does not move an item twice when bulk and dependencies overlap', function () {
    $character = Character::factory()->beta()->create();
    $keyword = Keyword::factory()->beta()->create();
    $character->keywords()->attach($keyword);

    $this->actingAs(releaseManager());
    $this->post(route('admin.release_status.bulk'), [
        'status' => 'released', 'with_dependencies' => true,
        'items' => [['type' => 'character', 'id' => $character->id], ['type' => 'keyword', 'id' => $keyword->id]],
    ])->assertRedirect();

    expect(Activity::where('log_name', 'release_status')->count())->toBe(2);
});

it('rejects a bulk request with no items or an unknown type', function () {
    $this->actingAs(releaseManager());

    $this->post(route('admin.release_status.bulk'), ['status' => 'released', 'items' => []])->assertSessionHasErrors('items');
    $this->post(route('admin.release_status.bulk'), ['status' => 'released', 'items' => [['type' => 'scheme', 'id' => 1]]])->assertSessionHasErrors('items.0.type');
});

// --- the list

it('lists only unreleased content and filters it', function () {
    Keyword::factory()->released()->create(['name' => 'Released One']);
    Keyword::factory()->beta()->create(['name' => 'Beta One']);
    Ability::factory()->spoiler()->create(['name' => 'Spoiler One']);

    $this->actingAs(releaseManager());

    $names = fn ($query = []) => collect($this->get(route('admin.release_status.index', $query))->assertOk()->viewData('page')['props']['items'])->pluck('name')->sort()->values()->all();

    expect($names())->toBe(['Beta One', 'Spoiler One'])
        ->and($names(['status' => 'beta']))->toBe(['Beta One'])
        ->and($names(['type' => 'ability']))->toBe(['Spoiler One'])
        ->and($names(['q' => 'spoil']))->toBe(['Spoiler One']);
});

// --- starting status on create

it('lets someone who manages release status create an item as Beta or Spoiler', function () {
    $this->actingAs(releaseManager());

    $this->post(route('admin.keywords.store'), ['name' => 'Fresh', 'game_mode_type' => 'standard', 'release_status' => 'beta'])->assertRedirect();

    expect(Keyword::withAllReleaseStatuses()->where('name', 'Fresh')->first()->release_status)->toBe(ReleaseStatusEnum::Beta);
});

it('creates Released when the editor may not manage release status', function () {
    $editor = User::factory()->create(['email_verified_at' => now()]);
    $editor->givePermissionTo([PermissionEnum::ViewKeyword->value, PermissionEnum::EditKeyword->value]);

    $this->actingAs($editor)->post(route('admin.keywords.store'), ['name' => 'Sneaky', 'game_mode_type' => 'standard', 'release_status' => 'beta'])->assertRedirect();

    expect(Keyword::withAllReleaseStatuses()->where('name', 'Sneaky')->first()->release_status)->toBe(ReleaseStatusEnum::Released);
});

it('ignores release_status on a plain update', function () {
    $keyword = Keyword::factory()->beta()->create(['name' => 'Same']);

    $this->actingAs(releaseManager())
        ->post(route('admin.keywords.update', $keyword), ['name' => 'Renamed', 'game_mode_type' => 'standard', 'release_status' => 'released'])
        ->assertRedirect();

    expect($keyword->fresh()->name)->toBe('Renamed')->and($keyword->fresh()->release_status)->toBe(ReleaseStatusEnum::Beta);
});

it('leaves a character\'s parts alone when the character itself cannot make the move', function () {
    $character = Character::factory()->released()->create();
    $ability = Ability::factory()->beta()->create();
    $character->abilities()->attach($ability);

    $this->actingAs(releaseManager());
    $this->post(route('admin.release_status.bulk'), [
        'status' => 'spoiler', 'with_dependencies' => true, 'items' => [['type' => 'character', 'id' => $character->id]],
    ])->assertRedirect();

    expect($character->fresh()->release_status)->toBe(ReleaseStatusEnum::Released)
        ->and($ability->fresh()->release_status)->toBe(ReleaseStatusEnum::Beta);
});

it('still brings a Spoiler character\'s Beta parts up to Spoiler', function () {
    $character = Character::factory()->spoiler()->create();
    $ability = Ability::factory()->beta()->create();
    $character->abilities()->attach($ability);

    $this->actingAs(releaseManager());
    $this->post(route('admin.release_status.bulk'), [
        'status' => 'spoiler', 'with_dependencies' => true, 'items' => [['type' => 'character', 'id' => $character->id]],
    ])->assertRedirect();

    expect($ability->fresh()->release_status)->toBe(ReleaseStatusEnum::Spoiler);
});

it('only links an item to its edit page for someone who may open it', function () {
    $keyword = Keyword::factory()->beta()->create(['name' => 'Linked Kw']);

    $url = fn (User $user) => collect($this->actingAs($user)->get(route('admin.release_status.index'))->assertOk()->viewData('page')['props']['items'])
        ->firstWhere('id', $keyword->id)['edit_url'];

    // Can open the admin area and manage release status, but not view keywords.
    $manageOnly = User::factory()->create(['email_verified_at' => now()]);
    $manageOnly->givePermissionTo([PermissionEnum::ManageReleaseStatus->value, PermissionEnum::ViewScheme->value]);

    expect($url($manageOnly))->toBeNull()
        ->and($url(releaseManager()))->toBe(route('admin.keywords.edit', $keyword->slug));
});
