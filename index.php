<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/audit.php';

$error = '';
$employeeId = '';
$returning = !empty($_SESSION['login_seen']);
$_SESSION['login_seen'] = true;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $employeeId = trim($_POST['employee_id'] ?? '');
    $password   = $_POST['password'] ?? '';

    if ($employeeId === '' || $password === '') {
        $error = 'Please enter your Employee ID and password.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE employee_id = ?');
        $stmt->execute([$employeeId]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user']       = $user['email'];
            $_SESSION['role']       = $user['role'];
            $_SESSION['employee_id'] = $user['employee_id'];
            audit_log($pdo, 'login', 'Signed in', $user['employee_id']);
            header('Location: ' . (!empty($user['must_change_password']) ? 'set-password.php' : 'dashboard.php'));
            exit;
        } else {
            audit_log($pdo, 'login_failed', 'Invalid Employee ID or password', $employeeId);
            $error = 'Invalid Employee ID or password.';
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
    <title>Sign In – Class Scheduler</title>
    
<link rel="stylesheet" href="style/login.css">
<link rel="stylesheet" href="style/responsive.css">

</head>
<body>

<!-- ============ LEFT: BRANDING ============ -->
<section class="hero">
    <div class="hero-brand">
        <img src="images/logo.png" alt="City College logo">
        <div>
           <h3> <div class="school">City College of San Jose Del Monte</div> </h3>
           <h3> <div class="app">Class Scheduler</div> </h3>
        </div>
    </div>

    <div class="hero-main">
        <h1>Assign rooms to classes and schedules with ease.</h1>
        <p>Check which classrooms and labs are free, then assign them to professors, classes and events.</p>
        <ul>
            <li>Live classroom availability</li>
            <li>Assign rooms in a few clicks</li>
            <li>Notify professors of their assigned rooms</li>
        </ul>
    </div>

    <div class="hero-footer">© 2026 City College of San Jose Del Monte</div>
    <div class="hero-footer">All Rights Reserved</div>
    <div class="hero-footer">BSEMC 3A SY.2026-2027</div>
</section>

<!-- ============ RIGHT: LOGIN FORM ============ -->
<section class="login">
    <!-- Decorative curves -->
    <svg class="deco" viewBox="0 0 260 600" preserveAspectRatio="none" aria-hidden="true">
        <path d="M120 0 C 260 150, 260 450, 40 600" fill="none" stroke="#c026d3" stroke-width="14"/>
        <path d="M200 0 C 330 200, 300 420, 110 600" fill="none" stroke="#ea580c" stroke-width="10"/>
    </svg>

    <div class="form-box">
        <h2><?= $returning ? 'Welcome back!' : 'Sign up now' ?></h2>
        <p class="lead"><?= $returning
            ? 'Sign in with the Employee ID and password issued by the administrator.'
            : 'Request access first. The administrator will issue your Employee ID and temporary password.' ?></p>

        <?php if ($error): ?>
            <div class="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" action="index.php">
            <div class="field">
                <div class="field-head"><label for="employee_id">Employee ID</label></div>
                <input type="text" id="employee_id" name="employee_id" placeholder="EMP-0001"
                       value="<?= htmlspecialchars($employeeId) ?>" autocomplete="username" required>
            </div>

            <div class="field">
                <div class="field-head">
                    <label for="password">Password</label>
                    <a href="forgetpassword.php">Forgot password?</a>
                </div>
                <div class="input-wrap">
                    <input type="password" id="password" name="password"
                           placeholder="Enter your password" autocomplete="current-password" required>
                    <span class="toggle-eye" data-toggle-password="password"></span>
                </div>
            </div>

            <label class="remember">
                <input type="checkbox" name="remember"> Remember me for 30 days
            </label>

            <button type="submit" class="btn-signin">Sign In</button>
        </form>

       <p class="request">
    Don't have an account? <a href="requestaccess.php">Request access</a>
</p>
    </div>
</section>


<script src="script/app.js" defer></script>
</body>
</html>