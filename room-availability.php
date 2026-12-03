<?php
session_start();
require 'db.php';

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

foreach ($rooms as $room) {
    $classes = $byRoom[$room['id']] ?? [];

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

    // 30-minute slots mula 7:00 AM hanggang 8:00 PM (26 slots)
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

    $occupied = $current !== null;
    if ($occupied) {
        $countOccupied++;
        $nextAvail = fmt($current['end_time']);
    } elseif ($next) {
        $nextAvail = 'Now · until ' . fmt($next['start_time']);
    } else {
        $nextAvail = 'Now';
    }

    $cards[] = [
        'id'        => $room['id'],
        'room_no'   => $room['room_no'],
        'type'      => $room['type'],
        'seats'     => $room['seats'],
        'floor'     => $room['floor'],
        'occupied'  => $occupied,
        'current'   => $current,
        'next'      => $next,
        'nextAvail' => $nextAvail,
        'slots'     => $slots,
    ];
}

$countAvailable = count($cards) - $countOccupied;

// ---------- Sidebar data ----------
$currentPage = basename($_SERVER['PHP_SELF']);

function viewLink($v) {
    return '?' . http_build_query(array_merge($_GET, ['view' => $v]));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Availability – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f7f7f9; color: #111827;
            display: flex; min-height: 100vh;
        }

        .main { margin-left: 220px; flex: 1; padding: 22px 30px; min-width: 0; }

        .topbar {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 11px; color: #6b7280; margin-bottom: 26px;
        }
        .topbar .crumb span { color: #111827; font-weight: 600; }
        .topbar .right { display: flex; align-items: center; gap: 14px; }
        .topbar .semester { color: #9d174d; }

        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
        .eyebrow { font-size: 9px; letter-spacing: .12em; text-transform: uppercase; color: #9ca3af; margin-bottom: 6px; }
        .head h1 { font-size: 28px; font-weight: 700; margin-bottom: 4px; }
        .head p  { font-size: 12px; color: #6b7280; }
        .btn-create {
            background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff;
            border: none; border-radius: 8px; padding: 10px 16px;
            font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;
        }

        .meta {
            display: flex; justify-content: space-between; align-items: center;
            margin: 22px 0 14px; font-size: 11px; color: #6b7280;
        }
        .meta .dot { color: #10b981; }

        /* ---------- Filter bar ---------- */
        .filters {
            background: #fff; border: 1px solid #ececf1; border-radius: 12px;
            padding: 14px; display: flex; gap: 10px; align-items: center; flex-wrap: wrap;
            margin-bottom: 14px;
        }
        .filters select, .filters input[type=date] {
            border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px;
            font-size: 11px; font-family: inherit; color: #111827; background: #fff; min-width: 130px;
        }
        .filters .apply {
            border: none; border-radius: 8px; padding: 8px 14px; font-size: 11px; font-weight: 600;
            background: #701A46; color: #fff; cursor: pointer; font-family: inherit;
        }
        .filters .spacer { flex: 1; }

        /* ---------- Tabs & legend ---------- */
        .toolbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 16px; flex-wrap: wrap; gap: 10px; }
        .tabs {
            display: inline-flex; background: #fdf2f8; border: 1px solid #fbcfe8;
            border-radius: 9px; padding: 3px; gap: 2px;
        }
        .tabs a {
            padding: 6px 14px; border-radius: 7px; font-size: 11px; color: #9d174d;
            text-decoration: none; font-weight: 500;
        }
        .tabs a.active { background: #fff; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .legend { display: flex; gap: 14px; font-size: 10px; color: #6b7280; }
        .legend span::before {
            content: ""; display: inline-block; width: 7px; height: 7px;
            border-radius: 50%; margin-right: 5px;
        }
        .legend .lg-av::before { background: #10b981; }
        .legend .lg-sc::before { background: #db2777; }

        /* ---------- Cards grid ---------- */
        .grid {
            display: grid; grid-template-columns: repeat(4, 1fr); gap: 14px;
        }
        .card {
            background: #fff; border: 1px solid #ececf1; border-radius: 12px;
            padding: 16px; display: flex; flex-direction: column;
        }
        .card-top { display: flex; justify-content: space-between; align-items: flex-start; margin-bottom: 10px; }
        .card-icon { font-size: 16px; color: #9ca3af; }
        .pill {
            font-size: 9px; font-weight: 600; padding: 3px 9px; border-radius: 99px;
        }
        .pill.occupied  { background: #fdf2f8; color: #9d174d; }
        .pill.available { background: #ecfdf5; color: #047857; }

        .card h3 { font-size: 18px; font-weight: 700; margin-bottom: 2px; }
        .card .meta-line { font-size: 10px; color: #9ca3af; margin-bottom: 12px; }

        .sep { border-top: 1px solid #f0f0f3; margin: 10px 0; }
        .label { font-size: 9px; color: #9ca3af; text-transform: uppercase; letter-spacing: .06em; }
        .value { font-size: 12px; font-weight: 600; color: #111827; margin-top: 2px; margin-bottom: 8px; }
        .value.muted { font-weight: 500; color: #374151; }

        .timeline {
            display: grid; grid-template-columns: repeat(26, 1fr); gap: 2px;
            margin-top: 6px;
        }
        .slot { height: 10px; border-radius: 2px; background: #dcfce7; }
        .slot.busy { background: #f9a8d4; }
        .axis { display: flex; justify-content: space-between; font-size: 8px; color: #9ca3af; margin-top: 3px; }

        .btn-view {
            display: block; text-align: center; margin-top: 12px;
            border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px;
            font-size: 11px; color: #111827; text-decoration: none; font-weight: 500;
        }
        .btn-view:hover { background: #f9fafb; }

        .empty {
            background: #fff; border: 1px solid #ececf1; border-radius: 12px;
            text-align: center; padding: 36px; color: #9ca3af; font-size: 12px;
        }

        /* ---------- List view ---------- */
        .table-card { background: #fff; border: 1px solid #ececf1; border-radius: 12px; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; font-weight: 600; padding: 12px 16px; border-bottom: 1px solid #ececf1;
        }
        td { padding: 12px 16px; border-bottom: 1px solid #f3f3f6; color: #374151; }
        tr:last-child td { border-bottom: none; }

        .footer { display: flex; justify-content: space-between; margin-top: 16px; font-size: 10px; color: #9ca3af; }

        @media (max-width: 1200px) { .grid { grid-template-columns: repeat(3, 1fr); } }
        @media (max-width: 900px) {
            .main { margin-left: 0; padding: 16px; }
            .grid { grid-template-columns: repeat(2, 1fr); }
        }
        @media (max-width: 560px) { .grid { grid-template-columns: 1fr; } }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Room Availability</span></div>
        <div class="right">
            <span class="semester">● First Semester, AY 2025–2026</span>
        </div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Room Availability</h1>
            <p>Find the right space. Make every hour count.</p>
        </div>
        <a href="schedule-calendar.php" class="btn-create">+ Create schedule</a>
    </div>

    <div class="meta">
        <div><span class="dot">●</span> <?= $dt->format('l, F j, Y') ?> · <?= $isToday ? 'Today' : 'Selected date' ?></div>
        <div><?= $countAvailable ?> available · <?= $countOccupied ?> occupied</div>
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
        <div class="empty">Walang kuwarto na tumutugma sa filter.</div>

    <?php elseif ($view === 'day'): ?>
        <div class="grid">
            <?php foreach ($cards as $c): ?>
                <div class="card">
                    <div class="card-top">
                        <div class="card-icon">▢</div>
                        <span class="pill <?= $c['occupied'] ? 'occupied' : 'available' ?>">
                            <?= $c['occupied'] ? 'Occupied' : 'Available' ?>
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
                            No upcoming classes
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
                                <span class="pill <?= $c['occupied'] ? 'occupied' : 'available' ?>">
                                    <?= $c['occupied'] ? 'Occupied' : 'Available' ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($c['next']): ?>
                                    <?= fmt($c['next']['start_time']) ?> · <?= htmlspecialchars($c['next']['course']) ?>
                                <?php else: ?>
                                    No upcoming classes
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

</body>
</html>