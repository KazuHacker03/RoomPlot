$ErrorActionPreference = 'Stop'
$base = 'http://localhost/RMS%20ccsjdm/RoomPlot'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$php = 'C:\xampp\php\php.exe'
$failures = [System.Collections.Generic.List[string]]::new()

function Assert($condition, [string]$message) {
    if (-not $condition) { $script:failures.Add($message) }
}

function Query([string]$sql) {
    & $script:mysql -N -B -u root -e "USE roomplot; $sql" 2>$null
}

$dow = [int](Get-Date).DayOfWeek
$todayNum = if ($dow -eq 0) { 7 } else { $dow }
$profUser = Query "SELECT employee_id, full_name FROM users WHERE role = 'Professor' ORDER BY employee_id LIMIT 1"
if (-not $profUser) {
    'PASS: professor room timetable checks (no professor account)'
    exit 0
}
$profParts = $profUser.Trim() -split "`t"
$employeeId = $profParts[0]
$profName = $profParts[1]

$slot = Query "SELECT s.room_id, s.course, s.day_num FROM room_schedules s WHERE s.status = 'approved' AND NOT EXISTS (SELECT 1 FROM room_schedules x WHERE x.professor = '$profName' AND x.course = s.course) ORDER BY s.day_num, s.start_time LIMIT 1"
if (-not $slot) {
    'PASS: professor room timetable checks (no data to test)'
    exit 0
}

$parts = $slot.Trim() -split "`t"
$roomId = $parts[0]
$course = $parts[1]
$dayNum = [int]$parts[2]
$delta = ($dayNum - $todayNum + 7) % 7
$date = (Get-Date).AddDays($delta).ToString('yyyy-MM-dd')

$origHash = (Query "SELECT password FROM users WHERE employee_id = '$employeeId'").Trim()
$origFlag = (Query "SELECT must_change_password FROM users WHERE employee_id = '$employeeId'").Trim()
$tmpHash = (& $php -r "echo password_hash('Prof@1234', PASSWORD_DEFAULT);").Trim()

try {
    Query "UPDATE users SET password = '$tmpHash', must_change_password = 0 WHERE employee_id = '$employeeId'" | Out-Null

    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = $employeeId; password = 'Prof@1234' } -WebSession $s -UseBasicParsing -MaximumRedirection 5 | Out-Null

    $roomPage = [string](Invoke-WebRequest -Uri "$base/schedule-calendar.php?room=$roomId&date=$date" -WebSession $s -UseBasicParsing).Content
    $plainPage = [string](Invoke-WebRequest -Uri "$base/schedule-calendar.php?date=$date" -WebSession $s -UseBasicParsing).Content

    Assert ($roomPage -match [regex]::Escape($course)) "Professor cannot see the room timetable for room $roomId."
    Assert ($roomPage -notmatch 'Warning|Fatal error|Notice|Deprecated|Undefined') 'Room timetable has a PHP warning.'
    Assert ($plainPage -notmatch [regex]::Escape($course)) 'A professor with no classes can still see another professor''s course without a room filter.'
} finally {
    Query "UPDATE users SET password = '$origHash', must_change_password = $origFlag WHERE employee_id = '$employeeId'" | Out-Null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: professor room timetable checks'
