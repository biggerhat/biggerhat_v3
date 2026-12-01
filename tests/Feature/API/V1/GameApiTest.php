<?php

use App\Models\Game;

it('lists only finished tracked games whose owner made them observable', function () {
    $open = Game::factory()->completed()->create(['is_observable' => true]);
    $closed = Game::factory()->completed()->create(['is_observable' => false]);

    $uuids = collect($this->getJson('/api/v1/games')->assertOk()->json('data'))->pluck('uuid');
    expect($uuids)->toContain($open->uuid)->not->toContain($closed->uuid);

    // anyone with the link can still read a finished tracked game, as on the site
    $this->getJson("/api/v1/games/{$closed->uuid}")->assertOk();
    $this->getJson("/api/v1/games/{$open->uuid}")->assertOk();
});

it('keeps a logged game private unless its owner made it public', function () {
    $private = Game::factory()->completed()->logged()->create(['is_public' => false, 'is_observable' => true]);
    $public = Game::factory()->completed()->logged()->create(['is_public' => true]);

    $uuids = collect($this->getJson('/api/v1/games')->assertOk()->json('data'))->pluck('uuid');
    expect($uuids)->toContain($public->uuid)->not->toContain($private->uuid);

    $this->getJson("/api/v1/games/{$private->uuid}")->assertNotFound();
    $this->getJson("/api/v1/games/{$public->uuid}")->assertOk();
});
