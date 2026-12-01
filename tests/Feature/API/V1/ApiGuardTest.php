<?php

use App\Models\Game;
use App\Models\Keyword;

it('answers a bad per_page with the default instead of a 500', function (string $value) {
    Keyword::factory()->count(3)->create();

    $this->getJson('/api/v1/keywords?per_page='.$value)->assertOk()->assertJsonCount(3, 'data');
})->with(['-1', '0', 'abc', '']);

it('still honours a sensible per_page and its cap', function () {
    Keyword::factory()->count(3)->create();

    $this->getJson('/api/v1/keywords?per_page=2')->assertOk()->assertJsonCount(2, 'data');
    $this->getJson('/api/v1/keywords?per_page=100000')->assertOk()->assertJsonPath('meta.per_page', 100);
});

it('refuses array-valued query parameters', function (string $query) {
    $this->getJson('/api/v1/characters?'.$query)->assertStatus(422)->assertJsonStructure(['message']);
})->with(['search[]=a', 'game_mode_type[]=x', 'faction[a]=b']);

it('marks reference data cacheable for five minutes and what people publish for one', function () {
    $this->getJson('/api/v1/keywords')->assertOk()->assertHeader('Cache-Control', 'max-age=300, public');

    Game::factory()->completed()->create();
    $this->getJson('/api/v1/games')->assertOk()->assertHeader('Cache-Control', 'max-age=60, public');
});

it('does not cache an error', function () {
    expect($this->getJson('/api/v1/characters/does-not-exist')->headers->get('Cache-Control'))->not->toContain('public');
});
