# CI and deploys

Everything GitHub checks, how a merge reaches the site, and the Discord posts. The workflows are in `.github/workflows/`.

## What runs on a pull request (`ci.yml`)

One workflow, three jobs, and an aggregate:

| Job | What it checks | Blocks a merge |
|---|---|---|
| `quality` | `pint --test`, `prettier --check`, `eslint .`, PHPStan, the vue-tsc typecheck (against `scripts/typecheck-baseline.json`), `npm run test:js` (geometry, Fate, deployment, search text, help registry). PHP 8.2 | yes |
| `tests` | the PHP suite (`php artisan test -p`) on **PHP 8.2 (production), 8.4 and 8.5** (the 8.5 leg is informational until green: it is the new server's version), after `npm run build:ssr` (client and server bundles) | yes |
| `mysql` | `migrate:fresh` and the whole suite on a real MySQL, **8.0 (production) and 8.4 (the new server)** | **no, for now** (`continue-on-error`) |
| `audit` | `composer audit` and `npm audit --omit=dev`; the log lists known vulnerabilities | **no** (informational) |
| `ci-pass` | red if `quality` or `tests` failed | **the one check to require** |

The style steps *check*. (`composer lint`, `npm run format` and `npm run lint` fix files, which is right locally and meant a style problem could never fail CI.)
Run the same commands before pushing: `vendor/bin/pint --test`, `npm run format:check`, `npm run lint:check`, `composer stan`, `npm run typecheck`, `npm run test:js`.
`composer prepush` does the PHP side and the JS tests.

**Why 8.2 and MySQL:** production runs PHP 8.2 (`composer.json` pins `config.platform.php`) and MySQL, while the suite runs on 8.4 and in-memory SQLite
locally. The 8.2 job catches a newer-PHP-only function or syntax; the MySQL job catches what SQLite allows and MySQL does not (identifier length,
foreign-key order, case-sensitive collations). Once `mysql` has been green for a while, remove its `continue-on-error` line and add it to `ci-pass`'s `needs`.

**Running the suite on MySQL yourself:** `scripts/test-mysql.sh` (needs Docker; anything after the name goes to `php artisan test`, e.g. `--filter=BattleReport`; `MYSQL_IMAGE=mysql:8.4 scripts/test-mysql.sh` picks another version).
It starts a throwaway MySQL 8 with its data in memory and fsync off, migrates it, runs the suite in parallel and removes the container. About 4 minutes
for everything; on a disk-backed container the same run spent more than 18 minutes just migrating, because every parallel worker migrates its own database.
CI runs this same script.

**What MySQL does differently (found when the job first ran, all now fixed):**
- **JSON columns come back with their keys re-ordered** (shortest key first, then alphabetical). Never compare JSON by its text (`json_encode($a) !== json_encode($b)`)
  or by key order in a test (`toBe(['b' => 1, 'a' => 2])`): compare the arrays (`==`, `toEqual`). The battle report editor did compare text, so on MySQL an
  unchanged report counted as edited and was sent back to a moderator.
- **Ids do not go back to 1 between tests.** A test that hard-codes `1, 2, 3` for rows it just created finds nothing; use the ids of the rows.
- **Foreign keys and column lengths are enforced.** SQLite takes a `share_code` of any length and a `campaign_crew_id` that is not there.

## Branch protection and repo security (done in GitHub, not in the repo)

The repo is public and the host deploys on every merge to `main`, so `main` is the thing to protect. As set on 2026-11-26:

- **`main` branch protection:** a pull request with 1 approval (stale approvals dismissed) and the **`ci-pass`** check; no force pushes, no deletion. Admins are
  not forced to follow it (so the owner can merge their own PRs). The old checks `linter / quality` and `tests / ci` no longer exist: do not require them.
- **`.github/CODEOWNERS`:** the owner owns everything, with the workflows, routes, middleware, config, migrations and dependency files named. To make it bite,
  turn on "Require review from Code Owners" in the `main` protection (once it is merged), so a collaborator with write access cannot get these through alone.
- **Settings > Actions:** the default token is read-only; Actions cannot approve PRs; a first-time contributor's fork PR waits for approval. Workflows use
  `pull_request` (never `pull_request_target`), so a fork's PR runs with no secrets. Actions are pinned to a commit SHA (Dependabot keeps them current).
- **Code security:** secret scanning with push protection, Dependabot alerts and security updates, and private vulnerability reporting (what `SECURITY.md` links to)
  are all on. The Discord webhooks are secrets of the **`production` environment**, which only deploys from `main`, so a branch cannot read them; `deploy-notify.yml` runs in that environment.
- **The "Main Ruleset"** (PR, `ci-pass`, linear history, no deletion) exists but is switched off; the classic protection above is what is enforced. Use one or the other.

## After a merge (`deploy-notify.yml`)

When CI passes on `main`:

1. Polls `GET /version` on the live site (`App\Support\Release`: the commit read from the server's `.git`, nothing else; session-less, never cached) until it shows
   this commit, or a later one (up to 20 minutes). No deploy-script change is needed.
2. Checks `/up` and that `/privacy` is server-rendered (an `<h1>` in the HTML; `docs/ssr.md`).
3. Finds the merged pull request and posts its **`## Release notes`** section to Discord as an embed (title, link, the notes, PR number and commit).
4. If the deploy is not seen, or a check fails, posts a warning and the run goes red.

**Release notes** are written in the PR description (the template has the section; the `pr-prep` skill writes it). For players: a few plain bullets. `none` means
do not announce it (refactors, CI, tests). Left empty, only the title and link are posted. Deploy steps, test results and file names go in the other sections.

Set up once, in Settings > Secrets and variables > Actions:

| Name | Kind | Purpose |
|---|---|---|
| `DISCORD_DEPLOY_WEBHOOK` | secret (in the `production` environment) | the channel that gets the release notes (Discord: channel > Integrations > Webhooks). Unset: the checks run, nothing is posted |
| `DISCORD_ALERT_WEBHOOK` | secret, optional | where a failed or unconfirmed deploy is reported; defaults to the one above |
| `PROD_URL` | variable, optional | the live site; defaults to `https://biggerhat.net` |

Run it by hand for any commit from the Actions tab (`deploy notify` > Run workflow > `sha`).

## Posting a news item to Discord by hand

Admin > Site News: a published post has **Post to Discord** (needs `manage_news`). It sends the title, excerpt (or the start of the post) and link to the channel in
`DISCORD_NEWS_WEBHOOK` (an env var on the server; unset hides the button), with an optional line of the admin's own above. The post remembers when it was sent
(`blog_posts.discord_posted_at`) and the list shows "Posted"; sending again asks for confirmation in the dialog. `App\Services\Discord\NewsBroadcast`.

## Nightly browser flows (`tournament-flows.yml`)

The real-browser pass over the site (`scripts/ui-audit/tournaments`, `docs/ui-audit.md`) runs every night on `main` and opens (or comments on) an issue
"Nightly browser flows are failing" when it fails; screenshots are kept on the run. Also runnable by hand before a release.

## Dependencies

`.github/dependabot.yml`: weekly Composer and npm updates (minor and patch grouped into one PR each) and monthly GitHub Actions updates. Security fixes arrive separately. Major versions of Composer and npm packages are ignored: each one so far needed its own migration or was red by construction (eslint and its plugins, Node types, tailwind-merge 3 needing Tailwind 4, the Inertia server and client together). Check for majors by hand now and then (`composer outdated --direct`, `npm outdated`) and upgrade each on purpose, in its own PR.

## Pull request template

`.github/pull_request_template.md`: Summary, Release notes, Verification, a checklist (help updated, migration run on staging, `composer prepush`), Before deploying.

## Keeping people informed

- **Labels.** `.github/labeler.yml` maps changed files to `area:*` labels (and `docs`, `database-migration`); `labeler.yml` workflow applies them to every pull
  request. A new area needs a line in the labeler config, a matching label, and a line in `AREAS` in `.github/scripts/release_notes.py`.
- **Releases.** `release.yml` runs Mondays 14:00 UTC (or on demand: Actions > release notes > Run, optionally with a `since` time). It collects the `## Release notes`
  of every pull request merged since the last release, groups them by area label, and publishes a release tagged `vYYYY.MM.DD` at the newest merge. It does
  nothing when no pull request has notes. `CHANGELOG.md` points at the Releases page. To test the grouping locally: `gh pr list --state merged --json number,title,mergedAt,body,labels,mergeCommit,url > prs.json` then `python3 .github/scripts/release_notes.py --since 2026-12-01T00:00:00Z --input prs.json`.
- **Discussions** (ideas and questions) and **Issues** (bugs and ready work) are separate on purpose: `ISSUE_TEMPLATE/config.yml` sends ideas to Discussions.
  Close the loop by writing `Fixes #123` in the pull request.
- **Roadmap.** The public page is `resources/js/lib/roadmap.ts`; the [project board](https://github.com/users/biggerhat/projects/2) holds the detail (new issues and PRs are added by the board's built-in "Auto-add to project" workflow, set in its Workflows settings). Update both when something moves.
