#!/usr/bin/env bash
#
# USSCOS — deploy the current main branch
#
#   ssh deploy@<droplet>
#   cd /var/www/usscos && bash deploy/deploy.sh
#
# Pulls, installs dependencies, fixes permissions, and reloads PHP.
# Migrations are NOT run automatically — see the note at the end.

set -euo pipefail

APP_DIR="/var/www/usscos"
cd "$APP_DIR"

say() { echo -e "\n\033[1;34m==>\033[0m $1"; }

# Refuse to deploy over uncommitted edits made directly on the server
if [[ -n "$(git status --porcelain)" ]]; then
    echo "Working tree is dirty — someone edited files on the server."
    echo "Commit, stash, or discard them before deploying:"
    git status --short
    exit 1
fi

BEFORE="$(git rev-parse --short HEAD)"

say "Fetching latest main"
git fetch origin main
git reset --hard origin/main

AFTER="$(git rev-parse --short HEAD)"

if [[ "$BEFORE" == "$AFTER" ]]; then
    say "Already up to date at $AFTER"
else
    say "Updated $BEFORE → $AFTER"
    git --no-pager log --oneline "$BEFORE..$AFTER" | sed 's/^/    /'
fi

say "Installing dependencies"
composer install --no-dev --optimize-autoloader --no-interaction --quiet

say "Fixing permissions"
# Directories get setgid so new files inherit the group; files stay non-executable.
# A blanket `chmod -R 2775` would set the executable bit on tracked files, which git
# records as a modification — making the next deploy fail its own dirty-tree check.
chown -R deploy:www-data storage public/uploads 2>/dev/null || true
find storage public/uploads -type d -exec chmod 2775 {} + 2>/dev/null || true
find storage public/uploads -type f -exec chmod 0664 {} + 2>/dev/null || true

say "Running the tests"
# Warn and continue, not a hard gate. A failing test should be impossible to miss, but
# it must never be the reason an urgent fix cannot go out at five to five.
#
# They need pdo_sqlite (php8.3-sqlite3, added 1 Dec 2026) and build their own in-memory
# fixtures — nothing here touches the live database.
TEST_OUTPUT="$(php tests/run.php 2>&1)" && TESTS_OK=1 || TESTS_OK=0
echo "$TEST_OUTPUT" | sed 's/^/    /'

say "Reloading PHP-FPM"
sudo systemctl reload php8.3-fpm

# Migrations stay manual on purpose: schema changes should be applied
# deliberately, with a database backup taken first.
if [[ -n "$(git --no-pager diff --name-only "$BEFORE" "$AFTER" -- database/migrations 2>/dev/null)" ]]; then
    echo
    echo "  ⚠  This deploy includes NEW MIGRATIONS:"
    git --no-pager diff --name-only "$BEFORE" "$AFTER" -- database/migrations | sed 's/^/       /'
    echo
    echo "     Back up first, then run:  php database/migrate.php"
fi

if [[ "$TESTS_OK" -eq 0 ]]; then
    # Last, and loud: the final thing on screen is what gets read. Said after the
    # deploy because the deploy already happened — this is a warning, not a result.
    echo
    echo "  ╔══════════════════════════════════════════════════════════════╗"
    echo "  ║  TESTS FAILED — deployed anyway, as configured.              ║"
    echo "  ║  Scroll up for which, or run:  php tests/run.php             ║"
    echo "  ╚══════════════════════════════════════════════════════════════╝"
    echo
fi

say "Deployed."
