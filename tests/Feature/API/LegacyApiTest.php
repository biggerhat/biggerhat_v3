<?php

use App\Models\CrewBuild;
use App\Models\Keyword;
use App\Models\Marker;

it('caps what the legacy lookups return and survives an array name', function () {
    Marker::factory()->count(60)->create(['name' => 'Scrap marker']);
    Keyword::factory()->count(30)->create();

    expect($this->getJson('/api/markers?name=Scrap')->assertOk()->json())->toHaveCount(50);
    expect($this->getJson('/api/keywords?name=')->assertOk()->json())->toHaveCount(25);
    $this->getJson('/api/keywords?name[]=x')->assertOk();
    $this->getJson('/api/markers?name[a]=x')->assertOk();
    $this->getJson('/api/characters/compare?slugs[]=x')->assertOk();
});

it('counts the master, the totem, the hires and custom models in a public crew', function () {
    $totem = App\Models\Character::factory()->create(['count' => 1]);
    $master = App\Models\Character::factory()->create(['station' => 'master', 'has_totem_id' => $totem->id, 'count' => 1]);
    $a = App\Models\Character::factory()->create();
    $b = App\Models\Character::factory()->create();
    CrewBuild::factory()->create(['is_public' => true, 'master_id' => $master->id, 'crew_data' => [$a->id, $b->id], 'custom_crew_data' => null]);

    expect($this->getJson('/api/v1/crews')->assertOk()->json('data.0.model_count'))->toBe(4);
});
