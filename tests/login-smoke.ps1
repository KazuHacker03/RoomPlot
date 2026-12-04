$ErrorActionPreference = 'Stop'
$root = 'C:\xampp\htdocs\RMS ccsjdm\RoomPlot'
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

function Text($value) {
    if ($null -eq $value) { return '' }
    return ([string]$value).Trim()
}

$originalHash = Text (Query "SELECT password FROM users WHERE employee_id = 'EMP-0002'")
$originalFlag = Text (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'")
$tempHash = Text (& $php -r "echo password_hash('Temp@1234', PASSWORD_DEFAULT);")

try {
    & $mysql -u root -e "USE roomplot; UPDATE users SET password = '$tempHash', must_change_password = 1 WHERE employee_id = 'EMP-0002';" 2>$null

    $session = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    $first = Invoke-WebRequest -Uri "$base/index.php" -WebSession $session -UseBasicParsing
    Assert ($first.Content -match 'Sign up now') 'First visit did not show the first-time heading.'
    Assert ($first.Content -match 'Employee ID') 'Login page does not ask for an Employee ID.'
    Assert ($first.Content -notmatch 'type="email"') 'Login page still asks for an email address.'

    $second = Invoke-WebRequest -Uri "$base/index.php" -WebSession $session -UseBasicParsing
    Assert ($second.Content -match 'Welcome back!') 'Returning visit did not show Welcome back.'

    $login = Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0002'; password = 'Temp@1234' } -WebSession $session -UseBasicParsing -MaximumRedirection 5
    Assert ($login.Content -match 'Set Password') 'Temporary-password login did not redirect to Set Password.'

    $blocked = Invoke-WebRequest -Uri "$base/dashboard.php" -WebSession $session -UseBasicParsing -MaximumRedirection 5
    Assert ($blocked.Content -match 'Set Password') 'A temporary-password account reached the dashboard.'

    $csrf = [regex]::Match($blocked.Content, 'name="csrf" value="([^"]+)"').Groups[1].Value
    Assert ($csrf -ne '') 'Could not read the Set Password CSRF token.'

    $weak = Invoke-WebRequest -Uri "$base/set-password.php" -Method Post -Body @{ csrf = $csrf; new_password = 'weakpass'; confirm_password = 'weakpass' } -WebSession $session -UseBasicParsing
    Assert ($weak.Content -match 'uppercase') 'Weak password was not rejected by the server-side policy.'

    $strong = Invoke-WebRequest -Uri "$base/set-password.php" -Method Post -Body @{ csrf = $csrf; new_password = 'NewPass@1234'; confirm_password = 'NewPass@1234' } -WebSession $session -UseBasicParsing
    Assert ($strong.Content -match 'Your password has been changed') 'Strong password was not accepted.'

    $dash = Invoke-WebRequest -Uri "$base/dashboard.php" -WebSession $session -UseBasicParsing -MaximumRedirection 5
    Assert ($dash.Content -match 'Dashboard') 'Changed-password account could not reach the dashboard.'
} finally {
    if ($originalHash) {
        & $mysql -u root -e "USE roomplot; UPDATE users SET password = '$originalHash', must_change_password = $originalFlag WHERE employee_id = 'EMP-0002';" 2>$null
    }
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: login smoke checks'
