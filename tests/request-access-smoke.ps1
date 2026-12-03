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

# Exercise real submissions and approvals, then remove only these uniquely named test records.
$suffix = [guid]::NewGuid().ToString('N').Substring(0, 10)
$deanEmail = "smoke-dean-$suffix@invalid.example"
$profEmail = "smoke-prof-$suffix@invalid.example"
try {
    foreach ($submission in @(
        @{ Email = $deanEmail; Role = 'Dean'; Field = 'school'; Value = 'SBAA' },
        @{ Email = $profEmail; Role = 'Professor'; Field = 'program'; Value = 'BSCrim' }
    )) {
        $form = @{ full_name = 'Smoke Test'; email = $submission.Email; role = $submission.Role }
        $form[$submission.Field] = $submission.Value
        $response = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body $form -UseBasicParsing
        Assert ($response.Content -match 'Request submitted!') "$($submission.Role) request did not submit."
    }

    $wrongDean = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body @{ full_name = 'Smoke Wrong Dean'; email = "wrong-dean-$suffix@invalid.example"; role = 'Dean'; program = 'BSIT' } -UseBasicParsing
    Assert ($wrongDean.Content -match 'Please select your school\.') 'Dean request accepted a program instead of a school.'
    $wrongProfessor = Invoke-WebRequest -Uri "$base/requestaccess.php" -Method Post -Body @{ full_name = 'Smoke Wrong Professor'; email = "wrong-prof-$suffix@invalid.example"; role = 'Professor'; school = 'SAS' } -UseBasicParsing
    Assert ($wrongProfessor.Content -match 'Please select your program\.') 'Professor request accepted a school instead of a program.'

    $adminSession = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ email = 'admin@ccsjdm.edu.ph'; password = 'Admin@123' } -WebSession $adminSession -UseBasicParsing -MaximumRedirection 5 | Out-Null
    $approval = Invoke-WebRequest -Uri "$base/approval.php" -WebSession $adminSession -UseBasicParsing
    $csrf = [regex]::Match($approval.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
    Assert ($csrf -ne '') 'Could not retrieve approval CSRF token.'

    foreach ($submission in @(
        @{ Email = $deanEmail; ExpectedSchool = 'SBAA' },
        @{ Email = $profEmail; ExpectedSchool = 'SCJPAG' }
    )) {
        $requestId = (Query "SELECT id FROM access_requests WHERE email = '$($submission.Email)' LIMIT 1").Trim()
        if ($requestId) {
            Invoke-WebRequest -Uri "$base/approval.php" -Method Post -Body @{ csrf = $csrf; id = $requestId; action = 'approve' } -WebSession $adminSession -UseBasicParsing -MaximumRedirection 5 | Out-Null
            $school = (Query "SELECT COALESCE(school_code,'NULL') FROM users WHERE email = '$($submission.Email)' LIMIT 1").Trim()
            Assert ($school -eq $submission.ExpectedSchool) "$($submission.Email) received school '$school', expected '$($submission.ExpectedSchool)'."
        } else {
            Assert $false "No access request created for $($submission.Email)."
        }
    }
} finally {
    & $mysql -u root -e "USE roomplot; DELETE FROM users WHERE email IN ('$deanEmail','$profEmail'); DELETE FROM access_requests WHERE email IN ('$deanEmail','$profEmail');" 2>$null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: request-access smoke checks'
