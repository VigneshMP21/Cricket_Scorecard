<?php
// includes/match_helpers.php
// Shared schema migration, query, and tournament/point-table resolution helpers for matches.

require_once __DIR__ . '/point_table_helpers.php';

/**
 * Idempotently ensure matches (and upstream point_tables/tournaments) schema is up to date.
 */
function ensureMatchSchema(PDO $pdo): void
{
    ensurePointTableSchema($pdo);

    try {
        $cols = $pdo->query("SHOW COLUMNS FROM `matches`")->fetchAll(PDO::FETCH_COLUMN);
        $colSet = array_flip($cols);

        if (!isset($colSet['point_table_id'])) {
            $pdo->exec("ALTER TABLE `matches` ADD COLUMN `point_table_id` INT NULL DEFAULT NULL AFTER `tournament_id`");
        }

        $idxCheck = $pdo->query("SHOW INDEX FROM `matches` WHERE Key_name = 'idx_matches_point_table_id'")->fetchAll(PDO::FETCH_ASSOC);
        if (empty($idxCheck)) {
            $pdo->exec("ALTER TABLE `matches` ADD KEY `idx_matches_point_table_id` (`point_table_id`)");
        }

        $matchTypeCol = $pdo->query("SHOW COLUMNS FROM `matches` LIKE 'match_type'")->fetch(PDO::FETCH_ASSOC);
        if ($matchTypeCol && stripos((string) ($matchTypeCol['Type'] ?? ''), 'enum(') === 0) {
            $pdo->exec("ALTER TABLE `matches` MODIFY COLUMN `match_type` VARCHAR(50) NOT NULL DEFAULT 'League'");
        }
    } catch (PDOException $e) {
        error_log('ensureMatchSchema warning: ' . $e->getMessage());
    }
}

/**
 * Fetch tournaments for match create/edit forms.
 */
function fetchMatchFormTournaments(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("SELECT id, tournament_name, tournament_year FROM tournaments ORDER BY tournament_name ASC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
        }
        return $rows;
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Fetch all point tables with normalized integer IDs for tournament-scoped filtering.
 */
function fetchMatchFormPointTables(PDO $pdo): array
{
    try {
        $stmt = $pdo->query("SELECT id, table_name, table_type, tournament_id FROM point_tables ORDER BY table_name ASC");
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($rows as &$row) {
            $row['id'] = (int) $row['id'];
            $row['tournament_id'] = ($row['tournament_id'] !== null && $row['tournament_id'] !== '')
                ? (int) $row['tournament_id']
                : null;
            $row['table_type'] = trim((string) ($row['table_type'] ?? ''));
        }
        return $rows;
    } catch (PDOException $e) {
        return [];
    }
}

/**
 * Map a desired match_type value safely against the current matches.match_type column definition.
 */
function resolveMatchTypeForStorage(PDO $pdo, string $desiredType): string
{
    $clean = trim($desiredType);
    if ($clean === '') {
        $clean = 'League';
    }

    try {
        $col = $pdo->query("SHOW COLUMNS FROM `matches` LIKE 'match_type'")->fetch(PDO::FETCH_ASSOC);
        $colType = (string) ($col['Type'] ?? '');
        if ($colType !== '' && stripos($colType, 'enum(') === 0) {
            if (preg_match_all("/'((?:[^'\\\\]|\\\\.)*)'/", $colType, $m)) {
                $allowed = array_map(static fn($v) => str_replace("\\'", "'", $v), $m[1]);
                foreach ($allowed as $opt) {
                    if (strcasecmp($opt, $clean) === 0) {
                        return $opt;
                    }
                }
                $fallbackMap = [
                    'League Match' => 'League',
                    'Group Stage' => 'League',
                    'Knockout Match' => 'League',
                ];
                $mapped = $fallbackMap[$clean] ?? 'League';
                if (in_array($mapped, $allowed, true)) {
                    return $mapped;
                }
                if (!empty($allowed)) {
                    return $allowed[0];
                }
            }
        }
    } catch (PDOException $e) {
        error_log('resolveMatchTypeForStorage warning: ' . $e->getMessage());
    }

    return function_exists('mb_substr') ? mb_substr($clean, 0, 50) : substr($clean, 0, 50);
}

/**
 * Validate tournament + optional point table pairing and derive safe match_type.
 *
 * @return array{tournament_id: ?int, point_table_id: ?int, match_type: string}
 */
function validateAndResolveMatchSelection(PDO $pdo, $rawTournamentId, $rawPointTableId, ?string $existingMatchType = null): array
{
    $tournamentId = ($rawTournamentId !== null && $rawTournamentId !== '') ? (int) $rawTournamentId : null;
    if ($tournamentId !== null && $tournamentId <= 0) {
        $tournamentId = null;
    }

    if ($tournamentId !== null) {
        $tStmt = $pdo->prepare("SELECT id FROM tournaments WHERE id = ?");
        $tStmt->execute([$tournamentId]);
        if (!$tStmt->fetchColumn()) {
            throw new Exception("Selected tournament does not exist.");
        }
    }

    $pointTableId = ($rawPointTableId !== null && $rawPointTableId !== '') ? (int) $rawPointTableId : null;
    if ($pointTableId !== null && $pointTableId <= 0) {
        $pointTableId = null;
    }

    $selectedPointTable = null;
    if ($pointTableId !== null) {
        $ptStmt = $pdo->prepare("SELECT id, tournament_id, table_name, table_type FROM point_tables WHERE id = ?");
        $ptStmt->execute([$pointTableId]);
        $selectedPointTable = $ptStmt->fetch(PDO::FETCH_ASSOC);

        if (!$selectedPointTable) {
            throw new Exception("Selected point table does not exist.");
        }

        $ptTournamentId = ($selectedPointTable['tournament_id'] !== null && $selectedPointTable['tournament_id'] !== '')
            ? (int) $selectedPointTable['tournament_id']
            : null;

        if ($tournamentId === null || $ptTournamentId !== $tournamentId) {
            throw new Exception("Selected point table does not belong to the chosen tournament.");
        }
    }

    if ($selectedPointTable !== null) {
        $desiredMatchType = trim((string) ($selectedPointTable['table_type'] ?? '')) ?: 'League';
    } elseif ($tournamentId !== null) {
        $existingClean = trim((string) ($existingMatchType ?? ''));
        $desiredMatchType = ($existingClean !== '' && strcasecmp($existingClean, 'Friendly') !== 0)
            ? $existingClean
            : 'League';
    } else {
        $desiredMatchType = 'Friendly';
    }

    return [
        'tournament_id' => $tournamentId,
        'point_table_id' => $pointTableId,
        'match_type' => resolveMatchTypeForStorage($pdo, $desiredMatchType),
    ];
}
