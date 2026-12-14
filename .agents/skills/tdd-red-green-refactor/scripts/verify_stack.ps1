$ErrorActionPreference = "Stop"

# Xac dinh thu muc goc du an tu vi tri script (.agents/skills/tdd-red-green-refactor/scripts)
$ProjectRoot = (Resolve-Path (Join-Path $PSScriptRoot "..\..\..\..")).Path
$ApiRoot = Join-Path $ProjectRoot "python-api"
$WebRoot = Join-Path $ProjectRoot "web-php"

function Find-RealPython {
    param([string]$VenvPath)
    $Candidates = @($VenvPath)
    foreach ($cmdName in @("py", "python", "python3")) {
        $cmd = Get-Command $cmdName -ErrorAction SilentlyContinue
        if ($cmd -and $cmd.Source) {
            $Candidates += $cmd.Source
        }
    }
    if ($env:LOCALAPPDATA) {
        $LocalPy = Join-Path $env:LOCALAPPDATA "Programs\Python"
        if (Test-Path $LocalPy) {
            $Candidates += Get-ChildItem -Path $LocalPy -Filter "python.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName
        }
    }
    foreach ($cand in ($Candidates | Select-Object -Unique)) {
        if ($cand -and (Test-Path $cand)) {
            # Loai bo stub alias cua Microsoft Store (exit code 9009)
            $ErrorActionPreference = "Continue"
            $verOut = & $cand --version 2>&1
            $code = $LASTEXITCODE
            $ErrorActionPreference = "Stop"
            if ($code -eq 0 -and ($verOut -match "Python\s+3\.")) {
                return $cand
            }
        }
    }
    return $null
}

Write-Host "=== [1/4] Kiem tra moi truong Python & Cu phap AST ===" -ForegroundColor Cyan
$VenvPython = Join-Path $ApiRoot ".venv\Scripts\python.exe"
$PythonExe = Find-RealPython -VenvPath $VenvPython

if ($PythonExe) {
    Write-Host "Python: $PythonExe"
    & $PythonExe -m py_compile (Join-Path $ApiRoot "main.py")
    if ($LASTEXITCODE -ne 0) {
        Write-Error "Loi cu phap Python trong python-api/main.py"
        exit 1
    }
    Write-Host "[OK] python-api/main.py hop le (AST py_compile PASS)." -ForegroundColor Green

    Write-Host "`n=== [2/4] Chay Unit Tests Python (neu co) ===" -ForegroundColor Cyan
    $TestsDir = Join-Path $ApiRoot "tests"
    if (Test-Path $TestsDir) {
        Push-Location $ApiRoot
        try {
            & $PythonExe -m unittest discover -s tests -p "test_*.py" -v
            if ($LASTEXITCODE -ne 0) {
                Write-Error "Unit tests Python THAT BAI."
                exit 1
            }
            Write-Host "[OK] Tat ca Unit tests Python PASS." -ForegroundColor Green
        } finally {
            Pop-Location
        }
    } else {
        Write-Host "[INFO] Chua co thu muc python-api/tests (hay tao test theo quy trinh TDD)." -ForegroundColor Yellow
    }
} else {
    Write-Host "[WARN] Chua cai dat Python 3.10-3.12 thuc te (hoac chi co WindowsApps stub)." -ForegroundColor Yellow
    Write-Host "       Cai dat Python 3.12 roi chay: py -3.12 -m venv python-api\.venv" -ForegroundColor Yellow
    Write-Host "`n=== [2/4] Bo qua Unit Tests Python (chua co Python runtime) ===" -ForegroundColor Yellow
}

Write-Host "`n=== [3/4] Kiem tra cu phap & cau truc PHP ===" -ForegroundColor Cyan
$PhpExe = $null
$PhpCmd = Get-Command php -ErrorAction SilentlyContinue
if ($PhpCmd -and (Test-Path $PhpCmd.Source)) {
    $PhpExe = $PhpCmd.Source
} else {
    $Candidates = @()
    if ($env:LOCALAPPDATA) {
        $WinGetPkg = Join-Path $env:LOCALAPPDATA "Microsoft\WinGet\Packages"
        if (Test-Path $WinGetPkg) {
            $Candidates += Get-ChildItem -Path $WinGetPkg -Filter "php.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName
        }
    }
    if (Test-Path "C:\xampp\php\php.exe") { $Candidates += "C:\xampp\php\php.exe" }
    if (Test-Path "C:\laragon\bin\php") {
        $Candidates += Get-ChildItem -Path "C:\laragon\bin\php" -Filter "php.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -ExpandProperty FullName
    }
    if ($Candidates.Count -gt 0) { $PhpExe = $Candidates[0] }
}

$PhpFiles = Get-ChildItem -Path $WebRoot -Filter "*.php"
if ($PhpExe) {
    Write-Host "PHP: $PhpExe"
    foreach ($File in $PhpFiles) {
        $Output = & $PhpExe -l $File.FullName 2>&1
        if ($LASTEXITCODE -ne 0) {
            Write-Host $Output -ForegroundColor Red
            Write-Error "Loi cu phap PHP tai $($File.Name)"
            exit 1
        }
        Write-Host "[OK] $($File.Name): No syntax errors." -ForegroundColor Green
    }
} else {
    Write-Host "[WARN] Khong tim thay php.exe tren may de chay php -l. Chay kiem tra tinh UTF-8..." -ForegroundColor Yellow
    foreach ($File in $PhpFiles) {
        $Bytes = [System.IO.File]::ReadAllBytes($File.FullName)
        if ($Bytes.Length -ge 3 -and $Bytes[0] -eq 0xEF -and $Bytes[1] -eq 0xBB -and $Bytes[2] -eq 0xBF) {
            Write-Error "File $($File.Name) chua UTF-8 BOM (co the gay loi header() redirect trong PHP)!"
            exit 1
        }
        Write-Host "[OK] $($File.Name): UTF-8 khong BOM hop le ($($Bytes.Length) bytes)." -ForegroundColor Green
    }
}

Write-Host "`n=== [4/4] Kiem tra cong cu FFmpeg ===" -ForegroundColor Cyan
$FfmpegPath = $null
$FfmpegCmd = Get-Command ffmpeg -ErrorAction SilentlyContinue
if ($FfmpegCmd) {
    $FfmpegPath = $FfmpegCmd.Source
} elseif ($env:LOCALAPPDATA) {
    $WinGetDir = Join-Path $env:LOCALAPPDATA "Microsoft\WinGet\Packages"
    if (Test-Path $WinGetDir) {
        $Match = Get-ChildItem $WinGetDir -Filter "ffmpeg.exe" -Recurse -ErrorAction SilentlyContinue | Select-Object -First 1
        if ($Match) { $FfmpegPath = $Match.FullName }
    }
}
if ($FfmpegPath) {
    Write-Host "[OK] FFmpeg san sang: $FfmpegPath" -ForegroundColor Green
} else {
    Write-Host "[WARN] Chua tim thay ffmpeg trong PATH (can cai FFmpeg cho export_video.php)." -ForegroundColor Yellow
}

Write-Host "`n>>> XAC THUC STACK HOAN TAT (EXIT 0) <<<" -ForegroundColor Green
exit 0
