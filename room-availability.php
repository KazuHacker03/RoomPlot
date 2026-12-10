<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

function fmt($time) {
    return date('g:i A', strtotime($time));
}

// ---------- Filters ----------
$date  = $_GET['date'] ?? date('Y-m-d');
$dt    = DateTime::createFromFormat('Y-m-d', $date);
if (!$dt) {
    $date = date('Y-m-d');
    $dt   = new DateTime($date);
}

$floor = $_GET['floor'] ?? '';
$type  = $_GET['type'] ?? '';
$view  = ($_GET['view'] ?? 'day') === 'list' ? 'list' : 'day';

$dayNum  = (int)$dt->format('N');
$isToday = $date === date('Y-m-d');
$nowTime = date('H:i:s');

// ---------- Dropdown options ----------
$floors = $pdo->query('SELECT DISTINCT floor FROM rooms ORDER BY floor')->fetchAll(PDO::FETCH_COLUMN);
$types  = $pdo->query('SELECT DISTINCT type FROM rooms ORDER BY type')->fetchAll(PDO::FETCH_COLUMN);

// ---------- Rooms (with filters) ----------
$where  = [];
$params = [];
if ($floor !== '') { $where[] = 'floor = ?'; $params[] = (int)$floor; }
if ($type !== '')  { $where[] = 'type = ?';  $params[] = $type; }

$sql = 'SELECT * FROM rooms' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY room_no';
$st  = $pdo->prepare($sql);
$st->execute($params);
$rooms = $st->fetchAll();

// ---------- Schedules for this weekday ----------
$sc = $pdo->prepare('SELECT * FROM room_schedules WHERE day_num = ? ORDER BY start_time');
$sc->execute([$dayNum]);
$byRoom = [];
foreach ($sc->fetchAll() as $s) {
    $byRoom[$s['room_id']][] = $s;
}

// ---------- Status per room ----------
$cards = [];
$countOccupied = 0;
$countMaintenance = 0;

foreach ($rooms as $room) {
    $classes = $byRoom[$room['id']] ?? [];
    $maintenance = $room['status'] === 'maintenance';

    $current = null;
    $next    = null;
    foreach ($classes as $c) {
        if ($isToday && $c['start_time'] <= $nowTime && $nowTime < $c['end_time']) {
            $current = $c;
        }
        if ($next === null && (!$isToday || $c['start_time'] > $nowTime)) {
            $next = $c;
        }
    }

    // 30-minute slots from 7:00 AM to 8:00 PM (26 slots)
    $slots = [];
    for ($m = 7 * 60; $m < 20 * 60; $m += 30) {
        $t    = sprintf('%02d:%02d:00', intdiv($m, 60), $m % 60);
        $busy = false;
        foreach ($classes as $c) {
            if ($c['start_time'] <= $t && $t < $c['end_time']) {
                $busy = true;
                break;
            }
        }
        $slots[] = $busy;
    }

    $occupied = !$maintenance && $current !== null;
    if ($maintenance) {
        $countMaintenance++;
        $nextAvail = 'Unavailable for maintenance';
    } elseif ($occupied) {
        $countOccupied++;
        $nextAvail = 'Until ' . fmt($current['end_time']);
    } elseif ($next) {
        $nextAvail = 'Free until ' . fmt($next['start_time']);
    } elseif ($isToday) {
        $nextAvail = 'No more classes today';
    } else {
        $nextAvail = 'No classes scheduled';
    }

    $cards[] = [
        'id'          => $room['id'],
        'room_no'     => $room['room_no'],
        'type'        => $room['type'],
        'seats'       => $room['seats'],
        'floor'       => $room['floor'],
        'occupied'    => $occupied,
        'maintenance' => $maintenance,
        'current'     => $current,
        'next'        => $next,
        'nextAvail'   => $nextAvail,
        'slots'       => $slots,
    ];
}

$countAvailable = count($cards) - $countOccupied - $countMaintenance;

// ---------- Sidebar data ----------
$currentPage = basename($_SERVER['PHP_SELF']);

function viewLink($v) {
    return '?' . http_build_query(array_merge($_GET, ['view' => $v]));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Availability – Class Scheduler</title>
    
<link rel="stylesheet" href="style/room-availability.css">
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
            <h1>Room Availability</h1>
            <p>Find the right space. Make every hour count.</p>
        </div>
        <?php if (can_edit($pdo)): ?>
            <a href="schedule-calendar.php" class="btn-create">+ Create schedule</a>
        <?php endif; ?>
    </div>

    <div class="meta">
        <div><span class="dot">●</span> <?= $dt->format('l, F j, Y') ?> · <?= $isToday ? 'Today' : 'Selected date' ?></div>
        <div>
            <span data-count="total"><?= count($cards) ?></span> total ·
            <span data-count="available"><?= $countAvailable ?></span> available ·
            <span data-count="occupied"><?= $countOccupied ?></span> occupied
        </div>
    </div>

    <form method="get" class="filters">
        <input type="hidden" name="view" value="<?= $view ?>">

        <select name="floor">
            <option value="">All floors</option>
            <?php foreach ($floors as $f): ?>
                <option value="<?= $f ?>" <?= (string)$f === (string)$floor ? 'selected' : '' ?>>Floor <?= $f ?></option>
            <?php endforeach; ?>
        </select>

        <select name="type">
            <option value="">All types</option>
            <?php foreach ($types as $t): ?>
                <option value="<?= htmlspecialchars($t) ?>" <?= $t === $type ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
            <?php endforeach; ?>
        </select>

        <span class="spacer"></span>

        <input type="date" name="date" value="<?= htmlspecialchars($date) ?>">
        <button type="submit" class="apply">Apply</button>
    </form>

    <div class="toolbar">
        <div class="tabs">
            <a href="<?= viewLink('day') ?>" class="<?= $view === 'day' ? 'active' : '' ?>">Day</a>
            <a href="<?= viewLink('list') ?>" class="<?= $view === 'list' ? 'active' : '' ?>">List</a>
        </div>
        <div class="legend">
            <span class="lg-av">Available</span>
            <span class="lg-sc">Scheduled</span>
        </div>
    </div>

    <?php if (empty($cards)): ?>
        <div class="empty">No rooms match the filter.</div>

    <?php elseif ($view === 'day'): ?>
        <div class="grid">
            <?php foreach ($cards as $c): ?>
                <div class="card">
                    <div class="card-top">
                        <div class="card-icon">▢</div>
                        <span class="pill <?= $c['maintenance'] ? 'maintenance' : ($c['occupied'] ? 'occupied' : 'available') ?>">
                            <?= $c['maintenance'] ? 'Maintenance' : ($c['occupied'] ? 'Occupied' : 'Available') ?>
                        </span>
                    </div>

                    <h3>Room <?= htmlspecialchars($c['room_no']) ?></h3>
                    <div class="meta-line"><?= htmlspecialchars($c['type']) ?> · <?= $c['seats'] ?> seats</div>

                    <div class="sep"></div>

                    <div class="label">Next class</div>
                    <div class="value">
                        <?php if ($c['occupied']): ?>
                            <?= htmlspecialchars($c['current']['course']) ?> · <?= htmlspecialchars($c['current']['section']) ?>
                        <?php elseif ($c['next']): ?>
                            <?= fmt($c['next']['start_time']) ?> · <?= htmlspecialchars($c['next']['course']) ?>
                        <?php else: ?>
                            <?= $isToday ? 'No more classes today' : 'No classes scheduled' ?>
                        <?php endif; ?>
                    </div>

                    <div class="label">Next available</div>
                    <div class="value muted"><?= htmlspecialchars($c['nextAvail']) ?></div>

                    <div class="timeline">
                        <?php foreach ($c['slots'] as $busy): ?>
                            <div class="slot <?= $busy ? 'busy' : '' ?>"></div>
                        <?php endforeach; ?>
                    </div>
                    <div class="axis"><span>7 AM</span><span>8 PM</span></div>

                    <a href="schedule-calendar.php?room=<?= $c['id'] ?>" class="btn-view">View timetable ↗</a>
                </div>
            <?php endforeach; ?>
        </div>

    <?php else: ?>
        <div class="table-card">
            <table>
                <thead>
                    <tr>
                        <th>Room</th>
                        <th>Type</th>
                        <th>Seats</th>
                        <th>Status</th>
                        <th>Next class</th>
                        <th>Next available</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cards as $c): ?>
                        <tr>
                            <td><strong>Room <?= htmlspecialchars($c['room_no']) ?></strong></td>
                            <td><?= htmlspecialchars($c['type']) ?></td>
                            <td><?= $c['seats'] ?></td>
                            <td>
                                <span class="pill <?= $c['maintenance'] ? 'maintenance' : ($c['occupied'] ? 'occupied' : 'available') ?>">
                                    <?= $c['maintenance'] ? 'Maintenance' : ($c['occupied'] ? 'Occupied' : 'Available') ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($c['next']): ?>
                                    <?= fmt($c['next']['start_time']) ?> · <?= htmlspecialchars($c['next']['course']) ?>
                                <?php else: ?>
                                    <?= $isToday ? 'No more classes today' : 'No classes scheduled' ?>
                                <?php endif; ?>
                            </td>
                            <td><?= htmlspecialchars($c['nextAvail']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="footer">
        <span>Status is based on the class schedule for the selected day.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script src="script/app.js" defer></script>
</body>
</html>