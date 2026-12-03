# Wishlist

A player's shopping lists: characters, miniatures, packages, TOS units and TOS sculpts they want, with a priority and a note on each. "Got it" moves an item
to the collection. A list can be made public and shared by link. Lists hold either game system's items (the page does not force a game mode).

## Where things are

| What | File |
|---|---|
| Routes (`wishlists.*`) | `routes/web.php` (the `wishlists` group; `share` is public, the rest need sign-in) |
| Controller | `app/Http/Controllers/WishlistController.php` |
| Requests | `app/Http/Requests/Wishlist/` (store, update, add item, update item, item ids, search, add keyword) |
| Policy | `app/Policies/WishlistPolicy.php` (`view`, `update`, `delete`, `viewShare`) |
| Models | `Wishlist` (`share_code`, `is_public`), `WishlistItem` (morph `wishlistable`, `notes`, `priority` 0 none / 1 low / 2 medium / 3 high) |
| The page's item list | `app/Support/Wishlist/WishlistItems.php`: one flat shape for every kind, where each links, and `owned` (owner only) |
| "Got it" | `app/Support/Wishlist/MoveToCollection.php` (mirrors the collection's own add buttons) |
| Pages | `pages/Wishlists/Index.vue`, `Show.vue`; row: `components/Wishlist/WishlistItemRow.vue` (+ `wishlistTypes.ts`) |
| "Add to wishlist" card on a character, package, unit page | `components/AddToWishlist.vue`, fed by the shared `auth.wishlists` / `auth.wishlist_items` props |

## Rules worth knowing

- **The catalogue is never sent to the page.** Adding searches on demand (`wishlists.search`, owner only, 20 results, leaves out what is already on the list).
  Someone viewing a shared list gets only its items: no keyword list, no search data.
- Items are listed by priority (high first), then name. The page can also sort by name or newest.
- `addItem` accepts only what a visitor could open: a hidden or non-standard character, or a miniature of one, is a 404. Adding twice is a no-op. The same
  endpoint takes optional `notes` and `priority`, which is how Undo puts a removed item back.
- `acquire` ("Got it", one or many) moves items in a transaction and deletes them from the list; it never lowers a quantity already in the collection.
  A package adds the package and what it holds; a TOS unit adds its first sculpt.
- Limits: 50 wishlists per user, names up to 100 characters, notes up to 500, 200 items per bulk call.
- A public list shows the items, notes and priorities. The owner's account name is hidden unless they tick "Show my name on the shared page" (`show_owner_name`, off by default). Making a list public asks first.
- The shared `auth.wishlist_items` prop (one small query per signed-in page load) is left as it is: Inertia skips it on partial reloads, and caching it would need invalidation on every wishlist write for little gain.
- Duplicating copies items with their notes and priorities and names the copy "<name> (copy)".

## Tests

`tests/Feature/WishlistTest.php` (every controller method, ownership, the shared view, search, Got it), `WishlistTosItemsTest.php` (TOS kinds, the shared prop),
plus the policy and rejection sweeps.
