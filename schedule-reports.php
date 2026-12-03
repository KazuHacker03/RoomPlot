<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

const DAY_START = 420;  // 7:00 AM in minutes
const DAY_END   = 1200; // 8:00 PM in minutes

$programs = $pdo->query('SELECT code FROM programs ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);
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

// Use the selected day if any. If the period is Day only, use the date's day.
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

$scope = schedule_scope($pdo);
$where[] = $scope['where'];
$params = array_merge($params, $scope['params']);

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
    fwrite($out, "\xEF\xBB\xBF"); // so characters display correctly in Excel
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
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Reports – Class Scheduler</title>
    
<link rel="stylesheet" href="style/schedule-reports.css">
<link rel="stylesheet" href="style/sidebar.css">
<link rel="stylesheet" href="style/navbar.css">
<link rel="stylesheet" href="style/responsive.css">

</head>
<body class="<?= $isPrint ? 'print-mode' : '' ?>">

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main class="main">

    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <div class="head no-print">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Schedule Reports</h1>
            <p>Your campus schedule, organized and ready to share.</p>
        </div>
        <?php if (can_edit($pdo)): ?>
            <a href="room-plotting.php" class="btn-create">+ Create schedule</a>
        <?php endif; ?>
    </div>

    <div class="meta no-print">
        <div><span class="dot">●</span> <?= $dt->format('l, F j, Y') ?></div>
    </div>

    <!-- ============ Filters ============ -->
    <form method="get" class="card filters no-print">
        <div>
            <label>Date</label>
            <input type="date" name="date" value="<?= $dateStr ?>" data-autosubmit>
        </div>
        <div>
            <label>Floor</label>
            <select name="floor" data-autosubmit>
                <option value="">All floors</option>
                <?php foreach ($floors as $f): ?>
                    <option value="<?= $f ?>" <?= (string)$f === (string)$fFloor ? 'selected' : '' ?>>Floor <?= $f ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Program</label>
            <select name="prog" data-autosubmit>
                <option value="">All programs</option>
                <?php foreach ($programs as $p): ?>
                    <option value="<?= $p ?>" <?= $p === $fProg ? 'selected' : '' ?>><?= $p ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Year</label>
            <select name="year" data-autosubmit>
                <option value="">All years</option>
                <?php foreach ($years as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $fYear ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Section</label>
            <select name="sec" data-autosubmit>
                <option value="">All sections</option>
                <?php foreach ($sections as $s): ?>
                    <option value="<?= $s ?>" <?= $s === $fSec ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Period</label>
            <select name="period" data-autosubmit>
                <option value="day" <?= $period === 'day' ? 'selected' : '' ?>>Day</option>
                <option value="week" <?= $period === 'week' ? 'selected' : '' ?>>Week</option>
            </select>
        </div>
        <div>
            <label>Day</label>
            <select name="day" data-autosubmit>
                <option value="0">All days</option>
                <?php foreach ($dayNames as $n => $name): ?>
                    <option value="<?= $n ?>" <?= $n === $fDay ? 'selected' : '' ?>><?= $name ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Approval status</label>
            <select name="status" data-autosubmit>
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
            <select name="group" data-autosubmit>
                <option value="room"    <?= $groupBy === 'room' ? 'selected' : '' ?>>By room</option>
                <option value="program" <?= $groupBy === 'program' ? 'selected' : '' ?>>By program</option>
                <option value="prof"    <?= $groupBy === 'prof' ? 'selected' : '' ?>>By professor</option>
            </select>
        </form>

        <div class="actions">
            <a class="btn" href="<?= qs(['export' => 'csv']) ?>">↓ Export CSV</a>
            <a class="btn" href="<?= qs(['print' => 1]) ?>" target="_blank">Print preview</a>
            <button class="btn btn-primary" type="button" data-print>⎙ Print report</button>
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
            <div class="empty">No classes match the filter.</div>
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

<script src="script/app.js" defer></script>
</body>
</html>