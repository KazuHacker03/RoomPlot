<?php
require 'db.php';

echo '<h3>Database na ginagamit ng PHP: ' . $pdo->query('SELECT DATABASE()')->fetchColumn() . '</h3>';

$rows = $pdo->query('SELECT * FROM access_requests ORDER BY id DESC')->fetchAll(PDO::FETCH_ASSOC);
echo '<p>Bilang ng rows: ' . count($rows) . '</p>';
echo '<pre>' . htmlspecialchars(print_r($rows, true)) . '</pre>';
