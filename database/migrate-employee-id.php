<?php
// One-time additive migration: add users.employee_id and backfill existing accounts.
// Safe to run more than once; it never drops data.

require __DIR__ . '/db.php';

try {
    $legacy = $pdo->query("SHOW COLUMNS FROM users LIKE 'employer_id'")->fetch();
    $current = $pdo->query("SHOW COLUMNS FROM users LIKE 'employee_id'")->fetch();
    if ($legacy && !$current) {
        $pdo->exec("ALTER TABLE users CHANGE employer_id employee_id VARCHAR(20) NOT NULL");
    }

    $legacyIndex = $pdo->query("SHOW INDEX FROM users WHERE Key_name = 'employer_id'")->fetch();
    if ($legacyIndex) {
        $pdo->exec("ALTER TABLE users DROP INDEX employer_id, ADD UNIQUE KEY employee_id (employee_id)");
    }

    $column = $pdo->query("SHOW COLUMNS FROM users LIKE 'employee_id'")->fetch();
    if (!$column) {
        $pdo->exec("ALTER TABLE users ADD COLUMN employee_id VARCHAR(20) NULL AFTER email");
    }

    $missing = $pdo->query(
        "SELECT id FROM users WHERE employee_id IS NULL OR employee_id = '' ORDER BY id"
    )->fetchAll(PDO::FETCH_COLUMN);

    if ($missing) {
        $last = (int)$pdo->query(
            "SELECT COALESCE(MAX(CAST(SUBSTRING(employee_id, 5) AS UNSIGNED)), 0)
             FROM users WHERE employee_id LIKE 'EMP-%'"
        )->fetchColumn();

        $update = $pdo->prepare('UPDATE users SET employee_id = ? WHERE id = ?');
        foreach ($missing as $id) {
            $last++;
            $update->execute(['EMP-' . str_pad((string)$last, 4, '0', STR_PAD_LEFT), $id]);
        }
    }

    $column = $pdo->query("SHOW COLUMNS FROM users LIKE 'employee_id'")->fetch();
    if ($column && strtoupper($column['Null']) === 'YES') {
        $pdo->exec("ALTER TABLE users MODIFY employee_id VARCHAR(20) NOT NULL");
    }

    $index = $pdo->query("SHOW INDEX FROM users WHERE Key_name = 'employee_id'")->fetch();
    if (!$index) {
        $pdo->exec("ALTER TABLE users ADD UNIQUE KEY employee_id (employee_id)");
    }

    echo "Employee ID migration complete.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
