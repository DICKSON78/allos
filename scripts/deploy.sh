#!/usr/bin/env bash
# Puts the last commit on the server. Usage: scripts/deploy.sh | scripts/deploy.sh rollback
# Everything is built here, because a shared server has no Node. Settings are in the file .deploy.
set -euo pipefail
cd "$(dirname "$0")/.."
ROOT="$PWD"
[ -f .deploy ] || { echo "Copy .deploy.example to .deploy and fill it in."; exit 2; }
# shellcheck disable=SC1091
. ./.deploy
SSH=(ssh -i "$DEPLOY_KEY" -o IdentitiesOnly=yes -o BatchMode=yes -p "$DEPLOY_PORT")
# The part that runs on the server gets these names in front.
remote() { { printf 'set -euo pipefail\nH=%q; PUB=%q; PHP=%q; R=%q\n' "$DEPLOY_HOME" "$DEPLOY_PUBLIC" "$DEPLOY_PHP" "${RELEASE:-}"; cat; } | "${SSH[@]}" "$DEPLOY_SSH" bash -s; }

publish() {
    remote <<'R'
ln -sfn "releases/$R" "$H/current.new" && mv -T "$H/current.new" "$H/current"
cd "$H/current"
# The public folder of the domain keeps its own files, such as the ones for the certificate.
find "$PUB" -maxdepth 1 -type l -delete
for f in public/*; do n="$(basename "$f")"; [ "$n" = index.php ] || ln -sfn "$H/current/public/$n" "$PUB/$n"; done
# The full name of the release, so that PHP does not keep the files of the old one in memory.
printf "<?php\n\nrequire '%s/releases/%s/public/index.php';\n" "$H" "$R" >"$PUB/index.php"
{ printf '# Written by scripts/deploy.sh. PHP 8.3 for this site only.\n<IfModule mime_module>\n    AddHandler application/x-httpd-alt-php83___lsphp .php\n</IfModule>\n\n<IfModule mod_rewrite.c>\n    RewriteEngine On\n    RewriteCond %%{HTTPS} !=on\n    RewriteCond %%{REQUEST_URI} !^/\\.well-known/\n    RewriteRule ^ https://%%{HTTP_HOST}%%{REQUEST_URI} [L,R=301]\n    RewriteCond %%{HTTP_HOST} ^www\\.(.+)$ [NC]\n    RewriteRule ^ https://%%1%%{REQUEST_URI} [L,R=301]\n</IfModule>\n\n'; cat public/.htaccess; printf '\n<IfModule mod_headers.c>\n    <FilesMatch "\\.(js|css|woff2)$">\n        Header set Cache-Control "public, max-age=31536000, immutable"\n    </FilesMatch>\n    <FilesMatch "^sw\\.js$">\n        Header set Cache-Control "no-cache"\n    </FilesMatch>\n</IfModule>\n'; } >"$PUB/.htaccess"
R
}
healthy() { for _ in 1 2 3 4 5; do [ "$(curl -s -o /dev/null -w '%{http_code}' "$DEPLOY_URL/up")" = 200 ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$DEPLOY_URL/")" = 200 ] && [ "$(curl -s -o /dev/null -w '%{http_code}' "$DEPLOY_URL/build/manifest.json")" = 200 ] && return; sleep 2; done; return 1; }

if [ "${1:-}" = rollback ]; then
    RELEASE="$(remote <<<'cd "$H/releases"; ls -1d */ | tr -d / | grep -v -x "$(basename "$(readlink "$H/current")")" | sort | tail -1')"
    echo "Back to $RELEASE. The database keeps its new columns."
    publish; healthy && echo "Done." ; exit
fi

[ -z "$(git status --porcelain)" ] || { echo "Commit your changes first: only the last commit is sent."; exit 2; }
RELEASE="$(date +%Y%m%d%H%M%S)-$(git rev-parse --short HEAD)"
B="$ROOT/storage/deploy"
echo "Building $RELEASE"
rm -rf "$B/app"; mkdir -p "$B/app"
git archive HEAD | tar -x -C "$B/app"
rm -rf "$B/app"/{tests,docs,.github,scripts/php}
(cd "$B/app" && composer install --no-dev --classmap-authoritative --no-interaction --no-scripts --quiet) &
VITE_APP_NAME=Allos pnpm -s build >/dev/null 2>&1
wait $!
cp -r public/build "$B/app/public/build"

echo "Sending"
# The web server may pass through to the public files, and read nothing else.
remote <<<'[ -f "$H/shared/.env" ] || { echo "Make $H/shared/.env first."; exit 1; }; mkdir -p "$H/releases/$R" "$H/shared/storage"/{app/public,app/private,framework/cache/data,framework/sessions,framework/views,logs}; chmod 711 "$H" "$H/releases" "$H/shared" "$H/shared/storage" "$H/shared/storage/app"; chmod 755 "$H/shared/storage/app/public"; chmod 700 "$H/shared/storage"/{app/private,framework,logs}; chmod 600 "$H/shared/.env"'
LAST="$(remote <<<'readlink "$H/current" 2>/dev/null | xargs -r basename || true')"
rsync -a --delete ${LAST:+--link-dest="../$LAST/"} --exclude /storage -e "${SSH[*]}" "$B/app/" "$DEPLOY_SSH:$DEPLOY_HOME/releases/$RELEASE/"

echo "Preparing"
remote <<'R'
chmod 711 "$H/releases/$R"
cd "$H/releases/$R"
ln -s "$H/shared/storage" storage; ln -sfn "$H/shared/.env" .env; mkdir -p bootstrap/cache
rm -f public/storage; ln -s "$H/shared/storage/app/public" public/storage
"$PHP" artisan package:discover --quiet
# A copy of the data before its shape changes.
[ ! -e "$H/current" ] || "$PHP" artisan office:backup
"$PHP" artisan migrate --force
"$PHP" artisan config:cache --quiet; "$PHP" artisan route:cache --quiet; "$PHP" artisan view:cache --quiet; "$PHP" artisan event:cache --quiet
R
publish
if healthy; then
    remote <<<'cd "$H/releases" && ls -1d */ | sort | head -n -3 | xargs -r rm -rf; "$PHP" "$H/current/artisan" queue:restart --quiet'
    echo "Live: $DEPLOY_URL"
else
    echo "The site does not answer well."
    [ -z "$LAST" ] || { RELEASE="$LAST"; publish; echo "The release before it is back: $LAST"; }
    exit 1
fi
