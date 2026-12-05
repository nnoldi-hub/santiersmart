#!/usr/bin/env bash
#
# SiteSupply – instalare / actualizare (macOS, Linux, Git Bash pe Windows)
#
#   bash install.sh                 → instalează în ./sitesupply (sau actualizează dacă există)
#   bash install.sh ../proiect      → alt folder
#   bash install.sh sitesupply --fresh   → reface baza de date de la zero, cu date demo
#
set -euo pipefail

HERE="$(cd "$(dirname "$0")" && pwd)"
DIR="${1:-sitesupply}"
FRESH="${2:-}"

step() { printf "\n\033[1;33m▶ %s\033[0m\n" "$1"; }
fail() { printf "\033[1;31m✖ %s\033[0m\n" "$1"; exit 1; }

for cmd in php composer npm; do
    command -v "$cmd" >/dev/null 2>&1 || fail "Lipsește '$cmd'. Instalează PHP 8.3+, Composer și Node.js 20+ (sau Laravel Herd)."
done

php -r 'exit(version_compare(PHP_VERSION, "8.2.0", ">=") ? 0 : 1);' || fail "Ai nevoie de PHP 8.2 sau mai nou."

NEW_INSTALL=0
if [ ! -f "$DIR/artisan" ]; then
    step "Creez proiectul Laravel 12 în '$DIR'"
    composer create-project laravel/laravel "$DIR" "12.*" --no-interaction
    NEW_INSTALL=1
fi

cd "$DIR"

step "Instalez pachetele PHP (Livewire, PhpSpreadsheet, DomPDF, Larastan)"
composer require "livewire/livewire:3.*" phpoffice/phpspreadsheet barryvdh/laravel-dompdf --no-interaction
composer require --dev "larastan/larastan:3.*" --no-interaction

step "Copiez codul SiteSupply"
cp -R "$HERE/overlay/." .

step "Configurez .env"
set_env() {
    if grep -q "^$1=" .env; then
        sed -i.bak "s|^$1=.*|$1=$2|" .env && rm -f .env.bak
    else
        echo "$1=$2" >> .env
    fi
}
set_env APP_NAME SiteSupply
set_env APP_LOCALE ro
set_env APP_FALLBACK_LOCALE en
set_env APP_FAKER_LOCALE ro_RO
set_env MAIL_MAILER log
set_env QUEUE_CONNECTION sync
grep -q '^SITESUPPLY_OCR_DRIVER=' .env || printf '\n# OCR avize: none | demo | azure\nSITESUPPLY_OCR_DRIVER=demo\nAZURE_DI_ENDPOINT=\nAZURE_DI_KEY=\n' >> .env
[ -f database/database.sqlite ] || touch database/database.sqlite

composer dump-autoload --quiet
php artisan optimize:clear >/dev/null

if [ "$NEW_INSTALL" = "1" ] || [ "$FRESH" = "--fresh" ]; then
    step "Creez baza de date cu date demo"
    php artisan migrate:fresh --seed --force
else
    step "Rulez migrările noi"
    php artisan migrate --force
fi

step "Compilez interfața (Tailwind + Vite)"
npm install
npm run build

step "Rulez testele"
php artisan test

printf "\n\033[1;32m✔ Gata.\033[0m Pornește aplicația cu:\n\n    cd %s && composer run dev\n\napoi deschide http://localhost:8000  (cont: admin@demo.ro / password)\n\n" "$DIR"
