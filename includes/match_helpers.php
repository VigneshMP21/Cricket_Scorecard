<?php
// includes/match_helpers.php
// Shared schema migration, query, and tournament/point-table resolution helpers for matches.

require_once __DIR__ . '/point_table_helpers.php';

const MATCH_TYPE_OPTIONS = [
    'League' => 'League Match',
    'Knockout Match' => 'Knockout Match',
    'Group Stage' => 'Group Stage',
    'Quarter Final' => 'Quarter Final',
    'Semi Final' => 'Semi Final',
    'Final' => 'Final',
    'Friendly' => 'Friendly',
];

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
 * Build Match Type options for create/edit match selects, preserving any custom legacy value.
 *
 * @return array<string, string> value => label
 */
function getMatchTypeOptionsForForm(?string $currentType = null): array
{
    $options = MATCH_TYPE_OPTIONS;
    $trimmed = trim((string) ($currentType ?? ''));
    if ($trimmed !== '' && strcasecmp($trimmed, 'League Match') !== 0 && !isset($options[$trimmed])) {
        $options[$trimmed] = $trimmed;
    }
    return $options;
}

/**
 * Normalize legacy stored match_type value so 'League Match' matches the canonical 'League' option.
 */
function normalizeMatchTypeSelection(?string $rawType): string
{
    $trimmed = trim((string) ($rawType ?? ''));
    if ($trimmed === '' || strcasecmp($trimmed, 'League Match') === 0) {
        return 'League';
    }
    return $trimmed;
}

/**
 * Validate optional tournament + selected match_type and resolve storage values
 * (including matching point_table_id when both teams belong to a table of that match type).
 *
 * @return array{tournament_id: ?int, match_type: string, point_table_id: ?int}
 */
function validateAndResolveMatchFormInput(PDO $pdo, $rawTournamentId, $rawMatchType, int $team1Id = 0, int $team2Id = 0): array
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

    $cleanMatchType = trim((string) ($rawMatchType ?? ''));
    if ($cleanMatchType === '') {
        $cleanMatchType = 'League';
    }

    $resolvedMatchType = resolveMatchTypeForStorage($pdo, $cleanMatchType);
    $pointTableId = ($team1Id > 0 && $team2Id > 0)
        ? resolvePointTableIdForMatch($pdo, $tournamentId, $resolvedMatchType, $team1Id, $team2Id)
        : null;

    return [
        'tournament_id' => $tournamentId,
        'match_type' => $resolvedMatchType,
        'point_table_id' => $pointTableId,
    ];
}

/**
 * Build validated filter options and active filter values for match listings.
 *
 * @return array{
 *     tournaments: array,
 *     filtered_tournaments: array,
 *     available_years: int[],
 *     match_types: array<string, string>,
 *     selected_tournament_id: int,
 *     selected_year: int,
 *     selected_match_type: string
 * }
 */
function buildMatchListingFilterState(PDO $pdo, array $queryParams): array
{
    ensureMatchSchema($pdo);

    $tournaments = [];
    $availableYearsMap = [];
    $tournamentYearMap = [];

    try {
        $stmt = $pdo->query("
            SELECT id, tournament_name, tournament_year, start_date
            FROM tournaments
            ORDER BY COALESCE(NULLIF(tournament_year, 0), YEAR(start_date)) DESC, tournament_name ASC
        ");
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $tid = (int) $row['id'];
            $effYear = 0;
            if (!empty($row['tournament_year'])) {
                $effYear = (int) $row['tournament_year'];
            } elseif (!empty($row['start_date'])) {
                $ts = strtotime((string) $row['start_date']);
                if ($ts !== false) {
                    $effYear = (int) date('Y', $ts);
                }
            }
            $row['id'] = $tid;
            $row['effective_year'] = $effYear;
            if ($effYear > 0) {
                $availableYearsMap[$effYear] = true;
            }
            $tournamentYearMap[$tid] = $effYear;
            $tournaments[] = $row;
        }

        // Include years from standalone matches (or tournaments lacking year/start_date)
        $mYearsStmt = $pdo->query("
            SELECT DISTINCT COALESCE(NULLIF(tr.tournament_year, 0), YEAR(tr.start_date), YEAR(m.match_date)) AS match_year
            FROM matches m
            LEFT JOIN tournaments tr ON m.tournament_id = tr.id
            WHERE m.match_date IS NOT NULL
        ");
        foreach ($mYearsStmt->fetchAll(PDO::FETCH_COLUMN) as $yrRaw) {
            $yr = (int) $yrRaw;
            if ($yr > 0) {
                $availableYearsMap[$yr] = true;
            }
        }
    } catch (PDOException $e) {
        error_log('buildMatchListingFilterState tournaments warning: ' . $e->getMessage());
    }

    $availableYears = array_keys($availableYearsMap);
    rsort($availableYears, SORT_NUMERIC);

    $matchTypeOptions = MATCH_TYPE_OPTIONS;
    try {
        $dbTypes = $pdo->query("SELECT DISTINCT match_type FROM matches WHERE match_type IS NOT NULL AND TRIM(match_type) != ''")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($dbTypes as $rawType) {
            $cleanType = trim((string) $rawType);
            if ($cleanType === '' || strcasecmp($cleanType, 'League Match') === 0) {
                continue;
            }
            if (!isset($matchTypeOptions[$cleanType])) {
                $matchTypeOptions[$cleanType] = $cleanType;
            }
        }
    } catch (PDOException $e) {
        error_log('buildMatchListingFilterState match_types warning: ' . $e->getMessage());
    }

    $rawYear = isset($queryParams['year']) && ctype_digit((string) $queryParams['year'])
        ? (int) $queryParams['year']
        : 0;
    $selectedYear = ($rawYear > 0 && isset($availableYearsMap[$rawYear])) ? $rawYear : 0;

    $rawTournamentId = isset($queryParams['tournament_id']) && ctype_digit((string) $queryParams['tournament_id'])
        ? (int) $queryParams['tournament_id']
        : 0;
    $selectedTournamentId = ($rawTournamentId > 0 && isset($tournamentYearMap[$rawTournamentId]))
        ? $rawTournamentId
        : 0;

    if ($selectedYear > 0 && $selectedTournamentId > 0 && ($tournamentYearMap[$selectedTournamentId] ?? 0) !== $selectedYear) {
        $selectedTournamentId = 0;
    }

    $filteredTournaments = $selectedYear > 0
        ? array_values(array_filter($tournaments, static fn(array $t): bool => (int) ($t['effective_year'] ?? 0) === $selectedYear))
        : $tournaments;

    $rawMatchType = trim((string) ($queryParams['match_type'] ?? ''));
    if (strcasecmp($rawMatchType, 'League Match') === 0) {
        $rawMatchType = 'League';
    }
    $selectedMatchType = ($rawMatchType !== '' && isset($matchTypeOptions[$rawMatchType])) ? $rawMatchType : '';

    return [
        'tournaments' => $tournaments,
        'filtered_tournaments' => $filteredTournaments,
        'available_years' => $availableYears,
        'match_types' => $matchTypeOptions,
        'selected_tournament_id' => $selectedTournamentId,
        'selected_year' => $selectedYear,
        'selected_match_type' => $selectedMatchType,
    ];
}

/**
 * Build SQL WHERE clauses and bound params for active match listing filters.
 * Expects aliases: matches m, tournaments tr.
 *
 * @return array{where_sql: string, params: array}
 */
function buildMatchFilterSql(array $filterState): array
{
    $whereSql = '';
    $params = [];

    $tid = (int) ($filterState['selected_tournament_id'] ?? 0);
    if ($tid > 0) {
        $whereSql .= ' AND m.tournament_id = ?';
        $params[] = $tid;
    }

    $yr = (int) ($filterState['selected_year'] ?? 0);
    if ($yr > 0) {
        $whereSql .= ' AND COALESCE(NULLIF(tr.tournament_year, 0), YEAR(tr.start_date), YEAR(m.match_date)) = ?';
        $params[] = $yr;
    }

    $mt = trim((string) ($filterState['selected_match_type'] ?? ''));
    if ($mt !== '') {
        if ($mt === 'League') {
            $whereSql .= " AND m.match_type IN ('League', 'League Match')";
        } else {
            $whereSql .= ' AND m.match_type = ?';
            $params[] = $mt;
        }
    }

    return [
        'where_sql' => $whereSql,
        'params' => $params,
    ];
}

/**
 * Fetch Upcoming, Live, and Completed matches using shared listing filters.
 *
 * @return array{upcoming: array, live: array, completed: array}
 */
function fetchFilteredMatchesByStatus(PDO $pdo, array $filterState, ?array $teamIds = null): array
{
    $upcoming = [];
    $live = [];
    $completed = [];

    $filterSql = buildMatchFilterSql($filterState);
    $whereSql = $filterSql['where_sql'];
    $filterParams = $filterSql['params'];

    $selectClause = "
        SELECT m.*, t1.team_name AS team1_name, t1.team_logo AS team1_logo, t1.team_code AS team1_code,
               t2.team_name AS team2_name, t2.team_logo AS team2_logo, t2.team_code AS team2_code,
               tr.tournament_name
        FROM matches m
        LEFT JOIN teams t1 ON m.team1_id = t1.id
        LEFT JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN tournaments tr ON m.tournament_id = tr.id
    ";

    if ($teamIds !== null) {
        if (empty($teamIds)) {
            return ['upcoming' => [], 'live' => [], 'completed' => []];
        }
        $placeholders = implode(',', array_fill(0, count($teamIds), '?'));
        $stmt = $pdo->prepare(
            $selectClause
            . " WHERE (m.team1_id IN ($placeholders) OR m.team2_id IN ($placeholders))"
            . $whereSql
            . " ORDER BY m.match_date DESC, m.match_time DESC"
        );
        $stmt->execute(array_merge($teamIds, $teamIds, $filterParams));
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $match) {
            if ($match['status'] === 'upcoming') {
                $upcoming[] = $match;
            } elseif ($match['status'] === 'ongoing' || $match['status'] === 'live') {
                $live[] = $match;
            } elseif ($match['status'] === 'completed') {
                $completed[] = $match;
            }
        }
        return ['upcoming' => $upcoming, 'live' => $live, 'completed' => $completed];
    }

    $upcomingStmt = $pdo->prepare($selectClause . " WHERE m.status = 'upcoming'" . $whereSql . " ORDER BY m.match_date ASC, m.match_time ASC");
    $upcomingStmt->execute($filterParams);
    $upcoming = $upcomingStmt->fetchAll(PDO::FETCH_ASSOC);

    $liveStmt = $pdo->prepare($selectClause . " WHERE m.status IN ('ongoing', 'live')" . $whereSql . " ORDER BY m.match_date DESC, m.match_time DESC");
    $liveStmt->execute($filterParams);
    $live = $liveStmt->fetchAll(PDO::FETCH_ASSOC);

    $completedStmt = $pdo->prepare($selectClause . " WHERE m.status = 'completed'" . $whereSql . " ORDER BY m.match_date DESC, m.match_time DESC");
    $completedStmt->execute($filterParams);
    $completed = $completedStmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'upcoming' => $upcoming,
        'live' => $live,
        'completed' => $completed,
    ];
}
