<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_schedule_approver($pdo);

$scope = schedule_scope($pdo);
$programs = scoped_programs($pdo);
$me = current_user($pdo);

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
            'approve' => ['submitted', 'approved', 'Section approved.'],
            'reject'  => ['submitted', 'rejected', 'Section rejected.'],
            'reopen'  => ['rejected',  'pending',  'Section reopened so the editor can make changes.'],
        ];

        if (!isset($rules[$act]) || $prog === '' || $yr === '' || $sec === '') {
            sa_flash('Incomplete request.', 'error');
        } elseif (!in_array($prog, $programs, true)) {
            sa_flash('You can only manage schedules for your own school\'s programs.', 'error');
        } else {
            [$from, $to, $okMsg] = $rules[$act];

            $st = $pdo->prepare(
                'UPDATE room_schedules s SET s.status = ?
                 WHERE s.program = ? AND s.year_level = ? AND s.section = ? AND s.status = ?
                   AND (' . $scope['where'] . ')'
            );
            $st->execute(array_merge([$to, $prog, $yr, $sec, $from], $scope['params']));

            if ($st->rowCount() > 0) {
                audit_log($pdo, 'schedule_' . $act, 'Status changed to ' . $to, $prog . ' ' . $yr . $sec);
                sa_flash($okMsg, 'success');
            } else {
                sa_flash('Nothing changed. It may already have been processed.', 'error');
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
$fProg = in_array($_GET['prog'] ?? '', $programs, true) ? $_GET['prog'] : '';
$fYear = $_GET['year'] ?? '';
$fSec  = $_GET['sec'] ?? '';

// ---------- Counts (sections, not rows) ----------
$cntSt = $pdo->prepare(
    "SELECT s.status, COUNT(DISTINCT CONCAT(s.program, '|', s.year_level, '|', s.section)) AS c
     FROM room_schedules s
     WHERE " . $scope['where'] . "
     GROUP BY s.status"
);
$cntSt->execute($scope['params']);
$counts = $cntSt->fetchAll(PDO::FETCH_KEY_PAIR);

$cPending  = (int)($counts['submitted'] ?? 0);
$cApproved = (int)($counts['approved'] ?? 0);
$cRejected = (int)($counts['rejected'] ?? 0);
$cTotal    = $cPending + $cApproved + $cRejected;

// ---------- Rows ----------
$where  = ['(' . $scope['where'] . ')'];
$params = $scope['params'];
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

// Group the class rows into sections so one decision covers the whole timetable.
$groups = [];
foreach ($rows as $r) {
    $key = $r['program'] . '|' . $r['year_level'] . '|' . $r['section'];
    if (!isset($groups[$key])) {
        $groups[$key] = ['first' => $r, 'items' => []];
    }
    $groups[$key]['items'][] = $r;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Schedule Approvals – Class Scheduler</title>
    <link rel="stylesheet" href="style/admin.css">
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
            <h1>Schedule Approvals</h1>
            <p>
                Review and approve the timetables submitted by each section<?php if (is_dean($pdo) && !empty($me['school_code'])): ?> in <?= htmlspecialchars($me['school_code']) ?><?php endif; ?>.
            </p>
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
            <div class="sub">Awaiting decision</div>
        </div>
        <div class="stat">
            <div class="label">Approved</div>
            <div class="value"><?= $cApproved ?></div>
            <div class="sub">Approved sections</div>
        </div>
        <div class="stat">
            <div class="label">Rejected</div>
            <div class="value"><?= $cRejected ?></div>
            <div class="sub">Rejected sections</div>
        </div>
        <div class="stat">
            <div class="label">Total submitted</div>
            <div class="value"><?= $cTotal ?></div>
            <div class="sub">All submitted sections</div>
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
            <select name="prog" data-autosubmit>
                <option value="">All programs</option>
                <?php foreach ($programs as $p): ?>
                    <option value="<?= htmlspecialchars($p) ?>" <?= $p === $fProg ? 'selected' : '' ?>><?= htmlspecialchars($p) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Year</label>
            <select name="year" data-autosubmit>
                <option value="">All years</option>
                <?php foreach (['1', '2', '3', '4'] as $y): ?>
                    <option value="<?= $y ?>" <?= $y === $fYear ? 'selected' : '' ?>><?= $y ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>Section</label>
            <select name="sec" data-autosubmit>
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
                    <th>Classes</th>
                    <th>Status</th>
                    <th>Schedule preview</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($groups)): ?>
                    <tr><td colspan="6" class="empty">No sections listed in this tab.</td></tr>
                <?php endif; ?>

                <?php foreach ($groups as $g): $r = $g['first']; ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($r['program']) ?></strong></td>
                        <td><?= htmlspecialchars($r['year_level'] . $r['section']) ?></td>
                        <td><?= count($g['items']) ?></td>
                        <td>
                            <span class="tag <?= htmlspecialchars($r['status']) ?>">
                                <?= htmlspecialchars($labels[$r['status']] ?? ucfirst($r['status'])) ?>
                            </span>
                        </td>
                        <td>
                            <details class="schedule-preview">
                                <summary>View schedule</summary>
                                <table>
                                    <thead>
                                        <tr>
                                            <th>Day</th>
                                            <th>Time</th>
                                            <th>Room</th>
                                            <th>Subject</th>
                                            <th>Professor</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($g['items'] as $item): ?>
                                            <tr>
                                                <td><?= $dayNames[(int)$item['day_num']] ?? '' ?></td>
                                                <td><?= fmtTime($item['start_time']) ?> – <?= fmtTime($item['end_time']) ?></td>
                                                <td>Room <?= htmlspecialchars($item['room_no']) ?></td>
                                                <td><?= htmlspecialchars($item['course']) ?></td>
                                                <td><?= htmlspecialchars($item['professor']) ?></td>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </details>
                        </td>
                        <td class="text-right">
                            <div class="actions">
                                <?php if ($r['status'] === 'submitted'): ?>
                                    <form method="post" action="schedule-approvals.php" class="inline"
                                          data-confirm="Reject this entire section?">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <input type="hidden" name="tab" value="<?= $tab ?>">
                                        <input type="hidden" name="program" value="<?= htmlspecialchars($r['program']) ?>">
                                        <input type="hidden" name="year" value="<?= htmlspecialchars($r['year_level']) ?>">
                                        <input type="hidden" name="section" value="<?= htmlspecialchars($r['section']) ?>">
                                        <button type="submit" class="btn btn-sm btn-reject">Reject</button>
                                    </form>
                                    <form method="post" action="schedule-approvals.php" class="inline"
                                          data-confirm="Approve this entire section?">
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
                                          data-confirm="Reopen this section for editing?">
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

<script src="script/app.js" defer></script>
</body>
</html>