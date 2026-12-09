<?php

use App\Enums\PermissionEnum;
use App\Models\Campaign\Campaign;
use App\Models\Campaign\CampaignAftermath;
use App\Models\Campaign\CampaignCrew;
use App\Models\Campaign\CampaignGame;
use App\Models\Campaign\CampaignPlayer;
use App\Models\User;
use Illuminate\Support\Facades\Bus;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    Bus::fake();
    foreach (PermissionEnum::cases() as $perm) {
        Permission::firstOrCreate(['name' => $perm->value]);
    }
});

/** @return array{0: Campaign, 1: CampaignCrew, 2: CampaignCrew, 3: CampaignGame, 4: User, 5: User} */
function adminCampaign(): array
{
    $a = User::factory()->create(['email_verified_at' => now(), 'name' => 'Alice']);
    $b = User::factory()->create(['email_verified_at' => now(), 'name' => 'Bob']);
    $campaign = Campaign::factory()->active()->create(['organizer_user_id' => $a->id]);
    CampaignPlayer::factory()->organizer()->create(['campaign_id' => $campaign->id, 'user_id' => $a->id]);
    CampaignPlayer::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $b->id]);
    $mine = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $a->id, 'name' => 'Alice Crew', 'scrip' => 10, 'total_wins' => 1]);
    $theirs = CampaignCrew::factory()->create(['campaign_id' => $campaign->id, 'user_id' => $b->id, 'name' => 'Bob Crew', 'scrip' => 7, 'total_wins' => 0]);
    $game = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 1, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'winner_crew_id' => $mine->id, 'vp_a' => 8, 'vp_b' => 3]);

    return [$campaign, $mine, $theirs, $game, $a, $b];
}

function campaignGamesAdmin(): User
{
    $user = User::factory()->create(['email_verified_at' => now()]);
    $user->givePermissionTo(PermissionEnum::ManageCampaignGames->value);

    return $user;
}

it('is closed to anyone without the permission', function () {
    [$campaign, , , $game, $a] = adminCampaign();

    $this->actingAs($a)->get(route('admin.campaign.games.index'))->assertForbidden();
    $this->actingAs($a)->get(route('admin.campaign.games.show', $campaign))->assertForbidden();
    $this->actingAs($a)->delete(route('admin.campaign.games.destroy', [$campaign, $game]))->assertForbidden();
    expect(CampaignGame::query()->whereKey($game->id)->exists())->toBeTrue();
});

it('lets super_admin in without holding the permission by name', function () {
    [$campaign] = adminCampaign();
    $admin = User::factory()->create(['email_verified_at' => now()]);
    $admin->assignRole(Role::firstOrCreate(['name' => 'super_admin']));

    $this->actingAs($admin)->get(route('admin.campaign.games.show', $campaign))->assertOk();
});

it('lists campaigns with their player and game counts, and searches by campaign or player', function () {
    [$campaign] = adminCampaign();
    Campaign::factory()->create(['name' => 'Other Campaign']);

    $this->actingAs(campaignGamesAdmin())->get(route('admin.campaign.games.index', ['search' => 'Bob']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Campaign/Games/Index')
            ->has('campaigns.data', 1)
            ->where('campaigns.data.0.id', $campaign->id)
            ->where('campaigns.data.0.games_count', 1)
            ->where('campaigns.data.0.players_count', 2));
});

it('shows each player their games, a game appearing under both players', function () {
    [$campaign, , , $game, $a, $b] = adminCampaign();

    $this->actingAs(campaignGamesAdmin())->get(route('admin.campaign.games.show', $campaign))
        ->assertOk()
        ->assertInertia(fn ($page) => $page->component('Admin/Campaign/Games/Show')
            ->has('players', 2)
            ->where('players.0.user_id', $a->id)
            ->where('players.0.games.0.id', $game->id)
            ->where('players.0.games.0.crew_a', 'Alice Crew')
            ->where('players.1.user_id', $b->id)
            ->where('players.1.games.0.id', $game->id)
            ->has('unassigned', 0));
});

it('shows how each game went for each crew, the way the standings count it, and flags a game still in setup', function () {
    [$campaign, $mine, $theirs, $game] = adminCampaign();
    CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 2, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'setup']);
    $noWinner = CampaignGame::factory()->create(['campaign_id' => $campaign->id, 'week_number' => 3, 'crew_a_id' => $mine->id, 'crew_b_id' => $theirs->id, 'status' => 'aftermath', 'winner_crew_id' => null, 'vp_a' => 6, 'vp_b' => 0]);

    $this->actingAs(campaignGamesAdmin())->get(route('admin.campaign.games.show', $campaign))
        ->assertInertia(fn ($page) => $page
            ->where('players.0.games.0.id', $game->id)
            ->where('players.0.games.0.results', [['crew' => 'Alice Crew', 'result' => 'win'], ['crew' => 'Bob Crew', 'result' => 'loss']])
            ->where('players.0.games.0.counted', true)
            ->where('players.0.games.1.counted', false)
            ->where('players.0.games.2.id', $noWinner->id)
            ->where('players.0.games.2.results.0.result', 'win')
            ->where('players.0.games.2.results.1.result', 'loss'));
});

it('removes a game and takes back the scrip it paid and the win it counted', function () {
    [$campaign, $mine, $theirs, $game] = adminCampaign();
    CampaignAftermath::factory()->create(['campaign_game_id' => $game->id, 'campaign_crew_id' => $mine->id, 'scrip_earned' => 4]);

    $this->actingAs(campaignGamesAdmin())->delete(route('admin.campaign.games.destroy', [$campaign, $game]))
        ->assertRedirect(route('admin.campaign.games.show', $campaign));

    expect(CampaignGame::query()->whereKey($game->id)->exists())->toBeFalse()
        ->and(CampaignAftermath::query()->where('campaign_game_id', $game->id)->exists())->toBeFalse()
        ->and($mine->refresh()->scrip)->toBe(6)
        ->and($mine->total_wins)->toBe(0)
        ->and($theirs->refresh()->scrip)->toBe(7);
});

it('refuses to remove a game through another campaign', function () {
    [, , , $game] = adminCampaign();
    $other = Campaign::factory()->create();

    $this->actingAs(campaignGamesAdmin())->delete(route('admin.campaign.games.destroy', [$other, $game]))->assertForbidden();
    expect(CampaignGame::query()->whereKey($game->id)->exists())->toBeTrue();
});
