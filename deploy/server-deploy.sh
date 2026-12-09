#!/usr/bin/env bash
# SiteSupply – actualizare pe server (Hostico / cPanel), din folderul proiectului:
#   bash deploy/server-deploy.sh            → aduce ultima versiune de pe GitHub și o pune în funcțiune
#   bash deploy/server-deploy.sh v1.0.0     → trece la o versiune anume (sau înapoi la una mai veche)
#   bash deploy/server-deploy.sh --first    → prima instalare (cheie aplicație, tabele)
# Altă versiune de PHP:  PHP=/opt/cpanel/ea-php83/root/usr/bin/php bash deploy/server-deploy.sh
set -euo pipefail

cd "$(dirname "$0")/.."
PHP="${PHP:-php}"
FIRST=0; [ "${1:-}" = "--first" ] && FIRST=1
VERSION_TAG=""; case "${1:-}" in v[0-9]*) VERSION_TAG="$1" ;; esac

step() { printf '\n\033[1;33m> %s\033[0m\n' "$1"; }

"$PHP" -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' \
  || { echo "PHP $("$PHP" -r 'echo PHP_VERSION;') e prea vechi. În cPanel → Select PHP Version alege 8.3 sau rulează cu PHP=/opt/cpanel/ea-php83/root/usr/bin/php"; exit 1; }

# Composer: cel de pe server sau unul local în ~/bin.
# Rulează cu „-d disable_functions=”: pe Hostico escapeshellarg/proc_open sunt dezactivate, iar Composer are nevoie de ele.
NOLIMIT=(-d disable_functions= -d memory_limit=1G)
if [ -f "$HOME/bin/composer" ]; then
  COMPOSER=("$PHP" "${NOLIMIT[@]}" "$HOME/bin/composer")
elif command -v composer >/dev/null 2>&1; then
  COMPOSER=("$PHP" "${NOLIMIT[@]}" "$(command -v composer)")
elif [ -x /opt/cpanel/composer/bin/composer ]; then
  COMPOSER=("$PHP" "${NOLIMIT[@]}" /opt/cpanel/composer/bin/composer)
else
  if [ ! -f "$HOME/bin/composer.phar" ]; then
    step "Instalez Composer în ~/bin"
    mkdir -p "$HOME/bin"
    curl -sS https://getcomposer.org/installer | "$PHP" -- --install-dir="$HOME/bin" --filename=composer.phar
  fi
  COMPOSER=("$PHP" "${NOLIMIT[@]}" "$HOME/bin/composer.phar")
fi

if [ "$FIRST" -eq 0 ] && [ -d .git ]; then
  step "Aduc ultima versiune de pe GitHub"
  "$PHP" artisan down --retry=30 || true
  trap '"$PHP" artisan up || true' EXIT
  git checkout -- . 2>/dev/null || true   # renunță la modificările manuale de pe server (codul vine din GitHub)
  if [ -n "$VERSION_TAG" ]; then
    git fetch --tags --force
    git rev-parse -q --verify "refs/tags/$VERSION_TAG" >/dev/null || { echo "Versiunea $VERSION_TAG nu există pe GitHub."; exit 1; }
    git checkout -q "$VERSION_TAG"
    echo "Fixat pe versiunea $VERSION_TAG. Pentru ultima versiune: bash deploy/server-deploy.sh"
  else
    git symbolic-ref -q HEAD >/dev/null || git checkout -q main   # ieșire de pe o versiune fixată
    git pull --ff-only
  fi
fi

[ -f .env ] || { echo "Lipsește .env. Copiază .env.hostico.example ca .env și completează-l (vezi DEPLOY-HOSTICO.md)."; exit 1; }
[ -f public/build/manifest.json ] || { echo "Lipsește public/build. Rulează local 'npm run build' și urcă pe GitHub (deploy\\publica-github.ps1)."; exit 1; }

step "Instalez pachetele PHP (fără cele de dezvoltare)"
"${COMPOSER[@]}" install --no-dev --optimize-autoloader --no-interaction --no-progress

if [ "$FIRST" -eq 1 ] && ! grep -q '^APP_KEY=base64' .env; then
  step "Generez cheia aplicației"
  "$PHP" artisan key:generate --force
fi

if [ "$FIRST" -eq 0 ] && "$PHP" artisan list --raw 2>/dev/null | grep -q '^sitesupply:backup'; then
  step "Copie de siguranță a bazei de date înainte de actualizare"
  "$PHP" artisan sitesupply:backup || echo "Atenție: backup-ul nu a reușit (continui)."
fi

step "Actualizez baza de date"
"$PHP" artisan migrate --force

step "Optimizez"
"$PHP" artisan optimize:clear >/dev/null
"$PHP" artisan optimize
"$PHP" artisan view:cache

chmod -R ug+rwX storage bootstrap/cache

step "Gata – versiunea $(cat VERSION 2>/dev/null || echo '?')"
if [ "$FIRST" -eq 1 ]; then
  echo "Creează firma și administratorul:  $PHP artisan sitesupply:create-tenant"
fi
