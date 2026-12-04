<?php
// Append an entry to the audit trail. Logging must never break the action.
function audit_log($pdo, $action, $details = '', $target = '') {
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_email, employee_id, action, target, details, ip_address)
             VALUES (?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $_SESSION['user'] ?? null,
            $_SESSION['employee_id'] ?? null,
            substr((string)$action, 0, 60),
            substr((string)$target, 0, 150),
            $details !== '' ? $details : null,
            $_SERVER['REMOTE_ADDR'] ?? null,
        ]);
    } catch (Throwable $e) {
        // Audit failures must never block the action.
    }
}
