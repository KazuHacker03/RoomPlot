<?php
session_start();
require 'db.php';

if (!isset($_SESSION['user']) || ($_SESSION['role'] ?? '') !== 'Administrator') {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function flash($msg, $type, $password = '') {
    $_SESSION['flash_message']  = $msg;
    $_SESSION['flash_type']     = $type;
    $_SESSION['flash_password'] = $password;
}

// ---------- Approve / Reject ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        flash('Invalid request. Please try again.', 'error');
    } else {
        $id     = (int)($_POST['id'] ?? 0);
        $action = $_POST['action'] ?? '';

        $s = $pdo->prepare("SELECT * FROM password_reset_requests WHERE id = ? AND status = 'pending'");
        $s->execute([$id]);
        $req = $s->fetch();

        if (!$req) {
            flash('Request not found or already processed.', 'error');
        } elseif ($action === 'approve') {
            $u = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $u->execute([$req['email']]);

            if ($u->fetch()) {
                $tmp = bin2hex(random_bytes(4));

                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE email = ?')
                    ->execute([password_hash($tmp, PASSWORD_DEFAULT), $req['email']]);
                $pdo->prepare("UPDATE password_reset_requests SET status = 'approved' WHERE id = ?")
                    ->execute([$id]);
                $pdo->commit();

                flash('Password reset for ' . $req['email'] . '.', 'success', $tmp);
            } else {
                flash('No account found for this email.', 'error');
            }
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE password_reset_requests SET status = 'rejected' WHERE id = ?")
                ->execute([$id]);
            flash('Reset request rejected.', 'success');
        }
    }

    // Babalik sa mismong file na ito, kahit ano pa ang pangalan nito
    header('Location: ' . basename($_SERVER['PHP_SELF']));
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

$resets = $pdo->query(
    "SELECT r.*, u.full_name
     FROM password_reset_requests r
     LEFT JOIN users u ON u.email = r.email
     WHERE r.status = 'pending'
     ORDER BY r.created_at DESC"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password Requests – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f7f7f9; color: #111827;
            display: flex; min-height: 100vh;
        }

        /* Main */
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
        .eyebrow { font-size: 9px; letter-spacing: .12em; text-transform: uppercase; color: #9ca3af; margin-bottom: 6px; }
        .head h1 { font-size: 28px; font-weight: 700; margin-bottom: 4px; }
        .head p  { font-size: 12px; color: #6b7280; margin-bottom: 22px; }

        .alert { border-radius: 8px; padding: 11px 14px; font-size: 12px; margin-bottom: 16px; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert code {
            display: inline-block; margin-top: 6px; padding: 4px 8px;
            background: #fff; border: 1px solid #d1d5db; border-radius: 6px;
            font-size: 13px; font-weight: 700; letter-spacing: .05em; color: #111827;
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
        <div class="crumb">Workspace / <span>Forgot Password</span></div>
        <div class="right">
            <span class="semester">● First Semester, AY 2025–2026</span>
            <span class="mini-avatar"><?= htmlspecialchars($initials) ?></span>
        </div>
    </div>

    <div class="head">
        <div class="eyebrow">Account security</div>
        <h1>Forgot Password Requests</h1>
        <p>Mga user na humiling ng password reset. I-approve para makagawa ng temporary password.</p>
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

    <div class="table-card">
        <?php if (empty($resets)): ?>
            <div class="empty">Walang password reset request.</div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Account</th>
                    <th>Email</th>
                    <th>Requested</th>
                    <th class="col-actions">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($resets as $r): ?>
                    <tr>
                        <td class="who"><strong><?= htmlspecialchars($r['full_name'] ?? '—') ?></strong></td>
                        <td><?= htmlspecialchars($r['email']) ?></td>
                        <td><?= htmlspecialchars(date('M j, Y g:i A', strtotime($r['created_at']))) ?></td>
                        <td class="col-actions">
                            <div class="actions">
                                <form method="post" onsubmit="return confirm('Reject this reset request?');">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn btn-reject">Reject</button>
                                </form>
                                <form method="post" onsubmit="return confirm('Reset this password and generate a temporary one?');">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="action" value="approve">
                                    <button type="submit" class="btn btn-approve">Approve</button>
                                </form>
                            </div>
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