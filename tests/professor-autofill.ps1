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

$flag = (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'").Trim()
Query "UPDATE users SET must_change_password = 0 WHERE employee_id = 'EMP-0002'" | Out-Null
try {
    $s = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0002'; password = 'Admin@123' } -WebSession $s -UseBasicParsing -MaximumRedirection 5 | Out-Null
    $r = Invoke-WebRequest -Uri "$base/professors-subjects.php" -WebSession $s -UseBasicParsing
    $html = [string]$r.Content

    Assert ($r.StatusCode -eq 200) 'Professors page did not load.'
    Assert ($html -notmatch 'profSubjSearch|profSubjType|profSubjProg') 'Subject filter controls are still in the professor form.'
    Assert ($html -match 'id="profNameList"') 'Professor name datalist is missing.'
    Assert ($html -match 'id="profName"') 'Professor name input id is missing.'
    Assert ($html -match 'id="profEmail"') 'Professor email input id is missing.'
    Assert ($html -match 'id="profDept"') 'Professor program select id is missing.'
    Assert ($html -match 'function applyName') 'Name autofill script is missing.'
    Assert ($html -match 'function filterSubjects') 'Subject filtering script is missing.'
    Assert ($html -match '<th>Role</th>') 'Admin user list has no role column.'
    Assert ($html -match '<th>School</th>') 'Admin user list has no school column.'

    $deanSchool = Query "SELECT school_code FROM users WHERE employee_id = 'EMP-0003'"
    if ($deanSchool) {
        Assert ($html -match [regex]::Escape($deanSchool.Trim())) "School $($deanSchool.Trim()) is not listed."
    }

    foreach ($user in @(Query "SELECT full_name FROM users ORDER BY full_name" | ForEach-Object { $_.Trim() })) {
        Assert ($html -match [regex]::Escape($user)) "User $user is not listed in the admin view."
    }

    $prof = Query "SELECT name FROM professors ORDER BY name LIMIT 1"
    if ($prof) {
        Assert ($html -match [regex]::Escape($prof.Trim())) "Professor name $($prof.Trim()) is not in the lookup."
    }

    $req = Query "SELECT a.full_name, a.email, a.department FROM access_requests a WHERE a.status = 'approved' AND a.email <> '' AND NOT EXISTS (SELECT 1 FROM professors p WHERE p.name = a.full_name) LIMIT 1"
    if ($req) {
        $parts = $req.Trim() -split "`t"
        Assert ($html -match [regex]::Escape($parts[0])) "Approved account $($parts[0]) is not in the lookup."
        Assert ($html -match [regex]::Escape($parts[1])) "Approved account email $($parts[1]) is not in the lookup."
        Assert ($html -match [regex]::Escape($parts[2])) "Approved account program $($parts[2]) is not in the lookup."
    }
} finally {
    Query "UPDATE users SET must_change_password = $flag WHERE employee_id = 'EMP-0002'" | Out-Null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: professor autofill checks'
