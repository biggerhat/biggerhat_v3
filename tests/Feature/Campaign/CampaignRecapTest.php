<?php

use App\Enums\PermissionEnum;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignArsenalModel;
use App\Models\Campaign\CampaignArsenalModelInjury;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Models\Campaign\CampaignPlayer;
use App\Models\Upgrade;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Spatie\Permission\Models\Permission;

beforeEach(function () {
    Bus::fake();
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
});

function recapFixture(): array
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(PermissionEnum::UseCampaignMode->value);
    $campaign = Campaign::factory()->active()->create(['organizer_user_id' => $user->id, 'current_week' => 3]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id]);
    $mine = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $user->id, 'name' => 'Mine', 'total_wins' => 2]);
    $theirs = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'name' => 'Theirs', 'total_wins' => 1]);

    return [$user, $campaign, $mine, $theirs];
}

it('shows standings ordered by wins and games grouped by week, hiding games still in setup', function () {
    [$user, $campaign, $mine, $theirs] = recapFixture();
    CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 1, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'winner_crew_id' => $mine->id, 'vp_a' => 7, 'vp_b' => 3]);
    CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 2, 'crew_a_id' => $theirs->id, 'crew_b_id' => $mine->id, 'status' => 'aftermath', 'winner_crew_id' => $theirs->id]);
    CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 3, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'setup']);

    $this->actingAs($user)->get(route('campaigns.recap', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Campaigns/Recap')
            ->where('standings.0.name', 'Mine')
            ->where('standings.0.games', 2)
            ->where('standings.1.name', 'Theirs')
            ->has('weeks', 2)
            ->where('weeks.0.week', 1)
            ->where('weeks.0.games.0.winner', 'Mine')
            ->where('weeks.0.games.0.vp_a', 7));
});

it('ranks standings like a tournament: TP, then DIFF, then VP, with joint places', function () {
    [$user, $campaign, $mine, $theirs] = recapFixture();
    $third = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'name' => 'Third']);
    $game = fn ($a, $b, $winner, $vpA, $vpB) => CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 1, 'crew_a_id' => $a->id, 'crew_b_id' => $b->id, 'status' => 'aftermath', 'winner_crew_id' => $winner?->id, 'vp_a' => $vpA, 'vp_b' => $vpB]);
    $game($mine, $theirs, $mine, 9, 4);    // Mine +5
    $game($third, $theirs, $third, 6, 5);  // Third +1
    $game($mine, $third, null, 3, 3);      // a tie: 1 TP each

    $standings = collect($this->actingAs($user)->get(route('campaigns.recap', $campaign))->assertOk()->viewData('page')['props']['standings'])->keyBy('name');

    expect($standings['Mine'])->toMatchArray(['rank' => 1, 'tp' => 4, 'diff' => 5, 'vp' => 12, 'wins' => 1, 'ties' => 1, 'losses' => 0])
        ->and($standings['Third'])->toMatchArray(['rank' => 2, 'tp' => 4, 'diff' => 1, 'vp' => 9])
        ->and($standings['Theirs'])->toMatchArray(['rank' => 3, 'tp' => 0, 'diff' => -6, 'losses' => 2]);
});

it('does not use the stored win counter for standings, and counts the recorded winner over the VP', function () {
    [$user, $campaign, $mine, $theirs] = recapFixture(); // total_wins is 2 and 1 on the crews, but no game has been played
    expect(collect($this->actingAs($user)->get(route('campaigns.recap', $campaign))->viewData('page')['props']['standings'])->pluck('tp')->all())->toBe([0, 0]);

    // a withdrawal: the winner is the other crew even though the score is level
    CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 1, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'winner_crew_id' => $theirs->id, 'vp_a' => 4, 'vp_b' => 4]);
    $standings = collect($this->actingAs($user)->get(route('campaigns.recap', $campaign))->viewData('page')['props']['standings']);
    expect($standings->first()['name'])->toBe('Theirs')->and($standings->first()['tp'])->toBe(3);
});

it('decides a game with no recorded winner by the VP, or by who withdrew, so the higher score is never a loss', function () {
    [$user, $campaign, $mine, $theirs] = recapFixture();
    $game = fn (array $with) => CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 1, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'winner_crew_id' => null, ...$with]);
    $game(['vp_a' => 5, 'vp_b' => 0]);                              // no winner recorded: the higher score wins
    $game(['vp_a' => 2, 'vp_b' => 2]);                              // level: a tie
    $game(['vp_a' => 9, 'vp_b' => 1, 'withdrew_crew_id' => $mine->id]); // a withdrawal loses whatever the score

    $standings = collect($this->actingAs($user)->get(route('campaigns.recap', $campaign))->viewData('page')['props']['standings'])->keyBy('name');

    expect($standings['Mine'])->toMatchArray(['wins' => 1, 'ties' => 1, 'losses' => 1])
        ->and($standings['Theirs'])->toMatchArray(['wins' => 1, 'ties' => 1, 'losses' => 1]);
});

it('refuses non-members and guests', function () {
    [, $campaign] = recapFixture();
    $outsider = User::factory()->create(['email_verified_at' => now()]);

    $this->actingAs($outsider)->get(route('campaigns.recap', $campaign))->assertForbidden();
    auth()->logout();
    $this->get(route('campaigns.recap', $campaign))->assertRedirect();
});

it('includes each crew\'s story entry and the injuries taken in a game', function () {
    [$user, $campaign, $mine, $theirs] = recapFixture();
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 1, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'winner_crew_id' => $mine->id]);
    $aftermath = CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $mine->id, 'story_entry' => 'We held the bridge.']);
    CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $theirs->id, 'story_entry' => null]);
    $model = CampaignArsenalModel::factory()->create(['campaign_crew_id' => $mine->id]);
    CampaignArsenalModelInjury::create([
        'campaign_arsenal_model_id' => $model->id,
        'injury_upgrade_id' => Upgrade::factory()->campaignInjury()->create(['name' => 'Broken Arm'])->id,
        'acquired_aftermath_id' => $aftermath->id,
    ]);

    $this->actingAs($user)->get(route('campaigns.recap', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->has('weeks.0.games.0.stories', 1)
            ->where('weeks.0.games.0.stories.0.text', 'We held the bridge.')
            ->where('weeks.0.games.0.stories.0.crew', 'Mine')
            ->has('weeks.0.games.0.injuries', 1)
            ->where('weeks.0.games.0.injuries.0.injury', 'Broken Arm')
            ->where('weeks.0.games.0.injuries.0.crew', 'Mine'));
});
