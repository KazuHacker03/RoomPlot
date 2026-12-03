<?php
session_start();
require 'db.php';
require 'auth.php';

// Admin lang ang makakapasok
require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function flash($msg, $type, $password = '') {
    $_SESSION['flash_message']  = $msg;
    $_SESSION['flash_type']     = $type;
    $_SESSION['flash_password'] = $password;
}

// ---------- Approve / Reject access requests ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        flash('Invalid request. Please try again.', 'error');
    } else {
        $id     = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';

        $stmt = $pdo->prepare("SELECT * FROM access_requests WHERE id = ? AND status = 'pending'");
        $stmt->execute([$id]);
        $req = $stmt->fetch();

        if (!$req) {
            flash('Request not found or already processed.', 'error');
        } elseif ($action === 'approve') {
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $check->execute([$req['email']]);

            if ($check->fetch()) {
                flash('This email already has an account.', 'error');
            } else {
                $tempPassword = bin2hex(random_bytes(4));

                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO users (full_name, email, password, role, access_level, must_change_password) VALUES (?, ?, ?, ?, ?, 1)')
                    ->execute([
                        $req['full_name'],
                        $req['email'],
                        password_hash($tempPassword, PASSWORD_DEFAULT),
                        $req['role'],
                        access_for_role($req['role']),
                    ]);
                $pdo->prepare("UPDATE access_requests SET status = 'approved' WHERE id = ?")
                    ->execute([$id]);
                $pdo->commit();

                flash('Approved. Account created for ' . $req['email'] . '.', 'success', $tempPassword);
            }
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE access_requests SET status = 'rejected' WHERE id = ?")
                ->execute([$id]);
            flash('Request rejected.', 'success');
        }
    }

    header('Location: approval.php');
    exit;
}

// ---------- Flash messages ----------
$message      = $_SESSION['flash_message']  ?? '';
$msgType      = $_SESSION['flash_type']     ?? '';
$tempPassword = $_SESSION['flash_password'] ?? '';
unset($_SESSION['flash_message'], $_SESSION['flash_type'], $_SESSION['flash_password']);

// ---------- Data ----------
$me = $pdo->prepare('SELECT full_name, role FROM users WHERE email = ?');
$me->execute([$_SESSION['user']]);
$admin = $me->fetch() ?: ['full_name' => $_SESSION['user'], 'role' => 'Administrator'];

$initials = strtoupper(substr($admin['full_name'], 0, 1));
if (strpos($admin['full_name'], ' ') !== false) {
    $initials .= strtoupper(substr(strrchr($admin['full_name'], ' '), 1, 1));
}

$requests      = $pdo->query('SELECT * FROM access_requests ORDER BY created_at DESC')->fetchAll();
$scheduleCount = 10; // sample

$statusLabels = ['pending' => 'Pending Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];
$pendingCount = count(array_filter($requests, fn($r) => $r['status'] === 'pending'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Requests – Class Scheduler</title>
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
        .topbar .right { display: flex; align-items: center; gap: 14px; }
        .topbar .semester { color: #9d174d; }
        .topbar .mini-avatar {
            width: 26px; height: 26px; border-radius: 50%; background: #fce7f3; color: #9d174d;
            display: grid; place-items: center; font-size: 10px; font-weight: 700;
        }

        .head { display: flex; justify-content: space-between; align-items: flex-start; gap: 20px; }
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
            margin: 22px 0 14px; font-size: 11px; color: #6b7280;
        }
        .meta .dot { color: #db2777; }
        .meta .select {
            border: 1px solid #e5e7eb; background: #fff; border-radius: 7px;
            padding: 6px 10px; font-size: 11px; color: #111827;
        }

        .alert { border-radius: 8px; padding: 11px 14px; font-size: 12px; margin-bottom: 16px; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert code {
            display: inline-block; margin-top: 6px; padding: 4px 8px;
            background: #fff; border: 1px solid #d1d5db; border-radius: 6px;
            font-size: 13px; font-weight: 700; letter-spacing: .05em; color: #111827;
        }

        .tabs { display: inline-flex; background: #f0f0f3; border-radius: 9px; padding: 3px; gap: 2px; }
        .tabs a {
            padding: 7px 12px; border-radius: 7px; font-size: 11px; color: #6b7280;
            text-decoration: none; font-weight: 500;
        }
        .tabs a.active { background: #fff; color: #111827; font-weight: 600; box-shadow: 0 1px 2px rgba(0,0,0,.06); }
        .tabs a .count {
            display: inline-block; background: #fce7f3; color: #9d174d;
            font-size: 9px; padding: 1px 5px; border-radius: 99px; margin-left: 4px;
        }

        .table-card { background: #fff; border: 1px solid #ececf1; border-radius: 12px; overflow: hidden; }
        table { width: 100%; border-collapse: collapse; font-size: 12px; }
        th {
            text-align: left; font-size: 9px; text-transform: uppercase; letter-spacing: .08em;
            color: #9ca3af; font-weight: 600; padding: 12px 16px; border-bottom: 1px solid #ececf1;
        }
        td { padding: 14px 16px; border-bottom: 1px solid #f3f3f6; color: #374151; vertical-align: middle; }
        tr:last-child td { border-bottom: none; }
        .who strong { display: block; font-size: 12px; color: #111827; }
        .who small  { font-size: 10px; color: #9ca3af; }
        .col-actions { text-align: right; }
        .access-tag { font-size: 10px; color: #9ca3af; margin-left: 4px; }

        .status {
            display: inline-block; font-size: 10px; font-weight: 600;
            padding: 4px 9px; border-radius: 99px;
        }
        .status.pending  { background: #fdf2f8; color: #9d174d; }
        .status.rejected { background: #fef2f2; color: #b91c1c; }
        .status.approved { background: #ecfdf5; color: #047857; }

        .actions { display: inline-flex; gap: 8px; }
        .btn {
            border-radius: 7px; padding: 7px 14px; font-size: 11px; font-weight: 600;
            cursor: pointer; font-family: inherit;
        }
        .btn-reject { background: #fff; color: #b91c1c; border: 1px solid #fecaca; }
        .btn-reject:hover { background: #fef2f2; }
        .btn-approve { background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff; border: none; }
        .btn-approve:hover { background: linear-gradient(90deg, #5e1639 0%, #430520 100%); }

        .empty { text-align: center; padding: 36px; color: #9ca3af; font-size: 12px; }

        .footer {
            display: flex; justify-content: space-between; margin-top: 16px;
            font-size: 10px; color: #9ca3af;
        }

        @media (max-width: 900px) {
            .main { margin-left: 0; padding: 16px; }
        }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Access Requests</span></div>
        <div class="right">
            <span class="semester">● First Semester, AY 2025–2026</span>
            <span class="mini-avatar"><?= htmlspecialchars($initials) ?></span>
        </div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Access Requests</h1>
            <p>Plan, coordinate, and keep your campus connected.</p>
        </div>
        <?php if (can_edit($pdo)): ?>
            <a href="schedule-calendar.php" class="btn-create">+ Create schedule</a>
        <?php endif; ?>
    </div>

    <div class="meta">
        <div><span class="dot">●</span> <?= date('l, F j, Y') ?> · Week 9 of 18</div>
        <div>
            <span>Viewing as</span>
            <span class="select"><?= htmlspecialchars($admin['role']) ?> ⌄</span>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>">
            <?= htmlspecialchars($message) ?>
            <?php if ($tempPassword): ?>
                <br>Temporary password (ibigay sa user at palitan agad):
                <code><?= htmlspecialchars($tempPassword) ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="tabs">
        <a href="approval.php" class="active">Access requests <span class="count"><?= $pendingCount ?></span></a>
        <a href="schedule-approvals.php">Schedules <span class="count"><?= $scheduleCount ?></span></a>
    </div>

    <div style="height:12px"></div>

    <div class="table-card">
        <?php if (empty($requests)): ?>
            <div class="empty">Walang access request.</div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Applicant</th>
                    <th>Program</th>
                    <th>Requested role</th>
                    <th>Status</th>
                    <th class="col-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($requests as $r): ?>
                    <tr>
                        <td class="who">
                            <strong><?= htmlspecialchars($r['full_name']) ?></strong>
                            <small><?= htmlspecialchars($r['email']) ?></small>
                        </td>
                        <td><?= htmlspecialchars($r['department']) ?></td>
                        <td>
                            <?= htmlspecialchars($r['role']) ?>
                            <span class="access-tag">(<?= access_for_role($r['role']) === 'editor' ? 'Editor' : 'Viewer' ?>)</span>
                        </td>
                        <td>
                            <span class="status <?= htmlspecialchars($r['status']) ?>">
                                <?= htmlspecialchars($statusLabels[$r['status']] ?? $r['status']) ?>
                            </span>
                        </td>
                        <td class="col-actions">
                            <?php if ($r['status'] === 'pending'): ?>
                                <div class="actions">
                                    <form method="post" onsubmit="return confirm('Reject this request?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <button type="submit" class="btn btn-reject">Reject</button>
                                    </form>
                                    <form method="post" onsubmit="return confirm('Approve this request and create the account?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="approve">
                                        <button type="submit" class="btn btn-approve">Approve</button>
                                    </form>
                                </div>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
        <?php endif; ?>
    </div>

    <div class="footer">
        <span>Requests are reviewed by the system administrator.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>