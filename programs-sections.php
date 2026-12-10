<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin_or_dean($pdo);

$me = current_user($pdo);
$isDean = $me && $me['role'] === 'Dean';

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$years = ['1', '2', '3', '4'];
// Only accounts with the Program Chair role can be assigned as a program chair.
$chairNames = $pdo->query("SELECT full_name FROM users WHERE role = 'Program Chair' ORDER BY full_name")->fetchAll(PDO::FETCH_COLUMN);
$schools = $pdo->query('SELECT code, name FROM schools ORDER BY code')->fetchAll();
$schoolCodes = array_column($schools, 'code');

function pg_flash($msg, $type) {
    $_SESSION['pg_msg']  = $msg;
    $_SESSION['pg_type'] = $type;
}

// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if ($isDean) {
        pg_flash('Deans can view programs and sections but cannot change them.', 'error');
        header('Location: programs-sections.php');
        exit;
    }
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        pg_flash('Invalid request. Please try again.', 'error');
    } else {
        $act = $_POST['action'] ?? '';

        // ----- Program: add / edit -----
        if ($act === 'save_program') {
            $id     = (int)($_POST['id'] ?? 0);
            $code   = strtoupper(trim($_POST['code'] ?? ''));
            $name   = trim($_POST['name'] ?? '');
            $chair  = trim($_POST['chair'] ?? '');
            $school = trim($_POST['school_code'] ?? '');

            $err = '';
            if ($code === '' || strlen($code) > 20) {
                $err = 'Enter the program code (up to 20 characters).';
            } elseif ($name === '') {
                $err = 'Enter the full program name.';
            } elseif (!in_array($school, $schoolCodes, true)) {
                $err = 'Select a school.';
            } elseif ($chair !== '' && !in_array($chair, $chairNames, true)) {
                // Keep the chair already saved on this program editable.
                $cur = $pdo->prepare('SELECT chair FROM programs WHERE id = ?');
                $cur->execute([$id]);
                if ($cur->fetchColumn() !== $chair) {
                    $err = 'Select a program chair account from the list.';
                }
            } else {
                $dup = $pdo->prepare('SELECT id FROM programs WHERE code = ? AND id <> ?');
                $dup->execute([$code, $id]);
                if ($dup->fetch()) $err = 'A program with this code already exists.';
            }

            if ($err !== '') {
                pg_flash($err, 'error');
            } elseif ($id > 0) {
                $old = $pdo->prepare('SELECT code FROM programs WHERE id = ?');
                $old->execute([$id]);
                $oldCode = $old->fetchColumn();

                $pdo->beginTransaction();
                $pdo->prepare('UPDATE programs SET code = ?, name = ?, chair = ?, school_code = ? WHERE id = ?')
                    ->execute([$code, $name, $chair, $school, $id]);
                if ($oldCode && $oldCode !== $code) {
                    $pdo->prepare('UPDATE sections SET program_code = ? WHERE program_code = ?')->execute([$code, $oldCode]);
                    $pdo->prepare('UPDATE room_schedules SET program = ? WHERE program = ?')->execute([$code, $oldCode]);
                }
                $pdo->commit();
                audit_log($pdo, 'program_updated', "School: $school, Chair: $chair", $code);
                pg_flash('Program updated.', 'success');
            } else {
                $pdo->prepare('INSERT INTO programs (code, name, chair, school_code) VALUES (?, ?, ?, ?)')
                    ->execute([$code, $name, $chair, $school]);
                audit_log($pdo, 'program_created', "School: $school, Chair: $chair", $code);
                pg_flash('Program added.', 'success');
            }
        }

        // ----- Program: delete -----
        if ($act === 'delete_program') {
            $p = $pdo->prepare('SELECT code FROM programs WHERE id = ?');
            $p->execute([(int)($_POST['id'] ?? 0)]);
            $code = $p->fetchColumn();

            if ($code === false) {
                pg_flash('Program not found.', 'error');
            } else {
                $c = $pdo->prepare('SELECT COUNT(*) FROM room_schedules WHERE program = ?');
                $c->execute([$code]);
                if ((int)$c->fetchColumn() > 0) {
                    pg_flash("Cannot delete $code. It still has classes in the schedule.", 'error');
                } else {
                    $pdo->prepare('DELETE FROM sections WHERE program_code = ?')->execute([$code]);
                    $pdo->prepare('DELETE FROM programs WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
                    audit_log($pdo, 'program_deleted', 'Program and sections deleted', $code);
                    pg_flash("$code deleted.", 'success');
                }
            }
        }

        // ----- Sections: add single / generate A–D -----
        if ($act === 'add_section' || $act === 'gen_sections') {
            $code = trim($_POST['program_code'] ?? '');
            $year = $_POST['year'] ?? '';
            $sec  = strtoupper(trim($_POST['section'] ?? ''));

            $chk = $pdo->prepare('SELECT COUNT(*) FROM programs WHERE code = ?');
            $chk->execute([$code]);

            $ins = $pdo->prepare('INSERT IGNORE INTO sections (program_code, year_level, section_name) VALUES (?, ?, ?)');

            if ((int)$chk->fetchColumn() === 0) {
                pg_flash('Invalid program.', 'error');
            } elseif ($act === 'gen_sections') {
                foreach ($years as $y) {
                    foreach (['A', 'B', 'C', 'D'] as $letter) {
                        $ins->execute([$code, $y, $letter]);
                    }
                }
                pg_flash("Generated Sections A–D for all year levels of $code.", 'success');
                audit_log($pdo, 'sections_generated', 'Sections A-D for all year levels', $code);
            } elseif (!in_array($year, $years, true) || !preg_match('/^[A-Z]{1,5}$/', $sec)) {
                pg_flash('Select a year level and enter a section (letters only).', 'error');
            } else {
                $ins->execute([$code, $year, $sec]);
                if ($ins->rowCount() > 0) {
                    audit_log($pdo, 'section_created', "Year $year", "$code $year$sec");
                    pg_flash("Added $code $year$sec.", 'success');
                } else {
                    pg_flash('That section already exists.', 'error');
                }
            }
        }

        // ----- Section: delete -----
        if ($act === 'delete_section') {
            $s = $pdo->prepare('SELECT * FROM sections WHERE id = ?');
            $s->execute([(int)($_POST['id'] ?? 0)]);
            $row = $s->fetch();

            if (!$row) {
                pg_flash('Section not found.', 'error');
            } else {
                $c = $pdo->prepare('SELECT COUNT(*) FROM room_schedules WHERE program = ? AND year_level = ? AND section = ?');
                $c->execute([$row['program_code'], $row['year_level'], $row['section_name']]);
                if ((int)$c->fetchColumn() > 0) {
                    pg_flash('Cannot delete. This section still has classes.', 'error');
                } else {
                    $pdo->prepare('DELETE FROM sections WHERE id = ?')->execute([$row['id']]);
                    audit_log($pdo, 'section_deleted', 'Section deleted', $row['program_code'] . ' ' . $row['year_level'] . $row['section_name']);
                    pg_flash('Section deleted.', 'success');
                }
            }
        }
    }

    header('Location: programs-sections.php');
    exit;
}

// ---------- Flash ----------
$msg     = $_SESSION['pg_msg']  ?? '';
$msgType = $_SESSION['pg_type'] ?? '';
unset($_SESSION['pg_msg'], $_SESSION['pg_type']);

// ---------- Data ----------
$editId   = $isDean ? 0 : (int)($_GET['edit'] ?? 0);
if ($isDean) {
    $st = $pdo->prepare(
        'SELECT p.*, s.name AS school_name
         FROM programs p LEFT JOIN schools s ON s.code = p.school_code
         WHERE p.school_code = ? ORDER BY p.code'
    );
    $st->execute([$me['school_code']]);
    $programs = $st->fetchAll();
} else {
    $programs = $pdo->query(
        'SELECT p.*, s.name AS school_name
         FROM programs p LEFT JOIN schools s ON s.code = p.school_code
         ORDER BY s.code, p.code'
    )->fetchAll();
}

if ($isDean) {
    $codes = array_column($programs, 'code');
    if ($codes) {
        $in = implode(',', array_fill(0, count($codes), '?'));
        $st = $pdo->prepare("SELECT * FROM sections WHERE program_code IN ($in) ORDER BY program_code, year_level, section_name");
        $st->execute($codes);
        $allSec = $st->fetchAll();
    } else {
        $allSec = [];
    }
} else {
    $allSec = $pdo->query('SELECT * FROM sections ORDER BY program_code, year_level, section_name')->fetchAll();
}

$secBy = [];
foreach ($allSec as $s) {
    $secBy[$s['program_code']][$s['year_level']][] = $s;
}

$editProg = null;
if ($editId > 0) {
    $e = $pdo->prepare('SELECT * FROM programs WHERE id = ?');
    $e->execute([$editId]);
    $editProg = $e->fetch() ?: null;
}
$pf = $editProg ?: ['id' => 0, 'code' => '', 'name' => '', 'chair' => '', 'school_code' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Programs &amp; Sections – Class Scheduler</title>
    <link rel="stylesheet" href="style/admin.css">
    
<link rel="stylesheet" href="style/programs-sections.css">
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
            <h1>Programs &amp; Sections</h1>
            <p><?= $isDean ? 'View programs, sections, and program chairs under ' . htmlspecialchars($me['school_code']) . '.' : 'Manage programs, year levels, and sections.' ?></p>
        </div>
        <?php if (!$isDean): ?>
        <a href="#progForm" class="btn btn-primary">+ Create program</a>
        <?php endif; ?>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <?php if (!$isDean): ?>
    <!-- Program form -->
    <section class="card" id="progForm">
        <div class="card-head">
            <div>
                <div class="card-title"><?= $editProg ? 'Edit program' : 'Add program' ?></div>
                <div class="card-sub">The code is used in the schedule, for example BSEMC.</div>
            </div>
            <?php if ($editProg): ?><a class="btn btn-sm" href="programs-sections.php">Cancel edit</a><?php endif; ?>
        </div>

        <form method="post" action="programs-sections.php" class="form-grid">
            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
            <input type="hidden" name="action" value="save_program">
            <input type="hidden" name="id" value="<?= (int)$pf['id'] ?>">

            <div>
                <label>Program code</label>
                <input type="text" name="code" maxlength="20" value="<?= htmlspecialchars($pf['code']) ?>" placeholder="e.g. BSIT" required>
            </div>
            <div class="full">
                <label>Program name</label>
                <input type="text" name="name" value="<?= htmlspecialchars($pf['name']) ?>" placeholder="Bachelor of Science in ..." required>
            </div>
            <div>
                <label>School</label>
                <select name="school_code" required>
                    <option value="">Select school</option>
                    <?php foreach ($schools as $sc): ?>
                        <option value="<?= htmlspecialchars($sc['code']) ?>"
                                <?= $pf['school_code'] === $sc['code'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($sc['code'] . ' — ' . $sc['name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label>Program chair</label>
                <input type="text" name="chair" list="chairList" autocomplete="off"
                       value="<?= htmlspecialchars($pf['chair']) ?>" placeholder="Search a program chair">
                <datalist id="chairList">
                    <?php foreach ($chairNames as $pn): ?>
                        <option value="<?= htmlspecialchars($pn) ?>">
                    <?php endforeach; ?>
                </datalist>
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $editProg ? 'Save changes' : '+ Create program' ?>
                </button>
            </div>
        </form>
    </section>
    <?php endif; ?>

    <!-- Program cards -->
    <div class="prog-grid">
        <?php if (empty($programs)): ?>
            <div class="card empty" style="grid-column: 1 / -1;">No programs yet.</div>
        <?php endif; ?>

        <?php foreach ($programs as $p): ?>
            <div class="prog-card">
                <div class="prog-head">
                    <span class="prog-code"><?= htmlspecialchars($p['code']) ?></span>
                    <?php if (!$isDean): ?>
                    <div class="prog-actions">
                        <a class="btn btn-sm" href="?edit=<?= (int)$p['id'] ?>#progForm">Edit ↗</a>
                        <form method="post" action="programs-sections.php" class="inline"
                              data-confirm="Delete this program and its sections?">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                            <input type="hidden" name="action" value="delete_program">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-reject">Delete</button>
                        </form>
                    </div>
                    <?php endif; ?>
                </div>

                <div class="prog-name"><?= htmlspecialchars($p['name']) ?></div>
                <div class="muted">School: <?= htmlspecialchars(($p['school_code'] ?: '—') . ' — ' . ($p['school_name'] ?: 'Unassigned')) ?></div>
                <div class="muted">Program Chair: <?= htmlspecialchars($p['chair'] ?: '—') ?></div>

                <?php foreach ($years as $y): $list = $secBy[$p['code']][$y] ?? []; ?>
                    <div class="year-row">
                        <div class="year-label">Year <?= $y ?></div>
                        <div class="chips">
                            <?php foreach ($list as $s): ?>
                                <span class="chip">
                                    <?= htmlspecialchars($p['code'] . '-' . $y . $s['section_name']) ?>
                                    <?php if (!$isDean): ?>
                                    <form method="post" action="programs-sections.php" class="inline"
                                          data-confirm="Delete this section?">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="delete_section">
                                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" title="Delete section">×</button>
                                    </form>
                                    <?php endif; ?>
                                </span>
                            <?php endforeach; ?>
                            <?php if (empty($list)): ?>
                                <span class="muted">No sections</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php if (!$isDean): ?>
                <div class="prog-foot">
                    <form method="post" action="programs-sections.php" class="add-sec">
                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <input type="hidden" name="action" value="add_section">
                        <input type="hidden" name="program_code" value="<?= htmlspecialchars($p['code']) ?>">
                        <select name="year">
                            <?php foreach ($years as $y): ?>
                                <option value="<?= $y ?>">Year <?= $y ?></option>
                            <?php endforeach; ?>
                        </select>
                        <input type="text" name="section" maxlength="5" placeholder="Section" required>
                        <button type="submit" class="btn btn-sm">+ Section</button>
                    </form>
                    <form method="post" action="programs-sections.php" class="inline">
                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                        <input type="hidden" name="action" value="gen_sections">
                        <input type="hidden" name="program_code" value="<?= htmlspecialchars($p['code']) ?>">
                        <button type="submit" class="btn btn-sm">Generate A–D (Year 1–4)</button>
                    </form>
                </div>
                <?php endif; ?>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="footer">
        <span><?= $isDean ? 'View only. Ask the administrator to make changes.' : 'Programs and sections with classes cannot be deleted.' ?></span>
    </div>

</main>

<script src="script/app.js" defer></script>
</body>
</html>