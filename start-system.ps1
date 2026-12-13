# Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
# Module: Shared (all modules)
#
# Starts the TAR UMT Facility Booking System on this computer.
#   Window 1: website          http://127.0.0.1:8000  (what users open in the browser)
#   Window 2: module API server http://127.0.0.1:8001  (the website calls each module's web service here)
#   Window 3: scheduler        every minute: marks missed bookings as No-show, checks out bookings that
#                              have ended and completes checked-out bookings
# Close the three windows to stop the system. Every module-to-module call is recorded in storage\logs\webservice.log.
#
# Before it starts anything, it checks the setup from README.md: the PHP packages, the .env file, the app key,
# the web service tokens, the database server and the database tables.

$ErrorActionPreference = 'Stop'
$project = $PSScriptRoot
$artisan = Join-Path $project 'artisan'
$envFile = Join-Path $project '.env'
$php = if (Test-Path 'C:\xampp\php\php.exe') { 'C:\xampp\php\php.exe' } else { (Get-Command php -ErrorAction SilentlyContinue).Source }

function Stop-WithMessage([string] $message) {
    Write-Host ''
    Write-Host $message -ForegroundColor Red
    exit 1
}

function Test-Port([int] $port, [string] $hostName = '127.0.0.1') {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        return $client.ConnectAsync($hostName, $port).Wait(1000) -and $client.Connected
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

function Get-EnvValue([string] $name, [string] $default = '') {
    $line = Get-Content -LiteralPath $envFile | Where-Object { $_ -match "^\s*$name\s*=" } | Select-Object -Last 1
    if (-not $line) {
        return $default
    }

    $value = ($line -replace "^\s*$name\s*=", '').Trim().Trim('"').Trim("'")
    if ($value -eq '') {
        return $default
    }

    return $value
}

if (-not $php) {
    Stop-WithMessage 'PHP was not found. Install XAMPP (C:\xampp\php\php.exe) or add php to PATH.'
}

if (-not (Test-Path (Join-Path $project 'vendor\autoload.php'))) {
    Stop-WithMessage "The PHP packages are not installed. In the project folder run 'composer install' (README step 1), then run this again."
}

if (-not (Test-Path $envFile)) {
    Stop-WithMessage "There is no .env file. In the project folder run 'Copy-Item .env.example .env' and 'php artisan key:generate', then fill in the tokens and the database account (README steps 2 to 4)."
}

if ((Get-EnvValue 'APP_KEY') -eq '') {
    Stop-WithMessage "APP_KEY in .env is empty. In the project folder run 'php artisan key:generate' (README step 2), then run this again."
}

$tokenNames = 'FACILITY_SERVICE_TOKEN', 'BOOKING_SERVICE_TOKEN', 'BOOKING_ATTENDANCE_TOKEN', 'ATTENDANCE_REPORTS_TOKEN', 'BOOKING_REPORTS_TOKEN'
$emptyTokens = @($tokenNames | Where-Object { (Get-EnvValue $_) -eq '' })
if ($emptyTokens.Count -gt 0) {
    Stop-WithMessage "These tokens in .env are empty, so the modules cannot call each other: $($emptyTokens -join ', '). Give each one a random value (README step 3), then run this again."
}

$dbConnection = Get-EnvValue 'DB_CONNECTION' 'mysql'
if ($dbConnection -in 'mysql', 'mariadb') {
    $dbHost = Get-EnvValue 'DB_HOST' '127.0.0.1'
    $dbPort = Get-EnvValue 'DB_PORT' '3306'
    if (-not (Test-Port ([int] $dbPort) $dbHost)) {
        Stop-WithMessage "MySQL is not running on $($dbHost):$dbPort (DB_HOST and DB_PORT in .env). Start it from the XAMPP Control Panel, or press Win + R, type services.msc and start the MySQL service (MySQL84), then run this again."
    }
}

# migrate:status exits with 3 when migrations are pending and with 1 when it cannot read the database.
$migrationStatus = & $php $artisan migrate:status --pending=3 --no-interaction
$migrationExitCode = $LASTEXITCODE
if ($migrationExitCode -eq 3) {
    Write-Host ''
    Write-Host 'The database is missing changes that this version of the system needs:' -ForegroundColor Yellow
    $migrationStatus | Where-Object { $_ -match 'Pending' } | ForEach-Object { Write-Host "  $($_.Trim())" }
    $answer = "$(Read-Host "Apply them now with 'php artisan migrate'? (Y/N)")".Trim()
    if ($answer -notmatch '^y') {
        Stop-WithMessage "The system was not started. Run 'php artisan migrate' in the project folder, then run this again."
    }

    & $php $artisan migrate --force --no-interaction
    if ($LASTEXITCODE -ne 0) {
        Stop-WithMessage "'php artisan migrate' failed. Read the error above, fix it, then run this again."
    }
} elseif ($migrationExitCode -ne 0) {
    $migrationStatus | Where-Object { "$_".Trim() -ne '' } | Select-Object -First 2 | ForEach-Object { Write-Host "  $("$_".Trim())" }
    Stop-WithMessage "Could not read the database tables. Check DB_DATABASE, DB_USERNAME and DB_PASSWORD in .env, and create the tables (README steps 4 and 5), then run this again."
}

foreach ($port in 8000, 8001) {
    $listener = Get-NetTCPConnection -LocalPort $port -State Listen -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($listener) {
        $owner = Get-Process -Id $listener.OwningProcess -ErrorAction SilentlyContinue
        Stop-WithMessage "Port $port is already used by '$($owner.ProcessName)' (process $($listener.OwningProcess)). Close that program or its window, then run this again."
    }
}

$windows = @(
    @{ Title = 'TAR UMT - Website (port 8000)'; Command = "& '$php' artisan serve --host=127.0.0.1 --port=8000" },
    @{ Title = 'TAR UMT - Module API server (port 8001)'; Command = "& '$php' artisan serve --host=127.0.0.1 --port=8001" },
    @{ Title = 'TAR UMT - Attendance scheduler (no-shows, check-outs)'; Command = "& '$php' artisan schedule:work" }
)

foreach ($window in $windows) {
    $command = "`$host.UI.RawUI.WindowTitle = '$($window.Title)'; $($window.Command)"
    Start-Process powershell.exe -WorkingDirectory $project -ArgumentList '-NoExit', '-NoProfile', '-Command', $command
}

Write-Host 'Starting the website and the module API server (the first start can take about a minute)' -NoNewline
$deadline = (Get-Date).AddSeconds(120)
while ((Get-Date) -lt $deadline -and -not ((Test-Port 8000) -and (Test-Port 8001))) {
    Write-Host '.' -NoNewline
    Start-Sleep -Seconds 1
}
Write-Host ''

$notStarted = @(8000, 8001 | Where-Object { -not (Test-Port $_) })
if ($notStarted.Count -gt 0) {
    Stop-WithMessage "Port $($notStarted -join ' and ') did not start within 2 minutes. Check the 'TAR UMT' windows for errors."
}

Write-Host ''
Write-Host 'The system is running.' -ForegroundColor Green
Write-Host '  Website:            http://127.0.0.1:8000/facilities'
Write-Host '  Module API server:  http://127.0.0.1:8001/api/v1/...'
Write-Host '  Web service log:    storage\logs\webservice.log'
Write-Host ''
Write-Host 'Keep the three new windows open while you use the system.'
Start-Process 'http://127.0.0.1:8000/facilities'
