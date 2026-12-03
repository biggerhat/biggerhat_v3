# Release status: Spoiler and Beta content

Game content can be added before it is public. Each item is **Released**, **Spoiler** or **Beta** (`App\Enums\ReleaseStatusEnum`). Built in six PRs
(#371 foundation, #372 admin, #374 public, #376 crews, #377 games and tournaments, and this one); the design and the decisions behind it are in
[docs/plans/release-status.md](../plans/release-status.md).

| Status | Who sees it | Who plays it |
|---|---|---|
| **Released** | everyone | everyone |
| **Spoiler**: revealed, not out yet | everyone, **always flagged** | everyone |
| **Beta**: playtest | only people holding `use_beta_content` (super admins have it) | the same people |

Applies to nine models: Character, Miniature, Keyword, Ability, Action, Trigger, Upgrade, Token, Marker (Malifaux only; TOS is not covered, the trait
can be added to its models later). `release_status` (default `released`) and `released_at` are on each table.

## The state machine

Forward only: Beta to Spoiler or Released, Spoiler to Released. Released has no way out except a **super-admin withdraw** to Beta, which needs a note.
`ReleaseStatusEnum::allowedTransitions()` / `canTransitionTo()` / `canWithdrawTo()` hold the rules; `App\Services\ReleaseStatus\ReleaseStatusTransitioner`
is the only code that changes a status: it locks the row, re-checks after the lock, writes an activity-log entry (log name `release_status`), sets
`released_at` and fires `ReleaseStatusChanged`. Never set `release_status` by hand on an existing row.

## Who may do what

- `use_beta_content`: see and play Beta. `manage_release_status`: move content along in admin (and start a new item as Beta or Spoiler). Both are in
  `PermissionEnum` (group `ReleaseStatus`) and reach production through `PermissionSeeder`. Spoiler needs no permission.
- `edit_*` still gates editing the content itself. Without `manage_release_status` an editor creates Released content, as before.

## How hiding works (read this before querying these models)

- **A global scope** (`App\Models\Scopes\ReleaseStatusScope`, added by the `HasReleaseStatus` trait) hides Beta from anyone who may not see it, and applies
  through relations, `whereHas`, `find()` and route model binding, so a Beta page is a 404.
- **Who is asking** is `App\Support\ReleaseStatus\ReleaseAudience`, a scoped singleton set once per request by `SetReleaseAudience` middleware (first one
  wins, because some routes re-dispatch an internal request with no user; cleared in `terminate()`). Outside a request (console, queue, seeders) it is
  **unrestricted**. `/api/v1` is always public: Released only, plus Spoiler with `?include=spoiler`, never Beta. On `admin/*` anyone who may enter admin
  can bind a Beta row. `AllowBetaForGameParticipants` lets the players of a Beta game keep loading it after losing access.
- **Bypass the scope** with `Model::withAllReleaseStatuses()` (admin, jobs) or `ReleaseAudience::unrestricted(fn)` for stored or shared data.
- **Anything cached or shared across people must not depend on the scope.** Use the explicit `notBeta()` / `released()` scopes (the command palette, the
  sitemap, cached faction crew counts do) or compute with the audience unrestricted (a crew's `references` and label).
- Raw `DB::table(...)` and `exists:` validation rules bypass Eloquent scopes. `VisibleReleaseContent` closes that for ids put into a crew.

## Where it shows

- **Admin**: `/admin/release-status` lists everything not yet released, with filters and bulk promote; every admin form for the nine types has a
  `ReleaseStatusField` (starting status on create; the allowed moves and a withdraw for super admins on edit). Promoting a Character or Action can bring
  what it needs (`ReleaseDependencies`). Controller: `Admin\ReleaseStatusAdminController`.
- **Public**: `ReleaseStatusBadge` on the character page and cards, ability / action / trigger / upgrade cards, keyword, marker and token pages. Search:
  `is:beta`, `is:spoiler`. The sitemap lists Released only.
- **Crews**: `crew_builds.release_status` is the least released card in the crew; badges in the builder, browse, share page and tabletop picker; Beta
  crews are hidden from, and gated for, people without beta access. See [crew-builder.md](crew-builder.md).
- **Games and tournaments**: `games.release_status`, the Beta-needs-everyone rule, and `tournaments.allow_spoilers`. See [game-tracker.md](game-tracker.md)
  and [tournament-tracker.md](tournament-tracker.md).
- **Discord bot**: the public API is Released only unless `?include=spoiler`; items carry `release_status`. See [discord-bot.md](discord-bot.md).

## Adding another model

Add `release_status` (string 16, default `released`, indexed) and `released_at` in a migration; `use HasReleaseStatus` and `implements
ReleaseStatusContent` on the model; `use HasReleaseStatusStates` on its factory; add it to `ReleaseContent::TYPES` (admin), to the scope tests' model list,
and decide whether it feeds a crew label (`CrewBuild::releaseStatusOf` / `relabelAll`) or a game label (`Game::syncReleaseStatus`).

## Deploying

Run the migrations; `PermissionSeeder` runs on every deploy. Grant `manage_release_status` to the content-editor role and `use_beta_content` to the
testers' role. The relabel listener (`RelabelCrewsOnReleaseChange`) is queued, so a queue worker has to be running for crew and game labels to follow a
promotion (with the `sync` driver it runs inline).

## Not built (candidates for later)

- A status column or filter on each admin index page (the Release Status screen covers the not-yet-released list).
- Click-to-reveal on Spoiler card art.
- A `status:` search key (`is:beta` / `is:spoiler` do the job).
- Badges on every list that selects only some columns (a payload without `release_status` shows no badge); the main browse pages are covered.
- Dropping `is_beta` from `CharacterResource`: it is derived (always `false` on the public API) and stays until the Discord bot stops reading it.
- The bot's `/spoiler` command (lives in `hat_golem`; the API opt-in it needs is done) and regenerating `api.json` for `?include=spoiler`
  (`php artisan scramble:export` needs the MySQL database).

## Tests

`tests/Feature/ReleaseStatus/`: `ReleaseStatusEnumTest` (transitions), `ReleaseStatusScopeTest` (visibility per model, joins, relations, sub-requests),
`ReleaseStatusAdminTest`, `ReleaseStatusPublicTest` (API, sitemap, palette, payloads), `ReleaseStatusCrewTest`, `ReleaseStatusGameTest`,
`ReleaseStatusTournamentTest`. `betaTester()` (in `tests/Pest.php`) makes a user with `use_beta_content`.
