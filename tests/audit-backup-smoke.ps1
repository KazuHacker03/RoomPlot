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

function Body($response) {
    if ($response.Content -is [byte[]]) {
        return [System.Text.Encoding]::UTF8.GetString($response.Content)
    }
    return [string]$response.Content
}

$table = Text (Query "SHOW TABLES LIKE 'audit_logs'")
Assert ($table -eq 'audit_logs') 'audit_logs table does not exist.'

$originalAdminFlag = Text (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0002'")
$originalProfFlag  = Text (Query "SELECT must_change_password FROM users WHERE employee_id = 'EMP-0005'")
$maxId = [int](Text (Query 'SELECT COALESCE(MAX(id),0) FROM audit_logs'))

try {
    Query "UPDATE users SET must_change_password = 0 WHERE employee_id IN ('EMP-0002','EMP-0005')" | Out-Null

    $admin = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0002'; password = 'Admin@123' } -WebSession $admin -UseBasicParsing -MaximumRedirection 5 | Out-Null

    $logPage = Invoke-WebRequest -Uri "$base/audit-log.php" -WebSession $admin -UseBasicParsing
    Assert ($logPage.Content -match 'Audit Log') 'Audit Log page did not render for an administrator.'

    $backupPage = Invoke-WebRequest -Uri "$base/backup.php" -WebSession $admin -UseBasicParsing
    Assert ($backupPage.Content -match 'Download SQL') 'Backup page has no SQL download.'
    Assert ($backupPage.Content -match 'Download Excel') 'Backup page has no Excel sheets download.'

    $sql = Invoke-WebRequest -Uri "$base/backup.php?download=sql" -WebSession $admin -UseBasicParsing
    $sqlBody = Body $sql
    Assert ($sqlBody -match 'CREATE TABLE .users.') 'SQL backup does not contain the users table.'
    Assert ($sqlBody -match 'INSERT INTO .users.') 'SQL backup does not contain user data.'
    Assert ($sqlBody -match 'SET FOREIGN_KEY_CHECKS=0') 'SQL backup is missing the restore guard.'

    $sheets = Invoke-WebRequest -Uri "$base/backup.php?download=sheets" -WebSession $admin -UseBasicParsing
    $sheetsBody = Body $sheets
    Assert ($sheetsBody -match 'mso-application') 'Excel export is not a SpreadsheetML workbook.'
    Assert ($sheetsBody -match 'ss:Name="users"') 'Excel export is missing the users sheet.'
    Assert ($sheetsBody -match 'ss:Name="room_schedules"') 'Excel export is missing the room_schedules sheet.'

    $csv = Invoke-WebRequest -Uri "$base/backup.php?table=users&download=csv" -WebSession $admin -UseBasicParsing
    Assert ((Body $csv) -match 'employee_id') 'Per-table CSV export is missing the users columns.'

    $loginRows = [int](Text (Query "SELECT COUNT(*) FROM audit_logs WHERE action = 'login' AND employee_id = 'EMP-0002' AND id > $maxId"))
    Assert ($loginRows -ge 1) 'A successful login was not written to the audit log.'

    $prof = New-Object Microsoft.PowerShell.Commands.WebRequestSession
    Invoke-WebRequest -Uri "$base/index.php" -Method Post -Body @{ employee_id = 'EMP-0005'; password = 'Prof@1234' } -WebSession $prof -UseBasicParsing -MaximumRedirection 5 | Out-Null

    foreach ($page in @('audit-log.php', 'backup.php')) {
        $code = 0
        try {
            Invoke-WebRequest -Uri "$base/$page" -WebSession $prof -UseBasicParsing | Out-Null
        } catch {
            if ($_.Exception.Response) { $code = [int]$_.Exception.Response.StatusCode }
        }
        Assert ($code -eq 403) "A professor reached $page instead of receiving 403 (got $code)."
    }
} finally {
    Query "DELETE FROM audit_logs WHERE id > $maxId" | Out-Null
    Query "UPDATE users SET must_change_password = $originalAdminFlag WHERE employee_id = 'EMP-0002'" | Out-Null
    Query "UPDATE users SET must_change_password = $originalProfFlag WHERE employee_id = 'EMP-0005'" | Out-Null
}

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: audit log and backup checks'
