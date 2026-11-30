<?php
session_start();

$errors = [];
$success = false;
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid school email address.';
    }

    if (empty($errors)) {
        // TODO: look up the email in the database, create a token with an expiry,
        // and send the reset link by email. For example:
        // $stmt = $pdo->prepare('SELECT id FROM users WHERE email = ?');
        // $stmt->execute([$email]);
        // if ($user = $stmt->fetch()) { ...create token and send email... }

        // Always show the same message so people can't check which emails exist.
        $success = true;
        $email = '';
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
            background: url("forget.png") center / cover no-repeat fixed;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        /* Dark overlay over the background image */
        body::before {
            content: "";
            position: fixed; inset: 0;
            background: rgba(20, 10, 25, .45);
            z-index: 0;
        }

        .card {
            position: relative; z-index: 1;
            width: 100%; max-width: 330px;
            background: #fff;
            border-radius: 14px;
            padding: 26px 26px 22px;
            text-align: center;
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
            font-size: 10px; font-weight: 600; cursor: pointer;
            font-family: inherit;
        }
        .btn-reset:hover { background: #9d174d; }

        .back {
            display: inline-block; margin-top: 14px;
            font-size: 10px; color: #374151; text-decoration: none;
        }
        .back:hover { color: #111827; }
    </style>
</head>
<body>

<div class="card">
    <h1>Forgot Password?</h1>
    <p class="lead">Enter your registered school email address to receive a password reset link.</p>

    <?php if ($success): ?>
        <div class="alert alert-success">
            If that email is registered, a reset link has been sent to it.
        </div>
    <?php endif; ?>

    <?php if (!empty($errors)): ?>
        <div class="alert alert-error">Please check the email address below.</div>
    <?php endif; ?>

    <form method="post" action="forgot-password.php" novalidate>
        <div class="field">
            <label for="email">School email address</label>
            <input type="email" id="email" name="email"
                   placeholder="Enter your school email"
                   value="<?= htmlspecialchars($email) ?>">
            <?php if (isset($errors['email'])): ?>
                <div class="error"><?= htmlspecialchars($errors['email']) ?></div>
            <?php endif; ?>
        </div>

        <button type="submit" class="btn-reset">Send reset link</button>
    </form>

    <a href="index.php" class="back">← Back to sign in</a>
</div>

</body>
</html>