$ErrorActionPreference = 'Stop'
$base = 'http://localhost/RMS%20ccsjdm/RoomPlot'
$mysql = 'C:\xampp\mysql\bin\mysql.exe'
$failures = [System.Collections.Generic.List[string]]::new()

function Assert($condition, [string]$message) {
    if (-not $condition) { $script:failures.Add($message) }
}

function Query([string]$sql) {
    & $script:mysql -N -B -u root -e "USE roomplot; $sql" 2>$null
}

function Login([string]$id, [string]$password) {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = $id; password = $password } -WebSession $s -UseBasicParsing -MaximumRedirection 5 | Out-Null
    return $s
}

$deanSchool = (Query "SELECT school_code FROM users WHERE employee_id = 'EMP-0003'").Trim()
$expectedProgs  = @(Query "SELECT code FROM programs WHERE school_code = '$deanSchool' ORDER BY code" | ForEach-Object { $_.Trim() })
$expectedChairs = @(Query "SELECT CONCAT(chair, '|', code) FROM programs WHERE school_code = '$deanSchool' AND chair <> ''")
$expectedProfs  = @(Query "SELECT name FROM professors WHERE department IN (SELECT code FROM programs WHERE school_code = '$deanSchool')" | ForEach-Object { $_.Trim() })

$flags = @{}
foreach ($id in @('EMP-0003', 'EMP-0004', 'EMP-0005')) {
    $flags[$id] = (Query "SELECT must_change_password FROM users WHERE employee_id = '$id'").Trim()
    Query "UPDATE users SET must_change_password = 0 WHERE employee_id = '$id'" | Out-Null
}

try {
    $dean = Login 'EMP-0003' 'Dean@1234'
    $progs = Invoke-WebRequest -Uri "$base/programs-sections.php" -WebSession $dean -UseBasicParsing
    $profs = Invoke-WebRequest -Uri "$base/professors-subjects.php" -WebSession $dean -UseBasicParsing
    $subjs = Invoke-WebRequest -Uri "$base/professors-subjects.php?tab=subjects" -WebSession $dean -UseBasicParsing

    Assert ($progs.StatusCode -eq 200) 'Dean cannot open Programs & Sections.'
    Assert ($profs.StatusCode -eq 200) 'Dean cannot open Professors & Subjects.'

    $html = [string]$progs.Content
    Assert ($html -notmatch 'Warning|Fatal error|Notice|Deprecated|Undefined') 'Dean Programs page has a PHP warning.'
    $shownProgs = @([regex]::Matches($html, 'prog-code">([A-Z0-9-]+)<') | ForEach-Object { $_.Groups[1].Value } | Sort-Object -Unique)
    foreach ($code in $expectedProgs) { Assert ($shownProgs -contains $code) "Dean cannot see program $code." }
    foreach ($code in @([regex]::Matches($html, 'prog-code">([A-Z0-9-]+)<') | ForEach-Object { $_.Groups[1].Value } | Sort-Object -Unique)) {
        Assert ($expectedProgs -contains $code) "Dean sees program $code outside school $deanSchool."
    }
    Assert ($html -match 'Program Chair:') 'Program cards do not show the program chair.'
    foreach ($pair in $expectedChairs) {
        $chair = $pair.Split('|')[0]
        Assert ($html -match [regex]::Escape($chair)) "Dean cannot see program chair $chair."
    }
    Assert ($html -notmatch 'action="save_program"') 'Dean can still see the program edit form.'

    $phtml = [string]$profs.Content
    Assert ($phtml -notmatch 'Warning|Fatal error|Notice|Deprecated|Undefined') 'Dean Professors page has a PHP warning.'
    foreach ($pair in $expectedChairs) {
        $chair = $pair.Split('|')[0]
        $code = $pair.Split('|')[1]
        Assert ($phtml -match [regex]::Escape($chair)) "Dean cannot see professor/chair $chair."
        Assert ($phtml -match 'Chair[^<]{0,10}' + [regex]::Escape($code)) "No chair badge for $chair ($code)."
    }
    foreach ($name in $expectedProfs) { Assert ($phtml -match [regex]::Escape($name)) "Dean cannot see professor $name." }
    Assert ($phtml -notmatch 'action="save_prof"') 'Dean can still see the professor edit form.'

    $shtml = [string]$subjs.Content
    Assert ($shtml -notmatch 'Warning|Fatal error|Notice|Deprecated|Undefined') 'Dean Subjects page has a PHP warning.'
    Assert ($shtml -notmatch 'action="save_subj"') 'Dean can still see the subject edit form.'

    $csrf = [regex]::Match($html, 'name="csrf" value="([^"]+)"').Groups[1].Value
    Invoke-WebRequest -Uri "$base/programs-sections.php" -Method Post -WebSession $dean -Body @{ csrf = $csrf; action = 'save_program'; code = 'ZZTEST'; name = 'Dean Block Test'; school_code = $deanSchool } -UseBasicParsing -MaximumRedirection 5 | Out-Null
    Assert ((Query "SELECT COUNT(*) FROM programs WHERE code = 'ZZTEST'").Trim() -eq '0') 'Dean POST created a program.'

    # The Program chair dropdown only offers accounts with the Program Chair role.
    $admin = Login 'EMP-0002' 'Admin@123'
    $adminHtml = [string](Invoke-WebRequest -Uri "$base/programs-sections.php" -WebSession $admin -UseBasicParsing).Content
    $chairList = [regex]::Match($adminHtml, '(?s)<datalist id="chairList">(.*?)</datalist>').Groups[1].Value
    $chairOptions = @([regex]::Matches($chairList, '<option value="([^"]*)"') | ForEach-Object { $_.Groups[1].Value })
    $chairAccounts = @(Query "SELECT full_name FROM users WHERE role = 'Program Chair' ORDER BY full_name" | ForEach-Object { $_.Trim() })
    Assert (($chairOptions -join '|') -eq ($chairAccounts -join '|')) 'Program chair dropdown does not match Program Chair accounts.'

    foreach ($viewer in @(@('EMP-0004', 'Chair@1234'), @('EMP-0005', 'Prof@1234'))) {
        $s = Login $viewer[0] $viewer[1]
        foreach ($page in @('programs-sections.php', 'professors-subjects.php')) {
            try {
                Invoke-WebRequest -Uri "$base/$page" -WebSession $s -UseBasicParsing | Out-Null
                Assert $false "$($viewer[0]) reached $page (expected 403)."
            } catch {
                Assert ([int]$_.Exception.Response.StatusCode -eq 403) "$($viewer[0]) got the wrong status for $page."
            }
        }
    }
} finally {
    foreach ($id in $flags.Keys) {
        Query "UPDATE users SET must_change_password = $($flags[$id]) WHERE employee_id = '$id'" | Out-Null
    }
    Query "DELETE FROM programs WHERE code = 'ZZTEST'" | Out-Null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: dean school pages checks'
