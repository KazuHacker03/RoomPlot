<?php
// Shared helpers for role and access level.

// Maps a requested role to an access level
function access_for_role($role) {
    $map = [
        'Administrator'     => 'admin',
        'Dean'              => 'editor',
        'Program Chair'     => 'editor',
        'Department Head'   => 'editor',
        'Professor'         => 'viewer',
        'Staff'             => 'viewer',
    ];
    return $map[$role] ?? 'viewer';
}

// Get the signed-in user from the database (always fresh access level)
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

// Admins and Editors can edit
function can_edit($pdo) {
    $u = current_user($pdo);
    return $u !== null && (
        $u['role'] === 'Administrator' ||
        in_array($u['access_level'], ['admin', 'editor'], true)
    );
}

// Add at the top of pages only editors may enter
function require_editor($pdo) {
    if (!isset($_SESSION['user'])) {
        header('Location: index.php');
        exit;
    }
    if (!can_edit($pdo)) {
        http_response_code(403);
        die('This is a viewer account. You cannot edit here. <a href="dashboard.php">Back to dashboard</a>');
    }
}

// Row filter so each role only sees the schedules that belong to it.
// Returns SQL that always uses the room_schedules alias "s".
function schedule_scope($pdo) {
    $u = current_user($pdo);
    if ($u === null) {
        return ['where' => '1 = 0', 'params' => []];
    }

    $school = $u['school_code'] ?? '';
    $bySchool = $school === ''
        ? null
        : ['where' => 's.program IN (SELECT code FROM programs WHERE school_code = ?)', 'params' => [$school]];

    if ($u['role'] === 'Dean') {
        return $bySchool ?? ['where' => '1 = 1', 'params' => []];
    }
    if ($u['role'] === 'Program Chair') {
        $st = $pdo->prepare('SELECT code FROM programs WHERE chair = ? LIMIT 1');
        $st->execute([$u['full_name']]);
        $code = $st->fetchColumn();
        if ($code) {
            return ['where' => 's.program = ?', 'params' => [$code]];
        }
        return $bySchool ?? ['where' => '1 = 0', 'params' => []];
    }
    if ($u['role'] === 'Professor') {
        $st = $pdo->prepare('SELECT name FROM professors WHERE name = ? OR email = ? LIMIT 1');
        $st->execute([$u['full_name'], $u['email']]);
        $name = $st->fetchColumn() ?: $u['full_name'];
        return ['where' => 's.professor = ?', 'params' => [$name]];
    }
    return ['where' => '1 = 1', 'params' => []];
}

// Add at the top of pages only admins may enter
function require_admin($pdo) {
    if (!isset($_SESSION['user'])) {
        header('Location: index.php');
        exit;
    }
    if (!is_admin($pdo)) {
        http_response_code(403);
        die('Only administrators can access this page. <a href="dashboard.php">Back to dashboard</a>');
    }
}
