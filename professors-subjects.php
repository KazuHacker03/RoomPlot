<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$programCodes = $pdo->query('SELECT code FROM programs ORDER BY code')->fetchAll(PDO::FETCH_COLUMN);

function ps_flash($msg, $type) {
    $_SESSION['ps_msg']  = $msg;
    $_SESSION['ps_type'] = $type;
}

// Replace the subjects linked to one professor.
function ps_sync_subjects($pdo, $profId, array $ids) {
    $pdo->prepare('DELETE FROM professor_subjects WHERE professor_id = ?')->execute([$profId]);
    $ins = $pdo->prepare('INSERT IGNORE INTO professor_subjects (professor_id, subject_id)
                          SELECT ?, id FROM subjects WHERE id = ?');
    foreach ($ids as $sid) {
        if ($sid > 0) {
            $ins->execute([$profId, $sid]);
        }
    }
}

// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $redirectTab = (($_POST['tab'] ?? '') === 'subjects') ? 'subjects' : 'professors';

    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        ps_flash('Invalid request. Please try again.', 'error');
    } else {
        $act = $_POST['action'] ?? '';

        // ----- Professors -----
        if ($act === 'save_prof') {
            $id    = (int)($_POST['id'] ?? 0);
            $name  = trim($_POST['name'] ?? '');
            $email = trim($_POST['email'] ?? '');
            $dept  = trim($_POST['department'] ?? '');
            $subjectIds = array_map('intval', $_POST['subject_ids'] ?? []);

            $err = '';
            if ($name === '') {
                $err = 'Enter the professor name.';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err = 'Invalid email address.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM professors WHERE name = ? AND id <> ?');
                $dup->execute([$name, $id]);
                if ($dup->fetch()) $err = 'A professor with this name already exists.';
            }

            if ($err !== '') {
                ps_flash($err, 'error');
            } elseif ($id > 0) {
                $old = $pdo->prepare('SELECT name FROM professors WHERE id = ?');
                $old->execute([$id]);
                $oldName = $old->fetchColumn();

                $pdo->beginTransaction();
                $pdo->prepare('UPDATE professors SET name = ?, email = ?, department = ? WHERE id = ?')
                    ->execute([$name, $email, $dept, $id]);
                if ($oldName && $oldName !== $name) {
                    // Also update the name in classes
                    $pdo->prepare('UPDATE room_schedules SET professor = ? WHERE professor = ?')
                        ->execute([$name, $oldName]);
                }
                ps_sync_subjects($pdo, $id, $subjectIds);
                $pdo->commit();
                audit_log($pdo, 'professor_updated', "Department: $dept", $name);
                ps_flash('Professor updated.', 'success');
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('INSERT INTO professors (name, email, department) VALUES (?, ?, ?)')
                    ->execute([$name, $email, $dept]);
                ps_sync_subjects($pdo, (int)$pdo->lastInsertId(), $subjectIds);
                $pdo->commit();
                audit_log($pdo, 'professor_created', "Department: $dept", $name);
                ps_flash('Professor added.', 'success');
            }
            $redirectTab = 'professors';
        }

        if ($act === 'delete_prof') {
            $id = (int)($_POST['id'] ?? 0);
            $p  = $pdo->prepare('SELECT name FROM professors WHERE id = ?');
            $p->execute([$id]);
            $pName = $p->fetchColumn();

            if ($pName === false) {
                ps_flash('Professor not found.', 'error');
            } else {
                $c = $pdo->prepare('SELECT COUNT(*) FROM room_schedules WHERE professor = ?');
                $c->execute([$pName]);
                if ((int)$c->fetchColumn() > 0) {
                    ps_flash('Cannot delete. This professor still has classes.', 'error');
                } else {
                    $pdo->prepare('DELETE FROM professors WHERE id = ?')->execute([$id]);
                    audit_log($pdo, 'professor_deleted', 'Professor deleted', $pName);
                    ps_flash('Professor deleted.', 'success');
                }
            }
            $redirectTab = 'professors';
        }

        // ----- Subjects -----
        if ($act === 'save_subj') {
            $id      = (int)($_POST['id'] ?? 0);
            $code    = strtoupper(trim($_POST['code'] ?? ''));
            $title   = trim($_POST['title'] ?? '');
            $units   = (int)($_POST['units'] ?? 0);
            $program = trim($_POST['program_code'] ?? '');

            $err = '';
            if ($code === '' || strlen($code) > 30) {
                $err = 'Enter the subject code.';
            } elseif ($title === '') {
                $err = 'Enter the subject title.';
            } elseif ($units < 1 || $units > 6) {
                $err = 'Units must be between 1 and 6.';
            } elseif ($program !== '' && !in_array($program, $programCodes, true)) {
                $err = 'Select a valid program.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM subjects WHERE code = ? AND id <> ?');
                $dup->execute([$code, $id]);
                if ($dup->fetch()) $err = 'A subject with this code already exists.';
            }

            if ($err !== '') {
                ps_flash($err, 'error');
            } elseif ($id > 0) {
                $pdo->prepare('UPDATE subjects SET code = ?, title = ?, units = ?, program_code = ? WHERE id = ?')
                    ->execute([$code, $title, $units, $program ?: null, $id]);
                audit_log($pdo, 'subject_updated', "Program: $program, Units: $units", $code);
                ps_flash('Subject updated.', 'success');
            } else {
                $pdo->prepare('INSERT INTO subjects (code, title, units, program_code) VALUES (?, ?, ?, ?)')
                    ->execute([$code, $title, $units, $program ?: null]);
                audit_log($pdo, 'subject_created', "Program: $program, Units: $units", $code);
                ps_flash('Subject added.', 'success');
            }
            $redirectTab = 'subjects';
        }

        if ($act === 'delete_subj') {
            $sid = (int)($_POST['id'] ?? 0);
            $s = $pdo->prepare('SELECT code FROM subjects WHERE id = ?');
            $s->execute([$sid]);
            $sCode = $s->fetchColumn();
            $pdo->prepare('DELETE FROM subjects WHERE id = ?')
                ->execute([$sid]);
            audit_log($pdo, 'subject_deleted', 'Subject deleted', $sCode);
            ps_flash('Subject deleted.', 'success');
            $redirectTab = 'subjects';
        }
    }

    header('Location: professors-subjects.php?tab=' . $redirectTab);
    exit;
}

// ---------- Flash ----------
$msg     = $_SESSION['ps_msg']  ?? '';
$msgType = $_SESSION['ps_type'] ?? '';
unset($_SESSION['ps_msg'], $_SESSION['ps_type']);

// ---------- Data ----------
$tab    = (($_GET['tab'] ?? '') === 'subjects') ? 'subjects' : 'professors';
$editId = (int)($_GET['edit'] ?? 0);

$profs = $pdo->query(
    'SELECT p.*,
            (SELECT COUNT(*) FROM room_schedules s WHERE s.professor = p.name) AS cnt,
            (SELECT GROUP_CONCAT(sub.code ORDER BY sub.code SEPARATOR \', \')
             FROM professor_subjects ps
             JOIN subjects sub ON sub.id = ps.subject_id
             WHERE ps.professor_id = p.id) AS subject_list
     FROM professors p ORDER BY p.name'
)->fetchAll();

$subjects = $pdo->query(
    'SELECT s.*, p.name AS program_name, p.school_code
     FROM subjects s LEFT JOIN programs p ON p.code = s.program_code
     ORDER BY s.code'
)->fetchAll();

$editProf = null;
$editProfSubjects = [];
$editSubj = null;
if ($editId > 0 && $tab === 'professors') {
    $e = $pdo->prepare('SELECT * FROM professors WHERE id = ?');
    $e->execute([$editId]);
    $editProf = $e->fetch() ?: null;

    if ($editProf) {
        $x = $pdo->prepare('SELECT subject_id FROM professor_subjects WHERE professor_id = ?');
        $x->execute([$editId]);
        $editProfSubjects = array_map('intval', $x->fetchAll(PDO::FETCH_COLUMN));
    }
}
if ($editId > 0 && $tab === 'subjects') {
    $e = $pdo->prepare('SELECT * FROM subjects WHERE id = ?');
    $e->execute([$editId]);
    $editSubj = $e->fetch() ?: null;
}

$pf = $editProf ?: ['id' => 0, 'name' => '', 'email' => '', 'department' => ''];
$sf = $editSubj ?: ['id' => 0, 'code' => '', 'title' => '', 'units' => 3, 'program_code' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Professors &amp; Subjects – Class Scheduler</title>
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
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Professors &amp; Subjects</h1>
            <p>Manage the list of professors and subjects.</p>
        </div>
        <a href="#pForm" class="btn btn-primary"><?= $tab === 'subjects' ? '+ Add subject' : '+ Add professor' ?></a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="tabs">
        <a href="?tab=professors" class="<?= $tab === 'professors' ? 'active' : '' ?>">
            Professors <span class="count"><?= count($profs) ?></span>
        </a>
        <a href="?tab=subjects" class="<?= $tab === 'subjects' ? 'active' : '' ?>">
            Subjects <span class="count"><?= count($subjects) ?></span>
        </a>
    </div>

<?php if ($tab === 'professors'): ?>

    <section class="card" id="pForm">
        <div class="card-head">
            <div>
                <div class="card-title"><?= $editProf ? 'Edit professor' : 'Add professor' ?></div>
                <div class="card-sub">Changing the name also updates it in existing classes.</div>
            </div>
            <?php if ($editProf): ?><a class="btn btn-sm" href="?tab=professors">Cancel edit</a><?php endif; ?>
        </div>

        <form method="post" action="professors-subjects.php" class="form-grid">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="save_prof">
            <input type="hidden" name="tab" value="professors">
            <input type="hidden" name="id" value="<?= (int)$pf['id'] ?>">

            <div>
                <label>Full name</label>
                <input type="text" name="name" value="<?= htmlspecialchars($pf['name']) ?>" placeholder="e.g. Dr. Reyes" required>
            </div>
            <div>
                <label>Email</label>
                <input type="email" name="email" value="<?= htmlspecialchars($pf['email']) ?>" placeholder="optional">
            </div>
            <div>
                <label>Program</label>
                <select name="department">
                    <option value="">No program</option>
                    <?php foreach ($programCodes as $pc): ?>
                        <option value="<?= htmlspecialchars($pc) ?>" <?= $pf['department'] === $pc ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="full">
                <label>Subjects handled <span class="subject-help">Select all subjects assigned to this professor.</span></label>
                <div class="subject-picks">
                    <?php foreach ($subjects as $s): ?>
                        <label class="subject-card">
                            <input type="checkbox" name="subject_ids[]" value="<?= (int)$s['id'] ?>"
                                   <?= in_array((int)$s['id'], $editProfSubjects, true) ? 'checked' : '' ?>>
                            <span class="subject-card-check" aria-hidden="true">✓</span>
                            <span class="subject-card-copy">
                                <strong><?= htmlspecialchars($s['code']) ?></strong>
                                <span><?= htmlspecialchars($s['title']) ?></span>
                                <small><?= htmlspecialchars(($s['program_code'] ?: 'No program') . ' · ' . (int)$s['units'] . ' units') ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <?php if (empty($subjects)): ?>
                        <p class="subject-empty">No subjects available. Add subjects in the Subjects tab first.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $editProf ? 'Save changes' : '+ Add professor' ?>
                </button>
            </div>
        </form>
    </section>

    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Professor</th>
                    <th>Email</th>
                    <th>Program</th>
                    <th>Subjects</th>
                    <th>Schedules</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($profs)): ?>
                    <tr><td colspan="6" class="empty">No professors yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($profs as $p): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                        <td><?= htmlspecialchars($p['email'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($p['department'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($p['subject_list'] ?: '—') ?></td>
                        <td><?= (int)$p['cnt'] ?> schedule<?= (int)$p['cnt'] === 1 ? '' : 's' ?></td>
                        <td class="text-right">
                            <div class="actions">
                                <a class="btn btn-sm" href="?tab=professors&edit=<?= (int)$p['id'] ?>#pForm">Edit ↗</a>
                                <form method="post" action="professors-subjects.php" class="inline"
                                      data-confirm="Delete this professor?">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="action" value="delete_prof">
                                    <input type="hidden" name="tab" value="professors">
                                    <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-reject">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

<?php else: ?>

    <section class="card" id="pForm">
        <div class="card-head">
            <div>
                <div class="card-title"><?= $editSubj ? 'Edit subject' : 'Add subject' ?></div>
                <div class="card-sub">The subject code must be unique.</div>
            </div>
            <?php if ($editSubj): ?><a class="btn btn-sm" href="?tab=subjects">Cancel edit</a><?php endif; ?>
        </div>

        <form method="post" action="professors-subjects.php" class="form-grid">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="save_subj">
            <input type="hidden" name="tab" value="subjects">
            <input type="hidden" name="id" value="<?= (int)$sf['id'] ?>">

            <div>
                <label>Subject code</label>
                <input type="text" name="code" maxlength="30" value="<?= htmlspecialchars($sf['code']) ?>" placeholder="e.g. CS101" required>
            </div>
            <div class="full">
                <label>Subject title</label>
                <input type="text" name="title" value="<?= htmlspecialchars($sf['title']) ?>" placeholder="e.g. Introduction to Computing" required>
            </div>
            <div>
                <label>Units</label>
                <input type="number" name="units" min="1" max="6" value="<?= (int)$sf['units'] ?>" required>
            </div>
            <div>
                <label>Program</label>
                <select name="program_code">
                    <option value="">No program</option>
                    <?php foreach ($programCodes as $pc): ?>
                        <option value="<?= htmlspecialchars($pc) ?>" <?= $sf['program_code'] === $pc ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $editSubj ? 'Save changes' : '+ Add subject' ?>
                </button>
            </div>
        </form>
    </section>

    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Title</th>
                    <th>Program</th>
                    <th>Units</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjects)): ?>
                    <tr><td colspan="5" class="empty">No subjects yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($subjects as $s): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($s['code']) ?></strong></td>
                        <td><?= htmlspecialchars($s['title']) ?></td>
                        <td>
                            <?= htmlspecialchars($s['program_code'] ?: '—') ?>
                            <?php if (!empty($s['school_code'])): ?>
                                <span class="muted">· <?= htmlspecialchars($s['school_code']) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= (int)$s['units'] ?></td>
                        <td class="text-right">
                            <div class="actions">
                                <a class="btn btn-sm" href="?tab=subjects&edit=<?= (int)$s['id'] ?>#pForm">Edit ↗</a>
                                <form method="post" action="professors-subjects.php" class="inline"
                                      data-confirm="Delete this subject?">
                                    <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                    <input type="hidden" name="action" value="delete_subj">
                                    <input type="hidden" name="tab" value="subjects">
                                    <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-reject">Delete</button>
                                </form>
                            </div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

<?php endif; ?>

    <div class="footer">
        <span>Professors with classes cannot be deleted.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script src="script/app.js" defer></script>
</body>
</html>
