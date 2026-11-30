<?php
session_start();
if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

$userEmail = $_SESSION['user'];
$userName  = 'Harold Cacho';
$userRole  = 'Administrator';

// ---------- Sample data (palitan ng database queries later) ----------
$stats = [
    ['label' => 'Total Classrooms', 'value' => 40, 'sub' => 'Across all floors',  'color' => 'blue'],
    ['label' => 'Occupied Now',     'value' => 7,  'sub' => 'Currently in use',   'color' => 'purple'],
    ['label' => 'Available Now',    'value' => 33, 'sub' => 'Ready for use',      'color' => 'green'],
    ['label' => 'Classes Today',    'value' => 9,  'sub' => 'Scheduled today',    'color' => 'pink'],
    ['label' => 'Pending Approval', 'value' => 10, 'sub' => 'Awaiting decision',  'color' => 'orange'],
    ['label' => 'Review Alerts',    'value' => 8,  'sub' => 'Needs attention',    'color' => 'red'],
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

$timetable = [
    ['room' => '201', 'time' => '08:00 - 09:30', 'course' => 'CS101',   'program' => 'BSCS 1A', 'professor' => 'Dr. Reyes',   'status' => 'Ongoing'],
    ['room' => '305', 'time' => '09:00 - 10:30', 'course' => 'MATH201', 'program' => 'BSIT 2B', 'professor' => 'Prof. Santos', 'status' => 'Upcoming'],
    ['room' => '112', 'time' => '10:00 - 11:30', 'course' => 'ENG105',  'program' => 'BSED 1C', 'professor' => 'Ms. Cruz',    'status' => 'Upcoming'],
    ['room' => '408', 'time' => '13:00 - 14:30', 'course' => 'PHY110',  'program' => 'BSEE 3A', 'professor' => 'Dr. Lim',     'status' => 'Completed'],
];

$currentDate = date('l, F j, Y');
$currentPage = basename($_SERVER['PHP_SELF']);

$navMain = [
    ['href' => 'dashboard.php',         'label' => 'Dashboard',          'icon' => '▦'],
    ['href' => 'room-availability.php', 'label' => 'Room Availability',  'icon' => '🏢'],
    ['href' => 'room-mapping.php',      'label' => 'Room Mapping',       'icon' => '＋'],
    ['href' => 'schedule-calendar.php', 'label' => 'Schedule Calendar',  'icon' => '🗓'],
    ['href' => 'schedule-reports.php',  'label' => 'Schedule Reports',   'icon' => '📊'],
];
$navManage = [
    ['href' => 'programs-sections.php',    'label' => 'Programs & Sections',   'icon' => '📚'],
    ['href' => 'professors-subjects.php',  'label' => 'Professors & Subjects', 'icon' => '👨‍🏫'],
    ['href' => 'room-management.php',      'label' => 'Room Management',       'icon' => '🚪'],
    ['href' => 'access-requests.php',      'label' => 'Access Requests',       'icon' => '🔑'],
    ['href' => 'audit-log.php',            'label' => 'Audit Log',             'icon' => '📜'],
    ['href' => 'schedule-approvals.php',   'label' => 'Schedule Approvals',    'icon' => '✔'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f5f6fa;
            color: #1f2937;
            display: flex;
            min-height: 100vh;
        }

        /* ---------- Sidebar ---------- */
        .sidebar {
            width: 230px;
            background: #fff;
            border-right: 1px solid #e5e7eb;
            padding: 18px 14px;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; bottom: 0; left: 0;
            overflow-y: auto;
        }
        .brand { display: flex; align-items: center; gap: 10px; margin-bottom: 20px; padding: 0 4px; }
        .brand img { width: 44px; height: 44px; object-fit: contain; flex-shrink: 0; }
        .brand-divider { width: 1px; height: 34px; background: #d1d5db; }
        .brand-name { font-weight: 700; font-size: 14px; }
        .brand-sub  { font-size: 10px; color: #6b7280; margin-top: 2px; }

        .campus-select {
            background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px;
            padding: 9px 12px; margin-bottom: 18px; font-size: 12px;
        }
        .campus-select small { color: #9ca3af; display: block; font-size: 10px; }

        .nav-label {
            font-size: 10px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; margin: 14px 8px 6px;
        }
        .nav a {
            display: flex; align-items: center; gap: 10px;
            padding: 8px 10px; border-radius: 8px;
            color: #4b5563; text-decoration: none; font-size: 13px;
            margin-bottom: 2px;
        }
        .nav a:hover { background: #f3f4f6; }
        .nav a.active { background: #fdf2f8; color: #9d174d; font-weight: 600; }
        .nav a .ico { width: 18px; text-align: center; }

        .help-box {
            margin-top: auto; background: #f9fafb; border: 1px solid #e5e7eb;
            border-radius: 10px; padding: 12px; font-size: 11px; color: #6b7280;
        }
        .help-box strong { color: #1f2937; display: block; margin-bottom: 4px; }
        .help-box a { color: #9d174d; font-weight: 600; text-decoration: none; }

        .user {
            margin-top: 14px; display: flex; align-items: center; gap: 10px;
            padding-top: 12px; border-top: 1px solid #e5e7eb;
        }
        .avatar {
            width: 32px; height: 32px; border-radius: 50%;
            background: #fce7f3; color: #9d174d;
            display: grid; place-items: center; font-weight: 600; font-size: 12px;
        }
        .user-name { font-size: 12px; font-weight: 600; }
        .user-role { font-size: 10px; color: #9ca3af; }
        .logout { margin-left: auto; font-size: 11px; color: #6b7280; text-decoration: none; }

        /* ---------- Main ---------- */
        .main { margin-left: 230px; flex: 1; padding: 24px 30px; }

        .topbar {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 18px; font-size: 12px; color: #6b7280;
        }
        .topbar .crumb span { color: #1f2937; font-weight: 600; }

        .hero h1 { font-size: 24px; font-weight: 700; margin-bottom: 4px; }
        .hero p  { color: #6b7280; font-size: 13px; }
        .hero-actions { display: flex; gap: 10px; margin-top: 14px; }
        .btn {
            padding: 8px 14px; border-radius: 8px; font-size: 12px;
            font-weight: 600; text-decoration: none; border: 1px solid #e5e7eb;
            background: #fff; color: #374151;
        }
        .btn-primary {
            background: linear-gradient(90deg, #701A46 0%, #500724 100%);
            border-color: transparent; color: #fff;
        }

        .date-bar {
            display: flex; justify-content: space-between; align-items: center;
            margin: 18px 0; font-size: 12px; color: #6b7280;
        }
        .live-dot { color: #10b981; font-weight: 600; }

        /* ---------- Stat cards ---------- */
        .stats {
            display: grid; grid-template-columns: repeat(6, 1fr); gap: 12px;
            margin-bottom: 20px;
        }
        .stat-card {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 14px;
        }
        .stat-label { font-size: 11px; color: #6b7280; }
        .stat-value { font-size: 26px; font-weight: 700; margin-top: 8px; }
        .stat-sub   { font-size: 10px; color: #9ca3af; margin-top: 2px; }
        .stat-card.blue   .stat-value { color: #2563eb; }
        .stat-card.purple .stat-value { color: #7c3aed; }
        .stat-card.green  .stat-value { color: #059669; }
        .stat-card.pink   .stat-value { color: #db2777; }
        .stat-card.orange .stat-value { color: #ea580c; }
        .stat-card.red    .stat-value { color: #dc2626; }

        /* ---------- Panels ---------- */
        .row { display: grid; gap: 16px; margin-bottom: 20px; }
        .row-main { grid-template-columns: 2.2fr 1fr; }
        .panel {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 18px;
        }
        .panel-head {
            display: flex; justify-content: space-between; align-items: flex-start;
            margin-bottom: 12px;
        }
        .panel-title { font-size: 14px; font-weight: 700; }
        .panel-sub { font-size: 11px; color: #9ca3af; margin-top: 2px; }
        .link { color: #9d174d; font-size: 12px; font-weight: 600; text-decoration: none; }

        .legend { display: flex; gap: 14px; font-size: 11px; color: #6b7280; margin-bottom: 12px; }
        .legend i {
            display: inline-block; width: 9px; height: 9px;
            border-radius: 3px; margin-right: 5px; vertical-align: middle;
        }

        /* ---------- Campus grid ---------- */
        .floor-row { display: grid; grid-template-columns: 50px 1fr; gap: 10px; align-items: center; margin-bottom: 8px; }
        .floor-label { font-size: 11px; color: #6b7280; }
        .floor-label b { display: block; font-size: 15px; color: #1f2937; }
        .room-grid { display: grid; grid-template-columns: repeat(10, 1fr); gap: 6px; }
        .room {
            border-radius: 8px; padding: 6px 4px; text-align: center;
            font-size: 11px; border: 1px solid transparent;
        }
        .room b { display: block; font-size: 12px; }
        .room small { font-size: 9px; color: #6b7280; }
        .room.available   { background: #ecfdf5; border-color: #a7f3d0; }
        .room.occupied    { background: #eff6ff; border-color: #bfdbfe; }
        .room.maintenance { background: #fff7ed; border-color: #fed7aa; }
        .room.reserved    { background: #f5f3ff; border-color: #ddd6fe; }

        /* ---------- Utilization ---------- */
        .donut-wrap { display: flex; justify-content: center; margin: 10px 0 18px; }
        .donut {
            width: 130px; height: 130px; border-radius: 50%;
            background: conic-gradient(#9d174d 0% var(--util), #e5e7eb var(--util) 100%);
            display: grid; place-items: center;
        }
        .donut-inner {
            width: 96px; height: 96px; border-radius: 50%; background: #fff;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
        }
        .donut-inner b { font-size: 24px; }
        .donut-inner small { font-size: 10px; color: #9ca3af; }

        .util-item { margin-bottom: 11px; font-size: 12px; }
        .util-head { display: flex; justify-content: space-between; margin-bottom: 4px; color: #374151; }
        .bar { height: 6px; background: #f3f4f6; border-radius: 99px; overflow: hidden; }
        .bar span { display: block; height: 100%; background: #9d174d; border-radius: 99px; }

        /* ---------- Table ---------- */
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            text-align: left; font-size: 10px; text-transform: uppercase;
            letter-spacing: .06em; color: #9ca3af; font-weight: 600;
            padding: 9px 8px; border-bottom: 1px solid #e5e7eb;
        }
        td { padding: 11px 8px; border-bottom: 1px solid #f3f4f6; color: #374151; }
        .tag {
            display: inline-block; padding: 3px 9px; border-radius: 99px;
            font-size: 10px; font-weight: 600;
        }
        .tag.ongoing   { background: #ecfdf5; color: #059669; }
        .tag.upcoming  { background: #eff6ff; color: #2563eb; }
        .tag.completed { background: #f3f4f6; color: #6b7280; }

        @media (max-width: 1200px) {
            .stats { grid-template-columns: repeat(3, 1fr); }
            .row-main { grid-template-columns: 1fr; }
        }
        @media (max-width: 760px) {
            .sidebar { display: none; }
            .main { margin-left: 0; padding: 16px; }
            .stats { grid-template-columns: repeat(2, 1fr); }
            .room-grid { grid-template-columns: repeat(5, 1fr); }
        }
    </style>
</head>
<body>

<!-- ============ SIDEBAR ============ -->
<aside class="sidebar">
    <div class="brand">
        <img src="logo.png" alt="City College of San Jose Del Monte logo">
        <div class="brand-divider"></div>
        <div>
            <div class="brand-name">Class Scheduler</div>
            <div class="brand-sub">CCSJDM Academic Management System</div>
        </div>
    </div>

    <div class="campus-select">
        <small>Main Campus</small>
        Main Campus ▾
    </div>

    <div class="nav-label">Workspace</div>
    <nav class="nav">
        <?php foreach ($navMain as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $currentPage === $item['href'] ? 'active' : '' ?>">
                <span class="ico"><?= $item['icon'] ?></span>
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="nav-label">Management</div>
    <nav class="nav">
        <?php foreach ($navManage as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $currentPage === $item['href'] ? 'active' : '' ?>">
                <span class="ico"><?= $item['icon'] ?></span>
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="help-box">
        <strong>A little help with planning?</strong>
        Make room for the best schedule.<br>
        <a href="#">View quick guide →</a>
    </div>

    <div class="user">
        <div class="avatar"><?= strtoupper(substr($userName, 0, 1) . substr(strrchr($userName, ' ') ?: '', 1, 1)) ?></div>
        <div>
            <div class="user-name"><?= htmlspecialchars($userName) ?></div>
            <div class="user-role"><?= htmlspecialchars($userRole) ?></div>
        </div>
        <a href="logout.php" class="logout">Logout</a>
    </div>
</aside>

<!-- ============ MAIN ============ -->
<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Dashboard</span></div>
        <div>First Semester, AY 2026–2027</div>
    </div>

    <section class="hero">
        <h1>A clear view of your campus.</h1>
        <p>Here's what's happening across your classrooms today.</p>
        <div class="hero-actions">
            <a href="schedule-reports.php" class="btn">View reports</a>
            <a href="create-schedule.php" class="btn btn-primary">+ Create schedule</a>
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

</body>
</html>