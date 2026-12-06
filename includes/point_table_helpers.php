<?php
// includes/point_table_helpers.php
// Shared schema migration, validation, and type constants for point tables.

require_once __DIR__ . '/tournament_helpers.php';

const POINT_TABLE_TYPES = [
    'League Match',
    'Knockout Match',
    'Group Stage',
    'Quarter Final',
    'Semi Final',
    'Final',
];

/**
 * Idempotently ensure point_tables (and tournaments) schema has required columns.
 */
function ensurePointTableSchema(PDO $pdo): void
{
    ensureTournamentSchema($pdo);

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM `point_tables`")->fetchAll(PDO::FETCH_COLUMN);
        $colSet = array_flip($cols);

        if (!isset($colSet['table_type'])) {
            $pdo->exec("ALTER TABLE `point_tables` ADD COLUMN `table_type` VARCHAR(50) NOT NULL DEFAULT 'League Match' AFTER `table_name`");
        }
        $pdo->exec("UPDATE `point_tables` SET `table_type` = 'League Match' WHERE `table_type` IS NULL OR TRIM(`table_type`) = ''");
    } catch (PDOException $e) {
        error_log('ensurePointTableSchema warning: ' . $e->getMessage());
    }
}

/**
 * Validate and normalize point table type.
 */
function validatePointTableType($raw): string
{
    $val = trim((string) $raw);
    if ($val === '') {
        throw new Exception('Please select a point table type.');
    }
    if (!in_array($val, POINT_TABLE_TYPES, true)) {
        throw new Exception('Invalid point table type selected.');
    }
    return $val;
}
