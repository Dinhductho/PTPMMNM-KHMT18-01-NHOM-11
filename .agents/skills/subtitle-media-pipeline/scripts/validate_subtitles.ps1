# Cong cu kiem dinh dinh dang file .srt va .vtt bang PowerShell 5.1 (khong phu thuoc Python)
param(
    [Parameter(Mandatory = $true, Position = 0)]
    [string]$TargetPath
)

$ErrorActionPreference = "Stop"

if (-not (Test-Path $TargetPath)) {
    Write-Error "Khong tim thay duong dan: $TargetPath"
    exit 1
}

$Item = Get-Item $TargetPath
if ($Item.PSIsContainer) {
    $Files = Get-ChildItem -Path $Item.FullName -Include "*.srt", "*.vtt" -File -Recurse
} else {
    $Files = @($Item)
}

if (-not $Files -or $Files.Count -eq 0) {
    Write-Host "[INFO] Khong tim thay file .srt hoac .vtt tai: $TargetPath" -ForegroundColor Yellow
    exit 0
}

$SrtRegex = '^(\d{2}):(\d{2}):(\d{2}),(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2}),(\d{3})$'
$VttRegex = '^(\d{2}):(\d{2}):(\d{2})\.(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2})\.(\d{3})(\s+.*)?$'

function ConvertTo-Millis([int]$h, [int]$m, [int]$s, [int]$ms) {
    return (($h * 3600) + ($m * 60) + $s) * 1000 + $ms
}

$HasError = $false

foreach ($File in $Files) {
    $Errors = New-Object System.Collections.Generic.List[string]
    $Bytes = [System.IO.File]::ReadAllBytes($File.FullName)
    if ($Bytes.Length -ge 3 -and $Bytes[0] -eq 0xEF -and $Bytes[1] -eq 0xBB -and $Bytes[2] -eq 0xBF) {
        $Errors.Add("File chua UTF-8 BOM (nen luu UTF-8 khong BOM).")
    }

    try {
        $Utf8Strict = New-Object System.Text.UTF8Encoding($false, $true)
        $Content = $Utf8Strict.GetString($Bytes).Trim()
    } catch {
        $Errors.Add("Loi ma hoa UTF-8 khong hop le.")
        $Content = ""
    }

    if ($File.Extension.ToLower() -eq ".srt" -and $Content -ne "") {
        $Blocks = [regex]::Split($Content, "(\r?\n){2,}") | Where-Object { $_ -and $_.Trim() -ne "" }
        $PrevStart = -1
        for ($i = 0; $i -lt $Blocks.Count; $i++) {
            $ExpectedIdx = $i + 1
            $Lines = [regex]::Split($Blocks[$i].Trim(), "\r?\n")
            if ($Lines.Count -lt 3) {
                $Errors.Add("Block #$ExpectedIdx : Thieu dong (can >= 3 dong).")
                continue
            }
            if ($Lines[0].Trim() -ne "$ExpectedIdx") {
                $Errors.Add("Block #$ExpectedIdx : Chi so '$($Lines[0].Trim())' khong lien tuc (ky vong $ExpectedIdx).")
            }
            if ($Lines[1].Trim() -match $SrtRegex) {
                $StartMs = ConvertTo-Millis $Matches[1] $Matches[2] $Matches[3] $Matches[4]
                $EndMs = ConvertTo-Millis $Matches[5] $Matches[6] $Matches[7] $Matches[8]
                if ($StartMs -ge $EndMs) {
                    $Errors.Add("Block #$ExpectedIdx : Thoi gian bat dau >= ket thuc.")
                }
                if ($StartMs -lt $PrevStart) {
                    $Errors.Add("Block #$ExpectedIdx : Timestamp khong tang dan.")
                }
                $PrevStart = $StartMs
            } else {
                $Errors.Add("Block #$ExpectedIdx : Sai dinh dang thoi gian SRT '$($Lines[1].Trim())'.")
            }
        }
    } elseif ($File.Extension.ToLower() -eq ".vtt") {
        if (-not $Content.StartsWith("WEBVTT")) {
            $Errors.Add("Thieu dong tieu de bat buoc 'WEBVTT' o dau file.")
        } else {
            $Body = ([regex]::Replace($Content, "^WEBVTT[^\r\n]*(\r?\n)*", "")).Trim()
            if ($Body -ne "") {
                $Blocks = [regex]::Split($Body, "(\r?\n){2,}") | Where-Object { $_ -and $_.Trim() -ne "" }
                for ($i = 0; $i -lt $Blocks.Count; $i++) {
                    $CueNum = $i + 1
                    $Lines = [regex]::Split($Blocks[$i].Trim(), "\r?\n")
                    $TimeLine = $Lines[0].Trim()
                    if ($TimeLine -notlike "*-->*" -and $Lines.Count -ge 2) {
                        $TimeLine = $Lines[1].Trim()
                    }
                    if ($TimeLine -notmatch $VttRegex) {
                        $Errors.Add("Cue #$CueNum : Sai dinh dang thoi gian WebVTT '$TimeLine' (phai dung dau cham '.').")
                    }
                }
            }
        }
    }

    if ($Errors.Count -gt 0) {
        $HasError = $true
        Write-Host "[FAIL] $($File.Name):" -ForegroundColor Red
        foreach ($Err in $Errors) {
            Write-Host "   - $Err" -ForegroundColor Red
        }
    } else {
        Write-Host "[PASS] $($File.Name): Hop le." -ForegroundColor Green
    }
}

if ($HasError) { exit 1 } else { exit 0 }
