<?php

use App\Models\Ability;
use App\Models\Action;
use App\Models\Character;
use App\Models\Keyword;
use App\Models\Marker;
use App\Models\Miniature;
use App\Models\Token;
use App\Models\Trigger;
use App\Models\Upgrade;
use Illuminate\Support\Facades\Cache;

// --- the public API: Released only, plus Spoiler when asked, never Beta

it('lists only released content from the public API unless Spoilers are asked for', function (string $path, string $model) {
    $make = fn () => $model::factory();
    $released = $make()->released()->create(['name' => 'Released One']);
    $spoiler = $make()->spoiler()->create(['name' => 'Spoiler One']);
    $beta = $make()->beta()->create(['name' => 'Beta One']);

    $ids = fn (string $url) => collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->all();

    expect($ids("/api/v1/{$path}"))->toBe([$released->id])
        ->and($ids("/api/v1/{$path}?include=spoiler"))->toContain($released->id, $spoiler->id)
        ->and($ids("/api/v1/{$path}?include=spoiler"))->not->toContain($beta->id)
        ->and($ids("/api/v1/{$path}?include=nonsense"))->toBe([$released->id]);
})->with([
    ['keywords', Keyword::class], ['abilities', Ability::class], ['actions', Action::class], ['triggers', Trigger::class],
    ['upgrades', Upgrade::class], ['markers', Marker::class], ['tokens', Token::class],
]);

it('lists characters and miniatures the same way', function () {
    $released = Character::factory()->released()->create(['is_hidden' => false]);
    $spoiler = Character::factory()->spoiler()->create(['is_hidden' => false]);
    $beta = Character::factory()->beta()->create(['is_hidden' => false]);

    $ids = fn (string $url) => collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->all();

    expect($ids('/api/v1/characters'))->toBe([$released->id])
        ->and($ids('/api/v1/characters?include=spoiler'))->toContain($released->id, $spoiler->id)
        ->and($ids('/api/v1/characters?include=spoiler'))->not->toContain($beta->id);

    $mini = Miniature::factory()->for($released)->released()->create();
    $spoilerMini = Miniature::factory()->for($released)->spoiler()->create();

    $miniIds = fn (string $url) => collect($this->getJson($url)->assertOk()->json('data'))->pluck('id')->all();
    expect($miniIds('/api/v1/miniatures'))->toBe([$mini->id])
        ->and($miniIds('/api/v1/miniatures?include=spoiler'))->toContain($mini->id, $spoilerMini->id);
});

it('says which status each item has', function () {
    $keyword = Keyword::factory()->spoiler()->create();

    $this->getJson('/api/v1/keywords?include=spoiler')->assertOk()->assertJsonPath('data.0.release_status', 'spoiler');
    $this->getJson("/api/v1/keywords/{$keyword->slug}?include=spoiler")->assertOk()->assertJsonPath('data.release_status', 'spoiler');
});

it('does not show a Spoiler by its address on the public API unless asked', function () {
    $keyword = Keyword::factory()->spoiler()->create();

    $this->getJson("/api/v1/keywords/{$keyword->slug}")->assertNotFound();
});

it('never shows Beta on the public API, even if asked and even with a tester signed in', function () {
    $keyword = Keyword::factory()->beta()->create();

    $this->actingAs(betaTester());
    $this->getJson("/api/v1/keywords/{$keyword->slug}?include=spoiler")->assertNotFound();
    expect($this->getJson('/api/v1/keywords?include=spoiler')->json('data'))->toBe([]);
});

it('keeps a Spoiler off a released character\'s public API keyword list unless asked', function () {
    $character = Character::factory()->released()->create(['is_hidden' => false]);
    $spoiler = Keyword::factory()->spoiler()->create();
    $character->keywords()->attach($spoiler);

    $keywords = fn (string $url) => collect($this->getJson($url)->assertOk()->json('data.keywords'))->pluck('id')->all();

    expect($keywords("/api/v1/characters/{$character->slug}"))->toBe([])
        ->and($keywords("/api/v1/characters/{$character->slug}?include=spoiler"))->toBe([$spoiler->id]);
});

// --- the site: Spoilers are public

it('shows a Spoiler character page to anyone', function () {
    $character = Character::factory()->spoiler()->create(['is_hidden' => false]);
    Miniature::factory()->for($character)->create();

    $this->get("/characters/{$character->slug}")->assertOk();
});

// --- sitemap and command palette

it('leaves Spoiler and Beta content out of the sitemap', function () {
    $mini = fn (Character $c) => Miniature::factory()->for($c)->create();
    $released = Character::factory()->released()->create(['is_hidden' => false, 'name' => 'Sitemap Released Zorp', 'title' => null]);
    $spoiler = Character::factory()->spoiler()->create(['is_hidden' => false, 'name' => 'Sitemap Spoiler Quux', 'title' => null]);
    $beta = Character::factory()->beta()->create(['is_hidden' => false, 'name' => 'Sitemap Beta Blorp', 'title' => null]);
    foreach ([$released, $spoiler, $beta] as $c) {
        $mini($c);
    }
    $releasedKeyword = Keyword::factory()->released()->create(['name' => 'Sitemap Released Kw Wibble']);
    $spoilerKeyword = Keyword::factory()->spoiler()->create(['name' => 'Sitemap Spoiler Kw Wobble']);

    $xml = $this->actingAs(betaTester())->get('/sitemap.xml')->assertOk()->streamedContent();

    expect($xml)->toContain($released->slug)->not->toContain($spoiler->slug)->not->toContain($beta->slug)
        ->and($xml)->toContain($releasedKeyword->slug)->not->toContain($spoilerKeyword->slug);
});

it('keeps Beta out of the command palette, even when a tester builds it, and labels Spoilers', function () {
    Cache::flush();
    $released = Character::factory()->released()->create(['is_hidden' => false, 'name' => 'Released Card', 'title' => null]);
    $spoiler = Character::factory()->spoiler()->create(['is_hidden' => false, 'name' => 'Spoiler Card', 'title' => null]);
    $beta = Character::factory()->beta()->create(['is_hidden' => false, 'name' => 'Beta Card', 'title' => null]);
    foreach ([$released, $spoiler, $beta] as $c) {
        Miniature::factory()->for($c)->create();
    }
    $betaKeyword = Keyword::factory()->beta()->create(['name' => 'Beta Keyword']);
    $spoilerKeyword = Keyword::factory()->spoiler()->create(['name' => 'Spoiler Keyword']);

    // A tester is first to build the cached catalog; nobody else may see Beta in it afterwards.
    $json = $this->actingAs(betaTester())->getJson('/command')->assertOk()->json();
    $names = collect($json['characters'])->pluck('name')->all();
    $keywordNames = collect($json['keywords'])->pluck('name')->all();

    expect($names)->toContain('Released Card', 'Spoiler Card (Spoiler)')->not->toContain('Beta Card')
        ->and($keywordNames)->toContain('Spoiler Keyword (Spoiler)')->not->toContain('Beta Keyword');
});

// --- the pages carry the status so the cards can flag it

function pageProps($response): array
{
    return $response->assertOk()->viewData('page')['props'];
}

it('sends the status with the keyword, marker, token, ability, action and trigger pages', function (string $url, string $model, string $prop) {
    $model::factory()->spoiler()->create();

    $rows = pageProps($this->get($url))[$prop];
    $rows = $rows['data'] ?? $rows;

    expect(collect($rows)->pluck('release_status')->all())->toContain('spoiler');
})->with([
    ['/keywords', Keyword::class, 'keywords'],
    ['/markers', Marker::class, 'markers'],
    ['/tokens', Token::class, 'tokens'],
    ['/abilities', Ability::class, 'abilities'],
    ['/actions', Action::class, 'actions'],
    ['/triggers', Trigger::class, 'triggers'],
]);

it('sends the status with a faction page\'s characters and their sculpts', function () {
    $character = Character::factory()->spoiler()->create(['is_hidden' => false, 'faction' => 'guild']);
    Miniature::factory()->for($character)->spoiler()->create();

    $props = pageProps($this->get('/factions/guild'));
    $row = collect($props['characters']['data'] ?? $props['characters'])->firstWhere('id', $character->id);

    expect($row['release_status'])->toBe('spoiler')
        ->and($row['standard_miniatures'][0]['release_status'])->toBe('spoiler');
});
