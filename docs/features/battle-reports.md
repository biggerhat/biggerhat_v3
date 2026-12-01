# Battle reports

A player's written account of a game, in the same rich-text editor as articles. A report may be about a game from the Game Tracker, a
logged game, a round of a finished tournament, or stand alone. **Private until the writer asks for it to be public, and a moderator reads it
first.** Players' help is its own topic, `resources/js/lib/help/topics/battleReports.ts` (`/help/battle-reports`, the Help button on the list and the
form); the Game Tracker help only points to it. Keep it in step with this page.

## Where it is reached from

- Sidebar, **Community → Battle Reports** (`lib/navData.ts`, so also the command palette), and the **Battle reports** button on the Game
  Tracker page (`Games/Index.vue`).
- Per game: the pen beside a game in your Game Tracker list, **Write a battle report** on a finished game's summary (`Games/Show.vue`) and on a
  logged game (`Games/LoggedShow.vue`). All go to `battle-reports.create?game=<uuid>` (or to the existing report's edit page: one report per
  writer per game).
- The writer's public reports are also listed on their stats page (`Profile/Stats.vue`).

## Where things are

| What | Where |
|---|---|
| Routes | `routes/web.php` (`battle-reports.*`; reading is public, writing needs an account; every write route has its own throttle) |
| Controller | `BattleReportController` (list with `?search=` over title and writer, show, create/store/edit/update/destroy, appeal, flag, comment, react, image upload) |
| Requests | `app/Http/Requests/BattleReports/*` |
| Policy | `BattleReportPolicy`: `view` (public, or the writer, or a moderator once it was asked for), `moderate`, `flag`, `appeal`, `comment` |
| Models | `BattleReport` (`uuid` route key, `status`, `published_at`, `show_game`, `allow_comments`), `BattleReportComment`, `BattleReportReaction`, `BattleReportFlag`, `BattleReportDecision` |
| Status | `BattleReportStatusEnum`: private, pending (asked), approved, rejected |
| Helpers | `app/Support/BattleReports/`: `ApprovedSnapshot` (what a moderator read, to tell a small edit from a new one), `TrustedAuthors` (three approved and none turned down: public at once), `ModeratorAlerts` |
| Game and crew cards | `app/Support/Game/BattleReportGameCard.php`, `BattleReportCrewCard.php`, `LinkableRounds.php` |
| Pages | `resources/js/pages/BattleReports/{Index,Show,Form}.vue`, `components/BattleReports/{GameCard,CrewCard}.vue` |
| Admin | `Admin\BattleReportAdminController`, permission `approve_battle_reports` (or super admin); the sidebar badge counts pending reports and open flags |
| Notifications | `app/Notifications/BattleReport/*` (approval requested, moderated, appealed, flagged, commented) |
| Images | uploaded through `battle-reports.image`; `battle-reports:prune-images` (daily) removes the ones no report uses |
| Tests | `tests/Feature/BattleReportTest.php` |

## Rules worth knowing

- The document is rebuilt through `App\Tournaments\RichText::sanitize()` before it is stored: every writer is an ordinary user, so links to
  other pages and card embeds are dropped.
- A private report is a 404 for everyone but its writer (a moderator can open one that was asked for, not a private one).
- Editing an approved report: typos and a few words keep it public; a new image or link, a new title or game, or a lot of new text sends it
  back to a moderator and hides it until they approve again (`ApprovedSnapshot`).
- Deleting the game keeps the report. A report links the crew list live (readers see its master and models, not the crew's name or notes).
- Index lists approved reports only, 12 a page, newest first; `?search=` matches the title or the writer's name and is kept by the pager.

- **Approving is against the version read.** The moderation queue sends each report's `revision` (its `updated_at`) with Approve, and a
  report the writer changed since is refused ("read it again"): a pending report can be edited, so without this unread text could go public.
- Reactions, reports and appeals are safe against a double click (unique keys plus `createOrFirst`, and a conditional update for the appeal).

## Help

Changing this feature means changing the Battle reports help topic (`docs/features/help.md`). Its pictures (`public/images/help/battle-reports/`) are made by `scripts/ui-audit/tournaments/flows38.cjs` (the Battle reports block at the end); remake them when the form, the report page or the queue changes.
