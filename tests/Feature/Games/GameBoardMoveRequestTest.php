<?php

use App\Enums\BaseSizeEnum;
use App\Events\GameBoardMoveRequestsChanged;
use App\Models\Character;
use App\Models\Game;
use App\Models\GameCrewMember;
use App\Models\GamePlayer;
use App\Models\User;
use Illuminate\Support\Facades\Event;
use Laravel\Pennant\Feature;

beforeEach(function () {
    Feature::for(null)->activate('experiment-tabletop');
});

function moveRequestGame(User $a, User $b, bool $solo = false): array
{
    $game = Game::factory()->inProgress()->create(['creator_id' => $a->id, 'is_solo' => $solo]);
    $p1 = GamePlayer::factory()->for($game, 'game')->create(['user_id' => $a->id, 'slot' => 1]);
    $p2 = GamePlayer::factory()->for($game, 'game')->create(['user_id' => $solo ? null : $b->id, 'slot' => 2]);
    $make = fn (GamePlayer $p) => GameCrewMember::factory()->create([
        'game_id' => $game->id, 'game_player_id' => $p->id,
        'character_id' => Character::factory()->create(['base' => BaseSizeEnum::ThirtyMM])->id,
    ]);

    return [$game, $make($p1), $make($p2)];
}

it('lets a player ask the owner to move an opponent model, and tells the owner', function () {
    Event::fake([GameBoardMoveRequestsChanged::class]);
    [$game, , $theirs] = moveRequestGame($a = User::factory()->create(), $b = User::factory()->create());

    $this->actingAs($a)->post(route('games.board.move_requests.store', $game->uuid), ['member_id' => $theirs->id, 'x' => 10, 'y' => 12])->assertRedirect();

    $asks = $game->fresh()->board_state['move_requests'];
    expect($asks)->toHaveCount(1)->and($asks[0]['member_id'])->toBe($theirs->id)->and($asks[0]['by_slot'])->toBe(1);
    Event::assertDispatched(GameBoardMoveRequestsChanged::class);
});

it('keeps one ask per model: a new one replaces the old', function () {
    [$game, , $theirs] = moveRequestGame($a = User::factory()->create(), User::factory()->create());
    $url = route('games.board.move_requests.store', $game->uuid);
    $this->actingAs($a)->post($url, ['member_id' => $theirs->id, 'x' => 10, 'y' => 12]);
    $this->actingAs($a)->post($url, ['member_id' => $theirs->id, 'x' => 20, 'y' => 22]);

    $asks = $game->fresh()->board_state['move_requests'];
    expect($asks)->toHaveCount(1)->and($asks[0]['x'])->toBe(20);
});

it('refuses an ask for your own model, in a solo game, or from outside the game', function () {
    [$game, $mine, $theirs] = moveRequestGame($a = User::factory()->create(), User::factory()->create());
    $url = route('games.board.move_requests.store', $game->uuid);

    $this->actingAs($a)->post($url, ['member_id' => $mine->id, 'x' => 1, 'y' => 1])->assertForbidden();
    $this->actingAs(User::factory()->create())->post($url, ['member_id' => $theirs->id, 'x' => 1, 'y' => 1])->assertForbidden();

    [$solo, , $other] = moveRequestGame($c = User::factory()->create(), User::factory()->create(), solo: true);
    $this->actingAs($c)->post(route('games.board.move_requests.store', $solo->uuid), ['member_id' => $other->id, 'x' => 1, 'y' => 1])->assertForbidden();
});

it('validates where the model would go', function () {
    [$game, , $theirs] = moveRequestGame($a = User::factory()->create(), User::factory()->create());

    $this->actingAs($a)->post(route('games.board.move_requests.store', $game->uuid), ['member_id' => $theirs->id, 'x' => 99, 'y' => 1])
        ->assertSessionHasErrors('x');
});

it('moves the model when its owner accepts, and only its owner can answer', function () {
    [$game, , $theirs] = moveRequestGame($a = User::factory()->create(), $b = User::factory()->create());
    $this->actingAs($a)->post(route('games.board.move_requests.store', $game->uuid), ['member_id' => $theirs->id, 'x' => 10, 'y' => 12]);
    $id = $game->fresh()->board_state['move_requests'][0]['id'];
    $answer = route('games.board.move_requests.respond', [$game->uuid, $id]);

    $this->actingAs($a)->post($answer, ['accept' => true])->assertForbidden();
    expect($game->fresh()->board_state['positions'] ?? [])->toBe([]);

    $this->actingAs($b)->post($answer, ['accept' => true])->assertRedirect();
    $state = $game->fresh()->board_state;
    expect($state['move_requests'])->toBe([])->and($state['positions'][(string) $theirs->id])->toEqual(['x' => 10, 'y' => 12]);
});

it('drops the ask without moving anything when the owner declines', function () {
    [$game, , $theirs] = moveRequestGame($a = User::factory()->create(), $b = User::factory()->create());
    $this->actingAs($a)->post(route('games.board.move_requests.store', $game->uuid), ['member_id' => $theirs->id, 'x' => 10, 'y' => 12]);
    $id = $game->fresh()->board_state['move_requests'][0]['id'];

    $this->actingAs($b)->post(route('games.board.move_requests.respond', [$game->uuid, $id]), ['accept' => false])->assertRedirect();

    $state = $game->fresh()->board_state;
    expect($state['move_requests'])->toBe([])->and($state['positions'] ?? [])->toBe([]);
});

it('lets the asker take the ask back but not accept it', function () {
    [$game, , $theirs] = moveRequestGame($a = User::factory()->create(), User::factory()->create());
    $this->actingAs($a)->post(route('games.board.move_requests.store', $game->uuid), ['member_id' => $theirs->id, 'x' => 10, 'y' => 12]);
    $answer = route('games.board.move_requests.respond', [$game->uuid, $game->fresh()->board_state['move_requests'][0]['id']]);

    $this->actingAs($a)->post($answer, ['accept' => true])->assertForbidden();
    $this->actingAs($a)->post($answer, ['accept' => false])->assertRedirect();
    expect($game->fresh()->board_state['move_requests'])->toBe([]);
});

it('answers a stale ask quietly', function () {
    [$game] = moveRequestGame(User::factory()->create(), $b = User::factory()->create());

    $this->actingAs($b)->post(route('games.board.move_requests.respond', [$game->uuid, 'gone']), ['accept' => true])->assertRedirect();
});
