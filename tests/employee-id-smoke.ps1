$ErrorActionPreference = 'Stop'
$root = 'C:\xampp\htdocs\RMS ccsjdm\RoomPlot'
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

$column = Text (Query "SHOW COLUMNS FROM users LIKE 'employee_id'")
Assert ($column -ne '') 'users.employee_id does not exist.'

$userCount = [int](Text (Query 'SELECT COUNT(*) FROM users'))
$idCount = [int](Text (Query "SELECT COUNT(DISTINCT employee_id) FROM users WHERE employee_id IS NOT NULL AND employee_id <> ''"))
Assert ($userCount -eq $idCount) "Only $idCount of $userCount users have a unique Employee ID."

$sql = Get-Content (Join-Path $root 'database\roomplot.sql') -Raw
Assert ($sql -match 'employee_id') 'SQL schema/seed does not include employee_id.'

$generated = Text (& $php -r "require 'C:/xampp/htdocs/RMS ccsjdm/RoomPlot/database/db.php'; require 'C:/xampp/htdocs/RMS ccsjdm/RoomPlot/includes/auth.php'; echo generate_employee_id(`$pdo);" 2>$null)
Assert ($generated -match '^EMP-\d{4,}$') "generate_employee_id returned '$generated'."
$existing = Text (Query "SELECT COUNT(*) FROM users WHERE employee_id = '$generated'")
Assert ($existing -eq '0') "generate_employee_id returned an existing ID '$generated'."

if ($failures.Count) {
    $failures | ForEach-Object { Write-Error $_ }
    exit 1
}
'PASS: employee-id smoke checks'
