$ErrorActionPreference = 'Stop'
$root = 'C:\xampp\htdocs\RMS ccsjdm\RoomPlot'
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

$index = Get-Content (Join-Path $root 'index.php') -Raw
$approval = Get-Content (Join-Path $root 'approval.php') -Raw
$resets = Get-Content (Join-Path $root 'passwordresets.php') -Raw
$sidebar = Get-Content (Join-Path $root 'includes\sidebar.php') -Raw
$reports = Get-Content (Join-Path $root 'schedule-reports.php') -Raw
$plotting = Get-Content (Join-Path $root 'room-plotting.php') -Raw
$sql = Get-Content (Join-Path $root 'database\roomplot.sql') -Raw

Assert ($index -match 'All Rights Reserved') 'Login footer does not say All Rights Reserved.'
Assert ($index -notmatch 'BSEMC 3-A') 'Login footer still credits BSEMC 3-A.'
Assert ($index -match 'name="employee_id"') 'Login form does not ask for an Employee ID.'
Assert ($index -notmatch 'type="email"') 'Login form still asks for an email address.'
Assert ($index -match 'Forgot password\?') 'Login page has no Forgot password link.'

Assert ($approval -notmatch '>Schedules') 'Access Requests still has a Schedules tab.'
Assert ($approval -notmatch 'Create schedule') 'Access Requests still has a Create schedule button.'
Assert ($approval -notmatch 'Viewing as') 'Access Requests still says Viewing as.'
Assert ($approval -match 'Employee ID') 'Approval result does not mention the Employee ID.'

Assert ($resets -match '<title>Password Resets') 'Password Resets page title is inconsistent.'
Assert ($resets -match '<h1>Password Resets</h1>') 'Password Resets heading is inconsistent.'

$helpPos = $sidebar.IndexOf('sb-help')
$accountPos = $sidebar.IndexOf('sb-account')
Assert ($helpPos -ge 0 -and $accountPos -gt $helpPos) 'Sidebar Account section is not below the help block.'
Assert ($sidebar -match 'employee_id') 'Sidebar does not show the signed-in Employee ID.'

Assert ($reports -match 'schedule_status_label') 'Schedule Reports does not use the shared status labels.'
Assert ($reports -notmatch "'submitted' => 'Submitted'") 'Schedule Reports still labels submitted as Submitted.'
Assert ($plotting -match 'professor already has a class') 'Room Plotting does not block a professor double-booking.'
Assert ($plotting -match '<input type="hidden" name="program"') 'Room Plotting add form does not carry the selected program.'
Assert ([regex]::Matches($plotting, 'name="program"').Count -eq 1) 'Room Plotting still has a duplicate Program field in the add form.'

Assert ($sql -match 'BS in Secondary Education') 'Program seed name is not normalized.'
Assert ($sql -notmatch 'Test Applicant') 'SQL seed still contains the test applicant.'

$testRows = Text (Query "SELECT COUNT(*) FROM access_requests WHERE email = 'test@school.edu.ph' OR full_name = 'Test Applicant'")
Assert ($testRows -eq '0') 'Live database still contains the test applicant.'

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: checklist copy and layout checks'
