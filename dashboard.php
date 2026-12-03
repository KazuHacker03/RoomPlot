<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

// Get the signed-in user's name and role
$me = $pdo->prepare('SELECT full_name, role FROM users WHERE email = ?');
$me->execute([$_SESSION['user']]);
$user = $me->fetch() ?: ['full_name' => $_SESSION['user'], 'role' => ''];
$userRole = $user['role'] ?: 'User';

// ---------- Sample data (replace with database queries later) ----------
$stats = [
    ['label' => 'Total Classrooms', 'value' => 40, 'sub' => 'Across all floors', 'color' => 'blue'],
    ['label' => 'Occupied Now',     'value' => 7,  'sub' => 'Currently in use',  'color' => 'purple'],
    ['label' => 'Available Now',    'value' => 33, 'sub' => 'Ready for use',     'color' => 'green'],
    ['label' => 'Classes Today',    'value' => 9,  'sub' => 'Scheduled today',   'color' => 'pink'],
    ['label' => 'Pending Approval', 'value' => 10, 'sub' => 'Awaiting decision', 'color' => 'orange'],
    ['label' => 'Review Alerts',    'value' => 8,  'sub' => 'Needs attention',   'color' => 'red'],
];

$statuses = ['available', 'occupied', 'maintenance', 'reserved'];
$floors = [];
for ($f = 2; $f <= 5; $f++) {
    for ($r = 1; $r <= 10; $r++) {
        $no = $f * 100 + $r;
        $floors[$f][] = ['no' => $no, 'status' => $statuses[($f + $r) % 4]];
    }
}

$utilization = [
    ['floor' => 'Floor 1', 'pct' => 15],
    ['floor' => 'Floor 2', 'pct' => 6],
    ['floor' => 'Floor 3', 'pct' => 0],
    ['floor' => 'Floor 4', 'pct' => 1],
    ['floor' => 'Floor 5', 'pct' => 0],
];
$overallUtil = 5;

$scope = schedule_scope($pdo);
$todayStmt = $pdo->prepare(
    'SELECT s.*, r.room_no
     FROM room_schedules s JOIN rooms r ON r.id = s.room_id
     WHERE s.day_num = ? AND (' . $scope['where'] . ')
     ORDER BY s.start_time'
);
$todayStmt->execute(array_merge([(int)date('N')], $scope['params']));
$timetable = array_map(fn($r) => [
    'room'      => $r['room_no'],
    'time'      => date('g:i A', strtotime($r['start_time'])) . ' – ' . date('g:i A', strtotime($r['end_time'])),
    'course'    => $r['course'],
    'program'   => trim($r['program'] . ' ' . $r['year_level'] . $r['section']),
    'professor' => $r['professor'],
    'status'    => ucfirst($r['status']),
], $todayStmt->fetchAll());

$stats[3]['value'] = count($timetable);

$currentDate = date('l, F j, Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard – Class Scheduler</title>
    
<link rel="stylesheet" href="style/dashboard.css">
<link rel="stylesheet" href="style/sidebar.css">
<link rel="stylesheet" href="style/navbar.css">
<link rel="stylesheet" href="style/responsive.css">

</head>
<body>

<?php include __DIR__ . '/includes/sidebar.php'; ?>


<main class="main">

    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <section class="hero">
        <h1>A clear view of your campus.</h1>
        <p>Here's what's happening across your classrooms today.</p>
        <div class="hero-actions">
            <a href="schedule-reports.php" class="btn">View reports</a>
            <?php if (can_edit($pdo)): ?>
                <a href="schedule-calendar.php" class="btn btn-primary">+ Create schedule</a>
            <?php endif; ?>
        </div>
    </section>

    <div class="date-bar">
        <div><span class="live-dot">●</span> <?= $currentDate ?> · Week 9 of 18</div>
        <div>Viewing as: <strong><?= htmlspecialchars($userRole) ?></strong></div>
    </div>

    <!-- Stat cards -->
    <section class="stats">
        <?php foreach ($stats as $s): ?>
            <div class="stat-card <?= $s['color'] ?>">
                <div class="stat-label"><?= htmlspecialchars($s['label']) ?></div>
                <div class="stat-value"><?= $s['value'] ?></div>
                <div class="stat-sub"><?= htmlspecialchars($s['sub']) ?></div>
            </div>
        <?php endforeach; ?>
    </section>

    <!-- Campus availability + utilization -->
    <section class="row row-main">
        <div class="panel">
            <div class="panel-head">
                <div>
                    <div class="panel-title">Campus availability</div>
                    <div class="panel-sub">Live status for all floors</div>
                </div>
                <a href="room-availability.php" class="link">Explore rooms →</a>
            </div>

            <div class="legend">
                <span><i style="background:#10b981"></i>Available</span>
                <span><i style="background:#3b82f6"></i>Occupied</span>
                <span><i style="background:#f97316"></i>Maintenance</span>
                <span><i style="background:#8b5cf6"></i>Reserved</span>
            </div>

            <?php foreach ($floors as $floorNum => $rooms): ?>
                <div class="floor-row">
                    <div class="floor-label">Floor<b><?= $floorNum ?></b></div>
                    <div class="room-grid">
                        <?php foreach ($rooms as $room): ?>
                            <div class="room <?= $room['status'] ?>">
                                <b><?= $room['no'] ?></b>
                                <small><?= ucfirst($room['status']) ?></small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <div class="panel">
            <div class="panel-head">
                <div>
                    <div class="panel-title">Floor utilization</div>
                    <div class="panel-sub">Occupancy across floors</div>
                </div>
            </div>

            <div class="donut-wrap">
                <div class="donut" style="--util: <?= $overallUtil ?>%;">
                    <div class="donut-inner">
                        <b><?= $overallUtil ?>%</b>
                        <small>Campus utilization</small>
                    </div>
                </div>
            </div>

            <?php foreach ($utilization as $u): ?>
                <div class="util-item">
                    <div class="util-head">
                        <span><?= $u['floor'] ?></span>
                        <span><?= $u['pct'] ?>%</span>
                    </div>
                    <div class="bar"><span style="width: <?= $u['pct'] ?>%"></span></div>
                </div>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- Timetable -->
    <section class="panel">
        <div class="panel-head">
            <div>
                <div class="panel-title">Today's timetable</div>
                <div class="panel-sub">All classes scheduled for today</div>
            </div>
            <a href="schedule-calendar.php" class="link">Full calendar →</a>
        </div>

        <table>
            <thead>
                <tr>
                    <th>Room</th>
                    <th>Time</th>
                    <th>Course</th>
                    <th>Program / Section</th>
                    <th>Professor</th>
                    <th>Status</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($timetable as $t): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($t['room']) ?></strong></td>
                        <td><?= htmlspecialchars($t['time']) ?></td>
                        <td><?= htmlspecialchars($t['course']) ?></td>
                        <td><?= htmlspecialchars($t['program']) ?></td>
                        <td><?= htmlspecialchars($t['professor']) ?></td>
                        <td>
                            <span class="tag <?= strtolower($t['status']) ?>">
                                <?= htmlspecialchars($t['status']) ?>
                            </span>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

</main>

<script src="script/app.js" defer></script>
</body>
</html>