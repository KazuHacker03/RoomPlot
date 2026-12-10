<?php
// One-time additive migration: add subjects.subject_type and subjects.hours.
// Safe to run more than once; it never drops data.

require __DIR__ . '/db.php';
require __DIR__ . '/../includes/auth.php';

try {
    ensure_subject_columns($pdo);
    echo "Subject type and hours migration complete.\n";
} catch (Throwable $e) {
    fwrite(STDERR, 'Migration failed: ' . $e->getMessage() . "\n");
    exit(1);
}
