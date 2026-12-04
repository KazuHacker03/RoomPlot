<?php
session_start();
require __DIR__ . '/database/db.php';
require __DIR__ . '/includes/auth.php';

require_admin($pdo);

$tables = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
$download = $_GET['download'] ?? '';

function backup_csv($pdo, $table) {
    $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
    $out = fopen('php://temp', 'r+');
    fwrite($out, "\xEF\xBB\xBF"); // so characters display correctly in Excel
    if ($rows) {
        fputcsv($out, array_keys($rows[0]));
        foreach ($rows as $row) {
            fputcsv($out, array_values($row));
        }
    }
    rewind($out);
    return stream_get_contents($out);
}

function backup_xml($value) {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_XML1, 'UTF-8');
}

if ($download === 'sql') {
    audit_log($pdo, 'backup_sql', count($tables) . ' tables exported');

    header('Content-Type: application/sql; charset=utf-8');
    header('Content-Disposition: attachment; filename="roomplot-backup-' . date('Ymd-His') . '.sql"');

    echo "-- RoomPlot database backup\n-- Generated " . date('c') . "\n\n";
    echo "SET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n\n";

    foreach ($tables as $table) {
        $create = $pdo->query("SHOW CREATE TABLE `$table`")->fetch(PDO::FETCH_ASSOC);
        echo "DROP TABLE IF EXISTS `$table`;\n";
        echo $create['Create Table'] . ";\n\n";

        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as $row) {
            $cols = implode(', ', array_map(fn($c) => "`$c`", array_keys($row)));
            $vals = implode(', ', array_map(
                fn($v) => $v === null ? 'NULL' : $pdo->quote((string)$v),
                array_values($row)
            ));
            echo "INSERT INTO `$table` ($cols) VALUES ($vals);\n";
        }
        echo "\n";
    }

    echo "SET FOREIGN_KEY_CHECKS=1;\n";
    exit;
}

if ($download === 'sheets') {
    audit_log($pdo, 'backup_sheets', count($tables) . ' sheets exported');

    header('Content-Type: application/vnd.ms-excel; charset=utf-8');
    header('Content-Disposition: attachment; filename="roomplot-sheets-' . date('Ymd-His') . '.xls"');

    echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
    echo '<?mso-application progid="Excel.Sheet"?>' . "\n";
    echo '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
        . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">' . "\n";

    foreach ($tables as $table) {
        $sheet = preg_replace('/[\\\\\\/*?:\[\]]/', '_', $table);
        echo '<Worksheet ss:Name="' . backup_xml($sheet) . '"><Table>' . "\n";

        $rows = $pdo->query("SELECT * FROM `$table`")->fetchAll(PDO::FETCH_ASSOC);
        if ($rows) {
            echo '<Row>';
            foreach (array_keys($rows[0]) as $col) {
                echo '<Cell><Data ss:Type="String">' . backup_xml($col) . '</Data></Cell>';
            }
            echo "</Row>\n";

            foreach ($rows as $row) {
                echo '<Row>';
                foreach ($row as $value) {
                    $type = is_int($value) || (is_string($value) && preg_match('/^-?\d+(\.\d+)?$/', $value)) ? 'Number' : 'String';
                    echo '<Cell><Data ss:Type="' . $type . '">' . backup_xml($value ?? '') . '</Data></Cell>';
                }
                echo "</Row>\n";
            }
        }
        echo "</Table></Worksheet>\n";
    }

    echo '</Workbook>';
    exit;
}

if ($download === 'csv' && in_array($_GET['table'] ?? '', $tables, true)) {
    $table = $_GET['table'];
    audit_log($pdo, 'backup_csv', 'Single table exported', $table);

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $table . '-' . date('Ymd-His') . '.csv"');
    echo backup_csv($pdo, $table);
    exit;
}

$counts = [];
foreach ($tables as $table) {
    $counts[$table] = (int)$pdo->query("SELECT COUNT(*) FROM `$table`")->fetchColumn();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" type="image/png" href="images/logo.png">
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Backup &amp; Export – Class Scheduler</title>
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
            <div class="eyebrow">Data safety</div>
            <h1>Backup &amp; Export</h1>
            <p>Download a full SQL backup or one Excel workbook with a sheet per table.</p>
        </div>
    </div>

    <div class="alert alert-info">
        The SQL file includes password hashes and must stay private. Store it somewhere safe.
    </div>

    <section class="card">
        <div class="card-head">
            <div>
                <div class="card-title">Full database</div>
                <div class="card-sub"><?= count($tables) ?> tables · generated on demand</div>
            </div>
        </div>
        <div class="actions">
            <a class="btn btn-primary" href="backup.php?download=sql">Download SQL</a>
            <a class="btn" href="backup.php?download=sheets">Download Excel</a>
        </div>
    </section>

    <section class="card" style="padding:0;">
        <table>
            <thead>
                <tr>
                    <th>Table</th>
                    <th>Rows</th>
                    <th class="text-right">Export</th>
                </tr>
            </thead>
            <tbody>
                <?php foreach ($tables as $table): ?>
                    <tr>
                        <td><strong><?= htmlspecialchars($table) ?></strong></td>
                        <td><?= $counts[$table] ?></td>
                        <td class="text-right">
                            <a class="btn btn-sm" href="backup.php?download=csv&amp;table=<?= urlencode($table) ?>">CSV</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </section>

    <div class="footer">
        <span>Every export is recorded in the Audit Log.</span>
        <span>Database connected · v1.0</span>
    </div>

</main>

<script src="script/app.js" defer></script>
</body>
</html>
