# Cong cu chan doan moi truong khong phu thuoc Python (chay tren moi may Windows PowerShell 5.1)
$ErrorActionPreference = "Continue"

$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path
$ApiRoot = Join-Path $ProjectRoot "python-api"
$WebRoot = Join-Path $ProjectRoot "web-php"
$VenvPython = Join-Path $ApiRoot ".venv\Scripts\python.exe"

Write-Host "=== CHAN DOAN MOI TRUONG SUBTITLE APP (WINDOWS POWERSHELL) ===" -ForegroundColor Cyan
Write-Host "Project Root : $ProjectRoot"

Write-Host "`n--- 1. Kiem tra Python 3.10-3.12 & .venv ---" -ForegroundColor Cyan
if (Test-Path $VenvPython) {
    $VenvVer = & $VenvPython --version 2>&1
    Write-Host "  .venv Python : [OK] $VenvPython ($VenvVer)" -ForegroundColor Green
} else {
    Write-Host "  .venv Python : [MISSING] Chua tao python-api\.venv" -ForegroundColor Yellow
}

$SystemPy = $null
foreach ($name in @("py", "python")) {
    $cmd = Get-Command $name -ErrorAction SilentlyContinue
    if ($cmd -and $cmd.Source) {
        $ver = & $cmd.Source --version 2>&1
        if ($LASTEXITCODE -eq 0 -and ($ver -match "Python\s+3\.")) {
            $SystemPy = "$($cmd.Source) ($ver)"
            break
        } elseif ($cmd.Source -like "*WindowsApps*") {
            Write-Host "  Windows Alias: [WARN] $($cmd.Source) la stub Microsoft Store (chua cai Python that)" -ForegroundColor Yellow
        }
    }
}
if ($SystemPy) {
    Write-Host "  System Python: [OK] $SystemPy" -ForegroundColor Green
} else {
    Write-Host "  System Python: [MISSING] Can cai Python 3.12 (winget install Python.Python.3.12)" -ForegroundColor Red
}

Write-Host "`n--- 2. Kiem tra PHP 8+ & FFmpeg ---" -ForegroundColor Cyan
$PhpFound = $null
$PhpCmd = Get-Command php -ErrorAction SilentlyContinue
if ($PhpCmd) { $PhpFound = $PhpCmd.Source }
elseif (Test-Path "C:\xampp\php\php.exe") { $PhpFound = "C:\xampp\php\php.exe" }
elseif (Test-Path "C:\laragon\bin\php") {
    $LaragonPhp = Get-ChildItem "C:\laragon\bin\php" -Filter "php.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($LaragonPhp) { $PhpFound = $LaragonPhp.FullName }
}
if ($PhpFound) {
    Write-Host "  PHP 8+       : [OK] $PhpFound" -ForegroundColor Green
} else {
    Write-Host "  PHP 8+       : [MISSING] Can cai PHP 8+ (winget install PHP.PHP.8.3 hoac XAMPP/Laragon)" -ForegroundColor Red
}

$FfmpegFound = $null
$FfmpegCmd = Get-Command ffmpeg -ErrorAction SilentlyContinue
if ($FfmpegCmd) { $FfmpegFound = $FfmpegCmd.Source }
elseif ($env:LOCALAPPDATA) {
    $WinGetDir = Join-Path $env:LOCALAPPDATA "Microsoft\WinGet\Packages"
    if (Test-Path $WinGetDir) {
        $Match = Get-ChildItem $WinGetDir -Filter "ffmpeg.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($Match) { $FfmpegFound = $Match.FullName }
    }
}
if ($FfmpegFound) {
    Write-Host "  FFmpeg       : [OK] $FfmpegFound" -ForegroundColor Green
} else {
    Write-Host "  FFmpeg       : [MISSING] Can cai FFmpeg (winget install Gyan.FFmpeg)" -ForegroundColor Red
}

Write-Host "`n--- 3. Kiem tra trang thai Cong mang (127.0.0.1) ---" -ForegroundColor Cyan
foreach ($Item in @(@{Port=8000; Name="Python FastAPI"}, @{Port=8080; Name="PHP Built-in Web"})) {
    $Tcp = New-Object System.Net.Sockets.TcpClient
    try {
        $Async = $Tcp.BeginConnect("127.0.0.1", $Item.Port, $null, $null)
        $Connected = $Async.AsyncWaitHandle.WaitOne(200, $false) -and $Tcp.Connected
    } catch {
        $Connected = $false
    } finally {
        $Tcp.Close()
    }
    if ($Connected) {
        Write-Host "  Port $($Item.Port) ($($Item.Name)): DANG MO (co dich vu dang chay)" -ForegroundColor Yellow
    } else {
        Write-Host "  Port $($Item.Port) ($($Item.Name)): TRONG (san sang khoi dong)" -ForegroundColor Green
    }
}

Write-Host "`n--- 4. Kiem tra thu muc web-php/uploads ---" -ForegroundColor Cyan
$UploadsDir = Join-Path $WebRoot "uploads"
if (Test-Path $UploadsDir) {
    $Count = (Get-ChildItem $UploadsDir -File -ErrorAction SilentlyContinue).Count
    Write-Host "  uploads/     : [TON TAI] Chua $Count file" -ForegroundColor Green
} else {
    Write-Host "  uploads/     : [CHUA TAO] Se duoc process.php tu dong khoi tao khi upload video dau tien" -ForegroundColor Cyan
}

exit 0
