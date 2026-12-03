<?php

namespace App\Http\Controllers;

use App\Http\Requests\Wishlist\WishlistAddItemRequest;
use App\Http\Requests\Wishlist\WishlistAddKeywordRequest;
use App\Http\Requests\Wishlist\WishlistItemIdsRequest;
use App\Http\Requests\Wishlist\WishlistSearchRequest;
use App\Http\Requests\Wishlist\WishlistStoreRequest;
use App\Http\Requests\Wishlist\WishlistUpdateItemRequest;
use App\Http\Requests\Wishlist\WishlistUpdateRequest;
use App\Models\Character;
use App\Models\Keyword;
use App\Models\Miniature;
use App\Models\Package;
use App\Models\TOS\Unit;
use App\Models\TOS\UnitSculpt;
use App\Models\Wishlist;
use App\Models\WishlistItem;
use App\Support\Wishlist\MoveToCollection;
use App\Support\Wishlist\WishlistItems;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class WishlistController extends Controller
{
    public function index()
    {
        $wishlists = Auth::user()->wishlists()
            ->withCount('items')
            ->orderBy('created_at', 'desc')
            ->get();

        // what is in each list, by kind ("12 characters, 3 packages"), in one query
        $kinds = WishlistItem::query()
            ->whereIn('wishlist_id', $wishlists->pluck('id'))
            ->selectRaw('wishlist_id, wishlistable_type, count(*) as total')
            ->groupBy('wishlist_id', 'wishlistable_type')
            ->get()
            ->groupBy('wishlist_id');

        return inertia('Wishlists/Index', [
            'wishlists' => $wishlists->map(fn (Wishlist $w) => [
                'id' => $w->id,
                'name' => $w->name,
                'share_code' => $w->share_code,
                'is_public' => $w->is_public,
                'items_count' => $w->items_count,
                'created_at' => $w->created_at?->toDateString(),
                'updated_at' => $w->updated_at?->toDateString(),
                'kinds' => collect($kinds->get($w->id, []))->mapWithKeys(fn ($row) => [self::KIND[$row->wishlistable_type] ?? 'other' => (int) $row->total]),
            ])->values(),
        ]);
    }

    /** The short name of each kind of item, for the counts on the list of wishlists. */
    private const KIND = [
        Character::class => 'character',
        Miniature::class => 'miniature',
        Package::class => 'package',
        Unit::class => 'unit',
        UnitSculpt::class => 'unit_sculpt',
    ];

    public function store(WishlistStoreRequest $request)
    {
        $validated = $request->validated();

        $wishlist = Auth::user()->wishlists()->create($validated);

        return redirect()->route('wishlists.show', $wishlist);
    }

    public function show(Wishlist $wishlist)
    {
        $this->authorize('view', $wishlist);

        return inertia('Wishlists/Show', $this->page($wishlist, Auth::user()));
    }

    public function share(string $shareCode)
    {
        $wishlist = Wishlist::where('share_code', $shareCode)->firstOrFail();

        // viewShare honors the `is_public` flag and supports anonymous viewers
        // — the `share` route lives outside auth middleware, unlike `show`.
        abort_unless(Gate::allows('viewShare', $wishlist), 403, 'This wishlist is private.');

        return inertia('Wishlists/Show', [
            ...$this->page($wishlist, Auth::user()),
            // the owner's name only when the owner chose to show it
            'owner_name' => $wishlist->show_owner_name ? $wishlist->user->name : null,
        ]);
    }

    public function update(WishlistUpdateRequest $request, Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        $validated = $request->validated();

        $wishlist->update($validated);

        return back();
    }

    public function destroy(Wishlist $wishlist)
    {
        $this->authorize('delete', $wishlist);

        $wishlist->delete();

        return redirect()->route('wishlists.index');
    }

    /** A copy of a wishlist with all its items (notes and priorities too), named "<name> (copy)". */
    public function duplicate(Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        if (Auth::user()->wishlists()->count() >= WishlistStoreRequest::MAX_PER_USER) {
            return back()->withErrors(['name' => 'You can have up to '.WishlistStoreRequest::MAX_PER_USER.' wishlists.']);
        }

        $copy = DB::transaction(function () use ($wishlist) {
            $copy = Auth::user()->wishlists()->create(['name' => Str::limit($wishlist->name, 92, '').' (copy)']);
            /** @var \Illuminate\Database\Eloquent\Collection<int, WishlistItem> $items */
            $items = $wishlist->items()->get();
            foreach ($items as $item) {
                $copy->items()->create([
                    'wishlistable_type' => $item->wishlistable_type,
                    'wishlistable_id' => $item->wishlistable_id,
                    'notes' => $item->notes,
                    'priority' => $item->priority,
                ]);
            }

            return $copy;
        });

        return redirect()->route('wishlists.show', $copy);
    }

    public function addItem(WishlistAddItemRequest $request, Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        $validated = $request->validated();

        $modelClass = array_search($validated['type'], self::KIND, true);
        abort_unless(is_string($modelClass), 422);

        // what a visitor could not open on the site cannot be wished for either
        $query = match ($modelClass) {
            Character::class => Character::standard()->where('is_hidden', false),
            Miniature::class => Miniature::query()->whereHas('character', fn ($q) => $q->standard()->where('is_hidden', false)), // @phpstan-ignore method.notFound
            default => $modelClass::query(),
        };
        $model = $query->findOrFail($validated['id']);

        $item = WishlistItem::firstOrCreate([
            'wishlist_id' => $wishlist->id,
            'wishlistable_type' => $modelClass,
            'wishlistable_id' => $model->id,
        ]);
        if ($item->wasRecentlyCreated && (isset($validated['notes']) || isset($validated['priority']))) {
            $item->update(['notes' => $validated['notes'] ?? null, 'priority' => $validated['priority'] ?? 0]);
        }

        return back();
    }

    /** Notes and priority for one item. */
    public function updateItem(WishlistUpdateItemRequest $request, Wishlist $wishlist, WishlistItem $wishlistItem)
    {
        $this->authorize('update', $wishlist);
        abort_unless($wishlistItem->wishlist_id === $wishlist->id, 404);

        $validated = $request->validated();
        $wishlistItem->update([
            'notes' => isset($validated['notes']) && trim($validated['notes']) !== '' ? trim($validated['notes']) : null,
            'priority' => $validated['priority'],
        ]);

        return back();
    }

    public function removeItem(Wishlist $wishlist, WishlistItem $wishlistItem)
    {
        $this->authorize('update', $wishlist);
        abort_unless($wishlistItem->wishlist_id === $wishlist->id, 404);

        $wishlistItem->delete();

        return back();
    }

    public function removeItems(WishlistItemIdsRequest $request, Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        $wishlist->items()->whereIn('id', $request->validated()['item_ids'])->delete();

        return back();
    }

    /** "Got it": put the chosen items in the collection and take them off the wishlist. */
    public function acquire(WishlistItemIdsRequest $request, Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        $user = Auth::user();
        DB::transaction(function () use ($request, $wishlist, $user) {
            /** @var \Illuminate\Database\Eloquent\Collection<int, WishlistItem> $items */
            $items = $wishlist->items()->whereIn('id', $request->validated()['item_ids'])->with('wishlistable')->get();
            foreach ($items as $item) {
                if ($item->wishlistable) {
                    MoveToCollection::move($user, $item->wishlistable);
                }
                $item->delete();
            }
        });

        return back();
    }

    /** The owner's search box for adding items: the best 20 matches of one kind that are not on the wishlist yet. */
    public function search(WishlistSearchRequest $request, Wishlist $wishlist): JsonResponse
    {
        $this->authorize('update', $wishlist);

        $validated = $request->validated();
        $like = '%'.addcslashes($validated['q'], '%_\\').'%';
        $type = $validated['type'];
        $modelClass = (string) array_search($type, self::KIND, true);
        $have = $wishlist->items()->where('wishlistable_type', $modelClass)->pluck('wishlistable_id');

        $rows = match ($type) {
            'character' => Character::standard()->where('is_hidden', false)->whereNotIn('id', $have)
                ->where(fn ($q) => $q->where('display_name', 'like', $like)->orWhere('faction', 'like', $like))
                ->orderBy('display_name')->limit(20)->get(['id', 'display_name', 'faction'])
                ->map(fn (Character $c) => ['id' => $c->id, 'name' => $c->display_name, 'subtitle' => $c->faction->label()]),
            'miniature' => Miniature::with('character:id,display_name')->whereNotIn('id', $have)
                ->whereHas('character', fn ($q) => $q->standard()->where('is_hidden', false)) // @phpstan-ignore method.notFound
                ->where('display_name', 'like', $like)->orderBy('display_name')->limit(20)->get(['id', 'display_name', 'character_id'])
                ->map(fn (Miniature $m) => ['id' => $m->id, 'name' => $m->display_name, 'subtitle' => $m->character->display_name]),
            'package' => Package::whereNotIn('id', $have)->where('name', 'like', $like)->orderBy('name')->limit(20)->get(['id', 'name'])
                ->map(fn (Package $p) => ['id' => $p->id, 'name' => $p->name, 'subtitle' => null]),
            'unit' => Unit::notCombinedArmsChild()->whereNotIn('id', $have)->where('name', 'like', $like)->orderBy('name')->limit(20)->get(['id', 'name'])
                ->map(fn (Unit $u) => ['id' => $u->id, 'name' => $u->name, 'subtitle' => null]),
            default => UnitSculpt::with('unit:id,name')->whereNotIn('id', $have)
                ->where(fn ($q) => $q->where('name', 'like', $like)->orWhereHas('unit', fn ($u) => $u->where('name', 'like', $like)))
                ->orderBy('name')->limit(20)->get(['id', 'name', 'unit_id'])
                ->map(fn (UnitSculpt $s) => ['id' => $s->id, 'name' => $s->name ?? $s->unit->name, 'subtitle' => $s->unit->name]),
        };

        return response()->json(['results' => $rows->values()]);
    }

    public function addKeyword(WishlistAddKeywordRequest $request, Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        $validated = $request->validated();

        $keyword = Keyword::standard()->with(['characters' => function ($q) {
            $q->standard()->where('is_hidden', false) // @phpstan-ignore method.notFound
                ->with('packages');
        }])->findOrFail($validated['keyword_id']);

        DB::transaction(function () use ($wishlist, $keyword) {
            foreach ($keyword->characters as $character) {
                WishlistItem::firstOrCreate([
                    'wishlist_id' => $wishlist->id,
                    'wishlistable_type' => Character::class,
                    'wishlistable_id' => $character->id,
                ]);

                foreach ($character->packages as $package) {
                    WishlistItem::firstOrCreate([
                        'wishlist_id' => $wishlist->id,
                        'wishlistable_type' => Package::class,
                        'wishlistable_id' => $package->id,
                    ]);
                }
            }
        });

        return back();
    }

    public function togglePublic(Wishlist $wishlist)
    {
        $this->authorize('update', $wishlist);

        $wishlist->update(['is_public' => ! $wishlist->is_public]);

        return back();
    }

    /**
     * What the Show page gets. The owner also gets the keyword list (a few hundred names) for "Add by keyword"; everyone else gets only the
     * items, since a shared wishlist has nothing to add to and the catalogue is searched on demand (`search`), never sent whole.
     *
     * @return array<string, mixed>
     */
    private function page(Wishlist $wishlist, ?\App\Models\User $viewer): array
    {
        $isOwner = $viewer !== null && $viewer->id === $wishlist->user_id;

        return [
            'wishlist' => [
                'id' => $wishlist->id,
                'name' => $wishlist->name,
                'share_code' => $wishlist->share_code,
                'is_public' => $wishlist->is_public,
                'show_owner_name' => $wishlist->show_owner_name,
            ],
            'items' => WishlistItems::for($wishlist, $isOwner ? $viewer : null),
            'keywords' => $isOwner ? Keyword::standard()->orderBy('name')->get(['id', 'name', 'slug']) : [],
            'is_owner' => $isOwner,
        ];
    }
}
