<?php

use App\Models\Game;

it('lists finished tracked games', function () {
    $game = Game::factory()->completed()->create();

    $this->getJson('/api/v1/games')->assertOk()->assertJsonPath('data.0.uuid', $game->uuid);
    $this->getJson("/api/v1/games/{$game->uuid}")->assertOk();
});

it('keeps a logged game private unless its owner made it public', function () {
    $private = Game::factory()->completed()->logged()->create(['is_public' => false]);
    $public = Game::factory()->completed()->logged()->create(['is_public' => true]);

    $uuids = collect($this->getJson('/api/v1/games')->assertOk()->json('data'))->pluck('uuid');
    expect($uuids)->toContain($public->uuid)->not->toContain($private->uuid);

    $this->getJson("/api/v1/games/{$private->uuid}")->assertNotFound();
    $this->getJson("/api/v1/games/{$public->uuid}")->assertOk();
});
