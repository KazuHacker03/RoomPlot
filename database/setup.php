<?php
// ONE-TIME SETUP: rebuilds the roomplot database from roomplot.sql.
// Running this again drops and recreates every table, including user data.

$done = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['confirm'] ?? '') === 'yes') {
    try {
        $pdo = new PDO('mysql:host=localhost;charset=utf8mb4', 'root', '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        ]);

        $sql = file_get_contents(__DIR__ . '/roomplot.sql');
        if ($sql === false) {
            throw new RuntimeException('Cannot read database/roomplot.sql');
        }

        $pdo->exec($sql);
        $done = true;
    } catch (Throwable $e) {
        $error = $e->getMessage();
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Database Setup</title>
    <style>
        body { font-family: system-ui, sans-serif; background: #fdfaf2; color: #1f2937; padding: 40px 18px; }
        .card { max-width: 520px; margin: 0 auto; background: #fff; border: 1px solid #ececf1; border-radius: 12px; padding: 24px; }
        h1 { font-size: 20px; margin: 0 0 12px; }
        p { line-height: 1.6; }
        .warn { background: #fff7ed; border: 1px solid #fed7aa; border-radius: 8px; padding: 12px; }
        button { background: #7f1d3a; color: #fff; border: 0; border-radius: 8px; padding: 10px 16px; cursor: pointer; }
        a { color: #7f1d3a; }
        code { background: #f3f4f6; padding: 2px 5px; border-radius: 4px; }
    </style>
</head>
<body>
<div class="card">
<?php if ($done): ?>
    <h1>Setup complete</h1>
    <p>Database: <b>roomplot</b></p>
        <p><b>Demo Employee IDs</b></p>
        <p>
            Administrator: <b>EMP-0002</b><br>
            Dean (SAS): <b>EMP-0003</b><br>
            Program Chair (BSIT): <b>EMP-0004</b><br>
            Professor: <b>EMP-0005</b><br>
            All demo professors: <b>EMP-0005</b> to <b>EMP-0012</b>
        </p>
        <p>Passwords are not displayed here. Use the credentials issued by the administrator, then change the temporary password at first sign-in.</p>
    <p><a href="../index.php">Go to sign in</a></p>
<?php else: ?>
    <h1>Database setup</h1>
    <?php if ($error): ?>
        <p class="warn">Error: <?= htmlspecialchars($error) ?></p>
    <?php endif; ?>
    <p class="warn"><b>Warning:</b> this rebuilds the <code>roomplot</code> database and deletes all existing data.</p>
    <form method="post">
        <input type="hidden" name="confirm" value="yes">
        <button type="submit">Rebuild database</button>
    </form>
<?php endif; ?>
</div>
</body>
</html>
