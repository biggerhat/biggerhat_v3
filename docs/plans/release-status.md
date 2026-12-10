# Release status: Spoiler and Beta content

Status: **built** (2026-12-03): PRs #371 (foundation), #372 (admin), #374 (public), #376 (crews), #377 (games and tournaments) and the docs PR. The living reference is [docs/features/release-status.md](../features/release-status.md); this file is the design and the decisions.

## Goal

Let us add Malifaux content before it is public, in two flavours:

- **Spoiler**: officially revealed but not released yet. Everyone can read and play it, always flagged as a spoiler so other players know right away.
- **Beta**: playtest content. Only people holding a permission can see or play it.

Applies to **Keywords, Actions, Abilities, Triggers, Characters, Miniatures, Upgrades, Tokens and Markers** (Upgrades, Tokens and Markers added by
decision, since they hang off Characters).
Both must be playable in the Crew Builder, Tabletop and Game Tracker (Beta by permissioned users, Spoiler by everyone), with a visible
`Beta` / `Spoiler` label on the crew. An admin can then promote an item to normal (Released) status.

## What exists today (do not duplicate it)

- `characters.is_beta` (bool, indexed): only a badge (`CharacterView.vue:337`), the `is:beta` search filter (`SearchController.php:166`,
  `:579`) and an admin switch. It does **not** hide or restrict anything.
- `characters.is_hidden` (bool): hides a card everywhere (about 15 call sites repeat `->where('is_hidden', false)`). It is the "kill switch"
  and stays separate from release status.
- `HasGameModeType::scopeStandard()`: the existing pattern of one trait + one scope that call sites opt into.
- Permission-gated pre-release access already exists for features: `use_tabletop_beta`, `use_campaign_mode`
  (`PermissionEnum`, `TabletopAccess`). Same model, applied to content.
- `LogsAdminActivity` (spatie activitylog) for an audit trail.

## Naming and the enum

`App\Enums\ReleaseStatusEnum` (string-backed, with the usual `HasDefaultEnumMethods` + `UsesEnumLabels` + `UsesEnumSelectOptions`):

| Case | Value | Label | Seen by | Playable by |
|---|---|---|---|---|
| `Released` | `released` | (no label) | everyone | everyone |
| `Spoiler` | `spoiler` | Spoiler | everyone, flagged | everyone, flagged |
| `Beta` | `beta` | Beta | `use_beta_content` holders only | `use_beta_content` holders only |

Column `release_status` (string, default `released`, indexed) on `characters`, `miniatures`, `keywords`, `abilities`, `actions`, `triggers`,
`upgrades`, `tokens` and `markers`. Also `released_at` (nullable timestamp), set on promotion to `Released`.

I used `Released` rather than `Normal`/`Published` because `Published` already means blog posts here and `released` is the word
the game itself uses for it.

### State machine

```
Beta ──► Spoiler ──► Released
  └──────────────────────▲
```

- `Beta → Spoiler`, `Beta → Released`, `Spoiler → Released` are the only forward moves. Nothing moves back to Beta, and Spoiler cannot go back to Beta.
- `Released → anything` is not allowed through the normal flow. If something was released by mistake, a **super_admin-only
  "withdraw" action** sets it to `Beta` (with a required reason, logged). This is deliberate: released content is already in saved crews,
  games and logged stats, so reversing is rare and should leave a trace.
- Creating an item may start in any state.
- `ReleaseStatusEnum::allowedTransitions(): array` and `canTransitionTo(self $to): bool` hold the rules in one place.
- A `ReleaseStatusTransitioner` service performs the change inside `DB::transaction` with `lockForUpdate`, re-checks the current status after
  taking the lock (CLAUDE.md "Concurrency"), writes the activity log row, sets `released_at`, and dispatches the crew relabel job. A stale
  concurrent request redirects back cleanly.

## Access model

New permissions (`PermissionEnum`, new group `ReleaseStatus` or reuse `Tabletop`-style grouping):

- `use_beta_content`: see and play Beta content. (Spoiler needs no permission.) Give it to a role, then the role to testers (same way as `use_tabletop_beta`).
  `super_admin` holds it automatically.
- `manage_release_status`: change status in admin (promote, demote Beta→Spoiler, bulk). Withdrawing a released item is `super_admin` only.

Existing `edit_*` permissions still gate editing the content itself. Changing status is a separate permission on purpose, so an editor
can prepare a Beta item without being able to publish it.

## The one real design decision: how visibility is enforced

About 178 files query these nine models, so per-call-site `->visible()` would leak the first time someone forgets it.

**Recommendation: a global scope + a request-scoped "audience".**

- `HasReleaseStatus` trait on the nine models: casts, `scopeReleased`, `isReleased()`, and boots `ReleaseStatusScope`.
- `ReleaseStatusScope` (global) filters rows to what the current audience may see:
  - audience has `use_beta_content` → no filter
  - otherwise → `release_status != 'beta'`
  - Because it is a global scope it also applies through relations, `whereHas`, `find()`, and route model binding, so a Beta keyword
    on a released character quietly disappears for non-testers and `/characters/{beta-slug}` is a 404.
- `ReleaseAudience` (singleton, bound per request) answers `canSeeBeta()` (the bot's spoiler opt-in is added in PR 3). A middleware in the `web`/`api` groups
  sets it from `auth()->user()`. Default when there is no request (console, queue, scheduler): **unrestricted**, so imports, backfills and image jobs still work.
  Unauthenticated API calls are public (Released + Spoiler, never Beta). The Discord bot's default is Released only, with Spoiler by explicit opt-in (see the bot section).
- On admin routes (`admin/*`) route binding runs before the admin gate, so anyone who may enter the admin area (the same check as `admin.any`) is treated as able to bind a Beta row; the gate and per-resource edit permissions still decide the rest.
- The audience is set once per request (first one wins), because some routes re-dispatch an internal sub-request with no user (`/characters/{slug}`), and it is cleared in `terminate()`.
- Admin controllers explicitly use `withoutGlobalScope(ReleaseStatusScope::class)` through one helper (`Model::withAllReleaseStatuses()`), so the
  admin area always sees everything the person can edit.
- Visible and playable are the same set (Spoiler is both for everyone, Beta is both for testers), so there is no separate `playable()` scope.
  Pickers use the ordinary scope.
- The tests that matter most: a test per model that a non-permissioned request cannot read a Beta row by any of: index, show, search, API, relation load, `whereHas`.

Alternative considered: explicit `->visible()` everywhere. Rejected for the leak risk above.

## Where each rule applies

**Built in PR 3:** the public API (`/api/v1`) shows Released only unless the caller passes `?include=spoiler` (Beta never); each API and page payload carries `release_status`; Beta/Spoiler badges on the character page, character cards, ability/action/trigger/upgrade cards and the keyword, marker and token pages; `is:beta` / `is:spoiler` in search; the sitemap lists Released only; the command palette is built without Beta (it is cached for everyone) and labels Spoilers. Not built: click-to-reveal on spoiler art, a `status:` search key beyond `is:`, a badge on every list that uses selected columns (a payload that does not select `release_status` shows no badge).

**Public browse** (`Database\*Controller`, search, random character, sitemap, API v1): Released always; Spoiler with a badge and an
(optional) click-to-reveal for the card art/text; Beta only for testers (badge `Beta`). Sitemap and OG/social previews list Released only.
The existing `is:beta` search filter becomes `status:beta` (keep `is:beta` as an alias). Add `status:spoiler`.

**Crew Builder / Tabletop search / Collection / Wishlist / Random character**: pickers use the ordinary scope: everyone can pick Spoiler content
(badged in the list and on the card), testers also see Beta. Beta items cannot be added to a collection or wishlist by non-testers (they cannot see them).

**Built in PR 4** (see `docs/features/crew-builder.md`): the stored label and its recompute, the Beta share gate, hidden Beta crews in browse and the API, `VisibleReleaseContent` on save, badges in the builder, browse, share page and the tabletop picker, and a help item. `REFERENCES_VERSION` did not need a bump. Collection and Wishlist were not touched: a Beta card is already invisible to non-testers there through the scope, and Spoiler cards show their badge where the shared card components do.

**Crew label**: `crew_builds.release_status` (stored) = the least-released status among master, hires, crew upgrade (Beta < Spoiler < Released).
Recomputed on save and by a queued job when any of its members changes status, so a promote relabels crews. Shown as a `Beta` / `Spoiler` badge next to the
crew name in the builder, browse list, share page, and in the Game Tracker / Tabletop crew header. `CrewBuild::computeReferences()` output
is cached in `references`: bump `REFERENCES_VERSION` when shipping, and make sure the cached payload is not built under one audience and served to another
(compute references with the scope off, since they are the owner's own saved data).

**Sharing**: a share link to a Beta crew opened by a non-tester shows a "this crew uses beta content" page instead of a broken or 404 page.
A Spoiler crew opens for everyone with its `Spoiler` badge. Public crew browse hides Beta crews unless the viewer is a tester; Spoiler crews are listed with the badge.

**Game Tracker**: starting or joining a game with a Beta crew requires `use_beta_content`; a Spoiler crew needs nothing. A game carries the crew labels,
and the tracker header shows the badge to every player, including the opponent, so everyone at the table knows right away. Games already in progress keep working if the permission is later removed (games load their crews with
the scope off). Public stats, leaderboards and logged-game aggregates exclude games that used Beta content (decided).

**Built in PR 5** (see `docs/features/game-tracker.md` and `tournament-tracker.md`): `games.release_status`, the submit rules (a Beta crew needs every human in the game to hold beta access), the Beta-game exception for players who lose access, Beta games hidden from observers, the summary, the API and others' stats, the badges, `tournaments.allow_spoilers`, and a Game Tracker help item. Differences from this plan: tournament settings are locked once the event starts, so the checkbox cannot be turned off after crews are attached, and the organizer sees a crew that no longer fits as a problem on the Rounds tab instead of a separate list. Spoiler-only games still count in stats.

**Tournaments**: the organizer decides whether Spoiler content is allowed.
- New boolean `tournaments.allow_spoilers`, default **false**, next to the existing `require_crew_lists` toggle (same `casts()` pattern, same settings form, same
  organizer-only `manage` policy). The checkbox reads "Allow spoiler content" with help text: "Cards that are revealed but not released yet. Players' crews will show a Spoiler badge."
- Crew submission (`TournamentGameCrewRequest`, plus any tournament path that attaches a crew) rejects a Beta crew always, and a Spoiler crew unless `allow_spoilers` is on.
  The error says which model or upgrade is the problem.
- Turning it **off** after crews were submitted does not eject anyone; it applies to new submissions, and the organizer page lists the crews that now fail so the organizer can
  deal with them. Turning it on needs no migration of existing crews.
- Crews submitted under the option keep their `Spoiler` badge in pairings and on the tournament crew list, so opponents see it. If a Spoiler is later promoted, the badge disappears by itself.
- The tournament page shows a small "Spoilers allowed" note in its rules summary, so players know before they build.
- Beta is never allowed, whatever the setting: only testers can see it.

**Campaign mode**: out of scope. It has its own catalogs and access flag.

## Promotion in admin

**Built in PR 2** as one generic controller rather than per-resource routes: `ReleaseStatusAdminController` at `/admin/release-status` (a list of everything not yet released with filters and bulk promote; `POST /{type}/{id}` for one item; `GET /{type}/{id}/dependencies`). `ReleaseStatusTransitioner` does the locked, logged change and fires `ReleaseStatusChanged`; `ReleaseDependencies` finds what a Character or Action brings along; `ReleaseContent` is the registry of the nine types. Each admin form carries `ReleaseStatusField.vue`: a starting-status select on create, and the status with its allowed moves (and withdraw for super admins) on edit. Creating as Beta or Spoiler needs `manage_release_status`; without it, new items are Released as before, so **grant `manage_release_status` to the content-editor role** when deploying. The status column on each admin index page was not added.

- Admin forms for the nine resources show a read-only status badge and a **Release status** panel (current status, allowed next steps, `released_at`). Status is
  **not** in the normal update FormRequest, so a plain edit cannot change it.
- New route per resource: `POST /admin/{resource}/{id}/release-status` with a `ChangeReleaseStatusRequest` (`status`, optional `note`). Authorised by `manage_release_status`.
- **Bulk promote** on the admin index pages (checkbox select → "Promote to…"), reusing the same endpoint with a list of ids.
- **Promote with dependencies**: promoting a Character shows what it brings along that is less released than the target (its Miniatures, Abilities,
  Actions → Triggers, Keywords, Upgrades) and offers one transaction that promotes the whole set. Because of the global scope a Released character with a
  leftover Beta ability would just hide that ability for the public, so this is a guard against a broken-looking card, not a security need. The panel warns instead of blocking, but defaults to "promote everything listed".
- Every change writes an activity-log entry (who, from → to, note). The existing admin activity feed shows it.
- Optional later: an admin "Unreleased content" dashboard page listing all Beta and Spoiler items across types with promote buttons.

## Migration and backfill

1. One migration adds `release_status` (+ `released_at`) to the nine tables, default `released`, indexed. Short explicit index names (MySQL 64-char limit).
2. **`characters.is_beta` is dropped in PR 1, with no backfill.** It was a display-only badge and nothing is marked beta (confirmed). A second migration drops the column and its index; the admin switch, the form request rule and the `is_beta` cast are removed; `is:beta` search now reads `release_status`, and `is:spoiler` is added; the card badge reads `release_status`.
3. New permissions reach production through `PermissionSeeder` and `RoleSeeder`, which run on every deploy. No extra step.
4. Factories get `->beta()`, `->spoiler()`, `->released()` states. `SeedFromProdApi` reads `release_status` (default released).
5. Update IDE helpers (`composer ide-generate`) and the API resources (`CharacterResource` exposes `release_status`; `is_beta` stays in the payload, derived from it, until the bot is updated, see `docs/features/discord-bot.md`).

## PR sequence

1. **Foundation**: enum, transitions, trait, scope, `ReleaseAudience` + middleware, permissions, migration + backfill, factories. All rows are Released, so no visible change. Heavy tests on the scope and state machine.
2. **Admin**: status panel, transition endpoint, bulk promote, promote-with-dependencies, activity log, permission tests.
3. **Public browse + API + search + sitemap**: badges, spoiler treatment, `status:` filter, 404 for non-testers, the bot API's spoiler opt-in (then the `/spoiler` command in `hat_golem`).
4. **Crew Builder, Tabletop, Collection, Wishlist, Random**: spoiler badges in pickers, stored crew label + relabel job, share gate, `REFERENCES_VERSION` bump, help topic.
5. **Game Tracker + Tournaments + stats**: join and start rules, badges, the `allow_spoilers` tournament setting and crew rejection, stats exclusion, help topic.
6. **Cleanup**: remove the derived `is_beta` from the API once the bot stops reading it, write `docs/features/release-status.md`, add terminology entries to `docs/terminology.md`.

Each PR gets a "Release notes" section and, for 4 and 5, a note that the help topics were updated (CLAUDE.md "Help docs").

## Tests

- Enum: every allowed and disallowed transition; `Released` has no forward moves; withdraw is super_admin only.
- Scope, per model: guest, normal user, tester, super_admin against Released, Spoiler, Beta, across index, show, search, API, relation, `whereHas`, route binding.
- Transitioner: concurrent stale request does nothing and redirects; `released_at` set; activity logged.
- Admin: permission gate per resource for index, change status, bulk, dependencies; status not changeable through the normal update request.
- Crew: label derivation, relabel after promote, share gate, tester can build and save, non-tester cannot add Beta.
- Game: tester can start with Beta crew; non-tester cannot; in-progress game survives permission removal; tournament rejects Beta always; rejects Spoiler unless `allow_spoilers` is on, accepts it when on; only organizers can change the setting; toggling off keeps existing crews and lists them; Spoiler crew works for a guest and shows the badge to the opponent.
- Parallel-safe: no shared audience state leaks between tests (reset the singleton).

## Risks and gotchas

- **Caches**: anything cached across users (search results, `FactionEnum` details, the sitemap, nginx page cache per `docs/performance.md`, the CrewBuild `references`) must not hold
  Beta content for a public audience. Audit each, and vary or skip the cache for testers.
- **SSR** renders as the same user, but the tests do not exercise it (CLAUDE.md), so check one Beta page with SSR on.
- **Global scope in jobs and the bot**: no request means no audience, so default to unrestricted for console and queue, but the HTTP API must set public explicitly.
- **Tokens and Markers** are referenced by id from characters, saved crews' `references`, strategies and games in progress. A Beta token a non-tester cannot load must not break a game that already uses it, so game and reference loading uses the scope-off path (same rule as games' crews).
- **Miniature visibility vs Character**: a Released character with only Beta miniatures would have no art. The promote-with-dependencies panel handles it, and a character with no visible miniature falls back to its card image.
- Existing queries that join tables with `DB::table` or raw SQL (not Eloquent) bypass the scope. Grep for `from('characters`, `DB::table('characters` and so on during PR 1 (for example `SearchController.php:160` uses `characters as c2`).
- Because `is_hidden` and release status are separate, a Beta item can also be hidden. Hidden wins.

## Decisions (2026-12-03)

1. **Spoiler is public but flagged.** No extra permission. Click-to-reveal on card art/text is a UI nicety, not a gate.
2. **Everyone can play Spoiler** (revised after the first answer), always flagged with a `Spoiler` badge on the item, the crew, and in the game. `use_beta_content` is only for Beta.
3. **Upgrades are in scope.** Nine models: Keywords, Actions, Abilities, Triggers, Characters, Miniatures, Upgrades, Tokens, Markers.
4. **Games that used Beta content are excluded from public stats and leaderboards.** Spoiler-only games count (testers playing a Spoiler is still a real game); revisit if that skews stats.
5. **TOS is out of scope.** Build the trait so TOS can adopt it later.
6. **Withdrawing a released item is super_admin only**, with a required reason.
7. **Discord bot shows Spoilers through a dedicated `/spoiler` command.** See below.
8. **Tournaments can opt in to Spoiler content** with an organizer-set `allow_spoilers` checkbox (default off). Beta is never allowed.

### Discord bot (decision 7)

- The bot's existing commands stay **Released only** so a spoiler never appears in a channel by accident.
- A new `/spoiler <name>` command looks up Spoiler items (all nine types) and replies with a "Spoiler" label. Servers can then keep it in a
  spoiler channel; the reply text is wrapped in Discord spoiler tags (`||...||`) so it is click-to-reveal.
- API side: the bot API gets an explicit opt-in (for example `?include=spoiler` or a `status=spoiler` filter) on the v1 endpoints it uses. The default stays Released only. The bot is never given Beta.
  The bot token path sets the audience to "public + spoiler requested", never "tester".
- Needs a change in the separate `hat_golem` repo; see `docs/features/discord-bot.md` for the endpoints, the 30/min rate limit and the names not to rename.
  Land the API side first (PR 3), then the bot command.
- Keep `is_beta` in `CharacterResource` until the bot stops reading it (already noted under Migration).

## Open questions

None outstanding. Smaller details to settle while building: wording of the badges and the spoiler click-to-reveal (add to `docs/terminology.md`),
and whether the bot's `/spoiler` should be limited to channels marked as spoiler-safe.
