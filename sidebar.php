<?php
// Shared sidebar. Nakabatay sa role at access level ng naka-login.
// Kailangan: $pdo at $_SESSION['user'] na naka-set na.

$sbStmt = $pdo->prepare('SELECT full_name, role, email, access_level FROM users WHERE email = ?');
$sbStmt->execute([$_SESSION['user']]);
$sbMe = $sbStmt->fetch() ?: [
    'full_name' => '', 'role' => '', 'email' => $_SESSION['user'], 'access_level' => 'viewer'
];

$sbIsAdmin  = ($sbMe['role'] ?? '') === 'Administrator';
$sbIsEditor = $sbIsAdmin || in_array($sbMe['access_level'] ?? '', ['admin', 'editor'], true);

$sbName = $sbMe['full_name'] ?: $sbMe['email'];
$sbInitials = strtoupper(substr($sbName, 0, 1));
if (!empty($sbMe['full_name']) && strpos($sbMe['full_name'], ' ') !== false) {
    $sbInitials .= strtoupper(substr(strrchr($sbMe['full_name'], ' '), 1, 1));
}

$sbCurrent = basename($_SERVER['PHP_SELF']);

// ---------- Icons (line style, 24x24, sumusunod sa kulay ng text) ----------
function sbIcon(string $name): string
{
    static $icons = [
        'dashboard' => '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>',
        'door'      => '<path d="M6 21V4a1 1 0 0 1 1-1h10a1 1 0 0 1 1 1v17"/><path d="M3 21h18"/><circle cx="14.5" cy="12" r=".6" fill="currentColor"/>',
        'plus'      => '<path d="M12 5v14M5 12h14"/>',
        'calendar'  => '<rect x="3" y="5" width="18" height="16" rx="2"/><path d="M16 3v4M8 3v4M3 11h18"/>',
        'report'    => '<path d="M6 3h8l4 4v14H6z"/><path d="M14 3v4h4"/><path d="M9 13h6M9 17h6"/>',
        'cap'       => '<path d="M22 10 12 5 2 10l10 5 10-5z"/><path d="M6 12v5c3 2.2 9 2.2 12 0v-5"/>',
        'users'     => '<circle cx="9" cy="8" r="3.5"/><path d="M2.5 20c0-3.5 3-6 6.5-6s6.5 2.5 6.5 6"/><path d="M16 4.6a3.5 3.5 0 0 1 0 6.8M18.5 14.3c1.8.8 3 2.6 3 5.2"/>',
        'shield'    => '<path d="M12 3l8 3v6c0 5-3.5 8-8 9-4.5-1-8-4-8-9V6z"/><path d="M9 12l2 2 4-4"/>',
        'forgot'    => '<circle cx="12" cy="12" r="9"/><path d="M9.5 9.5a2.5 2.5 0 1 1 3.5 2.3c-.7.4-1 .9-1 1.7"/><circle cx="12" cy="17" r=".7" fill="currentColor"/>',
        'building'  => '<rect x="5" y="3" width="14" height="18" rx="1.5"/><path d="M9 7h2M13 7h2M9 11h2M13 11h2M10 21v-4h4v4"/>',
        'reset'     => '<path d="M3 12a9 9 0 1 0 3-6.7"/><polyline points="3 3 3 9 9 9"/>',
        'check'     => '<circle cx="12" cy="12" r="9"/><path d="M8 12l3 3 5-6"/>',
        'lock'      => '<rect x="4" y="11" width="16" height="10" rx="2"/><path d="M8 11V7a4 4 0 0 1 8 0v4"/><circle cx="12" cy="16" r="1" fill="currentColor"/>',
    ];
    $p = $icons[$name] ?? '';
    return '<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' . $p . '</svg>';
}

// ---------- Workspace ----------
// 'editor' => true ibig sabihin Editor at Admin lang ang makakakita
$sbWorkspaceAll = [
    ['href' => 'dashboard.php',         'label' => 'Dashboard',         'icon' => 'dashboard'],
    ['href' => 'room-availability.php', 'label' => 'Room Availability', 'icon' => 'door'],
    ['href' => 'room-plotting.php',     'label' => 'Room Plotting',     'icon' => 'plus', 'editor' => true],
    ['href' => 'schedule-calendar.php', 'label' => 'Schedule Calendar', 'icon' => 'calendar'],
    ['href' => 'schedule-reports.php',  'label' => 'Schedule Reports',  'icon' => 'report', 'editor' => true],
];

$sbWorkspace = array_values(array_filter($sbWorkspaceAll, function ($item) use ($sbIsEditor) {
    return empty($item['editor']) || $sbIsEditor;
}));

// ---------- Management (Admin lang) ----------
$sbManage = [];
if ($sbIsAdmin) {
    $pendingAccess = (int)$pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'pending'")->fetchColumn();
    $pendingReset  = (int)$pdo->query("SELECT COUNT(*) FROM password_reset_requests WHERE status = 'pending'")->fetchColumn();

    $sbManage = [
        ['href' => 'programs-sections.php',   'label' => 'Programs & Sections',   'icon' => 'cap'],
        ['href' => 'professors-subjects.php', 'label' => 'Professors & Subjects', 'icon' => 'users'],
        ['href' => 'room-management.php',     'label' => 'Room Management',       'icon' => 'building'],
        ['href' => 'approval.php',            'label' => 'Access Requests',       'icon' => 'shield', 'badge' => $pendingAccess],
        ['href' => 'passwordresets.php',      'label' => 'Forgot Password',       'icon' => 'forgot', 'badge' => $pendingReset],
        ['href' => 'reset-password.php',      'label' => 'Reset Password',        'icon' => 'reset'],
        ['href' => 'schedule-approvals.php',  'label' => 'Schedule Approvals',    'icon' => 'check'],
    ];
}

// ---------- Account (lahat ng naka-login) ----------
$sbAccount = [
    ['href' => 'set-password.php', 'label' => 'Set Password', 'icon' => 'lock'],
];
?>
<style>
    .sidebar {
        width: 220px; background: #fff; border-right: 1px solid #ececf1;
        padding: 18px 14px; position: fixed; top: 0; bottom: 0; left: 0;
        display: flex; flex-direction: column; overflow-y: auto; z-index: 10;
    }
    .sb-brand { display: flex; align-items: center; gap: 10px; padding: 0 4px; margin-bottom: 18px; }
    .sb-brand img { width: 38px; height: 38px; object-fit: contain; }
    .sb-brand-name { font-weight: 700; font-size: 13px; }
    .sb-brand-sub  { font-size: 9px; color: #9ca3af; letter-spacing: .04em; }
    .sb-campus {
        border: 1px solid #ececf1; border-radius: 10px; padding: 9px 12px;
        margin-bottom: 18px; font-size: 11px; font-weight: 600;
    }
    .sb-campus small { display: block; font-size: 9px; font-weight: 400; color: #9ca3af; margin-top: 2px; }
    .sb-label {
        font-size: 9px; text-transform: uppercase; letter-spacing: .1em;
        color: #9ca3af; margin: 14px 8px 6px;
    }
    .sb-nav a {
        position: relative;
        display: flex; align-items: center; gap: 11px;
        padding: 9px 10px; border-radius: 8px; margin-bottom: 2px;
        color: #6b7391; text-decoration: none; font-size: 12px;
        transition: background .15s, color .15s;
    }
    .sb-nav a:hover { background: #f5f5f9; color: #374151; }
    .sb-nav a.active { background: #fdeaf2; color: #db2777; font-weight: 600; }
    .sb-nav a.active::before {
        content: ''; position: absolute; left: -14px; top: 6px; bottom: 6px;
        width: 3px; border-radius: 0 3px 3px 0; background: #db2777;
    }
    .sb-ico { width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .sb-ico svg { display: block; }
    .sb-badge {
        margin-left: auto; background: #fdecd2; color: #b45309;
        font-size: 9px; font-weight: 700; padding: 2px 7px; border-radius: 6px;
    }
    .sb-help {
        margin-top: auto; border: 1px solid #ececf1; border-radius: 10px;
        padding: 12px; font-size: 10px; color: #6b7280;
    }
    .sb-help strong { display: block; color: #111827; font-size: 11px; margin-bottom: 3px; }
    .sb-user {
        margin-top: 14px; padding-top: 12px; border-top: 1px solid #ececf1;
        display: flex; align-items: center; gap: 9px;
    }
    .sb-avatar {
        width: 30px; height: 30px; border-radius: 50%; background: #fce7f3; color: #9d174d;
        display: grid; place-items: center; font-size: 11px; font-weight: 700; flex-shrink: 0;
    }
    .sb-user-name { font-size: 11px; font-weight: 600; }
    .sb-user-role { font-size: 9px; color: #9ca3af; }
    .sb-logout { margin-left: auto; font-size: 10px; color: #6b7280; text-decoration: none; }
    @media (max-width: 900px) { .sidebar { display: none; } }
</style>

<aside class="sidebar">
    <div class="sb-brand">
        <img src="logo.png" alt="CCSJDM logo">
        <div>
            <div class="sb-brand-name">Class Scheduler</div>
            <div class="sb-brand-sub">CCSJDM</div>
        </div>
    </div>

    <div class="sb-campus">
        Main Campus
        <small>Academic Year 2025–2026</small>
    </div>

    <div class="sb-label">Workspace</div>
    <nav class="sb-nav">
        <?php foreach ($sbWorkspace as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $sbCurrent === $item['href'] ? 'active' : '' ?>">
                <span class="sb-ico"><?= sbIcon($item['icon']) ?></span>
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (!empty($sbManage)): ?>
        <div class="sb-label">Management</div>
        <nav class="sb-nav">
            <?php foreach ($sbManage as $item): ?>
                <a href="<?= $item['href'] ?>" class="<?= $sbCurrent === $item['href'] ? 'active' : '' ?>">
                    <span class="sb-ico"><?= sbIcon($item['icon']) ?></span>
                    <?= htmlspecialchars($item['label']) ?>
                    <?php if (!empty($item['badge'])): ?><span class="sb-badge"><?= (int)$item['badge'] ?></span><?php endif; ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

    <div class="sb-label">Account</div>
    <nav class="sb-nav">
        <?php foreach ($sbAccount as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $sbCurrent === $item['href'] ? 'active' : '' ?>">
                <span class="sb-ico"><?= sbIcon($item['icon']) ?></span>
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="sb-help">
        <strong>A little help with planning?</strong>
        Make room for the best schedule.
    </div>

    <div class="sb-user">
        <div class="sb-avatar"><?= htmlspecialchars($sbInitials) ?></div>
        <div>
            <div class="sb-user-name"><?= htmlspecialchars($sbName) ?></div>
            <div class="sb-user-role">
                <?= htmlspecialchars($sbMe['role'] ?? '') ?>
                · <?= $sbIsAdmin ? 'Admin' : ($sbIsEditor ? 'Editor' : 'Viewer') ?>
            </div>
        </div>
        <a href="logout.php" class="sb-logout">Logout</a>
    </div>
</aside>