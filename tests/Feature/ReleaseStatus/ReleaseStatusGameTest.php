<?php

use App\Enums\GameStatusEnum;
use App\Enums\ReleaseStatusEnum;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\GamePlayer;
use App\Models\User;
use App\Services\ReleaseStatus\ReleaseStatusTransitioner;
use App\Support\Stats\PlayedGames;

function releaseGame(User $creator, array $users = [], bool $solo = true): Game
{
    $game = Game::factory()->create(['creator_id' => $creator->id, 'status' => GameStatusEnum::CrewSelect, 'is_solo' => $solo]);
    GamePlayer::factory()->for($game, 'game')->create(['user_id' => $creator->id, 'slot' => 1, 'faction' => 'guild']);
    GamePlayer::factory()->for($game, 'game')->create(['user_id' => $users[0]->id ?? null, 'slot' => 2, 'opponent_name' => 'Opponent', 'faction' => 'guild']);

    return $game;
}

function releaseBuild(User $owner, string $state = 'released', array $hires = []): CrewBuild
{
    $master = Character::factory()->{$state}()->create(['station' => 'master', 'faction' => 'guild', 'is_hidden' => false]);

    return CrewBuild::factory()->create(['user_id' => $owner->id, 'faction' => 'guild', 'master_id' => $master->id, 'crew_data' => array_map(fn ($h) => $h->id, $hires)]);
}

function submitCrew(User $as, Game $game, CrewBuild $build, int $slot = 1)
{
    return test()->actingAs($as)->postJson(route('games.setup.crew', $game->uuid), ['crew_build_id' => $build->id, 'slot' => $slot]);
}

// --- the game's label

it('labels a game by the cards on its crews', function (string $state, ReleaseStatusEnum $expected) {
    $creator = betaTester();
    $game = releaseGame($creator);

    submitCrew($creator, $game, releaseBuild($creator, $state))->assertOk();

    expect($game->fresh()->releaseStatus())->toBe($expected);
})->with([
    ['released', ReleaseStatusEnum::Released],
    ['spoiler', ReleaseStatusEnum::Spoiler],
    ['beta', ReleaseStatusEnum::Beta],
]);

it('lets anyone play a Spoiler crew', function () {
    $user = User::factory()->create();
    $game = releaseGame($user);

    submitCrew($user, $game, releaseBuild($user, 'spoiler'))->assertOk();

    expect($game->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler);
});

it('does not let someone without beta access bring a Beta crew', function () {
    $user = User::factory()->create();
    $game = releaseGame($user);
    $build = releaseBuild($user, 'beta');

    submitCrew($user, $game, $build)->assertForbidden();

    expect($game->players()->where('slot', 1)->first()->crew_build_id)->toBeNull();
});

it('does not let a Beta crew into a game with an opponent who has no beta access', function () {
    $tester = betaTester();
    $opponent = User::factory()->create(['name' => 'Pat']);
    $game = releaseGame($tester, [$opponent], solo: false);

    submitCrew($tester, $game, releaseBuild($tester, 'beta'))->assertUnprocessable()->assertJsonPath('error', fn ($e) => str_contains($e, 'Pat'));
    expect($game->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released);

    $opponent->givePermissionTo(App\Enums\PermissionEnum::UseBetaContent->value);
    submitCrew($tester, $game, releaseBuild($tester, 'beta'))->assertOk();
});

it('relabels games when a card is promoted', function () {
    $creator = betaTester();
    $game = releaseGame($creator);
    $build = releaseBuild($creator, 'beta');
    submitCrew($creator, $game, $build)->assertOk();
    expect($game->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Beta);

    $admin = User::factory()->create();
    app(ReleaseStatusTransitioner::class)->change('character', $build->master_id, ReleaseStatusEnum::Spoiler, $admin);
    expect($game->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Spoiler);

    app(ReleaseStatusTransitioner::class)->change('character', $build->master_id, ReleaseStatusEnum::Released, $admin);
    expect($game->fresh()->releaseStatus())->toBe(ReleaseStatusEnum::Released);
});

// --- who can see a Beta game

it('hides a Beta game from observers, the summary and the API', function () {
    $creator = betaTester();
    $game = releaseGame($creator);
    submitCrew($creator, $game, releaseBuild($creator, 'beta'))->assertOk();
    $game->update(['status' => GameStatusEnum::Completed, 'is_observable' => true, 'completed_at' => now()]);
    auth()->logout();

    $this->get(route('games.observe', $game->uuid))->assertNotFound();
    $this->get(route('games.summary', $game->uuid))->assertNotFound();
    $this->getJson("/api/v1/games/{$game->uuid}")->assertNotFound();
    expect($this->getJson('/api/v1/games')->json('data'))->toBe([]);

    $this->actingAs(betaTester())->get(route('games.summary', $game->uuid))->assertOk();
});

it('shows a Spoiler game to everyone and labels it', function () {
    $creator = User::factory()->create();
    $game = releaseGame($creator);
    submitCrew($creator, $game, releaseBuild($creator, 'spoiler'))->assertOk();
    $game->update(['status' => GameStatusEnum::Completed, 'completed_at' => now()]);
    auth()->logout();

    $page = $this->get(route('games.summary', $game->uuid))->assertOk()->viewData('page');

    expect($page['props']['game']['release_status'])->toBe('spoiler');
});

it('keeps a Beta game open for its players after they lose beta access', function () {
    $tester = betaTester();
    $game = releaseGame($tester);
    $build = releaseBuild($tester, 'beta');
    submitCrew($tester, $game, $build)->assertOk();
    GameCrewMember::factory()->create(['game_id' => $game->id, 'game_player_id' => $game->players()->where('slot', 1)->first()->id, 'character_id' => $build->master_id]);
    $game->update(['status' => GameStatusEnum::InProgress]);

    $tester->revokePermissionTo(App\Enums\PermissionEnum::UseBetaContent->value);
    $tester->forgetCachedPermissions();

    $page = $this->actingAs($tester->fresh())->get(route('games.show', $game->uuid))->assertOk()->viewData('page');
    // the master card still loads for them: without the exception it would come back null
    expect($page['props']['game']['players'][0]['master']['id'] ?? null)->toBe($build->master_id);
});

it('gives someone who was never in the game no way into a Beta game', function () {
    $tester = betaTester();
    $game = releaseGame($tester);
    submitCrew($tester, $game, releaseBuild($tester, 'beta'))->assertOk();
    $game->update(['status' => GameStatusEnum::InProgress]);

    $this->actingAs(User::factory()->create())->get(route('games.show', $game->uuid))->assertForbidden();
});

// --- stats

it('leaves Beta games out of what other people see, but not out of your own', function () {
    $player = betaTester();
    $viewer = User::factory()->create();
    $game = releaseGame($player);
    submitCrew($player, $game, releaseBuild($player, 'beta'))->assertOk();
    $game->update(['status' => GameStatusEnum::Completed, 'completed_at' => now()]);

    expect(app(PlayedGames::class)->records($player, true))->toHaveCount(1)
        ->and(app(PlayedGames::class)->records($player, false))->toHaveCount(0);

    $spoilerGame = releaseGame($player);
    submitCrew($player, $spoilerGame, releaseBuild($player, 'spoiler'))->assertOk();
    $spoilerGame->update(['status' => GameStatusEnum::Completed, 'completed_at' => now()]);

    expect(app(PlayedGames::class)->records($player, false))->toHaveCount(1);
});
