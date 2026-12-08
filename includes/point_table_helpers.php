<?php
// includes/point_table_helpers.php
// Shared schema migration, validation, matching, team selection, and standings helpers for point tables.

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
 * Idempotently ensure point_tables, matches.point_table_id, and tournaments schema columns exist.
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

        $matchCols = $pdo->query("SHOW COLUMNS FROM `matches`")->fetchAll(PDO::FETCH_COLUMN);
        $matchColSet = array_flip($matchCols);
        if (!isset($matchColSet['point_table_id'])) {
            $pdo->exec("ALTER TABLE `matches` ADD COLUMN `point_table_id` INT NULL DEFAULT NULL AFTER `tournament_id`");
        }

        $idxCheck = $pdo->query("SHOW INDEX FROM `matches` WHERE Key_name = 'idx_matches_point_table_id'")->fetchAll(PDO::FETCH_ASSOC);
        if (empty($idxCheck)) {
            $pdo->exec("ALTER TABLE `matches` ADD KEY `idx_matches_point_table_id` (`point_table_id`)");
        }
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

/**
 * Normalize either point_tables.table_type or matches.match_type to its canonical stage label.
 */
function normalizePointTableTypeCanonical(?string $rawType): string
{
    $trimmed = trim((string) ($rawType ?? ''));
    $lower = strtolower($trimmed);

    switch ($lower) {
        case '':
        case 'league':
        case 'league match':
            return 'League Match';
        case 'knockout':
        case 'knockout match':
            return 'Knockout Match';
        case 'group stage':
            return 'Group Stage';
        case 'quarter final':
        case 'quarter-final':
        case 'quarterfinal':
            return 'Quarter Final';
        case 'semi final':
        case 'semi-final':
        case 'semifinal':
            return 'Semi Final';
        case 'final':
            return 'Final';
        case 'friendly':
            return 'Friendly';
        default:
            return $trimmed;
    }
}

/**
 * Return lowercase matches.match_type values corresponding to a given point table type.
 *
 * @return string[]
 */
function getMatchTypesForPointTableType(?string $tableType): array
{
    $canonical = normalizePointTableTypeCanonical($tableType);

    switch ($canonical) {
        case 'League Match':
            return ['league', 'league match'];
        case 'Knockout Match':
            return ['knockout match', 'knockout'];
        case 'Group Stage':
            return ['group stage'];
        case 'Quarter Final':
            return ['quarter final', 'quarter-final', 'quarterfinal'];
        case 'Semi Final':
            return ['semi final', 'semi-final', 'semifinal'];
        case 'Final':
            return ['final'];
        default:
            return [strtolower($canonical)];
    }
}

/**
 * Return lowercase point_tables.table_type values associated with a matches.match_type.
 * Returns an empty array for standalone/friendly matches that must not affect any point table.
 *
 * @return string[]
 */
function getPointTableTypesForMatchType(?string $matchType): array
{
    $canonical = normalizePointTableTypeCanonical($matchType);
    if (strcasecmp($canonical, 'Friendly') === 0) {
        return [];
    }

    switch ($canonical) {
        case 'League Match':
            return ['league match', 'league'];
        case 'Knockout Match':
            return ['knockout match', 'knockout'];
        case 'Group Stage':
            return ['group stage'];
        case 'Quarter Final':
            return ['quarter final', 'quarter-final', 'quarterfinal'];
        case 'Semi Final':
            return ['semi final', 'semi-final', 'semifinal'];
        case 'Final':
            return ['final'];
        default:
            return [strtolower($canonical)];
    }
}

/**
 * Build a correlated SQL WHERE condition linking a point_tables row alias to a matches row alias.
 * Enforces point_table_id compatibility, tournament scoping, canonical Match Type <-> Table Type matching,
 * and participation of BOTH match teams in that point table.
 */
function buildCorrelatedPointTableMatchWhereSql(string $ptAlias = 'pt', string $matchAlias = 'm'): string
{
    $matchTypeNorm = "LOWER(TRIM(COALESCE(NULLIF($matchAlias.match_type, ''), 'League')))";
    $tableTypeNorm = "LOWER(TRIM(COALESCE(NULLIF($ptAlias.table_type, ''), 'League Match')))";

    return "(
        (
            ($matchAlias.point_table_id IS NOT NULL AND $matchAlias.point_table_id = $ptAlias.id
             AND ($matchAlias.tournament_id IS NULL OR $matchAlias.tournament_id = 0 OR $ptAlias.tournament_id IS NULL OR $ptAlias.tournament_id = 0 OR $matchAlias.tournament_id = $ptAlias.tournament_id))
            OR (
                $matchAlias.point_table_id IS NULL
                AND (
                    ($ptAlias.tournament_id IS NOT NULL AND $ptAlias.tournament_id > 0 AND $matchAlias.tournament_id = $ptAlias.tournament_id)
                    OR (($ptAlias.tournament_id IS NULL OR $ptAlias.tournament_id = 0) AND ($matchAlias.tournament_id IS NULL OR $matchAlias.tournament_id = 0))
                )
            )
        )
        AND (
            $matchTypeNorm = $tableTypeNorm
            OR ($matchTypeNorm IN ('league', 'league match') AND $tableTypeNorm IN ('league', 'league match'))
            OR ($matchTypeNorm IN ('knockout', 'knockout match') AND $tableTypeNorm IN ('knockout', 'knockout match'))
            OR ($matchTypeNorm IN ('quarter final', 'quarter-final', 'quarterfinal') AND $tableTypeNorm IN ('quarter final', 'quarter-final', 'quarterfinal'))
            OR ($matchTypeNorm IN ('semi final', 'semi-final', 'semifinal') AND $tableTypeNorm IN ('semi final', 'semi-final', 'semifinal'))
        )
        AND EXISTS (
            SELECT 1 FROM point_table_entries pte_m1
            WHERE pte_m1.point_table_id = $ptAlias.id AND pte_m1.team_id = $matchAlias.team1_id
        )
        AND EXISTS (
            SELECT 1 FROM point_table_entries pte_m2
            WHERE pte_m2.point_table_id = $ptAlias.id AND pte_m2.team_id = $matchAlias.team2_id
        )
    )";
}

/**
 * Build a parameterized SQL WHERE condition + bound parameter list for matches belonging to a loaded $table row.
 *
 * @return array{sql: string, params: array}
 */
function buildPointTableMatchFilterClause(array $table, string $matchAlias = 'm'): array
{
    $tableId = (int) ($table['id'] ?? 0);
    $tournamentId = !empty($table['tournament_id']) ? (int) $table['tournament_id'] : 0;
    $allowedMatchTypes = getMatchTypesForPointTableType($table['table_type'] ?? 'League Match');
    $typePlaceholders = implode(',', array_fill(0, count($allowedMatchTypes), '?'));

    $params = [$tableId];
    if ($tournamentId > 0) {
        $linkedTournamentGuard = "($matchAlias.tournament_id IS NULL OR $matchAlias.tournament_id = 0 OR $matchAlias.tournament_id = ?)";
        $params[] = $tournamentId;
        $unlinkedTournamentSql = "$matchAlias.tournament_id = ?";
        $params[] = $tournamentId;
    } else {
        $linkedTournamentGuard = '1=1';
        $unlinkedTournamentSql = "($matchAlias.tournament_id IS NULL OR $matchAlias.tournament_id = 0)";
    }

    foreach ($allowedMatchTypes as $mt) {
        $params[] = $mt;
    }
    $params[] = $tableId;
    $params[] = $tableId;

    $sql = "(
        (
            ($matchAlias.point_table_id IS NOT NULL AND $matchAlias.point_table_id = ? AND $linkedTournamentGuard)
            OR ($matchAlias.point_table_id IS NULL AND $unlinkedTournamentSql)
        )
        AND LOWER(TRIM(COALESCE(NULLIF($matchAlias.match_type, ''), 'League'))) IN ($typePlaceholders)
        AND EXISTS (
            SELECT 1 FROM point_table_entries pte_m1
            WHERE pte_m1.point_table_id = ? AND pte_m1.team_id = $matchAlias.team1_id
        )
        AND EXISTS (
            SELECT 1 FROM point_table_entries pte_m2
            WHERE pte_m2.point_table_id = ? AND pte_m2.team_id = $matchAlias.team2_id
        )
    )";

    return [
        'sql' => $sql,
        'params' => $params,
    ];
}

/**
 * Fetch all existing teams for Point Table creation or editing without hiding teams
 * that already participate in previously created point tables.
 */
function fetchSelectableTeamsForPointTable(PDO $pdo): array
{
    $stmt = $pdo->query("
        SELECT t.id, t.team_name, t.team_logo, t.team_code,
               COUNT(DISTINCT pte.point_table_id) AS assigned_table_count
        FROM teams t
        LEFT JOIN point_table_entries pte ON t.id = pte.team_id
        GROUP BY t.id, t.team_name, t.team_logo, t.team_code
        ORDER BY t.team_name ASC
    ");
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['assigned_table_count'] = (int) ($row['assigned_table_count'] ?? 0);
    }
    return $rows;
}

/**
 * Validate, deduplicate, and verify submitted team IDs against existing rows in `teams`.
 *
 * @return int[]
 */
function sanitizeAndValidateSelectedTeamIds(PDO $pdo, array $rawTeamIds): array
{
    $teamIds = array_values(array_unique(array_filter(
        array_map('intval', $rawTeamIds),
        static fn(int $id): bool => $id > 0
    )));

    if (count($teamIds) < 2) {
        throw new Exception('Please select at least 2 teams.');
    }

    $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
    $stmt = $pdo->prepare("SELECT id FROM teams WHERE id IN ($placeholders)");
    $stmt->execute($teamIds);
    $existingIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    if (count($existingIds) !== count($teamIds)) {
        throw new Exception('One or more selected teams do not exist.');
    }

    return $teamIds;
}

/**
 * Identify the matching Point Table ID for a scheduled/edited match using Tournament,
 * Match Type, and participating Teams.
 */
function resolvePointTableIdForMatch(PDO $pdo, ?int $tournamentId, string $matchType, int $team1Id, int $team2Id): ?int
{
    $tableTypes = getPointTableTypesForMatchType($matchType);
    if (empty($tableTypes) || $team1Id <= 0 || $team2Id <= 0) {
        return null;
    }

    $typePlaceholders = implode(',', array_fill(0, count($tableTypes), '?'));
    $baseWhere = "
        LOWER(TRIM(COALESCE(NULLIF(pt.table_type, ''), 'League Match'))) IN ($typePlaceholders)
        AND EXISTS (
            SELECT 1 FROM point_table_entries pte1
            WHERE pte1.point_table_id = pt.id AND pte1.team_id = ?
        )
        AND EXISTS (
            SELECT 1 FROM point_table_entries pte2
            WHERE pte2.point_table_id = pt.id AND pte2.team_id = ?
        )
    ";

    if ($tournamentId !== null && $tournamentId > 0) {
        $params = array_merge([$tournamentId], $tableTypes, [$team1Id, $team2Id]);
        $stmt = $pdo->prepare("
            SELECT pt.id
            FROM point_tables pt
            WHERE pt.tournament_id = ?
            AND $baseWhere
            ORDER BY pt.created_at DESC, pt.id DESC
            LIMIT 1
        ");
        $stmt->execute($params);
        $resolvedId = $stmt->fetchColumn();
        return $resolvedId !== false ? (int) $resolvedId : null;
    }

    // No tournament explicitly selected: check general (tournament-less) point tables first
    $paramsNoTour = array_merge($tableTypes, [$team1Id, $team2Id]);
    $stmtNoTour = $pdo->prepare("
        SELECT pt.id
        FROM point_tables pt
        WHERE (pt.tournament_id IS NULL OR pt.tournament_id = 0)
        AND $baseWhere
        ORDER BY pt.created_at DESC, pt.id DESC
        LIMIT 1
    ");
    $stmtNoTour->execute($paramsNoTour);
    $noTourId = $stmtNoTour->fetchColumn();
    if ($noTourId !== false) {
        return (int) $noTourId;
    }

    // Fallback when admin creates a match by Match Type + Teams without selecting a Tournament:
    // link only if there is a single unambiguous matching Point Table for that Match Type & Team pair
    $stmtAny = $pdo->prepare("
        SELECT pt.id
        FROM point_tables pt
        WHERE $baseWhere
        ORDER BY pt.created_at DESC, pt.id DESC
        LIMIT 2
    ");
    $stmtAny->execute($paramsNoTour);
    $matchingIds = $stmtAny->fetchAll(PDO::FETCH_COLUMN);

    return count($matchingIds) === 1 ? (int) $matchingIds[0] : null;
}

/**
 * Clear stale matches.point_table_id references when a Point Table's tournament, type, or teams change.
 */
function clearStalePointTableLinksForTable(PDO $pdo, int $tableId): void
{
    $stmt = $pdo->prepare('SELECT id, tournament_id, table_type FROM point_tables WHERE id = ?');
    $stmt->execute([$tableId]);
    $table = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$table) {
        return;
    }

    $filter = buildPointTableMatchFilterClause($table, 'matches');
    $sql = "UPDATE matches SET point_table_id = NULL WHERE matches.point_table_id = ? AND NOT COALESCE({$filter['sql']}, 0)";
    $params = array_merge([$tableId], $filter['params']);
    $pdo->prepare($sql)->execute($params);
}

/**
 * Compute independent standings, NRR, and optional detailed match history for a Point Table.
 * Only matches matching the table's Match Type (table_type), Tournament, and Team Membership are counted.
 */
function computePointTableStandings(PDO $pdo, array $table, array $teams, bool $includeHistory = false): array
{
    $filter = buildPointTableMatchFilterClause($table, 'm');
    $winPoints = (int) ($table['win_points'] ?? 2);
    $drawPoints = (int) ($table['draw_points'] ?? 1);
    $lossPoints = (int) ($table['loss_points'] ?? 0);
    $nrPoints = (int) ($table['nr_points'] ?? 1);
    $tableData = [];

    $teamIdSet = [];
    foreach ($teams as $t) {
        $teamIdSet[(int) $t['id']] = true;
    }

    foreach ($teams as $team) {
        $teamId = (int) $team['id'];
        $sql = "
            SELECT m.id, m.team1_id, m.team2_id, m.winner_id, m.result, m.match_date, m.match_time, m.match_type, m.status,
                   t1.team_name as t1_name, t1.team_logo as t1_logo,
                   t2.team_name as t2_name, t2.team_logo as t2_logo
            FROM matches m
            JOIN teams t1 ON m.team1_id = t1.id
            JOIN teams t2 ON m.team2_id = t2.id
            WHERE {$filter['sql']}
            AND (m.team1_id = ? OR m.team2_id = ?)
            ORDER BY m.match_date ASC, m.match_time ASC
        ";
        $stmt = $pdo->prepare($sql);
        $stmt->execute(array_merge($filter['params'], [$teamId, $teamId]));
        $teamMatchesAll = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Defense-in-depth check that both opponents belong to this point table
        $teamMatchesAll = array_values(array_filter(
            $teamMatchesAll,
            static fn(array $tm): bool => isset($teamIdSet[(int) $tm['team1_id']], $teamIdSet[(int) $tm['team2_id']])
        ));

        $matchesPlayed = 0;
        $won = 0;
        $lost = 0;
        $draw = 0;
        $nr = 0;
        $detailedHistory = [];
        $completedMatchIds = [];

        foreach ($teamMatchesAll as $tm) {
            if ($tm['status'] === 'completed') {
                $matchesPlayed++;
                $completedMatchIds[] = (int) $tm['id'];

                if ($tm['result'] === 'tie' || $tm['result'] === 'draw') {
                    $draw++;
                } elseif ((int) ($tm['winner_id'] ?? 0) === $teamId && $tm['winner_id'] !== null) {
                    $won++;
                } elseif ($tm['winner_id'] !== null) {
                    $lost++;
                } else {
                    $nr++;
                }
            }

            if ($includeHistory) {
                $isTeam1 = ((int) $tm['team1_id'] === $teamId);
                $opponentName = $isTeam1 ? $tm['t2_name'] : $tm['t1_name'];
                $opponentLogo = $isTeam1 ? $tm['t2_logo'] : $tm['t1_logo'];
                $resultText = 'Match Not Started';
                $resultColor = 'text-muted';

                if ($tm['status'] === 'completed') {
                    if ($tm['winner_id'] !== null) {
                        $stmtMargin = $pdo->prepare('SELECT batting_team_id, total_runs, wickets FROM innings WHERE match_id = ? ORDER BY inning_number ASC');
                        $stmtMargin->execute([$tm['id']]);
                        $marginData = $stmtMargin->fetchAll(PDO::FETCH_ASSOC);

                        $marginText = '';
                        if (count($marginData) > 2) {
                            $marginText = 'by Super over';
                        } elseif (count($marginData) === 2) {
                            $inn1 = $marginData[0];
                            $inn2 = $marginData[1];
                            if ((int) $tm['winner_id'] === (int) $inn1['batting_team_id']) {
                                $margin = (int) $inn1['total_runs'] - (int) $inn2['total_runs'];
                                $marginText = "by $margin runs";
                            } else {
                                $wicketsLeft = 10 - (int) $inn2['wickets'];
                                $marginText = "by $wicketsLeft wickets";
                            }
                        }

                        if ((int) $tm['winner_id'] === $teamId) {
                            $resultText = 'Won ' . $marginText;
                            $resultColor = 'text-success';
                        } else {
                            $resultText = 'Lost';
                            $resultColor = 'text-danger';
                        }
                    } elseif ($tm['result'] === 'tie' || $tm['result'] === 'draw' || $tm['result'] === 'no result') {
                        $resultText = ucfirst($tm['result'] ?: 'No Result');
                        $resultColor = 'text-info';
                    }
                }

                $detailedHistory[] = [
                    'opponent_name' => $opponentName,
                    'opponent_logo' => $opponentLogo,
                    'match_type' => $tm['match_type'] ?: 'League',
                    'match_date' => $tm['match_date'],
                    'match_time' => $tm['match_time'],
                    'result_text' => $resultText,
                    'result_color' => $resultColor,
                    'status' => $tm['status'],
                    'match_id' => $tm['id'],
                ];
            }
        }

        $points = ($won * $winPoints) +
            ($draw * $drawPoints) +
            ($lost * $lossPoints) +
            ($nr * $nrPoints);

        $totalRunsScored = 0;
        $totalOversFaced = 0.0;
        $totalRunsConceded = 0;
        $totalOversBowled = 0.0;

        if (!empty($completedMatchIds)) {
            $placeholders = implode(',', array_fill(0, count($completedMatchIds), '?'));
            $stmtInnings = $pdo->prepare("
                SELECT i.batting_team_id, i.total_runs, i.overs_bowled, i.wickets, m.overs as max_overs
                FROM innings i
                JOIN matches m ON i.match_id = m.id
                WHERE m.id IN ($placeholders)
                AND (i.batting_team_id = ? OR i.bowling_team_id = ?)
            ");
            $stmtInnings->execute(array_merge($completedMatchIds, [$teamId, $teamId]));
            $inningsData = $stmtInnings->fetchAll(PDO::FETCH_ASSOC);

            foreach ($inningsData as $inning) {
                if ((int) $inning['wickets'] >= 10) {
                    $oversDecimal = (float) $inning['max_overs'];
                } else {
                    $overs = (float) $inning['overs_bowled'];
                    $balls = ((int) floor($overs) * 6) + (((int) round($overs * 10)) % 10);
                    $oversDecimal = $balls / 6;
                }

                if ((int) $inning['batting_team_id'] === $teamId) {
                    $totalRunsScored += (int) $inning['total_runs'];
                    $totalOversFaced += $oversDecimal;
                } else {
                    $totalRunsConceded += (int) $inning['total_runs'];
                    $totalOversBowled += $oversDecimal;
                }
            }
        }

        $nrr = 0.000;
        if ($totalOversFaced > 0 && $totalOversBowled > 0) {
            $nrr = ($totalRunsScored / $totalOversFaced) - ($totalRunsConceded / $totalOversBowled);
        }

        $entry = [
            'team_id' => $teamId,
            'team_name' => $team['team_name'],
            'team_code' => $team['team_code'],
            'team_logo' => $team['team_logo'],
            'played' => $matchesPlayed,
            'won' => $won,
            'lost' => $lost,
            'draw' => $draw,
            'nr' => $nr,
            'points' => $points,
            'nrr' => $nrr,
        ];
        if ($includeHistory) {
            $entry['history'] = $detailedHistory;
        }
        $tableData[] = $entry;
    }

    usort($tableData, static function (array $a, array $b): int {
        if ($b['points'] !== $a['points']) {
            return $b['points'] - $a['points'];
        }
        if ($b['won'] !== $a['won']) {
            return $b['won'] - $a['won'];
        }
        if (abs($b['nrr'] - $a['nrr']) > 1e-9) {
            return $b['nrr'] > $a['nrr'] ? 1 : -1;
        }
        return strcmp($a['team_name'], $b['team_name']);
    });

    return $tableData;
}
