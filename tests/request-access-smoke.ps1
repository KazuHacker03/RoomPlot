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

$index = Get-Content (Join-Path $root 'index.php') -Raw
$request = Get-Content (Join-Path $root 'requestaccess.php') -Raw
$auth = Get-Content (Join-Path $root 'includes\auth.php') -Raw
$js = Get-Content (Join-Path $root 'script\app.js') -Raw
$sql = Get-Content (Join-Path $root 'database\roomplot.sql') -Raw
$profPage = Get-Content (Join-Path $root 'professors-subjects.php') -Raw
$adminPage = Get-Content (Join-Path $root 'approval.php') -Raw
$adminCss = Get-Content (Join-Path $root 'style\admin.css') -Raw

Assert (($index -notmatch 'Continue with School Account') -and ($index -notmatch 'student-login\.php')) 'Staff sign-in still links to student sign-in.'
Assert (-not (Test-Path (Join-Path $root 'student-login.php'))) 'Student login page still exists.'
Assert (($request -notmatch "'Student'") -and ($auth -notmatch "'Student'")) 'Student role remains available in request/auth logic.'
Assert ($sql -notmatch 'student@ccsjdm\.edu\.ph') 'SQL seed still contains the student demo account.'
Assert (($request -match 'data-role-panel="school"') -and ($request -match 'data-role-panel="program"') -and ($js -match 'data-role-panel')) 'Request form does not switch School/Program fields by role.'
Assert (($profPage -match 'subject-card') -and ($adminCss -match 'subject-card')) 'Subject assignments are not rendered as designed cards.'
Assert (($adminPage -match "programs WHERE code = \?") -or ($adminPage -match 'school_code')) 'Approval does not resolve the school from a selected program.'
Assert ($adminPage -match 'School / Program') 'Access request review column does not identify both request field types.'
Assert ($request -match '@ccsjdm\.edu\.ph') 'Request form does not restrict requests to the school email domain.'

# Exercise real submissions and approvals, then remove only these uniquely named test records.
$suffix = [guid]::NewGuid().ToString('N').Substring(0, 10)
$deanEmail = "smoke-dean-$suffix@ccsjdm.edu.ph"
$profEmail = "smoke-prof-$suffix@ccsjdm.edu.ph"
$originalAdminFlag = Text (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'")
try {
    Query "UPDATE users SET must_change_password = 0 WHERE employee_id = 'EMP-0002'" | Out-Null

    $outside = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body @{ full_name = 'Smoke Outside'; email = "outside-$suffix@example.com"; role = 'Professor'; program = 'BSIT' } -UseBasicParsing
    Assert ($outside.Content -match 'ccsjdm\.edu\.ph') 'A non-school email domain was not rejected.'

    foreach ($submission in @(
        @{ Email = $deanEmail; Role = 'Dean'; Field = 'school'; Value = 'SBAA' },
        @{ Email = $profEmail; Role = 'Professor'; Field = 'program'; Value = 'BSCrim' }
    )) {
        $form = @{ full_name = 'Smoke Test'; email = $submission.Email; role = $submission.Role }
        $form[$submission.Field] = $submission.Value
        $response = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body $form -UseBasicParsing
        Assert ($response.Content -match 'Request submitted!') "$($submission.Role) request did not submit."
    }

    $wrongDean = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body @{ full_name = 'Smoke Wrong Dean'; email = "wrong-dean-$suffix@ccsjdm.edu.ph"; role = 'Dean'; program = 'BSIT' } -UseBasicParsing
    Assert ($wrongDean.Content -match 'Please select your school\.') 'Dean request accepted a program instead of a school.'
    $wrongProfessor = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body @{ full_name = 'Smoke Wrong Professor'; email = "wrong-prof-$suffix@ccsjdm.edu.ph"; role = 'Professor'; school = 'SAS' } -UseBasicParsing
    Assert ($wrongProfessor.Content -match 'Please select your program\.') 'Professor request accepted a school instead of a program.'

    $adminSession = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0002'; password = 'Admin@123' } -WebSession $adminSession -UseBasicParsing -MaximumRedirection 5 | Out-Null
    $approval = Invoke-WebRequest -Uri "$base/approval.php" -WebSession $adminSession -UseBasicParsing
    $csrf = [regex]::Match($approval.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
    Assert ($csrf -ne '') 'Could not retrieve approval CSRF token.'

    foreach ($submission in @(
        @{ Email = $deanEmail; ExpectedSchool = 'SBAA' },
        @{ Email = $profEmail; ExpectedSchool = 'SCJPAG' }
    )) {
        $requestId = Text (Query "SELECT id FROM access_requests WHERE email = '$($submission.Email)' LIMIT 1")
        if ($requestId) {
            $approve = Invoke-WebRequest -Uri "$base/approval.php" -Method Post -Body @{ csrf = $csrf; id = $requestId; action = 'approve' } -WebSession $adminSession -UseBasicParsing -MaximumRedirection 5
            $school = Text (Query "SELECT COALESCE(school_code,'NULL') FROM users WHERE email = '$($submission.Email)' LIMIT 1")
            $employee = Text (Query "SELECT COALESCE(employee_id,'') FROM users WHERE email = '$($submission.Email)' LIMIT 1")
            Assert ($school -eq $submission.ExpectedSchool) "$($submission.Email) received school '$school', expected '$($submission.ExpectedSchool)'."
            Assert ($employee -match '^EMP-\d{4,}$') "$($submission.Email) did not receive an Employee ID."
            Assert ($approve.Content -match 'Employee ID') 'Approval result does not show the issued Employee ID.'
        } else {
            Assert $false "No access request created for $($submission.Email)."
        }
    }
} finally {
    Query "UPDATE users SET must_change_password = $originalAdminFlag WHERE employee_id = 'EMP-0002'" | Out-Null
    & $mysql -u root -e "USE roomplot; DELETE FROM users WHERE email IN ('$deanEmail','$profEmail'); DELETE FROM access_requests WHERE email IN ('$deanEmail','$profEmail');" 2>$null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: request-access smoke checks'
