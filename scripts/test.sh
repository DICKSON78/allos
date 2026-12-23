#!/usr/bin/env bash
# Runs every test in several processes, each with its own database. Usage: scripts/test.sh [processes]
set -uo pipefail
cd "$(dirname "$0")/.."
N="${1:-4}"
LOGS="$(mktemp -d)"
trap 'rm -r "$LOGS"' EXIT

# The databases allos_test_1 .. allos_test_N, on the server of .env.
php artisan config:clear --ansi >/dev/null
for i in $(seq "$N"); do
    php artisan tinker --execute="DB::statement('CREATE DATABASE IF NOT EXISTS allos_test_$i');" >"$LOGS/db" || { cat "$LOGS/db"; exit 1; }
done

# The longest test classes first, each to the process with the least work.
mapfile -t GROUPS_OF < <(find tests -name '*Test.php' -print0 | xargs -0 wc -l | grep 'Test.php$' | sort -rn |
    awk -v n="$N" '{ m = 1; for (i = 2; i <= n; i++) if (load[i] + 0 < load[m] + 0) m = i; load[m] += $1; k = $2; sub(/.*\//, "", k); sub(/\.php$/, "", k); names[m] = names[m] (names[m] ? "|" : "") k }
        END { for (i = 1; i <= n; i++) print names[i] }')

pids=()
for i in $(seq "$N"); do
    TEST_TOKEN="$i" DB_DATABASE="allos_test_$i" php artisan test --compact --filter "/\\\\(${GROUPS_OF[$((i - 1))]})::/" >"$LOGS/$i" 2>&1 &
    pids+=($!)
done

failed=0
for i in $(seq "$N"); do
    if wait "${pids[$((i - 1))]}"; then tail -n 4 "$LOGS/$i"; else
        failed=1
        cat "$LOGS/$i"
        # Shows the names of the failed tests on the page of the run on GitHub.
        [ -z "${GITHUB_ACTIONS:-}" ] || sed 's/\x1b\[[0-9;]*m//g' "$LOGS/$i" | grep -A2 'FAILED' | grep -v '^--' | sed 's/^/::error::/'
    fi
done
exit "$failed"
