<?php

use App\Enums\GameStatusEnum;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\GamePlayer;
use App\Models\Miniature;
use App\Models\Upgrade;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

function offlineCrew(User $owner): array
{
    $master = Character::factory()->create(['station' => 'master', 'faction' => 'guild']);
    $miniature = Miniature::factory()->create(['character_id' => $master->id, 'front_image' => 'm/front.png', 'back_image' => 'm/back.png']);
    $upgrade = Upgrade::factory()->create(['front_image' => 'u/front.png', 'back_image' => 'u/back.png']);
    $build = CrewBuild::factory()->create([
        'user_id' => $owner->id, 'faction' => 'guild', 'master_id' => $master->id, 'crew_data' => [], 'crew_upgrade_id' => $upgrade->id,
    ]);

    return [$build, $miniature, $upgrade];
}

it('lists the player\'s own crews and games on the offline page', function () {
    $user = User::factory()->create();
    [$mine] = offlineCrew($user);
    offlineCrew(User::factory()->create());
    $game = Game::factory()->solo()->create(['creator_id' => $user->id, 'status' => GameStatusEnum::InProgress]);
    GamePlayer::factory()->for($game, 'game')->create(['user_id' => $user->id, 'slot' => 1]);

    $this->actingAs($user)->get(route('offline.index'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('Settings/Offline')
            ->has('crews', 1)->where('crews.0.id', $mine->id)
            ->has('games', 1)->where('games.0.uuid', $game->uuid));
});

it('gives a signed-out visitor no offline page', function () {
    $this->get(route('offline.index'))->assertRedirect();
});

it('lists the card images of a crew: the sculpt it chose, its crew upgrade, and the references', function () {
    $user = User::factory()->create();
    [$build, , $upgrade] = offlineCrew($user);
    $alt = Miniature::factory()->create(['character_id' => $build->master_id, 'front_image' => 'm/alt-front.png', 'back_image' => 'm/alt-back.png']);
    $build->update(['miniature_selections' => [(string) $build->master_id => $alt->id]]);

    $paths = $this->actingAs($user)->getJson(route('offline.cards', ['crew' => $build->id]))->assertOk()->json('paths');

    expect($paths)->toContain('m/alt-front.png', 'm/alt-back.png', $upgrade->front_image, $upgrade->back_image)
        ->and($paths)->not->toContain('m/front.png')
        ->and($paths)->toBe(array_values(array_unique($paths)));
});

it('keeps another player\'s crew to its owner', function () {
    [$build] = offlineCrew(User::factory()->create());

    $this->actingAs(User::factory()->create())->getJson(route('offline.cards', ['crew' => $build->id]))->assertForbidden();
});

it('lists the card images of a game: both crews\' models and the crew upgrade in play', function () {
    $user = User::factory()->create();
    $game = Game::factory()->solo()->create(['creator_id' => $user->id, 'status' => GameStatusEnum::InProgress]);
    $upgrade = Upgrade::factory()->create(['front_image' => 'u/crew-front.png', 'back_image' => 'u/crew-back.png']);
    $one = GamePlayer::factory()->for($game, 'game')->create(['user_id' => $user->id, 'slot' => 1, 'active_crew_upgrade_id' => $upgrade->id]);
    $two = GamePlayer::factory()->for($game, 'game')->create(['user_id' => null, 'slot' => 2]);
    GameCrewMember::factory()->create(['game_id' => $game->id, 'game_player_id' => $one->id, 'front_image' => 'g/one.png', 'back_image' => 'g/one-b.png']);
    GameCrewMember::factory()->create(['game_id' => $game->id, 'game_player_id' => $two->id, 'front_image' => 'g/two.png', 'back_image' => null]);

    $paths = $this->actingAs($user)->getJson(route('offline.cards', ['game' => $game->uuid]))->assertOk()->json('paths');

    expect($paths)->toContain('g/one.png', 'g/one-b.png', 'g/two.png', 'u/crew-front.png', 'u/crew-back.png');
});

it('keeps a game\'s cards to the people in it', function () {
    $game = Game::factory()->create(['status' => GameStatusEnum::InProgress]);

    $this->actingAs(User::factory()->create())->getJson(route('offline.cards', ['game' => $game->uuid]))->assertForbidden();
});

it('asks which crew or game when neither is named', function () {
    $this->actingAs(User::factory()->create())->getJson(route('offline.cards'))->assertUnprocessable();
});
