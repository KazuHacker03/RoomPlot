<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin($pdo);

$q      = trim($_GET['q'] ?? '');
$action = trim($_GET['action'] ?? '');
$from   = trim($_GET['from'] ?? '');
$to     = trim($_GET['to'] ?? '');

$where  = [];
$params = [];

if ($q !== '') {
    $where[] = '(user_email LIKE ? OR employee_id LIKE ? OR target LIKE ? OR details LIKE ?)';
    $like = '%' . $q . '%';
    array_push($params, $like, $like, $like, $like);
}
if ($action !== '') {
    $where[] = 'action = ?';
    $params[] = $action;
}
if ($from !== '') {
    $where[] = 'created_at >= ?';
    $params[] = $from . ' 00:00:00';
}
if ($to !== '') {
    $where[] = 'created_at <= ?';
    $params[] = $to . ' 23:59:59';
}

$sql = 'SELECT * FROM audit_logs'
    . ($where ? ' WHERE ' . implode(' AND ', $where) : '')
    . ' ORDER BY id DESC LIMIT 300';
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$logs = $stmt->fetchAll();

$actions = $pdo->query('SELECT DISTINCT action FROM audit_logs ORDER BY action')->fetchAll(PDO::FETCH_COLUMN);

function audit_label($action) {
    return ucwords(str_replace('_', ' ', (string)$action));
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Audit Log – Class Scheduler</title>
    <link rel="stylesheet" href="style/admin.css">
    <link rel="stylesheet" href="style/sidebar.css">
    <link rel="stylesheet" href="style/navbar.css">
    <link rel="stylesheet" href="style/responsive.css">
<link rel="stylesheet" href="style/theme.css">
</head>
<body>

<?php include __DIR__ . '/includes/sidebar.php'; ?>

<main class="main">

    <?php include __DIR__ . '/includes/navbar.php'; ?>

    <div class="head">
        <div>
            <div class="eyebrow">Accountability</div>
            <h1>Audit Log</h1>
            <p>Sign-ins, approvals, password resets, data changes, and exports.</p>
        </div>
        <a class="btn" href="backup.php">Backup &amp; Export</a>
    </div>

    <form method="get" class="card filters">
        <div>
            <label>Search</label>
            <input type="text" name="q" value="<?= htmlspecialchars($q) ?>" placeholder="Name, email, Employee ID, details">
        </div>
        <div>
            <label>Action</label>
            <select name="action">
                <option value="">All actions</option>
                <?php foreach ($actions as $a): ?>
                    <option value="<?= htmlspecialchars($a) ?>" <?= $a === $action ? 'selected' : '' ?>>
                        <?= htmlspecialchars(audit_label($a)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label>From</label>
            <input type="date" name="from" value="<?= htmlspecialchars($from) ?>">
        </div>
        <div>
            <label>To</label>
            <input type="date" name="to" value="<?= htmlspecialchars($to) ?>">
        </div>
        <div>
            <label>&nbsp;</label>
            <button type="submit" class="btn btn-primary">Apply</button>
        </div>
        <?php if ($q !== '' || $action !== '' || $from !== '' || $to !== ''): ?>
            <div>
                <label>&nbsp;</label>
                <a class="btn" href="audit-log.php">Clear</a>
            </div>
        <?php endif; ?>
    </form>

    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Time</th>
                    <th>Employee</th>
                    <th>Action</th>
                    <th>Target</th>
                    <th>Details</th>
                    <th>IP</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($logs)): ?>
                    <tr><td colspan="6" class="empty">No audit entries match the filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($logs as $log): ?>
                    <tr>
                        <td><?= htmlspecialchars(date('M j, Y g:i A', strtotime($log['created_at']))) ?></td>
                        <td>
                            <strong><?= htmlspecialchars($log['employee_id'] ?: '—') ?></strong>
                            <div class="muted"><?= htmlspecialchars($log['user_email'] ?: '') ?></div>
                        </td>
                        <td><span class="tag"><?= htmlspecialchars(audit_label($log['action'])) ?></span></td>
                        <td><?= htmlspecialchars($log['target'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($log['details'] ?: '—') ?></td>
                        <td class="muted"><?= htmlspecialchars($log['ip_address'] ?: '—') ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <div class="footer">
        <span>Showing the latest 300 matching entries.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script src="script/app.js" defer></script>
</body>
</html>
