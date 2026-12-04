<?php
// Shared helpers for role and access level.
require_once __DIR__ . '/audit.php';

// One label for every schedule status shown in the UI.
function schedule_status_label($status) {
    $labels = [
        'pending'   => 'Pending',
        'submitted' => 'Pending Approval',
        'approved'  => 'Approved',
        'rejected'  => 'Rejected',
    ];
    return $labels[$status] ?? ucfirst((string)$status);
}

// Schedule Approvals counts sections, not individual class rows.
function pending_section_count($pdo) {
    return (int)$pdo->query(
        "SELECT COUNT(DISTINCT CONCAT(program, '|', year_level, '|', section))
         FROM room_schedules WHERE status = 'submitted'"
    )->fetchColumn();
}

// Room rows with the same live status used by the dashboard and availability pages.
function room_snapshot($pdo, $dayNum = null, $nowTime = null) {
    $dayNum  = $dayNum ?? (int)date('N');
    $nowTime = $nowTime ?? date('H:i:s');

    $rooms = $pdo->query(
        'SELECT id, room_no, type, floor, seats, status FROM rooms ORDER BY room_no'
    )->fetchAll();

    $current = $pdo->prepare(
        'SELECT DISTINCT room_id FROM room_schedules
         WHERE day_num = ? AND start_time <= ? AND end_time > ?'
    );
    $current->execute([$dayNum, $nowTime, $nowTime]);
    $occupied = array_fill_keys(array_map('intval', $current->fetchAll(PDO::FETCH_COLUMN)), true);

    $today = $pdo->prepare('SELECT DISTINCT room_id FROM room_schedules WHERE day_num = ?');
    $today->execute([$dayNum]);
    $used = array_fill_keys(array_map('intval', $today->fetchAll(PDO::FETCH_COLUMN)), true);

    $floors = [];
    $occupiedCount = 0;
    $maintenanceCount = 0;
    foreach ($rooms as &$room) {
        $id = (int)$room['id'];
        if ($room['status'] === 'maintenance') {
            $room['live_status'] = 'maintenance';
            $maintenanceCount++;
        } elseif (isset($occupied[$id])) {
            $room['live_status'] = 'occupied';
            $occupiedCount++;
        } else {
            $room['live_status'] = 'available';
        }
        $floors[(int)$room['floor']][] = $room;
    }
    unset($room);

    $utilization = [];
    foreach ($floors as $floor => $floorRooms) {
        $usedOnFloor = 0;
        foreach ($floorRooms as $floorRoom) {
            if (isset($used[(int)$floorRoom['id']])) {
                $usedOnFloor++;
            }
        }
        $utilization[$floor] = $floorRooms
            ? (int)round($usedOnFloor / count($floorRooms) * 100)
            : 0;
    }

    $usedCount = 0;
    foreach ($rooms as $room) {
        if (isset($used[(int)$room['id']])) {
            $usedCount++;
        }
    }

    $total = count($rooms);
    return [
        'rooms'       => $rooms,
        'floors'      => $floors,
        'total'       => $total,
        'occupied'    => $occupiedCount,
        'maintenance' => $maintenanceCount,
        'available'   => $total - $occupiedCount - $maintenanceCount,
        'utilization' => $utilization,
        'overall'     => $total ? (int)round($usedCount / $total * 100) : 0,
    ];
}

// Server-side password policy. Returns an error message, or null when valid.
function password_policy_error($password) {
    if (strlen($password) < 8) {
        return 'The new password must be at least 8 characters.';
    }
    if (!preg_match('/[A-Z]/', $password)) {
        return 'The new password must contain an uppercase letter.';
    }
    if (!preg_match('/[a-z]/', $password)) {
        return 'The new password must contain a lowercase letter.';
    }
    if (!preg_match('/\d/', $password)) {
        return 'The new password must contain a number.';
    }
    if (!preg_match('/[^A-Za-z0-9]/', $password)) {
        return 'The new password must contain a symbol.';
    }
    return null;
}

// Next free Employee ID, e.g. EMP-0013.
function generate_employee_id($pdo) {
    $last = (int)$pdo->query(
        "SELECT COALESCE(MAX(CAST(SUBSTRING(employee_id, 5) AS UNSIGNED)), 0)
         FROM users WHERE employee_id LIKE 'EMP-%'"
    )->fetchColumn();
    return 'EMP-' . str_pad((string)($last + 1), 4, '0', STR_PAD_LEFT);
}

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

// Temporary passwords must be changed before any other page is used.
if (session_status() === PHP_SESSION_ACTIVE && isset($_SESSION['user'])) {
    $currentPage = basename($_SERVER['PHP_SELF'] ?? '');
    if ($currentPage !== 'set-password.php' && $currentPage !== 'logout.php') {
        $pwCheck = $pdo->prepare('SELECT must_change_password FROM users WHERE email = ?');
        $pwCheck->execute([$_SESSION['user']]);
        if ((int)$pwCheck->fetchColumn() === 1) {
            header('Location: set-password.php');
            exit;
        }
    }
}
