$ErrorActionPreference = 'Stop'
$root = 'C:\xampp\htdocs\RMS ccsjdm\RoomPlot'
$base = 'http://localhost/RMS%20ccsjdm/RoomPlot'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$failures = [System.Collections.Generic.List[string]]::new()

function Assert($condition, [string]$message) {
    if (-not $condition) { $script:failures.Add($message) }
}

function Query([string]$sql) {
    & $script:mysql -N -B -u root -e "USE roomplot; $sql" 2>$null
}

function Text($value) {
    if ($null -eq $value) { return '' }
    return ([string]$value).Trim()
}

$originalFlag = Text (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'")
$roomA = Text (Query "SELECT id FROM rooms ORDER BY id LIMIT 1")
$roomB = Text (Query "SELECT id FROM rooms ORDER BY id LIMIT 1 OFFSET 1")

try {
    Query "UPDATE users SET must_change_password = 0 WHERE employee_id = 'EMP-0002'" | Out-Null

    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0002'; password = 'Admin@123' } -WebSession $session -UseBasicParsing -MaximumRedirection 5 | Out-Null

    $page = Invoke-WebRequest -Uri "$base/room-plotting.php?sp=BSIT&sy=1&ss=A" -WebSession $session -UseBasicParsing
    $csrf = [regex]::Match($page.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
    Assert ($csrf -ne '') 'Could not read the Room Plotting CSRF token.'

    Query "INSERT INTO room_schedules (room_id, day_num, start_time, end_time, course, section, professor, program, year_level, status) VALUES ($roomA, 1, '08:00:00', '09:00:00', 'CONFLICT-BASE', 'A', 'Conflict Test Prof', 'BSIT', '1', 'pending')" | Out-Null

    function Add-Class($roomId, $start, $end, $prof, $course, $section) {
        $body = @{
            csrf = $csrf; action = 'add'; room_id = $roomId; day_num = 1;
            start = $start; end = $end; course = $course; professor = $prof;
            program = 'BSIT'; year_level = '1'; section = $section
        }
        return Invoke-WebRequest -Uri "$base/room-plotting.php?sp=BSIT&sy=1&ss=$section" -Method Post -Body $body -WebSession $session -UseBasicParsing
    }

    $roomClash = Add-Class $roomA '08:30' '09:30' 'Other Test Prof' 'CONFLICT-ROOM' 'A'
    Assert ($roomClash.Content -match 'room already has a class') 'Overlapping room was not blocked.'

    $profClash = Add-Class $roomB '08:30' '09:30' 'Conflict Test Prof' 'CONFLICT-PROF' 'B'
    Assert ($profClash.Content -match 'professor already has a class') 'Overlapping professor was not blocked.'

    $sectionClash = Add-Class $roomB '08:30' '09:30' 'Third Test Prof' 'CONFLICT-SECTION' 'A'
    Assert ($sectionClash.Content -match 'section already has a class') 'Overlapping section was not blocked.'

    $badTime = Add-Class $roomB '10:00' '09:00' 'Fourth Test Prof' 'CONFLICT-TIME' 'A'
    Assert ($badTime.Content -match 'End time must be later') 'End-before-start was not blocked.'

    $leaked = Text (Query "SELECT COUNT(*) FROM room_schedules WHERE course LIKE 'CONFLICT-%'")
    Assert ($leaked -eq '1') "A blocked class was inserted anyway ($leaked conflict rows)."
} finally {
    Query "DELETE FROM room_schedules WHERE course LIKE 'CONFLICT-%'" | Out-Null
    Query "UPDATE users SET must_change_password = $originalFlag WHERE employee_id = 'EMP-0002'" | Out-Null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: schedule conflict checks'
