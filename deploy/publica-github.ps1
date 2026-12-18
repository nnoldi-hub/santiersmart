# SiteSupply – urcă proiectul pe GitHub (prima dată și la fiecare actualizare)
#
#   powershell -ExecutionPolicy Bypass -File deploy\publica-github.ps1
#   powershell -ExecutionPolicy Bypass -File deploy\publica-github.ps1 -Mesaj "Etapa 7"
#
# Marchează automat versiunea din fișierul VERSION ca tag Git (ex. v1.0.0), o singură dată.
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
# scoate din Git (nu de pe disc) ce n-ar fi trebuit urcat: copii locale de .env, amprente de date, foldere de instalare
foreach ($p in @(".env.copie", "inainte.json", "sitesupply", "sitesupply-etapa-7.1.1")) {
    if (git ls-files -- $p) { Run git @("rm", "-r", "-q", "--cached", "--", $p) }
}
Get-ChildItem -Directory -Filter "sitesupply-*" -ErrorAction SilentlyContinue | ForEach-Object {
    if (git ls-files -- $_.Name) { Run git @("rm", "-r", "-q", "--cached", "--", $_.Name) }
}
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

# Versiunea (fișierul VERSION): fiecare versiune nouă primește un tag v<versiune>, la care se poate reveni oricând
$ver = if (Test-Path "VERSION") { (Get-Content "VERSION" -Raw).Trim() } else { "" }
if ($ver) {
    $tag = "v$ver"
    if (-not (git tag -l $tag)) {
        Step "Marchez versiunea $tag"
        Run git @("tag", "-a", $tag, "-m", "SiteSupply $tag")
        Run git @("push", "origin", $tag)
    } else {
        Write-Host "Versiunea $tag e deja marcată (pentru o versiune nouă se schimbă fișierul VERSION)." -ForegroundColor DarkGray
    }
}

Write-Host "`nGata. Pe server rulează:  bash deploy/server-deploy.sh   (sau o versiune anume: bash deploy/server-deploy.sh $tag)" -ForegroundColor Green
