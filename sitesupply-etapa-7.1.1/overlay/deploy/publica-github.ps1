# SiteSupply – urcă proiectul pe GitHub (prima dată și la fiecare actualizare)
#
#   powershell -ExecutionPolicy Bypass -File deploy\publica-github.ps1
#   powershell -ExecutionPolicy Bypass -File deploy\publica-github.ps1 -Mesaj "Etapa 7"
#
# Rulează din folderul proiectului (cel cu fișierul artisan).

param(
    [string]$Mesaj = "",
    [string]$Repo = "https://github.com/nnoldi-hub/santiersmart.git"
)

$ErrorActionPreference = "Stop"
function Step($msg) { Write-Host "`n> $msg" -ForegroundColor Yellow }
function Run($exe, [string[]]$params) {
    & $exe @params
    if ($LASTEXITCODE -ne 0) { throw "Comanda a eșuat: $exe $($params -join ' ')" }
}

if (-not (Test-Path "artisan")) { throw "Rulează scriptul din folderul proiectului (cel cu fișierul artisan)." }
if (-not (Get-Command git -ErrorAction SilentlyContinue)) { throw "Lipsește Git. Instalează-l de pe git-scm.com, apoi redeschide VS Code." }

Step "Compilez interfața (npm run build)"
Run npm @("run", "build")

if (-not (Test-Path ".git")) {
    Step "Inițializez Git"
    Run git @("init", "-b", "main")
    Run git @("remote", "add", "origin", $Repo)
}

if (-not (git config user.email)) {
    $email = Read-Host "Emailul contului GitHub"
    $name = Read-Host "Numele tău"
    Run git @("config", "user.email", $email)
    Run git @("config", "user.name", $name)
}

Step "Pregătesc fișierele"
Run git @("add", "-A")

# Siguranță: datele secrete nu au voie să ajungă pe GitHub
$secret = git diff --cached --name-only | Where-Object { $_ -match '(^|/)\.env$' -or $_ -match '^vendor/' -or $_ -match '\.sqlite$' -or $_ -match '^node_modules/' }
if ($secret) {
    Run git @("reset", "-q")
    throw "Oprit: fișiere care NU trebuie urcate ($($secret -join ', ')). Verifică .gitignore."
}

if (-not (git diff --cached --name-only)) {
    Write-Host "Nimic nou de urcat." -ForegroundColor Green
} else {
    if (-not $Mesaj) { $Mesaj = "Actualizare " + (Get-Date -Format "yyyy-MM-dd HH:mm") }
    Run git @("commit", "-q", "-m", $Mesaj)
}

Step "Urc pe GitHub"
Run git @("push", "-u", "origin", "main")

Write-Host "`nGata. Pe server rulează:  bash deploy/server-deploy.sh" -ForegroundColor Green
