<?php
session_start();
require 'db.php';
require 'auth.php';

require_admin($pdo);

if (empty($_SESSION['csrf'])) {
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
}

$years = ['1', '2', '3', '4'];

function pg_flash($msg, $type) {
    $_SESSION['pg_msg']  = $msg;
    $_SESSION['pg_type'] = $type;
}

// ---------- POST ----------
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($_SESSION['csrf'], $_POST['csrf'] ?? '')) {
        pg_flash('Invalid request. Please try again.', 'error');
    } else {
        $act = $_POST['action'] ?? '';

        // ----- Program: add / edit -----
        if ($act === 'save_program') {
            $id    = (int)($_POST['id'] ?? 0);
            $code  = strtoupper(trim($_POST['code'] ?? ''));
            $name  = trim($_POST['name'] ?? '');
            $chair = trim($_POST['chair'] ?? '');

            $err = '';
            if ($code === '' || strlen($code) > 20) {
                $err = 'Ilagay ang program code (hanggang 20 characters).';
            } elseif ($name === '') {
                $err = 'Ilagay ang buong pangalan ng program.';
            } else {
                $dup = $pdo->prepare('SELECT id FROM programs WHERE code = ? AND id <> ?');
                $dup->execute([$code, $id]);
                if ($dup->fetch()) $err = 'May program na may ganitong code.';
            }

            if ($err !== '') {
                pg_flash($err, 'error');
            } elseif ($id > 0) {
                $old = $pdo->prepare('SELECT code FROM programs WHERE id = ?');
                $old->execute([$id]);
                $oldCode = $old->fetchColumn();

                $pdo->beginTransaction();
                $pdo->prepare('UPDATE programs SET code = ?, name = ?, chair = ? WHERE id = ?')
                    ->execute([$code, $name, $chair, $id]);
                if ($oldCode && $oldCode !== $code) {
                    $pdo->prepare('UPDATE sections SET program_code = ? WHERE program_code = ?')->execute([$code, $oldCode]);
                    $pdo->prepare('UPDATE room_schedules SET program = ? WHERE program = ?')->execute([$code, $oldCode]);
                }
                $pdo->commit();
                pg_flash('Na-update ang program.', 'success');
            } else {
                $pdo->prepare('INSERT INTO programs (code, name, chair) VALUES (?, ?, ?)')
                    ->execute([$code, $name, $chair]);
                pg_flash('Naidagdag ang program.', 'success');
            }
        }

        // ----- Program: delete -----
        if ($act === 'delete_program') {
            $p = $pdo->prepare('SELECT code FROM programs WHERE id = ?');
            $p->execute([(int)($_POST['id'] ?? 0)]);
            $code = $p->fetchColumn();

            if ($code === false) {
                pg_flash('Hindi nahanap ang program.', 'error');
            } else {
                $c = $pdo->prepare('SELECT COUNT(*) FROM room_schedules WHERE program = ?');
                $c->execute([$code]);
                if ((int)$c->fetchColumn() > 0) {
                    pg_flash("Hindi mabubura ang $code. May klase pa ito sa schedule.", 'error');
                } else {
                    $pdo->prepare('DELETE FROM sections WHERE program_code = ?')->execute([$code]);
                    $pdo->prepare('DELETE FROM programs WHERE id = ?')->execute([(int)($_POST['id'] ?? 0)]);
                    pg_flash("Nabura ang $code.", 'success');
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
                pg_flash('Hindi tamang program.', 'error');
            } elseif ($act === 'gen_sections') {
                foreach ($years as $y) {
                    foreach (['A', 'B', 'C', 'D'] as $letter) {
                        $ins->execute([$code, $y, $letter]);
                    }
                }
                pg_flash("Na-generate ang Section A–D sa lahat ng year ng $code.", 'success');
            } elseif (!in_array($year, $years, true) || !preg_match('/^[A-Z]{1,5}$/', $sec)) {
                pg_flash('Pumili ng year at maglagay ng section (letters lang).', 'error');
            } else {
                $ins->execute([$code, $year, $sec]);
                if ($ins->rowCount() > 0) {
                    pg_flash("Naidagdag ang $code $year$sec.", 'success');
                } else {
                    pg_flash('Mayroon na ang section na iyon.', 'error');
                }
            }
        }

        // ----- Section: delete -----
        if ($act === 'delete_section') {
            $s = $pdo->prepare('SELECT * FROM sections WHERE id = ?');
            $s->execute([(int)($_POST['id'] ?? 0)]);
            $row = $s->fetch();

            if (!$row) {
                pg_flash('Hindi nahanap ang section.', 'error');
            } else {
                $c = $pdo->prepare('SELECT COUNT(*) FROM room_schedules WHERE program = ? AND year_level = ? AND section = ?');
                $c->execute([$row['program_code'], $row['year_level'], $row['section_name']]);
                if ((int)$c->fetchColumn() > 0) {
                    pg_flash('Hindi mabubura. May klase pa ang section na ito.', 'error');
                } else {
                    $pdo->prepare('DELETE FROM sections WHERE id = ?')->execute([$row['id']]);
                    pg_flash('Nabura ang section.', 'success');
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
$editId   = (int)($_GET['edit'] ?? 0);
$programs = $pdo->query('SELECT * FROM programs ORDER BY code')->fetchAll();
$allSec   = $pdo->query('SELECT * FROM sections ORDER BY program_code, year_level, section_name')->fetchAll();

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
$pf = $editProg ?: ['id' => 0, 'code' => '', 'name' => '', 'chair' => ''];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Programs &amp; Sections – Class Scheduler</title>
    <link rel="stylesheet" href="admin.css">
    <style>
        .prog-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(380px, 1fr)); gap: 14px; }
        .prog-card { background: #fff; border: 1px solid #ececf1; border-radius: 12px; padding: 16px; }
        .prog-head { display: flex; justify-content: space-between; align-items: center; gap: 10px; }
        .prog-code {
            font-size: 10px; font-weight: 700; color: #9d174d; background: #fce7f3;
            padding: 3px 9px; border-radius: 6px;
        }
        .prog-actions { display: flex; gap: 6px; }
        .prog-name { font-size: 13px; font-weight: 700; margin: 10px 0 2px; }
        .year-row { display: flex; gap: 10px; align-items: flex-start; margin-top: 10px; }
        .year-label { font-size: 11px; color: #6b7280; width: 56px; flex-shrink: 0; padding-top: 5px; }
        .chips { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; }
        .chip {
            display: inline-flex; align-items: center; gap: 4px;
            background: #fdf2f8; color: #9d174d; border: 1px solid #fbcfe8;
            font-size: 10px; font-weight: 600; padding: 4px 4px 4px 9px; border-radius: 6px;
        }
        .chip button {
            border: none; background: transparent; color: #9d174d; cursor: pointer;
            font-size: 12px; line-height: 1; padding: 0 4px;
        }
        .chip button:hover { color: #b91c1c; }
        .prog-foot { display: flex; flex-wrap: wrap; gap: 8px; align-items: center; margin-top: 14px; padding-top: 12px; border-top: 1px dashed #ececf1; }
        .add-sec { display: flex; gap: 6px; align-items: center; }
        .add-sec select, .add-sec input { width: auto; min-width: 90px; }
    </style>
</head>
<body>

<?php include __DIR__ . '/sidebar.php'; ?>

<main class="main">

    <div class="topbar">
        <div class="crumb">Workspace / <span>Programs &amp; Sections</span></div>
        <div class="semester">● First Semester, AY 2025–2026</div>
    </div>

    <div class="head">
        <div>
            <div class="eyebrow">Campus room scheduling</div>
            <h1>Programs &amp; Sections</h1>
            <p>Pamahalaan ang mga program, year level, at section.</p>
        </div>
        <a href="#progForm" class="btn btn-primary">+ Create program</a>
    </div>

    <?php if ($msg): ?>
        <div class="alert alert-<?= $msgType === 'success' ? 'success' : 'error' ?>"><?= htmlspecialchars($msg) ?></div>
    <?php endif; ?>

    <!-- Program form -->
    <section class="card" id="progForm">
        <div class="card-head">
            <div>
                <div class="card-title"><?= $editProg ? 'I-edit ang program' : 'Magdagdag ng program' ?></div>
                <div class="card-sub">Ang code ang ginagamit sa schedule, halimbawa BSEMC.</div>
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
                <label>Program chair</label>
                <input type="text" name="chair" value="<?= htmlspecialchars($pf['chair']) ?>" placeholder="optional">
            </div>
            <div>
                <button type="submit" class="btn btn-primary" style="width:100%;">
                    <?= $editProg ? 'Save changes' : '+ Create program' ?>
                </button>
            </div>
        </form>
    </section>

    <!-- Program cards -->
    <div class="prog-grid">
        <?php if (empty($programs)): ?>
            <div class="card empty" style="grid-column: 1 / -1;">Walang program pa.</div>
        <?php endif; ?>

        <?php foreach ($programs as $p): ?>
            <div class="prog-card">
                <div class="prog-head">
                    <span class="prog-code"><?= htmlspecialchars($p['code']) ?></span>
                    <div class="prog-actions">
                        <a class="btn btn-sm" href="?edit=<?= (int)$p['id'] ?>#progForm">Edit ↗</a>
                        <form method="post" action="programs-sections.php" class="inline"
                              onsubmit="return confirm('Burahin ang program na ito at ang mga section nito?');">
                            <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                            <input type="hidden" name="action" value="delete_program">
                            <input type="hidden" name="id" value="<?= (int)$p['id'] ?>">
                            <button type="submit" class="btn btn-sm btn-reject">Delete</button>
                        </form>
                    </div>
                </div>

                <div class="prog-name"><?= htmlspecialchars($p['name']) ?></div>
                <div class="muted">Program Chair: <?= htmlspecialchars($p['chair'] ?: '—') ?></div>

                <?php foreach ($years as $y): $list = $secBy[$p['code']][$y] ?? []; ?>
                    <div class="year-row">
                        <div class="year-label">Year <?= $y ?></div>
                        <div class="chips">
                            <?php foreach ($list as $s): ?>
                                <span class="chip">
                                    <?= htmlspecialchars($p['code'] . '-' . $y . $s['section_name']) ?>
                                    <form method="post" action="programs-sections.php" class="inline"
                                          onsubmit="return confirm('Burahin ang section na ito?');">
                                        <input type="hidden" name="csrf" value="<?= $_SESSION['csrf'] ?>">
                                        <input type="hidden" name="action" value="delete_section">
                                        <input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
                                        <button type="submit" title="Delete section">×</button>
                                    </form>
                                </span>
                            <?php endforeach; ?>
                            <?php if (empty($list)): ?>
                                <span class="muted">Walang section</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>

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
            </div>
        <?php endforeach; ?>
    </div>

    <div class="footer">
        <span>Programs and sections with classes cannot be deleted.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

</body>
</html>