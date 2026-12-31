# Campaign Mode

Multi-week Malifaux campaign (the M4E "Index of the Untold" style): a crew
persists across weeks, hires from a **Starting Arsenal**, builds a **Leader**,
plays weekly games, and resolves aftermath (injuries, advancements, equipment).

## Access / Routes
- **Feature-flagged**: routes in `routes/campaign.php` (required from `web.php`)
  are wrapped in the **`campaign.access`** middleware → `App\Support\CampaignAccess::canUse(user)`.
  Feature flags 404 (not 403) to hide pre-release features.
- Admin catalog: `routes/admin.php` `campaign` prefix (also `campaign.access`),
  gated by `view/edit/delete_campaign_catalog` permissions.

## Controllers (`app/Http/Controllers/Campaign/`)
`CampaignController`, `CampaignGameController`, `CampaignInvitationController`,
`CampaignTeaserController`, `CampaignAftermathController`, `WeeklyCycleController`,
`WeeklyHireController`, `StartingArsenalController`, `LeaderBuilderController`,
`LeaderSearchController` (action/ability search for the leader builder),
`CrewLifecycleController`, `ArsenalSheetController`.

## Models (`app/Models/Campaign/`)
`Campaign`, `CampaignPlayer`, `CampaignCrew`, `CampaignCrewCard`, `CampaignWeek`,
`CampaignGame`, `CampaignInvitation`, `CampaignArsenalModel` (+ `…Injury`),
`CampaignEquipment`, `CampaignLeaderAdvancement`, `CampaignAftermath`,
`WeeklyEvent`, plus flavor result tables (`BackAlleyDoctorResult`, `LuckyMiss`).

## Frontend
`pages/Campaigns/` — incl. `LeaderBuilder.vue` (action/ability selection with a
source-ally cost cap; characteristics from a fixed `characteristic_options` list).

## Conventions / Gotchas
- **Leader builder cost cap** is rulebook-correct: cap the **source ally's** cost
  (`source_character_id` → `Character.cost`) `<=` the cap, not the action's own
  `stone_cost` — enforced in both `LeaderSearchController` and `StoreLeaderRequest`.
- Stateful weekly flows need `lockForUpdate` inside `DB::transaction` with a
  re-check after the lock (see CLAUDE.md Concurrency).
- Eager-load only real columns (e.g. campaign keywords have no `faction` column).

## Tests
`tests/Feature/Campaign/*` — leader builder search/save, weekly cycle/hire,
arsenal, aftermath, concurrency edges.

## Equipment rules in play
- Equipment is a crew-level pool; it is assigned to models at CrewSelect (`GameSetupController::resolveEquipmentAssignments`),
  which enforces `campaign_leader_only`, `campaign_non_unique_only` and Omen's Mark being attached every game.
- **Those Who Thirst** (pg 29-30): red joker on the barter → pick from the TTW table in Aftermath Phase 3 (`ttw_pickup`,
  source `joker`). One TTW item per crew; Omen's Mark is free and exempt. In Phase 6, `omens_mark_killed` annihilates the
  crew's mark and gives one to the opposing crew (pre-ticked when a linked tracker game shows the carrier died).
- **Corrupted Pawns** (optional rule, pg 146): `campaign_equipment.bound_arsenal_model_id` + source `starting_corrupted_pawns`.
  Picked on the Starting Arsenal page, auto-attached to its model at hire, not counted in the TTW limit, not removable by
  hand, and annihilated/restored with its model (`CampaignArsenalModelObserver`). Re-saving the starting arsenal resets it.
- Not modelled: "Laid to Rest" (the victim flips twice) is only a hint in Phase 6; `campaign_annihilate_after_game` is unused.

## Scrip, the Recap and what a model can gain (Nov 30 2026 feedback)
- **Payday (pg 21)**: scrip = ceil(VP / 3) + 1 for the win + (opponent CR − your CR) when you are the lower-rated crew, no cap. The two CRs start from
  the game's snapshot (`campaign_games.cr_a` / `cr_b`) and the Payday form lets the player correct them (`crew_cr`, `opponent_cr`); a **logged** game has no
  opposing crew, so the Log form asks for the opponent's CR and stores it as `cr_b` (it used to store 0, which silently dropped the CR bonus). A
  `scrip_override` replaces the calculated amount for a table ruling. The corrected ratings are written back to the game.
- **Recap standings** (`App\Services\Campaign\CampaignStandings`) are scored like the tournament tracker, from the games (not `campaign_crews.total_wins`):
  TP per the default ruleset's `ScoringEngine` (3 win / 1 tie / 0 loss), then its tiebreakers (DIFF, VP) through `StandingsRanker`, with joint places.
  The recorded `winner_crew_id` decides win/loss (a withdrawal can lose on level VP); with no winner, level VP is a tie. Games in `setup` are left out.
- **Admin → Campaign games** (`Admin\Campaign\CampaignGamesAdminController`, `admin.campaign.games.*`, permission `manage_campaign_games`, super_admin included):
  every campaign, then per player the games their crews are in (a game shows under both players), with Remove. Removal goes through
  `CampaignGameRemover`, the same code as the Recap delete (takes back the scrip and win; arsenal changes stay).
- **Recap**: crew names link to the Arsenal sheet, each result shows when it was played (the live game's start, else when it was logged), and a player of
  the game or the organizer can delete it (`campaigns.recap.games.destroy`). Deleting takes back the scrip the game paid (`scrip_earned`, never below 0) and the win;
  injuries, equipment and advancements it already gave stay (their `acquired_aftermath_id` only loses the link).
- **Headstrong (pg 34, injury 5 of R or M)**: +1 soulstone cost, carried by a flag on the injury's row, **`upgrades.campaign_adds_soulstone_cost`**
  (a checkbox on the admin Upgrade form), not by its name, so renaming the row cannot switch it off. `CampaignRules::injuryCostBonus()` adds it to the arsenal
  total that sets the encounter size (`CampaignGameController::arsenalSs`) and to the model's cost when it is hired into a game (`GameSetupController`). The book
  does not exempt it from either. The seeder flags Headstrong, and the migration flagged the existing row once.
- **Mutagen Injector (pg 27)**: the book has no "Mutagenic"; the Mutagen Injector's red joker says to flip on the leader ability advancement table and
  apply one ability to the model, permanently. The equipment carries **`upgrades.campaign_grants_advancement_ability`** (admin checkbox). The owner adds/removes the
  ability from the model drawer on the Arsenal sheet, and the server only accepts it when the crew holds an active piece of equipment with that flag and
  the model is not the Leader or Totem (they use the experience track); the flip itself happens at the table and is taken on trust. It is stored in
  `campaign_arsenal_model_advancements` (the advancement-table row, not an `Ability`, because some rows are campaign-only text) and goes into the game as an
  attached upgrade with a negative id. Whether the ability counts toward CR is not stated in the book, so it does not.

## Reward models
A model that can join an arsenal but isn't hireable (Shanks's Lieutenant, the co-op reward on pg 102) is a `Character` with `game_mode_type = campaign`.
Hiring lists are all `standard()`, so it only shows in the Arsenal Sheet's **Add Model** (`api.characters.search?campaign=1`).

## Local seed data
`CampaignCatalogSeeder` (placeholder advancement tables/crew cards, plus the real Back-Alley Doctor and
Lucky Miss tables) + `CampaignRulebookSeeder` (the book's real equipment, Those Who Thirst items and
injury table, pg 22-35) + `CampaignSeeder` (two users `alpha@`/`beta@biggerhat.test`, a campaign and a
live game). Log a game via `/campaigns/{id}/games/log` to walk the Aftermath wizard end to end.
