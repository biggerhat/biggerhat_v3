#!/usr/bin/env bash
# Copies the site's data from the OLD server to the NEW one (docs/plans/server-migration-runbook.md, Part C). Run it ON THE NEW SERVER, as forge;
# it pulls over the migration SSH key, so nothing is pushed and the old server is only ever read.
#
#   OLD_HOST=1.2.3.4 scripts/server-data-sync.sh db [--yes]   # dump on the old server, restore into the new database
#   OLD_HOST=1.2.3.4 scripts/server-data-sync.sh images       # rsync storage/app/public (resumable, safe to repeat)
#   OLD_HOST=1.2.3.4 scripts/server-data-sync.sh images -n    # the same as a dry run: lists what would be copied
#   OLD_HOST=1.2.3.4 scripts/server-data-sync.sh verify       # compares the row count of every table, and the image file count and size
#   OLD_HOST=1.2.3.4 scripts/server-data-sync.sh all [--yes]  # db, images, verify, each timed (the cutover sequence)
#
# Settings (environment): OLD_HOST (required), OLD_USER (forge), OLD_APP (/home/forge/biggerhat.net), NEW_APP (this checkout),
# SSH_KEY (~/.ssh/migrate_ed25519). Database credentials are read from each server's own .env: the old password never leaves the old server,
# and neither password is typed or lands in a history file or the process list.
#
# The restore REPLACES the tables of the new database, which is what a rehearsal and the cutover want, so it asks first (or takes --yes).
# The dump is written to a private temp file on the new server, never to disk on the old one, and is shredded when the script ends.
set -euo pipefail

: "${OLD_HOST:?Set OLD_HOST to the address of the old server, e.g. OLD_HOST=1.2.3.4 $0 db}"
OLD_USER="${OLD_USER:-forge}"
OLD_APP="${OLD_APP:-/home/forge/biggerhat.net}"
NEW_APP="${NEW_APP:-$(cd "$(dirname "$0")/.." && pwd)}"
SSH_KEY="${SSH_KEY:-$HOME/.ssh/migrate_ed25519}"
SSH=(ssh -i "$SSH_KEY" -o BatchMode=yes -o StrictHostKeyChecking=accept-new "$OLD_USER@$OLD_HOST")
local_ssh() { bash -c "$*"; }
[ -z "${SSH_RUN_LOCALLY:-}" ] || SSH=(local_ssh) # test hook: "the old server" is this machine, for trying the script without a second server

# Defines DBU, DBP and DBN from the .env named by ENV_FILE, with any surrounding quotes removed. Runs here and (as text) on the old server.
read -r -d '' ENV_SNIPPET <<'EOS' || true
envval() { grep -E "^$1=" "$ENV_FILE" | head -1 | cut -d= -f2- | sed -E "s/^[\"']//; s/[\"']\$//"; }
DBU=$(envval DB_USERNAME); DBP=$(envval DB_PASSWORD); DBN=$(envval DB_DATABASE)
export MYSQL_PWD="$DBP"
EOS

# The SQL that counts the rows of every table, as "table<TAB>rows" (exact counts; a ~100 MB database makes this seconds).
read -r -d '' COUNTS_SQL <<'EOS' || true
SET SESSION group_concat_max_len = 10000000;
SELECT GROUP_CONCAT(CONCAT("SELECT ", CHAR(39), table_name, CHAR(39), " AS t, COUNT(*) AS n FROM `", table_name, "`") SEPARATOR " UNION ALL ") INTO @q
FROM information_schema.tables WHERE table_schema = DATABASE() AND table_type = "BASE TABLE";
PREPARE s FROM @q; EXECUTE s;
EOS

# Run a snippet with the database variables set, on the old server or here. The snippet is passed on stdin so nothing sensitive is in an argument.
# pipefail matters: without it a failed mysqldump in "mysqldump | gzip" would look like a good, tiny dump.
on_old() { { echo 'set -euo pipefail'; printf 'ENV_FILE=%q\n' "$OLD_APP/.env"; printf '%s\n' "$ENV_SNIPPET" "$1"; } | "${SSH[@]}" bash -s; }
on_new() { { echo 'set -euo pipefail'; printf 'ENV_FILE=%q\n' "$NEW_APP/.env"; printf '%s\n' "$ENV_SNIPPET" "$1"; } | bash -s; }

timed() { local label="$1" start=$SECONDS; shift; "$@"; echo "== $label: $((SECONDS - start))s" >&2; }

YES=0
confirm() {
  [ "$YES" = 1 ] && return 0
  read -r -p "$1 [type yes] " answer
  [ "$answer" = yes ]
}

counts() { # $1 = on_old | on_new
  "$1" 'mysql -N -u"$DBU" "$DBN" -e '"$(printf %q "$COUNTS_SQL")"' | sort'
}

cmd_db() {
  local new_db; new_db="$(on_new 'printf %s "$DBN"')"
  [ -n "$new_db" ] || { echo "Could not read DB_DATABASE from $NEW_APP/.env." >&2; exit 1; }
  echo "Copying the database of $OLD_HOST into '$new_db' on this server."
  confirm "This replaces the tables of '$new_db' here with a copy of the old database. Continue?" || { echo "Cancelled."; exit 1; }

  dump="$(umask 077; mktemp "${TMPDIR:-/tmp}/biggerhat-dump.XXXXXX")" # global: the exit trap runs after this function has returned
  trap 'shred -u "$dump" 2>/dev/null || rm -f "$dump"' EXIT

  timed "dump over ssh" on_old 'mysqldump -u"$DBU" --single-transaction --no-tablespaces --routines --triggers --set-gtid-purged=OFF "$DBN" | gzip' >"$dump"
  gzip -t "$dump"
  echo "Dump: $(du -h "$dump" | cut -f1) compressed" >&2

  timed "restore" on_new 'zcat '"$(printf %q "$dump")"' | mysql -u"$DBU" "$DBN"'
  (cd "$NEW_APP" && php artisan migrate:status --no-interaction | tail -5)
  echo "Database copied. The dump file is shredded when this script ends."
}

cmd_images() {
  local source="$OLD_USER@$OLD_HOST:$OLD_APP/storage/app/public/"
  [ -z "${SSH_RUN_LOCALLY:-}" ] || source="$OLD_APP/storage/app/public/"
  timed "rsync" rsync -a --partial --info=progress2 "$@" -e "ssh -i $SSH_KEY -o BatchMode=yes" "$source" "$NEW_APP/storage/app/public/"
}

cmd_verify() {
  local ok=0 dir; dir="$(mktemp -d)"
  counts on_old >"$dir/old" || { echo "Could not count the old database's tables." >&2; exit 1; }
  counts on_new >"$dir/new" || { echo "Could not count the new database's tables." >&2; exit 1; }
  [ -s "$dir/old" ] && [ -s "$dir/new" ] || { echo "A database has no tables to compare." >&2; exit 1; }
  if diff -u "$dir/old" "$dir/new" >"$dir/diff"; then
    echo "Row counts: all $(wc -l <"$dir/old") tables match."
  else
    echo "Row counts differ (a live old site keeps writing, so small differences in sessions, cache, jobs and notifications are normal in a rehearsal):"
    grep -E '^[+-][^+-]' "$dir/diff" || true
    ok=1
  fi
  rm -rf "$dir"

  local old_files new_files old_size new_size
  old_files="$("${SSH[@]}" "find '$OLD_APP/storage/app/public' -type f | wc -l")"
  new_files="$(find "$NEW_APP/storage/app/public" -type f | wc -l)"
  old_size="$("${SSH[@]}" "du -sh '$OLD_APP/storage/app/public' | cut -f1")"
  new_size="$(du -sh "$NEW_APP/storage/app/public" | cut -f1)"
  echo "Images: old $old_files files ($old_size), new $new_files files ($new_size)"
  [ "$old_files" = "$new_files" ] || { echo "File counts differ: run the images step again."; ok=1; }
  return "$ok"
}

command="${1:-}"; shift || true
case "$command" in
  db) [ "${1:-}" = --yes ] && YES=1; cmd_db ;;
  images) cmd_images "$@" ;;
  verify) cmd_verify ;;
  all) [ "${1:-}" = --yes ] && YES=1; cmd_db; cmd_images; cmd_verify ;;
  *) sed -n '2,10p' "$0" | sed 's/^# \{0,1\}//'; exit 2 ;;
esac
