<?php
// ONE-TIME SETUP: gumagawa ng database, tables, at admin account.
// Burahin ang file na ito pagkatapos gamitin.

$host = 'localhost';
$user = 'root';
$pass = '';

try {
    $pdo = new PDO("mysql:host=$host;charset=utf8mb4", $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);

    $pdo->exec("CREATE DATABASE IF NOT EXISTS class_scheduler CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE class_scheduler");

    $pdo->exec("CREATE TABLE IF NOT EXISTS users (
        id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(150),
        email VARCHAR(150) UNIQUE NOT NULL,
        password VARCHAR(255) NOT NULL,
        role VARCHAR(50)
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS access_requests (
        id INT AUTO_INCREMENT PRIMARY KEY,
        full_name VARCHAR(150) NOT NULL,
        email VARCHAR(150) NOT NULL,
        role VARCHAR(50) NOT NULL,
        department VARCHAR(50) NOT NULL,
        status VARCHAR(20) DEFAULT 'pending',
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
    )");

    $email    = 'haroldcacho16@gmail.com';
    $fullName = 'Harold Cacho';
    $password = 'Harold013';
    $hash     = password_hash($password, PASSWORD_DEFAULT);

    $stmt = $pdo->prepare("INSERT INTO users (full_name, email, password, role)
                           VALUES (?, ?, ?, 'Administrator')
                           ON DUPLICATE KEY UPDATE password = VALUES(password), role = 'Administrator'");
    $stmt->execute([$fullName, $email, $hash]);

    echo "<h3>Tapos na ang setup.</h3>";
    echo "<p>Admin: <b>$email</b></p>";
    echo "<p>Password: <b>$password</b></p>";
    echo "<p><b>Burahin ang setup.php ngayon.</b></p>";
    echo "<p><a href='index.php'>Pumunta sa login</a></p>";
} catch (PDOException $e) {
    echo "Error: " . htmlspecialchars($e->getMessage());
}