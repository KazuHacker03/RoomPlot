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

function Stat([string]$html, [string]$name) {
    $m = [regex]::Match($html, 'data-stat="' + [regex]::Escape($name) + '"[^>]*>(\d+)<')
    if (-not $m.Success) { return $null }
    return [int]$m.Groups[1].Value
}

$originalFlag = Text (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'")
try {
    Query "UPDATE users SET must_change_password = 0 WHERE employee_id = 'EMP-0002'" | Out-Null

    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0002'; password = 'Admin@123' } -WebSession $session -UseBasicParsing -MaximumRedirection 5 | Out-Null

    $dash = Invoke-WebRequest -Uri "$base/dashboard.php" -WebSession $session -UseBasicParsing
    $avail = Invoke-WebRequest -Uri "$base/room-availability.php" -WebSession $session -UseBasicParsing

    $dTotal = Stat $dash.Content 'total'
    $dOccupied = Stat $dash.Content 'occupied'
    $dAvailable = Stat $dash.Content 'available'
    $dPending = Stat $dash.Content 'pending'

    Assert ($null -ne $dTotal) 'Dashboard has no total-room stat hook.'
    Assert ($null -ne $dOccupied) 'Dashboard has no occupied-now stat hook.'
    Assert ($null -ne $dAvailable) 'Dashboard has no available-now stat hook.'
    Assert ($null -ne $dPending) 'Dashboard has no pending-approval stat hook.'
    Assert ($dash.Content -notmatch 'Review Alerts') 'Dashboard still shows the unexplained Review Alerts card.'
    Assert ($dash.Content -match '<a[^>]+class="stat-card') 'Dashboard stat cards are not links.'
    Assert ($dash.Content -notmatch 'Floor 1') 'Dashboard still shows Floor 1 utilization.'

    $aOccupied = [int][regex]::Match($avail.Content, 'data-count="occupied">(\d+)<').Groups[1].Value
    $aAvailable = [int][regex]::Match($avail.Content, 'data-count="available">(\d+)<').Groups[1].Value
    $aTotal = [int][regex]::Match($avail.Content, 'data-count="total">(\d+)<').Groups[1].Value

    Assert ($dTotal -eq $aTotal) "Dashboard total $dTotal does not match availability total $aTotal."
    Assert ($dOccupied -eq $aOccupied) "Dashboard occupied $dOccupied does not match availability occupied $aOccupied."
    Assert ($dAvailable -eq $aAvailable) "Dashboard available $dAvailable does not match availability available $aAvailable."

    # Room status must follow the database clock, not a PHP timezone offset.
    $expectedOccupied = [int](Text (Query "SELECT COUNT(DISTINCT s.room_id) FROM room_schedules s JOIN rooms r ON r.id = s.room_id WHERE r.status <> 'maintenance' AND s.day_num = WEEKDAY(CURDATE()) + 1 AND s.start_time <= CURTIME() AND s.end_time > CURTIME()"))
    Assert ($dOccupied -eq $expectedOccupied) "Dashboard occupied $dOccupied does not match the current database clock ($expectedOccupied)."

    $expectedPending = [int](Text (Query "SELECT COUNT(DISTINCT CONCAT(program,'|',year_level,'|',section)) FROM room_schedules WHERE status = 'submitted'"))
    Assert ($dPending -eq $expectedPending) "Dashboard pending $dPending does not match Schedule Approvals count $expectedPending."
} finally {
    Query "UPDATE users SET must_change_password = $originalFlag WHERE employee_id = 'EMP-0002'" | Out-Null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: dashboard consistency checks'
