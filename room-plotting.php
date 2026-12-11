<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';
require __DIR__ . '/includes/schedule-import.php';

require_editor($pdo);
ensure_subject_columns($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$programs = visible_programs($pdo);
$years    = ['1', '2', '3', '4'];
$sections = ['A', 'B', 'C', 'D'];
$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];

const DAY_START = 420;   // 7:00 AM in minutes
const DAY_END   = 1200;  // 8:00 PM in minutes
const PX_HOUR   = 48;    // height of one hour in pixels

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

// ---------- Excel template download ----------
if (($_GET['template'] ?? '') === '1') {
    $tplRows = [
        ['Abi Maganda', 'EMC101', '201', 'Fri', '19:00', '20:00', 'BSEMC', '4', 'D'],
        ['Abi Maganda', 'EMC202', '202', 'Fri', '18:00', '19:00', 'BSEMC', '4', 'D'],
        ['Dr. Maria Reyes', 'CS101', '203', 'Fri', '19:00', '20:00', 'BSCS', '4', 'D'],
    ];
    $tplHeaders = ['Professor', 'Course', 'Room', 'Day', 'Start', 'End', 'Program', 'Year', 'Section'];
    audit_log($pdo, 'template_downloaded', 'Schedule import template downloaded');

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="room-schedule-template.xlsx"');
    echo schedule_template_xlsx($tplHeaders, $tplRows);
    exit;
}

// ---------- Excel import ----------
function import_conflict(array $slots, $key, $start, $end) {
    foreach ($slots[$key] ?? [] as $slot) {
        if ($start < $slot[1] && $end > $slot[0]) {
            return true;
        }
    }
    return false;
}

function import_schedules(PDO $pdo, array $rows, array $programs, array $years, array $sections) {
    $rooms = [];
    foreach ($pdo->query('SELECT id, room_no FROM rooms') as $r) {
        $rooms[strtolower(trim((string)$r['room_no']))] = (int)$r['id'];
    }
    $professors = [];
    foreach ($pdo->query('SELECT name FROM professors') as $r) {
        $professors[strtolower(trim($r['name']))] = $r['name'];
    }
    $subjects = [];
    foreach ($pdo->query('SELECT code FROM subjects') as $r) {
        $subjects[strtoupper(trim($r['code']))] = $r['code'];
    }

    $slots = ['room' => [], 'section' => [], 'professor' => []];
    foreach ($pdo->query('SELECT room_id, day_num, start_time, end_time, professor, program, year_level, section FROM room_schedules') as $e) {
        $a = toMin($e['start_time']);
        $b = toMin($e['end_time']);
        $slots['room'][$e['room_id'] . '|' . $e['day_num']][] = [$a, $b];
        $slots['section'][$e['program'] . '|' . $e['year_level'] . '|' . $e['section'] . '|' . $e['day_num']][] = [$a, $b];
        $slots['professor'][$e['professor'] . '|' . $e['day_num']][] = [$a, $b];
    }

    $ins = $pdo->prepare('INSERT INTO room_schedules
        (room_id, day_num, start_time, end_time, course, section, professor, program, year_level, status)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)');

    $added = 0;
    $errors = [];
    $pdo->beginTransaction();
    foreach ($rows as $row) {
        $line = $row['_row'];
        $prof = $professors[strtolower($row['professor'])] ?? '';
        $course = $subjects[strtoupper($row['course'])] ?? '';
        $roomKey = trim(preg_replace('/^room\s*/i', '', strtolower($row['room'])));
        $roomId = $rooms[$roomKey] ?? 0;
        $day = si_day($row['day']);
        $start = si_time($row['start']);
        $end = si_time($row['end']);
        $prog = strtoupper($row['program']);
        $year = trim($row['year']);
        $sec = strtoupper(trim($row['section']));

        if ($prof === '') { $errors[] = "Row $line: professor \"{$row['professor']}\" not found."; continue; }
        if ($course === '') { $errors[] = "Row $line: subject \"{$row['course']}\" not found."; continue; }
        if (!$roomId) { $errors[] = "Row $line: room \"{$row['room']}\" not found."; continue; }
        if (!$day) { $errors[] = "Row $line: day \"{$row['day']}\" is not valid."; continue; }
        if ($start === '' || $end === '') { $errors[] = "Row $line: start and end times are required."; continue; }
        if (!in_array($prog, $programs, true)) { $errors[] = "Row $line: program \"{$row['program']}\" is not available to you."; continue; }
        if (!in_array($year, $years, true) || !in_array($sec, $sections, true)) { $errors[] = "Row $line: year/section \"$year$sec\" is not valid."; continue; }

        $s = toMin($start);
        $e = toMin($end);
        if ($e <= $s) { $errors[] = "Row $line: end time must be later than start time."; continue; }
        if ($s < DAY_START || $e > DAY_END) { $errors[] = "Row $line: time must be between 7:00 AM and 8:00 PM."; continue; }
        if ($s % 30 !== 0 || $e % 30 !== 0) { $errors[] = "Row $line: time must be in 30-minute intervals."; continue; }
        if (import_conflict($slots['room'], $roomId . '|' . $day, $s, $e)) { $errors[] = "Row $line: room already has a class at that time."; continue; }
        if (import_conflict($slots['section'], $prog . '|' . $year . '|' . $sec . '|' . $day, $s, $e)) { $errors[] = "Row $line: $prog $year$sec already has a class at that time."; continue; }
        if (import_conflict($slots['professor'], $prof . '|' . $day, $s, $e)) { $errors[] = "Row $line: $prof already has a class at that time."; continue; }

        $ins->execute([$roomId, $day, $start . ':00', $end . ':00', $course, $sec, $prof, $prog, $year, 'pending']);
        $slots['room'][$roomId . '|' . $day][] = [$s, $e];
        $slots['section'][$prog . '|' . $year . '|' . $sec . '|' . $day][] = [$s, $e];
        $slots['professor'][$prof . '|' . $day][] = [$s, $e];
        $added++;
    }
    $pdo->commit();

    return [$added, $errors];
}

// ---------- POST: add / submit / delete ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        flash('Invalid request. Please try again.', 'error');
    } else {
        $act = $_POST['action'] ?? '';

        if ($act === 'import') {
            $file = $_FILES['schedule_file'] ?? null;
            if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                flash('Choose an .xlsx or .csv file to import.', 'error');
            } else {
                try {
                    $rows = schedule_import_rows($file['tmp_name'], $file['name']);
                    [$added, $errors] = import_schedules($pdo, $rows, $programs, $years, $sections);
                    $msg = $added > 0
                        ? "Imported $added of " . count($rows) . ' classes as pending.'
                        : 'No classes were imported.';
                    if ($errors) {
                        $msg .= ' ' . implode(' ', array_slice($errors, 0, 3));
                        if (count($errors) > 3) {
                            $msg .= ' (+' . (count($errors) - 3) . ' more)';
                        }
                    }
                    if ($added > 0) {
                        audit_log($pdo, 'schedules_imported', "$added classes imported from " . $file['name']);
                    }
                    flash($msg, $added > 0 ? 'success' : 'error');
                } catch (Throwable $ex) {
                    flash($ex->getMessage(), 'error');
                }
            }
        }

        if ($act === 'add' || $act === 'edit') {
            $editRowId = ($act === 'edit') ? (int)($_POST['id'] ?? 0) : 0;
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
                $err = 'Complete all fields.';
            } else {
                $s = toMin($start);
                $e = toMin($end);
                if ($e <= $s) {
                    $err = 'End time must be later than start time.';
                } elseif ($s < DAY_START || $e > DAY_END) {
                    $err = 'Time must be between 7:00 AM and 8:00 PM.';
                } elseif ($s % 30 !== 0 || $e % 30 !== 0) {
                    $err = 'Time must be in 30-minute intervals.';
                }
            }

            if ($err === '') {
                $startT = $start . ':00';
                $endT   = $end . ':00';

                // Is another class using the same room at this time?
                $c1 = $pdo->prepare('SELECT COUNT(*) FROM room_schedules
                                     WHERE room_id = ? AND day_num = ? AND start_time < ? AND end_time > ? AND id <> ?');
                $c1->execute([$roomId, $day, $endT, $startT, $editRowId]);

                // Is the same section already in another class at this time?
                $c2 = $pdo->prepare('SELECT COUNT(*) FROM room_schedules
                                     WHERE program = ? AND year_level = ? AND section = ?
                                       AND day_num = ? AND start_time < ? AND end_time > ? AND id <> ?');
                $c2->execute([$prog, $year, $sec, $day, $endT, $startT, $editRowId]);

                // Is the same professor already teaching in another room at this time?
                $c3 = $pdo->prepare('SELECT COUNT(*) FROM room_schedules
                                     WHERE professor = ? AND day_num = ?
                                       AND start_time < ? AND end_time > ? AND id <> ?');
                $c3->execute([$prof, $day, $endT, $startT, $editRowId]);

                if ($c1->fetchColumn() > 0) {
                    $err = 'This room already has a class at that time.';
                } elseif ($c2->fetchColumn() > 0) {
                    $err = 'This section already has a class at that time.';
                } elseif ($c3->fetchColumn() > 0) {
                    $err = 'This professor already has a class at that time.';
                } elseif ($act === 'edit') {
                    $pdo->prepare("UPDATE room_schedules
                        SET room_id = ?, day_num = ?, start_time = ?, end_time = ?, course = ?, professor = ?
                        WHERE id = ? AND status = 'pending'")
                        ->execute([$roomId, $day, $startT, $endT, $course, $prof, $editRowId]);
                    audit_log($pdo, 'class_updated', "$prog $year$sec · $course · $start-$end · $prof", 'Class ID ' . $editRowId);
                    flash('Class updated.', 'success');
                } else {
                    $pdo->prepare('INSERT INTO room_schedules
                        (room_id, day_num, start_time, end_time, course, section, professor, program, year_level, status)
                        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)')
                        ->execute([$roomId, $day, $startT, $endT, $course, $sec, $prof, $prog, $year, 'pending']);
                    audit_log($pdo, 'class_created', "$prog $year$sec · $course · $start-$end · $prof", 'Room ID ' . $roomId);
                    flash('Class added. Click "Submit section timetable" when done.', 'success');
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
            audit_log($pdo, 'schedule_submitted', 'Section timetable submitted', ($_POST['sp'] ?? '') . ' ' . ($_POST['sy'] ?? '') . ($_POST['ss'] ?? ''));
            flash('Section timetable submitted.', 'success');
        }

        if ($act === 'delete') {
            $pdo->prepare("DELETE FROM room_schedules WHERE id = ? AND status = 'pending'")
                ->execute([(int)($_POST['id'] ?? 0)]);
            audit_log($pdo, 'class_deleted', 'Pending class deleted', 'Class ID ' . (int)($_POST['id'] ?? 0));
            flash('Class deleted.', 'success');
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

$sp = in_array($_GET['sp'] ?? '', $programs, true) ? $_GET['sp'] : ($programs[0] ?? '');
$sy = in_array($_GET['sy'] ?? '', $years, true)    ? $_GET['sy'] : '1';
$ss = in_array($_GET['ss'] ?? '', $sections, true) ? $_GET['ss'] : 'A';

// ---------- Dropdown data ----------
$floors   = $pdo->query('SELECT DISTINCT floor FROM rooms ORDER BY floor')->fetchAll(PDO::FETCH_COLUMN);
$types    = $pdo->query('SELECT DISTINCT type FROM rooms ORDER BY type')->fetchAll(PDO::FETCH_COLUMN);
$allRooms = $pdo->query('SELECT id, room_no FROM rooms ORDER BY room_no')->fetchAll();

// Major subjects only for the selected program ($sp); Minor subjects for every program.
$subjSt = $pdo->prepare(
    "SELECT code, title, subject_type, hours, program_code
     FROM subjects
     WHERE subject_type = 'minor' OR program_code = ?
     ORDER BY subject_type, code"
);
$subjSt->execute([$sp]);
$subjectList = $subjSt->fetchAll();

// Labels and hours for every subject, so a professor's full subject list works.
$subjectHoursMap = [];
$subjectLabels = [];
foreach ($pdo->query('SELECT code, title, subject_type, hours FROM subjects') as $sub) {
    $subjectHoursMap[$sub['code']] = (float)$sub['hours'];
    $tag = ($sub['subject_type'] ?? 'minor') === 'major' ? 'Major' : 'Minor';
    $subjectLabels[$sub['code']] = $sub['code'] . ' · ' . $sub['title']
        . ' (' . $tag . ', ' . format_subject_hours($sub['hours'] ?? 3) . ')';
}

// Only professors who teach a subject offered by the selected program.
$profSt = $pdo->prepare(
    "SELECT DISTINCT p.name
     FROM professors p
     JOIN professor_subjects ps ON ps.professor_id = p.id
     JOIN subjects s ON s.id = ps.subject_id
     WHERE s.subject_type = 'minor' OR s.program_code = ?
     ORDER BY p.name"
);
$profSt->execute([$sp]);
$profList = $profSt->fetchAll(PDO::FETCH_COLUMN);

// Every subject assigned to each professor; the selected program's major comes first.
$profSubjSt = $pdo->prepare(
    "SELECT p.name, s.code
     FROM professors p
     JOIN professor_subjects ps ON ps.professor_id = p.id
     JOIN subjects s ON s.id = ps.subject_id
     ORDER BY p.name, (s.program_code = ?) DESC, s.code"
);
$profSubjSt->execute([$sp]);
$profSubjects = [];
foreach ($profSubjSt->fetchAll() as $row) {
    $profSubjects[$row['name']][] = $row['code'];
}

// 30-minute time slots between DAY_START (7:00 AM) and DAY_END (8:00 PM)
$timeSlots = [];
for ($m = DAY_START; $m <= DAY_END; $m += 30) {
    $val = sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    $timeSlots[$val] = date('g:i A', strtotime($val . ':00'));
}

// ---------- Rooms for the grid ----------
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

// ---------- Classes today ----------
$st = $pdo->prepare('SELECT s.*, r.room_no FROM room_schedules s
                     JOIN rooms r ON r.id = s.room_id
                     WHERE s.day_num = ? ORDER BY s.start_time');
$st->execute([$dayNum]);
$daySch = array_values(array_filter($st->fetchAll(), function ($s) use ($roomIdx, $fProg) {
    return isset($roomIdx[$s['room_id']]) && ($fProg === '' || $s['program'] === $fProg);
}));

// ---------- Section timetable ----------
$st = $pdo->prepare('SELECT s.*, r.room_no FROM room_schedules s
                     JOIN rooms r ON r.id = s.room_id
                     WHERE s.program = ? AND s.year_level = ? AND s.section = ?
                     ORDER BY s.day_num, s.start_time');
$st->execute([$sp, $sy, $ss]);
$secList    = $st->fetchAll();
$secPending = count(array_filter($secList, fn($s) => $s['status'] === 'pending'));

$editClassId = (int)($_GET['edit'] ?? 0);
$editClass = null;
if ($editClassId > 0) {
    foreach ($secList as $row) {
        if ((int)$row['id'] === $editClassId && $row['status'] === 'pending') {
            $editClass = $row;
            break;
        }
    }
}
$cf = $editClass ? [
    'id'        => (int)$editClass['id'],
    'room_id'   => (int)$editClass['room_id'],
    'day_num'   => (int)$editClass['day_num'],
    'start'     => substr($editClass['start_time'], 0, 5),
    'end'       => substr($editClass['end_time'], 0, 5),
    'course'    => $editClass['course'],
    'professor' => $editClass['professor'],
] : [
    'id'        => 0,
    'room_id'   => 0,
    'day_num'   => $dayNum,
    'start'     => '',
    'end'       => '',
    'course'    => '',
    'professor' => '',
];

$gridHeight = (DAY_END - DAY_START) / 60 * PX_HOUR;

// Query string for the forms
$plotQs = http_build_query(['floor' => $fFloor, 'type' => $fType, 'prog' => $fProg, 'date' => $dateStr]);
$secQs  = http_build_query(['sp' => $sp, 'sy' => $sy, 'ss' => $ss]);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Room Plotting – Class Scheduler</title>
    
<link rel="stylesheet" href="style/room-plotting.css">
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
            <h1>Room Plotting</h1>
            <p>Plan, coordinate, and keep your campus connected.</p>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($message) ?></div>
    <?php endif; ?>

    <!-- ============ Section timetable submissions ============ -->
    <section class="card" id="submissions">
        <div class="card-head">
            <div>
                <div class="card-title">Section timetable submissions</div>
                <div class="card-sub">Select a program, year, and section, then add a class.</div>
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
                            data-confirm="Submit this section's timetable?">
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
                <select name="sp" data-autosubmit>
                    <?php foreach ($programs as $p): ?>
                        <option value="<?= $p ?>" <?= $p === $sp ? 'selected' : '' ?>><?= $p ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Year</label>
                <select name="sy" data-autosubmit>
                    <?php foreach ($years as $y): ?>
                        <option value="<?= $y ?>" <?= $y === $sy ? 'selected' : '' ?>><?= $y ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Section</label>
                <select name="ss" data-autosubmit>
                    <?php foreach ($sections as $s): ?>
                        <option value="<?= $s ?>" <?= $s === $ss ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
        </form>

        <div class="import-box">
            <div class="import-copy">
                <div class="import-title">Bulk import</div>
                <div class="import-hint">Excel (.xlsx) or CSV · Professor, Course, Room, Day, Start, End, Program, Year, Section</div>
            </div>
            <form method="post" action="?<?= htmlspecialchars($plotQs) ?>&<?= htmlspecialchars($secQs) ?>"
                  enctype="multipart/form-data" class="import-form">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                <input type="hidden" name="action" value="import">
                <input type="file" name="schedule_file" accept=".xlsx,.csv" required>
                <button type="submit" class="btn btn-primary">Import schedules</button>
            </form>
            <a href="?template=1" class="btn btn-ghost">Download template</a>
        </div>

        <form method="post" action="?<?= htmlspecialchars($plotQs) ?>&<?= htmlspecialchars($secQs) ?>" class="add-grid" id="addClassForm">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="<?= $editClass ? 'edit' : 'add' ?>">
            <input type="hidden" name="id" value="<?= (int)$cf['id'] ?>">
            <input type="hidden" name="year_level" value="<?= htmlspecialchars($sy) ?>">
            <input type="hidden" name="section" value="<?= htmlspecialchars($ss) ?>">
            <input type="hidden" name="program" value="<?= htmlspecialchars($sp) ?>">

            <div>
                <label>Professor</label>
                <input type="text" name="professor" id="plotProf" list="profList" autocomplete="off"
                       value="<?= htmlspecialchars($cf['professor']) ?>" placeholder="Search a professor" required>
                <datalist id="profList">
                    <?php foreach ($profList as $pn): ?>
                        <option value="<?= htmlspecialchars($pn) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div>
                <label>Course</label>
                <select name="course" id="plotCourse" required>
                    <option value="">Select a subject</option>
                    <?php foreach ($subjectList as $sub): ?>
                        <option value="<?= htmlspecialchars($sub['code']) ?>" <?= $cf['course'] === $sub['code'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($subjectLabels[$sub['code']]) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Room</label>
                <select name="room_id" required>
                    <option value="">Select</option>
                    <?php foreach ($allRooms as $r): ?>
                        <option value="<?= $r['id'] ?>" <?= (int)$cf['room_id'] === (int)$r['id'] ? 'selected' : '' ?>>Room <?= htmlspecialchars($r['room_no']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Day</label>
                <select name="day_num" required>
                    <?php foreach ($dayNames as $n => $name): ?>
                        <option value="<?= $n ?>" <?= $n === (int)$cf['day_num'] ? 'selected' : '' ?>><?= $name ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Start</label>
                <select name="start" id="plotStart" required>
                    <option value="">Select</option>
                    <?php foreach ($timeSlots as $val => $label): if ($val === '20:00') continue; ?>
                        <option value="<?= $val ?>" <?= $cf['start'] === $val ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>End</label>
                <select name="end" id="plotEnd" required>
                    <option value="">Select</option>
                    <?php foreach ($timeSlots as $val => $label): if ($val === '07:00') continue; ?>
                        <option value="<?= $val ?>" <?= $cf['end'] === $val ? 'selected' : '' ?>><?= $label ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div style="display:flex; gap:6px;">
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $editClass ? 'Save changes' : '+ Add class' ?>
                </button>
                <?php if ($editClass): ?>
                    <a href="?<?= htmlspecialchars($plotQs) ?>&<?= htmlspecialchars($secQs) ?>#submissions" class="btn btn-ghost">Cancel</a>
                <?php endif; ?>
            </div>
        </form>

        <?php if (empty($secList)): ?>
            <div class="empty">No classes for <?= htmlspecialchars("$sp $sy$ss") ?>.</div>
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
                            <td><span class="tag <?= htmlspecialchars($s['status']) ?>"><?= htmlspecialchars(schedule_status_label($s['status'])) ?></span></td>
                            <td style="text-align:right; white-space:nowrap;">
                                <?php if ($s['status'] === 'pending'): ?>
                                    <a href="?<?= htmlspecialchars($plotQs) ?>&<?= htmlspecialchars($secQs) ?>&edit=<?= (int)$s['id'] ?>#submissions" class="btn btn-ghost" style="padding:5px 10px; font-size:10px;">Edit</a>
                                    <form method="post" action="?<?= htmlspecialchars($plotQs) ?>&<?= htmlspecialchars($secQs) ?>" data-confirm="Delete this class?" style="display:inline;">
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
            <select name="floor" data-autosubmit>
                <option value="">All floors</option>
                <?php foreach ($floors as $f): ?>
                    <option value="<?= $f ?>" <?= (string)$f === (string)$fFloor ? 'selected' : '' ?>>Floor <?= $f ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Room type</label>
            <select name="type" data-autosubmit>
                <option value="">All types</option>
                <?php foreach ($types as $t): ?>
                    <option value="<?= htmlspecialchars($t) ?>" <?= $t === $fType ? 'selected' : '' ?>><?= htmlspecialchars($t) ?></option>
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
                <div class="card-sub"><?= count($daySch) ?> classes today</div>
            </div>
            <div class="tabs">
                <a href="?<?= $plotQs ?>&<?= $secQs ?>&view=day" class="<?= $view === 'day' ? 'active' : '' ?>">Day</a>
                <a href="?<?= $plotQs ?>&<?= $secQs ?>&view=list" class="<?= $view === 'list' ? 'active' : '' ?>">List</a>
            </div>
        </div>

        <?php if (empty($rooms)): ?>
            <div class="empty">No rooms match the filter.</div>

        <?php elseif ($view === 'day'): ?>
            <div class="plot-wrap" style="--grid-height: <?= $gridHeight ?>px;">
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
                    // Put each class in its room's column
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
                        <tr><td colspan="6" class="empty">No classes today.</td></tr>
                    <?php endif; ?>
                    <?php foreach ($daySch as $s): ?>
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
        <?php endif; ?>
    </section>

    <div class="footer">
        <span>Pending classes are shown faded until the section timetable is submitted.</span>
    </div>

</main>

<script src="script/app.js" defer></script>
<script>
(function () {
    var subjectHours = <?= json_encode($subjectHoursMap) ?>;
    var startSel = document.getElementById('plotStart');
    var endSel = document.getElementById('plotEnd');
    var courseInp = document.getElementById('plotCourse');
    var profInp = document.getElementById('plotProf');
    var profSubjects = <?= json_encode($profSubjects) ?>;
    var subjectLabels = <?= json_encode($subjectLabels) ?>;
    if (!startSel || !endSel || !courseInp || !profInp) return;

    function toMin(val) {
        if (!val) return null;
        var parts = val.split(':');
        return parseInt(parts[0], 10) * 60 + parseInt(parts[1], 10);
    }
    function fromMin(m) {
        var h = Math.floor(m / 60);
        var min = m % 60;
        return (h < 10 ? '0' : '') + h + ':' + (min < 10 ? '0' : '') + min;
    }

    function autoEnd() {
        var code = courseInp.value.trim();
        var sMin = toMin(startSel.value);
        if (sMin === null || !subjectHours[code]) return;
        var eMin = sMin + Math.round(subjectHours[code] * 60);
        if (eMin > 1200) eMin = 1200;
        var target = fromMin(eMin);
        if (endSel.querySelector('option[value="' + target + '"]')) {
            endSel.value = target;
        }
    }

    // Professor first: list all of the professor's subjects and prefill one.
    function applyProfessor() {
        var codes = profSubjects[profInp.value.trim()];
        if (!codes || !codes.length) return;
        var current = courseInp.value;
        courseInp.innerHTML = '';
        var blank = document.createElement('option');
        blank.value = '';
        blank.textContent = 'Select a subject';
        courseInp.appendChild(blank);
        codes.forEach(function (code) {
            var opt = document.createElement('option');
            opt.value = code;
            opt.textContent = subjectLabels[code] || code;
            courseInp.appendChild(opt);
        });
        courseInp.value = codes.indexOf(current) !== -1 ? current : codes[0];
        autoEnd();
    }
    profInp.addEventListener('input', applyProfessor);
    profInp.addEventListener('change', applyProfessor);

    courseInp.addEventListener('change', autoEnd);
    startSel.addEventListener('change', function () {
        if (!endSel.value || subjectHours[courseInp.value.trim()]) {
            autoEnd();
        }
    });

    if (profInp.value.trim()) applyProfessor();
})();
</script>
</body>
</html>