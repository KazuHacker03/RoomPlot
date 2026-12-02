<?php
session_start();
require 'db.php';
require 'auth.php';

require_editor($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$programs = ['BSEMC', 'BSIT', 'BSCS', 'BSBA', 'BSED', 'BSEE'];
$years    = ['1', '2', '3', '4'];
$sections = ['A', 'B', 'C', 'D'];
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

const DAY_START = 420;   // 7:00 AM sa minuto
const DAY_END   = 1200;  // 8:00 PM sa minuto
const PX_HOUR   = 48;    // taas ng isang oras sa pixels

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

function hourLabel($h) {
    if ($h === 12) return '12 PM';
    return $h > 12 ? ($h - 12) . ' PM' : $h . ' AM';
}

function fmtTime($t) {
    return date('g:i A', strtotime($t));
}

function flash($msg, $type) {
    $_SESSION['rp_msg']  = $msg;
    $_SESSION['rp_type'] = $type;
}

// ---------- POST: add / submit / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        flash('Invalid request. Please try again.', 'error');
    } else {
        $act = $_POST['action'] ?? '';

        if ($act === 'add') {
            $roomId = (int)($_POST['room_id'] ?? 0);
            $day    = (int)($_POST['day_num'] ?? 0);
            $start  = substr($_POST['start'] ?? '', 0, 5);
            $end    = substr($_POST['end'] ?? '', 0, 5);
            $course = trim($_POST['course'] ?? '');
            $prof   = trim($_POST['professor'] ?? '');
            $prog   = $_POST['program'] ?? '';
            $year   = $_POST['year_level'] ?? '';
            $sec    = $_POST['section'] ?? '';

            $err = '';
            if (!$roomId || $day < 1 || $day > 7 || $start === '' || $end === '' ||
                $course === '' || $prof === '' ||
                !in_array($prog, $programs, true) ||
                !in_array($year, $years, true) ||
                !in_array($sec, $sections, true)) {
                $err = 'Kumpletuhin ang lahat ng field.';
            } else {
                $s = toMin($start);
                $e = toMin($end);
                if ($e <= $s) {
                    $err = 'Dapat mas malaki ang end time kaysa start time.';
                } elseif ($s < DAY_START || $e > DAY_END) {
                    $err = 'Dapat nasa pagitan ng 7:00 AM at 8:00 PM ang oras.';
                }
            }

            if ($err === '') {
                $startT = $start . ':00';
                $endT   = $end . ':00';

                // May ibang klase ba sa parehong kuwarto at oras?
                $c1 = $pdo->prepare('SELECT COUNT(*) FROM room_schedules
                                     WHERE room_id = ? AND day_num = ? AND start_time < ? AND end_time > ?');
                $c1->execute([$roomId, $day, $endT, $startT]);

                // May ibang klase ba para sa parehong section sa oras na ito?
                $c2 = $pdo->prepare('SELECT COUNT(*) FROM room_schedules
                                     WHERE program = ? AND year_level = ? AND section = ?
                                       AND day_num = ? AND start_time < ? AND end_time > ?');
                $c2->execute([$prog, $year, $sec, $day, $endT, $startT]);

                if ($c1->fetchColumn() > 0) {
                    $err = 'May klase na sa kuwartong ito sa oras na iyon.';
                } elseif ($c2->fetchColumn() > 0) {
                    $err = 'May klase na ang section na ito sa oras na iyon.';
                } else {
                    $pdo->prepare('INSERT INTO room_schedules
                        (room_id, day_num, start_time, end_time, course, section, professor, program, year_level, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$roomId, $day, $startT, $endT, $course, $sec, $prof, $prog, $year, 'pending']);
                    flash('Naidagdag ang klase. Pindutin ang "Submit section timetable" kapag tapos na.', 'success');
                }
            }

            if ($err !== '') {
                flash($err, 'error');
            }
        }

        if ($act === 'submit') {
            $pdo->prepare("UPDATE room_schedules SET status = 'submitted'
                           WHERE program = ? AND year_level = ? AND section = ? AND status = 'pending'")
                ->execute([$_POST['sp'] ?? '', $_POST['sy'] ?? '', $_POST['ss'] ?? '']);
            flash('Naisumite na ang timetable ng section.', 'success');
        }

        if ($act === 'delete') {
            $pdo->prepare("DELETE FROM room_schedules WHERE id = ? AND status = 'pending'")
                ->execute([(int)($_POST['id'] ?? 0)]);
            flash('Nabura ang klase.', 'success');
        }
    }

    $back = 'room-plotting.php' . (!empty($_SERVER['QUERY_STRING']) ? '?' . $_SERVER['QUERY_STRING'] : '');
    header('Location: ' . $back);
    exit;
}

// ---------- Flash ----------
$message = $_SESSION['rp_msg']  ?? '';
$msgType = $_SESSION['rp_type'] ?? '';
unset($_SESSION['rp_msg'], $_SESSION['rp_type']);

// ---------- Filters ----------
$fFloor = $_GET['floor'] ?? '';
$fType  = $_GET['type']  ?? '';
$fProg  = $_GET['prog']  ?? '';
$view   = ($_GET['view'] ?? 'day') === 'list' ? 'list' : 'day';

$dateStr = $_GET['date'] ?? date('Y-m-d');
$dt = DateTime::createFromFormat('Y-m-d', $dateStr);
if (!$dt) {
    $dt = new DateTime();
    $dateStr = $dt->format('Y-m-d');
}
$dayNum = (int)$dt->format('N');

$sp = in_array($_GET['sp'] ?? '', $programs, true) ? $_GET['sp'] : $programs[0];
$sy = in_array($_GET['sy'] ?? '', $years, true)    ? $_GET['sy'] : '1';
$ss = in_array($_GET['ss'] ?? '', $sections, true) ? $_GET['ss'] : 'A';

// ---------- Dropdown data ----------
$floors   = $pdo->query('SELECT DISTINCT floor FROM rooms ORDER BY floor')->fetchAll(PDO::FETCH_COLUMN);
$types    = $pdo->query('SELECT DISTINCT type FROM rooms ORDER BY type')->fetchAll(PDO::FETCH_COLUMN);
$allRooms = $pdo->query('SELECT id, room_no FROM rooms ORDER BY room_no')->fetchAll();

// ---------- Rooms para sa grid ----------
$where = []; $params = [];
if ($fFloor !== '') { $where[] = 'floor = ?'; $params[] = (int)$fFloor; }
if ($fType !== '')  { $where[] = 'type = ?';  $params[] = $fType; }
$st = $pdo->prepare('SELECT * FROM rooms' . ($where ? ' WHERE ' . implode(' AND ', $where) : '') . ' ORDER BY room_no');
$st->execute($params);
$rooms = $st->fetchAll();

$roomIdx = [];
foreach ($rooms as $i => $r) {
    $roomIdx[$r['id']] = $i;
}

// ---------- Klase ngayong araw ----------
$st = $pdo->prepare('SELECT s.*, r.room_no FROM room_schedules s
                     JOIN rooms r ON r.id = s.room_id
                     WHERE s.day_num = ? ORDER BY s.start_time');
$st->execute([$dayNum]);
$daySch = array_values(array_filter($st->fetchAll(), function ($s) use ($roomIdx, $fProg) {
    return isset($roomIdx[$s['room_id']]) && ($fProg === '' || $s['program'] === $fProg);
}));

// ---------- Timetable ng section ----------
$st = $pdo->prepare('SELECT s.*, r.room_no FROM room_schedules s
                     JOIN rooms r ON r.id = s.room_id
                     WHERE s.program = ? AND s.year_level = ? AND s.section = ?
                     ORDER BY s.day_num, s.start_time');
$st->execute([$sp, $sy, $ss]);
$secList    = $st->fetchAll();
$secPending = count(array_filter($secList, fn($s) => $s['status'] === 'pending'));

$gridHeight = (DAY_END - DAY_START) / 60 * PX_HOUR;

// Query string para sa mga form
$plotQs = http_build_query(['floor' => $fFloor, 'type' => $fType, 'prog' => $fProg, 'date' => $dateStr]);
$secQs  = http_build_query(['sp' => $sp, 'sy' => $sy, 'ss' => $ss]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Plotting – Class Scheduler</title>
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

        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; margin-bottom: 20px; }
        .eyebrow { font-size: 9px; letter-spacing: .12em; text-transform: uppercase; color: #9ca3af; margin-bottom: 6px; }
        .head h1 { font-size: 28px; font-weight: 700; margin-bottom: 4px; }
        .head p  { font-size: 12px; color: #6b7280; }
        .btn-create {
            background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff;
            border: none; border-radius: 8px; padding: 10px 16px;
            font-size: 12px; font-weight: 600; text-decoration: none; white-space: nowrap;
        }

        .alert { border-radius: 8px; padding: 11px 14px; font-size: 12px; margin-bottom: 16px; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }

        .card {
            background: #fff; border: 1px solid #ececf1; border-radius: 12px;
            padding: 18px; margin-bottom: 16px;
        }
        .card-head { display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; margin-bottom: 14px; }
        .card-title { font-size: 14px; font-weight: 700; }
        .card-sub   { font-size: 11px; color: #9ca3af; margin-top: 2px; }
        .pill-count {
            font-size: 10px; background: #fdf2f8; color: #9d174d;
            padding: 3px 9px; border-radius: 99px; font-weight: 600; white-space: nowrap;
        }

        .btn {
            border-radius: 8px; padding: 8px 14px; font-size: 11px; font-weight: 600;
            cursor: pointer; font-family: inherit; text-decoration: none; display: inline-block;
        }
        .btn-primary { background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff; border: none; }
        .btn-primary:disabled { opacity: .4; cursor: not-allowed; }
        .btn-ghost { background: #fff; color: #374151; border: 1px solid #e5e7eb; }
        .btn-danger { background: #fff; color: #b91c1c; border: 1px solid #fecaca; padding: 5px 10px; font-size: 10px; }

        select, input[type=text], input[type=time], input[type=date] {
            border: 1px solid #e5e7eb; border-radius: 8px; padding: 8px 10px;
            font-size: 11px; font-family: inherit; color: #111827; background: #fff; min-width: 110px;
        }

        .row-filters { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; }
        .row-filters label { font-size: 10px; color: #6b7280; display: block; margin-bottom: 4px; }

        .add-grid {
            display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr));
            gap: 10px; margin: 14px 0; padding: 14px; background: #fafafb;
            border: 1px dashed #e5e7eb; border-radius: 10px; align-items: end;
        }
        .add-grid label { font-size: 10px; color: #6b7280; display: block; margin-bottom: 4px; }
        .add-grid select, .add-grid input { width: 100%; }

        table { width: 100%; border-collapse: collapse; font-size: 11px; }
        th {
            text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; font-weight: 600; padding: 10px 12px; border-bottom: 1px solid #ececf1;
        }
        td { padding: 10px 12px; border-bottom: 1px solid #f3f3f6; color: #374151; }
        .empty { text-align: center; padding: 26px; color: #9ca3af; font-size: 12px; }

        .tag { font-size: 9px; font-weight: 600; padding: 3px 8px; border-radius: 99px; }
        .tag.pending   { background: #fef3c7; color: #92400e; }
        .tag.submitted { background: #ecfdf5; color: #047857; }

        /* ---------- Plot ---------- */
        .toolbar { display: flex; justify-content: space-between; align-items: center; gap: 12px; margin-bottom: 14px; flex-wrap: wrap; }
        .tabs {
            display: inline-flex; background: #fdf2f8; border: 1px solid #fbcfe8;
            border-radius: 9px; padding: 3px; gap: 2px;
        }
        .tabs a {
            padding: 6px 14px; border-radius: 7px; font-size: 11px; color: #9d174d;
            text-decoration: none; font-weight: 500;
        }
        .tabs a.active { background: #fff; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.06); }

        .plot-wrap { overflow-x: auto; border: 1px solid #ececf1; border-radius: 10px; background: #fff; }
        .plot-head, .plot-body { display: flex; min-width: max-content; }
        .plot-head { border-bottom: 1px solid #ececf1; background: #fafafb; }
        .corner, .time-col { flex: 0 0 64px; }
        .room-head {
            flex: 0 0 140px; padding: 10px; border-left: 1px solid #ececf1;
            font-size: 11px; font-weight: 700;
        }
        .room-head small { display: block; font-size: 9px; color: #9ca3af; font-weight: 400; margin-top: 2px; }

        .time-col { position: relative; height: <?= $gridHeight ?>px; border-right: 1px solid #ececf1; }
        .time-col span {
            position: absolute; right: 8px; transform: translateY(-50%);
            font-size: 9px; color: #9ca3af;
        }

        .room-col {
            flex: 0 0 140px; position: relative; height: <?= $gridHeight ?>px;
            border-left: 1px solid #ececf1;
            background-image: repeating-linear-gradient(to bottom, transparent 0, transparent 47px, #f3f3f6 47px, #f3f3f6 48px);
        }

        .block {
            position: absolute; left: 4px; right: 4px; border-radius: 7px;
            padding: 6px 8px; font-size: 10px; line-height: 1.35; overflow: hidden;
            border: 1px solid transparent;
        }
        .block.pending { opacity: .7; border: 1px dashed currentColor; }
        .block b { display: block; font-size: 11px; }
        .block small { display: block; color: inherit; opacity: .85; }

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
        <div class="crumb">Workspace / <span>Room Plotting</span></div>
        <div class="semester">● First Semester, AY 2025–2026</div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Room Plotting</h1>
            <p>Plan, coordinate, and keep your campus connected.</p>
        </div>
        <a href="#submissions" class="btn-create">+ Create schedule</a>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- ============ Section timetable submissions ============ -->
    <section class="card" id="submissions">
        <div class="card-head">
            <div>
                <div class="card-title">Section timetable submissions</div>
                <div class="card-sub">Pumili ng program, year, at section, tapos magdagdag ng klase.</div>
            </div>
            <div style="display:flex; gap:10px; align-items:center;">
                <span class="pill-count"><?= count($secList) ?> saved · <?= $secPending ?> pending</span>
                <form method="post" action="">
                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                    <input type="hidden" name="action" value="submit">
                    <input type="hidden" name="sp" value="<?= htmlspecialchars($sp) ?>">
                    <input type="hidden" name="sy" value="<?= htmlspecialchars($sy) ?>">
                    <input type="hidden" name="ss" value="<?= htmlspecialchars($ss) ?>">
                    <button type="submit" class="btn btn-primary" <?= $secPending === 0 ? 'disabled' : '' ?>
                            onclick="return confirm('Isumite ang timetable ng section na ito?');">
                        Submit section timetable
                    </button>
                </form>
            </div>
        </div>

        <form method="get" class="row-filters">
            <input type="hidden" name="floor" value="<?= htmlspecialchars($fFloor) ?>">
            <input type="hidden" name="type" value="<?= htmlspecialchars($fType) ?>">
            <input type="hidden" name="prog" value="<?= htmlspecialchars($fProg) ?>">
            <input type="hidden" name="date" value="<?= htmlspecialchars($dateStr) ?>">
            <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">

            <div>
                <label>Program</label>
                <select name="sp" onchange="this.form.submit()">
                    <?php foreach ($programs as $p): ?>
                        <option value="<?= $p ?>" <?= $p === $sp ? 'selected' : '' ?>><?= $p ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Year</label>
                <select name="sy" onchange="this.form.submit()">
                    <?php foreach ($years as $y): ?>
                        <option value="<?= $y ?>" <?= $y === $sy ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Section</label>
                <select name="ss" onchange="this.form.submit()">
                    <?php foreach ($sections as $s): ?>
                        <option value="<?= $s ?>" <?= $s === $ss ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <form method="post" action="" class="add-grid">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="add">
            <input type="hidden" name="year_level" value="<?= htmlspecialchars($sy) ?>">
            <input type="hidden" name="section" value="<?= htmlspecialchars($ss) ?>">

            <div>
                <label>Room</label>
                <select name="room_id" required>
                    <option value="">Select</option>
                    <?php foreach ($allRooms as $r): ?>
                        <option value="<?= $r['id'] ?>">Room <?= htmlspecialchars($r['room_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Day</label>
                <select name="day_num" required>
                    <?php foreach ($dayNames as $n => $name): ?>
                        <option value="<?= $n ?>" <?= $n === $dayNum ? 'selected' : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Start</label>
                <input type="time" name="start" required>
            </div>
            <div>
                <label>End</label>
                <input type="time" name="end" required>
            </div>
            <div>
                <label>Course</label>
                <input type="text" name="course" placeholder="e.g. CS101" required>
            </div>
            <div>
                <label>Professor</label>
                <input type="text" name="professor" placeholder="e.g. Dr. Reyes" required>
            </div>
            <div>
                <label>Program</label>
                <select name="program" required>
                    <?php foreach ($programs as $p): ?>
                        <option value="<?= $p ?>" <?= $p === $sp ? 'selected' : '' ?>><?= $p ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;">+ Add class</button>
            </div>
        </form>

        <?php if (empty($secList)): ?>
            <div class="empty">Walang klase para sa <?= htmlspecialchars("$sp $sy$ss") ?>.</div>
        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Day</th>
                        <th>Time</th>
                        <th>Room</th>
                        <th>Course</th>
                        <th>Professor</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($secList as $s): ?>
                        <tr>
                            <td><?= $dayNames[(int)$s['day_num']] ?? '' ?></td>
                            <td><?= fmtTime($s['start_time']) ?> – <?= fmtTime($s['end_time']) ?></td>
                            <td>Room <?= htmlspecialchars($s['room_no']) ?></td>
                            <td><?= htmlspecialchars($s['course']) ?></td>
                            <td><?= htmlspecialchars($s['professor']) ?></td>
                            <td><span class="tag <?= htmlspecialchars($s['status']) ?>"><?= htmlspecialchars(ucfirst($s['status'])) ?></span></td>
                            <td style="text-align:right;">
                                <?php if ($s['status'] === 'pending'): ?>
                                    <form method="post" action="" onsubmit="return confirm('Burahin ang klaseng ito?');" style="display:inline;">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="id" value="<?= $s['id'] ?>">
                                        <button type="submit" class="btn btn-danger">Delete</button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <!-- ============ Plot filters ============ -->
    <form method="get" class="card row-filters" style="align-items:flex-end;">
        <input type="hidden" name="sp" value="<?= htmlspecialchars($sp) ?>">
        <input type="hidden" name="sy" value="<?= htmlspecialchars($sy) ?>">
        <input type="hidden" name="ss" value="<?= htmlspecialchars($ss) ?>">
        <input type="hidden" name="view" value="<?= htmlspecialchars($view) ?>">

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
            <label>Room type</label>
            <select name="type" onchange="this.form.submit()">
                <option value="">All types</option>
                <?php foreach ($types as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= $t === $fType ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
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
            <label>Date</label>
            <input type="date" name="date" value="<?= htmlspecialchars($dateStr) ?>">
        </div>
        <div>
            <button type="submit" class="btn btn-ghost">Apply</button>
        </div>
    </form>

    <!-- ============ Plot ============ -->
    <section class="card">
        <div class="toolbar">
            <div>
                <div class="card-title"><?= $dt->format('l, F j, Y') ?></div>
                <div class="card-sub"><?= count($daySch) ?> klase ngayong araw</div>
            </div>
            <div class="tabs">
                <a href="?<?= $plotQs ?>&<?= $secQs ?>&view=day" class="<?= $view === 'day' ? 'active' : '' ?>">Day</a>
                <a href="?<?= $plotQs ?>&<?= $secQs ?>&view=list" class="<?= $view === 'list' ? 'active' : '' ?>">List</a>
            </div>
        </div>

        <?php if (empty($rooms)): ?>
            <div class="empty">Walang kuwarto na tumutugma sa filter.</div>

        <?php elseif ($view === 'day'): ?>
            <div class="plot-wrap">
                <div class="plot-head">
                    <div class="corner"></div>
                    <?php foreach ($rooms as $r): ?>
                        <div class="room-head">
                            Room <?= htmlspecialchars($r['room_no']) ?>
                            <small><?= htmlspecialchars($r['type']) ?></small>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div class="plot-body">
                    <div class="time-col">
                        <?php for ($h = 7; $h <= 20; $h++): ?>
                            <span style="top: <?= ($h - 7) * PX_HOUR ?>px;"><?= hourLabel($h) ?></span>
                        <?php endfor; ?>
                    </div>

                    <?php
                    // Ilagay ang bawat klase sa column ng kuwarto nito
                    $colBlocks = array_fill(0, count($rooms), []);
                    foreach ($daySch as $s) {
                        $colBlocks[$roomIdx[$s['room_id']]][] = $s;
                    }
                    ?>

                    <?php foreach ($rooms as $i => $r): ?>
                        <div class="room-col">
                            <?php foreach ($colBlocks[$i] as $s):
                                $sMin   = toMin($s['start_time']);
                                $eMin   = toMin($s['end_time']);
                                $top    = ($sMin - DAY_START) / 60 * PX_HOUR;
                                $height = ($eMin - $sMin) / 60 * PX_HOUR - 3;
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

        <?php else: ?>
            <table>
                <thead>
                    <tr>
                        <th>Time</th>
                        <th>Room</th>
                        <th>Section</th>
                        <th>Course</th>
                        <th>Professor</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($daySch)): ?>
                        <tr><td colspan="6" class="empty">Walang klase ngayong araw.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daySch as $s): ?>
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
        <?php endif; ?>
    </section>

    <div class="footer">
        <span>Pending classes are shown faded until the section timetable is submitted.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>