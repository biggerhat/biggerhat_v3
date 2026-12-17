# Performance notes

What was measured, what was fixed, what to configure on the server, and what is still open.
Numbers come from the local audit database (see [ui-audit.md](ui-audit.md)); treat them as relative.

## Measuring

```bash
# One path per line. Replays each as an Inertia XHR in-process; prints queries, repeated-query count
# (dup >= 5 is the N+1 signature), DB/wall time and props size. --props adds the heaviest props.
php scripts/ui-audit/profile.php guest urls.txt --props
php scripts/ui-audit/profile.php admin urls.txt
```

`php artisan route:list --json --method=GET` is a quick way to build `urls.txt`. The local database needs
catalog data **and** realistic volume for the area under test (TOS, blog, channels, packages are empty after
`app:seed-from-prod`; the seeders/factories under `database/` fill them) — an N+1 is invisible on three rows.

For browser-side checks (axe, layout, tiny text) use `scripts/ui-audit/audit.cjs`; for bundle sizes read the
`vite build` output.

## Baseline from the Nov 2026 audit

- **No N+1 anywhere** on ~85 public and ~110 admin GET routes: the most-repeated query shape runs ≤ 2 times.
  Heaviest route is `/admin` (≈ 20 queries, cached dashboard counts).
- Per-request cost that *was* paid on every page: three `Schema::hasTable` probes
  (`information_schema` on MySQL) from the shared Inertia props. Removed — see below.

## Fixed

| Area | Before | After |
|---|---|---|
| Ziggy route table in every Inertia XHR | 55 KB (guest) / 93 KB (admin) per navigation | `location` only; the table ships once in the first HTML (the client builds routes from `@routes`) |
| `auth.user` for admins | 19 KB (Spatie `permissions`/`roles` relations serialized) | 2.5 KB |
| `/admin` payload | 137 KB | 25 KB |
| Admin index tables (actions, abilities, triggers, characters, miniatures, crew/character upgrades) | 180–480 KB of full rows | only the rendered columns (`/admin/actions` 322 KB → 84 KB) |
| Admin upgrade form option lists | whole Ability/Trigger/Token/Marker rows | `id, name` |
| `/factions/{faction}` | 325 KB (every character's actions + triggers, loaded only for the suit tally) | 156 KB |
| `/command` (Cmd-K catalog, fetched at idle on every page) | 12 queries, uncached | cached 10 min server-side, `Cache-Control: public, max-age=300` |
| Echo / `pusher-js` | in the main bundle, websocket opened on **every** page view (guests included) | lazy `lib/echo.ts#loadEcho()`; only pages with a channel (logged-in notifications, tracker, tournaments, campaigns, loot admin) load it |
| Service worker | precached all 337 build files (5.1 MB) for every new visitor and on every deploy | precaches 9 shell files (168 KB); route chunks are cached on first use (`build-js`) |
| Shared-prop DB guards | 3 `Schema::hasTable` per request | try/catch around the query, zero cost on the happy path |

Rules that came out of this:

- Admin index tables load **only the columns they render** (`->select([...])`). If a trimmed model has
  `$appends` accessors (e.g. `Character::faction_color` needs `faction`), the relation must select what the
  accessor reads or the page 500s (`preventAccessingMissingAttributes`). `AdminIndexScaleTest` covers this.
- Anything that opens a socket or pulls a large library belongs behind a dynamic import, not in `app.ts`.
| Advanced Search with many filter values (`/advanced`, `/tos/search`) | one `whereHas()` per value: 8 AND-ed keywords kept MySQL planning for 20 s on a 60-row table, 30 for 11+ minutes (once held a connection for days) | one subquery per list (`Search::whereHasAll`), values capped (30, 100 characters, no repeats), AND clauses that need their own subquery capped at 4, 8 s database time limit, per-IP rate limit; the same requests answer in 0.04–0.2 s |

## Server configuration (nginx / Forge) — not in the repo

Hashed build assets and uploaded images are served with **no** `Cache-Control`/`Expires`, so repeat visits depend
on heuristic freshness and re-validate each file. Recommended:

```nginx
location /build/assets/ {            # content-hashed filenames
    expires 1y;
    add_header Cache-Control "public, immutable";
}
location ^~ /storage/ {              # card images etc. — filenames contain a UUID
    expires 30d;
    add_header Cache-Control "public";
}
location ^~ /font/   { expires 1y; add_header Cache-Control "public, immutable"; }
```

(Repeat the `X-Frame-Options`-style `add_header`s inside any location that declares its own, nginx does not
inherit them.) HTML and JSON are already gzip-encoded on prod; enabling brotli would reduce transfer further (not measured).

## WebP copies of card images

Cards are 550x950 JPEGs; a WebP copy at the default quality (75) is about a third smaller (measured on 20 production cards: q80 27%, q70 41% smaller). The originals are never replaced: the copies sit beside them, nginx serves a copy at the same URL to browsers that accept WebP, and everything else (the API and the Discord bot, the PDFs, link previews, old browsers, "save image") keeps getting the original.

- **Making the copies:** `php artisan images:webp` writes `front.jpg.webp` next to `front.jpg` for the card folders (`characters`, `upgrades`, `schemes`, `strategies`). It is idempotent (only new or changed files; `--force` redoes all; `--quality=NN`; `--dir=...`; `--dry-run`), writes atomically, keeps no copy that is not smaller, and never touches an original. It is scheduled nightly at 03:40 (`routes/console.php`), so an upload is served as a JPEG until that night and as WebP after. After deploying, run it once by hand to do the whole catalogue (about 1230 miniatures and 200 upgrades, a few minutes).
- **nginx** (outside this repo; edit the site's config, then `nginx -t && systemctl reload nginx`): choose the copy by the `Accept` header, in the existing `/storage/` location, and say the answer varies:

```nginx
# http { } level, once
map $http_accept $webp_suffix {
    default        "";
    "~*image/webp" ".webp";
}

# the existing location
location ^~ /storage/ {
    expires 30d;
    add_header Cache-Control "public";
    add_header Vary Accept;
    try_files $uri$webp_suffix $uri =404;      # the .webp copy if there is one and the browser takes it, else the original
}
```

  (Repeat any other `add_header` the server relies on inside this block: nginx does not inherit them once a location declares its own.) Check it: `curl -sI -H 'Accept: image/webp,*/*' https://biggerhat.net/storage/characters/<id>/<file>.jpg` answers `Content-Type: image/webp` and `Vary: Accept`; the same without the `Accept` header answers `image/jpeg`. If a CDN or proxy caches `/storage/` in front of nginx it must honour `Vary: Accept` (or key on it), or it will hand one format to everybody.
- **Roll back:** delete the `*.webp` files under the card folders (`find storage/app/public/{characters,upgrades,schemes,strategies} -name '*.webp' -delete`) and remove the nginx lines. Nothing in the database or the code depends on the copies.
- **The service worker:** its image rule uses `ignoreVary`, and "Save for offline" asks with an image `Accept`, so a saved image answers the page's request whichever format it was (otherwise `Vary: Accept` would make every saved image a miss).

## Still open

- **Shared props on every logged-in visit**: 7 small queries (collection ids ×4, wishlists ×2, channels) are
  re-evaluated per navigation. They are cheap indexed lookups; if they ever matter, cache per user and bust on
  collection/wishlist writes, or move to `Inertia::optional` + a partial reload.
- **First load carries the route table twice**: once in `@routes` (114 KB, *all* routes — including the ~330
  `admin.*` names — even for guests) and once inside `data-page` (SSR needs `props.ziggy`). Trimming `@routes` to
  the `public` group for guests needs the table refreshed after login (full reload or merging the XHR prop).
- `/actions`, `/advanced`: `action_names` + `trigger_names` (≈ 53 KB) ship for filter dropdowns on every visit.
- `/factions/{faction}` returns the whole roster (no pagination) — fine at ≤ 50 characters, watch it if factions grow.
- Card images are JPEG at original size (~150 KB each); a resized/WebP variant would cut the heaviest pages
  (`/upgrades/crew` renders ~260 images) substantially.
- `public/images/TOS/Allegiances/` is empty (only `.gitkeep`), so the enum fallback logos 404 on prod until an
  admin uploads them; `AllegianceLogo.vue` degrades to a shield icon, but each page still issues the failing request.

## Tabletop (sight-guidelines, Nov 2026)

Measured with a Node benchmark on a heavy table (30 models, 40 pieces; a phone is several times slower than the figures here). Per-drag-frame work was the problem, since the board recomputes sight lines, placement problems and path cost on every pointer move:

| Work | Before | After | Change |
| --- | --- | --- | --- |
| `placementProblems` for 30 models | 15 ms | 1 ms | `supportFraction` rejects a base outside a shape's cached bounds; the disc sample pattern is built once |
| Side sight lines (`traceLine` x2) | 8.5 ms | 1.2 ms | the first blocked quarter inch is bisected, not walked |
| Walk path cost (`terrainAlongPath`) | 2.1 ms | 0.7 ms | bounds reject before `distanceToShape` |
| Table check, with zones | 205 ms | 25 ms | bounds reject on lanes, a 4.5" grid of sample points, bounds reject in the reachable-area flood |

Also: pointer moves are applied once per animation frame (`flushMove` in `TabletopBoard.vue`; `onUp` flushes the last one) because a phone reports moves faster than it draws. The saved layouts (up to 50, each with its full terrain) are an `Inertia::defer` prop on the Tabletop page and the game board, so the table appears without them; the Load dialog says "loading…" until they arrive. Open item: the board re-renders as one component on each drag frame.

## Card images offline (service worker)

- **Where they are kept:** the service worker's `IMAGE_CACHE` (`resources/js/lib/imageCache.ts`, currently `storage-images-v1`): cache first, only 200 responses, up to 3500 images for 90 days. The rule (`vite.config.ts`) matches `/storage/…png|jpg|webp|svg` **with or without a query string**: generated cards are asked for as `name.png?v=<card_image_generated_at>` (`cacheBustedImagePath`).
- **How big that is** (production API, 2026-12-04): 1316 miniatures and 200 upgrades, each with a front and a back. By edition: 1226 standard (1st to 4th, 1222 of them 4th), 7 special edition, 35 alternate model, 43 nightmare and 5 rotten harvest. Standard plus special edition is 1233 miniatures, 2466 images; with the upgrades (400 images) that is about 2870, and everything is about 3030. Sampled JPEGs run 55 to 145 KB (average about 92 KB), so standard and special plus upgrades is roughly 260 MB, everything roughly 280 MB, and a typical crew or game a few MB. 3500 entries covers all of it with room for generated cards. Safari drops a site's stored files after about 7 days without a visit unless the site is added to the Home Screen.
- **How they get there:** anything viewed is kept; `precacheImages()` (`lib/precacheImages.ts`) quietly asks for the models' cards of the crew in the Crew Builder and of a game when it opens; and **Settings > Offline cards** (`Settings/Offline.vue`, `OfflineController`) lists the player's crews and games in progress, each with Save: the server works out every card the crew or game can show (`App\Support\Offline\CardImagePaths`: the sculpt chosen, crew upgrades, references, a game's crew members and crew upgrade in play), the page fetches them, then checks the cache and says how many are really kept (remembered per crew or game in `localStorage` as `offline-saved:<crew|game>:<id>`). The page also shows what is on the device and can clear it. Nothing is fetched on Data Saver or while offline.
- **When an image changes:** an admin upload gets a new uuid in its path and a generated card a new `?v=`, so the new image is a new address and is fetched fresh; the old copy ages out. Only an image **replaced in place under the same path** (an import or a seeder rewriting the file) would be served stale: bump the number in `IMAGE_CACHE` to drop every saved image on every device at the next visit.
- **Not covered:** pages and their data still need a connection (the worker has no `navigateFallback`); that is the next step of the offline plan.
