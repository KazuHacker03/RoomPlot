<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin($pdo);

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
            $u = $pdo->prepare('SELECT employee_id FROM users WHERE email = ?');
            $u->execute([$req['email']]);
            $account = $u->fetch();

            if ($account) {
                $tmp = bin2hex(random_bytes(4));

                $pdo->beginTransaction();
                $pdo->prepare('UPDATE users SET password = ?, must_change_password = 1 WHERE email = ?')
                    ->execute([password_hash($tmp, PASSWORD_DEFAULT), $req['email']]);
                $pdo->prepare("UPDATE password_reset_requests SET status = 'approved' WHERE id = ?")
                    ->execute([$id]);
                $pdo->commit();

                audit_log($pdo, 'password_reset', 'Temporary password issued', $req['email']);
                flash('Password reset for ' . $req['email'] . '. Employee ID: ' . $account['employee_id'] . '.', 'success', $tmp);
            } else {
                flash('No account found for this email.', 'error');
            }
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE password_reset_requests SET status = 'rejected' WHERE id = ?")
                ->execute([$id]);
            audit_log($pdo, 'password_reset_rejected', 'Reset request rejected', $req['email']);
            flash('Reset request rejected.', 'success');
        }
    }

    // Redirect back to this same file, whatever its name is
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
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Password Resets – Class Scheduler</title>
    
<link rel="stylesheet" href="style/passwordresets.css">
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
        <div class="eyebrow">Account security</div>
        <h1>Password Resets</h1>
        <p>Users who requested a password reset. Approve to generate a temporary password.</p>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>">
            <?= htmlspecialchars($message) ?>
            <?php if ($tempPassword): ?>
                <br>Temporary password (give it to the user and change it immediately):
                <code><?= htmlspecialchars($tempPassword) ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="table-card">
        <?php if (empty($resets)): ?>
            <div class="empty">No password reset requests.</div>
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
                                <form method="post" data-confirm="Reject this reset request?">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                    <input type="hidden" name="action" value="reject">
                                    <button type="submit" class="btn btn-reject">Reject</button>
                                </form>
                                <form method="post" data-confirm="Reset this password and generate a temporary one?">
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

<script src="script/app.js" defer></script>
</body>
</html>