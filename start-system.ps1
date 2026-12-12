# Author: Alvin Tey, Goh Jia Zhe, Chan Soon Kit, Wilson Tey
# Module: Shared (all modules)
#
# Starts the TAR UMT Facility Booking System on this computer.
#   Window 1: website          http://127.0.0.1:8000  (what users open in the browser)
#   Window 2: module API server http://127.0.0.1:8001  (the website calls each module's web service here)
#   Window 3: scheduler        marks missed bookings as No-show every minute
# Close the three windows to stop the system. Every module-to-module call is recorded in storage\logs\webservice.log.

$ErrorActionPreference = 'Stop'
$project = $PSScriptRoot
$php = if (Test-Path 'C:\xampp\php\php.exe') { 'C:\xampp\php\php.exe' } else { (Get-Command php -ErrorAction SilentlyContinue).Source }

function Stop-WithMessage([string] $message) {
    Write-Host ''
    Write-Host $message -ForegroundColor Red
    exit 1
}

function Test-Port([int] $port) {
    $client = New-Object System.Net.Sockets.TcpClient
    try {
        return $client.ConnectAsync('127.0.0.1', $port).Wait(1000) -and $client.Connected
    } catch {
        return $false
    } finally {
        $client.Dispose()
    }
}

if (-not $php) {
    Stop-WithMessage 'PHP was not found. Install XAMPP (C:\xampp\php\php.exe) or add php to PATH.'
}

if (-not (Test-Port 3306)) {
    Stop-WithMessage 'MySQL is not running on port 3306. Start it from the XAMPP Control Panel, or press Win + R, type services.msc and start the MySQL service (MySQL84), then run this again.'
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
