<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

const DAY_START = 420;   // 7:00 AM in minutes
const DAY_END   = 1200;  // 8:00 PM in minutes
const PX_HOUR   = 48;    // height of one hour in pixels

$programs = visible_programs($pdo);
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
    'BSCrim'=> ['#fee2e2', '#991b1b'],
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

// ---------- View and date ----------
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

// ---------- Class query (all days, grouped in PHP) ----------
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

$scope = schedule_scope($pdo);
// A room timetable is shared: when one room is selected, show its full schedule
// instead of limiting it to the viewer's own program or classes.
if ($fRoom <= 0) {
    $where[] = $scope['where'];
    $params = array_merge($params, $scope['params']);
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

// ---------- Data for the Day view ----------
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
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Calendar – Class Scheduler</title>
    
<link rel="stylesheet" href="style/schedule-calendar.css">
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
            <label>Room</label>
            <select name="room" data-autosubmit>
                <option value="0">All rooms</option>
                <?php foreach ($allRooms as $r): ?>
                    <option value="<?= $r['id'] ?>" <?= (int)$r['id'] === $fRoom ? 'selected' : '' ?>>Room <?= htmlspecialchars($r['room_no']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Professor</label>
            <select name="prof" data-autosubmit>
                <option value="">All professors</option>
                <?php foreach ($profs as $p): ?>
                    <option value="<?= htmlspecialchars($p) ?>" <?= $p === $fProf ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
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
            <?php foreach ($programs as $p): [$bg, $fg] = $progColors[$p] ?? $defaultColor; ?>
                <span style="--c: <?= $fg ?>;"><?= $p ?></span>
            <?php endforeach; ?>
        </div>
    </div>

    <!-- ============ DAY ============ -->
    <?php if ($view === 'day'): ?>
        <div class="card" style="padding:0;">
            <?php if (empty($cols)): ?>
                <div class="empty">No classes on this day.</div>
            <?php else: ?>
            <div class="plot-wrap" style="--grid-height: <?= $gridHeight ?>px;">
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
                                     title="Status: <?= htmlspecialchars(schedule_status_label($s['status'])) ?>"
                                     style="top: <?= $top ?>px; height: <?= $height ?>px; background: <?= $bg ?>; color: <?= $fg ?>;">
                                    <b><?= htmlspecialchars($s['course']) ?></b>
                                    <small><?= htmlspecialchars(trim($s['program'] . ' ' . $s['year_level'] . $s['section'])) ?></small>
                                    <small><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></small>
                                    <small><?= htmlspecialchars($s['professor']) ?></small>
                                    <small class="status-note"><?= htmlspecialchars(schedule_status_label($s['status'])) ?></small>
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
                        <div style="font-size:10px;color:#9ca3af;">No classes</div>
                    <?php endif; ?>
                    <?php foreach ($items as $s):
                        [$bg, $fg] = $progColors[$s['program']] ?? $defaultColor;
                    ?>
                        <div class="week-item <?= htmlspecialchars($s['status']) ?>"
                             title="Status: <?= htmlspecialchars(schedule_status_label($s['status'])) ?>"
                             style="background:<?= $bg ?>; color:<?= $fg ?>;">
                            <b><?= htmlspecialchars($s['course']) ?></b>
                            <?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?><br>
                            Room <?= htmlspecialchars($s['room_no']) ?> · <?= htmlspecialchars(trim($s['program'] . ' ' . $s['year_level'] . $s['section'])) ?>
                            <small class="status-note"><?= htmlspecialchars(schedule_status_label($s['status'])) ?></small>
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
                        <span class="count"><?= $cnt ?> classes</span>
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
                        <tr><td colspan="6" class="empty">No classes on this day.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($listItems as $s): ?>
                        <tr>
                            <td><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></td>
                            <td>Room <?= htmlspecialchars($s['room_no']) ?></td>
                            <td><?= htmlspecialchars(trim($s['program'] . ' ' . $s['year_level'] . $s['section'])) ?></td>
                            <td><?= htmlspecialchars($s['course']) ?></td>
                            <td><?= htmlspecialchars($s['professor']) ?></td>
                            <td><span class="tag <?= htmlspecialchars($s['status']) ?>"><?= htmlspecialchars(schedule_status_label($s['status'])) ?></span></td>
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

<script src="script/app.js" defer></script>
</body>
</html>