<?php

use App\Enums\GameModeTypeEnum;
use App\Models\Character;

function runShanksMigration(): void
{
    (require database_path('migrations/2026_12_31_120000_add_shanks_lieutenant_campaign_reward.php'))->up();
}

it('adds Shanks\'s Lieutenant once, as a Campaign model only the campaign search offers', function () {
    Character::factory()->create();

    runShanksMigration();
    runShanksMigration();

    $model = Character::where('name', 'Shanks\'s Lieutenant')->with(['abilities', 'characteristics', 'actions.triggers'])->sole();
    expect($model->game_mode_type)->toBe(GameModeTypeEnum::Campaign)
        ->and($model->cost)->toBe(7)
        ->and($model->health)->toBe(11)
        ->and($model->abilities)->toHaveCount(2)
        ->and($model->characteristics)->toHaveCount(4)
        ->and($model->actions)->toHaveCount(4)
        ->and($model->actions->firstWhere('name', 'Brass Knuckles')->triggers->pluck('name')->sort()->values()->all())->toBe(['Critical Strike', 'Unnatural Vigor']);

    $this->getJson(route('api.characters.search', ['q' => 'Shanks', 'campaign' => 1]))->assertOk()->assertJsonPath('0.id', $model->id);
    $this->getJson(route('api.characters.search', ['q' => 'Shanks']))->assertOk()->assertJsonCount(0);
});

it('adds nothing to a database with no characters', function () {
    runShanksMigration();

    expect(Character::count())->toBe(0);
});
