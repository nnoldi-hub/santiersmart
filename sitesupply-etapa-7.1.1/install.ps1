# SiteSupply – instalare / actualizare (Windows PowerShell)
#
#   powershell -ExecutionPolicy Bypass -File install.ps1
#   powershell -ExecutionPolicy Bypass -File install.ps1 -Dir ..\proiect
#   powershell -ExecutionPolicy Bypass -File install.ps1 -Fresh     (reface baza de date cu date demo)

param(
    [string]$Dir = "sitesupply",
    [switch]$Fresh
)

$ErrorActionPreference = "Stop"
$Here = Split-Path -Parent $MyInvocation.MyCommand.Path

function Step($msg) { Write-Host "`n> $msg" -ForegroundColor Yellow }
function Run($exe, [string[]]$params) {
    & $exe @params
    if ($LASTEXITCODE -ne 0) { throw "Comanda a eșuat: $exe $($params -join ' ')" }
}

foreach ($cmd in @("php", "composer", "npm")) {
    if (-not (Get-Command $cmd -ErrorAction SilentlyContinue)) {
        throw "Lipsește '$cmd'. Instalează Laravel Herd (herd.laravel.com) sau PHP 8.3+, Composer și Node.js 20+."
    }
}

$NewInstall = $false
if (-not (Test-Path (Join-Path $Dir "artisan"))) {
    Step "Creez proiectul Laravel 12 în '$Dir'"
    Run composer @("create-project", "laravel/laravel", $Dir, "12.*", "--no-interaction")
    $NewInstall = $true
}

Push-Location $Dir
try {
    Step "Instalez pachetele PHP (Livewire, PhpSpreadsheet, DomPDF, Larastan)"
    Run composer @("require", "livewire/livewire:3.*", "phpoffice/phpspreadsheet", "barryvdh/laravel-dompdf", "--no-interaction")
    Run composer @("require", "--dev", "larastan/larastan:3.*", "--no-interaction")

    Step "Copiez codul SiteSupply"
    Get-ChildItem -Path (Join-Path $Here "overlay") -Force | Copy-Item -Destination . -Recurse -Force

    Step "Configurez .env"
    $envFile = Get-Content .env -Raw -Encoding UTF8
    $values = @{ APP_NAME = "SiteSupply"; APP_LOCALE = "ro"; APP_FALLBACK_LOCALE = "en"; APP_FAKER_LOCALE = "ro_RO"; MAIL_MAILER = "log"; QUEUE_CONNECTION = "sync" }
    foreach ($key in $values.Keys) {
        if ($envFile -match "(?m)^$key=") { $envFile = $envFile -replace "(?m)^$key=.*$", "$key=$($values[$key])" }
        else { $envFile += "`n$key=$($values[$key])" }
    }
    if ($envFile -notmatch "(?m)^SITESUPPLY_OCR_DRIVER=") {
        $envFile += "`n# OCR avize: none | demo | azure`nSITESUPPLY_OCR_DRIVER=demo`nAZURE_DI_ENDPOINT=`nAZURE_DI_KEY=`n"
    }
    [System.IO.File]::WriteAllText((Join-Path (Get-Location) ".env"), $envFile, (New-Object System.Text.UTF8Encoding $false))
    if (-not (Test-Path "database\database.sqlite")) { New-Item "database\database.sqlite" -ItemType File | Out-Null }

    Run composer @("dump-autoload", "--quiet")
    Run php @("artisan", "optimize:clear")

    if ($NewInstall -or $Fresh) {
        Step "Creez baza de date cu date demo"
        Run php @("artisan", "migrate:fresh", "--seed", "--force")
    } else {
        Step "Rulez migrările noi"
        Run php @("artisan", "migrate", "--force")
    }

    Step "Compilez interfața (Tailwind + Vite)"
    Run npm @("install")
    Run npm @("run", "build")

    Step "Rulez testele"
    Run php @("artisan", "test")

    Write-Host "`nGata. Pornește aplicația cu:" -ForegroundColor Green
    Write-Host "    cd $Dir"
    Write-Host "    php artisan serve      (terminal 1)"
    Write-Host "    npm run dev            (terminal 2)"
    Write-Host "apoi deschide http://localhost:8000  (cont: admin@demo.ro / password)"
    Write-Host "Cu Laravel Herd: adaugă folderul în Herd și deschide http://$((Split-Path $Dir -Leaf)).test`n"
}
finally {
    Pop-Location
}
