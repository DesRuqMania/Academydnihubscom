<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/php/database.php';

$source = $argv[1] ?? dirname(__DIR__) . '/data/academy.db';
if (!is_file($source)) {
    fwrite(STDERR, "SQLite source database not found: {$source}\n");
    exit(1);
}
if (!extension_loaded('pdo_sqlite')) {
    fwrite(STDERR, "The PDO_SQLITE extension is required for this one-time import.\n");
    exit(1);
}
$sqlite = new PDO('sqlite:' . $source, null, null, [PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]);
$schema = dirname(__DIR__) . '/database/schema.sql';
$pdo = db();
foreach (explode(';', (string)file_get_contents($schema)) as $statement) {
    if (trim($statement) !== '') $pdo->exec($statement);
}
$tables = [
    'users', 'categories', 'courses', 'modules', 'lessons', 'questions',
    'sessions', 'reset_tokens', 'attempts', 'enrolments', 'progress', 'certificates',
    'badges', 'activity', 'settings', 'jobs', 'alumni_skills', 'job_applications',
    'job_application_skills',
];
$pdo->beginTransaction();
$autoIncrementTables = [];
try {
    foreach ($tables as $table) {
        $exists = $sqlite->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name=" . $sqlite->quote($table))->fetchColumn();
        if (!$exists) {
            continue;
        }
        $columns = $sqlite->query('PRAGMA table_info("' . $table . '")')->fetchAll();
        $names = array_column($columns, 'name');
        $targetColumns = [];
        foreach ($names as $column) {
            $present = query(
                "SELECT 1 FROM information_schema.columns WHERE table_schema = DATABASE()
                 AND table_name = :table AND column_name = :column",
                ['table' => $table, 'column' => $column]
            )->fetchColumn();
            if ($present && !($table === 'lessons' && $column === 'final_assessment_course_id')) {
                $targetColumns[] = $column;
            }
        }
        if (!$targetColumns) {
            continue;
        }
        $quoted = implode(', ', array_map(static fn(string $column): string => '`' . str_replace('`', '``', $column) . '`', $targetColumns));
        $insertSql = "INSERT IGNORE INTO `{$table}` ({$quoted}) VALUES (" . implode(', ', array_fill(0, count($targetColumns), '?')) . ')';
        if ($table === 'settings') {
            $insertSql = "INSERT INTO `{$table}` ({$quoted}) VALUES (" . implode(', ', array_fill(0, count($targetColumns), '?')) . ')
                ON DUPLICATE KEY UPDATE `value` = VALUES(`value`)';
        }
        $insert = $pdo->prepare($insertSql);
        foreach ($sqlite->query('SELECT * FROM "' . $table . '"') as $row) {
            $values = [];
            foreach ($targetColumns as $column) {
                $value = $row[$column];
                if (in_array($column, ['options', 'draft', 'answers'], true) && is_string($value) && $value !== '') {
                    json_decode($value);
                    if (json_last_error() !== JSON_ERROR_NONE) {
                        $value = '{}';
                    }
                }
                $values[] = $value;
            }
            $insert->execute($values);
        }
        if (in_array('id', $names, true)) {
            $autoIncrementTables[] = $table;
        }
    }
    $pdo->commit();
    foreach ($autoIncrementTables as $table) {
        $nextId = (int)$pdo->query("SELECT COALESCE(MAX(id), 0) + 1 FROM `{$table}`")->fetchColumn();
        $pdo->exec("ALTER TABLE `{$table}` AUTO_INCREMENT = " . max(1, $nextId));
    }
    fwrite(STDOUT, "SQLite data imported from {$source}.\n");
} catch (Throwable $error) {
    if ($pdo->inTransaction()) $pdo->rollBack();
    throw $error;
}

