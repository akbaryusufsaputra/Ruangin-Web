#!/usr/bin/env bash
# Runs ON THE SERVER: the deploy job in .github/workflows/ci.yml pipes it over SSH.
# Needs DEPLOY_PATH (project folder) and DEPLOY_SHA (tested commit).
#
# New migrations run by themselves, after a database backup in ~/backups/sketyuk (last 10 kept).
# If the backup fails, the deploy stops before touching any file.
# Restore: gunzip -c ~/backups/sketyuk/FILE.sql.gz | mysql -u USER -p DATABASE
set -euo pipefail

backup_database() {
  local dir="$HOME/backups/sketyuk" cnf db file
  umask 077
  mkdir -p "$dir"
  cnf=$(mktemp "$dir/.my.XXXXXX")

  # Login details go through a private file, not the command line where other users could see them.
  db=$(php -r '
    require "vendor/autoload.php";
    $app = require "bootstrap/app.php";
    $app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();
    $c = config("database.connections.".config("database.default"));
    $q = fn ($v) => "\"".addcslashes((string) $v, "\\\"")."\"";
    file_put_contents($argv[1], "[client]\nhost={$q($c["host"])}\nport={$q($c["port"])}\nuser={$q($c["username"])}\npassword={$q($c["password"])}\n");
    echo $c["database"];
  ' "$cnf") || { rm -f "$cnf"; return 1; }

  file="$dir/$(date +%Y%m%d-%H%M%S)-$(git rev-parse --short HEAD).sql.gz"
  if ! mysqldump --defaults-extra-file="$cnf" --single-transaction --quick --no-tablespaces "$db" | gzip > "$file.part"; then
    rm -f "$cnf" "$file.part"
    return 1
  fi
  rm -f "$cnf"
  mv "$file.part" "$file" || return 1
  echo "Backup database: ~/backups/sketyuk/$(basename "$file")"

  ls -1t "$dir"/*.sql.gz | tail -n +11 | while read -r old; do rm -f "$old"; done
}

# Everything is in functions so bash reads the whole script before a command can eat its stdin.
main() {
  cd "$DEPLOY_PATH"
  [ -f artisan ] || { echo "Folder deploy salah: tidak ada berkas artisan."; exit 1; }

  export GIT_TERMINAL_PROMPT=0
  # The server's own branch is called "master" and has no upstream, so name main explicitly.
  git fetch --quiet origin main

  local new migrate=false
  new=$(git diff --name-only --diff-filter=A "HEAD...$DEPLOY_SHA" -- database/migrations)
  if [ -n "$new" ] || ! php artisan migrate:status --pending=1 >/dev/null; then
    migrate=true
    (backup_database) || { echo "BERHENTI: backup database gagal. Belum ada yang diubah di server."; exit 1; }
  fi

  # The last commit that deployed completely, so a failed composer install is retried.
  local marker base
  marker="$(git rev-parse --git-dir)/deployed-sha"
  base=$(cat "$marker" 2>/dev/null || git rev-parse HEAD)

  # Refuses to overwrite files edited on the server.
  git merge --ff-only --quiet "$DEPLOY_SHA"

  if ! git diff --quiet "$base" HEAD -- composer.lock || [ ! -f vendor/autoload.php ]; then
    "$(command -v composer2 || command -v composer)" install --no-dev --no-interaction --prefer-dist --no-progress
  fi

  # Drop the old config cache first: the steps below must read the new config.
  php artisan optimize:clear
  if [ "$migrate" = true ]; then
    php artisan migrate --force || { echo "MIGRASI GAGAL. Kode baru sudah terpasang; backup di atas dibuat sebelum migrasi."; exit 1; }
  fi
  php artisan config:cache

  git rev-parse HEAD > "$marker"
  echo "Server sekarang di $(git log -1 --format='%h %s')"
}

main </dev/null
