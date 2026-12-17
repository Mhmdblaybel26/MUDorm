# MU Dorm installer (Windows + WampServer). Start it with INSTALL.bat.
#
# It copies BACKEND to <www>\MU-Dorm-Backend and FRONTEND to <www>\mudorm,
# creates the MySQL database and its tables, makes the storage link and creates
# the administrator account. It never deletes or overwrites anything: a folder
# that is already there is left as it is, and it is safe to run it again.
param(
    [string]$WwwRoot,          # WAMP's www folder (found automatically)
    [string]$CredentialsFile,  # where the administrator's first sign-in details are saved
    [switch]$NoBrowser         # do not open the sign-in page at the end
)

$ErrorActionPreference = 'Stop'

function Write-Step([string]$Text) { Write-Host ''; Write-Host "== $Text" -ForegroundColor Cyan }
function Write-Ok([string]$Text) { Write-Host "   $Text" -ForegroundColor Green }
function Write-Note([string]$Text) { Write-Host "   $Text" -ForegroundColor Yellow }
function Stop-Install([string]$Text) {
    Write-Host ''
    Write-Host $Text -ForegroundColor Red
    exit 1
}

$backendSource = $PSScriptRoot
$projectFolder = Split-Path -Parent $backendSource

# ---------------------------------------------------------------- 1. WampServer
Write-Step 'Looking for WampServer'
$wamp = $null
if ($WwwRoot) {
    $wamp = Split-Path -Parent $WwwRoot
} else {
    foreach ($drive in 'C', 'D', 'E') {
        foreach ($name in 'wamp64', 'wamp') {
            if (-not $wamp -and (Test-Path "${drive}:\$name\www")) { $wamp = "${drive}:\$name" }
        }
    }
    if (-not $wamp) {
        Stop-Install 'WampServer was not found (C:\wamp64 or C:\wamp). Install WampServer, then run INSTALL.bat again.'
    }
    $WwwRoot = Join-Path $wamp 'www'
}
Write-Ok "www folder: $WwwRoot"

# ---------------------------------------------------------------- 2. PHP 8.4 or newer
Write-Step 'Looking for PHP 8.4 or newer'
$phpExe = $null
foreach ($dir in @("$wamp\bin\php", 'C:\wamp64\bin\php', 'C:\wamp\bin\php') | Select-Object -Unique) {
    if ($phpExe -or -not (Test-Path $dir)) { continue }
    $best = Get-ChildItem $dir -Directory |
        Where-Object { $_.Name -match '^php\d+\.\d+\.\d+$' -and (Test-Path (Join-Path $_.FullName 'php.exe')) } |
        Where-Object { [version]$_.Name.Substring(3) -ge [version]'8.4.1' } |
        Sort-Object { [version]$_.Name.Substring(3) } |
        Select-Object -First 1
    if ($best) { $phpExe = Join-Path $best.FullName 'php.exe' }
}
if (-not $phpExe) {
    Stop-Install ('MU Dorm needs PHP 8.4 or newer, and this WampServer has no such version.' +
        [Environment]::NewLine + 'Add PHP 8.4 to WampServer (wampserver.aviatechno.net, "PHP" add-ons), then run INSTALL.bat again.')
}
Write-Ok "PHP: $phpExe"

# ---------------------------------------------------------------- 3. Copy the two folders
Write-Step 'Putting the website in WampServer'
function Copy-Folder([string]$From, [string]$To, [string]$Label) {
    if ($From -and (Resolve-Path $From).Path.TrimEnd('\') -ieq $To.TrimEnd('\')) {
        Write-Ok ('{0} is already in place: {1}' -f $Label, $To)
        return
    }
    if (Test-Path $To) {
        Write-Note ('{0}: {1} already exists, so it was left as it is.' -f $Label, $To)
        return
    }
    if (-not $From) {
        Write-Note ('{0} was not found next to BACKEND. Copy the FRONTEND folder to {1} yourself.' -f $Label, $To)
        return
    }
    & robocopy.exe $From $To /E /NFL /NDL /NJH /NJS /NP | Out-Null
    if ($LASTEXITCODE -ge 8) { Stop-Install ('Copying {0} to {1} failed.' -f $Label, $To) }
    Write-Ok ('{0} copied to {1}' -f $Label, $To)
}

$app = Join-Path $WwwRoot 'MU-Dorm-Backend'
$site = Join-Path $WwwRoot 'mudorm'
$frontendSource = $null
foreach ($name in 'FRONTEND', 'mudorm') {
    $candidate = Join-Path $projectFolder $name
    if (-not $frontendSource -and (Test-Path (Join-Path $candidate 'login'))) { $frontendSource = $candidate }
}
Copy-Folder $backendSource $app 'BACKEND (the server)'
Copy-Folder $frontendSource $site 'FRONTEND (the website)'

# ---------------------------------------------------------------- 4. MySQL
Write-Step 'Checking MySQL'
$envFile = Join-Path $app '.env'
if (-not (Test-Path $envFile)) { Stop-Install "The settings file $envFile is missing." }
$settings = @{}
foreach ($line in Get-Content $envFile) {
    if ($line -match '^\s*([A-Z0-9_]+)\s*=\s*(.*)$') { $settings[$Matches[1]] = $Matches[2].Trim().Trim('"') }
}
$dbHost = $settings['DB_HOST']
$dbPort = [int]$settings['DB_PORT']
$dbName = if ($env:DB_DATABASE) { $env:DB_DATABASE } else { $settings['DB_DATABASE'] }
$dbUser = $settings['DB_USERNAME']
$dbPass = $settings['DB_PASSWORD']

function Test-Port([string]$Address, [int]$Port) {
    $client = New-Object Net.Sockets.TcpClient
    try {
        $attempt = $client.BeginConnect($Address, $Port, $null, $null)
        return ($attempt.AsyncWaitHandle.WaitOne(1500) -and $client.Connected)
    } catch { return $false } finally { $client.Close() }
}

if (-not (Test-Port $dbHost $dbPort)) {
    $other = 3306, 3307, 3308 | Where-Object { $_ -ne $dbPort -and (Test-Port $dbHost $_) } | Select-Object -First 1
    if (-not $other) {
        Stop-Install 'MySQL is not running. Start WampServer, wait until its icon turns green, then run INSTALL.bat again.'
    }
    $text = [IO.File]::ReadAllText($envFile) -replace '(?m)^DB_PORT=.*$', "DB_PORT=$other"
    [IO.File]::WriteAllText($envFile, $text, (New-Object System.Text.UTF8Encoding($false)))
    Write-Note "MySQL answers on port $other, so DB_PORT in .env was set to $other."
    $dbPort = $other
}
Write-Ok "MySQL answers on ${dbHost}:$dbPort"

# ---------------------------------------------------------------- 5. The database
Write-Step "Creating the database $dbName"
$createDb = Join-Path $env:TEMP 'mudorm-create-database.php'
@'
<?php
try {
    $pdo = new PDO('mysql:host=' . getenv('MUDORM_DB_HOST') . ';port=' . getenv('MUDORM_DB_PORT'),
        getenv('MUDORM_DB_USER'), (string) getenv('MUDORM_DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $name = str_replace('`', '', getenv('MUDORM_DB_NAME'));
    $pdo->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    echo 'ok';
} catch (Throwable $e) {
    echo $e->getMessage();
    exit(1);
}
'@ | Set-Content -Path $createDb -Encoding ASCII
$env:MUDORM_DB_HOST = $dbHost; $env:MUDORM_DB_PORT = $dbPort; $env:MUDORM_DB_NAME = $dbName
$env:MUDORM_DB_USER = $dbUser; $env:MUDORM_DB_PASS = $dbPass
$result = & $phpExe $createDb
$createExit = $LASTEXITCODE
Remove-Item $createDb -Force
foreach ($n in 'HOST', 'PORT', 'NAME', 'USER', 'PASS') { Remove-Item "Env:MUDORM_DB_$n" -ErrorAction SilentlyContinue }
if ($createExit -ne 0) {
    Stop-Install ("MySQL refused: $result" + [Environment]::NewLine +
        "Check DB_USERNAME and DB_PASSWORD in $envFile (WampServer's default is root with no password).")
}
Write-Ok "Database $dbName is ready (utf8mb4)"

# ---------------------------------------------------------------- 6. Tables, storage link, administrator
function Invoke-Artisan([string[]]$Arguments) {
    $previous = $ErrorActionPreference
    $ErrorActionPreference = 'Continue'
    try {
        Push-Location $app
        $output = & $phpExe artisan @Arguments --no-ansi --no-interaction 2>&1 | ForEach-Object { "$_" }
        $script:artisanExit = $LASTEXITCODE
    } finally {
        Pop-Location
        $ErrorActionPreference = $previous
    }
    return $output
}

Write-Step 'Creating the tables'
Invoke-Artisan @('config:clear') | Out-Null
$output = Invoke-Artisan @('migrate', '--seed', '--force')
$output | Where-Object { $_.Trim() } | ForEach-Object { Write-Host "   $_" }
if ($artisanExit -ne 0) { Stop-Install 'Creating the tables failed (see the message above).' }
Write-Ok 'Tables ready (no sample data: the system starts empty)'

Write-Step 'Linking the photo folder'
Invoke-Artisan @('storage:link') | Out-Null
Write-Ok 'public/storage is linked'

Write-Step 'Creating the administrator account'
$output = Invoke-Artisan @('mudorm:create-admin')
$username = $null
$password = $null
foreach ($line in $output) {
    if (-not $username -and $line -match 'Username:\s*(\S+)') { $username = $Matches[1] }
    if (-not $password -and $line -match 'Password:\s*(\S+)') { $password = $Matches[1] }
}
if ($artisanExit -eq 0 -and $username -and $password) {
    if (-not $CredentialsFile) {
        $CredentialsFile = Join-Path ([Environment]::GetFolderPath('Desktop')) 'MU Dorm - administrator first sign-in.txt'
    }
    @(
        'MU Dorm - administrator first sign-in'
        ''
        'Sign-in page : http://localhost/mudorm/login/'
        "Username     : $username"
        "Password     : $password"
        ''
        'At the first sign-in a window asks for your full name, a personal username'
        'and a new password. After that these details stop working: delete this file.'
    ) | Set-Content -Path $CredentialsFile -Encoding UTF8
    Write-Host ''
    Write-Host '   Administrator first sign-in:' -ForegroundColor Green
    Write-Host "      Username: $username" -ForegroundColor White
    Write-Host "      Password: $password" -ForegroundColor White
    Write-Ok "Also saved in: $CredentialsFile"
} elseif (($output -join ' ') -match 'already exists') {
    Write-Note 'An administrator account already exists, so it was kept.'
    Write-Note "Forgot its details? In $app run:  `"$phpExe`" artisan mudorm:create-admin --reset"
} else {
    $output | Where-Object { $_.Trim() } | ForEach-Object { Write-Host "   $_" }
    Stop-Install 'Creating the administrator failed (see the message above).'
}

# ---------------------------------------------------------------- 7. Is the website answering?
Write-Step 'Checking the website'
$working = $true
foreach ($check in @(
        @{ Url = 'http://localhost/MU-Dorm-Backend/public/up'; Name = 'Server (Laravel)' },
        @{ Url = 'http://localhost/mudorm/'; Name = 'Website' })) {
    try {
        $response = Invoke-WebRequest -Uri $check.Url -UseBasicParsing -TimeoutSec 30
        Write-Ok ('{0}: {1} answers ({2})' -f $check.Name, $check.Url, $response.StatusCode)
    } catch {
        $working = $false
        Write-Note ('{0}: {1} does not answer correctly ({2})' -f $check.Name, $check.Url, $_.Exception.Message)
    }
}
if (-not $working) {
    Write-Host ''
    Write-Note 'What to check:'
    Write-Note ' - the WampServer icon is green;'
    Write-Note ' - Apache uses PHP 8.4 or newer: WampServer icon (left click) > PHP > Version > 8.4.x;'
    Write-Note ' - Apache module rewrite_module is on: WampServer icon > Apache > Apache modules.'
    Write-Note 'Then open http://localhost/mudorm/ again (no need to run INSTALL.bat again).'
}

Write-Host ''
Write-Host '== MU Dorm is installed.' -ForegroundColor Cyan
Write-Host '   Website : http://localhost/mudorm/'
Write-Host '   Sign in : http://localhost/mudorm/login/'
if ($working -and -not $NoBrowser) { Start-Process 'http://localhost/mudorm/login/' }
exit 0
