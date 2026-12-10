<?php
// includes/landing_data.php
// Public read-only data aggregation for the CPT League landing page.

/**
 * Resolve public player avatar URL (never exposes private account info).
 */
function cpt_landing_player_avatar(?string $profileImage, ?string $profileImageUrl, string $prefix = ''): string
{
    $cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? $_SERVER['CLOUDINARY_CLOUD_NAME'] ?? getenv('CLOUDINARY_CLOUD_NAME') ?: 'dffnuolqw';

    $cloudUrl = trim((string) $profileImageUrl);
    if ($cloudUrl !== '' && preg_match('#^https?://#i', $cloudUrl)) {
        return $cloudUrl;
    }

    $raw = trim((string) $profileImage);
    if ($raw !== '') {
        if (preg_match('#^https?://#i', $raw)) {
            return $raw;
        }
        $clean = ltrim($raw, '/\\');
        if (is_file(__DIR__ . '/../uploads/users/' . $clean)) {
            return $prefix . 'uploads/users/' . $clean;
        }
        if (str_contains($clean, '/')) {
            return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $clean;
        }
        return $prefix . 'uploads/users/' . $clean;
    }

    return $prefix . 'assets/images/default-player.png';
}

/**
 * Resolve public team logo URL.
 */
function cpt_landing_team_logo(?string $teamLogo, ?string $teamLogoPublicId, string $prefix = ''): string
{
    $cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? $_SERVER['CLOUDINARY_CLOUD_NAME'] ?? getenv('CLOUDINARY_CLOUD_NAME') ?: 'dffnuolqw';
    $pid = trim((string) $teamLogoPublicId);
    if ($pid !== '') {
        return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . ltrim($pid, '/');
    }

    $raw = trim((string) $teamLogo);
    if ($raw !== '') {
        if (preg_match('#^https?://#i', $raw)) {
            return $raw;
        }
        $clean = ltrim($raw, '/\\');
        if (is_file(__DIR__ . '/../uploads/teams/' . $clean)) {
            return $prefix . 'uploads/teams/' . $clean;
        }
        if (str_contains($clean, '/')) {
            return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $clean;
        }
        return $prefix . 'uploads/teams/' . $clean;
    }

    return $prefix . 'assets/images/default-team.png';
}

/**
 * Resolve tournament logo URL safely.
 */
function cpt_landing_tournament_logo(?string $logo, ?string $publicId, string $prefix = ''): string
{
    $cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? $_SERVER['CLOUDINARY_CLOUD_NAME'] ?? getenv('CLOUDINARY_CLOUD_NAME') ?: 'dffnuolqw';
    $raw = trim((string) $logo);
    if ($raw !== '' && preg_match('#^https?://#i', $raw)) {
        return $raw;
    }

    if ($raw !== '') {
        $clean = ltrim(str_replace('\\', '/', $raw), '/');
        $clean = (string) preg_replace('#^CPT_LEAGUE/#i', '', $clean);
        if (!str_starts_with($clean, 'uploads/')) {
            $clean = 'uploads/tournaments/' . $clean;
        }
        if (is_file(__DIR__ . '/../' . $clean)) {
            return $prefix . $clean;
        }
    }

    $pid = trim((string) $publicId);
    if ($pid !== '') {
        return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . ltrim($pid, '/');
    }

    return $prefix . 'assets/images/logo.jpg';
}

/**
 * Format match score summary from innings rows for team1 and team2.
 *
 * @return array{team1_score: string, team1_overs: string, team2_score: string, team2_overs: string}
 */
function cpt_landing_extract_match_scores(array $match, array $innings): array
{
    $t1Score = 'Yet to bat';
    $t1Overs = '';
    $t2Score = 'Yet to bat';
    $t2Overs = '';

    $t1Id = (int) ($match['team1_id'] ?? 0);
    $t2Id = (int) ($match['team2_id'] ?? 0);

    foreach ($innings as $inn) {
        $batId = (int) ($inn['batting_team_id'] ?? 0);
        $runs = (int) ($inn['total_runs'] ?? 0);
        $wkts = (int) ($inn['wickets'] ?? 0);
        $overs = trim((string) ($inn['overs_bowled'] ?? '0.0'));
        $scoreStr = $runs . '/' . $wkts;
        $oversStr = $overs !== '' ? ($overs . ' ov') : '';

        if ($batId === $t1Id) {
            $t1Score = $scoreStr;
            $t1Overs = $oversStr;
        } elseif ($batId === $t2Id) {
            $t2Score = $scoreStr;
            $t2Overs = $oversStr;
        }
    }

    return [
        'team1_score' => $t1Score,
        'team1_overs' => $t1Overs,
        'team2_score' => $t2Score,
        'team2_overs' => $t2Overs,
    ];
}

/**
 * Build human-readable result text for completed matches.
 */
function cpt_landing_match_result_text(array $match, array $innings): string
{
    $winnerId = (int) ($match['winner_id'] ?? 0);
    $rawResult = trim((string) ($match['result'] ?? ''));

    if ($winnerId <= 0 && strcasecmp($rawResult, 'team1') === 0) {
        $winnerId = (int) ($match['team1_id'] ?? 0);
    } elseif ($winnerId <= 0 && strcasecmp($rawResult, 'team2') === 0) {
        $winnerId = (int) ($match['team2_id'] ?? 0);
    }

    $winnerName = '';
    if ($winnerId > 0) {
        if ($winnerId === (int) ($match['team1_id'] ?? 0)) {
            $winnerName = (string) ($match['team1_name'] ?? 'Team 1');
        } elseif ($winnerId === (int) ($match['team2_id'] ?? 0)) {
            $winnerName = (string) ($match['team2_name'] ?? 'Team 2');
        }
    }

    if ($winnerName !== '' && count($innings) >= 2) {
        $first = $innings[0];
        $second = $innings[1];
        $r1 = (int) ($first['total_runs'] ?? 0);
        $r2 = (int) ($second['total_runs'] ?? 0);
        if ($winnerId === (int) ($first['batting_team_id'] ?? 0) && $r1 > $r2) {
            $margin = $r1 - $r2;
            return $winnerName . ' won by ' . $margin . ' ' . ($margin === 1 ? 'run' : 'runs');
        }
        if ($winnerId === (int) ($second['batting_team_id'] ?? 0) && $r2 > $r1) {
            $wktsLeft = max(1, 10 - (int) ($second['wickets'] ?? 0));
            return $winnerName . ' won by ' . $wktsLeft . ' ' . ($wktsLeft === 1 ? 'wicket' : 'wickets');
        }
        return $winnerName . ' won';
    }

    if ($winnerName !== '') {
        return $winnerName . ' won';
    }

    if ($rawResult !== '') {
        return ucfirst($rawResult);
    }

    return 'Match completed';
}

/**
 * Fetch all public landing page datasets cleanly.
 */
function cpt_fetch_landing_data(PDO $pdo, string $prefix = ''): array
{
    $data = [
        'stats' => [
            'tournaments' => 0,
            'teams' => 0,
            'players' => 0,
            'matches' => 0,
        ],
        'matches' => [
            'live' => [],
            'upcoming' => [],
            'completed' => [],
        ],
        'teams' => [],
        'players' => [],
        'tournaments' => [],
    ];

    // 1. Live Database Statistics
    try {
        $data['stats']['tournaments'] = (int) $pdo->query("SELECT COUNT(*) FROM tournaments")->fetchColumn();
        $data['stats']['teams'] = (int) $pdo->query("SELECT COUNT(*) FROM teams")->fetchColumn();
        $data['stats']['players'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'player'")->fetchColumn();
        $data['stats']['matches'] = (int) $pdo->query("SELECT COUNT(*) FROM matches")->fetchColumn();
    } catch (PDOException $e) {
        error_log("Landing stats error: " . $e->getMessage());
    }

    // 2. Live, Upcoming, and Completed Matches
    try {
        $inningsStmt = $pdo->prepare("
            SELECT inning_number, batting_team_id, total_runs, wickets, overs_bowled
            FROM innings
            WHERE match_id = ?
            ORDER BY inning_number ASC
        ");

        $baseMatchSql = "
            SELECT m.id, m.team1_id, m.team2_id, m.tournament_id, m.match_date, m.match_time,
                   m.venue, m.match_type, m.status, m.winner_id, m.result,
                   t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo,
                   t1.team_logo_public_id AS team1_logo_public_id, COALESCE(NULLIF(t1.team_color, ''), '#087F5B') AS team1_color,
                   t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo,
                   t2.team_logo_public_id AS team2_logo_public_id, COALESCE(NULLIF(t2.team_color, ''), '#D4A843') AS team2_color,
                   tr.tournament_name
            FROM matches m
            JOIN teams t1 ON m.team1_id = t1.id
            JOIN teams t2 ON m.team2_id = t2.id
            LEFT JOIN tournaments tr ON m.tournament_id = tr.id
        ";

        $hydrateMatch = static function (array $row, string $bucket) use ($inningsStmt, $prefix): array {
            $inningsStmt->execute([(int) $row['id']]);
            $innings = $inningsStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            $scores = cpt_landing_extract_match_scores($row, $innings);

            $row['team1_logo_url'] = cpt_landing_team_logo($row['team1_logo'] ?? null, $row['team1_logo_public_id'] ?? null, $prefix);
            $row['team2_logo_url'] = cpt_landing_team_logo($row['team2_logo'] ?? null, $row['team2_logo_public_id'] ?? null, $prefix);
            $row['team1_score'] = $scores['team1_score'];
            $row['team1_overs'] = $scores['team1_overs'];
            $row['team2_score'] = $scores['team2_score'];
            $row['team2_overs'] = $scores['team2_overs'];
            $row['date_label'] = !empty($row['match_date']) ? date('d M Y', strtotime((string) $row['match_date'])) : 'TBA';
            $row['time_label'] = !empty($row['match_time']) ? date('h:i A', strtotime((string) $row['match_time'])) : '';
            $row['result_label'] = $bucket === 'completed' ? cpt_landing_match_result_text($row, $innings) : '';
            return $row;
        };

        $liveRows = $pdo->query($baseMatchSql . " WHERE m.status IN ('ongoing', 'live') ORDER BY m.match_date DESC, m.match_time DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($liveRows as $r) {
            $data['matches']['live'][] = $hydrateMatch($r, 'live');
        }

        $upRows = $pdo->query($baseMatchSql . " WHERE m.status = 'upcoming' ORDER BY m.match_date ASC, m.match_time ASC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($upRows as $r) {
            $data['matches']['upcoming'][] = $hydrateMatch($r, 'upcoming');
        }

        $compRows = $pdo->query($baseMatchSql . " WHERE m.status = 'completed' ORDER BY m.match_date DESC, m.match_time DESC, m.id DESC LIMIT 6")->fetchAll(PDO::FETCH_ASSOC);
        foreach ($compRows as $r) {
            $data['matches']['completed'][] = $hydrateMatch($r, 'completed');
        }
    } catch (PDOException $e) {
        error_log("Landing matches error: " . $e->getMessage());
    }

    // 3. Public Active Teams Showcase
    try {
        $tStmt = $pdo->query("
            SELECT t.id, t.team_name, t.team_code, t.team_logo, t.team_logo_public_id,
                   COALESCE(NULLIF(t.team_color, ''), '#087F5B') AS team_color,
                   cap.name AS captain_name, cap.full_name AS captain_full_name,
                   (SELECT COUNT(*) FROM team_players tp WHERE tp.team_id = t.id) AS player_count,
                   (SELECT COUNT(*) FROM matches m WHERE (m.team1_id = t.id OR m.team2_id = t.id) AND m.status = 'completed') AS matches_played,
                   (SELECT COUNT(*) FROM matches m WHERE (m.team1_id = t.id OR m.team2_id = t.id) AND m.status = 'completed' AND m.winner_id = t.id) AS matches_won
            FROM teams t
            LEFT JOIN users cap ON t.captain_id = cap.id
            WHERE COALESCE(t.status, 'active') = 'active'
            ORDER BY matches_won DESC, player_count DESC, t.id DESC
            LIMIT 8
        ");
        $teams = $tStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($teams as &$tm) {
            $tm['logo_url'] = cpt_landing_team_logo($tm['team_logo'] ?? null, $tm['team_logo_public_id'] ?? null, $prefix);
            $capDisplay = trim((string) ($tm['captain_full_name'] ?? '')) !== ''
                ? trim((string) $tm['captain_full_name'])
                : trim((string) ($tm['captain_name'] ?? ''));
            $tm['captain_display'] = $capDisplay;
        }
        unset($tm);
        $data['teams'] = $teams;
    } catch (PDOException $e) {
        error_log("Landing teams error: " . $e->getMessage());
    }

    // 4. Public Player Spotlight (strictly public stats & display fields, zero private contact info)
    try {
        $pStmt = $pdo->query("
            SELECT u.id, u.name, u.full_name, u.profile_image, u.profile_image_url, u.playing_role,
                   MAX(t.team_name) AS team_name, MAX(t.team_code) AS team_code,
                   COALESCE(MAX(cs.career_runs), 0) AS career_runs,
                   COALESCE(MAX(cs.career_wickets), 0) AS career_wickets,
                   COALESCE(MAX(cm.career_matches), 0) AS career_matches
            FROM users u
            LEFT JOIN team_players tp ON u.id = tp.player_id
            LEFT JOIN teams t ON tp.team_id = t.id AND COALESCE(t.status, 'active') = 'active'
            LEFT JOIN (
                SELECT ms.player_id,
                       SUM(ms.runs_scored) AS career_runs,
                       SUM(ms.wickets_taken) AS career_wickets
                FROM match_statistics ms
                JOIN matches m ON ms.match_id = m.id
                WHERE m.status = 'completed'
                GROUP BY ms.player_id
            ) cs ON u.id = cs.player_id
            LEFT JOIN (
                SELECT msq.player_id, COUNT(DISTINCT msq.match_id) AS career_matches
                FROM match_squads msq
                JOIN matches m ON msq.match_id = m.id
                WHERE msq.playing_11 = 1 AND m.status = 'completed'
                GROUP BY msq.player_id
            ) cm ON u.id = cm.player_id
            WHERE u.role = 'player'
            GROUP BY u.id, u.name, u.full_name, u.profile_image, u.profile_image_url, u.playing_role
            ORDER BY (COALESCE(MAX(cs.career_runs), 0) + COALESCE(MAX(cs.career_wickets), 0) * 20) DESC, MAX(cm.career_matches) DESC, u.id DESC
            LIMIT 8
        ");
        $players = $pStmt->fetchAll(PDO::FETCH_ASSOC);
        foreach ($players as &$pl) {
            $pl['display_name'] = trim((string) ($pl['full_name'] ?? '')) !== ''
                ? trim((string) $pl['full_name'])
                : trim((string) ($pl['name'] ?? 'CPT Player'));
            $pl['avatar_url'] = cpt_landing_player_avatar($pl['profile_image'] ?? null, $pl['profile_image_url'] ?? null, $prefix);
            $pl['role_label'] = trim((string) ($pl['playing_role'] ?? '')) !== '' ? trim((string) $pl['playing_role']) : 'Squad Player';
        }
        unset($pl);
        $data['players'] = $players;
    } catch (PDOException $e) {
        error_log("Landing players error: " . $e->getMessage());
    }

    // 5. Public Tournament Showcase
    try {
        $trStmt = $pdo->query("
            SELECT tr.id, tr.tournament_name, tr.tournament_code, tr.tournament_year,
                   tr.start_date, tr.end_date, tr.venue, tr.overs, tr.format,
                   tr.tournament_logo, tr.tournament_logo_public_id,
                   (SELECT COUNT(*) FROM teams tm WHERE tm.tournament_id = tr.id AND COALESCE(tm.status, 'active') = 'active') AS team_count,
                   (SELECT COUNT(*) FROM matches m WHERE m.tournament_id = tr.id) AS match_count
            FROM tournaments tr
            ORDER BY tr.start_date DESC, tr.id DESC
            LIMIT 4
        ");
        $tournaments = $trStmt->fetchAll(PDO::FETCH_ASSOC);
        $today = date('Y-m-d');
        foreach ($tournaments as &$tr) {
            $sd = (string) ($tr['start_date'] ?? '');
            $ed = (string) ($tr['end_date'] ?? '');
            if ($sd !== '' && $today < $sd) {
                $tr['calc_status'] = 'upcoming';
                $tr['status_label'] = 'Upcoming';
            } elseif ($sd !== '' && $ed !== '' && $today >= $sd && $today <= $ed) {
                $tr['calc_status'] = 'ongoing';
                $tr['status_label'] = 'Ongoing';
            } else {
                $tr['calc_status'] = 'completed';
                $tr['status_label'] = 'Completed';
            }
            $tr['logo_url'] = cpt_landing_tournament_logo($tr['tournament_logo'] ?? null, $tr['tournament_logo_public_id'] ?? null, $prefix);
            $tr['date_range'] = ($sd !== '' ? date('d M Y', strtotime($sd)) : 'TBA')
                . ($ed !== '' ? ' – ' . date('d M Y', strtotime($ed)) : '');
        }
        unset($tr);
        $data['tournaments'] = $tournaments;
    } catch (PDOException $e) {
        error_log("Landing tournaments error: " . $e->getMessage());
    }

    return $data;
}
?>
