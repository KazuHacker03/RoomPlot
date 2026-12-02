<?php
session_start();
require 'db.php';

$errors    = [];
$email     = '';
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid school email address.';
    } else {
        try {
            // Gagawa lang ng request kung may account talaga ang email
            $acc = $pdo->prepare('SELECT id FROM users WHERE email = ?');
            $acc->execute([$email]);

            if ($acc->fetch()) {
                $chk = $pdo->prepare("SELECT id FROM password_reset_requests WHERE email = ? AND status = 'pending'");
                $chk->execute([$email]);

                if (!$chk->fetch()) {
                    $ins = $pdo->prepare("INSERT INTO password_reset_requests (email, status) VALUES (?, 'pending')");
                    $ins->execute([$email]);
                }
            }

            // Parehong mensahe kahit wala ang email, para hindi malaman ng iba kung sino ang may account
            $submitted = true;
            $email = '';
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
    <title>Forgot Password – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            color: #111827;
            background: url("signin-bg.png") center / cover no-repeat fixed;
            display: flex; align-items: center; justify-content: center;
            padding: 16px;
        }
        body::before {
            content: ""; position: fixed; inset: 0;
            background: rgba(20, 10, 25, .45); z-index: 0;
        }

        .card {
            position: relative; z-index: 1;
            width: 100%; max-width: 330px;
            background: #fff; border-radius: 14px;
            padding: 26px 26px 22px; text-align: center;
            box-shadow: 0 16px 40px rgba(0, 0, 0, .25);
        }
        .card h1 { font-size: 18px; font-weight: 700; margin-bottom: 6px; }
        .card .lead {
            font-size: 10px; color: #6b7280; line-height: 1.5;
            margin-bottom: 18px; padding: 0 8px;
        }

        .alert {
            border-radius: 7px; padding: 8px 10px;
            font-size: 10px; margin-bottom: 12px; text-align: left;
        }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }

        .field { text-align: left; margin-bottom: 16px; }
        .field label {
            display: block; font-size: 10px; font-weight: 600;
            color: #111827; margin-bottom: 5px;
        }
        .field input {
            width: 100%; padding: 8px 10px;
            border: 1px solid #d1d5db; border-radius: 7px;
            font-size: 10px; font-family: inherit; color: #111827; outline: none;
        }
        .field input::placeholder { color: #9ca3af; }
        .field input:focus {
            border-color: #be185d;
            box-shadow: 0 0 0 3px rgba(190, 24, 93, .12);
        }
        .field .error { color: #b91c1c; font-size: 10px; margin-top: 3px; }

        .btn-reset {
            width: 100%; padding: 9px;
            background: #be185d; color: #fff;
            border: none; border-radius: 7px;
            font-size: 10px; font-weight: 600; cursor: pointer; font-family: inherit;
        }
        .btn-reset:hover { background: #9d174d; }

        .ok-icon {
            width: 48px; height: 48px; border-radius: 50%;
            background: #ecfdf5; color: #059669;
            display: grid; place-items: center; margin: 0 auto 12px;
            font-size: 22px; font-weight: 700;
        }
        .pending-box {
            background: #fdf2f8; border-radius: 7px;
            padding: 9px 11px; text-align: left;
            font-size: 10px; color: #6b7280; margin: 12px 0 16px;
        }
        .pending-box strong { display: block; color: #111827; font-size: 11px; margin-bottom: 2px; }

        .back {
            display: inline-block; margin-top: 14px;
            font-size: 10px; color: #374151; text-decoration: none;
        }
        .back:hover { color: #111827; }
    </style>
</head>
<body>

<div class="card">
<?php if ($submitted): ?>
    <div class="ok-icon">✓</div>
    <h1>Request sent!</h1>
    <p class="lead">If the email is registered, your password reset request has been sent to the system administrator.</p>
    <div class="pending-box">
        <strong>Pending approval</strong>
        The administrator will give you a temporary password.
    </div>
    <a href="index.php" class="back">← Back to sign in</a>

<?php else: ?>
    <h1>Forgot Password?</h1>
    <p class="lead">Enter your registered school email address to request a password reset.</p>

    <?php if (isset($errors['general'])): ?>
        <div class="alert alert-error"><?= htmlspecialchars($errors['general']) ?></div>
    <?php endif; ?>

    <form method="post" novalidate>
        <div class="field">
            <label for="email">School email address</label>
            <input type="email" id="email" name="email"
                   placeholder="Enter your school email"
                   value="<?= htmlspecialchars($email) ?>">
            <?php if (isset($errors['email'])): ?>
                <div class="error"><?= htmlspecialchars($errors['email']) ?></div>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn-reset">Send reset request</button>
    </form>

    <a href="index.php" class="back">← Back to sign in</a>
<?php endif; ?>
</div>

</body>
</html>