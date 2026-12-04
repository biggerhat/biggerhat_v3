<?php

use App\Enums\FactionEnum;
use App\Models\Character;
use App\Models\CrewBuild;
use App\Models\Tournament;
use App\Models\TournamentGame;
use App\Models\TournamentPlayer;
use App\Models\TournamentRound;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    $this->owner = User::factory()->create();
    $this->mia = User::factory()->create();
    $this->rex = User::factory()->create();
    $this->tournament = Tournament::factory()->active()->create(['creator_id' => $this->owner->id, 'encounter_size' => 50, 'require_crew_lists' => true]);
    $miaPlayer = TournamentPlayer::factory()->for($this->tournament)->create(['user_id' => $this->mia->id, 'faction' => 'guild']);
    $rexPlayer = TournamentPlayer::factory()->for($this->tournament)->create(['user_id' => $this->rex->id, 'faction' => 'bayou']);
    $round = TournamentRound::factory()->for($this->tournament)->inProgress()->create(['round_number' => 1]);
    $this->game = TournamentGame::factory()->for($round, 'round')->create(['player_one_id' => $rexPlayer->id, 'player_two_id' => $miaPlayer->id]);
    $this->crew = function (string $state) {
        $master = Character::factory()->{$state}()->create(['station' => 'master', 'faction' => 'guild', 'is_hidden' => false, 'name' => 'Card '.$state, 'title' => null]);

        return CrewBuild::factory()->create(['user_id' => $this->mia->id, 'faction' => FactionEnum::Guild, 'encounter_size' => 50, 'master_id' => $master->id, 'crew_data' => []]);
    };
    $this->attach = fn (CrewBuild $build) => $this->actingAs($this->mia)->put(route('tournaments.games.crew', [$this->tournament, $this->game->id]), ['crew_build_id' => $build->id]);
});

// --- the setting

it('is off by default and settable by the organizer before the event starts', function () {
    expect($this->tournament->fresh()->allow_spoilers)->toBeFalse();

    $draft = Tournament::factory()->create(['creator_id' => $this->owner->id]);
    $this->actingAs($this->owner)->putJson(route('tournaments.update', $draft), ['allow_spoilers' => true])->assertOk();
    expect($draft->fresh()->allow_spoilers)->toBeTrue();
});

it('lets only an organizer change it', function () {
    $draft = Tournament::factory()->create(['creator_id' => $this->owner->id]);

    $this->actingAs($this->mia)->putJson(route('tournaments.update', $draft), ['allow_spoilers' => true])->assertForbidden();
    expect($draft->fresh()->allow_spoilers)->toBeFalse();
});

it('is carried over when an event is copied', function () {
    $source = Tournament::factory()->create(['creator_id' => $this->owner->id, 'allow_spoilers' => true]);

    $this->actingAs($this->owner)->get(route('tournaments.create', ['copy' => $source->uuid]))
        ->assertInertia(fn (Assert $page) => $page->where('template.allow_spoilers', true));
});

// --- bringing a crew

it('accepts a released crew', function () {
    ($this->attach)(($this->crew)('released'))->assertSessionHasNoErrors();
});

it('refuses a Spoiler crew unless the organizer allows spoilers, and says which card', function () {
    $build = ($this->crew)('spoiler');

    ($this->attach)($build)->assertSessionHasErrors('crew');
    expect(session('errors')->first('crew'))->toContain('Card spoiler')->toContain('not allowed spoiler');
    expect($this->game->fresh()->player_two_crew_build_id)->toBeNull();

    $this->tournament->update(['allow_spoilers' => true]);
    ($this->attach)($build)->assertSessionHasNoErrors();
    expect($this->game->fresh()->player_two_crew_build_id)->toBe($build->id);
});

it('refuses a Beta crew even when spoilers are allowed', function () {
    $this->tournament->update(['allow_spoilers' => true]);
    $build = ($this->crew)('beta');

    ($this->attach)($build)->assertSessionHasErrors('crew');
    expect(session('errors')->first('crew'))->toContain('beta cards')->toContain('Card beta');
    expect($this->game->fresh()->player_two_crew_build_id)->toBeNull();
});

it('refuses a hire or a crew upgrade that is not released, naming it', function () {
    $hire = Character::factory()->spoiler()->create(['name' => 'Spoiler Hire', 'title' => null, 'station' => 'minion', 'cost' => 4, 'is_hidden' => false]);
    $build = ($this->crew)('released');
    $build->update(['crew_data' => [$hire->id]]);

    ($this->attach)($build->fresh())->assertSessionHasErrors('crew');
    expect(session('errors')->first('crew'))->toContain('Spoiler Hire');
});

// --- what the player and the organizer see

it('tells the player which of their crews cannot be brought', function () {
    $spoiler = ($this->crew)('spoiler');
    $released = ($this->crew)('released');

    $builds = collect($this->actingAs($this->mia)->get(route('tournaments.view', $this->tournament->uuid))->assertOk()->viewData('page')['props']['crew_lists']['builds'])->keyBy('id');

    expect($builds[$released->id]['objection'])->toBeNull()
        ->and($builds[$spoiler->id]['objection'])->toContain('not allowed spoiler')
        ->and($builds[$spoiler->id]['release_status'])->toBe('spoiler');
});

it('shows the organizer a crew\'s status and flags one that no longer fits', function () {
    $build = ($this->crew)('spoiler');
    // Attached while spoilers were allowed; the organizer then turned them off.
    $this->tournament->update(['allow_spoilers' => true]);
    ($this->attach)($build)->assertSessionHasNoErrors();
    $this->tournament->update(['allow_spoilers' => false]);

    $rounds = $this->actingAs($this->owner)->get(route('tournaments.manage', $this->tournament->uuid))->assertOk()->viewData('page')['props']['tournament']['rounds'];
    $crew = collect($rounds)->flatMap(fn ($r) => $r['games'])->pluck('crew_two')->filter()->first();

    expect($crew['release_status'])->toBe('spoiler')
        ->and(implode(' ', $crew['problems']))->toContain('not allowed spoiler');
});
