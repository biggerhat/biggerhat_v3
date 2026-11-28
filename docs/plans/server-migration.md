# Server migration plan (PHP 8.2 host → PHP 8.5 host)

Status: **planned, not started** (2026-11-27). The current host is end-of-life and will not go past PHP 8.2. A new server on PHP 8.5 is available. This moves the whole site: the large database and a lot of images.

## Findings (2026-11-28, from the audit script run on both servers)

| | Old: `lively-hill` | New: `royal-meadow` |
|---|---|---|
| OS | Ubuntu 20.04 | Ubuntu 24.04 |
| PHP | 8.2.1 | 8.5.12 (8.4 also installed) |
| MySQL | 8.0.23 (same box) | 8.4.8 |
| Redis | 5.0.7 | 8.6.1 |
| nginx / Node | 1.18 / 22.16 | 1.28 / 22.22 |
| CPU / RAM | 2 / 3.8 GB | **1 / 0.96 GB** |
| Disk | 78 GB (29 used) | **24 GB (14 used, 10 free)** |

- **The live database is small:** `biggerhat_m4e`, 181 tables, 99.6 MB. (`db:show` reported 125 MB and 437 tables, which is the whole MySQL server: six schemas.) A dump and restore takes seconds, so **no replication** is needed.
- **Images:** `storage/app/public` is 3.8 GB in 11,112 files (`packages/` 2.3 GB). One `rsync`, then a short delta at cutover. **Object storage is out of scope** for this move.
- **Other databases on the old server:** `biggerhat` (third edition), `summoners_codex`, `biggerhat_beta`, `biggerhat_v3`, `malifaux_rules`. Whether those sites still run, and where they go, decides when the old server can be shut down. Only `biggerhat_m4e` is dumped for this migration.
- **Mail** is Resend (`MAIL_MAILER=resend`), sent from Resend's infrastructure with the domain's DKIM, so the new IP does not affect deliverability.
- **No Cloudflare:** DNS only, so cutover is a real DNS change (see Phase 5).
- **Chrome comes from Puppeteer**, a project dependency downloaded to `~/.cache/puppeteer` by `npm ci`, with no `BROWSERSHOT_*` settings. The new server needs `npm ci` in its deploy script and Chrome's system libraries (`libnss3`, `libatk1.0-0`, `libgbm1`, `libasound2` and the rest).
- **Daemons** on the old server: Inertia SSR, Horizon, Reverb, and the scheduler. All four are recreated on the new one with the same commands.
- Settings: sessions in the database (so they move with the dump), cache and queue on Redis (drained, not moved), filesystem `local`, `APP_DEBUG=false`.
- **The new server is undersized.** Resize to at least 2 CPU / 4 GB RAM and about 50 GB disk before the first rehearsal. MySQL, Redis, PHP-FPM, Horizon, Reverb, the SSR daemon and Chrome renders will not fit in 1 GB.
- **MySQL 8.0 to 8.4:** 8.4 reserves a few new words (`MANUAL`, `PARALLEL`, `QUALIFY`, `TABLESAMPLE`). CI now runs the suite on both versions.

## Decisions

- Forge on the new server, with MySQL on the same box.
- Dump and restore; no replication; no object storage.
- Keep the old server in maintenance mode, then proxying to the new one, until DNS has settled.

## Open questions

1. Which of the other sites on `lively-hill` are still live, and do they move too?
2. Where is DNS hosted (needed for the TTL change and the certificate)?
3. The exact daemon commands (Forge > Daemons on the old server).

## Phase 0: make the code 8.5-ready (small PRs, no server needed)

- **CI:** PHP 8.5 is in the test matrix (informational until green) and the MySQL job runs on 8.0 and 8.4. Fix what breaks, then make the 8.5 leg required.
- **Done:** the 23 deprecated `imagedestroy()` calls (a no-op since PHP 8.0) are removed from six files and one test.
- **Platform pin:** raise `config.platform.php` in `composer.json` (now 8.2.1) only after the 8.5 job is green. Keep the code working on 8.2 until cutover so rolling back stays possible.
- **Packages:** check Laravel 12 and the packages (Horizon, Reverb, Pennant, Browsershot, DomPDF) resolve on 8.5.

## Phase 1: build the new server from the existing docs

- **Resize the server first** (2 CPU / 4 GB / 50 GB). Provisioned in Forge, with PHP 8.5, MySQL 8.4, Redis and nginx already installed.
- Copy the old server's Forge deploy script (it must run `npm ci`), and recreate the daemons (Horizon, Reverb, SSR) and the scheduler.
- Install Chrome's system libraries so Puppeteer's Chrome runs.
- Same PHP extensions as the old server: GD or Imagick, phpredis, intl, mbstring and so on.
- Install Redis, Node, Chrome (Browsershot), nginx (config in `docs/performance.md`) and the Inertia SSR daemon (`docs/ssr.md`).
- Set up Horizon, the Reverb daemon and the scheduler cron.
- Copy `.env` with the **same `APP_KEY`**, or sessions and encrypted data break.
- Get a working copy running on a temporary hostname.

## Phase 2: move the images (sync early and often)

- `rsync -a --partial` for the bulk copy in the background (about 4 GB). It resumes if interrupted; repeat it for the last delta at cutover.
- Catalogue images (`packages/`, `characters/`, `upgrades/`) are imported from Wyrd and can probably be re-fetched if lost.
- User content (custom characters and upgrades, uploads) cannot be regenerated. Verify by file count and checksum.
- Recommended: use this move to put images on object storage with a CDN. The `s3` disk is already configured and `FILESYSTEM_DISK` is the switch (124 uses of `Storage::disk('public')` to review). Optional, but it makes every later server move trivial. The catch is a one-time migration of paths and URLs.

## Phase 3: the database (decided: dump and restore)

- `biggerhat_m4e` is about 100 MB, so use `mysqldump --single-transaction --routines --triggers --set-gtid-purged=OFF biggerhat_m4e | gzip`, copy it over, and restore into a database of the same name on the new server. Only this database moves; the old server's other schemas are separate decisions.
- **MySQL 8.0.23 to 8.4.8:** rehearse the restore and run the app against it. CI covers 8.4. Check for the new reserved words in any raw SQL.
- Sessions live in the database, so users stay signed in. Redis (cache, queue) is not moved: drain Horizon first.
- Same `APP_KEY` in the new `.env`.

## Phase 4: rehearse twice

- Run the full cutover against staging with a stopwatch.
- Verify login, uploads, a queue job, a websocket event, a PDF and card-image generation, SSR (`/privacy` has an `<h1>`) and the scheduler.
- Run the nightly browser flows against the new box.

## Phase 5: cutover (aim for 10 to 15 minutes read-only)

Before the day:
- **Two days ahead:** lower the DNS TTL for the site's A (and AAAA) records to 60 seconds.
- **Certificate:** install the current certificate and key on the new server (Forge > SSL > install existing certificate) so there is no certificate gap; let Forge issue its own afterwards.
- Rehearse twice (Phase 4) and write the exact commands down.

On the day:
1. Freeze merges. Push-to-deploy is the hazard: a stray merge during the window deploys to the wrong server.
2. Put the old site in maintenance mode (`artisan down`) and drain Horizon.
3. Final dump and restore of `biggerhat_m4e`, then the final image `rsync` delta.
4. Point the GitHub webhook at the new site's Forge deploy hook; remove the old one.
5. Change the DNS A record to the new server.
6. Make the old server's nginx proxy to the new server's IP for the TTL window, so visitors with a stale DNS cache still reach the live site and nothing writes to the old database.
7. Smoke test with the rehearsal checks (login, upload, queue job, websocket, PDF, card render, SSR, scheduler), then `artisan up` on the new server.

## Phase 6: rollback window and cleanup

- Keep the old server running read-only for about a week. Rolling back means pointing Cloudflare back, as long as nothing was written to the new DB. Decide that window in advance.
- Then decommission, after a fresh backup and a restore test on the new box.

## Easy to miss

- **Email:** the new IP needs SPF and DKIM, or password-reset mail lands in spam.
- **Certificates:** issue the Let's Encrypt certificate in advance, using a DNS challenge.
- **`/version`:** reads the server's `.git`, and `deploy-notify` depends on it. The new box needs a working checkout.
- **Queued jobs:** drain Horizon before the final DB sync.
- **Bot and webhooks:** check whether the Discord bot heartbeat or any webhook has the old IP allow-listed.
- **Backups:** no backup job exists in the code. Confirm what the old server does and replicate it.

## After the migration (separate projects)

- **Move card images to a bucket** (Backblaze B2 or Cloudflare R2, with a CDN in front). Only once the new server is stable. Needs a code pass (local-path readers such as GD, Browsershot and DomPDF, `/storage/` URLs, CORS for the card creator, cache headers) and a one-time file migration. A cheap first step is a nightly off-server backup of `storage/app/public` to a bucket.
- Decommission the old server, once the other sites on it (third edition and the rest) are accounted for.

