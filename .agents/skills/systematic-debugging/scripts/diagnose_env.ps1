# Cong cu chan doan moi truong tu dong khong phu thuoc Python (Windows PowerShell 5.1)
$ErrorActionPreference = "Continue"

$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path
$ApiRoot = Join-Path $ProjectRoot "python-api"
$WebRoot = Join-Path $ProjectRoot "web-php"
$DemoRoot = Join-Path $ProjectRoot "demo-evidence"
$VenvPython = Join-Path $ApiRoot ".venv\Scripts\python.exe"

Write-Host "=== CHAN DOAN MOI TRUONG SUBTITLE APP (WINDOWS POWERSHELL) ===" -ForegroundColor Cyan
Write-Host "Project Root  : $ProjectRoot"
$LogicalCores = [Environment]::ProcessorCount
$OptThreads = [Math]::Max(2, [Math]::Min(8, $LogicalCores))
$OptWorkers = if ($LogicalCores -ge 4) { 2 } else { 1 }
Write-Host "CPU Hardware  : $LogicalCores logical cores -> Whisper optimal (cpu_threads=$OptThreads, num_workers=$OptWorkers)"

Write-Host "`n--- 1. Kiem tra Python 3.10-3.12 & .venv ---" -ForegroundColor Cyan
if (Test-Path $VenvPython) {
    $VenvVer = & $VenvPython --version 2>&1
    Write-Host "  .venv Python : [OK] $VenvPython ($VenvVer)" -ForegroundColor Green
} else {
    Write-Host "  .venv Python : [INFO] Chua tao python-api\.venv (co the dung System Python hoac tao .venv)" -ForegroundColor Yellow
}

$SystemPy = $null
$Candidates = @()
foreach ($name in @("py", "python")) {
    $cmd = Get-Command $name -ErrorAction SilentlyContinue
    if ($cmd -and $cmd.Source) { $Candidates += $cmd.Source }
}
if ($env:LOCALAPPDATA) {
    $LocalPyDir = Join-Path $env:LOCALAPPDATA "Programs\Python"
    if (Test-Path $LocalPyDir) {
        $Candidates += Get-ChildItem $LocalPyDir -Filter "python.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName
    }
}
foreach ($src in ($Candidates | Select-Object -Unique)) {
    if ($src -like "*WindowsApps*") {
        Write-Host "  Windows Alias: [WARN] $src la stub Microsoft Store" -ForegroundColor Yellow
        continue
    }
    if (Test-Path $src) {
        $ver = & $src --version 2>&1
        if ($LASTEXITCODE -eq 0 -and ($ver -match "Python\s+3\.")) {
            $SystemPy = "$src ($ver)"
            break
        }
    }
}
if ($SystemPy) {
    Write-Host "  System Python: [OK] $SystemPy" -ForegroundColor Green
} else {
    Write-Host "  System Python: [MISSING] Can cai Python 3.11/3.12 (winget install Python.Python.3.12)" -ForegroundColor Red
}

Write-Host "`n--- 2. Kiem tra PHP 8+ & FFmpeg ---" -ForegroundColor Cyan
$PhpFound = $null
$PhpCmd = Get-Command php -ErrorAction SilentlyContinue
if ($PhpCmd) { $PhpFound = $PhpCmd.Source }
elseif ($env:LOCALAPPDATA -and (Test-Path (Join-Path $env:LOCALAPPDATA "Microsoft\WinGet\Packages"))) {
    $WinGetPhp = Get-ChildItem (Join-Path $env:LOCALAPPDATA "Microsoft\WinGet\Packages") -Filter "php.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($WinGetPhp) { $PhpFound = $WinGetPhp.FullName }
}
if (-not $PhpFound -and (Test-Path "C:\xampp\php\php.exe")) { $PhpFound = "C:\xampp\php\php.exe" }
if (-not $PhpFound -and (Test-Path "C:\laragon\bin\php")) {
    $LaragonPhp = Get-ChildItem "C:\laragon\bin\php" -Filter "php.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1
    if ($LaragonPhp) { $PhpFound = $LaragonPhp.FullName }
}
if ($PhpFound) {
    Write-Host "  PHP 8+       : [OK] $PhpFound" -ForegroundColor Green
} else {
    Write-Host "  PHP 8+       : [MISSING] Can cai PHP 8+ (winget install PHP.PHP.8.3 hoac XAMPP/Laragon)" -ForegroundColor Yellow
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
if (-not $FfmpegFound -and (Test-Path "C:\ffmpeg\bin\ffmpeg.exe")) { $FfmpegFound = "C:\ffmpeg\bin\ffmpeg.exe" }
if ($FfmpegFound) {
    Write-Host "  FFmpeg       : [OK] $FfmpegFound" -ForegroundColor Green
} else {
    Write-Host "  FFmpeg       : [MISSING] Can cai FFmpeg (winget install Gyan.FFmpeg)" -ForegroundColor Yellow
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

Write-Host "`n--- 4. Kiem tra thu muc du lieu & Bo Demo 64 giay ---" -ForegroundColor Cyan
$UploadsDir = Join-Path $WebRoot "uploads"
if (Test-Path $UploadsDir) {
    $Count = @(Get-ChildItem $UploadsDir -File -ErrorAction SilentlyContinue).Count
    Write-Host "  uploads/     : [TON TAI] Chua $Count file" -ForegroundColor Green
} else {
    Write-Host "  uploads/     : [CHUA TAO] Se duoc process.php tu dong khoi tao khi upload video dau tien" -ForegroundColor Cyan
}

$DemoHardsub = Join-Path $DemoRoot "demo_1min_64s_hardsub_vi.mp4"
if (Test-Path $DemoHardsub) {
    $SizeKB = [Math]::Round((Get-Item $DemoHardsub).Length / 1KB, 1)
    Write-Host "  demo-64s     : [OK] demo_1min_64s_hardsub_vi.mp4 ($SizeKB KB)" -ForegroundColor Green
} else {
    Write-Host "  demo-64s     : [MISSING] Chua tim thay demo_1min_64s_hardsub_vi.mp4" -ForegroundColor Yellow
}

exit 0
