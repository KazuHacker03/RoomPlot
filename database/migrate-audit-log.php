<?php
// One-time additive migration: create the audit trail table.
// Safe to run more than once; it never drops data.

require __DIR__ . '/db.php';

try {
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS audit_logs (
            id INT(11) NOT NULL AUTO_INCREMENT,
            user_email VARCHAR(150) DEFAULT NULL,
            employee_id VARCHAR(20) DEFAULT NULL,
            action VARCHAR(60) NOT NULL,
            target VARCHAR(150) NOT NULL DEFAULT '',
            details TEXT,
            ip_address VARCHAR(45) DEFAULT NULL,
            created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY created_at (created_at),
            KEY action (action),
            KEY user_email (user_email)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
    );

    echo "Audit log migration complete.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
