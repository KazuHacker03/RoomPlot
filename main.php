<?php
// ---------- Sample data (replace with database queries later) ----------
$stats = [
    ['label' => 'Total Classrooms', 'value' => 40, 'sub' => 'Across all floors',   'icon' => '🏫', 'color' => 'blue'],
    ['label' => 'Occupied Now',     'value' => 7,  'sub' => 'Currently in use',    'icon' => '👥', 'color' => 'purple'],
    ['label' => 'Available Now',    'value' => 33, 'sub' => 'Ready for use',       'icon' => '✅', 'color' => 'green'],
    ['label' => 'Classes Today',    'value' => 9,  'sub' => 'Scheduled today',     'icon' => '📅', 'color' => 'pink'],
    ['label' => 'Pending Approval', 'value' => 10, 'sub' => 'Awaiting decision',   'icon' => '⏳', 'color' => 'orange'],
    ['label' => 'Review Alerts',    'value' => 8,  'sub' => 'Needs attention',     'icon' => '⚠️', 'color' => 'red'],
];

$floors = ['Floor 1', 'Floor 2', 'Floor 3', 'Floor 4', 'Floor 5'];

// Room grid: floor number => list of rooms with status
// status: available | occupied | maintenance | reserved
$rooms = [];
$statuses = ['available', 'occupied', 'maintenance', 'reserved'];
for ($f = 2; $f <= 5; $f++) {
    for ($r = 1; $r <= 10; $r++) {
        $roomNo = $f * 100 + $r;
        $status = $statuses[($f + $r) % 4];
        $rooms[$f][] = ['no' => $roomNo, 'status' => $status];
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
    ['room' => '201', 'time' => '08:00 - 09:30', 'course' => 'CS101',  'program' => 'BSCS 1A', 'professor' => 'Dr. Reyes',   'status' => 'Ongoing'],
    ['room' => '305', 'time' => '09:00 - 10:30', 'course' => 'MATH201','program' => 'BSIT 2B', 'professor' => 'Prof. Santos', 'status' => 'Upcoming'],
    ['room' => '112', 'time' => '10:00 - 11:30', 'course' => 'ENG105', 'program' => 'BSED 1C', 'professor' => 'Ms. Cruz',    'status' => 'Upcoming'],
    ['room' => '408', 'time' => '13:00 - 14:30', 'course' => 'PHY110', 'program' => 'BSEE 3A', 'professor' => 'Dr. Lim',     'status' => 'Completed'],
];

$currentDate = date('l, F j, Y');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Class Scheduler – Dashboard</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f4f5f9;
            color: #1f2937;
            display: flex;
            min-height: 100vh;
        }

        /* ---------- Sidebar ---------- */
        .sidebar {
            width: 220px;
            background: #ffffff;
            border-right: 1px solid #e5e7eb;
            padding: 20px 16px;
            display: flex;
            flex-direction: column;
            position: fixed;
            top: 0; bottom: 0; left: 0;
            overflow-y: auto;
        }
        .brand { display: flex; align-items: center; gap: 10px; margin-bottom: 24px; }
        .brand-logo {
            width: 38px; height: 38px; border-radius: 10px;
            background: linear-gradient(135deg, #6366f1, #ec4899);
            display: grid; place-items: center; color: #fff; font-weight: 700;
        }
        .brand-name { font-weight: 700; font-size: 15px; }
        .brand-sub  { font-size: 11px; color: #9ca3af; }

        .campus-select {
            background: #f9fafb; border: 1px solid #e5e7eb; border-radius: 10px;
            padding: 10px 12px; margin-bottom: 20px; font-size: 13px;
        }
        .campus-select small { color: #9ca3af; display: block; font-size: 11px; }

        .nav-label {
            font-size: 11px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; margin: 14px 8px 6px;
        }
        .nav a {
            display: flex; align-items: center; gap: 10px;
            padding: 9px 12px; border-radius: 8px;
            color: #4b5563; text-decoration: none; font-size: 14px;
            margin-bottom: 2px;
        }
        .nav a:hover { background: #f3f4f6; }
        .nav a.active { background: #eef2ff; color: #4f46e5; font-weight: 600; }

        .help-box {
            margin-top: auto; background: #f9fafb; border: 1px solid #e5e7eb;
            border-radius: 10px; padding: 14px; font-size: 12px; color: #6b7280;
        }
        .help-box strong { color: #1f2937; display: block; margin-bottom: 4px; }
        .help-box a { color: #4f46e5; font-weight: 600; text-decoration: none; }

        .user {
            margin-top: 16px; display: flex; align-items: center; gap: 10px;
            padding-top: 14px; border-top: 1px solid #e5e7eb;
        }
        .avatar {
            width: 34px; height: 34px; border-radius: 50%;
            background: #e0e7ff; color: #4f46e5;
            display: grid; place-items: center; font-weight: 600; font-size: 13px;
        }
        .user-name { font-size: 13px; font-weight: 600; }
        .user-role { font-size: 11px; color: #9ca3af; }

        /* ---------- Main ---------- */
        .main { margin-left: 220px; flex: 1; padding: 24px 32px; }

        .topbar {
            display: flex; justify-content: space-between; align-items: center;
            margin-bottom: 20px; font-size: 13px; color: #6b7280;
        }
        .topbar .crumb span { color: #1f2937; font-weight: 600; }

        .hero h1 { font-size: 26px; font-weight: 700; margin-bottom: 4px; }
        .hero p  { color: #6b7280; font-size: 14px; }
        .hero-actions { display: flex; gap: 10px; margin-top: 16px; }
        .btn {
            padding: 9px 16px; border-radius: 8px; font-size: 13px;
            font-weight: 600; text-decoration: none; border: 1px solid #e5e7eb;
            background: #fff; color: #374151; cursor: pointer;
        }
        .btn-primary { background: #4f46e5; border-color: #4f46e5; color: #fff; }

        .date-bar {
            display: flex; justify-content: space-between; align-items: center;
            margin: 20px 0; font-size: 13px; color: #6b7280;
        }
        .live-dot { color: #10b981; font-weight: 600; }

        /* ---------- Stat cards ---------- */
        .stats {
            display: grid; grid-template-columns: repeat(6, 1fr); gap: 14px;
            margin-bottom: 22px;
        }
        .stat-card {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 16px;
        }
        .stat-head { display: flex; justify-content: space-between; align-items: center; }
        .stat-label { font-size: 12px; color: #6b7280; }
        .stat-icon {
            width: 28px; height: 28px; border-radius: 8px;
            display: grid; place-items: center; font-size: 14px;
        }
        .stat-value { font-size: 28px; font-weight: 700; margin-top: 10px; }
        .stat-sub { font-size: 11px; color: #9ca3af; margin-top: 2px; }

        .blue   .stat-icon { background: #eff6ff; }
        .purple .stat-icon { background: #f5f3ff; }
        .green  .stat-icon { background: #ecfdf5; }
        .pink   .stat-icon { background: #fdf2f8; }
        .orange .stat-icon { background: #fff7ed; }
        .red    .stat-icon { background: #fef2f2; }

        /* ---------- Panels ---------- */
        .row { display: grid; gap: 18px; margin-bottom: 22px; }
        .row-main { grid-template-columns: 2.2fr 1fr; }
        .panel {
            background: #fff; border: 1px solid #e5e7eb; border-radius: 12px;
            padding: 20px;
        }
        .panel-head {
            display: flex; justify-content: space-between; align-items: flex-start;
            margin-bottom: 14px;
        }
        .panel-title { font-size: 15px; font-weight: 700; }
        .panel-sub { font-size: 12px; color: #9ca3af; margin-top: 2px; }
        .link { color: #4f46e5; font-size: 12px; font-weight: 600; text-decoration: none; }

        .legend { display: flex; gap: 14px; font-size: 11px; color: #6b7280; margin-bottom: 12px; }
        .legend i {
            display: inline-block; width: 9px; height: 9px;
            border-radius: 3px; margin-right: 5px; vertical-align: middle;
        }

        /* ---------- Campus grid ---------- */
        .floor-row { display: grid; grid-template-columns: 50px 1fr; gap: 10px; align-items: center; margin-bottom: 8px; }
        .floor-label { font-size: 12px; color: #6b7280; }
        .floor-label b { display: block; font-size: 16px; color: #1f2937; }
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
        .donut-wrap { display: flex; flex-direction: column; align-items: center; margin: 10px 0 20px; }
        .donut {
            width: 130px; height: 130px; border-radius: 50%;
            background: conic-gradient(#6366f1 0% <?= $overallUtil ?>%, #e5e7eb <?= $overallUtil ?>% 100%);
            display: grid; place-items: center;
        }
        .donut-inner {
            width: 96px; height: 96px; border-radius: 50%; background: #fff;
            display: flex; flex-direction: column; align-items: center; justify-content: center;
        }
        .donut-inner b { font-size: 24px; }
        .donut-inner small { font-size: 10px; color: #9ca3af; }

        .util-item { margin-bottom: 12px; font-size: 12px; }
        .util-head { display: flex; justify-content: space-between; margin-bottom: 4px; color: #374151; }
        .bar { height: 6px; background: #f3f4f6; border-radius: 99px; overflow: hidden; }
        .bar span { display: block; height: 100%; background: #6366f1; border-radius: 99px; }

        /* ---------- Table ---------- */
        table { width: 100%; border-collapse: collapse; font-size: 13px; }
        th {
            text-align: left; font-size: 11px; text-transform: uppercase;
            letter-spacing: .06em; color: #9ca3af; font-weight: 600;
            padding: 10px 8px; border-bottom: 1px solid #e5e7eb;
        }
        td { padding: 12px 8px; border-bottom: 1px solid #f3f4f6; color: #374151; }
        .tag {
            display: inline-block; padding: 3px 9px; border-radius: 99px;
            font-size: 11px; font-weight: 600;
        }
        .tag.ongoing   { background: #ecfdf5; color: #059669; }
        .tag.upcoming  { background: #eff6ff; color: #2563eb; }
        .tag.completed { background: #f3f4f6; color: #6b7280; }

        @media (max-width: 1100px) {
            .stats { grid-template-columns: repeat(3, 1fr); }
            .row-main { grid-template-columns: 1fr; }
        }
        @media (max-width: 700px) {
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
        <div class="brand-logo">
            <img src="logo.png" alt="City College logo">
        </div>
        <div>
            <div class="brand-name">Class Scheduler</div>
            <div class="brand-sub">CLSCHED</div>
        </div>
    </div>

    <div class="campus-select">
        <small>Main Campus</small>
        Main Campus ▾
    </div>

    <div class="nav-label">Workspace</div>
    <nav class="nav">
        <a href="#" class="active">▦ Dashboard</a>
        <a href="#">🏢 Room Availability</a>
        <a href="#">＋ Room Mapping</a>
        <a href="#">🗓 Schedule Calendar</a>
        <a href="#">📊 Schedule Reports</a>
    </nav>

    <div class="nav-label">Management</div>
    <nav class="nav">
        <a href="#">📚 Programs &amp; Sections</a>
        <a href="#">👨‍🏫 Professors &amp; Subjects</a>
        <a href="#">🚪 Room Management</a>
        <a href="#">🔑 Access Requests</a>
        <a href="#">📜 Audit Log</a>
        <a href="#">✔ Schedule Approvals</a>
    </nav>

    <div class="help-box">
        <strong>A little help with planning?</strong>
        Make room for the best schedule.<br>
        <a href="#">View quick guide →</a>
    </div>

    <div class="user">
        <div class="avatar">AC</div>
        <div>
            <div class="user-name">Alex Cruz</div>
            <div class="user-role">Administrator</div>
        </div>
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
            <a href="#" class="btn">View reports</a>
            <a href="#" class="btn btn-primary">+ Create schedule</a>
        </div>
    </section>

    <div class="date-bar">
        <div><span class="live-dot">●</span> <?= $currentDate ?> · Week 9 of 18</div>
        <div>Viewing as: <strong>Administrator</strong></div>
    </div>

    <!-- Stat cards -->
    <section class="stats">
        <?php foreach ($stats as $s): ?>
            <div class="stat-card <?= $s['color'] ?>">
                <div class="stat-head">
                    <span class="stat-label"><?= htmlspecialchars($s['label']) ?></span>
                    <span class="stat-icon"><?= $s['icon'] ?></span>
                </div>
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
                <a href="#" class="link">Explore rooms →</a>
            </div>

            <div class="legend">
                <span><i style="background:#10b981"></i>Available</span>
                <span><i style="background:#3b82f6"></i>Occupied</span>
                <span><i style="background:#f97316"></i>Maintenance</span>
                <span><i style="background:#8b5cf6"></i>Reserved</span>
            </div>

            <?php foreach ($rooms as $floorNum => $floorRooms): ?>
                <div class="floor-row">
                    <div class="floor-label">Floor<b><?= $floorNum ?></b></div>
                    <div class="room-grid">
                        <?php foreach ($floorRooms as $room): ?>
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
                <div class="donut">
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
            <a href="#" class="link">Full calendar →</a>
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