<?php
// Shared helpers para sa role at access level.

// Mapping ng role na pinili sa request papuntang access level
function access_for_role($role) {
    $map = [
        'Dean'              => 'editor',
        'Program Chair'     => 'editor',
        'Department Head'   => 'editor',
        'Professor'         => 'viewer',
        'Student Assistant' => 'viewer',
        'Staff'             => 'viewer',
    ];
    return $map[$role] ?? 'viewer';
}

// Kunin ang naka-login na user mula sa database (laging sariwa ang access level)
function current_user($pdo) {
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    if (!isset($_SESSION['user'])) {
        return $cache = null;
    }
    $st = $pdo->prepare('SELECT * FROM users WHERE email = ?');
    $st->execute([$_SESSION['user']]);
    $cache = $st->fetch() ?: null;
    return $cache;
}

function is_admin($pdo) {
    $u = current_user($pdo);
    return $u !== null && $u['role'] === 'Administrator';
}

// Admin at Editor ang puwedeng mag-edit
function can_edit($pdo) {
    $u = current_user($pdo);
    return $u !== null && in_array($u['access_level'], ['admin', 'editor'], true);
}

// Ilagay sa taas ng page na editor lang ang puwedeng pumasok
function require_editor($pdo) {
    if (!isset($_SESSION['user'])) {
        header('Location: index.php');
        exit;
    }
    if (!can_edit($pdo)) {
        http_response_code(403);
        die('Viewer account ka lang. Hindi ka puwedeng mag-edit dito. <a href="dashboard.php">Bumalik sa dashboard</a>');
    }
}

// Ilagay sa taas ng page na admin lang ang puwedeng pumasok
function require_admin($pdo) {
    if (!isset($_SESSION['user'])) {
        header('Location: index.php');
        exit;
    }
    if (!is_admin($pdo)) {
        http_response_code(403);
        die('Admin lang ang puwedeng pumasok sa page na ito. <a href="dashboard.php">Bumalik sa dashboard</a>');
    }
}