#!/usr/bin/env bash
# Runs a private MariaDB for this project using the XAMPP binaries (no Docker, no sudo).
# Data lives in storage/mariadb and never touches XAMPP's own databases.
set -euo pipefail
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
X="${XAMPP_HOME:-/opt/lampp}"
D="$ROOT/storage/mariadb"
SOCK="/tmp/allos-mysql-$(id -u).sock"
PORT="${ALLOS_DB_PORT:-3307}"
running() { "$X/bin/mysqladmin" --no-defaults --socket="$SOCK" -uroot ping >/dev/null 2>&1; }
case "${1:-start}" in
start)
    if running; then echo "Database already running on 127.0.0.1:$PORT"; exit 0; fi
    if [ ! -d "$D/mysql" ]; then
        mkdir -p "$D"; chmod 700 "$D"
        "$X/bin/mysql_install_db" --no-defaults --basedir="$X" --datadir="$D" --auth-root-authentication-method=normal --skip-test-db --innodb-log-file-size=8M >"$ROOT/storage/logs/mariadb-install.log" 2>&1
    fi
    nohup "$X/sbin/mysqld" --no-defaults --basedir="$X" --datadir="$D" --socket="$SOCK" --port="$PORT" \
        --bind-address=127.0.0.1 --pid-file="$D/mysqld.pid" --log-error="$ROOT/storage/logs/mariadb.log" \
        --innodb-log-file-size=8M --innodb-buffer-pool-size=64M --innodb-ft-min-token-size=2 \
        --character-set-server=utf8mb4 --collation-server=utf8mb4_unicode_ci >/dev/null 2>&1 &
    for _ in $(seq 60); do running && break; sleep 0.25; done
    running || { echo "Database failed to start; see storage/logs/mariadb.log"; exit 1; }
    "$X/bin/mysql" --no-defaults --socket="$SOCK" -uroot -e "
        CREATE DATABASE IF NOT EXISTS allos; CREATE DATABASE IF NOT EXISTS allos_test;
        CREATE USER IF NOT EXISTS 'allos'@'127.0.0.1' IDENTIFIED BY 'allos-local'; CREATE USER IF NOT EXISTS 'allos'@'localhost' IDENTIFIED BY 'allos-local';
        GRANT ALL ON \`allos%\`.* TO 'allos'@'127.0.0.1'; GRANT ALL ON \`allos%\`.* TO 'allos'@'localhost';"
    echo "Database running on 127.0.0.1:$PORT" ;;
backup)
    # A copy of the data and the uploaded files. Keeps the last 7.
    B="$ROOT/storage/backups/$(date +%Y-%m-%d_%H%M%S)"
    mkdir -p "$B"; chmod 700 "$ROOT/storage/backups"
    "$X/bin/mysqldump" --no-defaults --socket="$SOCK" -uroot --single-transaction allos | gzip >"$B/database.sql.gz"
    tar -czf "$B/files.tar.gz" -C "$ROOT/storage/app" .
    ls -1d "$ROOT"/storage/backups/*/ | head -n -7 | xargs -r rm -r
    echo "Saved in $B" ;;
restore)
    [ -f "${2:-}/database.sql.gz" ] || { echo "Usage: scripts/db.sh restore storage/backups/<date>"; exit 2; }
    read -rp "This replaces the current data with the copy in $2. Type yes to continue: " ok; [ "$ok" = yes ] || exit 1
    gunzip -c "$2/database.sql.gz" | "$X/bin/mysql" --no-defaults --socket="$SOCK" -uroot allos
    tar -xzf "$2/files.tar.gz" -C "$ROOT/storage/app"
    echo "Restored" ;;
stop) "$X/bin/mysqladmin" --no-defaults --socket="$SOCK" -uroot shutdown && echo "Database stopped" ;;
status) if running; then echo running; else echo stopped; exit 1; fi ;;
*) echo "Usage: scripts/db.sh start|stop|status|backup|restore"; exit 2 ;;
esac
