<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin_or_dean($pdo);
ensure_subject_columns($pdo);

$me = current_user($pdo);
$isDean = $me && $me['role'] === 'Dean';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$programCodes = visible_programs($pdo);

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

    if ($isDean) {
        ps_flash('Deans can view this page but cannot make changes.', 'error');
        header('Location: professors-subjects.php?tab=' . $redirectTab);
        exit;
    }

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
            $id          = (int)($_POST['id'] ?? 0);
            $code        = strtoupper(trim($_POST['code'] ?? ''));
            $title       = trim($_POST['title'] ?? '');
            $units       = (int)($_POST['units'] ?? 0);
            $subjectType = ($_POST['subject_type'] ?? 'minor') === 'major' ? 'major' : 'minor';
            $hours       = round((float)($_POST['hours'] ?? ($subjectType === 'major' ? 5 : 3)), 1);
            $program     = $subjectType === 'major' ? trim($_POST['program_code'] ?? '') : '';

            $err = '';
            if ($code === '' || strlen($code) > 30) {
                $err = 'Enter the subject code.';
            } elseif ($title === '') {
                $err = 'Enter the subject title.';
            } elseif ($units < 1 || $units > 6) {
                $err = 'Units must be between 1 and 6.';
            } elseif ($hours < 0.5 || $hours > 12) {
                $err = 'Hours must be between 0.5 and 12.';
            } elseif ($subjectType === 'major' && ($program === '' || !in_array($program, $programCodes, true))) {
                $err = 'Select a valid program for a major subject.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM subjects WHERE code = ? AND id <> ?');
                $dup->execute([$code, $id]);
                if ($dup->fetch()) $err = 'A subject with this code already exists.';
            }

            if ($err !== '') {
                ps_flash($err, 'error');
            } elseif ($id > 0) {
                $pdo->prepare('UPDATE subjects SET code = ?, title = ?, units = ?, subject_type = ?, hours = ?, program_code = ? WHERE id = ?')
                    ->execute([$code, $title, $units, $subjectType, $hours, $program ?: null, $id]);
                audit_log($pdo, 'subject_updated', "Type: $subjectType, Program: " . ($program ?: 'All') . ", Hours: $hours, Units: $units", $code);
                ps_flash('Subject updated.', 'success');
            } else {
                $pdo->prepare('INSERT INTO subjects (code, title, units, subject_type, hours, program_code) VALUES (?, ?, ?, ?, ?, ?)')
                    ->execute([$code, $title, $units, $subjectType, $hours, $program ?: null]);
                audit_log($pdo, 'subject_created', "Type: $subjectType, Program: " . ($program ?: 'All') . ", Hours: $hours, Units: $units", $code);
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
$editId = $isDean ? 0 : (int)($_GET['edit'] ?? 0);

if ($isDean) {
    if ($programCodes) {
        $in = implode(',', array_fill(0, count($programCodes), '?'));
        $st = $pdo->prepare(
            "SELECT p.*,
                    (SELECT COUNT(*) FROM room_schedules s WHERE s.professor = p.name) AS cnt,
                    (SELECT GROUP_CONCAT(sub.code ORDER BY sub.code SEPARATOR ', ')
                     FROM professor_subjects ps
                     JOIN subjects sub ON sub.id = ps.subject_id
                     WHERE ps.professor_id = p.id) AS subject_list
             FROM professors p
             WHERE p.department IN ($in)
             ORDER BY p.name"
        );
        $st->execute($programCodes);
        $profs = $st->fetchAll();
    } else {
        $profs = [];
    }
} else {
    $profs = $pdo->query(
        'SELECT p.*,
                (SELECT COUNT(*) FROM room_schedules s WHERE s.professor = p.name) AS cnt,
                (SELECT GROUP_CONCAT(sub.code ORDER BY sub.code SEPARATOR \', \')
                 FROM professor_subjects ps
                 JOIN subjects sub ON sub.id = ps.subject_id
                 WHERE ps.professor_id = p.id) AS subject_list
         FROM professors p ORDER BY p.name'
    )->fetchAll();

    // Admin sees every account, not just the professor list.
    $accounts = $pdo->query('SELECT full_name, email, role, school_code FROM users ORDER BY full_name')->fetchAll();
    $schoolByProgram = $pdo->query('SELECT code, school_code FROM programs')->fetchAll(PDO::FETCH_KEY_PAIR);
    $profByName = [];
    foreach ($profs as $p) {
        $key = strtolower($p['name']);
        if (!isset($profByName[$key])) $profByName[$key] = $p;
    }

    $rows = [];
    $accountNames = [];
    foreach ($accounts as $a) {
        $key = strtolower($a['full_name']);
        $accountNames[$key] = true;
        $p = $profByName[$key] ?? null;
        $school = $a['school_code'] ?: ($schoolByProgram[$p['department'] ?? ''] ?? '');
        $rows[] = [
            'id'           => $p ? (int)$p['id'] : 0,
            'name'         => $a['full_name'],
            'email'        => $p['email'] ?? $a['email'],
            'department'   => $p['department'] ?? '',
            'school_code'  => $school,
            'cnt'          => $p['cnt'] ?? 0,
            'subject_list' => $p['subject_list'] ?? '',
            'role'         => $a['role'],
        ];
    }
    // Professors without a login account still belong on the list.
    foreach ($profs as $p) {
        if (isset($accountNames[strtolower($p['name'])])) continue;
        $p['role'] = 'Professor';
        $p['school_code'] = $schoolByProgram[$p['department'] ?? ''] ?? '';
        $rows[] = $p;
    }
    $profs = $rows;
    usort($profs, fn($a, $b) => strcasecmp($a['name'], $b['name']));
}

// Name lookup for the professor form: pick a known name and fill email/program.
$profAuto = [];
$autoSubj = [];
foreach ($pdo->query('SELECT professor_id, subject_id FROM professor_subjects') as $r) {
    $autoSubj[(int)$r['professor_id']][] = (int)$r['subject_id'];
}
foreach ($pdo->query('SELECT id, name, email, department FROM professors ORDER BY name') as $r) {
    $profAuto[$r['name']] = [
        'id'         => (int)$r['id'],
        'email'      => $r['email'],
        'department' => $r['department'],
        'subjects'   => $autoSubj[(int)$r['id']] ?? [],
    ];
}
// Approved accounts not in the professor list yet (email/program come from the request).
foreach ($pdo->query("SELECT full_name, email, department FROM access_requests WHERE status = 'approved' ORDER BY id") as $r) {
    if (!isset($profAuto[$r['full_name']])) {
        $profAuto[$r['full_name']] = ['id' => 0, 'email' => $r['email'], 'department' => $r['department'], 'subjects' => []];
    } else {
        if ($profAuto[$r['full_name']]['email'] === '') {
            $profAuto[$r['full_name']]['email'] = $r['email'];
        }
        if ($profAuto[$r['full_name']]['department'] === '') {
            $profAuto[$r['full_name']]['department'] = $r['department'];
        }
    }
}
foreach ($pdo->query("SELECT full_name, email FROM users WHERE role IN ('Professor', 'Program Chair')") as $r) {
    if (isset($profAuto[$r['full_name']]) && $profAuto[$r['full_name']]['email'] === '') {
        $profAuto[$r['full_name']]['email'] = $r['email'];
    }
}

if ($isDean) {
    $st = $pdo->prepare(
        'SELECT s.*, p.name AS program_name, p.school_code
         FROM subjects s LEFT JOIN programs p ON p.code = s.program_code
         WHERE (p.school_code = ? OR s.program_code IS NULL)
         ORDER BY s.code'
    );
    $st->execute([$me['school_code']]);
    $allSubjects = $st->fetchAll();
} else {
    $allSubjects = $pdo->query(
        'SELECT s.*, p.name AS program_name, p.school_code
         FROM subjects s LEFT JOIN programs p ON p.code = s.program_code
         ORDER BY s.code'
    )->fetchAll();
}

// Program chairs, so the dean can see which professors lead a program.
$chairMap = [];
$chairSql = "SELECT code, chair FROM programs WHERE chair <> ''";
if ($isDean) {
    $st = $pdo->prepare($chairSql . ' AND school_code = ?');
    $st->execute([$me['school_code']]);
} else {
    $st = $pdo->query($chairSql);
}
foreach ($st->fetchAll() as $c) {
    $chairMap[$c['chair']] = $c['code'];
}

// Subject filters (Subjects tab)
$fSubjQ    = trim($_GET['q'] ?? '');
$fSubjType = in_array($_GET['stype'] ?? '', ['major', 'minor'], true) ? $_GET['stype'] : '';
$fSubjProg = in_array($_GET['sprog'] ?? '', $programCodes, true) ? $_GET['sprog'] : '';

$subjWhere = [];
$subjParams = [];
if ($fSubjQ !== '') {
    $subjWhere[] = '(s.code LIKE ? OR s.title LIKE ?)';
    $like = '%' . $fSubjQ . '%';
    array_push($subjParams, $like, $like);
}
if ($fSubjType !== '') {
    $subjWhere[] = 's.subject_type = ?';
    $subjParams[] = $fSubjType;
}
if ($fSubjProg !== '') {
    $subjWhere[] = '(s.program_code = ? OR s.subject_type = \'minor\')';
    $subjParams[] = $fSubjProg;
}
if ($isDean) {
    $subjWhere[] = '(p.school_code = ? OR s.program_code IS NULL)';
    $subjParams[] = $me['school_code'];
}
$subjSql = 'SELECT s.*, p.name AS program_name, p.school_code
            FROM subjects s LEFT JOIN programs p ON p.code = s.program_code'
         . ($subjWhere ? ' WHERE ' . implode(' AND ', $subjWhere) : '')
         . ' ORDER BY s.code';
$subjSt = $pdo->prepare($subjSql);
$subjSt->execute($subjParams);
$subjects = $subjSt->fetchAll();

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
$sf = $editSubj ?: ['id' => 0, 'code' => '', 'title' => '', 'units' => 3, 'subject_type' => 'major', 'hours' => 5, 'program_code' => ''];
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
            <p><?= $isDean ? 'View professors, program chairs, and subjects under ' . htmlspecialchars($me['school_code']) . '.' : 'Manage professors and subjects, and see every user account.' ?></p>
        </div>
        <?php if (!$isDean): ?>
        <a href="#pForm" class="btn btn-primary"><?= $tab === 'subjects' ? '+ Add subject' : '+ Add professor' ?></a>
        <?php endif; ?>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <div class="tabs">
        <a href="?tab=professors" class="<?= $tab === 'professors' ? 'active' : '' ?>">
            <?= $isDean ? 'Professors' : 'Users' ?> <span class="count"><?= count($profs) ?></span>
        </a>
        <a href="?tab=subjects" class="<?= $tab === 'subjects' ? 'active' : '' ?>">
            Subjects <span class="count"><?= count($allSubjects) ?></span>
        </a>
    </div>

<?php if ($tab === 'professors'): ?>

    <?php if (!$isDean): ?>
    <section class="card" id="pForm">
        <div class="card-head">
            <div>
                <div class="card-title" id="profFormTitle"><?= $editProf ? 'Edit professor' : 'Add professor' ?></div>
                <div class="card-sub" id="profFormHint">Changing the name also updates it in existing classes.</div>
            </div>
            <?php if ($editProf): ?><a class="btn btn-sm" href="?tab=professors">Cancel edit</a><?php endif; ?>
        </div>

        <form method="post" action="professors-subjects.php" class="form-grid" id="profForm">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="save_prof">
            <input type="hidden" name="tab" value="professors">
            <input type="hidden" name="id" value="<?= (int)$pf['id'] ?>">

            <div>
                <label>Full name</label>
                <input type="text" name="name" id="profName" list="profNameList" autocomplete="off"
                       value="<?= htmlspecialchars($pf['name']) ?>" placeholder="e.g. Dr. Reyes" required>
                <datalist id="profNameList">
                    <?php foreach (array_keys($profAuto) as $pn): ?>
                        <option value="<?= htmlspecialchars($pn) ?>"></option>
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div>
                <label>Email</label>
                <input type="email" name="email" id="profEmail" value="<?= htmlspecialchars($pf['email']) ?>" placeholder="optional">
            </div>
            <div>
                <label>Program</label>
                <select name="department" id="profDept">
                    <option value="">No program</option>
                    <?php foreach ($programCodes as $pc): ?>
                        <option value="<?= htmlspecialchars($pc) ?>" <?= $pf['department'] === $pc ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="full">
                <div class="subject-picks" id="profSubjectPicks">
                    <?php foreach ($allSubjects as $s):
                        $isMinor = ($s['subject_type'] ?? 'minor') === 'minor';
                        $progLabel = $isMinor ? 'All programs' : ($s['program_code'] ?: 'No program');
                    ?>
                        <label class="subject-card"
                               data-code="<?= htmlspecialchars(strtolower($s['code'] . ' ' . $s['title'])) ?>"
                               data-type="<?= htmlspecialchars($s['subject_type'] ?? 'minor') ?>"
                               data-prog="<?= htmlspecialchars($s['program_code'] ?? '') ?>">
                            <input type="checkbox" name="subject_ids[]" value="<?= (int)$s['id'] ?>"
                                   <?= in_array((int)$s['id'], $editProfSubjects, true) ? 'checked' : '' ?>>
                            <span class="subject-card-check" aria-hidden="true">✓</span>
                            <span class="subject-card-copy">
                                <strong><?= htmlspecialchars($s['code']) ?></strong>
                                <span><?= htmlspecialchars($s['title']) ?></span>
                                <small><?= htmlspecialchars(($isMinor ? 'Minor' : 'Major') . ' · ' . $progLabel . ' · ' . format_subject_hours($s['hours'] ?? 3)) ?></small>
                            </span>
                        </label>
                    <?php endforeach; ?>
                    <?php if (empty($allSubjects)): ?>
                        <p class="subject-empty">No subjects available. Add subjects in the Subjects tab first.</p>
                    <?php endif; ?>
                </div>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" id="profSubmit" style="width:100%;">
                    <?= $editProf ? 'Save changes' : '+ Add professor' ?>
                </button>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th><?= $isDean ? 'Professor' : 'User' ?></th>
                    <th>Email</th>
                    <?php if (!$isDean): ?><th>Role</th><?php endif; ?>
                    <?php if (!$isDean): ?><th>School</th><?php endif; ?>
                    <th>Program</th>
                    <th>Subjects</th>
                    <th>Schedules</th>
                    <?php if (!$isDean): ?><th class="text-right">Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($profs)): ?>
                    <tr><td colspan="<?= $isDean ? 5 : 8 ?>" class="empty">No professors yet.</td></tr>
                <?php endif; ?>
                <?php foreach ($profs as $p): ?>
                    <tr>
                        <td>
                            <strong><?= htmlspecialchars($p['name']) ?></strong>
                            <?php if (isset($chairMap[$p['name']])): ?>
                                <span class="tag submitted">Chair · <?= htmlspecialchars($chairMap[$p['name']]) ?></span>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars($p['email'] ?: '—') ?></td>
                        <?php if (!$isDean): ?>
                        <td><span class="tag"><?= htmlspecialchars($p['role'] ?? 'Professor') ?></span></td>
                        <td><?= htmlspecialchars($p['school_code'] ?: '—') ?></td>
                        <?php endif; ?>
                        <td><?= htmlspecialchars($p['department'] ?: '—') ?></td>
                        <td><?= htmlspecialchars($p['subject_list'] ?: '—') ?></td>
                        <td><?= (int)$p['cnt'] ?> schedule<?= (int)$p['cnt'] === 1 ? '' : 's' ?></td>
                        <?php if (!$isDean): ?>
                        <td class="text-right">
                            <?php if ((int)$p['id'] > 0): ?>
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
                            <?php else: ?>
                                <span class="muted">Account only</span>
                            <?php endif; ?>
                        </td>
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

<?php else: ?>

    <?php if (!$isDean): ?>
    <section class="card" id="pForm">
        <div class="card-head">
            <div>
                <div class="card-title"><?= $editSubj ? 'Edit subject' : 'Add subject' ?></div>
                <div class="card-sub">The subject code must be unique.</div>
            </div>
            <?php if ($editSubj): ?><a class="btn btn-sm" href="?tab=subjects">Cancel edit</a><?php endif; ?>
        </div>

        <form method="post" action="professors-subjects.php" class="form-grid" id="subjectForm" data-is-edit="<?= $editSubj ? '1' : '0' ?>">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="save_subj">
            <input type="hidden" name="tab" value="subjects">
            <input type="hidden" name="id" value="<?= (int)$sf['id'] ?>">

            <div>
                <label>Subject code</label>
                <input type="text" name="code" maxlength="30" value="<?= htmlspecialchars($sf['code']) ?>" placeholder="e.g. CS101" required>
            </div>
            <div>
                <label>Type</label>
                <select name="subject_type" id="subjType">
                    <option value="major" <?= ($sf['subject_type'] ?? 'major') === 'major' ? 'selected' : '' ?>>Major (5 hrs · Program only)</option>
                    <option value="minor" <?= ($sf['subject_type'] ?? 'major') === 'minor' ? 'selected' : '' ?>>Minor (3 hrs · All programs)</option>
                </select>
            </div>
            <div>
                <label>Hours</label>
                <input type="number" name="hours" id="subjHours" step="0.5" min="0.5" max="12"
                       value="<?= htmlspecialchars((string)(float)($sf['hours'] ?? 5)) ?>" required>
            </div>
            <div>
                <label>Units</label>
                <input type="number" name="units" min="1" max="6" value="<?= (int)$sf['units'] ?>" required>
            </div>
            <div class="full">
                <label>Subject title</label>
                <input type="text" name="title" value="<?= htmlspecialchars($sf['title']) ?>" placeholder="e.g. Introduction to Computing" required>
            </div>
            <div>
                <label>Program</label>
                <select name="program_code" id="subjProg" <?= ($sf['subject_type'] ?? 'major') === 'minor' ? 'disabled' : 'required' ?>>
                    <option value="">Select program</option>
                    <?php foreach ($programCodes as $pc): ?>
                        <option value="<?= htmlspecialchars($pc) ?>" <?= ($sf['program_code'] ?? '') === $pc ? 'selected' : '' ?>>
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
    <?php endif; ?>

    <section class="card" style="padding:14px 18px;">
        <form method="get" class="filters">
            <input type="hidden" name="tab" value="subjects">
            <div>
                <label>Search</label>
                <input type="text" name="q" value="<?= htmlspecialchars($fSubjQ) ?>" placeholder="Code or title..." style="min-width:200px;">
            </div>
            <div>
                <label>Type</label>
                <select name="stype" data-autosubmit>
                    <option value="">All types</option>
                    <option value="major" <?= $fSubjType === 'major' ? 'selected' : '' ?>>Major</option>
                    <option value="minor" <?= $fSubjType === 'minor' ? 'selected' : '' ?>>Minor</option>
                </select>
            </div>
            <div>
                <label>Program</label>
                <select name="sprog" data-autosubmit>
                    <option value="">All programs</option>
                    <?php foreach ($programCodes as $pc): ?>
                        <option value="<?= htmlspecialchars($pc) ?>" <?= $fSubjProg === $pc ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pc) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <button type="submit" class="btn btn-primary">Filter</button>
            </div>
            <?php if ($fSubjQ !== '' || $fSubjType !== '' || $fSubjProg !== ''): ?>
                <div>
                    <a href="?tab=subjects" class="btn">Clear</a>
                </div>
            <?php endif; ?>
        </form>
    </section>

    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Code</th>
                    <th>Title</th>
                    <th>Type</th>
                    <th>Program</th>
                    <th>Hours</th>
                    <th>Units</th>
                    <?php if (!$isDean): ?><th class="text-right">Actions</th><?php endif; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($subjects)): ?>
                    <tr><td colspan="<?= $isDean ? 6 : 7 ?>" class="empty">No subjects match your filter.</td></tr>
                <?php endif; ?>
                <?php foreach ($subjects as $s):
                    $isMinor = ($s['subject_type'] ?? 'minor') === 'minor';
                ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($s['code']) ?></strong></td>
                        <td><?= htmlspecialchars($s['title']) ?></td>
                        <td>
                            <span class="tag <?= $isMinor ? 'available' : 'submitted' ?>">
                                <?= $isMinor ? 'Minor' : 'Major' ?>
                            </span>
                        </td>
                        <td>
                            <?php if ($isMinor): ?>
                                <span class="muted">All programs</span>
                            <?php else: ?>
                                <?= htmlspecialchars($s['program_code'] ?: '—') ?>
                                <?php if (!empty($s['school_code'])): ?>
                                    <span class="muted">· <?= htmlspecialchars($s['school_code']) ?></span>
                                <?php endif; ?>
                            <?php endif; ?>
                        </td>
                        <td><?= htmlspecialchars(format_subject_hours($s['hours'] ?? 3)) ?></td>
                        <td><?= (int)$s['units'] ?></td>
                        <?php if (!$isDean): ?>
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
                        <?php endif; ?>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

<?php endif; ?>

    <div class="footer">
        <span><?= $isDean ? 'View only. Ask the administrator to make changes.' : 'Professors with classes cannot be deleted.' ?></span>
    </div>

</main>

<script src="script/app.js" defer></script>
<script>
(function () {
    // Subject form: Major (5 hrs, program required) vs Minor (3 hrs, all programs)
    var typeSel = document.getElementById('subjType');
    var hoursInp = document.getElementById('subjHours');
    var progSel = document.getElementById('subjProg');
    var subjForm = document.getElementById('subjectForm');
    if (typeSel && hoursInp && progSel && subjForm) {
        var isEdit = subjForm.dataset.isEdit === '1';
        var hoursDirty = false;
        hoursInp.addEventListener('input', function () { hoursDirty = true; });
        function syncSubjectFields(fromChange) {
            var isMajor = typeSel.value === 'major';
            progSel.disabled = !isMajor;
            progSel.required = isMajor;
            if (!isMajor) progSel.value = '';
            if (fromChange && !isEdit && !hoursDirty) {
                hoursInp.value = isMajor ? '5' : '3';
            }
        }
        typeSel.addEventListener('change', function () { syncSubjectFields(true); });
        syncSubjectFields(false);
    }

    // Professor tab: pick a known name, then fill email/program and filter subjects.
    var profForm = document.getElementById('profForm');
    if (profForm) {
        var profAuto = <?= json_encode($profAuto, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
        var nameInp = document.getElementById('profName');
        var emailInp = document.getElementById('profEmail');
        var deptSel = document.getElementById('profDept');
        var idInp = profForm.querySelector('input[name="id"]');
        var titleEl = document.getElementById('profFormTitle');
        var hintEl = document.getElementById('profFormHint');
        var submitEl = document.getElementById('profSubmit');
        var picks = document.getElementById('profSubjectPicks');
        var originalId = parseInt(idInp.value, 10) || 0;
        var initialEmail = emailInp.value;
        var initialDept = deptSel.value;
        var boxes = Array.prototype.slice.call(picks.querySelectorAll('.subject-card input[type="checkbox"]'));
        var initialChecks = boxes.filter(function (b) { return b.checked; }).map(function (b) { return b.value; });
        var lastMatch = null;

        function restoreChecks() {
            boxes.forEach(function (b) { b.checked = initialChecks.indexOf(b.value) !== -1; });
        }

        function lookup(name) {
            var key = name.trim().toLowerCase();
            if (!key) return null;
            var found = null;
            Object.keys(profAuto).some(function (n) {
                if (n.toLowerCase() === key) { found = profAuto[n]; return true; }
                return false;
            });
            return found;
        }

        function filterSubjects() {
            var prog = deptSel.value;
            picks.querySelectorAll('.subject-card').forEach(function (card) {
                var box = card.querySelector('input[type="checkbox"]');
                var show = !prog || card.dataset.type === 'minor' || card.dataset.prog === prog || (box && box.checked);
                card.style.display = show ? '' : 'none';
            });
        }

        function setMode(id) {
            var editing = id > 0;
            idInp.value = id;
            titleEl.textContent = editing ? 'Edit professor' : 'Add professor';
            hintEl.textContent = editing
                ? 'Saving updates this existing professor and their classes.'
                : 'Changing the name also updates it in existing classes.';
            submitEl.textContent = editing ? 'Save changes' : '+ Add professor';
        }

        function applyName() {
            var m = lookup(nameInp.value);
            if (!m) {
                if (lastMatch !== null) {
                    emailInp.value = initialEmail;
                    deptSel.value = initialDept;
                    restoreChecks();
                    lastMatch = null;
                }
                setMode(originalId);
                filterSubjects();
                return;
            }

            emailInp.value = m.email || '';
            deptSel.value = m.department || '';
            setMode(m.id || 0);
            lastMatch = m.id || 0;

            if (m.id > 0) {
                boxes.forEach(function (box) {
                    box.checked = m.subjects.indexOf(parseInt(box.value, 10)) !== -1;
                });
            } else {
                restoreChecks();
            }
            filterSubjects();
        }

        nameInp.addEventListener('input', applyName);
        nameInp.addEventListener('change', applyName);
        deptSel.addEventListener('change', filterSubjects);

        // Edit form: show only subjects for the current program.
        filterSubjects();
    }
})();
</script>
</body>
</html>
