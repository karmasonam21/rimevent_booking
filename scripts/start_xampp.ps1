$ErrorActionPreference = 'Stop'

$apacheStart = 'C:\xampp\apache_start.bat'
$mysqlStart = 'C:\xampp\mysql_start.bat'
$mysqlAdmin = 'C:\xampp\mysql\bin\mysqladmin.exe'

function Test-ApacheRunning {
    $connections = Get-NetTCPConnection -LocalPort 80 -ErrorAction SilentlyContinue
    return ($connections | Where-Object { $_.State -eq 'Listen' }).Count -gt 0
}

function Test-MySqlRunning {
    cmd /c "`"$mysqlAdmin`" ping --user=root --host=127.0.0.1 --port=3306 >nul 2>nul"
    return $LASTEXITCODE -eq 0
}

function Wait-ForMySql {
    param([int] $TimeoutSeconds = 20)

    $deadline = (Get-Date).AddSeconds($TimeoutSeconds)
    do {
        if (Test-MySqlRunning) {
            return $true
        }
        Start-Sleep -Seconds 1
    } while ((Get-Date) -lt $deadline)

    return $false
}

if (-not (Test-ApacheRunning)) {
    Write-Host 'Starting Apache...'
    cmd /c $apacheStart
} else {
    Write-Host 'Apache is already running.'
}

if (-not (Test-MySqlRunning)) {
    Write-Host 'Starting MySQL...'
    Start-Process -FilePath 'cmd.exe' -ArgumentList '/c', $mysqlStart -WindowStyle Hidden
} else {
    Write-Host 'MySQL is already running.'
}

Start-Sleep -Seconds 3

if (-not (Test-ApacheRunning)) {
    throw 'Apache did not start successfully.'
}

if (-not (Wait-ForMySql)) {
    throw 'MySQL did not start successfully.'
}

Write-Host 'XAMPP services are up.'
