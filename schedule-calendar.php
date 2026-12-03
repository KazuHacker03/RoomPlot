<?php
session_start();
require 'db.php';
require 'auth.php';

if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

const DAY_START = 420;   // 7:00 AM sa minuto
const DAY_END   = 1200;  // 8:00 PM sa minuto
const PX_HOUR   = 48;    // taas ng isang oras sa pixels

$programs = ['BSEMC', 'BSIT', 'BSCS', 'BSBA', 'BSED', 'BSEE'];
$years    = ['1', '2', '3', '4'];
$sections = ['A', 'B', 'C', 'D'];
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

$progColors = [
    'BSEMC' => ['#fce7f3', '#9d174d'],
    'BSIT'  => ['#ede9fe', '#5b21b6'],
    'BSCS'  => ['#dbeafe', '#1e40af'],
    'BSBA'  => ['#dcfce7', '#166534'],
    'BSED'  => ['#ffedd5', '#9a3412'],
    'BSEE'  => ['#ccfbf1', '#0f766e'],
];
$defaultColor = ['#f3f4f6', '#374151'];

function toMin($t) {
    [$h, $m] = array_map('intval', explode(':', substr($t, 0, 5)));
    return $h * 60 + $m;
}

function fmtTime($t) {
    return date('g:i A', strtotime($t));
}

function hourLabel($h) {
    if ($h === 12) return '12 PM';
    return $h > 12 ? ($h - 12) . ' PM' : $h . ' AM';
}

function qs(array $extra) {
    return '?' . http_build_query(array_merge($_GET, $extra));
}

// ---------- View at petsa ----------
$view = in_array($_GET['view'] ?? '', ['day', 'week', 'month', 'list'], true) ? $_GET['view'] : 'day';

$dt = DateTime::createFromFormat('Y-m-d', $_GET['date'] ?? '') ?: new DateTime();
$dateStr = $dt->format('Y-m-d');
$dayNum  = (int)$dt->format('N');
$isToday = $dateStr === date('Y-m-d');

// ---------- Filters ----------
$fFloor  = $_GET['floor'] ?? '';
$fRoom   = (int)($_GET['room'] ?? 0);
$fProg   = in_array($_GET['prog'] ?? '', $programs, true) ? $_GET['prog'] : '';
$fProf   = trim($_GET['prof'] ?? '');
$fYear   = in_array($_GET['year'] ?? '', $years, true) ? $_GET['year'] : '';
$fSec    = in_array($_GET['sec'] ?? '', $sections, true) ? $_GET['sec'] : '';
$fSearch = trim($_GET['q'] ?? '');

// ---------- Dropdown data ----------
$floors   = $pdo->query('SELECT DISTINCT floor FROM rooms ORDER BY floor')->fetchAll(PDO::FETCH_COLUMN);
$allRooms = $pdo->query('SELECT id, room_no, floor, type FROM rooms ORDER BY room_no')->fetchAll();
$profs    = $pdo->query('SELECT DISTINCT professor FROM room_schedules ORDER BY professor')->fetchAll(PDO::FETCH_COLUMN);

// ---------- Query ng klase (lahat ng araw, i-group sa PHP) ----------
$where = [];
$params = [];
if ($fFloor !== '') { $where[] = 'r.floor = ?';     $params[] = (int)$fFloor; }
if ($fRoom > 0)     { $where[] = 's.room_id = ?';   $params[] = $fRoom; }
if ($fProg !== '')  { $where[] = 's.program = ?';   $params[] = $fProg; }
if ($fProf !== '')  { $where[] = 's.professor = ?'; $params[] = $fProf; }
if ($fYear !== '')  { $where[] = 's.year_level = ?'; $params[] = $fYear; }
if ($fSec !== '')   { $where[] = 's.section = ?';   $params[] = $fSec; }
if ($fSearch !== '') {
    $where[] = '(s.course LIKE ? OR s.professor LIKE ? OR r.room_no LIKE ?)';
    $like = '%' . $fSearch . '%';
    array_push($params, $like, $like, $like);
}
$whereSql = $where ? ' WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare(
    'SELECT s.*, r.room_no, r.floor, r.type
     FROM room_schedules s JOIN rooms r ON r.id = s.room_id'
    . $whereSql . ' ORDER BY s.start_time'
);
$st->execute($params);

$byDay = [];
foreach ($st->fetchAll() as $row) {
    $byDay[(int)$row['day_num']][] = $row;
}

$gridHeight = (DAY_END - DAY_START) / 60 * PX_HOUR;

// ---------- Data para sa Day view ----------
$cols = [];
foreach ($byDay[$dayNum] ?? [] as $s) {
    $cols[$s['room_id']] ??= ['room_no' => $s['room_no'], 'type' => $s['type'], 'items' => []];
    $cols[$s['room_id']]['items'][] = $s;
}
uasort($cols, fn($a, $b) => strnatcmp($a['room_no'], $b['room_no']));

// ---------- Titulo, nav ----------
switch ($view) {
    case 'week':
        $monday = (clone $dt)->modify('-' . ($dayNum - 1) . ' days');
        $sunday = (clone $monday)->modify('+6 days');
        $title  = $monday->format('M j') . ' – ' . $sunday->format('M j, Y');
        $prev = (clone $dt)->modify('-7 days')->format('Y-m-d');
        $next = (clone $dt)->modify('+7 days')->format('Y-m-d');
        break;
    case 'month':
        $title = $dt->format('F Y');
        $prev  = (clone $dt)->modify('first day of previous month')->format('Y-m-d');
        $next  = (clone $dt)->modify('first day of next month')->format('Y-m-d');
        break;
    default:
        $title = $dt->format('l, F j, Y');
        $prev  = (clone $dt)->modify('-1 day')->format('Y-m-d');
        $next  = (clone $dt)->modify('+1 day')->format('Y-m-d');
}

$addLink = can_edit($pdo) ? 'room-plotting.php' : null;
$currentPage = basename($_SERVER['PHP_SELF']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Calendar – Class Scheduler</title>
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
        .meta .dot { color: #10b981; }
        .nav-arrows { display: flex; align-items: center; gap: 8px; }
        .nav-arrows a {
            border: 1px solid #e5e7eb; background: #fff; border-radius: 7px;
            padding: 4px 10px; color: #374151; text-decoration: none; font-size: 13px;
        }
        .nav-arrows strong { font-size: 12px; color: #111827; min-width: 180px; text-align: center; }

        .card {
            background: #fff; border: 1px solid #ececf1; border-radius: 12px;
            padding: 16px; margin-bottom: 14px;
        }
        .filters { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
        .filters label { display: block; font-size: 10px; color: #6b7280; margin-bottom: 4px; }
        select, input[type=search], input[type=date] {
            border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px;
            font-size: 11px; font-family: inherit; color: #111827; background: #fff; min-width: 120px;
        }
        input[type=search] { min-width: 260px; }
        .btn {
            border-radius: 8px; padding: 8px 14px; font-size: 11px; font-weight: 600;
            cursor: pointer; font-family: inherit; text-decoration: none; display: inline-block;
            border: 1px solid #e5e7eb; background: #fff; color: #374151;
        }
        .btn-primary { background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff; border: none; }
        .clear { color: #9d174d; font-size: 11px; font-weight: 600; text-decoration: none; padding: 8px 4px; }

        .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; flex-wrap: wrap; margin-bottom: 14px; }
        .tabs {
            display: inline-flex; background: #fdf2f8; border: 1px solid #fbcfe8;
            border-radius: 9px; padding: 3px; gap: 2px;
        }
        .tabs a {
            padding: 6px 14px; border-radius: 7px; font-size: 11px; color: #9d174d;
            text-decoration: none; font-weight: 500;
        }
        .tabs a.active { background: #fff; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.06); }

        .legend { display: flex; gap: 12px; flex-wrap: wrap; font-size: 10px; color: #6b7280; }
        .legend span::before {
            content: ""; display: inline-block; width: 8px; height: 8px;
            border-radius: 2px; margin-right: 5px;
        }

        /* ---------- Day plot ---------- */
        .plot-wrap { overflow-x: auto; border: 1px solid #ececf1; border-radius: 10px; background: #fff; }
        .plot-head, .plot-body { display: flex; min-width: max-content; }
        .plot-head { border-bottom: 1px solid #ececf1; background: #fafafb; }
        .corner, .time-col { flex: 0 0 64px; }
        .room-head {
            flex: 0 0 150px; padding: 10px; border-left: 1px solid #ececf1;
            font-size: 11px; font-weight: 700;
        }
        .room-head small { display: block; font-size: 9px; color: #9ca3af; font-weight: 400; margin-top: 2px; }
        .time-col { position: relative; height: <?= $gridHeight ?>px; border-right: 1px solid #ececf1; }
        .time-col span { position: absolute; right: 8px; transform: translateY(-50%); font-size: 9px; color: #9ca3af; }
        .room-col {
            flex: 0 0 150px; position: relative; height: <?= $gridHeight ?>px;
            border-left: 1px solid #ececf1;
            background-image: repeating-linear-gradient(to bottom, transparent 0, transparent 47px, #f3f3f6 47px, #f3f3f6 48px);
        }
        .block {
            position: absolute; left: 4px; right: 4px; border-radius: 7px;
            padding: 6px 8px; font-size: 10px; line-height: 1.35; overflow: hidden;
        }
        .block.pending { opacity: .7; border: 1px dashed currentColor; }
        .block b { display: block; font-size: 11px; }
        .block small { display: block; opacity: .85; }

        /* ---------- Week ---------- */
        .week-grid { display: grid; grid-template-columns: repeat(7, minmax(150px, 1fr)); gap: 10px; overflow-x: auto; }
        .week-day { border: 1px solid #ececf1; border-radius: 10px; padding: 10px; background: #fafafb; min-height: 240px; }
        .week-day.today { border-color: #db2777; background: #fdf2f8; }
        .week-day h4 { font-size: 12px; margin-bottom: 8px; }
        .week-item {
            border-radius: 7px; padding: 6px 8px; margin-bottom: 6px; font-size: 10px; line-height: 1.35;
        }
        .week-item b { display: block; font-size: 11px; }
        .week-item.pending { opacity: .7; }

        /* ---------- Month ---------- */
        .month-grid { display: grid; grid-template-columns: repeat(7, 1fr); gap: 6px; }
        .month-head { font-size: 9px; text-transform: uppercase; color: #9ca3af; text-align: center; padding: 6px; letter-spacing: .08em; }
        .month-cell {
            border: 1px solid #ececf1; border-radius: 8px; min-height: 84px; padding: 8px;
            text-decoration: none; color: #111827; background: #fff; display: block;
        }
        .month-cell:hover { border-color: #db2777; }
        .month-cell.empty { border: none; background: transparent; pointer-events: none; }
        .month-cell.today { border-color: #db2777; }
        .month-cell .num { font-size: 12px; font-weight: 700; }
        .month-cell .count {
            display: inline-block; margin-top: 8px; font-size: 10px;
            background: #fce7f3; color: #9d174d; padding: 2px 8px; border-radius: 99px;
        }

        /* ---------- List ---------- */
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; font-weight: 600; padding: 12px 14px; border-bottom: 1px solid #ececf1;
        }
        td { padding: 12px 14px; border-bottom: 1px solid #f3f3f6; color: #374151; }
        .tag { font-size: 9px; font-weight: 600; padding: 3px 8px; border-radius: 99px; }
        .tag.pending   { background: #fef3c7; color: #92400e; }
        .tag.submitted { background: #ecfdf5; color: #047857; }
        .empty { text-align: center; padding: 30px; color: #9ca3af; font-size: 12px; }

        .footer { display: flex; justify-content: space-between; margin-top: 16px; font-size: 10px; color: #9ca3af; }

        @media (max-width: 900px) {
            .main { margin-left: 0; padding: 16px; }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Schedule Calendar</span></div>
        <div class="semester">● First Semester, AY 2025–2026</div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Schedule Calendar</h1>
            <p>Plan, coordinate, and keep your campus connected.</p>
        </div>
        <?php if ($addLink): ?>
            <a href="<?= $addLink ?>" class="btn-create">+ Create schedule</a>
        <?php endif; ?>
    </div>

    <div class="meta">
        <div>
            <span class="dot">●</span> <?= $title ?>
            <?php if ($isToday && $view === 'day'): ?> · Today<?php endif; ?>
        </div>
        <div class="nav-arrows">
            <a href="<?= qs(['date' => $prev]) ?>">‹</a>
            <strong><?= $dt->format('M j, Y') ?></strong>
            <a href="<?= qs(['date' => $next]) ?>">›</a>
        </div>
    </div>

    <!-- ============ Filters ============ -->
    <form method="get" class="card filters">
        <input type="hidden" name="view" value="<?= $view ?>">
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
            <label>Room</label>
            <select name="room" onchange="this.form.submit()">
                <option value="0">All rooms</option>
                <?php foreach ($allRooms as $r): ?>
                    <option value="<?= $r['id'] ?>" <?= (int)$r['id'] === $fRoom ? 'selected' : '' ?>>Room <?= htmlspecialchars($r['room_no']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Professor</label>
            <select name="prof" onchange="this.form.submit()">
                <option value="">All professors</option>
                <?php foreach ($profs as $p): ?>
                    <option value="<?= htmlspecialchars($p) ?>" <?= $p === $fProf ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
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
        <div style="flex:1; min-width:220px;">
            <label>Search</label>
            <input type="search" name="q" value="<?= htmlspecialchars($fSearch) ?>"
                   placeholder="Search room, professor, or subject..." style="width:100%;">
        </div>
        <div>
            <button type="submit" class="btn btn-primary">Apply</button>
        </div>
        <div>
            <a class="clear" href="?view=<?= $view ?>&date=<?= $dateStr ?>">Clear filters</a>
        </div>
    </form>

    <!-- ============ Tabs + legend ============ -->
    <div class="toolbar">
        <div class="tabs">
            <a href="<?= qs(['view' => 'day']) ?>"   class="<?= $view === 'day' ? 'active' : '' ?>">Day</a>
            <a href="<?= qs(['view' => 'week']) ?>"  class="<?= $view === 'week' ? 'active' : '' ?>">Week</a>
            <a href="<?= qs(['view' => 'month']) ?>" class="<?= $view === 'month' ? 'active' : '' ?>">Month</a>
            <a href="<?= qs(['view' => 'list']) ?>"  class="<?= $view === 'list' ? 'active' : '' ?>">List</a>
        </div>
        <div class="legend">
            <?php foreach ($programs as $p): [$bg, $fg] = $progColors[$p]; ?>
                <span style="--c: <?= $fg ?>;"><?= $p ?></span>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ============ DAY ============ -->
    <?php if ($view === 'day'): ?>
        <div class="card" style="padding:0;">
            <?php if (empty($cols)): ?>
                <div class="empty">Walang klase sa araw na ito.</div>
            <?php else: ?>
            <div class="plot-wrap">
                <div class="plot-head">
                    <div class="corner"></div>
                    <?php foreach ($cols as $c): ?>
                        <div class="room-head">
                            Room <?= htmlspecialchars($c['room_no']) ?>
                            <small><?= htmlspecialchars($c['type']) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>
                <div class="plot-body">
                    <div class="time-col">
                        <?php for ($h = 7; $h <= 20; $h++): ?>
                            <span style="top: <?= ($h - 7) * PX_HOUR ?>px;"><?= hourLabel($h) ?></span>
                        <?php endfor; ?>
                    </div>
                    <?php foreach ($cols as $c): ?>
                        <div class="room-col">
                            <?php foreach ($c['items'] as $s):
                                $sMin = toMin($s['start_time']);
                                $eMin = toMin($s['end_time']);
                                $top    = max(0, ($sMin - DAY_START) / 60 * PX_HOUR);
                                $height = max(20, ($eMin - $sMin) / 60 * PX_HOUR - 3);
                                [$bg, $fg] = $progColors[$s['program']] ?? $defaultColor;
                            ?>
                                <div class="block <?= htmlspecialchars($s['status']) ?>"
                                     style="top: <?= $top ?>px; height: <?= $height ?>px; background: <?= $bg ?>; color: <?= $fg ?>;">
                                    <b><?= htmlspecialchars($s['course']) ?></b>
                                    <small><?= htmlspecialchars(trim($s['program'] . ' ' . $s['year_level'] . $s['section'])) ?></small>
                                    <small><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></small>
                                    <small><?= htmlspecialchars($s['professor']) ?></small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>
        </div>

    <!-- ============ WEEK ============ -->
    <?php elseif ($view === 'week'): ?>
        <div class="week-grid">
            <?php for ($i = 1; $i <= 7; $i++):
                $d = (clone $monday)->modify('+' . ($i - 1) . ' days');
                $items = $byDay[$i] ?? [];
                $isThis = $d->format('Y-m-d') === date('Y-m-d');
            ?>
                <div class="week-day <?= $isThis ? 'today' : '' ?>">
                    <h4><?= $dayNames[$i] ?> <span style="color:#9ca3af;"><?= $d->format('M j') ?></span></h4>
                    <?php if (empty($items)): ?>
                        <div style="font-size:10px;color:#9ca3af;">Walang klase</div>
                    <?php endif; ?>
                    <?php foreach ($items as $s):
                        [$bg, $fg] = $progColors[$s['program']] ?? $defaultColor;
                    ?>
                        <div class="week-item <?= htmlspecialchars($s['status']) ?>" style="background:<?= $bg ?>; color:<?= $fg ?>;">
                            <b><?= htmlspecialchars($s['course']) ?></b>
                            <?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?><br>
                            Room <?= htmlspecialchars($s['room_no']) ?> · <?= htmlspecialchars(trim($s['program'] . ' ' . $s['year_level'] . $s['section'])) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endfor; ?>
        </div>

    <!-- ============ MONTH ============ -->
    <?php elseif ($view === 'month'):
        $first     = new DateTime($dt->format('Y-m-01'));
        $daysInMon = (int)$first->format('t');
        $offset    = (int)$first->format('N') - 1;
    ?>
        <div class="card">
            <div class="month-grid">
                <?php foreach (['Mon','Tue','Wed','Thu','Fri','Sat','Sun'] as $wd): ?>
                    <div class="month-head"><?= $wd ?></div>
                <?php endforeach; ?>

                <?php for ($i = 0; $i < $offset; $i++): ?>
                    <div class="month-cell empty"></div>
                <?php endfor; ?>

                <?php for ($day = 1; $day <= $daysInMon; $day++):
                    $cd = (clone $first)->modify('+' . ($day - 1) . ' days');
                    $wd = (int)$cd->format('N');
                    $cnt = count($byDay[$wd] ?? []);
                    $isThis = $cd->format('Y-m-d') === date('Y-m-d');
                ?>
                    <a class="month-cell <?= $isThis ? 'today' : '' ?>"
                       href="<?= qs(['view' => 'day', 'date' => $cd->format('Y-m-d')]) ?>">
                        <div class="num"><?= $day ?></div>
                        <span class="count"><?= $cnt ?> klase</span>
                    </a>
                <?php endfor; ?>
            </div>
        </div>

    <!-- ============ LIST ============ -->
    <?php else:
        $listItems = $byDay[$dayNum] ?? [];
        usort($listItems, fn($a, $b) => strcmp($a['start_time'], $b['start_time']));
    ?>
        <div class="card" style="padding:0;">
            <table>
                <thead>
                    <tr>
                        <th>Time</th><th>Room</th><th>Section</th>
                        <th>Course</th><th>Professor</th><th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($listItems)): ?>
                        <tr><td colspan="6" class="empty">Walang klase sa araw na ito.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($listItems as $s): ?>
                        <tr>
                            <td><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></td>
                            <td>Room <?= htmlspecialchars($s['room_no']) ?></td>
                            <td><?= htmlspecialchars(trim($s['program'] . ' ' . $s['year_level'] . $s['section'])) ?></td>
                            <td><?= htmlspecialchars($s['course']) ?></td>
                            <td><?= htmlspecialchars($s['professor']) ?></td>
                            <td><span class="tag <?= htmlspecialchars($s['status']) ?>"><?= htmlspecialchars(ucfirst($s['status'])) ?></span></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <div class="footer">
        <span>Pending classes are shown faded until the section timetable is submitted.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>