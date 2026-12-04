<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$types    = ['General Classroom', 'Drawing Room', 'Sound Engineering', 'EMC Lab', 'Computer Lab'];
$statuses = ['available' => 'Available', 'maintenance' => 'Maintenance'];

function rm_flash($msg, $type) {
    $_SESSION['rm_msg']  = $msg;
    $_SESSION['rm_type'] = $type;
}

// ---------- POST: save / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        rm_flash('Invalid request. Please try again.', 'error');
    } else {
        $act = $_POST['action'] ?? '';

        if ($act === 'save') {
            $id     = (int)($_POST['room_id'] ?? 0);
            $no     = trim($_POST['room_no'] ?? '');
            $type   = $_POST['type'] ?? '';
            $floor  = (int)($_POST['floor'] ?? 0);
            $seats  = (int)($_POST['seats'] ?? 0);
            $status = $_POST['status'] ?? 'available';

            $err = '';
            if ($no === '' || strlen($no) > 10) {
                $err = 'Enter the room number (up to 10 characters).';
            } elseif (!in_array($type, $types, true)) {
                $err = 'Select a valid room type.';
            } elseif ($floor < 1 || $floor > 10) {
                $err = 'Floor must be between 1 and 10.';
            } elseif ($seats < 1 || $seats > 500) {
                $err = 'Seats must be between 1 and 500.';
            } elseif (!isset($statuses[$status])) {
                $err = 'Select a valid status.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM rooms WHERE room_no = ? AND id <> ?');
                $dup->execute([$no, $id]);
                if ($dup->fetch()) {
                    $err = 'A room with this number already exists.';
                }
            }

            if ($err !== '') {
                rm_flash($err, 'error');
            } elseif ($id > 0) {
                $pdo->prepare('UPDATE rooms SET room_no = ?, type = ?, floor = ?, seats = ?, status = ? WHERE id = ?')
                    ->execute([$no, $type, $floor, $seats, $status, $id]);
                audit_log($pdo, 'room_updated', "Floor $floor, $seats seats, $status", "Room $no");
                rm_flash("Room $no updated.", 'success');
            } else {
                $pdo->prepare('INSERT INTO rooms (room_no, type, floor, seats, status) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$no, $type, $floor, $seats, $status]);
                audit_log($pdo, 'room_created', "Floor $floor, $seats seats, $status", "Room $no");
                rm_flash("Room $no added.", 'success');
            }
        }

        if ($act === 'delete') {
            $roomId = (int)($_POST['room_id'] ?? 0);
            $roomNo = $pdo->prepare('SELECT room_no FROM rooms WHERE id = ?');
            $roomNo->execute([$roomId]);
            $roomNo = $roomNo->fetchColumn();
            $pdo->prepare('DELETE FROM rooms WHERE id = ?')
                ->execute([$roomId]);
            audit_log($pdo, 'room_deleted', 'Room and its classes deleted', 'Room ' . $roomNo);
            rm_flash('Room and its classes deleted.', 'success');
        }
    }

    header('Location: room-management.php');
    exit;
}

// ---------- Flash ----------
$msg     = $_SESSION['rm_msg']  ?? '';
$msgType = $_SESSION['rm_type'] ?? '';
unset($_SESSION['rm_msg'], $_SESSION['rm_type']);

// ---------- Data ----------
$fFloor = $_GET['floor'] ?? '';
$editId = (int)($_GET['edit'] ?? 0);

$floors = $pdo->query('SELECT DISTINCT floor FROM rooms ORDER BY floor')->fetchAll(PDO::FETCH_COLUMN);

$sql    = 'SELECT * FROM rooms';
$params = [];
if ($fFloor !== '') {
    $sql .= ' WHERE floor = ?';
    $params[] = (int)$fFloor;
}
$sql .= ' ORDER BY room_no';
$st = $pdo->prepare($sql);
$st->execute($params);
$rooms = $st->fetchAll();

$edit = null;
if ($editId > 0) {
    $e = $pdo->prepare('SELECT * FROM rooms WHERE id = ?');
    $e->execute([$editId]);
    $edit = $e->fetch() ?: null;
}
$form = $edit ?: ['id' => 0, 'room_no' => '', 'type' => $types[0], 'floor' => 2, 'seats' => 40, 'status' => 'available'];

$snapshot = room_snapshot($pdo);
$totalRooms = $snapshot['total'];
$availRooms = $snapshot['available'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Management – Class Scheduler</title>
    <link rel="stylesheet" href="style/admin.css">
<link rel="stylesheet" href="style/sidebar.css">
<link rel="stylesheet" href="style/navbar.css">
<link rel="stylesheet" href="style/responsive.css">
<link rel="stylesheet" href="style/theme.css">

</head>
<body>

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main class="main">

    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Room Management</h1>
            <p>Add, edit, or delete campus rooms.</p>
        </div>
        <a href="#roomForm" class="btn btn-primary">+ Add room</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="stats">
        <div class="stat"><div class="label">Total rooms</div><div class="value"><?= $totalRooms ?></div></div>
        <div class="stat"><div class="label">Available now</div><div class="value"><?= $availRooms ?></div></div>
        <div class="stat"><div class="label">Occupied now</div><div class="value"><?= $snapshot['occupied'] ?></div></div>
        <div class="stat"><div class="label">Maintenance</div><div class="value"><?= $snapshot['maintenance'] ?></div></div>
    </div>

    <!-- Filter -->
    <form method="get" class="card filters">
        <div>
            <label>Floor</label>
            <select name="floor" data-autosubmit>
                <option value="">All floors</option>
                <?php foreach ($floors as $f): ?>
                    <option value="<?= $f ?>" <?= (string)$f === (string)$fFloor ? 'selected' : '' ?>>Floor <?= $f ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <!-- Add / edit form -->
    <section class="card" id="roomForm">
        <div class="card-head">
            <div>
                <div class="card-title"><?= $edit ? 'Edit Room ' . htmlspecialchars($edit['room_no']) : 'Add room' ?></div>
                <div class="card-sub">The room number must be unique.</div>
            </div>
            <?php if ($edit): ?>
                <a class="btn btn-sm" href="room-management.php">Cancel edit</a>
            <?php endif; ?>
        </div>

        <form method="post" action="room-management.php" class="form-grid">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="save">
            <input type="hidden" name="room_id" value="<?= (int)$form['id'] ?>">

            <div>
                <label>Room No.</label>
                <input type="text" name="room_no" maxlength="10" value="<?= htmlspecialchars($form['room_no']) ?>" required>
            </div>
            <div>
                <label>Room type</label>
                <select name="type">
                    <?php foreach ($types as $t): ?>
                        <option value="<?= $t ?>" <?= $t === $form['type'] ? 'selected' : '' ?>><?= $t ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Floor</label>
                <input type="number" name="floor" min="1" max="10" value="<?= (int)$form['floor'] ?>" required>
            </div>
            <div>
                <label>Seats</label>
                <input type="number" name="seats" min="1" max="500" value="<?= (int)$form['seats'] ?>" required>
            </div>
            <div>
                <label>Status</label>
                <select name="status">
                    <?php foreach ($statuses as $k => $label): ?>
                        <option value="<?= $k ?>" <?= $k === $form['status'] ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $edit ? 'Save changes' : '+ Add room' ?>
                </button>
            </div>
        </form>
    </section>

    <!-- Rooms table -->
    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Room</th>
                    <th>Floor</th>
                    <th>Room type</th>
                    <th>Capacity</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rooms)): ?>
                    <tr><td colspan="6" class="empty">No rooms yet.</td></tr>
                <?php endif; ?>

                <?php foreach ($rooms as $r): ?>
                    <tr>
                        <td><strong>Room <?= htmlspecialchars($r['room_no']) ?></strong></td>
                        <td>Floor <?= (int)$r['floor'] ?></td>
                        <td><?= htmlspecialchars($r['type']) ?></td>
                        <td><?= (int)$r['seats'] ?> seats</td>
                        <td>
                            <span class="tag <?= htmlspecialchars($r['status']) ?>">
                                <?= htmlspecialchars($statuses[$r['status']] ?? ucfirst($r['status'])) ?>
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="actions">
                                <a class="btn btn-sm" href="?edit=<?= (int)$r['id'] ?>&floor=<?= urlencode($fFloor) ?>#roomForm">Edit ↗</a>
                                <form method="post" action="room-management.php" class="inline"
                                      data-confirm="Delete this room? Its classes will also be deleted.">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="action" value="delete">
                                    <input type="hidden" name="room_id" value="<?= (int)$r['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-reject">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <div class="footer">
        <span>Changes here affect the room list in Room Plotting and Room Availability.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script src="script/app.js" defer></script>
</body>
</html>