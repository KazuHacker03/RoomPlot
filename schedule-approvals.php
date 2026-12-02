<?php
session_start();
require 'db.php';
require 'auth.php';

require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$dayNames = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
$labels   = ['submitted' => 'Pending Approval', 'approved' => 'Approved', 'rejected' => 'Rejected'];
$tabStatus = ['pending' => 'submitted', 'approved' => 'approved', 'rejected' => 'rejected'];

function sa_flash($msg, $type) {
    $_SESSION['sa_msg']  = $msg;
    $_SESSION['sa_type'] = $type;
}

function fmtTime($t) {
    return date('g:i A', strtotime($t));
}

// ---------- POST: approve / reject / reopen (per section) ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $backTab = array_key_exists($_POST['tab'] ?? '', $tabStatus) ? $_POST['tab'] : 'pending';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        sa_flash('Invalid request. Please try again.', 'error');
    } else {
        $act  = $_POST['action'] ?? '';
        $prog = trim($_POST['program'] ?? '');
        $yr   = trim($_POST['year'] ?? '');
        $sec  = trim($_POST['section'] ?? '');

        // [from status, to status, message]
        $rules = [
            'approve' => ['submitted', 'approved', 'Naaprubahan ang section.'],
            'reject'  => ['submitted', 'rejected', 'Na-reject ang section.'],
            'reopen'  => ['rejected',  'pending',  'Binuksan ulit ang section para ma-edit ng editor.'],
        ];

        if (!isset($rules[$act]) || $prog === '' || $yr === '' || $sec === '') {
            sa_flash('Hindi kumpleto ang request.', 'error');
        } else {
            [$from, $to, $okMsg] = $rules[$act];

            $st = $pdo->prepare(
                'UPDATE room_schedules SET status = ?
                 WHERE program = ? AND year_level = ? AND section = ? AND status = ?'
            );
            $st->execute([$to, $prog, $yr, $sec, $from]);

            if ($st->rowCount() > 0) {
                sa_flash($okMsg, 'success');
            } else {
                sa_flash('Walang nabago. Baka na-process na ito.', 'error');
            }
        }
    }

    header('Location: schedule-approvals.php?tab=' . $backTab);
    exit;
}

// ---------- Flash ----------
$msg     = $_SESSION['sa_msg']  ?? '';
$msgType = $_SESSION['sa_type'] ?? '';
unset($_SESSION['sa_msg'], $_SESSION['sa_type']);

// ---------- Filters ----------
$tab  = array_key_exists($_GET['tab'] ?? '', $tabStatus) || ($_GET['tab'] ?? '') === 'all' ? $_GET['tab'] : 'pending';
$fProg = $_GET['prog'] ?? '';
$fYear = $_GET['year'] ?? '';
$fSec  = $_GET['sec'] ?? '';

$programs = $pdo->query('SELECT code FROM programs ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);

// ---------- Counts (bilang ng section, hindi ng row) ----------
$counts = $pdo->query(
    "SELECT status, COUNT(DISTINCT CONCAT(program, '|', year_level, '|', section)) AS c
     FROM room_schedules GROUP BY status"
)->fetchAll(PDO::FETCH_KEY_PAIR);

$cPending  = (int)($counts['submitted'] ?? 0);
$cApproved = (int)($counts['approved'] ?? 0);
$cRejected = (int)($counts['rejected'] ?? 0);
$cTotal    = $cPending + $cApproved + $cRejected;

// ---------- Rows ----------
$where  = [];
$params = [];
if ($tab === 'all') {
    $where[] = "s.status <> 'pending'";
} else {
    $where[] = 's.status = ?';
    $params[] = $tabStatus[$tab];
}
if ($fProg !== '') { $where[] = 's.program = ?';    $params[] = $fProg; }
if ($fYear !== '') { $where[] = 's.year_level = ?'; $params[] = $fYear; }
if ($fSec !== '')  { $where[] = 's.section = ?';    $params[] = $fSec; }

$st = $pdo->prepare(
    'SELECT s.*, r.room_no
     FROM room_schedules s
     JOIN rooms r ON r.id = s.room_id
     WHERE ' . implode(' AND ', $where) . '
     ORDER BY s.program, s.year_level, s.section, s.day_num, s.start_time'
);
$st->execute($params);
$rows = $st->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Approvals – Class Scheduler</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Schedule Approvals</span></div>
        <div class="semester">● First Semester, AY 2025–2026</div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Schedule Approvals</h1>
            <p>Suriin at aprubahan ang mga timetable na isinumite ng section.</p>
        </div>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Stats -->
    <div class="stats">
        <div class="stat">
            <div class="label">Pending approval</div>
            <div class="value"><?= $cPending ?></div>
            <div class="sub">Naghihintay ng desisyon</div>
        </div>
        <div class="stat">
            <div class="label">Approved</div>
            <div class="value"><?= $cApproved ?></div>
            <div class="sub">Sections na naaprubahan</div>
        </div>
        <div class="stat">
            <div class="label">Rejected</div>
            <div class="value"><?= $cRejected ?></div>
            <div class="sub">Sections na na-reject</div>
        </div>
        <div class="stat">
            <div class="label">Total submitted</div>
            <div class="value"><?= $cTotal ?></div>
            <div class="sub">Lahat ng naisumiteng section</div>
        </div>
    </div>

    <!-- Tabs -->
    <div class="tabs">
        <a href="?tab=pending"  class="<?= $tab === 'pending' ? 'active' : '' ?>">Pending <span class="count"><?= $cPending ?></span></a>
        <a href="?tab=approved" class="<?= $tab === 'approved' ? 'active' : '' ?>">Approved <span class="count"><?= $cApproved ?></span></a>
        <a href="?tab=rejected" class="<?= $tab === 'rejected' ? 'active' : '' ?>">Rejected <span class="count"><?= $cRejected ?></span></a>
        <a href="?tab=all"      class="<?= $tab === 'all' ? 'active' : '' ?>">All</a>
    </div>

    <!-- Filters -->
    <form method="get" class="card filters">
        <input type="hidden" name="tab" value="<?= $tab ?>">
        <div>
            <label>Program</label>
            <select name="prog" onchange="this.form.submit()">
                <option value="">All programs</option>
                <?php foreach ($programs as $p): ?>
                    <option value="<?= htmlspecialchars($p) ?>" <?= $p === $fProg ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Year</label>
            <select name="year" onchange="this.form.submit()">
                <option value="">All years</option>
                <?php foreach (['1', '2', '3', '4'] as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $fYear ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Section</label>
            <select name="sec" onchange="this.form.submit()">
                <option value="">All sections</option>
                <?php foreach (['A', 'B', 'C', 'D'] as $s): ?>
                    <option value="<?= $s ?>" <?= $s === $fSec ? 'selected' : '' ?>><?= $s ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </form>

    <!-- Table -->
    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Program</th>
                    <th>Year &amp; Section</th>
                    <th>Room</th>
                    <th>Day</th>
                    <th>Time</th>
                    <th>Subject</th>
                    <th>Professor</th>
                    <th>Status</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr><td colspan="9" class="empty">Walang naka-listang section sa tab na ito.</td></tr>
                <?php endif; ?>

                <?php foreach ($rows as $r): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($r['program']) ?></strong></td>
                        <td><?= htmlspecialchars($r['year_level'] . $r['section']) ?></td>
                        <td>Room <?= htmlspecialchars($r['room_no']) ?></td>
                        <td><?= $dayNames[(int)$r['day_num']] ?? '' ?></td>
                        <td><?= fmtTime($r['start_time']) ?> – <?= fmtTime($r['end_time']) ?></td>
                        <td><?= htmlspecialchars($r['course']) ?></td>
                        <td><?= htmlspecialchars($r['professor']) ?></td>
                        <td>
                            <span class="tag <?= htmlspecialchars($r['status']) ?>">
                                <?= htmlspecialchars($labels[$r['status']] ?? ucfirst($r['status'])) ?>
                            </span>
                        </td>
                        <td class="text-right">
                            <div class="actions">
                                <?php if ($r['status'] === 'submitted'): ?>
                                    <form method="post" action="schedule-approvals.php" class="inline"
                                          onsubmit="return confirm('Reject ang buong section na ito?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="tab" value="<?= $tab ?>">
                                        <input type="hidden" name="program" value="<?= htmlspecialchars($r['program']) ?>">
                                        <input type="hidden" name="year" value="<?= htmlspecialchars($r['year_level']) ?>">
                                        <input type="hidden" name="section" value="<?= htmlspecialchars($r['section']) ?>">
                                        <button type="submit" class="btn btn-sm btn-reject">Reject</button>
                                    </form>
                                    <form method="post" action="schedule-approvals.php" class="inline"
                                          onsubmit="return confirm('Aprubahan ang buong section na ito?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <input type="hidden" name="tab" value="<?= $tab ?>">
                                        <input type="hidden" name="program" value="<?= htmlspecialchars($r['program']) ?>">
                                        <input type="hidden" name="year" value="<?= htmlspecialchars($r['year_level']) ?>">
                                        <input type="hidden" name="section" value="<?= htmlspecialchars($r['section']) ?>">
                                        <button type="submit" class="btn btn-sm btn-primary">Approve</button>
                                    </form>
                                <?php elseif ($r['status'] === 'rejected'): ?>
                                    <form method="post" action="schedule-approvals.php" class="inline"
                                          onsubmit="return confirm('Buksan ulit ang section para ma-edit?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="reopen">
                                        <input type="hidden" name="tab" value="<?= $tab ?>">
                                        <input type="hidden" name="program" value="<?= htmlspecialchars($r['program']) ?>">
                                        <input type="hidden" name="year" value="<?= htmlspecialchars($r['year_level']) ?>">
                                        <input type="hidden" name="section" value="<?= htmlspecialchars($r['section']) ?>">
                                        <button type="submit" class="btn btn-sm">Reopen</button>
                                    </form>
                                <?php else: ?>
                                    <span class="muted">—</span>
                                <?php endif; ?>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <div class="footer">
        <span>Approve or reject applies to the whole section (program, year, and section).</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>