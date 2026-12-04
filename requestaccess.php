<?php
session_start();
require __DIR__ . '/database/db.php';

$errors     = [];
$fullName   = '';
$email      = '';
$role       = '';
$department = '';
$submitted  = false;

$roles = ['Dean', 'Program Chair', 'Professor'];
$schools = $pdo->query('SELECT code, name FROM schools ORDER BY code')->fetchAll();
$schoolCodes = array_column($schools, 'code');
$programs = $pdo->query('SELECT code, name FROM programs ORDER BY code')->fetchAll();
$programCodes = array_column($programs, 'code');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName   = trim($_POST['full_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $role       = $_POST['role'] ?? '';

    if ($fullName === '') {
        $errors['full_name'] = 'Please enter your full name.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    } elseif (!preg_match('/@ccsjdm\.edu\.ph$/i', $email)) {
        $errors['email'] = 'Use your @ccsjdm.edu.ph school email address.';
    }
    if (!in_array($role, $roles, true)) {
        $errors['role'] = 'Please select your role.';
    } elseif ($role === 'Dean') {
        $department = trim($_POST['school'] ?? '');
        if (!in_array($department, $schoolCodes, true)) {
            $errors['department'] = 'Please select your school.';
        }
    } else {
        $department = trim($_POST['program'] ?? '');
        if (!in_array($department, $programCodes, true)) {
            $errors['department'] = 'Please select your program.';
        }
    }

    if (empty($errors)) {
        try {
            $check = $pdo->prepare("SELECT id FROM access_requests WHERE email = ? AND status = 'pending'");
            $check->execute([$email]);

            $acc = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $acc->execute([$email]);

            if ($check->fetch()) {
                $errors['email'] = 'A pending request already exists for this email.';
            } elseif ($acc->fetch()) {
                $errors['email'] = 'An account already exists for this email. Please sign in.';
            } else {
                $stmt = $pdo->prepare(
                    "INSERT INTO access_requests (full_name, email, role, department, status)
                     VALUES (?, ?, ?, ?, 'pending')"
                );
                $stmt->execute([$fullName, $email, $role, $department]);

                $submitted  = true;
                $fullName = $email = $role = $department = '';
            }
        } catch (PDOException $e) {
            $errors['general'] = 'Database error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Access – Class Scheduler</title>
    
<link rel="stylesheet" href="style/request-access.css">
<link rel="stylesheet" href="style/responsive.css">

</head>
<body>

<div class="card">
<?php if ($submitted): ?>
    <div class="ok-wrap">
        <div class="ok-icon">✓</div>
        <h2>Request submitted!</h2>
        <p>Your access request has been submitted. After approval, the administrator will give you an Employee ID and a temporary password.</p>
        <div class="pending-box">
            <strong>Pending approval</strong>
            Your request is awaiting administrator review. No email is sent automatically.
        </div>
        <a href="index.php" class="btn-link">Back to sign in</a>
    </div>

<?php else: ?>
    <div class="brand">
        <img src="images/logo.png" alt="CCSJDM logo">
        <div class="brand-divider"></div>
        <div>
            <div class="brand-name">Class Scheduler</div>
            <div class="brand-sub">CCSJDM Academic Management System</div>
        </div>
    </div>

    <h1>Request access</h1>
    <p class="lead">Submit your information to request access to the Class Scheduler system.</p>

    <?php if (isset($errors['general'])): ?>
        <div class="alert alert-error"><?= htmlspecialchars($errors['general']) ?></div>
    <?php elseif (!empty($errors)): ?>
        <div class="alert alert-error">Please fix the highlighted fields below.</div>
    <?php endif; ?>

    <form method="post" novalidate>
        <div class="field">
            <label for="full_name">Full name</label>
            <input type="text" id="full_name" name="full_name"
                   placeholder="Enter your full name"
                   value="<?= htmlspecialchars($fullName) ?>">
            <?php if (isset($errors['full_name'])): ?>
                <div class="error"><?= htmlspecialchars($errors['full_name']) ?></div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="email">Email address</label>
            <input type="email" id="email" name="email"
                   placeholder="you@ccsjdm.edu.ph"
                   value="<?= htmlspecialchars($email) ?>">
            <?php if (isset($errors['email'])): ?>
                <div class="error"><?= htmlspecialchars($errors['email']) ?></div>
            <?php endif; ?>
        </div>

        <div class="field">
            <label for="role">Role</label>
            <div class="select-wrap">
                <select id="role" name="role">
                    <option value="">Select your role</option>
                    <?php foreach ($roles as $r): ?>
                        <option value="<?= htmlspecialchars($r) ?>" <?= $role === $r ? 'selected' : '' ?>>
                            <?= htmlspecialchars($r) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (isset($errors['role'])): ?>
                <div class="error"><?= htmlspecialchars($errors['role']) ?></div>
            <?php endif; ?>
        </div>

        <div class="field" data-role-panel="school" <?= $role === 'Dean' ? '' : 'hidden' ?>>
            <label for="school">School</label>
            <div class="select-wrap">
                <select id="school" name="school" <?= $role === 'Dean' ? '' : 'disabled' ?>>
                    <option value="">Select your school</option>
                    <?php foreach ($schools as $sc): ?>
                        <option value="<?= htmlspecialchars($sc['code']) ?>" <?= $department === $sc['code'] && $role === 'Dean' ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sc['code'] . ' — ' . $sc['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (isset($errors['department']) && $role === 'Dean'): ?>
                <div class="error"><?= htmlspecialchars($errors['department']) ?></div>
            <?php endif; ?>
        </div>

        <div class="field" data-role-panel="program" <?= $role !== '' && $role !== 'Dean' ? '' : 'hidden' ?>>
            <label for="program">Program</label>
            <div class="select-wrap">
                <select id="program" name="program" <?= $role === 'Dean' ? 'disabled' : '' ?>>
                    <option value="">Select your program</option>
                    <?php foreach ($programs as $pr): ?>
                        <option value="<?= htmlspecialchars($pr['code']) ?>" <?= $department === $pr['code'] && $role !== 'Dean' ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pr['code'] . ' — ' . $pr['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (isset($errors['department']) && $role !== 'Dean'): ?>
                <div class="error"><?= htmlspecialchars($errors['department']) ?></div>
            <?php endif; ?>
        </div>

        <div class="note">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <circle cx="12" cy="12" r="10"/>
                <line x1="12" y1="16" x2="12" y2="12"/>
                <line x1="12" y1="8" x2="12.01" y2="8"/>
            </svg>
            <div>Your request will be reviewed by the system administrator before access is granted.</div>
        </div>

        <button type="submit" class="btn-submit">Submit request</button>
    </form>

    <a href="index.php" class="back">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <line x1="19" y1="12" x2="5" y2="12"/>
            <polyline points="12 19 5 12 12 5"/>
        </svg>
        Back to sign in
    </a>
<?php endif; ?>
</div>

<p class="footer">© 2026 City College of San Jose Del Monte</p>

<script src="script/app.js" defer></script>
</body>
</html>
