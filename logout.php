<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/audit.php';

if (isset($_SESSION['user'])) {
    audit_log($pdo, 'logout', 'Signed out');
}

session_destroy();
header('Location: index.php');
exit;
