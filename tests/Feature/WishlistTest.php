<?php

use App\Models\Character;
use App\Models\Keyword;
use App\Models\Miniature;
use App\Models\Package;
use App\Models\TOS\Unit;
use App\Models\TOS\UnitSculpt;
use App\Models\User;
use App\Models\Wishlist;
use App\Models\WishlistItem;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->other = User::factory()->create();
    $this->wishlist = $this->user->wishlists()->create(['name' => 'Buy next']);
    $this->character = named('Zoraida');
    $this->mini = Miniature::factory()->create(['character_id' => $this->character->id]);
});

/** A character with exactly this name (the factory gives one in twenty a random title, which would change display_name). */
function named(string $name, array $extra = []): Character
{
    return Character::factory()->create(['name' => $name, 'display_name' => $name, 'title' => null, 'slug' => \Illuminate\Support\Str::slug($name), ...$extra]);
}

function wish(Wishlist $wishlist, $model, array $extra = []): WishlistItem
{
    return WishlistItem::create(['wishlist_id' => $wishlist->id, 'wishlistable_type' => $model::class, 'wishlistable_id' => $model->id, ...$extra]);
}

// ─── Index, create, rename, delete ───

it('lists only my wishlists, with what each holds', function () {
    wish($this->wishlist, $this->character);
    $this->other->wishlists()->create(['name' => 'Not mine']);

    $this->actingAs($this->user)->get(route('wishlists.index'))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('Wishlists/Index')
            ->has('wishlists', 1)
            ->where('wishlists.0.name', 'Buy next')
            ->where('wishlists.0.items_count', 1)
            ->where('wishlists.0.kinds.character', 1));
});

it('needs a signed-in user for the wishlist pages', function () {
    $this->get(route('wishlists.index'))->assertRedirect();
});

it('creates a wishlist and opens it', function () {
    $this->actingAs($this->user)->post(route('wishlists.store'), ['name' => 'Gifts'])->assertRedirect();

    expect($this->user->wishlists()->where('name', 'Gifts')->exists())->toBeTrue();
});

it('rejects a blank or over-long wishlist name', function (string $name) {
    $this->actingAs($this->user)->post(route('wishlists.store'), ['name' => $name])->assertSessionHasErrors('name');
})->with(['blank' => '', 'too long' => str_repeat('a', 101)]);

it('stops at 50 wishlists', function () {
    for ($i = 0; $i < 49; $i++) {
        $this->user->wishlists()->create(['name' => "L{$i}"]);
    }

    $this->actingAs($this->user)->post(route('wishlists.store'), ['name' => 'One too many'])->assertSessionHasErrors('name');
    expect($this->user->wishlists()->count())->toBe(50);
});

it('renames a wishlist, for its owner only', function () {
    $this->actingAs($this->user)->put(route('wishlists.update', $this->wishlist), ['name' => 'Renamed'])->assertRedirect();
    expect($this->wishlist->fresh()->name)->toBe('Renamed');

    $this->actingAs($this->other)->put(route('wishlists.update', $this->wishlist), ['name' => 'Hacked'])->assertForbidden();
    expect($this->wishlist->fresh()->name)->toBe('Renamed');
});

it('deletes a wishlist and its items, for its owner only', function () {
    wish($this->wishlist, $this->character);

    $this->actingAs($this->other)->delete(route('wishlists.destroy', $this->wishlist))->assertForbidden();
    $this->actingAs($this->user)->delete(route('wishlists.destroy', $this->wishlist))->assertRedirect(route('wishlists.index'));

    // (its items go with it through the foreign key's cascade, which the in-memory test database does not enforce)
    expect(Wishlist::find($this->wishlist->id))->toBeNull();
});

it('duplicates a wishlist with its notes and priorities', function () {
    wish($this->wishlist, $this->character, ['notes' => 'Check the sculpt', 'priority' => 3]);

    $this->actingAs($this->user)->post(route('wishlists.duplicate', $this->wishlist))->assertRedirect();

    $copy = $this->user->wishlists()->where('name', 'Buy next (copy)')->first();
    expect($copy)->not->toBeNull()
        ->and($copy->items()->first()->notes)->toBe('Check the sculpt')
        ->and($copy->items()->first()->priority)->toBe(3)
        ->and($this->wishlist->items()->count())->toBe(1);

    $this->actingAs($this->other)->post(route('wishlists.duplicate', $this->wishlist))->assertForbidden();
});

// ─── Show ───

it('shows the owner the list in one shape, with the keyword list and what they own', function () {
    wish($this->wishlist, $this->character);
    $this->user->collectionMiniatures()->attach($this->mini->id, ['quantity' => 1]);
    Keyword::factory()->create();

    $this->actingAs($this->user)->get(route('wishlists.show', $this->wishlist))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('Wishlists/Show')
            ->where('is_owner', true)
            ->has('items', 1)
            ->where('items.0.type', 'character')
            ->where('items.0.name', 'Zoraida')
            ->where('items.0.owned', true)
            ->has('keywords', 1)
            ->missing('searchable'));
});

it('sends someone else nothing extra: no catalogue, no keyword list', function () {
    $this->wishlist->update(['is_public' => true]);
    wish($this->wishlist, $this->character);
    Keyword::factory()->create();

    $this->actingAs($this->other)->get(route('wishlists.share', $this->wishlist->share_code))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->component('Wishlists/Show')
            ->where('is_owner', false)
            ->where('owner_name', null)
            ->has('items', 1)
            ->where('items.0.owned', false)
            ->where('keywords', [])
            ->missing('searchable'));
});

it('keeps another person away from a private wishlist', function () {
    $this->actingAs($this->other)->get(route('wishlists.show', $this->wishlist))->assertForbidden();
    $this->actingAs($this->other)->get(route('wishlists.share', $this->wishlist->share_code))->assertForbidden();
    $this->get(route('wishlists.share', $this->wishlist->share_code))->assertForbidden();
});

it('lets a visitor who is not signed in see a public wishlist', function () {
    $this->wishlist->update(['is_public' => true]);

    $this->get(route('wishlists.share', $this->wishlist->share_code))->assertOk();
});

it('lists the highest priority first', function () {
    $second = named('Aaron');
    wish($this->wishlist, $second);
    wish($this->wishlist, $this->character, ['priority' => 3]);

    $this->actingAs($this->user)->get(route('wishlists.show', $this->wishlist))
        ->assertInertia(fn ($p) => $p->where('items.0.name', 'Zoraida')->where('items.1.name', 'Aaron'));
});

// ─── Adding ───

it('adds a character, a miniature and a package, and does not add one twice', function () {
    $package = Package::factory()->create();

    foreach ([['character', $this->character->id], ['miniature', $this->mini->id], ['package', $package->id], ['character', $this->character->id]] as [$type, $id]) {
        $this->actingAs($this->user)->post(route('wishlists.items.add', $this->wishlist), ['type' => $type, 'id' => $id])->assertRedirect();
    }

    expect($this->wishlist->items()->count())->toBe(3);
});

it('does not add a hidden character or a miniature of one', function () {
    $hidden = Character::factory()->create(['is_hidden' => true]);
    $hiddenMini = Miniature::factory()->create(['character_id' => $hidden->id]);

    $this->actingAs($this->user)->post(route('wishlists.items.add', $this->wishlist), ['type' => 'character', 'id' => $hidden->id])->assertNotFound();
    $this->actingAs($this->user)->post(route('wishlists.items.add', $this->wishlist), ['type' => 'miniature', 'id' => $hiddenMini->id])->assertNotFound();

    expect($this->wishlist->items()->count())->toBe(0);
});

it('keeps notes and priority when an item is put back (Undo)', function () {
    $this->actingAs($this->user)->post(route('wishlists.items.add', $this->wishlist), [
        'type' => 'character', 'id' => $this->character->id, 'notes' => 'Metal one', 'priority' => 2,
    ])->assertRedirect();

    $item = $this->wishlist->items()->first();
    expect($item->notes)->toBe('Metal one')->and($item->priority)->toBe(2);
});

it('does not add to someone else’s wishlist', function () {
    $this->actingAs($this->other)->post(route('wishlists.items.add', $this->wishlist), ['type' => 'character', 'id' => $this->character->id])->assertForbidden();

    expect($this->wishlist->items()->count())->toBe(0);
});

it('adds a keyword’s characters and their packages', function () {
    $keyword = Keyword::factory()->create();
    $this->character->keywords()->attach($keyword->id);
    $package = Package::factory()->create();
    $package->characters()->attach($this->character->id);

    $this->actingAs($this->user)->post(route('wishlists.add_keyword', $this->wishlist), ['keyword_id' => $keyword->id])->assertRedirect();

    expect($this->wishlist->items()->count())->toBe(2);
});

// ─── Search ───

it('searches the catalogue for the owner, leaving out what is already on the list', function () {
    named('Zorro');
    named('Hidden Zora', ['is_hidden' => true]);
    wish($this->wishlist, $this->character);

    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=character&q=zor')
        ->assertOk()
        ->assertJsonCount(1, 'results')
        ->assertJsonPath('results.0.name', 'Zorro');
});

it('searches the other kinds too', function () {
    $unit = Unit::factory()->withSides()->create(['name' => 'Widowmaker']);
    UnitSculpt::factory()->forUnit($unit)->create();
    Package::factory()->create(['name' => 'Widow Starter']);

    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=unit&q=widow')->assertJsonPath('results.0.name', 'Widowmaker');
    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=package&q=widow')->assertJsonPath('results.0.name', 'Widow Starter');
    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=unit_sculpt&q=widow')->assertOk();
    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=miniature&q=place')->assertOk();
});

it('only lets the owner search, and wants a real query', function () {
    $this->actingAs($this->other)->getJson(route('wishlists.search', $this->wishlist).'?type=character&q=zor')->assertForbidden();
    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=character&q=z')->assertStatus(422);
    $this->actingAs($this->user)->getJson(route('wishlists.search', $this->wishlist).'?type=garbage&q=zor')->assertStatus(422);
});

// ─── Notes, priority, remove ───

it('saves notes and priority, and clears blank notes', function () {
    $item = wish($this->wishlist, $this->character);
    $url = route('wishlists.items.update', [$this->wishlist, $item]);

    $this->actingAs($this->user)->patch($url, ['notes' => ' Wait for the sale ', 'priority' => 3])->assertRedirect();
    expect($item->fresh()->notes)->toBe('Wait for the sale')->and($item->fresh()->priority)->toBe(3);

    $this->actingAs($this->user)->patch($url, ['notes' => '   ', 'priority' => 0]);
    expect($item->fresh()->notes)->toBeNull();
});

it('rejects a priority out of range or notes that are too long', function (array $payload, string $field) {
    $item = wish($this->wishlist, $this->character);

    $this->actingAs($this->user)->patch(route('wishlists.items.update', [$this->wishlist, $item]), $payload)->assertSessionHasErrors($field);
})->with([
    'priority 4' => [['priority' => 4], 'priority'],
    'priority missing' => [['notes' => 'x'], 'priority'],
    'notes too long' => [['priority' => 1, 'notes' => str_repeat('a', 501)], 'notes'],
]);

it('only lets the owner edit an item, and only an item of that wishlist', function () {
    $item = wish($this->wishlist, $this->character);
    $elsewhere = wish($this->other->wishlists()->create(['name' => 'Theirs']), $this->character);

    $this->actingAs($this->other)->patch(route('wishlists.items.update', [$this->wishlist, $item]), ['priority' => 1])->assertForbidden();
    $this->actingAs($this->user)->patch(route('wishlists.items.update', [$this->wishlist, $elsewhere]), ['priority' => 1])->assertNotFound();
});

it('removes an item, and refuses an item of another wishlist', function () {
    $item = wish($this->wishlist, $this->character);
    $elsewhere = wish($this->other->wishlists()->create(['name' => 'Theirs']), $this->character);

    $this->actingAs($this->user)->delete(route('wishlists.items.remove', [$this->wishlist, $elsewhere]))->assertNotFound();
    $this->actingAs($this->user)->delete(route('wishlists.items.remove', [$this->wishlist, $item]))->assertRedirect();

    expect(WishlistItem::find($item->id))->toBeNull()->and(WishlistItem::find($elsewhere->id))->not->toBeNull();
});

it('removes several items at once and leaves other wishlists alone', function () {
    $a = wish($this->wishlist, $this->character);
    $b = wish($this->wishlist, $this->mini);
    $elsewhere = wish($this->other->wishlists()->create(['name' => 'Theirs']), $this->character);

    $this->actingAs($this->user)->post(route('wishlists.items.remove_many', $this->wishlist), ['item_ids' => [$a->id, $b->id, $elsewhere->id]])->assertRedirect();

    expect($this->wishlist->items()->count())->toBe(0)->and(WishlistItem::find($elsewhere->id))->not->toBeNull();
    $this->actingAs($this->user)->post(route('wishlists.items.remove_many', $this->wishlist), ['item_ids' => []])->assertSessionHasErrors('item_ids');
});

// ─── Got it ───

it('moves items to the collection and takes them off the wishlist', function () {
    $package = Package::factory()->create();
    $a = wish($this->wishlist, $this->character);
    $b = wish($this->wishlist, $package);
    $unit = Unit::factory()->withSides()->create();
    $sculpt = UnitSculpt::factory()->forUnit($unit)->create();
    $c = wish($this->wishlist, $unit);

    $this->actingAs($this->user)->post(route('wishlists.items.acquire', $this->wishlist), ['item_ids' => [$a->id, $b->id, $c->id]])->assertRedirect();

    expect($this->wishlist->items()->count())->toBe(0)
        ->and($this->user->collectionMiniatures()->allRelatedIds()->all())->toContain($this->mini->id)
        ->and($this->user->collectionPackages()->allRelatedIds()->all())->toContain($package->id)
        ->and($this->user->collectionUnitSculpts()->allRelatedIds()->all())->toContain($sculpt->id);
});

it('does not change a quantity already in the collection', function () {
    $this->user->collectionMiniatures()->attach($this->mini->id, ['quantity' => 3]);
    $item = wish($this->wishlist, $this->mini);

    $this->actingAs($this->user)->post(route('wishlists.items.acquire', $this->wishlist), ['item_ids' => [$item->id]]);

    expect($this->user->collectionMiniatures()->first()->pivot->quantity)->toBe(3);
});

it('only moves items of the owner’s own wishlist', function () {
    $item = wish($this->wishlist, $this->character);

    $this->actingAs($this->other)->post(route('wishlists.items.acquire', $this->wishlist), ['item_ids' => [$item->id]])->assertForbidden();
    expect($this->other->collectionMiniatures()->count())->toBe(0);
});

// ─── Sharing ───

it('toggles public for the owner only', function () {
    $this->actingAs($this->other)->post(route('wishlists.toggle_public', $this->wishlist))->assertForbidden();
    $this->actingAs($this->user)->post(route('wishlists.toggle_public', $this->wishlist))->assertRedirect();
    expect($this->wishlist->fresh()->is_public)->toBeTrue();
    $this->actingAs($this->user)->post(route('wishlists.toggle_public', $this->wishlist));
    expect($this->wishlist->fresh()->is_public)->toBeFalse();
});

it('links a package to the page for its game system', function () {
    $malifaux = Package::factory()->create(['game_system' => \App\Enums\GameSystemEnum::Malifaux]);
    $tos = Package::factory()->create(['game_system' => \App\Enums\GameSystemEnum::Tos]);
    wish($this->wishlist, $malifaux);
    wish($this->wishlist, $tos);

    $this->actingAs($this->user)->get(route('wishlists.show', $this->wishlist))
        ->assertOk()
        ->assertInertia(fn ($p) => $p->where('items', fn ($items) => collect($items)->pluck('href')->sort()->values()->all() === collect([
            route('packages.view', $malifaux->slug), route('tos.packages.view', $tos->slug),
        ])->sort()->values()->all()));
});

it('names the owner on the shared page only when they chose to', function () {
    $this->wishlist->update(['is_public' => true]);

    $this->actingAs($this->user)->put(route('wishlists.update', $this->wishlist), ['show_owner_name' => true])->assertRedirect();
    expect($this->wishlist->fresh()->show_owner_name)->toBeTrue()->and($this->wishlist->fresh()->name)->toBe('Buy next');

    $this->get(route('wishlists.share', $this->wishlist->share_code))
        ->assertInertia(fn ($p) => $p->where('owner_name', $this->user->name));

    $this->actingAs($this->user)->put(route('wishlists.update', $this->wishlist), ['show_owner_name' => false]);
    $this->get(route('wishlists.share', $this->wishlist->share_code))
        ->assertInertia(fn ($p) => $p->where('owner_name', null));

    $this->actingAs($this->other)->put(route('wishlists.update', $this->wishlist), ['show_owner_name' => true])->assertForbidden();
});

it('still needs a name to rename a wishlist', function () {
    $this->actingAs($this->user)->put(route('wishlists.update', $this->wishlist), ['name' => ''])->assertSessionHasErrors('name');
});
