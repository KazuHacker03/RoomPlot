<?php
session_start();
require 'db.php';
require 'auth.php';

require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

function ps_flash($msg, $type) {
    $_SESSION['ps_msg']  = $msg;
    $_SESSION['ps_type'] = $type;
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

            $err = '';
            if ($name === '') {
                $err = 'Ilagay ang pangalan ng propesor.';
            } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $err = 'Hindi tamang email address.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM professors WHERE name = ? AND id <> ?');
                $dup->execute([$name, $id]);
                if ($dup->fetch()) $err = 'May propesor na may ganitong pangalan.';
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
                    // I-update din ang pangalan sa mga klase
                    $pdo->prepare('UPDATE room_schedules SET professor = ? WHERE professor = ?')
                        ->execute([$name, $oldName]);
                }
                $pdo->commit();
                ps_flash('Na-update ang propesor.', 'success');
            } else {
                $pdo->prepare('INSERT INTO professors (name, email, department) VALUES (?, ?, ?)')
                    ->execute([$name, $email, $dept]);
                ps_flash('Naidagdag ang propesor.', 'success');
            }
            $redirectTab = 'professors';
        }

        if ($act === 'delete_prof') {
            $id = (int)($_POST['id'] ?? 0);
            $p  = $pdo->prepare('SELECT name FROM professors WHERE id = ?');
            $p->execute([$id]);
            $pName = $p->fetchColumn();

            if ($pName === false) {
                ps_flash('Hindi nahanap ang propesor.', 'error');
            } else {
                $c = $pdo->prepare('SELECT COUNT(*) FROM room_schedules WHERE professor = ?');
                $c->execute([$pName]);
                if ((int)$c->fetchColumn() > 0) {
                    ps_flash('Hindi mabubura. May klase pa ang propesor na ito.', 'error');
                } else {
                    $pdo->prepare('DELETE FROM professors WHERE id = ?')->execute([$id]);
                    ps_flash('Nabura ang propesor.', 'success');
                }
            }
            $redirectTab = 'professors';
        }

        // ----- Subjects -----
        if ($act === 'save_subj') {
            $id    = (int)($_POST['id'] ?? 0);
            $code  = strtoupper(trim($_POST['code'] ?? ''));
            $title = trim($_POST['title'] ?? '');
            $units = (int)($_POST['units'] ?? 0);

            $err = '';
            if ($code === '' || strlen($code) > 30) {
                $err = 'Ilagay ang subject code.';
            } elseif ($title === '') {
                $err = 'Ilagay ang subject title.';
            } elseif ($units < 1 || $units > 6) {
                $err = 'Ang units ay dapat nasa pagitan ng 1 at 6.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM subjects WHERE code = ? AND id <> ?');
                $dup->execute([$code, $id]);
                if ($dup->fetch()) $err = 'May subject na may ganitong code.';
            }

            if ($err !== '') {
                ps_flash($err, 'error');
            } elseif ($id > 0) {
                $pdo->prepare('UPDATE subjects SET code = ?, title = ?, units = ? WHERE id = ?')
                    ->execute([$code, $title, $units, $id]);
                ps_flash('Na-update ang subject.', 'success');
            } else {
                $pdo->prepare('INSERT INTO subjects (code, title, units) VALUES (?, ?, ?)')
                    ->execute([$code, $title, $units]);
                ps_flash('Naidagdag ang subject.', 'success');
            }
            $redirectTab = 'subjects';
        }

        if ($act === 'delete_subj') {
            $pdo->prepare('DELETE FROM subjects WHERE id = ?')
                ->execute([(int)($_POST['id'] ?? 0)]);
            ps_flash('Nabura ang subject.', 'success');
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
    'SELECT p.*, (SELECT COUNT(*) FROM room_schedules s WHERE s.professor = p.name) AS cnt
     FROM professors p ORDER BY p.name'
)->fetchAll();

$subjects = $pdo->query('SELECT * FROM subjects ORDER BY code')->fetchAll();

$editProf = null;
$editSubj = null;
if ($editId > 0 && $tab === 'professors') {
    $e = $pdo->prepare('SELECT * FROM professors WHERE id = ?');
    $e->execute([$editId]);
    $editProf = $e->fetch() ?: null;
}
if ($editId > 0 && $tab === 'subjects') {
    $e = $pdo->prepare('SELECT * FROM subjects WHERE id = ?');
    $e->execute([$editId]);
    $editSubj = $e->fetch() ?: null;
}

$pf = $editProf ?: ['id' => 0, 'name' => '', 'email' => '', 'department' => ''];
$sf = $editSubj ?: ['id' => 0, 'code' => '', 'title' => '', 'units' => 3];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Professors &amp; Subjects – Class Scheduler</title>
    <link rel="stylesheet" href="admin.css">
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Professors &amp; Subjects</span></div>
        <div class="semester">● First Semester, AY 2025–2026</div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Professors &amp; Subjects</h1>
            <p>Pamahalaan ang listahan ng propesor at subject.</p>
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
                <div class="card-title"><?= $editProf ? 'I-edit ang propesor' : 'Magdagdag ng propesor' ?></div>
                <div class="card-sub">Kapag pinalitan ang pangalan, na-update din ito sa mga klase.</div>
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
                <label>Department</label>
                <input type="text" name="department" value="<?= htmlspecialchars($pf['department']) ?>" placeholder="optional">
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
                    <th>Department</th>
                    <th>Schedules</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($profs)): ?>
                    <tr><td colspan="5" class="empty">Walang propesor.</td></tr>
                <?php endif; ?>
                <?php foreach ($profs as $p): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($p['name']) ?></strong></td>
                        <td><?= htmlspecialchars($p['email'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($p['department'] ?: '—') ?></td>
                        <td><?= (int)$p['cnt'] ?> schedule<?= (int)$p['cnt'] === 1 ? '' : 's' ?></td>
                        <td class="text-right">
                            <div class="actions">
                                <a class="btn btn-sm" href="?tab=professors&edit=<?= (int)$p['id'] ?>#pForm">Edit ↗</a>
                                <form method="post" action="professors-subjects.php" class="inline"
                                      onsubmit="return confirm('Burahin ang propesor na ito?');">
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
                <div class="card-title"><?= $editSubj ? 'I-edit ang subject' : 'Magdagdag ng subject' ?></div>
                <div class="card-sub">Dapat unique ang subject code.</div>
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
                    <th>Units</th>
                    <th class="text-right">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjects)): ?>
                    <tr><td colspan="4" class="empty">Walang subject.</td></tr>
                <?php endif; ?>
                <?php foreach ($subjects as $s): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($s['code']) ?></strong></td>
                        <td><?= htmlspecialchars($s['title']) ?></td>
                        <td><?= (int)$s['units'] ?></td>
                        <td class="text-right">
                            <div class="actions">
                                <a class="btn btn-sm" href="?tab=subjects&edit=<?= (int)$s['id'] ?>#pForm">Edit ↗</a>
                                <form method="post" action="professors-subjects.php" class="inline"
                                      onsubmit="return confirm('Burahin ang subject na ito?');">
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

</body>
</html>