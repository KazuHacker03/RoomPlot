<?php
require 'db.php';

$email    = 'haroldcacho16@gmail.com';
$fullName = 'Harold Cacho';
$password = 'Harold013';

// 1. Gawin o i-update ang admin account
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare(
    "INSERT INTO users (full_name, email, password, role)
     VALUES (?, ?, ?, 'Administrator')
     ON DUPLICATE KEY UPDATE
        full_name = VALUES(full_name),
        password  = VALUES(password),
        role      = 'Administrator'"
);
$stmt->execute([$fullName, $email, $hash]);

// 2. Basahin ulit ang row at i-verify ang password
$q = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$q->execute([$email]);
$user = $q->fetch();

echo '<h3>Database: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . '</h3>';

if (!$user) {
    echo '<p>Walang row na lumabas. Tingnan kung tama ang table.</p>';
} else {
    echo '<pre>';
    echo "Email: [" . $user['email'] . "]\n";
    echo "Role:  [" . $user['role'] . "]\n";
    echo "Password verify: " . (password_verify($password, $user['password']) ? 'OK' : 'FAIL') . "\n";
    echo '</pre>';
    echo '<p>Kung OK ang verify at "Administrator" ang role, mag-login na sa index.php.</p>';
}