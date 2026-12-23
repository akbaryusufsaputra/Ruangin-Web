#!/usr/bin/env bash
# Runs ON THE SERVER: the deploy job in .github/workflows/ci.yml pipes it over SSH.
# Needs DEPLOY_PATH (project folder), DEPLOY_SHA (tested commit) and DEPLOY_MIGRATE (true|false).
#
# New migrations never run by themselves: the deploy stops before touching any file, so the
# database can be backed up first. Then start the workflow by hand with "migrate" ticked.
set -euo pipefail

# Everything is in a function so bash reads the whole script before a command can eat its stdin.
main() {
  cd "$DEPLOY_PATH"
  [ -f artisan ] || { echo "Folder deploy salah: tidak ada berkas artisan."; exit 1; }
  [ "$(git rev-parse --abbrev-ref HEAD)" = main ] || { echo "Server tidak berada di branch main."; exit 1; }

  export GIT_TERMINAL_PROMPT=0
  git fetch --quiet origin main

  if [ "$DEPLOY_MIGRATE" != true ]; then
    local new
    new=$(git diff --name-only --diff-filter=A "HEAD...$DEPLOY_SHA" -- database/migrations)
    if [ -n "$new" ] || ! php artisan migrate:status --pending=1 >/dev/null; then
      echo "BERHENTI: ada migrasi database yang belum dijalankan. Belum ada yang diubah di server."
      [ -z "$new" ] || echo "$new"
      echo "Backup database, lalu buka Actions > CI > Run workflow dan centang 'migrate'."
      exit 1
    fi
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
  [ "$DEPLOY_MIGRATE" != true ] || php artisan migrate --force
  php artisan config:cache

  git rev-parse HEAD > "$marker"
  echo "Server sekarang di $(git log -1 --format='%h %s')"
}

main </dev/null
