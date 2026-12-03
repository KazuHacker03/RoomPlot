<?php
session_start();
require 'db.php';

$error = '';
$email = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if ($email === '' || $password === '') {
        $error = 'Please enter your email and password.';
    } else {
        $stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            session_regenerate_id(true);
            $_SESSION['user'] = $user['email'];
            $_SESSION['role'] = $user['role'];
            header('Location: dashboard.php');
            exit;
        } else {
            $error = 'Invalid email or password.';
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
    <title>Sign In – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            min-height: 100vh;
            display: flex;
            background: #ffffffb3;
            color: #1f2937;
            overflow-x: hidden;
        }

        /* ---------- Left panel ---------- */
        .hero {
            flex: 1;
            position: relative;
            color: #fff;
            padding: 40px 56px;
            display: flex;
            flex-direction: column;
            background:
                linear-gradient(160deg, rgba(81, 17, 73, 0.85), rgba(48, 9, 57, 0.93)),
                url("background.png") center / cover no-repeat;
        }
        .hero-brand { display: flex; align-items: center; gap: 12px; }
        .hero-brand img { width: 90px; height: 90px; object-fit: contain; }
        .hero-brand .school { font-weight: 700; font-size: 15px; }
        .hero-brand .app    { font-size: 12px; opacity: .8; }

        .hero-main { margin-top: auto; margin-bottom: auto; }
        .hero-main h1 {
            font-size: 38px;
            line-height: 1.2;
            font-weight: 700;
            margin-bottom: 18px;
        }
        .hero-main > p { font-size: 15px; opacity: .9; margin-bottom: 22px; }
        .hero-main ul { list-style: none; font-size: 14px; }
        .hero-main li {
            display: flex; align-items: center; gap: 10px;
            margin-bottom: 10px; opacity: .92;
        }
        .hero-main li::before {
            content: ""; width: 6px; height: 6px;
            border-radius: 50%; background: #f0abfc;
        }

        .hero-footer { font-size: 11px; opacity: .7; }

        /* ---------- Right panel ---------- */
        .login {
            flex: 1;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #fff;
            padding: 40px 24px;
            overflow: hidden;
        }
        .deco {
            position: absolute; right: -40px; top: 0;
            width: 260px; height: 100%;
            pointer-events: none;
        }

        .form-box { width: 100%; max-width: 340px; position: relative; z-index: 1; }
        .form-box h2 { font-size: 26px; font-weight: 700; margin-bottom: 4px; }
        .form-box .lead { font-size: 12px; color: #6b7280; margin-bottom: 26px; }

        .alert {
            background: #fef2f2; color: #b91c1c;
            border: 1px solid #fecaca; border-radius: 8px;
            padding: 10px 12px; font-size: 12px; margin-bottom: 16px;
        }

        .field { margin-bottom: 16px; }
        .field-head {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 12px; font-weight: 600; margin-bottom: 6px;
        }
        .field-head a { color: #be185d; font-weight: 500; text-decoration: none; font-size: 12px; }
        .input-wrap { position: relative; }
        .field input {
            width: 100%; padding: 11px 12px;
            border: 1px solid #d1d5db; border-radius: 8px;
            font-size: 13px; font-family: inherit; outline: none;
        }
        .field input:focus { border-color: #be185d; box-shadow: 0 0 0 3px rgba(190, 24, 93, .12); }
        .toggle-eye {
            position: absolute; right: 12px; top: 50%; transform: translateY(-50%);
            color: #9ca3af; font-size: 14px; cursor: pointer; user-select: none;
        }

        .remember {
            display: flex; align-items: center; gap: 8px;
            font-size: 12px; color: #4b5563; margin: 6px 0 18px;
        }
        .remember input { accent-color: #be185d; }

        .btn-signin {
            width: 100%; padding: 12px;
            background: #be185d; color: #fff;
            border: none; border-radius: 8px;
            font-size: 13px; font-weight: 600; cursor: pointer;
        }
        .btn-signin:hover { background: #9d174d; }

        .divider {
            text-align: center; font-size: 11px; color: #9ca3af;
            margin: 16px 0; position: relative;
        }
        .divider::before, .divider::after {
            content: ""; position: absolute; top: 50%;
            width: 42%; height: 1px; background: #e5e7eb;
        }
        .divider::before { left: 0; }
        .divider::after  { right: 0; }

        .btn-school {
            width: 100%; padding: 11px;
            background: #fff; color: #1f2937;
            border: 1px solid #d1d5db; border-radius: 8px;
            font-size: 13px; font-weight: 600; cursor: pointer;
        }
        .btn-school:hover { background: #f9fafb; }

        .request {
            text-align: center; font-size: 11px;
            color: #6b7280; margin-top: 18px;
        }
        .request a { color: #be185d; font-weight: 600; text-decoration: none; }

        @media (max-width: 800px) {
            body { flex-direction: column; }
            .hero { padding: 28px 24px; min-height: 380px; }
            .hero-main h1 { font-size: 28px; }
            .deco { display: none; }
        }
    </style>
</head>
<body>

<!-- ============ LEFT: BRANDING ============ -->
<section class="hero">
    <div class="hero-brand">
        <img src="logo.png" alt="City College logo">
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
    <div class="hero-footer">© All Reserve From BSEMC 3-A</div>
</section>

<!-- ============ RIGHT: LOGIN FORM ============ -->
<section class="login">
    <!-- Decorative curves -->
    <svg class="deco" viewBox="0 0 260 600" preserveAspectRatio="none" aria-hidden="true">
        <path d="M120 0 C 260 150, 260 450, 40 600" fill="none" stroke="#c026d3" stroke-width="14"/>
        <path d="M200 0 C 330 200, 300 420, 110 600" fill="none" stroke="#ea580c" stroke-width="10"/>
    </svg>

    <div class="form-box">
        <h2>Welcome back!</h2>
        <p class="lead">Sign in to view room availability and assign rooms.</p>

        <?php if ($error): ?>
            <div class="alert"><?= htmlspecialchars($error) ?></div>
        <?php endif; ?>

        <form method="post" action="index.php">
            <div class="field">
                <div class="field-head"><label for="email">Email</label></div>
                <input type="email" id="email" name="email" placeholder="Example"
                       value="<?= htmlspecialchars($email) ?>" required>
            </div>

            <div class="field">
                <div class="field-head">
                    <label for="password">Password</label>
                </div>
                <div class="input-wrap">
                    <input type="password" id="password" name="password"
                           placeholder="Enter your password" required>
                    <span class="toggle-eye" onclick="togglePassword()"></span>
                </div>
              <h5>  <br> <a href="forgetpassword.php">Forgot password?</a> </br> </h5>
            </div>

            <label class="remember">
                <input type="checkbox" name="remember"> Remember me for 30 days
            </label>

            <button type="submit" class="btn-signin">Sign In</button>
        </form>

        <div class="divider">or</div>

        <button type="button" class="btn-school">Continue with School Account</button>

       <p class="request">
    Don't have an account? <a href="requestaccess.php">Request access</a>
</p>
    </div>
</section>

<script>
    function togglePassword() {
        const input = document.getElementById('password');
        input.type = input.type === 'password' ? 'text' : 'password';
    }
</script>

</body>
</html>