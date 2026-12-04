# Crew Builder

Build, save, and share Malifaux crew lists (master + models + upgrades), with a
computed soulstone pool and a "references" payload (tokens/markers/upgrades/
summons) consumed by the [Game Tracker](game-tracker.md).

## Routes (`routes/web.php`, `crew-builder` prefix)
`CrewBuilderController` — `editor`, `browse`, `store`, `update`, `destroy`,
`details` (full build), `references` (JSON), `share` (`{shareCode}`), `quickRef`.
API mirror: `API\V1\CrewBuildController`.

## Model: `CrewBuild`
- `master_id`, `crew_data` (array of character ids), `crew_upgrade_id`,
  `references` (cached array, cast), `custom_references`, `share_code`.
- **References** are the key concept:
  - `computeReferences(array $characterIds): array` (static) → `{ version,
    markers, tokens, upgrades, characters }`, pulling each character's
    `markers`/`tokens`/`characterUpgrades` + totems (`has_totem_id`) + summon/
    replace targets.
  - `ensureReferences()` rebuilds if missing/stale (`REFERENCES_VERSION` bump
    invalidates). `refreshReferences()` recomputes from `master_id` + `crew_data`
    merged with `custom_references`.
- The Game Tracker calls `ensureReferences()` per player; for crew-build-less
  players (e.g. Bonanza) it calls `computeReferences()` directly off the fielded
  models — see [game-tracker.md](game-tracker.md).

## Release status (Beta / Spoiler)
- `crew_builds.release_status` is the crew's label: the least released of its master, the master's totem, its hires and its crew upgrade (Beta, then Spoiler, then
  Released). `CrewBuild` recomputes it whenever `master_id`, `crew_data` or `crew_upgrade_id` change (a `saving` hook, so every write path keeps it right) and
  `RelabelCrewsOnReleaseChange` (queued, on `ReleaseStatusChanged`) relabels every crew with `CrewBuild::relabelAll()` when a character or upgrade moves along.
- Everyone can build with Spoiler cards (flagged). Beta cards are only offered to people holding `use_beta_content`, and `VisibleReleaseContent` stops anyone else
  putting one in a crew by id. Public browse and the public API hide Beta crews from them (`CrewBuild::visibleToAudience()`); the share page shows
  `Tools/CrewBuilder/BetaOnly` and quick-ref is a 404. The API leaves Spoiler crews out unless `?include=spoiler`.
- `computeReferences()` and the label run with the audience unrestricted (`ReleaseAudience::unrestricted()`): they are stored and shared, so they must not
  depend on who saved. The cached faction crew counts exclude Beta crews explicitly for the same reason.
- `REFERENCES_VERSION` was not bumped: the schema did not change.

## Frontend
Crew builder editor page + `components/CrewBuilderReferences.vue` (the
references panel, reused in the tracker). Admin crew tools:
`Admin\CrewAdminController` (`admin/crews`).

## Building a crew from a game
The Game Tracker's crew-select step links to the editor with `?from_game={uuid}` (and `&from_slot=` so a solo game's opponent crew goes to the right player). While `from_game` is present the editor shows a
sticky bar with **Use this crew in game**: it flushes the autosave, POSTs `games.setup.crew` with the build id (and slot), then visits the game. A game that has already left crew select is treated as done and the user
is just returned to it. `buildUrl()` keeps `from_game` / `from_slot` across the editor's URL syncing. Tests: `tests/Feature/Games/GameSetupCrewSubmitTest.php`.

## Help
User-facing help: `resources/js/lib/help/topics/crewBuilder.ts` (`/help/crew-builder`). **Update it when the builder's screens or flow change** ([help.md](help.md)).

## Gotchas
- Bump `CrewBuild::REFERENCES_VERSION` whenever the references schema changes, or
  cached builds serve stale reference data.
- `crew_data` is a plain id array — not a relation; resolve characters explicitly.

## Tests
`tests/Feature/Tools/CrewBuilderTest.php`.
