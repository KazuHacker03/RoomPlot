<?php
// The campus is in the Philippines; keep PHP's clock in step with MySQL.
date_default_timezone_set('Asia/Manila');

// Shared PDO connection. Pages include this from the project root.
$host   = 'localhost';
$dbname = 'roomplot';
$dbuser = 'root';
$dbpass = '';

try {
    $pdo = new PDO(
        "mysql:host=$host;dbname=$dbname;charset=utf8mb4",
        $dbuser,
        $dbpass,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]
    );
} catch (PDOException $e) {
    die('Database connection failed: ' . $e->getMessage());
}
