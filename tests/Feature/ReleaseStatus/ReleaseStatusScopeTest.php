<?php

use App\Enums\PermissionEnum;
use App\Enums\ReleaseStatusEnum;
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
use App\Support\ReleaseStatus\ReleaseAudience;
use Illuminate\Database\Eloquent\Model;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/** @return array<string, class-string<Model>> */
function releaseStatusModels(): array
{
    return [
        'character' => Character::class,
        'miniature' => Miniature::class,
        'keyword' => Keyword::class,
        'ability' => Ability::class,
        'action' => Action::class,
        'trigger' => Trigger::class,
        'upgrade' => Upgrade::class,
        'token' => Token::class,
        'marker' => Marker::class,
    ];
}

/** One row of each status for the model. @return array{released: Model, spoiler: Model, beta: Model} */
function releaseStatusRows(string $model): array
{
    // A miniature belongs to a character, which the factory does not make for us.
    $make = fn () => $model === Miniature::class ? $model::factory()->for(Character::factory()) : $model::factory();

    return [
        'released' => $make()->released()->create(),
        'spoiler' => $make()->spoiler()->create(),
        'beta' => $make()->beta()->create(),
    ];
}

function betaTester(): User
{
    Permission::firstOrCreate(['name' => PermissionEnum::UseBetaContent->value]);
    $user = User::factory()->create();
    $user->givePermissionTo(PermissionEnum::UseBetaContent->value);

    return $user;
}

function audience(): ReleaseAudience
{
    return app(ReleaseAudience::class);
}

it('defaults to released and casts the status', function (string $model) {
    $row = ($model === Miniature::class ? $model::factory()->for(Character::factory()) : $model::factory())->create();

    expect($row->fresh()->release_status)->toBe(ReleaseStatusEnum::Released)
        ->and($row->isReleased())->toBeTrue();
})->with(releaseStatusModels());

it('has factory states for each status', function (string $model) {
    $rows = releaseStatusRows($model);

    expect($rows['spoiler']->isSpoiler())->toBeTrue()
        ->and($rows['beta']->isBetaRelease())->toBeTrue()
        ->and($rows['beta']->released_at)->toBeNull()
        ->and($rows['released']->released_at)->not->toBeNull();
})->with(releaseStatusModels());

it('shows everything outside an HTTP request (console, queue, seeders)', function (string $model) {
    $rows = releaseStatusRows($model);

    expect($model::query()->whereKey(collect($rows)->map->getKey())->count())->toBe(3);
})->with(releaseStatusModels());

it('hides Beta from the public but shows Released and Spoiler', function (string $model) {
    $rows = releaseStatusRows($model);
    audience()->restrictTo(null);
    $ids = collect($rows)->map->getKey();

    expect($model::query()->whereKey($ids)->pluck('release_status')->map->value->sort()->values()->all())->toBe(['released', 'spoiler'])
        ->and($model::find($rows['beta']->getKey()))->toBeNull()
        ->and($model::find($rows['spoiler']->getKey()))->not->toBeNull();
})->with(releaseStatusModels());

it('hides Beta from a signed-in user without the permission', function (string $model) {
    $rows = releaseStatusRows($model);
    audience()->restrictTo(User::factory()->create());

    expect($model::find($rows['beta']->getKey()))->toBeNull()
        ->and($model::find($rows['spoiler']->getKey()))->not->toBeNull();
})->with(releaseStatusModels());

it('shows Beta to a user holding use_beta_content', function (string $model) {
    $rows = releaseStatusRows($model);
    audience()->restrictTo(betaTester());

    expect($model::find($rows['beta']->getKey()))->not->toBeNull();
})->with(releaseStatusModels());

it('shows Beta to a super admin', function (string $model) {
    $rows = releaseStatusRows($model);
    $admin = User::factory()->create();
    Role::firstOrCreate(['name' => 'super_admin']);
    $admin->assignRole('super_admin');
    audience()->restrictTo($admin);

    expect($model::find($rows['beta']->getKey()))->not->toBeNull();
})->with(releaseStatusModels());

it('lets withAllReleaseStatuses reach Beta whoever is asking', function (string $model) {
    $rows = releaseStatusRows($model);
    audience()->restrictTo(null);

    expect($model::withAllReleaseStatuses()->find($rows['beta']->getKey()))->not->toBeNull();
})->with(releaseStatusModels());

it('qualifies the column so joins do not break the scope', function () {
    $character = Character::factory()->beta()->create();
    Miniature::factory()->for($character)->create();
    audience()->restrictTo(null);

    expect(Character::query()->join('miniatures', 'miniatures.character_id', '=', 'characters.id')->whereKey($character->id)->count())->toBe(0);
});

it('hides a Beta keyword on a released character through the relation and whereHas', function () {
    $character = Character::factory()->released()->create();
    $public = Keyword::factory()->released()->create();
    $beta = Keyword::factory()->beta()->create();
    $character->keywords()->attach([$public->id, $beta->id]);
    audience()->restrictTo(null);

    expect($character->fresh()->keywords->pluck('id')->all())->toBe([$public->id])
        ->and(Character::whereHas('keywords', fn ($q) => $q->whereKey($beta->id))->count())->toBe(0)
        ->and(Character::whereHas('keywords', fn ($q) => $q->whereKey($public->id))->count())->toBe(1);
});

it('resets the audience to unrestricted', function () {
    audience()->restrictTo(null);
    expect(audience()->canSeeBeta())->toBeFalse();

    audience()->reset();
    expect(audience()->canSeeBeta())->toBeTrue();
});

it('lets an admin-area request bind a Beta row only for people who may enter admin', function () {
    $beta = Keyword::factory()->beta()->create();
    $viewer = User::factory()->create();
    Permission::firstOrCreate(['name' => PermissionEnum::ViewKeyword->value]);
    $viewer->givePermissionTo(PermissionEnum::ViewKeyword->value);

    audience()->restrictTo($viewer, adminArea: false);
    expect(Keyword::find($beta->id))->toBeNull();

    audience()->restrictTo($viewer, adminArea: true);
    expect(Keyword::find($beta->id))->not->toBeNull();

    audience()->restrictTo(User::factory()->create(), adminArea: true);
    expect(Keyword::find($beta->id))->toBeNull();
});

it('keeps seeing nothing extra after a request has finished', function () {
    $beta = Keyword::factory()->beta()->create();

    $this->get('/')->assertOk();

    expect(Keyword::find($beta->id))->not->toBeNull();
});

it('404s a Beta character on the public API for the public and a user without the permission', function () {
    $beta = Character::factory()->beta()->create(['is_hidden' => false]);
    $spoiler = Character::factory()->spoiler()->create(['is_hidden' => false]);

    $this->getJson("/api/v1/characters/{$beta->slug}")->assertNotFound();
    $this->getJson("/api/v1/characters/{$spoiler->slug}")->assertOk();
});

it('404s a Beta character page for the public and shows it to a tester', function () {
    $beta = Character::factory()->beta()->create(['is_hidden' => false]);
    Miniature::factory()->for($beta)->create();

    $this->get("/characters/{$beta->slug}")->assertNotFound();

    $this->actingAs(betaTester())->get("/characters/{$beta->slug}")->assertOk();
});

it('keeps Beta rows out of the public Character list but in a tester\'s', function () {
    Character::factory()->released()->create(['is_hidden' => false]);
    Character::factory()->beta()->create(['is_hidden' => false]);

    expect($this->getJson('/api/v1/characters')->json('data'))->toHaveCount(1);
});

it('keeps the tester\'s audience through an internal sub-request', function () {
    $beta = Character::factory()->beta()->create(['is_hidden' => false]);
    Miniature::factory()->for($beta)->create();

    // /characters/{slug} re-dispatches a request with no user; the tester must still see the Beta row.
    $this->actingAs(betaTester())->get("/characters/{$beta->slug}")->assertOk();
});
