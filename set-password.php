<?php
session_start();
require 'db.php';

// Kailangang naka-login (Admin, Editor o Viewer — lahat pwede)
if (!isset($_SESSION['user'])) {
    header('Location: index.php');
    exit;
}

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$message = '';
$msgType = '';

// ---------- Kunin ang account ----------
$stmt = $pdo->prepare('SELECT * FROM users WHERE email = ?');
$stmt->execute([$_SESSION['user']]);
$row = $stmt->fetch();

// Kung naka-temporary password pa (must_change_password = 1), hindi na hihingin ang current password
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
        $message = 'Mali ang current password.';
        $msgType = 'error';
    } elseif (strlen($new) < 8) {
        $message = 'Ang bagong password ay dapat hindi bababa sa 8 characters.';
        $msgType = 'error';
    } elseif (!preg_match('/[A-Za-z]/', $new) || !preg_match('/\d/', $new)) {
        $message = 'Dapat may letra at numero ang bagong password.';
        $msgType = 'error';
    } elseif ($new !== $confirm) {
        $message = 'Hindi magkapareho ang bagong password at confirmation.';
        $msgType = 'error';
    } elseif (password_verify($new, $row['password'])) {
        $message = 'Dapat iba ang bagong password sa current password.';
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

        session_regenerate_id(true);
        $_SESSION['csrf'] = bin2hex(random_bytes(16));

        $message = 'Napalitan na ang password mo. Gamitin ito sa susunod na login.';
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
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Set Password – Class Scheduler</title>
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
            background: #f7f7f9; color: #111827;
            display: flex; min-height: 100vh;
        }

        .main { margin-left: 220px; flex: 1; padding: 22px 30px; min-width: 0; }

        .topbar {
            display: flex; justify-content: space-between; align-items: center;
            font-size: 11px; color: #6b7280; margin-bottom: 26px;
        }
        .topbar .crumb span { color: #111827; font-weight: 600; }
        .topbar .right { display: flex; align-items: center; gap: 14px; }
        .topbar .semester { color: #9d174d; }
        .topbar .mini-avatar {
            width: 26px; height: 26px; border-radius: 50%; background: #fce7f3; color: #9d174d;
            display: grid; place-items: center; font-size: 10px; font-weight: 700;
        }

        .eyebrow { font-size: 9px; letter-spacing: .12em; text-transform: uppercase; color: #9ca3af; margin-bottom: 6px; }
        .head h1 { font-size: 28px; font-weight: 700; margin-bottom: 4px; }
        .head p  { font-size: 12px; color: #6b7280; margin-bottom: 22px; }

        .layout { display: grid; grid-template-columns: minmax(0, 520px) minmax(0, 300px); gap: 18px; align-items: start; }

        .card { background: #fff; border: 1px solid #ececf1; border-radius: 12px; padding: 22px; }
        .card h2 { font-size: 14px; font-weight: 700; margin-bottom: 2px; }
        .card .sub { font-size: 11px; color: #9ca3af; margin-bottom: 18px; }

        .alert { border-radius: 8px; padding: 11px 14px; font-size: 12px; margin-bottom: 16px; }
        .alert-success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }
        .alert-error   { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
        .alert-info    { background: #fdf2f8; color: #9d174d; border: 1px solid #fbcfe8; }

        .field { margin-bottom: 16px; }
        .field label { display: block; font-size: 11px; font-weight: 600; color: #374151; margin-bottom: 6px; }
        .input-wrap { position: relative; }
        .input-wrap input {
            width: 100%; padding: 10px 40px 10px 12px; font-size: 13px; font-family: inherit;
            border: 1px solid #e5e7eb; border-radius: 8px; background: #fff; color: #111827;
            transition: border-color .15s, box-shadow .15s;
        }
        .input-wrap input:focus {
            outline: none; border-color: #db2777; box-shadow: 0 0 0 3px rgba(219, 39, 119, .12);
        }
        .toggle {
            position: absolute; right: 6px; top: 50%; transform: translateY(-50%);
            background: none; border: none; cursor: pointer; color: #9ca3af;
            padding: 6px; display: grid; place-items: center; border-radius: 6px;
        }
        .toggle:hover { color: #6b7280; background: #f5f5f9; }

        .meter { display: flex; gap: 4px; margin-top: 8px; }
        .meter span { flex: 1; height: 4px; border-radius: 99px; background: #f0f0f3; transition: background .2s; }
        .meter-text { font-size: 10px; color: #9ca3af; margin-top: 5px; }
        .match { font-size: 10px; margin-top: 5px; min-height: 13px; }
        .match.ok  { color: #059669; }
        .match.bad { color: #b91c1c; }

        .btn-primary {
            width: 100%; background: linear-gradient(90deg, #701A46 0%, #500724 100%); color: #fff;
            border: none; border-radius: 8px; padding: 11px 16px;
            font-size: 12px; font-weight: 600; cursor: pointer; font-family: inherit;
        }
        .btn-primary:hover { background: linear-gradient(90deg, #5e1639 0%, #430520 100%); }

        .tips ul { list-style: none; margin-top: 10px; }
        .tips li {
            font-size: 11px; color: #6b7280; padding: 7px 0 7px 22px; position: relative;
            border-bottom: 1px solid #f3f3f6;
        }
        .tips li:last-child { border-bottom: none; }
        .tips li::before {
            content: ''; position: absolute; left: 0; top: 10px; width: 12px; height: 12px;
            border-radius: 50%; border: 1.5px solid #d1d5db; background: #fff;
        }
        .tips li.met { color: #047857; }
        .tips li.met::before { background: #10b981; border-color: #10b981; }

        .acct { display: flex; align-items: center; gap: 10px; margin-bottom: 14px; padding-bottom: 14px; border-bottom: 1px solid #f3f3f6; }
        .acct .avatar {
            width: 34px; height: 34px; border-radius: 50%; background: #fce7f3; color: #9d174d;
            display: grid; place-items: center; font-size: 12px; font-weight: 700;
        }
        .acct strong { display: block; font-size: 12px; }
        .acct small { font-size: 10px; color: #9ca3af; }

        .footer { display: flex; justify-content: space-between; margin-top: 16px; font-size: 10px; color: #9ca3af; }

        @media (max-width: 1000px) { .layout { grid-template-columns: 1fr; } }
        @media (max-width: 900px)  { .main { margin-left: 0; padding: 16px; } }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Account / <span>Set Password</span></div>
        <div class="right">
            <span class="semester">● First Semester, AY 2025–2026</span>
            <span class="mini-avatar"><?= htmlspecialchars($initials) ?></span>
        </div>
    </div>

    <div class="head">
        <div class="eyebrow">Account security</div>
        <h1>Set Password</h1>
        <p>Palitan ang temporary password o ang kasalukuyan mong password anumang oras.</p>
    </div>

    <div class="layout">
        <div class="card">
            <h2>Change your password</h2>
            <div class="sub">Gumamit ng malakas na password na ikaw lang ang nakakaalam.</div>

            <?php if ($message): ?>
                <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>">
                    <?= htmlspecialchars($message) ?>
                </div>
            <?php endif; ?>

            <form method="post" autocomplete="off" id="pwForm">
                <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">

                <?php if ($mustChange): ?>
                    <div class="alert alert-info">
                        Temporary password pa ang gamit mo, kaya hindi mo na kailangang ilagay ang current password.
                        Maglagay lang ng bago sa baba.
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
                        <li data-rule="letter">May kahit isang letra</li>
                        <li data-rule="num">May kahit isang numero</li>
                        <li data-rule="mix">Mas mabuti kung may uppercase at symbol</li>
                    </ul>
                </div>
            </div>
        </div>
    </div>

    <div class="footer">
        <span>Huwag ibigay ang password mo kahit kanino.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script>
    // Show / hide password
    document.querySelectorAll('.toggle').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var input = document.getElementById(btn.dataset.target);
            input.type = input.type === 'password' ? 'text' : 'password';
        });
    });

    var np = document.getElementById('new_password');
    var cp = document.getElementById('confirm_password');
    var bars = document.querySelectorAll('#meter span');
    var meterText = document.getElementById('meterText');
    var matchText = document.getElementById('matchText');
    var colors = ['#ef4444', '#f97316', '#eab308', '#10b981'];
    var labels = ['Weak', 'Fair', 'Good', 'Strong'];

    function rules(v) {
        return {
            len: v.length >= 8,
            letter: /[A-Za-z]/.test(v),
            num: /\d/.test(v),
            mix: /[A-Z]/.test(v) && /[^A-Za-z0-9]/.test(v)
        };
    }

    function update() {
        var v = np.value, r = rules(v);

        document.querySelectorAll('#rules li').forEach(function (li) {
            li.classList.toggle('met', r[li.dataset.rule]);
        });

        var score = 0;
        if (r.len) score++;
        if (r.letter && r.num) score++;
        if (r.mix) score++;
        if (v.length >= 12) score++;
        if (!v) score = 0;

        bars.forEach(function (b, i) {
            b.style.background = i < score ? colors[score - 1] : '#f0f0f3';
        });
        meterText.textContent = 'Strength: ' + (score ? labels[score - 1] : '—');

        if (cp.value) {
            var ok = cp.value === v;
            matchText.textContent = ok ? 'Magkapareho ✓' : 'Hindi magkapareho';
            matchText.className = 'match ' + (ok ? 'ok' : 'bad');
        } else {
            matchText.textContent = '';
        }
    }

    np.addEventListener('input', update);
    cp.addEventListener('input', update);
</script>

</body>
</html>