<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

// Must be signed in (Admin, Editor, or Viewer)
if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$message = '';
$msgType = '';

// ---------- Load the account ----------
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$_SESSION['user']]);
$row = $stmt->fetch();

// If still on a temporary password (must_change_password = 1), do not ask for the current password
$hasFlag    = $row && array_key_exists('must_change_password', $row);
$mustChange = $hasFlag && !empty($row['must_change_password']);

// ---------- Change password ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $current = $_POST['current_password'] ?? '';
    $new     = $_POST['new_password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        $message = 'Invalid request. Please try again.';
        $msgType = 'error';
    } elseif (!$row) {
        $message = 'Account not found.';
        $msgType = 'error';
    } elseif (!$mustChange && !password_verify($current, $row['password'])) {
        $message = 'Current password is incorrect.';
        $msgType = 'error';
    } elseif (($policyError = password_policy_error($new)) !== null) {
        $message = $policyError;
        $msgType = 'error';
    } elseif ($new !== $confirm) {
        $message = 'New password and confirmation do not match.';
        $msgType = 'error';
    } elseif (password_verify($new, $row['password'])) {
        $message = 'The new password must differ from the current password.';
        $msgType = 'error';
    } else {
        if ($hasFlag) {
            $pdo->prepare('UPDATE users SET password = ?, must_change_password = 0 WHERE email = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user']]);
        } else {
            $pdo->prepare('UPDATE users SET password = ? WHERE email = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $_SESSION['user']]);
        }
        $mustChange = false;
        audit_log($pdo, 'password_changed', 'Password updated by user', $row['employee_id'] ?? '');

        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(16));

        $message = 'Your password has been changed. Use it on your next login.';
        $msgType = 'success';
    }
}

// ---------- Data ----------
$me = $pdo->prepare('SELECT full_name, role FROM users WHERE email = ?');
$me->execute([$_SESSION['user']]);
$user = $me->fetch() ?: ['full_name' => $_SESSION['user'], 'role' => ''];

$initials = strtoupper(substr($user['full_name'], 0, 1));
if (strpos($user['full_name'], ' ') !== false) {
    $initials .= strtoupper(substr(strrchr($user['full_name'], ' '), 1, 1));
}

$eye = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M2 12s3.5-7 10-7 10 7 10 7-3.5 7-10 7S2 12 2 12z"/><circle cx="12" cy="12" r="3"/></svg>';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set Password – Class Scheduler</title>
    
<link rel="stylesheet" href="style/set-password.css">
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
        <h1>Set Password</h1>
        <p>Change your temporary password or your current password at any time.</p>
    </div>

    <div class="layout">
        <div class="card">
            <h2>Change your password</h2>
            <div class="sub">Use a strong password that only you know.</div>

            <?php if ($message): ?>
                <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off" id="pwForm">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

                <?php if ($mustChange): ?>
                    <div class="alert alert-info">
                        You are still using a temporary password, so you do not need to enter your current password.
                        Just enter a new one below.
                    </div>
                <?php else: ?>
                <div class="field">
                    <label for="current_password">Current password</label>
                    <div class="input-wrap">
                        <input type="password" id="current_password" name="current_password" required autocomplete="current-password">
                        <button type="button" class="toggle" data-target="current_password" aria-label="Show password"><?= $eye ?></button>
                    </div>
                </div>
                <?php endif; ?>

                <div class="field">
                    <label for="new_password">New password</label>
                    <div class="input-wrap">
                        <input type="password" id="new_password" name="new_password" required minlength="8" autocomplete="new-password">
                        <button type="button" class="toggle" data-target="new_password" aria-label="Show password"><?= $eye ?></button>
                    </div>
                    <div class="meter" id="meter"><span></span><span></span><span></span><span></span></div>
                    <div class="meter-text" id="meterText">Strength: —</div>
                </div>

                <div class="field">
                    <label for="confirm_password">Confirm new password</label>
                    <div class="input-wrap">
                        <input type="password" id="confirm_password" name="confirm_password" required autocomplete="new-password">
                        <button type="button" class="toggle" data-target="confirm_password" aria-label="Show password"><?= $eye ?></button>
                    </div>
                    <div class="match" id="matchText"></div>
                </div>

                <button type="submit" class="btn-primary">Update password</button>
            </form>
        </div>

        <div>
            <div class="card" style="margin-bottom:14px;">
                <div class="acct">
                    <div class="avatar"><?= htmlspecialchars($initials) ?></div>
                    <div>
                        <strong><?= htmlspecialchars($user['full_name'] ?: $_SESSION['user']) ?></strong>
                        <small><?= htmlspecialchars($_SESSION['user']) ?></small>
                    </div>
                </div>
                <div class="tips">
                    <h2>Password tips</h2>
                    <ul id="rules">
                        <li data-rule="len">At least 8 characters</li>
                        <li data-rule="letter">Contains at least one letter</li>
                        <li data-rule="num">Contains at least one number</li>
                        <li data-rule="mix">Better with an uppercase letter and a symbol</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="footer">
        <span>Never share your password with anyone.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script src="script/set-password.js" defer></script>

<script src="script/app.js" defer></script>
</body>
</html>