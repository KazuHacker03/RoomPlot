<?php
session_start();
require 'db.php';
require 'auth.php';

require_editor($pdo);

const DAY_START = 420;  // 7:00 AM sa minuto
const DAY_END   = 1200; // 8:00 PM sa minuto

$programs = ['BSEMC', 'BSIT', 'BSCS', 'BSBA', 'BSED', 'BSEE'];
$years    = ['1', '2', '3', '4'];
$sections = ['A', 'B', 'C', 'D'];
$dayNames = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];

function fmtTime($t) {
    return date('g:i A', strtotime($t));
}

function qs(array $extra) {
    return '?' . http_build_query(array_merge($_GET, $extra));
}

// ---------- Filters ----------
$dt      = DateTime::createFromFormat('Y-m-d', $_GET['date'] ?? '') ?: new DateTime();
$dateStr = $dt->format('Y-m-d');
$dayNum  = (int)$dt->format('N');

$fFloor  = $_GET['floor'] ?? '';
$fProg   = in_array($_GET['prog'] ?? '', $programs, true) ? $_GET['prog'] : '';
$fYear   = in_array($_GET['year'] ?? '', $years, true) ? $_GET['year'] : '';
$fSec    = in_array($_GET['sec'] ?? '', $sections, true) ? $_GET['sec'] : '';
$period  = ($_GET['period'] ?? 'day') === 'week' ? 'week' : 'day';
$fDay    = (int)($_GET['day'] ?? 0);
$fDay    = ($fDay >= 1 && $fDay <= 7) ? $fDay : 0;
$fStatus = in_array($_GET['status'] ?? '', ['pending', 'submitted'], true) ? $_GET['status'] : '';
$groupParam = $_GET['group'] ?? 'room';
$groupBy    = in_array($groupParam, ['room', 'program', 'prof'], true) ? $groupParam : 'room';
$isPrint = isset($_GET['print']);

// Kung may napiling araw, iyon ang gamit. Kung Day lang ang period, araw ng petsa ang gamit.
$effDay = $fDay ?: ($period === 'day' ? $dayNum : 0);

// ---------- Dropdown data ----------
$floors = $pdo->query('SELECT DISTINCT floor FROM rooms ORDER BY floor')->fetchAll(PDO::FETCH_COLUMN);

// ---------- Query ----------
$where  = [];
$params = [];
if ($fFloor !== '') { $where[] = 'r.floor = ?';     $params[] = (int)$fFloor; }
if ($fProg !== '')  { $where[] = 's.program = ?';   $params[] = $fProg; }
if ($fYear !== '')  { $where[] = 's.year_level = ?'; $params[] = $fYear; }
if ($fSec !== '')   { $where[] = 's.section = ?';   $params[] = $fSec; }
if ($effDay)        { $where[] = 's.day_num = ?';   $params[] = $effDay; }
if ($fStatus !== '') { $where[] = 's.status = ?';   $params[] = $fStatus; }
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare(
    'SELECT s.*, r.room_no, r.floor, r.type
     FROM room_schedules s
     JOIN rooms r ON r.id = s.room_id'
    . $whereSql .
    ' ORDER BY r.room_no, s.day_num, s.start_time'
);
$st->execute($params);
$rows = $st->fetchAll();

$pendingCount = count(array_filter($rows, fn($r) => $r['status'] === 'pending'));

// ---------- Grouping ----------
$groups = [];
foreach ($rows as $r) {
    $key = match ($groupBy) {
        'program' => $r['program'] ?: 'Unassigned',
        'prof'    => $r['professor'] ?: 'Unassigned',
        default   => 'Room ' . $r['room_no'],
    };
    $groups[$key][] = $r;
}
ksort($groups, SORT_NATURAL);

// ---------- CSV export ----------
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="schedule-report-' . $dateStr . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // para tama ang characters sa Excel
    fputcsv($out, ['Room', 'Day', 'Start', 'End', 'Course', 'Program', 'Section', 'Professor', 'Status']);
    foreach ($rows as $r) {
        fputcsv($out, [
            $r['room_no'],
            $dayNames[(int)$r['day_num']] ?? '',
            fmtTime($r['start_time']),
            fmtTime($r['end_time']),
            $r['course'],
            $r['program'],
            $r['year_level'] . $r['section'],
            $r['professor'],
            ucfirst($r['status']),
        ]);
    }
    fclose($out);
    exit;
}

// ---------- Labels ----------
$scopeParts = [
    $fProg !== '' ? $fProg : 'All programs',
    'Year ' . ($fYear !== '' ? $fYear : 'All'),
    'Section ' . ($fSec !== '' ? $fSec : 'All'),
];
$dayLabel = $effDay ? $dayNames[$effDay] : 'All days';
$periodLabel = $period === 'week' ? 'Week' : 'Day';
$statusLabel = ['pending' => 'Pending', 'submitted' => 'Submitted'][$fStatus] ?? 'All statuses';
$statusLabels = ['pending' => 'Pending', 'submitted' => 'Submitted'];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Reports – Class Scheduler</title>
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
        .topbar .semester { color: #9d174d; }

        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; margin-bottom: 18px; }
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
            margin-bottom: 14px; font-size: 11px; color: #6b7280;
        }
        .meta .dot { color: #db2777; }

        .card {
            background: #fff; border: 1px solid #ececf1; border-radius: 12px;
            padding: 16px; margin-bottom: 14px;
        }
        .filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
        .filters label { display: block; font-size: 10px; color: #6b7280; margin-bottom: 4px; }
        select, input[type=date] {
            border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px;
            font-size: 11px; font-family: inherit; color: #111827; background: #fff; min-width: 130px;
        }

        .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .group-pick { display: flex; align-items: center; gap: 10px; font-size: 11px; color: #6b7280; }
        .actions { display: flex; gap: 8px; flex-wrap: wrap; }
        .btn {
            border-radius: 8px; padding: 9px 14px; font-size: 11px; font-weight: 600;
            cursor: pointer; font-family: inherit; text-decoration: none; display: inline-block;
            border: 1px solid #e5e7eb; background: #fff; color: #374151;
        }
        .btn-primary {
            background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff; border: none;
        }

        /* ---------- Report ---------- */
        .report { background: #fff; border: 1px solid #ececf1; border-radius: 12px; padding: 28px 24px; }
        .report-head { text-align: center; margin-bottom: 22px; }
        .report-org { font-size: 9px; letter-spacing: .14em; text-transform: uppercase; color: #6b7280; }
        .report-title { font-size: 22px; font-weight: 700; margin: 8px 0 10px; }
        .report-line { font-size: 11px; color: #4b5563; margin-top: 4px; }
        .report-status { margin-top: 12px; }
        .badge-incomplete {
            display: inline-block; font-size: 9px; font-weight: 600; padding: 3px 9px;
            border-radius: 99px; background: #fef3c7; color: #92400e; margin-right: 8px;
        }
        .badge-complete {
            display: inline-block; font-size: 9px; font-weight: 600; padding: 3px 9px;
            border-radius: 99px; background: #ecfdf5; color: #047857; margin-right: 8px;
        }
        .report-note { font-size: 10px; color: #6b7280; margin-top: 8px; }

        .group { margin-bottom: 16px; border: 1px solid #ececf1; border-radius: 8px; overflow: hidden; }
        .group-title {
            background: #fdf2f8; color: #9d174d; font-size: 12px; font-weight: 700;
            padding: 9px 14px; border-bottom: 1px solid #fbcfe8;
        }
        .group-title small { font-weight: 400; color: #9ca3af; margin-left: 6px; font-size: 10px; }

        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th {
            text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; font-weight: 600; padding: 9px 12px; border-bottom: 1px solid #ececf1;
        }
        td { padding: 10px 12px; border-bottom: 1px solid #f3f3f6; color: #374151; vertical-align: top; }
        tr:last-child td { border-bottom: none; }
        .small { font-size: 9px; color: #9ca3af; display: block; margin-top: 2px; }

        .tag { font-size: 9px; font-weight: 600; padding: 3px 8px; border-radius: 99px; }
        .tag.pending   { background: #fef3c7; color: #92400e; }
        .tag.submitted { background: #ecfdf5; color: #047857; }

        .prog-chip {
            display: inline-block; font-size: 9px; font-weight: 600;
            padding: 2px 7px; border-radius: 5px; background: #fce7f3; color: #9d174d;
        }

        .empty { text-align: center; padding: 40px; color: #9ca3af; font-size: 12px; }
        .footer { display: flex; justify-content: space-between; margin-top: 16px; font-size: 10px; color: #9ca3af; }

        /* ---------- Print ---------- */
        @media print {
            body { background: #fff; display: block; }
            .sidebar, .no-print, .topbar, .head, .meta { display: none !important; }
            .main { margin-left: 0; padding: 0; }
            .report { border: none; padding: 0; }
            .group { break-inside: avoid; }
            .footer { display: none; }
        }
        /* Print preview: parehong itsura ng print, pero nakikita sa screen */
        .print-mode .sidebar, .print-mode .no-print, .print-mode .topbar,
        .print-mode .head, .print-mode .meta, .print-mode .footer { display: none !important; }
        .print-mode .main { margin-left: 0; padding: 24px; }
        .print-mode { background: #fff; }

        @media (max-width: 900px) {
            .main { margin-left: 0; padding: 16px; }
        }
    </style>
</head>
<body class="<?= $isPrint ? 'print-mode' : '' ?>">

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar no-print">
        <div class="crumb">Workspace / <span>Schedule Reports</span></div>
        <div class="semester">● First Semester, AY 2025–2026</div>
    </div>

    <div class="head no-print">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Schedule Reports</h1>
            <p>Your campus schedule, organized and ready to share.</p>
        </div>
        <a href="room-plotting.php" class="btn-create">+ Create schedule</a>
    </div>

    <div class="meta no-print">
        <div><span class="dot">●</span> <?= $dt->format('l, F j, Y') ?></div>
    </div>

    <!-- ============ Filters ============ -->
    <form method="get" class="card filters no-print">
        <div>
            <label>Date</label>
            <input type="date" name="date" value="<?= $dateStr ?>" onchange="this.form.submit()">
        </div>
        <div>
            <label>Floor</label>
            <select name="floor" onchange="this.form.submit()">
                <option value="">All floors</option>
                <?php foreach ($floors as $f): ?>
                    <option value="<?= $f ?>" <?= (string)$f === (string)$fFloor ? 'selected' : '' ?>>Floor <?= $f ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Program</label>
            <select name="prog" onchange="this.form.submit()">
                <option value="">All programs</option>
                <?php foreach ($programs as $p): ?>
                    <option value="<?= $p ?>" <?= $p === $fProg ? 'selected' : '' ?>><?= $p ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Year</label>
            <select name="year" onchange="this.form.submit()">
                <option value="">All years</option>
                <?php foreach ($years as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $fYear ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Section</label>
            <select name="sec" onchange="this.form.submit()">
                <option value="">All sections</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= $s ?>" <?= $s === $fSec ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Period</label>
            <select name="period" onchange="this.form.submit()">
                <option value="day" <?= $period === 'day' ? 'selected' : '' ?>>Day</option>
                <option value="week" <?= $period === 'week' ? 'selected' : '' ?>>Week</option>
            </select>
        </div>
        <div>
            <label>Day</label>
            <select name="day" onchange="this.form.submit()">
                <option value="0">All days</option>
                <?php foreach ($dayNames as $n => $name): ?>
                    <option value="<?= $n ?>" <?= $n === $fDay ? 'selected' : '' ?>><?= $name ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Approval status</label>
            <select name="status" onchange="this.form.submit()">
                <option value="">All statuses</option>
                <option value="pending" <?= $fStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
                <option value="submitted" <?= $fStatus === 'submitted' ? 'selected' : '' ?>>Submitted</option>
            </select>
        </div>
        <input type="hidden" name="group" value="<?= $groupBy ?>">
    </form>

    <!-- ============ Toolbar ============ -->
    <div class="toolbar no-print">
        <form method="get" class="group-pick">
            <?php foreach (['date', 'floor', 'prog', 'year', 'sec', 'period', 'day', 'status'] as $k):
                if (isset($_GET[$k])): ?>
                    <input type="hidden" name="<?= $k ?>" value="<?= htmlspecialchars($_GET[$k]) ?>">
            <?php endif; endforeach; ?>
            <label>Group by</label>
            <select name="group" onchange="this.form.submit()">
                <option value="room"    <?= $groupBy === 'room' ? 'selected' : '' ?>>By room</option>
                <option value="program" <?= $groupBy === 'program' ? 'selected' : '' ?>>By program</option>
                <option value="prof"    <?= $groupBy === 'prof' ? 'selected' : '' ?>>By professor</option>
            </select>
        </form>

        <div class="actions">
            <a class="btn" href="<?= qs(['export' => 'csv']) ?>">↓ Export CSV</a>
            <a class="btn" href="<?= qs(['print' => 1]) ?>" target="_blank">Print preview</a>
            <button class="btn btn-primary" type="button" onclick="window.print()">⎙ Print report</button>
        </div>
    </div>

    <!-- ============ Report ============ -->
    <section class="report">
        <div class="report-head">
            <div class="report-org">Main Campus · Office of Academic Affairs</div>
            <div class="report-title">Classroom Schedule Report</div>
            <div class="report-line">
                <?= htmlspecialchars(implode(' · ', $scopeParts)) ?>
            </div>
            <div class="report-line">Campus room scheduling</div>
            <div class="report-line">Day: <?= htmlspecialchars($dayLabel) ?><?= $period === 'week' ? ' (Week view)' : '' ?></div>

            <div class="report-status">
                <?php if ($pendingCount > 0): ?>
                    <span class="badge-incomplete">Incomplete</span>
                <?php else: ?>
                    <span class="badge-complete">Complete</span>
                <?php endif; ?>
                <span class="report-line" style="display:inline;">
                    <?= $pendingCount > 0
                        ? 'Not fully approved. Pending classes remain.'
                        : 'All classes in this report are submitted.' ?>
                </span>
            </div>

            <div class="report-line" style="margin-top:10px;">
                <?= $dt->format('l, F j, Y') ?> · First Semester, AY 2025–2026
            </div>
        </div>

        <?php if (empty($groups)): ?>
            <div class="empty">Walang klase na tumutugma sa filter.</div>
        <?php else: ?>
            <?php foreach ($groups as $label => $items): ?>
                <div class="group">
                    <div class="group-title">
                        <?= htmlspecialchars($label) ?>
                        <?php if ($groupBy === 'room' && !empty($items[0]['type'])): ?>
                            <small><?= htmlspecialchars($items[0]['type']) ?></small>
                        <?php endif; ?>
                    </div>
                    <table>
                        <thead>
                            <tr>
                                <th>Room</th>
                                <th>Time / Date</th>
                                <th>Course / Subject</th>
                                <th>Program &amp; Section</th>
                                <th>Professor</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($items as $r): ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($r['room_no']) ?></strong></td>
                                    <td>
                                        <?= fmtTime($r['start_time']) ?> – <?= fmtTime($r['end_time']) ?>
                                        <span class="small"><?= $dayNames[(int)$r['day_num']] ?? '' ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($r['course']) ?></td>
                                    <td>
                                        <span class="prog-chip"><?= htmlspecialchars($r['program']) ?></span>
                                        <span class="small"><?= htmlspecialchars($r['year_level'] . $r['section']) ?></span>
                                    </td>
                                    <td><?= htmlspecialchars($r['professor']) ?></td>
                                    <td>
                                        <span class="tag <?= htmlspecialchars($r['status']) ?>">
                                            <?= htmlspecialchars($statusLabels[$r['status']] ?? ucfirst($r['status'])) ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endforeach; ?>
        <?php endif; ?>
    </section>

    <div class="footer no-print">
        <span>Reports are generated from the current room schedule.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>