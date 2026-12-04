<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

// Admins only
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
            if (!in_array($req['role'], ['Dean', 'Program Chair', 'Professor'], true)) {
                flash('This role is no longer supported. Reject the request and ask the applicant to submit a new one.', 'error');
                header('Location: approval.php');
                exit;
            }
            $check = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $check->execute([$req['email']]);

            if ($check->fetch()) {
                flash('This email already has an account.', 'error');
            } else {
                $tempPassword = bin2hex(random_bytes(4));
                $employeeId   = generate_employee_id($pdo);

                if ($req['role'] === 'Dean') {
                    $schoolCheck = $pdo->prepare('SELECT code FROM schools WHERE code = ?');
                    $schoolCheck->execute([$req['department']]);
                } else {
                    $schoolCheck = $pdo->prepare('SELECT school_code FROM programs WHERE code = ?');
                    $schoolCheck->execute([$req['department']]);
                }
                $schoolCode = $schoolCheck->fetchColumn();

                if (!$schoolCode) {
                    flash('The requested school or program is no longer available.', 'error');
                    header('Location: approval.php');
                    exit;
                }

                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO users (full_name, email, employee_id, password, role, access_level, school_code, must_change_password) VALUES (?, ?, ?, ?, ?, ?, ?, 1)')
                    ->execute([
                        $req['full_name'],
                        $req['email'],
                        $employeeId,
                        password_hash($tempPassword, PASSWORD_DEFAULT),
                        $req['role'],
                        access_for_role($req['role']),
                        $schoolCode,
                    ]);
                $pdo->prepare("UPDATE access_requests SET status = 'approved' WHERE id = ?")
                    ->execute([$id]);
                $pdo->commit();

                audit_log($pdo, 'access_approved', 'Role: ' . $req['role'] . ', School: ' . $schoolCode, $req['email']);
                flash('Approved. Employee ID: ' . $employeeId . ' for ' . $req['email'] . '.', 'success', $tempPassword);
            }
        } elseif ($action === 'reject') {
            $pdo->prepare("UPDATE access_requests SET status = 'rejected' WHERE id = ?")
                ->execute([$id]);
            audit_log($pdo, 'access_rejected', 'Role: ' . $req['role'], $req['email']);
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

$statusLabels = ['pending' => 'Pending Review', 'approved' => 'Approved', 'rejected' => 'Rejected'];
$pendingCount = count(array_filter($requests, fn($r) => $r['status'] === 'pending'));
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Requests – Class Scheduler</title>
    
<link rel="stylesheet" href="style/approval.css">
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
            <h1>Access Requests</h1>
            <p>Review staff requests and issue Employee IDs.</p>
        </div>
    </div>

    <div class="meta">
        <div><span class="dot">●</span> <?= date('l, F j, Y') ?> · Week 9 of 18</div>
        <div>
            <span>Signed in as</span>
            <span><?= htmlspecialchars($admin['role']) ?></span>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>">
            <?= htmlspecialchars($message) ?>
            <?php if ($tempPassword): ?>
                <br>Temporary password (share it securely; the user must change it at first sign-in):
                <code><?= htmlspecialchars($tempPassword) ?></code>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <div class="tabs">
        <a href="approval.php" class="active">Access requests <span class="count"><?= $pendingCount ?></span></a>
    </div>

    <div style="height:12px"></div>

    <div class="table-card">
        <?php if (empty($requests)): ?>
            <div class="empty">No access requests.</div>
        <?php else: ?>
        <table>
            <thead>
                <tr>
                    <th>Applicant</th>
                    <th>School / Program</th>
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
                                    <form method="post" data-confirm="Reject this request?">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="id" value="<?= $r['id'] ?>">
                                        <input type="hidden" name="action" value="reject">
                                        <button type="submit" class="btn btn-reject">Reject</button>
                                    </form>
                                    <form method="post" data-confirm="Approve this request and create the account?">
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

<script src="script/app.js" defer></script>
</body>
</html>
