<?php
session_start();
require __DIR__ . '/database/db.php';

$errors    = [];
$email     = '';
$submitted = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = trim($_POST['email'] ?? '');

    if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors['email'] = 'Please enter a valid school email address.';
    } else {
        try {
            // Only create a request if the email really has an account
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

            // Same message even if the email does not exist, so nobody can tell which accounts exist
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
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password – Class Scheduler</title>
    
<link rel="stylesheet" href="style/forgot-password.css">
<link rel="stylesheet" href="style/responsive.css">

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

<script src="script/app.js" defer></script>
</body>
</html>