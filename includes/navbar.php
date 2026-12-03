<?php
// Shared responsive top navbar. Included from inside <main>.
// Uses $sbInitials / $sbName from includes/sidebar.php when available.

$nbCurrent = basename($_SERVER['PHP_SELF']);
$nbTitles = [
    'dashboard.php'          => 'Dashboard',
    'room-availability.php'  => 'Room Availability',
    'room-plotting.php'      => 'Room Plotting',
    'schedule-calendar.php'  => 'Schedule Calendar',
    'schedule-reports.php'   => 'Schedule Reports',
    'programs-sections.php'  => 'Programs & Sections',
    'professors-subjects.php'=> 'Professors & Subjects',
    'room-management.php'    => 'Room Management',
    'approval.php'           => 'Access Requests',
    'passwordresets.php'     => 'Password Resets',
    'schedule-approvals.php' => 'Schedule Approvals',
    'set-password.php'       => 'Set Password',
];
$nbTitle   = $nbTitles[$nbCurrent] ?? ucwords(str_replace(['-', '.php'], ' ', $nbCurrent));
$nbSection = $nbCurrent === 'set-password.php' ? 'Account' : 'Workspace';

$nbName     = $sbName ?? ($sbMe['full_name'] ?? ($_SESSION['user'] ?? ''));
$nbInitials = $sbInitials ?? strtoupper(substr($nbName, 0, 1));
?>
<header class="navbar no-print">
    <div class="nav-crumb"><?= htmlspecialchars($nbSection) ?> / <span><?= htmlspecialchars($nbTitle) ?></span></div>
    <div class="nav-right">
        <span class="nav-semester">
            <span class="nav-semester-long">● First Semester, AY 2025–2026</span>
            <span class="nav-semester-short">● 1st Sem, AY 2025–26</span>
        </span>
        <span class="nav-avatar" title="<?= htmlspecialchars($nbName) ?>"><?= htmlspecialchars($nbInitials) ?></span>
    </div>
</header>
