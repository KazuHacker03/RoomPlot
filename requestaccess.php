<?php
session_start();
require 'db.php';

$errors     = [];
$fullName   = '';
$email      = '';
$role       = '';
$department = '';
$submitted  = false;

$roles = ['Dean', 'Program Chair', 'Professor', 'Student'];
$departments = ['BSEMC', 'BSIT', 'BSCS', 'BSBA', 'BSED', 'BSEE', 'General Education'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fullName   = trim($_POST['full_name'] ?? '');
    $email      = trim($_POST['email'] ?? '');
    $role       = $_POST['role'] ?? '';
    $department = $_POST['department'] ?? '';

    if ($fullName === '') {
        $errors['full_name'] = 'Please enter your full name.';
    }
    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid email address.';
    }
    if (!in_array($role, $roles, true)) {
        $errors['role'] = 'Please select your role.';
    }
    if (!in_array($department, $departments, true)) {
        $errors['department'] = 'Please select your department or program.';
    }

    if (empty($errors)) {
        try {
            $check = $pdo->prepare("SELECT id FROM access_requests WHERE email = ? AND status = 'pending'");
            $check->execute([$email]);

            $acc = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $acc->execute([$email]);

            if ($check->fetch()) {
                $errors['email'] = 'May pending request na para sa email na ito.';
            } elseif ($acc->fetch()) {
                $errors['email'] = 'May account na ang email na ito. Mag-sign in na lang.';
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
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Request Access – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f8f9fb;
            color: #111827;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 32px 16px 20px;
        }

        .card {
            width: 100%; max-width: 330px;
            background: #fff;
            border: 1px solid #e5e7eb;
            border-radius: 14px;
            padding: 28px 26px 24px;
            box-shadow: 0 1px 2px rgba(0, 0, 0, .04);
        }

        .brand {
            display: flex; align-items: center; justify-content: center;
            gap: 10px; margin-bottom: 26px;
        }
        .brand img { width: 44px; height: 44px; object-fit: contain; }
        .brand-divider { width: 1px; height: 30px; background: #d1d5db; }
        .brand-name { font-weight: 700; font-size: 13px; color: #111827; }
        .brand-sub  { font-size: 10px; color: #4b5563; margin-top: 1px; }

        .card h1 { font-size: 17px; font-weight: 700; text-align: center; margin-bottom: 6px; }
        .card .lead {
            font-size: 10px; color: #6b7280; text-align: center;
            line-height: 1.5; margin-bottom: 20px; padding: 0 10px;
        }

        .alert {
            border-radius: 8px; padding: 9px 11px;
            font-size: 11px; margin-bottom: 14px;
        }
        .alert-error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }

        .field { margin-bottom: 13px; }
        .field label {
            display: block; font-size: 11px; font-weight: 600;
            color: #111827; margin-bottom: 5px;
        }
        .field input,
        .field select {
            width: 100%; padding: 8px 11px;
            border: 1px solid #d1d5db; border-radius: 7px;
            font-size: 11px; font-family: inherit; color: #111827;
            background: #fff; outline: none;
        }
        .field input::placeholder { color: #9ca3af; }
        .field select { appearance: none; cursor: pointer; color: #6b7280; }
        .field select:valid { color: #111827; }
        .field input:focus,
        .field select:focus {
            border-color: #db2777;
            box-shadow: 0 0 0 3px rgba(219, 39, 119, .12);
        }
        .field .error { color: #b91c1c; font-size: 10px; margin-top: 3px; }

        .select-wrap { position: relative; }
        .select-wrap::after {
            content: ""; position: absolute; right: 13px; top: 50%;
            width: 5px; height: 5px;
            border-right: 1.5px solid #6b7280;
            border-bottom: 1.5px solid #6b7280;
            transform: translateY(-75%) rotate(45deg);
            pointer-events: none;
        }

        .note {
            display: flex; gap: 8px; align-items: center;
            background: #fdf2f8; border-radius: 7px;
            padding: 9px 11px; font-size: 10px; color: #6b7280;
            line-height: 1.45; margin: 4px 0 16px;
        }
        .note svg { width: 13px; height: 13px; flex-shrink: 0; color: #db2777; }

        .btn-submit {
            width: 100%; padding: 10px;
            background: #db2777; color: #fff;
            border: none; border-radius: 7px;
            font-size: 11px; font-weight: 600; cursor: pointer;
            font-family: inherit;
        }
        .btn-submit:hover { background: #be185d; }

        .back {
            display: flex; align-items: center; justify-content: center; gap: 6px;
            margin-top: 14px;
            font-size: 11px; color: #374151; text-decoration: none;
        }
        .back:hover { color: #111827; }
        .back svg { width: 12px; height: 12px; }

        .footer { margin-top: 18px; font-size: 10px; color: #6b7280; text-align: center; }

        /* ---------- Success state ---------- */
        .ok-wrap { text-align: center; padding: 8px 0 4px; }
        .ok-icon {
            width: 56px; height: 56px; border-radius: 50%;
            background: #ecfdf5; color: #059669;
            display: grid; place-items: center;
            margin: 0 auto 14px; font-size: 26px; font-weight: 700;
        }
        .ok-wrap h2 { font-size: 17px; margin-bottom: 8px; }
        .ok-wrap p { font-size: 10px; color: #6b7280; line-height: 1.5; margin-bottom: 16px; }
        .pending-box {
            background: #fdf2f8; border-radius: 7px;
            padding: 9px 11px; text-align: left;
            font-size: 10px; color: #6b7280; margin-bottom: 16px;
        }
        .pending-box strong { display: block; color: #111827; font-size: 11px; margin-bottom: 2px; }
        .btn-link {
            display: block; text-align: center;
            background: #db2777; color: #fff;
            border-radius: 7px; padding: 10px;
            font-size: 11px; font-weight: 600; text-decoration: none;
        }
        .btn-link:hover { background: #be185d; }

        @media (max-width: 480px) {
            .card { padding: 22px 18px; }
        }
    </style>
</head>
<body>

<div class="card">
<?php if ($submitted): ?>
    <div class="ok-wrap">
        <div class="ok-icon">✓</div>
        <h2>Request submitted!</h2>
        <p>Your access request has been successfully submitted. You will be notified via email once your request has been reviewed.</p>
        <div class="pending-box">
            <strong>Pending approval</strong>
            Your request is awaiting administrator review.
        </div>
        <a href="index.php" class="btn-link">Back to sign in</a>
    </div>

<?php else: ?>
    <div class="brand">
        <img src="logo.png" alt="CCSJDM logo">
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
                   placeholder="Enter your email"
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

        <div class="field">
            <label for="department">Department / Program</label>
            <div class="select-wrap">
                <select id="department" name="department">
                    <option value="">Select your department or program</option>
                    <?php foreach ($departments as $d): ?>
                        <option value="<?= htmlspecialchars($d) ?>" <?= $department === $d ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php if (isset($errors['department'])): ?>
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

</body>
</html>