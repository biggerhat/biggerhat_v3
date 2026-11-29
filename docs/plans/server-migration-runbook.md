# Server migration runbook

Step-by-step companion to [server-migration.md](server-migration.md). Old server: `lively-hill` (Ubuntu 20.04, PHP 8.2, MySQL 8.0). New server: `royal-meadow` (Ubuntu 24.04, PHP 8.5, MySQL 8.4). Both are Forge servers; the site lives in `/home/forge/biggerhat.net` on both and the database is `biggerhat_m4e`.

**Rule for Parts A to C:** everything here is done *beside* production. Nothing changes for visitors until Part E step 5 (the DNS change). Mark each step as you go.

Replace `OLD` with the old server's IP and `NEW` with the new one. Commands say which server to run them on.

---

## Part A: prepare the new server

### A1. Resize
- [ ] Resize `royal-meadow` to at least 2 CPU / 4 GB RAM / 50 GB disk (do this first: the build and Chrome need the memory).
- [ ] Check: `free -h` shows about 4 GB, `df -h /` shows about 50 GB.

### A2. Chrome's system libraries (new server, as root: Forge recipe or `sudo`)
Puppeteer downloads Chrome, but Ubuntu 24.04 needs its libraries (package names carry a `t64` suffix on 24.04):
```bash
sudo apt-get update
sudo apt-get install -y libasound2t64 libatk-bridge2.0-0t64 libatk1.0-0t64 libcups2t64 libdrm2 libgbm1 libgtk-3-0t64 \
  libnss3 libnspr4 libpango-1.0-0 libcairo2 libx11-6 libx11-xcb1 libxcb1 libxcomposite1 libxdamage1 libxext6 \
  libxfixes3 libxkbcommon0 libxrandr2 libxshmfence1 fonts-liberation xdg-utils
```
- [ ] After the first deploy (B3), check Chrome has nothing missing:
  ```bash
  ldd $(find ~/.cache/puppeteer -name chrome -type f | head -1) | grep "not found" || echo "all libraries found"
  ```
  Install anything listed as "not found".

### A3. Let the new server pull from the old one
On the **new** server, as `forge`:
```bash
ssh-keygen -t ed25519 -f ~/.ssh/migrate_ed25519 -N "" -C "migration"
cat ~/.ssh/migrate_ed25519.pub
```
- [ ] In Forge, on the **old** server: *SSH Keys* > add that public key (name it `migration`). Remove it again in Part F.
- [ ] Test, from the new server: `ssh -i ~/.ssh/migrate_ed25519 forge@OLD "hostname"` prints `lively-hill`.

---

## Part B: create the site on the new server

### B1. The site (Forge, new server)
- [ ] *New Site*: domain `biggerhat.net`, project type Laravel, web directory `/public`, PHP 8.5.
- [ ] **Do not** create a Let's Encrypt certificate (DNS still points at the old server, so it would fail). Do not enable Quick Deploy yet.
- [ ] Connect the repository `biggerhat/biggerhat_v3`, branch `main` (install repository without running the default deploy yet).
- [ ] Copy the **nginx configuration** from the old site (*Files > Edit Nginx Configuration*) and compare: websocket proxy for Reverb, caching rules from `docs/performance.md`, upload size, any redirects. Keep the new server's own certificate paths.
- [ ] Copy the **PHP settings** that differ from default (upload and post size, memory, max execution time).

### B2. Database
On the **new** server, in Forge: *Database* > create database `biggerhat_m4e` and a user for it (write the password into the `.env` in B3; never into this file).

### B3. `.env`
Pull the old file, then edit:
```bash
# new server
scp -i ~/.ssh/migrate_ed25519 forge@OLD:~/biggerhat.net/.env ~/biggerhat.net/.env
```
Then edit it (Forge > *Environment*, or `nano`). Keep **`APP_KEY` identical**. Change only these:

| Setting | New value | Why |
|---|---|---|
| `DB_PASSWORD` (and `DB_USERNAME` if different) | the new database's user | new MySQL |
| `REDIS_PASSWORD` | the new Redis's password, if it has one | new Redis |
| `MAIL_MAILER` | `log` | no real email from the restored data until cutover |
| `RESEND_KEY` | leave, but do not use | |
| `DISCORD_NEWS_WEBHOOK` | empty | no Discord posts |
| `BOT_ALERT_WEBHOOK` | empty | no bot alerts |
| `BOT_TELEMETRY_TOKEN` | keep | the bot still talks to the old site |

Everything else (`APP_URL`, `REVERB_*`, `SESSION_*`, `QUEUE_CONNECTION`, `FILESYSTEM_DISK`) stays the same. At cutover (E3) you reverse the three changed rows.

- [ ] Check `php artisan about` on the new server reports PHP 8.5, MySQL 8.4 and the database `biggerhat_m4e`.

### B4. Deploy script and first deploy
- [ ] Copy the **deploy script** from the old site (*Deployments > Deploy Script*). It must run `composer install`, `npm ci`, `npm run build:ssr`, `php artisan migrate --force`, and `php artisan inertia:stop-ssr`, plus the usual caches. Compare it to `docs/ssr.md`.
- [ ] Restore the database first (Part C1), then run the first deploy, so `migrate` has real data to check.
- [ ] After the deploy: `php artisan storage:link` if `public/storage` is missing, and confirm `ls ~/.cache/puppeteer` shows `chrome` and `chrome-headless-shell`.

### B5. Daemons and scheduler (new server)
Copy the exact commands from Forge > *Daemons* on the old server. Expected:
| Daemon | Command | Notes |
|---|---|---|
| Inertia SSR | `php artisan inertia:start-ssr` | directory `/home/forge/biggerhat.net`, 1 process |
| Horizon | `php artisan horizon` | restart on deploy with `horizon:terminate` |
| Reverb | `php artisan reverb:start` | check the port matches `REVERB_SERVER_PORT` |

- [ ] Create all three. Check `php artisan inertia:check-ssr`, `php artisan horizon:status`.
- [ ] **Scheduler: leave it OFF** (Forge > *Scheduler*) until cutover. With it on, `bot:check-heartbeat` raises bot-offline alerts and `tournaments:round-time-warnings` can notify real players.
- [ ] **Quick Deploy: leave it OFF** until cutover, or every merge deploys to both servers.

### B6. Certificate
- [ ] Copy the current certificate and key from the old server (Forge > *SSL* on the old site shows where they live, or *Files* on the server), then on the new site *SSL > Install existing certificate* and paste them. Activate it.
- [ ] After cutover, once DNS points here, replace it with Forge's own Let's Encrypt certificate.

### B7. Backups
- [ ] Forge > *Backups* on the new server: set up database backups for `biggerhat_m4e` (daily, keep 7 to 14) to an S3-compatible bucket, then run one and **test a restore** to a scratch database.

---

## Part C: copy the data (repeat for rehearsals)

**The easy way: `scripts/server-data-sync.sh`.** On the **new** server, from the site folder, with `OLD_HOST` set to the old server's address:
```bash
OLD_HOST=OLD scripts/server-data-sync.sh db        # C1: dump on the old server, restore here (asks first; --yes to skip the prompt)
OLD_HOST=OLD scripts/server-data-sync.sh images    # C2: resumable rsync; add -n for a dry run
OLD_HOST=OLD scripts/server-data-sync.sh verify    # every table's row count and the image file count and size, old against new
OLD_HOST=OLD scripts/server-data-sync.sh all       # the three in order, each timed: the cutover sequence
```
It reads each server's own `.env` (the old password never leaves the old server), keeps the dump only in a private temp file here and shreds it, and stops on the first failure. It was exercised against a throwaway MySQL 8.4 with fake old and new sites, including a failing dump and a differing row count. The manual commands below do the same thing and are the fallback.

### C1. Database
On the **old** server, dump `biggerhat_m4e` only (credentials come from the `.env`; if a value there is wrapped in quotes, strip them, and the `MYSQL_PWD` variable keeps the password off the process list):
```bash
cd ~/biggerhat.net
DBU=$(grep ^DB_USERNAME .env | cut -d= -f2); DBP=$(grep ^DB_PASSWORD .env | cut -d= -f2-)
time MYSQL_PWD="$DBP" mysqldump -u"$DBU" --single-transaction --no-tablespaces --routines --triggers --set-gtid-purged=OFF biggerhat_m4e | gzip > ~/biggerhat_m4e.sql.gz
ls -lh ~/biggerhat_m4e.sql.gz
```
On the **new** server, pull and restore (credentials from the new `.env`):
```bash
cd ~/biggerhat.net
scp -i ~/.ssh/migrate_ed25519 forge@OLD:~/biggerhat_m4e.sql.gz ~/
NBU=$(grep ^DB_USERNAME .env | cut -d= -f2); NBP=$(grep ^DB_PASSWORD .env | cut -d= -f2-)
time (zcat ~/biggerhat_m4e.sql.gz | MYSQL_PWD="$NBP" mysql -u"$NBU" biggerhat_m4e)
php artisan migrate:status | tail -5     # nothing pending, or only the newest migrations
```
- [ ] Write down both timings. This is the rehearsal number for the cutover window.
- [ ] Delete the dump files from both servers when done (they hold real user data): `shred -u ~/biggerhat_m4e.sql.gz` or `rm`.

### C2. Images
On the **new** server (resumable; safe to repeat):
```bash
time rsync -a --partial --info=progress2 -e "ssh -i ~/.ssh/migrate_ed25519" \
  forge@OLD:/home/forge/biggerhat.net/storage/app/public/ /home/forge/biggerhat.net/storage/app/public/
```
- [ ] Compare: `find storage/app/public -type f | wc -l` on both (old was 11,112) and `du -sh storage/app/public` (old was 3.8 GB).
- [ ] Run it again a day later and note how long the delta takes: that is the cutover number.
- [ ] Spot-check with checksums on a few user-uploaded folders (`custom-characters/`, `campaign-crews/`): `find <dir> -type f -exec md5sum {} + | sort -k2 | md5sum` on both servers should match.

---

## Part D: test the new site before DNS (the rehearsal)

### D1. Reach it without changing DNS
On **your own computer**, add a line to the hosts file (`/etc/hosts`, or `C:\Windows\System32\drivers\etc\hosts`):
```
NEW  biggerhat.net
```
Now `https://biggerhat.net` in your browser goes to the new server; everyone else still reaches the old one. **Remove the line when you finish**, or you will keep seeing the new site by mistake. (Open a private window and clear the DNS cache if it seems stuck.)

### D2. Checklist
- [ ] `https://biggerhat.net/version` shows the expected commit.
- [ ] Home page, a character page, a tournament page load; images appear (`/storage/...`).
- [ ] `curl -s https://biggerhat.net/privacy | grep -c '<h1'` prints `1` (run it with `--resolve biggerhat.net:443:NEW`, since curl ignores your hosts file on some systems).
- [ ] Log in with a real account (sessions came with the database). Log out and in again.
- [ ] Upload an image (profile or custom card). Confirm it is saved and shown.
- [ ] Queue: trigger a job (for example a card image render) and watch Horizon (`/horizon`).
- [ ] Websocket: open a tournament display on two tabs; change a score; the other tab updates.
- [ ] PDF: the Bonanza deck PDF and a tournament results PDF.
- [ ] Card image generation (Campaign card capture and a combination image): this is the Chrome and GD path.
- [ ] Email: with `MAIL_MAILER=log` check `storage/logs/laravel.log` shows the message instead of sending it.
- [ ] The nightly browser flows (`scripts/ui-audit/tournaments/run.sh`) against the new box, if you want a wider check.
- [ ] No errors in `storage/logs/laravel.log`, nginx `error.log`, or the Horizon failed jobs list.

### D3. Rehearse the cutover twice
- [ ] Run Part E end to end against a stopwatch, with the DNS step replaced by "hosts file only". Time each step. Then restore, reset and run it again.

---

## Part E: cutover day

**Before the day (two days ahead)**
- [ ] Lower the DNS TTL on the site's A (and AAAA) records to 60 seconds. Wait out the old TTL before the window.
- [ ] Announce a short maintenance window.
- [ ] Confirm the new server is current: latest `main` deployed, certificate installed, daemons running.

**The window**
1. [ ] **Freeze merges.** Nothing merges to `main` until step 8.
2. [ ] Old server: `php artisan down --retry=60`, then `php artisan horizon:terminate` and wait for the queue to drain (check `/horizon`).
3. [ ] New server: **switch the `.env` back** (`MAIL_MAILER=resend`, `DISCORD_NEWS_WEBHOOK`, `BOT_ALERT_WEBHOOK` restored from the old file). Then run C1 (final dump and restore) and C2 (final image delta). Note the times.
4. [ ] New server: `php artisan config:clear && php artisan cache:clear`, restart the daemons, turn the **scheduler ON**, turn **Quick Deploy ON** (and make sure the deploy notification posts against the live `/version`).
5. [ ] **Change the DNS A record** (and AAAA) to `NEW`.
6. [ ] Old server's nginx: proxy to `NEW` (for example `proxy_pass https://NEW;` with `proxy_set_header Host biggerhat.net;` and SNI on) so visitors with a stale DNS cache still reach the live site. Keep the old site in maintenance mode as a fallback if the proxy is not set up: it must never accept writes.
7. [ ] New server: `php artisan up` (if it was down), then run the D2 checklist against the real DNS (remove the hosts-file line first).
8. [ ] GitHub: point the repository webhook at the new Forge site's deploy hook, then delete the old one. **Unfreeze merges** after a test merge (a docs change) deploys to the new server only.
9. [ ] Replace the copied certificate with Forge's Let's Encrypt one.
10. [ ] Tell the Discord bot's owner: the bot talks to the site by domain, so nothing changes, but check `/admin` bot status goes green after a heartbeat.

**Watch for the first hour:** `laravel.log`, Horizon failed jobs, SSR (`inertia:check-ssr`), and email delivery in Resend.

---

## Part F: rollback and cleanup

**Rollback** (if something is badly wrong in the first hours, before new writes matter): change DNS back to `OLD`, run `php artisan up` on the old server, and put the old `horizon` daemon back. Data written on the new server in the meantime is lost unless you dump it and replay it, so decide quickly.

- [ ] Keep the old server running read-only (maintenance or proxying) for about a week.
- [ ] Remove the `migration` SSH key from the old server and delete `~/.ssh/migrate_ed25519` on the new one.
- [ ] Raise the TTL back to normal.
- [ ] Raise `config.platform.php` in `composer.json` to 8.5 and make the 8.5 CI leg required (separate PR, only after the cutover has held).
- [ ] Before decommissioning the old server: a fresh backup, a restore test on the new box, and a decision about the other sites on it (third edition, `summoners_codex`, `biggerhat_beta`, `biggerhat_v3`, `malifaux_rules`).
- [ ] Afterwards: the image bucket project (see the plan).
