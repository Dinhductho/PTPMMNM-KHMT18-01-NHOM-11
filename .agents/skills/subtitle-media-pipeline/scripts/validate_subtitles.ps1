# Cong cu kiem dinh dinh dang, thu tu timestamp va ma hoa UTF-8 khong BOM cho file .srt va .vtt (PowerShell 5.1)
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
    $Files = @(Get-ChildItem -Path $Item.FullName -Include "*.srt", "*.vtt" -File -Recurse | Sort-Object Name)
} else {
    $Files = @($Item)
}

if ($Files.Count -eq 0) {
    Write-Host "[INFO] Khong tim thay file .srt hoac .vtt tai: $TargetPath" -ForegroundColor Yellow
    exit 0
}

$SrtRegex = '^(\d{2}):(\d{2}):(\d{2}),(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2}),(\d{3})$'
$VttRegex = '^(\d{2}):(\d{2}):(\d{2})\.(\d{3})\s*-->\s*(\d{2}):(\d{2}):(\d{2})\.(\d{3})(?:\s+.*)?$'

function ConvertTo-Millis([int]$h, [int]$m, [int]$s, [int]$ms) {
    return (($h * 3600) + ($m * 60) + $s) * 1000 + $ms
}

$HasError = $false

foreach ($File in $Files) {
    $Errors = New-Object System.Collections.Generic.List[string]
    $Bytes = [System.IO.File]::ReadAllBytes($File.FullName)
    if ($Bytes.Length -ge 3 -and $Bytes[0] -eq 0xEF -and $Bytes[1] -eq 0xBB -and $Bytes[2] -eq 0xBF) {
        $Errors.Add("File chua UTF-8 BOM (bat buoc luu UTF-8 khong BOM cho FFmpeg libass va WebVTT).")
    }

    try {
        $Utf8Strict = New-Object System.Text.UTF8Encoding($false, $true)
        $Content = $Utf8Strict.GetString($Bytes).Trim()
    } catch {
        $Errors.Add("Loi ma hoa UTF-8 khong hop le.")
        $Content = ""
    }

    $Ext = $File.Extension.ToLower()
    if ($Ext -eq ".srt" -and $Content -ne "") {
        # Boc @(...) de ngan PowerShell 5.1 unroll mang 1 phan tu thanh chuoi don (gay loi [System.Char].Trim())
        $Blocks = @([regex]::Split($Content, "(?:\r?\n){2,}") | Where-Object { $_ -ne $null -and ([string]$_).Trim() -ne "" })
        $PrevStart = -1
        for ($i = 0; $i -lt $Blocks.Count; $i++) {
            $ExpectedIdx = $i + 1
            $BlockText = ([string]$Blocks[$i]).Trim()
            $Lines = @([regex]::Split($BlockText, "\r?\n"))
            if ($Lines.Count -lt 3) {
                $Errors.Add("Block #$ExpectedIdx : Thieu dong (can >= 3 dong: index, timestamp, text).")
                continue
            }
            $IdxStr = ([string]$Lines[0]).Trim()
            if ($IdxStr -ne "$ExpectedIdx") {
                $Errors.Add("Block #$ExpectedIdx : Chi so '$IdxStr' khong lien tuc (ky vong $ExpectedIdx).")
            }
            $TimeLine = ([string]$Lines[1]).Trim()
            if ($TimeLine -match $SrtRegex) {
                $StartMs = ConvertTo-Millis $Matches[1] $Matches[2] $Matches[3] $Matches[4]
                $EndMs = ConvertTo-Millis $Matches[5] $Matches[6] $Matches[7] $Matches[8]
                if ($StartMs -ge $EndMs) {
                    $Errors.Add("Block #$ExpectedIdx : Thoi gian bat dau >= ket thuc ($TimeLine).")
                }
                if ($StartMs -lt $PrevStart) {
                    $Errors.Add("Block #$ExpectedIdx : Timestamp khong tang dan so voi block truoc.")
                }
                $PrevStart = $StartMs
            } else {
                $Errors.Add("Block #$ExpectedIdx : Sai dinh dang thoi gian SRT '$TimeLine'.")
            }

            $CueBody = (@($Lines | Select-Object -Skip 2) -join "`n").Trim()
            if ($CueBody -eq "") {
                $Errors.Add("Block #$ExpectedIdx : Noi dung van ban phu de bi rong.")
            }
        }
    } elseif ($Ext -eq ".vtt") {
        if (-not $Content.StartsWith("WEBVTT")) {
            $Errors.Add("Thieu dong tieu de bat buoc 'WEBVTT' o dau file.")
        } else {
            $Body = ([regex]::Replace($Content, "^WEBVTT[^\r\n]*(?:\r?\n)*", "")).Trim()
            if ($Body -ne "") {
                $Blocks = @([regex]::Split($Body, "(?:\r?\n){2,}") | Where-Object { $_ -ne $null -and ([string]$_).Trim() -ne "" })
                $PrevStart = -1
                for ($i = 0; $i -lt $Blocks.Count; $i++) {
                    $CueNum = $i + 1
                    $BlockText = ([string]$Blocks[$i]).Trim()
                    $Lines = @([regex]::Split($BlockText, "\r?\n"))
                    $TimeLine = ([string]$Lines[0]).Trim()
                    $TextStartIdx = 1
                    if ($TimeLine -notlike "*-->*" -and $Lines.Count -ge 2) {
                        $TimeLine = ([string]$Lines[1]).Trim()
                        $TextStartIdx = 2
                    }
                    if ($TimeLine -match $VttRegex) {
                        $StartMs = ConvertTo-Millis $Matches[1] $Matches[2] $Matches[3] $Matches[4]
                        $EndMs = ConvertTo-Millis $Matches[5] $Matches[6] $Matches[7] $Matches[8]
                        if ($StartMs -ge $EndMs) {
                            $Errors.Add("Cue #$CueNum : Thoi gian bat dau >= ket thuc ($TimeLine).")
                        }
                        if ($StartMs -lt $PrevStart) {
                            $Errors.Add("Cue #$CueNum : Timestamp khong tang dan so voi cue truoc.")
                        }
                        $PrevStart = $StartMs
                    } else {
                        $Errors.Add("Cue #$CueNum : Sai dinh dang thoi gian WebVTT '$TimeLine' (phai dung dau cham '.').")
                    }

                    $CueBody = (@($Lines | Select-Object -Skip $TextStartIdx) -join "`n").Trim()
                    if ($CueBody -eq "") {
                        $Errors.Add("Cue #$CueNum : Noi dung van ban phu de bi rong.")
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
        Write-Host "[PASS] $($File.Name): Hop le (UTF-8 khong BOM)." -ForegroundColor Green
    }
}

if ($HasError) { exit 1 } else { exit 0 }
