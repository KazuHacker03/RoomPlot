$ErrorActionPreference = 'Stop'
$base = 'http://localhost/RMS%20ccsjdm/RoomPlot'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$curl = 'C:\Windows\system32\curl.exe'
$failures = [System.Collections.Generic.List[string]]::new()
$tmp = Join-Path $env:TEMP ('sched-import-' + [guid]::NewGuid().ToString('N'))
New-Item -ItemType Directory -Path $tmp | Out-Null
$jar = Join-Path $tmp 'cookies.txt'
$tpl = Join-Path $tmp 'template.xlsx'
$resp = Join-Path $tmp 'response.html'

function Assert($condition, [string]$message) {
    if (-not $condition) { $script:failures.Add($message) }
}

function Query([string]$sql) {
    (& $script:mysql -N -B -u root -e "USE roomplot; $sql" 2>$null) -join "`n"
}

$flag = (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'").Trim()
Query "UPDATE users SET must_change_password = 0 WHERE employee_id = 'EMP-0002'" | Out-Null
$maxId = [int](Query 'SELECT COALESCE(MAX(id), 0) FROM room_schedules')
try {
    & $curl -s -c $jar -o NUL -d 'employee_id=EMP-0002&password=Admin@123' "$base/index.php"
    $html = (& $curl -s -b $jar "$base/room-plotting.php") -join "`n"

    Assert ($html -match 'Room Plotting') 'Login failed: room plotting page not returned.'

    Assert ($html -match 'name="schedule_file"') 'Import file input is missing.'
    Assert ($html -match 'value="import"') 'Import action is missing.'
    Assert ($html -match '\?template=1') 'Template download link is missing.'

    & $curl -s -b $jar -o $tpl -w '%{http_code}' "$base/room-plotting.php?template=1" | Out-Null
    $bytes = [System.IO.File]::ReadAllBytes($tpl)
    Assert ($bytes.Length -gt 1000) 'Template file is too small.'
    Assert ($bytes[0] -eq 0x50 -and $bytes[1] -eq 0x4B) 'Template is not an .xlsx (zip) file.'

    $csrf = [regex]::Match($html, 'name="csrf" value="([a-f0-9]+)"').Groups[1].Value
    Assert ($csrf -ne '') 'CSRF token not found.'

    $code = & $curl -s -b $jar -o $resp -w '%{http_code}' `
        -F "csrf=$csrf" -F 'action=import' `
        -F "schedule_file=@$tpl;filename=template.xlsx" `
        "$base/room-plotting.php"
    Assert ($code -eq '302') "Import did not redirect (got $code)."

    $after = (& $curl -s -b $jar "$base/room-plotting.php") -join "`n"
    Assert ($after -match 'Imported 3 of 3 classes as pending') 'Import success message missing.'

    $added = [int](Query "SELECT COUNT(*) FROM room_schedules WHERE id > $maxId")
    Assert ($added -eq 3) "Expected 3 imported classes, found $added."
    $pending = [int](Query "SELECT COUNT(*) FROM room_schedules WHERE id > $maxId AND status = 'pending'")
    Assert ($pending -eq 3) 'Imported classes are not pending.'

    $second = & $curl -s -b $jar -o $resp -w '%{http_code}' `
        -F "csrf=$csrf" -F 'action=import' `
        -F "schedule_file=@$tpl;filename=template.xlsx" `
        "$base/room-plotting.php"
    Assert ($second -eq '302') 'Duplicate import did not redirect.'
    $dup = [int](Query "SELECT COUNT(*) FROM room_schedules WHERE id > $maxId")
    Assert ($dup -eq 3) 'Duplicate import added classes instead of reporting conflicts.'

    $audit = [int](Query "SELECT COUNT(*) FROM audit_logs WHERE action = 'schedules_imported'")
    Assert ($audit -ge 1) 'Import was not written to the audit log.'
} finally {
    Query "DELETE FROM room_schedules WHERE id > $maxId" | Out-Null
    Query "UPDATE users SET must_change_password = $flag WHERE employee_id = 'EMP-0002'" | Out-Null
    Remove-Item $tmp -Recurse -Force -ErrorAction SilentlyContinue
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: schedule import checks'
