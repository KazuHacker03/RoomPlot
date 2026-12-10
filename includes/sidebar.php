<?php
// Shared sidebar. Based on the signed-in user's role and access level.
// Requires: $pdo and $_SESSION['user'] to be set.

$sbStmt = $pdo->prepare(
    'SELECT u.full_name, u.role, u.email, u.employee_id, u.access_level, u.school_code, s.name AS school_name
     FROM users u LEFT JOIN schools s ON s.code = u.school_code
     WHERE u.email = ?'
);
$sbStmt->execute([$_SESSION['user']]);
$sbMe = $sbStmt->fetch() ?: [
    'full_name' => '', 'role' => '', 'email' => $_SESSION['user'], 'employee_id' => '',
    'access_level' => 'viewer', 'school_code' => null, 'school_name' => null,
];

$sbIsAdmin  = ($sbMe['role'] ?? '') === 'Administrator';
$sbIsDean   = ($sbMe['role'] ?? '') === 'Dean';
$sbIsEditor = $sbIsAdmin || in_array($sbMe['access_level'] ?? '', ['admin', 'editor'], true);

$sbName = $sbMe['full_name'] ?: $sbMe['email'];
$sbInitials = strtoupper(substr($sbName, 0, 1));
if (!empty($sbMe['full_name']) && strpos($sbMe['full_name'], ' ') !== false) {
    $sbInitials .= strtoupper(substr(strrchr($sbMe['full_name'], ' '), 1, 1));
}

$sbCurrent = basename($_SERVER['PHP_SELF']);

// ---------- Icons (line style, 24x24, inherit text color) ----------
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
// 'editor' => true means only Editors and Admins can see it
$sbWorkspaceAll = [
    ['href' => 'dashboard.php',         'label' => 'Dashboard',         'icon' => 'dashboard'],
    ['href' => 'room-availability.php', 'label' => 'Room Availability', 'icon' => 'door'],
    ['href' => 'room-plotting.php',     'label' => 'Room Plotting',     'icon' => 'plus', 'editor' => true],
    ['href' => 'schedule-calendar.php', 'label' => 'Schedule Calendar', 'icon' => 'calendar'],
    ['href' => 'schedule-reports.php',  'label' => 'Schedule Reports',  'icon' => 'report'],
];

$sbWorkspace = array_values(array_filter($sbWorkspaceAll, function ($item) use ($sbIsEditor) {
    return empty($item['editor']) || $sbIsEditor;
}));

// ---------- Management (Admin, plus Schedule Approvals for Dean) ----------
$sbManage = [];
if ($sbIsAdmin) {
    $pendingAccess = (int)$pdo->query("SELECT COUNT(*) FROM access_requests WHERE status = 'pending'")->fetchColumn();
    $pendingReset  = (int)$pdo->query("SELECT COUNT(*) FROM password_reset_requests WHERE status = 'pending'")->fetchColumn();

    $sbManage = [
        ['href' => 'programs-sections.php',   'label' => 'Programs & Sections',   'icon' => 'cap'],
        ['href' => 'professors-subjects.php', 'label' => 'Professors & Subjects', 'icon' => 'users'],
        ['href' => 'room-management.php',     'label' => 'Room Management',       'icon' => 'building'],
        ['href' => 'approval.php',            'label' => 'Access Requests',       'icon' => 'shield', 'badge' => $pendingAccess],
        ['href' => 'passwordresets.php',      'label' => 'Password Resets',       'icon' => 'forgot', 'badge' => $pendingReset],
        ['href' => 'schedule-approvals.php',  'label' => 'Schedule Approvals',    'icon' => 'check'],
        ['href' => 'audit-log.php',           'label' => 'Audit Log',             'icon' => 'shield'],
        ['href' => 'backup.php',              'label' => 'Backup & Export',       'icon' => 'report'],
    ];
} elseif ($sbIsDean) {
    $sbManage = [
        ['href' => 'schedule-approvals.php',  'label' => 'Schedule Approvals',    'icon' => 'check'],
    ];
}

// ---------- School (Dean only) ----------
$sbSchool = [];
if (($sbMe['role'] ?? '') === 'Dean') {
    $sbSchool = [
        ['href' => 'programs-sections.php',   'label' => 'Programs & Sections',   'icon' => 'cap'],
        ['href' => 'professors-subjects.php', 'label' => 'Professors & Subjects', 'icon' => 'users'],
    ];
}

// ---------- Account (all signed-in users) ----------
$sbAccount = [
    ['href' => 'set-password.php', 'label' => 'Set Password', 'icon' => 'lock'],
];
?>


<script>
(function () {
    var root = document.documentElement;

    function apply(dark) {
        if (dark) {
            root.dataset.theme = 'dark';
        } else {
            delete root.dataset.theme;
        }
        var btn = document.getElementById('themeToggle');
        if (btn) {
            btn.setAttribute('aria-pressed', String(dark));
            var label = btn.querySelector('.sb-theme-label');
            if (label) label.textContent = dark ? 'Light mode' : 'Dark mode';
        }
        try { localStorage.setItem('roomplot-theme', dark ? 'dark' : 'light'); } catch (e) {}
    }

    try {
        if (localStorage.getItem('roomplot-theme') === 'dark') root.dataset.theme = 'dark';
    } catch (e) {}

    document.addEventListener('DOMContentLoaded', function () {
        var btn = document.getElementById('themeToggle');
        if (!btn) return;
        apply(root.dataset.theme === 'dark');
        btn.addEventListener('click', function () {
            apply(root.dataset.theme !== 'dark');
        });
    });
})();
</script>
<div class="sb-overlay" id="sbOverlay"></div>
<aside class="sidebar" id="sidebar">
    <div class="sb-brand">
        <img src="images/logo.png" alt="CCSJDM logo">
        <div>
            <div class="sb-brand-name">Class Scheduler</div>
            <div class="sb-brand-sub">CCSJDM</div>
        </div>
    </div>

    <div class="sb-campus">
        Main Campus
        <small>Academic Year 2026-2027</small>
    </div>

    <button type="button" class="sb-theme" id="themeToggle" aria-pressed="false">
        <span class="sb-ico" aria-hidden="true">
            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12.8A9 9 0 1 1 11.2 3a7 7 0 0 0 9.8 9.8z"/></svg>
        </span>
        <span class="sb-theme-label">Dark mode</span>
    </button>

    <div class="sb-label">Workspace</div>
    <nav class="sb-nav">
        <?php foreach ($sbWorkspace as $item): ?>
            <a href="<?= $item['href'] ?>" class="<?= $sbCurrent === $item['href'] ? 'active' : '' ?>">
                <span class="sb-ico"><?= sbIcon($item['icon']) ?></span>
                <?= htmlspecialchars($item['label']) ?>
            </a>
        <?php endforeach; ?>
    </nav>

    <?php if (!empty($sbSchool)): ?>
        <div class="sb-label">School</div>
        <nav class="sb-nav">
            <?php foreach ($sbSchool as $item): ?>
                <a href="<?= $item['href'] ?>" class="<?= $sbCurrent === $item['href'] ? 'active' : '' ?>">
                    <span class="sb-ico"><?= sbIcon($item['icon']) ?></span>
                    <?= htmlspecialchars($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    <?php endif; ?>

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

    <div class="sb-help">
        <strong>A little help with planning?</strong>
        Make room for the best schedule.
    </div>

    <div class="sb-account">
        <div class="sb-label">Account</div>
        <nav class="sb-nav">
            <?php foreach ($sbAccount as $item): ?>
                <a href="<?= $item['href'] ?>" class="<?= $sbCurrent === $item['href'] ? 'active' : '' ?>">
                    <span class="sb-ico"><?= sbIcon($item['icon']) ?></span>
                    <?= htmlspecialchars($item['label']) ?>
                </a>
            <?php endforeach; ?>
        </nav>
    </div>

    <div class="sb-user">
        <div class="sb-avatar"><?= htmlspecialchars($sbInitials) ?></div>
        <div>
            <div class="sb-user-name"><?= htmlspecialchars($sbName) ?></div>
            <div class="sb-user-role">
                <?= htmlspecialchars($sbMe['role'] ?? '') ?>
                · <?= $sbIsAdmin ? 'Admin' : ($sbIsEditor ? 'Editor' : 'Viewer') ?>
            </div>
            <?php if (!empty($sbMe['employee_id'])): ?>
                <div class="sb-user-id"><?= htmlspecialchars($sbMe['employee_id']) ?></div>
            <?php endif; ?>
            <?php if (!empty($sbMe['school_name'])): ?>
                <div class="sb-user-school"><?= htmlspecialchars($sbMe['school_code'] . ' · ' . $sbMe['school_name']) ?></div>
            <?php endif; ?>
        </div>
        <a href="logout.php" class="sb-logout">Logout</a>
    </div>
</aside>