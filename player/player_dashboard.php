<?php
// player/player_dashboard.php
// Professional Cricket Player Dashboard

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/env_loader.php';
loadProjectEnv(__DIR__ . '/..');
require_login();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'player') {
    header("Location: ../index.php");
    exit();
}

$user_id = (int) $_SESSION['user_id'];
$user_name = $_SESSION['user_name'] ?? 'Player';
$cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? $_SERVER['CLOUDINARY_CLOUD_NAME'] ?? getenv('CLOUDINARY_CLOUD_NAME') ?: 'dffnuolqw';

function resolveDashboardPlayerAvatar(?string $profileImage, ?string $profileImageUrl, string $cloudName): string
{
    if (!empty($profileImageUrl)) {
        return $profileImageUrl;
    }

    $raw = trim((string) $profileImage);
    if ($raw !== '') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }
        if (file_exists(__DIR__ . '/../uploads/users/' . $raw)) {
            return '../uploads/users/' . $raw;
        }
        if (str_contains($raw, '/')) {
            return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $raw;
        }
        return '../uploads/users/' . $raw;
    }

    return '../assets/images/default-player.png';
}

function resolveDashboardTeamLogo(?string $teamLogo, ?string $teamLogoPublicId, string $cloudName): string
{
    if (!empty($teamLogoPublicId)) {
        return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $teamLogoPublicId;
    }

    $raw = trim((string) $teamLogo);
    if ($raw !== '') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }
        return '../uploads/teams/' . $raw;
    }

    return '../assets/images/default-team.png';
}

// 1. Fetch player profile & active team details
$playerProfile = [];
$playerTeam = null;
$playerTeamIds = [];

try {
    $stmt = $pdo->prepare("
        SELECT id, name, full_name, profile_image, profile_image_url, playing_role, batting_hand, bowling_type, bowling_arm, team_id
        FROM users
        WHERE id = ?
    ");
    $stmt->execute([$user_id]);
    $playerProfile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT t.id, t.team_name, t.team_code, t.team_logo, t.team_logo_public_id, t.captain_id, t.vice_captain_id
        FROM team_players tp
        JOIN teams t ON tp.team_id = t.id
        WHERE tp.player_id = ?
        ORDER BY tp.id DESC
    ");
    $stmt->execute([$user_id]);
    $teamsRows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if (!empty($teamsRows)) {
        $playerTeam = $teamsRows[0];
        $playerTeamIds = array_map(static fn($r) => (int) $r['id'], $teamsRows);
    } elseif (!empty($playerProfile['team_id'])) {
        $stmt = $pdo->prepare("
            SELECT id, team_name, team_code, team_logo, team_logo_public_id, captain_id, vice_captain_id
            FROM teams
            WHERE id = ?
        ");
        $stmt->execute([(int) $playerProfile['team_id']]);
        $fallbackTeam = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($fallbackTeam) {
            $playerTeam = $fallbackTeam;
            $playerTeamIds = [(int) $fallbackTeam['id']];
        }
    }
} catch (PDOException $e) {
    $playerProfile = [];
}

$displayName = trim((string) ($playerProfile['full_name'] ?? '')) !== ''
    ? $playerProfile['full_name']
    : ($playerProfile['name'] ?? $user_name);
$avatarUrl = resolveDashboardPlayerAvatar($playerProfile['profile_image'] ?? null, $playerProfile['profile_image_url'] ?? null, $cloudName);
$playingRole = trim((string) ($playerProfile['playing_role'] ?? '')) ?: 'Cricketer';
$battingHand = trim((string) ($playerProfile['batting_hand'] ?? ''));
$bowlingStyle = trim((string) ($playerProfile['bowling_type'] ?? ''));

$leadershipRole = '';
if ($playerTeam) {
    if ((int) ($playerTeam['captain_id'] ?? 0) === $user_id) {
        $leadershipRole = 'Captain (C)';
    } elseif ((int) ($playerTeam['vice_captain_id'] ?? 0) === $user_id) {
        $leadershipRole = 'Vice-Captain (VC)';
    }
}

// 2. Fetch dynamic player career stats
$playerStats = [
    'matches_played' => 0,
    'innings_batted' => 0,
    'innings_bowled' => 0,
    'runs_scored' => 0,
    'balls_faced' => 0,
    'highest_score' => 0,
    'batting_average' => 0,
    'strike_rate' => 0,
    'centuries' => 0,
    'half_centuries' => 0,
    'fours' => 0,
    'sixes' => 0,
    'wickets_taken' => 0,
    'runs_conceded' => 0,
    'overs_bowled' => '0.0',
    'bowling_average' => 0,
    'economy_rate' => 0,
    'best_bowling' => '-',
    'catches' => 0,
    'stumpings' => 0,
    'run_outs' => 0,
    'man_of_match' => 0,
];

try {
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT ms.match_id)
        FROM match_squads ms
        JOIN matches m ON ms.match_id = m.id
        WHERE ms.player_id = ? AND ms.playing_11 = 1 AND m.status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $real_matches = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT
            COALESCE(SUM(ms.runs_scored), 0) as runs_scored,
            COALESCE(SUM(ms.balls_faced), 0) as balls_faced,
            COALESCE(SUM(ms.fours), 0) as fours,
            COALESCE(SUM(ms.sixes), 0) as sixes,
            COALESCE(SUM(ms.runs_conceded), 0) as runs_conceded,
            COALESCE(SUM(ms.wickets_taken), 0) as wickets_taken,
            MAX(ms.runs_scored) as highest_score,
            COUNT(CASE WHEN ms.runs_scored >= 100 THEN 1 END) as centuries,
            COUNT(CASE WHEN ms.runs_scored >= 50 AND ms.runs_scored < 100 THEN 1 END) as half_centuries
        FROM match_statistics ms
        JOIN matches m ON ms.match_id = m.id
        WHERE ms.player_id = ? AND m.status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $agg_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM match_statistics ms
        JOIN matches m ON ms.match_id = m.id
        WHERE ms.player_id = ? AND ms.balls_faced > 0 AND m.status = 'completed'
    ");
    $stmt->execute([$user_id]);
    $innings_batted = (int) $stmt->fetchColumn();

    $stmt = $pdo->prepare("
        SELECT ms.runs_conceded, ms.wickets_taken, ms.overs_bowled
        FROM match_statistics ms
        JOIN matches m ON ms.match_id = m.id
        WHERE ms.player_id = ? AND m.status = 'completed' AND (ms.overs_bowled != '0.0' OR ms.wickets_taken > 0)
    ");
    $stmt->execute([$user_id]);
    $bowling_perfs = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $innings_bowled = count($bowling_perfs);
    $total_balls_bowled = 0;
    $best_wkts = 0;
    $best_runs = null;

    foreach ($bowling_perfs as $perf) {
        $ov_parts = explode('.', (string) $perf['overs_bowled']);
        $ov = isset($ov_parts[0]) ? (int) $ov_parts[0] : 0;
        $bl = isset($ov_parts[1]) ? (int) $ov_parts[1] : 0;
        $total_balls_bowled += ($ov * 6 + $bl);

        $w = (int) $perf['wickets_taken'];
        $r = (int) $perf['runs_conceded'];
        if ($w > $best_wkts || ($w === $best_wkts && ($best_runs === null || $r < $best_runs))) {
            $best_wkts = $w;
            $best_runs = $r;
        }
    }

    $overs_decimal = $total_balls_bowled / 6;
    $overs_display = floor($total_balls_bowled / 6) . '.' . ($total_balls_bowled % 6);
    $best_bowling_display = $innings_bowled > 0 ? ($best_wkts . '/' . ($best_runs ?? 0)) : '-';

    $stmt = $pdo->prepare("SELECT * FROM player_stats WHERE player_id = ?");
    $stmt->execute([$user_id]);
    $stored_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

    $real_wickets = (int) ($agg_stats['wickets_taken'] ?? 0);
    $runs_scored = (int) ($agg_stats['runs_scored'] ?? 0);
    $balls_faced = (int) ($agg_stats['balls_faced'] ?? 0);
    $runs_conceded = (int) ($agg_stats['runs_conceded'] ?? 0);

    $playerStats = array_merge($playerStats, $stored_stats);
    $playerStats['matches_played'] = $real_matches;
    $playerStats['innings_batted'] = $innings_batted;
    $playerStats['innings_bowled'] = $innings_bowled;
    $playerStats['runs_scored'] = $runs_scored;
    $playerStats['balls_faced'] = $balls_faced;
    $playerStats['wickets_taken'] = $real_wickets;
    $playerStats['runs_conceded'] = $runs_conceded;
    $playerStats['overs_bowled'] = $overs_display;
    $playerStats['best_bowling'] = $best_bowling_display;
    $playerStats['highest_score'] = max((int) ($agg_stats['highest_score'] ?? 0), (int) ($stored_stats['highest_score'] ?? 0));
    $playerStats['centuries'] = (int) ($agg_stats['centuries'] ?? 0);
    $playerStats['half_centuries'] = (int) ($agg_stats['half_centuries'] ?? 0);
    $playerStats['fours'] = (int) ($agg_stats['fours'] ?? 0);
    $playerStats['sixes'] = (int) ($agg_stats['sixes'] ?? 0);
    $playerStats['batting_average'] = ($innings_batted > 0) ? ($runs_scored / $innings_batted) : 0;
    $playerStats['strike_rate'] = ($balls_faced > 0) ? (($runs_scored / $balls_faced) * 100) : 0;
    $playerStats['bowling_average'] = ($real_wickets > 0) ? ($runs_conceded / $real_wickets) : 0;
    $playerStats['economy_rate'] = ($overs_decimal > 0) ? ($runs_conceded / $overs_decimal) : 0;
} catch (PDOException $e) {
    // Keep safe defaults
}

// 3. Match Center: Live match, Next upcoming fixture & Recent 5 completed performances
$liveMatch = null;
$upcomingMatch = null;
$latestCompletedMatch = null;
$recentPerformances = [];

try {
    $teamIdFilter = $playerTeamIds[0] ?? 0;

    $stmt = $pdo->prepare("
        SELECT m.*,
               t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo, t1.team_logo_public_id AS team1_logo_public_id,
               t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo, t2.team_logo_public_id AS team2_logo_public_id,
               tr.tournament_name
        FROM matches m
        LEFT JOIN teams t1 ON m.team1_id = t1.id
        LEFT JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN tournaments tr ON m.tournament_id = tr.id
        WHERE m.status IN ('live', 'ongoing')
        ORDER BY CASE WHEN (m.team1_id = ? OR m.team2_id = ?) THEN 0 ELSE 1 END, m.match_date DESC, m.match_time DESC
        LIMIT 1
    ");
    $stmt->execute([$teamIdFilter, $teamIdFilter]);
    $liveMatch = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;

    if (!empty($playerTeamIds)) {
        $placeholders = implode(',', array_fill(0, count($playerTeamIds), '?'));
        $stmt = $pdo->prepare("
            SELECT m.*,
                   t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo, t1.team_logo_public_id AS team1_logo_public_id,
                   t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo, t2.team_logo_public_id AS team2_logo_public_id,
                   tr.tournament_name
            FROM matches m
            LEFT JOIN teams t1 ON m.team1_id = t1.id
            LEFT JOIN teams t2 ON m.team2_id = t2.id
            LEFT JOIN tournaments tr ON m.tournament_id = tr.id
            WHERE (m.team1_id IN ($placeholders) OR m.team2_id IN ($placeholders))
              AND m.status IN ('upcoming', 'scheduled')
            ORDER BY m.match_date ASC, m.match_time ASC
            LIMIT 1
        ");
        $stmt->execute(array_merge($playerTeamIds, $playerTeamIds));
        $upcomingMatch = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    if (!$upcomingMatch) {
        $stmt = $pdo->query("
            SELECT m.*,
                   t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo, t1.team_logo_public_id AS team1_logo_public_id,
                   t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo, t2.team_logo_public_id AS team2_logo_public_id,
                   tr.tournament_name
            FROM matches m
            LEFT JOIN teams t1 ON m.team1_id = t1.id
            LEFT JOIN teams t2 ON m.team2_id = t2.id
            LEFT JOIN tournaments tr ON m.tournament_id = tr.id
            WHERE m.status IN ('upcoming', 'scheduled')
            ORDER BY m.match_date ASC, m.match_time ASC
            LIMIT 1
        ");
        $upcomingMatch = $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $stmt = $pdo->prepare("
        SELECT
            m.id AS match_id,
            m.match_date,
            m.match_type,
            m.winner_id,
            m.team1_id,
            m.team2_id,
            t1.team_name AS team1_name,
            t2.team_name AS team2_name,
            COALESCE(ms.team_id, sq.team_id) AS player_team_id,
            COALESCE(SUM(ms.runs_scored), 0) AS runs_scored,
            COALESCE(SUM(ms.balls_faced), 0) AS balls_faced,
            COALESCE(SUM(ms.fours), 0) AS fours,
            COALESCE(SUM(ms.sixes), 0) AS sixes,
            COALESCE(SUM(ms.wickets_taken), 0) AS wickets_taken,
            COALESCE(SUM(ms.runs_conceded), 0) AS runs_conceded,
            MAX(ms.overs_bowled) AS overs_bowled
        FROM matches m
        LEFT JOIN teams t1 ON m.team1_id = t1.id
        LEFT JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN match_statistics ms ON ms.match_id = m.id AND ms.player_id = ?
        LEFT JOIN match_squads sq ON sq.match_id = m.id AND sq.player_id = ?
        WHERE m.status = 'completed'
          AND (ms.player_id = ? OR (sq.player_id = ? AND sq.playing_11 = 1))
        GROUP BY m.id, m.match_date, m.match_type, m.winner_id, m.team1_id, m.team2_id, t1.team_name, t2.team_name, ms.team_id, sq.team_id
        ORDER BY m.match_date DESC, m.id DESC
        LIMIT 5
    ");
    $stmt->execute([$user_id, $user_id, $user_id, $user_id]);
    $recentPerformances = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $recentPerformances = [];
}

// 4. Fetch rankings (Best Batter, Best Bowler, Player of the Series) & find current player's rank
$bestBattingRankings = [];
$bestBowlingRankings = [];
$bestSeriesRankings = [];

try {
    $stmt = $pdo->query("
        SELECT
            u.id as player_id,
            u.name,
            u.profile_image,
            u.profile_image_url,
            t.team_name,
            SUM(ms.runs_scored) as total_runs,
            SUM(ms.balls_faced) as total_balls,
            COUNT(DISTINCT ms.match_id) as total_matches,
            SUM(ms.wickets_taken) as total_wickets,
            SUM(
                ms.runs_scored
                + CASE
                    WHEN ms.balls_faced > 0 AND (ms.runs_scored / ms.balls_faced * 100) >= 160 THEN 15
                    WHEN ms.balls_faced > 0 AND (ms.runs_scored / ms.balls_faced * 100) >= 140 THEN 10
                    WHEN ms.balls_faced > 0 AND (ms.runs_scored / ms.balls_faced * 100) >= 120 THEN 5
                    ELSE 0
                  END
                + (ms.fours * 1 + ms.sixes * 2)
                + CASE
                    WHEN ms.runs_scored >= 100 THEN 20
                    WHEN ms.runs_scored >= 50 THEN 12
                    WHEN ms.runs_scored >= 30 THEN 5
                    ELSE 0
                  END
                + CASE
                    WHEN ms.runs_scored = 0 AND EXISTS (
                        SELECT 1 FROM ball_by_ball bbb
                        WHERE bbb.match_id = ms.match_id
                        AND bbb.wicket_player_id = ms.player_id
                    ) THEN -5
                    ELSE 0
                  END
                + CASE
                    WHEN m.winner_id = ms.team_id THEN 5
                    ELSE 0
                  END
            ) as performance_score,
            (SELECT SUM(ms_inner.runs_scored)
             FROM match_statistics ms_inner
             JOIN matches m_inner ON ms_inner.match_id = m_inner.id
             WHERE ms_inner.player_id = u.id AND m_inner.status = 'completed') as career_runs,
            (SELECT SUM(ms_inner.wickets_taken)
             FROM match_statistics ms_inner
             JOIN matches m_inner ON ms_inner.match_id = m_inner.id
             WHERE ms_inner.player_id = u.id AND m_inner.status = 'completed') as career_wickets,
            (SELECT COUNT(DISTINCT ms_match.match_id)
                FROM match_squads ms_match
                JOIN matches m_match ON ms_match.match_id = m_match.id
                WHERE ms_match.player_id = u.id AND ms_match.playing_11 = 1 AND m_match.status = 'completed') as career_matches
        FROM match_statistics ms
        JOIN users u ON ms.player_id = u.id
        JOIN matches m ON ms.match_id = m.id
        LEFT JOIN teams t ON ms.team_id = t.id
        WHERE ms.balls_faced > 0 AND m.status = 'completed'
        GROUP BY u.id, u.name, u.profile_image, u.profile_image_url, t.team_name
        ORDER BY performance_score DESC,
                 (SUM(ms.runs_scored) / NULLIF(SUM(ms.balls_faced), 0) * 100) DESC,
                 SUM(ms.runs_scored) DESC
    ");
    $bestBattingRankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $stmt = $pdo->query("
        SELECT
            u.id as player_id,
            u.name,
            u.profile_image,
            u.profile_image_url,
            t.team_name,
            SUM(ms.wickets_taken) as total_wickets,
            SUM(ms.runs_conceded) as total_runs_conceded,
            SUM(ms.maidens) as total_maidens,
            SUM(match_balls) as total_balls,
            SUM(match_dot_balls) as total_dots,
            COUNT(DISTINCT ms.match_id) as total_matches,
            SUM(ms.runs_scored) as total_runs,
            SUM(
                (ms.wickets_taken * 25)
                + CASE
                    WHEN ms.overs_bowled >= 2.0 THEN
                        CASE
                            WHEN (ms.runs_conceded * 6 / NULLIF(match_balls, 0)) <= 5.00 THEN 15
                            WHEN (ms.runs_conceded * 6 / NULLIF(match_balls, 0)) <= 6.50 THEN 10
                            WHEN (ms.runs_conceded * 6 / NULLIF(match_balls, 0)) <= 7.50 THEN 5
                            ELSE 0
                        END
                    ELSE 0
                  END
                + (ms.maidens * 10)
                + CASE
                    WHEN ms.wickets_taken >= 5 THEN 25
                    WHEN ms.wickets_taken = 4 THEN 15
                    WHEN ms.wickets_taken = 3 THEN 10
                    ELSE 0
                  END
                + CASE
                    WHEN match_dot_balls >= 20 THEN 15
                    WHEN match_dot_balls >= 15 THEN 10
                    WHEN match_dot_balls >= 10 THEN 5
                    ELSE 0
                  END
                + CASE WHEN m.winner_id = ms.team_id THEN 5 ELSE 0 END
            ) as performance_score,
            (SELECT SUM(ms_inner.runs_scored)
             FROM match_statistics ms_inner
             JOIN matches m_inner ON ms_inner.match_id = m_inner.id
             WHERE ms_inner.player_id = u.id AND m_inner.status = 'completed') as career_runs,
            (SELECT SUM(ms_inner.wickets_taken)
             FROM match_statistics ms_inner
             JOIN matches m_inner ON ms_inner.match_id = m_inner.id
             WHERE ms_inner.player_id = u.id AND m_inner.status = 'completed') as career_wickets,
            (SELECT COUNT(DISTINCT ms_match.match_id)
                FROM match_squads ms_match
                JOIN matches m_match ON ms_match.match_id = m_match.id
                WHERE ms_match.player_id = u.id AND ms_match.playing_11 = 1 AND m_match.status = 'completed') as career_matches
        FROM (
            SELECT ms.*,
                (FLOOR(ms.overs_bowled) * 6 + ROUND((ms.overs_bowled - FLOOR(ms.overs_bowled)) * 10)) as match_balls,
                (SELECT COUNT(*) FROM ball_by_ball bbb
                    WHERE bbb.match_id = ms.match_id
                    AND bbb.bowler_id = ms.player_id
                    AND bbb.runs_scored = 0
                    AND (bbb.extra_type IS NULL OR bbb.extra_type NOT IN ('wide', 'no ball'))
                ) as match_dot_balls
            FROM match_statistics ms
        ) ms
        JOIN users u ON ms.player_id = u.id
        JOIN matches m ON ms.match_id = m.id
        LEFT JOIN teams t ON ms.team_id = t.id
        WHERE ms.match_balls > 0 AND m.status = 'completed'
        GROUP BY u.id, u.name, u.profile_image, u.profile_image_url, t.team_name
        HAVING performance_score > 0
        ORDER BY performance_score DESC,
                 total_wickets DESC,
                 (SUM(ms.runs_conceded) * 6 / NULLIF(SUM(match_balls), 0)) ASC,
                 total_dots DESC
    ");
    $bestBowlingRankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $matches_stmt = $pdo->query("SELECT id, winner_id FROM matches WHERE status = 'completed'");
    $completed_matches = $matches_stmt->fetchAll(PDO::FETCH_KEY_PAIR);

    if (!empty($completed_matches)) {
        $completed_ids_str = implode(',', array_keys($completed_matches));

        $all_stats = $pdo->query("SELECT * FROM match_statistics WHERE match_id IN ($completed_ids_str)")->fetchAll(PDO::FETCH_ASSOC);

        $all_fielding = $pdo->query("
            SELECT match_id, fielder_id,
                   COUNT(CASE WHEN wicket_type='caught' THEN 1 END) as catches,
                   COUNT(CASE WHEN wicket_type='run out' THEN 1 END) as run_outs,
                   COUNT(CASE WHEN wicket_type='stumped' THEN 1 END) as stumpings
            FROM ball_by_ball
            WHERE match_id IN ($completed_ids_str) AND fielder_id IS NOT NULL
            GROUP BY match_id, fielder_id
        ")->fetchAll(PDO::FETCH_ASSOC);

        $dismissals = $pdo->query("SELECT match_id, wicket_player_id FROM ball_by_ball WHERE match_id IN ($completed_ids_str) AND wicket_player_id IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC);
        $out_map = [];
        foreach ($dismissals as $d) {
            $out_map[$d['match_id']][$d['wicket_player_id']] = true;
        }

        $all_players = $pdo->query("
            SELECT u.id, u.name, u.profile_image, u.profile_image_url, tp.team_id, t.team_name,
                   COALESCE(cs.career_runs, 0) as career_runs,
                   COALESCE(cs.career_wickets, 0) as career_wickets,
                   COALESCE(cm.career_matches, 0) as career_matches
            FROM users u
            LEFT JOIN team_players tp ON u.id = tp.player_id
            LEFT JOIN teams t ON tp.team_id = t.id
            LEFT JOIN (
                SELECT ms_inner.player_id,
                       SUM(ms_inner.runs_scored) as career_runs,
                       SUM(ms_inner.wickets_taken) as career_wickets
                FROM match_statistics ms_inner
                JOIN matches m_inner ON ms_inner.match_id = m_inner.id
                WHERE m_inner.status = 'completed'
                GROUP BY ms_inner.player_id
            ) cs ON u.id = cs.player_id
            LEFT JOIN (
                SELECT ms_match.player_id, COUNT(DISTINCT ms_match.match_id) as career_matches
                FROM match_squads ms_match
                JOIN matches m_match ON ms_match.match_id = m_match.id
                WHERE ms_match.playing_11 = 1 AND m_match.status = 'completed'
                GROUP BY ms_match.player_id
            ) cm ON u.id = cm.player_id
            WHERE u.role='player'
        ")->fetchAll(PDO::FETCH_ASSOC);

        $player_info = [];
        $player_data = [];
        foreach ($all_players as $p) {
            $player_info[$p['id']] = $p;
            $player_data[$p['id']] = ['matches' => []];
        }

        foreach ($all_stats as $s) {
            $pid = $s['player_id'];
            $mid = $s['match_id'];
            if (!isset($player_data[$pid])) continue;

            if (!isset($player_data[$pid]['matches'][$mid])) {
                $player_data[$pid]['matches'][$mid] = [
                    'bat' => ['runs' => 0, 'balls' => 0],
                    'bowl' => ['wickets' => 0, 'conceded' => 0, 'legal_balls' => 0],
                    'field' => ['catches' => 0, 'run_outs' => 0, 'stumpings' => 0],
                ];
            }

            $player_data[$pid]['matches'][$mid]['bat']['runs'] += $s['runs_scored'];
            $player_data[$pid]['matches'][$mid]['bat']['balls'] += $s['balls_faced'];
            $player_data[$pid]['matches'][$mid]['bowl']['wickets'] += $s['wickets_taken'];
            $player_data[$pid]['matches'][$mid]['bowl']['conceded'] += $s['runs_conceded'];

            $parts = explode('.', (string) ($s['overs_bowled'] ?? '0.0'));
            $player_data[$pid]['matches'][$mid]['bowl']['legal_balls'] += ((int) $parts[0] * 6) + (int) ($parts[1] ?? 0);
        }

        foreach ($all_fielding as $f) {
            $pid = $f['fielder_id'];
            $mid = $f['match_id'];
            if (!isset($player_data[$pid])) continue;
            if (!isset($player_data[$pid]['matches'][$mid])) {
                $player_data[$pid]['matches'][$mid] = [
                    'bat' => ['runs' => 0, 'balls' => 0],
                    'bowl' => ['wickets' => 0, 'conceded' => 0, 'legal_balls' => 0],
                    'field' => ['catches' => 0, 'run_outs' => 0, 'stumpings' => 0],
                ];
            }
            $player_data[$pid]['matches'][$mid]['field'] = [
                'catches' => $f['catches'],
                'run_outs' => $f['run_outs'],
                'stumpings' => $f['stumpings'],
            ];
        }

        $scores = [];
        $rankings_data = [];
        foreach ($player_data as $pid => $data) {
            $total_points = 0;
            $matches_played = count($data['matches']);
            if ($matches_played === 0) continue;

            $matches_30_runs = 0;
            $matches_with_wickets = 0;

            foreach ($data['matches'] as $mid => $m_stats) {
                $match_points = 0;
                $runs = $m_stats['bat']['runs'] ?? 0;
                $balls = $m_stats['bat']['balls'] ?? 0;
                $is_out = isset($out_map[$mid][$pid]);

                $match_points += $runs;
                if ($runs >= 100) $match_points += 20;
                elseif ($runs >= 50) $match_points += 10;

                if ($balls > 0) {
                    $sr = ($runs / $balls) * 100;
                    if ($sr >= 150) $match_points += 10;
                    elseif ($sr >= 120) $match_points += 5;
                }
                if ($runs == 0 && $is_out) $match_points -= 5;

                $wickets = $m_stats['bowl']['wickets'] ?? 0;
                $conceded = $m_stats['bowl']['conceded'] ?? 0;
                $legal_balls = $m_stats['bowl']['legal_balls'] ?? 0;

                $match_points += ($wickets * 25);
                if ($wickets >= 5) $match_points += 20;
                elseif ($wickets >= 3) $match_points += 10;

                if ($legal_balls >= 12) {
                    $econ = ($conceded / $legal_balls) * 6;
                    if ($econ <= 6.0) $match_points += 10;
                    elseif ($econ <= 7.5) $match_points += 5;
                }

                $match_points += (($m_stats['field']['catches'] ?? 0) * 8);
                $match_points += (($m_stats['field']['run_outs'] ?? 0) * 12);
                $match_points += (($m_stats['field']['stumpings'] ?? 0) * 10);

                $p_team = $player_info[$pid]['team_id'];
                if (isset($completed_matches[$mid]) && $completed_matches[$mid] == $p_team) {
                    $match_points += 5;
                }

                $total_points += $match_points;
                if ($runs >= 30) $matches_30_runs++;
                if ($wickets >= 1) $matches_with_wickets++;
            }

            if ($matches_played >= 3) $total_points += 10;
            if ($matches_30_runs >= 3) $total_points += 10;
            if ($matches_with_wickets >= 3) $total_points += 10;

            if ($total_points > 0) {
                $scores[$pid] = $total_points;
                $rankings_data[$pid] = [
                    'player_id' => $pid,
                    'name' => $player_info[$pid]['name'],
                    'profile_image' => $player_info[$pid]['profile_image'],
                    'profile_image_url' => $player_info[$pid]['profile_image_url'] ?? '',
                    'team_name' => $player_info[$pid]['team_name'],
                    'points' => $total_points,
                    'total_runs' => $player_info[$pid]['career_runs'],
                    'total_wickets' => $player_info[$pid]['career_wickets'],
                    'total_matches' => $player_info[$pid]['career_matches'],
                ];
            }
        }

        arsort($scores);
        foreach ($scores as $pid => $pt) {
            $bestSeriesRankings[] = $rankings_data[$pid];
        }
    }
} catch (PDOException $e) {
    // Silent fallback
}

// Compute logged-in player's rank in each board
$findMyRank = static function (array $list, int $targetId): ?int {
    foreach ($list as $idx => $entry) {
        if ((int) ($entry['player_id'] ?? 0) === $targetId) {
            return $idx + 1;
        }
    }
    return null;
};

$myBatRank = $findMyRank($bestBattingRankings, $user_id);
$myBowlRank = $findMyRank($bestBowlingRankings, $user_id);
$myPosRank = $findMyRank($bestSeriesRankings, $user_id);

$page_title = "Player Dashboard";
require_once '../includes/header.php';
?>

<style>
    .player-dashboard-shell {
        background: linear-gradient(180deg, #f1f5f9 0%, #f8fafc 45%, #eef2f7 100%);
        min-height: calc(100vh - 110px);
        padding: 24px 16px 48px;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        color: #0f172a;
        overflow-x: hidden;
    }

    .pd-container {
        max-width: 1220px;
        margin: 0 auto;
    }

    /* 1. Player Broadcast Hero Banner */
    .pd-hero {
        position: relative;
        overflow: hidden;
        border-radius: 22px;
        background: linear-gradient(135deg, #07142b 0%, #102a5c 52%, #1d4ed8 100%);
        color: #ffffff;
        padding: 26px 28px;
        margin-bottom: 22px;
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.16);
    }

    .pd-hero::after {
        content: '';
        position: absolute;
        top: -90px;
        right: -70px;
        width: 280px;
        height: 280px;
        border-radius: 50%;
        background: radial-gradient(circle, rgba(250, 204, 21, 0.18), transparent 70%);
        pointer-events: none;
    }

    .pd-hero-inner {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
    }

    .pd-identity {
        display: flex;
        align-items: center;
        gap: 18px;
        min-width: 0;
        flex: 1 1 420px;
    }

    .pd-avatar-wrap {
        position: relative;
        flex-shrink: 0;
    }

    .pd-avatar {
        width: 86px;
        height: 86px;
        border-radius: 20px;
        object-fit: cover;
        object-position: top;
        border: 3px solid rgba(250, 204, 21, 0.85);
        background: #0f172a;
        box-shadow: 0 10px 24px rgba(0, 0, 0, 0.3);
    }

    .pd-team-mini {
        position: absolute;
        right: -8px;
        bottom: -8px;
        width: 34px;
        height: 34px;
        border-radius: 10px;
        background: #ffffff;
        padding: 3px;
        box-shadow: 0 4px 10px rgba(0, 0, 0, 0.25);
        object-fit: contain;
    }

    .pd-identity-copy {
        min-width: 0;
    }

    .pd-eyebrow {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 6px;
    }

    .pd-role-pill {
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.22);
        color: #e2e8f0;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        padding: 3px 10px;
        border-radius: 999px;
    }

    .pd-lead-pill {
        background: linear-gradient(135deg, #fef08a, #f59e0b);
        color: #061230;
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        padding: 3px 10px;
        border-radius: 999px;
    }

    .pd-player-name {
        font-size: 1.65rem;
        font-weight: 800;
        line-height: 1.15;
        margin: 0 0 6px;
        color: #ffffff;
    }

    .pd-meta-line {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
        font-size: 0.84rem;
        color: #cbd5e1;
    }

    .pd-meta-line span {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .pd-hero-right {
        display: flex;
        flex-direction: column;
        align-items: flex-end;
        gap: 12px;
    }

    .pd-rank-pills {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .pd-rank-chip {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.11);
        border: 1px solid rgba(255, 255, 255, 0.18);
        color: #ffffff;
        font-size: 0.76rem;
        font-weight: 700;
        text-decoration: none;
        transition: background 0.2s ease, transform 0.2s ease;
    }

    .pd-rank-chip:hover {
        background: rgba(255, 255, 255, 0.2);
        color: #fef08a;
        transform: translateY(-1px);
    }

    .pd-quick-actions {
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        justify-content: flex-end;
    }

    .pd-action-btn {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 8px 14px;
        border-radius: 10px;
        font-size: 0.8rem;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.2s ease;
    }

    .pd-action-primary {
        background: #facc15;
        color: #07142b;
    }

    .pd-action-primary:hover {
        background: #fde047;
        color: #07142b;
    }

    .pd-action-ghost {
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.2);
        color: #ffffff;
    }

    .pd-action-ghost:hover {
        background: rgba(255, 255, 255, 0.2);
        color: #ffffff;
    }

    /* Section Headings */
    .pd-section-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 12px;
    }

    .pd-section-title {
        font-size: 1.05rem;
        font-weight: 800;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 8px;
        margin: 0;
    }

    .pd-section-link {
        font-size: 0.8rem;
        font-weight: 700;
        color: #1d4ed8;
        text-decoration: none;
    }

    .pd-section-link:hover {
        text-decoration: underline;
    }

    /* Match Center Cards */
    .pd-match-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        padding: 16px 18px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.05);
        height: 100%;
        display: flex;
        flex-direction: column;
        justify-content: space-between;
    }

    .pd-match-live {
        border-color: rgba(239, 68, 68, 0.35);
        background: linear-gradient(135deg, #fff5f5 0%, #ffffff 65%);
    }

    .pd-match-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 12px;
    }

    .pd-live-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        background: #fee2e2;
        color: #dc2626;
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
    }

    .pd-live-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #ef4444;
        animation: pdPulse 1.4s infinite;
    }

    @keyframes pdPulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.4; transform: scale(1.3); }
    }

    .pd-fixture-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 10px;
        border-radius: 999px;
        background: #dbeafe;
        color: #1d4ed8;
        font-size: 0.72rem;
        font-weight: 800;
        text-transform: uppercase;
    }

    .pd-match-teams {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 12px;
    }

    .pd-m-team {
        flex: 1;
        min-width: 0;
        display: flex;
        align-items: center;
        gap: 10px;
    }

    .pd-m-team.is-right {
        flex-direction: row-reverse;
        text-align: right;
    }

    .pd-m-logo {
        width: 42px;
        height: 42px;
        border-radius: 10px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 3px;
        object-fit: contain;
        flex-shrink: 0;
    }

    .pd-m-name {
        font-weight: 800;
        font-size: 0.9rem;
        color: #0f172a;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pd-m-vs {
        font-size: 0.72rem;
        font-weight: 800;
        color: #64748b;
        background: #f1f5f9;
        padding: 4px 8px;
        border-radius: 8px;
        flex-shrink: 0;
    }

    .pd-match-foot {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        padding-top: 10px;
        border-top: 1px solid #f1f5f9;
        font-size: 0.78rem;
        color: #64748b;
    }

    /* 4 KPI Overview Cards */
    .pd-kpi-card {
        background: #ffffff;
        border-radius: 16px;
        border: 1px solid #e2e8f0;
        padding: 16px;
        height: 100%;
        box-shadow: 0 4px 12px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .pd-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(15, 23, 42, 0.08);
    }

    .pd-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 10px;
    }

    .pd-kpi-label {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
    }

    .pd-kpi-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.95rem;
        flex-shrink: 0;
    }

    .pd-kpi-val {
        font-size: 1.75rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.05;
        margin-bottom: 4px;
    }

    .pd-kpi-sub {
        font-size: 0.76rem;
        color: #64748b;
        font-weight: 600;
    }

    /* Career Breakdown Cards */
    .pd-career-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        overflow: hidden;
        height: 100%;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
    }

    .pd-career-head {
        padding: 13px 18px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-weight: 800;
        font-size: 0.9rem;
        color: #0f172a;
    }

    .pd-career-grid {
        display: grid;
        grid-template-columns: repeat(3, 1fr);
    }

    .pd-career-cell {
        padding: 14px 12px;
        border-right: 1px solid #f1f5f9;
        border-bottom: 1px solid #f1f5f9;
        text-align: center;
    }

    .pd-career-cell:nth-child(3n) {
        border-right: 0;
    }

    .pd-career-cell:nth-last-child(-n+3) {
        border-bottom: 0;
    }

    .pd-cell-label {
        font-size: 0.68rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 4px;
    }

    .pd-cell-value {
        font-size: 1.08rem;
        font-weight: 800;
        color: #0f172a;
    }

    /* Recent Form Table */
    .pd-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        overflow: hidden;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
    }

    .pd-recent-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 18px;
        border-bottom: 1px solid #f1f5f9;
        text-decoration: none;
        color: inherit;
        transition: background 0.15s ease;
    }

    .pd-recent-row:last-child {
        border-bottom: 0;
    }

    .pd-recent-row:hover {
        background: #f8fafc;
    }

    .pd-recent-left {
        min-width: 0;
        flex: 1;
    }

    .pd-recent-opp {
        font-weight: 700;
        font-size: 0.88rem;
        color: #0f172a;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pd-recent-meta {
        font-size: 0.74rem;
        color: #64748b;
    }

    .pd-recent-stats {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
    }

    .pd-perf-pill {
        padding: 4px 10px;
        border-radius: 8px;
        font-size: 0.76rem;
        font-weight: 700;
        white-space: nowrap;
    }

    .pd-perf-bat {
        background: #eff6ff;
        color: #1d4ed8;
    }

    .pd-perf-bowl {
        background: #fef3c7;
        color: #b45309;
    }

    /* Leaderboards Top-5 Cards */
    .pd-leader-card {
        background: #ffffff;
        border-radius: 18px;
        border: 1px solid #e2e8f0;
        overflow: hidden;
        height: 100%;
        display: flex;
        flex-direction: column;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
    }

    .pd-leader-head {
        padding: 13px 16px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .pd-leader-title {
        font-weight: 800;
        font-size: 0.88rem;
        color: #0f172a;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .pd-leader-row {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 10px 16px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        transition: background 0.15s ease;
    }

    .pd-leader-row:last-child {
        border-bottom: 0;
    }

    .pd-leader-row:hover {
        background: #f8fafc;
    }

    .pd-leader-row.is-me {
        background: #eff6ff;
    }

    .pd-rank-badge {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        background: #f1f5f9;
        color: #475569;
        font-size: 0.72rem;
        font-weight: 800;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        flex-shrink: 0;
    }

    .pd-rank-badge.r1 { background: #fef08a; color: #854d0e; }
    .pd-rank-badge.r2 { background: #e2e8f0; color: #334155; }
    .pd-rank-badge.r3 { background: #fed7aa; color: #9a3412; }

    .pd-leader-avatar {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        object-fit: cover;
        background: #e2e8f0;
        flex-shrink: 0;
    }

    .pd-leader-info {
        min-width: 0;
        flex: 1;
    }

    .pd-leader-name {
        font-size: 0.84rem;
        font-weight: 700;
        color: #0f172a;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pd-leader-sub {
        font-size: 0.7rem;
        color: #64748b;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .pd-leader-pts {
        text-align: right;
        flex-shrink: 0;
    }

    .pd-leader-score {
        font-size: 0.88rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.1;
    }

    .pd-leader-metric {
        font-size: 0.68rem;
        color: #64748b;
        font-weight: 600;
    }

    .pd-leader-foot {
        margin-top: auto;
        padding: 10px 16px;
        background: #f8fafc;
        border-top: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        font-size: 0.76rem;
    }

    @media (max-width: 767px) {
        .pd-hero-right {
            align-items: flex-start;
            width: 100%;
        }

        .pd-rank-pills,
        .pd-quick-actions {
            justify-content: flex-start;
        }
    }

    @media (max-width: 480px) {
        .player-dashboard-shell {
            padding: 12px 10px 28px;
        }

        .player-dashboard-shell .row {
            margin-left: 0 !important;
            margin-right: 0 !important;
        }

        .player-dashboard-shell .row > [class*="col-"] {
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        .player-dashboard-shell .pd-grid-2 {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px !important;
        }

        .player-dashboard-shell .pd-grid-2 > [class*="col-"] {
            width: 100% !important;
            max-width: 100% !important;
        }

        .pd-hero {
            border-radius: 16px;
            padding: 16px 14px;
            margin-bottom: 14px;
        }

        .pd-hero-inner {
            gap: 12px;
        }

        .pd-identity {
            gap: 12px;
            flex-basis: 100%;
        }

        .pd-avatar {
            width: 64px;
            height: 64px;
            border-radius: 14px;
            border-width: 2px;
        }

        .pd-team-mini {
            width: 26px;
            height: 26px;
            right: -5px;
            bottom: -5px;
        }

        .pd-player-name {
            font-size: 1.2rem;
            margin-bottom: 4px;
        }

        .pd-meta-line {
            gap: 8px;
            font-size: 0.74rem;
        }

        .pd-rank-chip {
            padding: 4px 9px;
            font-size: 0.68rem;
        }

        .pd-action-btn {
            padding: 7px 11px;
            font-size: 0.74rem;
            border-radius: 9px;
        }

        .pd-section-title {
            font-size: 0.94rem;
        }

        .pd-match-card {
            border-radius: 14px;
            padding: 12px 14px;
        }

        .pd-m-logo {
            width: 34px;
            height: 34px;
        }

        .pd-m-name {
            font-size: 0.8rem;
        }

        .pd-kpi-card {
            padding: 12px;
            border-radius: 14px;
        }

        .pd-kpi-icon {
            width: 30px;
            height: 30px;
            font-size: 0.82rem;
        }

        .pd-kpi-label {
            font-size: 0.65rem;
        }

        .pd-kpi-val {
            font-size: 1.38rem;
        }

        .pd-kpi-sub {
            font-size: 0.68rem;
        }

        .pd-career-card,
        .pd-card,
        .pd-leader-card {
            border-radius: 14px;
        }

        .pd-career-cell {
            padding: 11px 6px;
        }

        .pd-cell-label {
            font-size: 0.62rem;
        }

        .pd-cell-value {
            font-size: 0.96rem;
        }

        .pd-recent-row {
            padding: 10px 12px;
            gap: 8px;
        }

        .pd-recent-opp {
            font-size: 0.8rem;
        }

        .pd-recent-meta {
            font-size: 0.68rem;
        }

        .pd-perf-pill {
            padding: 3px 8px;
            font-size: 0.7rem;
        }

        .pd-leader-row {
            padding: 9px 12px;
            gap: 8px;
        }

        .pd-leader-name {
            font-size: 0.78rem;
        }
    }

    @media (max-width: 400px) {
        .player-dashboard-shell {
            padding: 10px 8px 24px;
        }

        .pd-hero {
            padding: 14px 12px;
        }

        .pd-avatar {
            width: 56px;
            height: 56px;
        }

        .pd-player-name {
            font-size: 1.1rem;
        }

        .pd-quick-actions {
            width: 100%;
        }

        .pd-action-btn {
            flex: 1 1 auto;
            justify-content: center;
            padding: 6px 8px;
            font-size: 0.71rem;
        }

        .pd-kpi-val {
            font-size: 1.24rem;
        }

        .pd-recent-row {
            flex-direction: column;
            align-items: flex-start;
        }
    }
</style>

<div class="player-dashboard-shell">
    <div class="pd-container">

        <!-- 1. Broadcast Player Identity Hero -->
        <section class="pd-hero">
            <div class="pd-hero-inner">
                <div class="pd-identity">
                    <div class="pd-avatar-wrap">
                        <img src="<?= htmlspecialchars($avatarUrl, ENT_QUOTES) ?>"
                             alt="<?= htmlspecialchars($displayName, ENT_QUOTES) ?>"
                             class="pd-avatar"
                             onerror="this.src='../assets/images/default-player.png'">
                        <?php if ($playerTeam): ?>
                            <img src="<?= htmlspecialchars(resolveDashboardTeamLogo($playerTeam['team_logo'] ?? null, $playerTeam['team_logo_public_id'] ?? null, $cloudName), ENT_QUOTES) ?>"
                                 alt="<?= htmlspecialchars($playerTeam['team_name'], ENT_QUOTES) ?>"
                                 class="pd-team-mini"
                                 onerror="this.src='../assets/images/default-team.png'">
                        <?php endif; ?>
                    </div>
                    <div class="pd-identity-copy">
                        <div class="pd-eyebrow">
                            <span class="pd-role-pill"><?= htmlspecialchars($playingRole) ?></span>
                            <?php if ($leadershipRole !== ''): ?>
                                <span class="pd-lead-pill"><?= htmlspecialchars($leadershipRole) ?></span>
                            <?php endif; ?>
                        </div>
                        <h1 class="pd-player-name"><?= htmlspecialchars($displayName) ?></h1>
                        <div class="pd-meta-line">
                            <span>
                                <i class="fas fa-shield-alt text-warning"></i>
                                <?= htmlspecialchars($playerTeam['team_name'] ?? 'Free Agent / No Team') ?>
                            </span>
                            <?php if ($battingHand !== ''): ?>
                                <span><i class="fas fa-baseball-bat-ball text-info"></i><?= htmlspecialchars($battingHand) ?> Bat</span>
                            <?php endif; ?>
                            <?php if ($bowlingStyle !== ''): ?>
                                <span><i class="fas fa-bowling-ball text-warning"></i><?= htmlspecialchars($bowlingStyle) ?></span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="pd-hero-right">
                    <div class="pd-rank-pills">
                        <a href="../NavBarList/best_batter_ranking.php" class="pd-rank-chip">
                            <i class="fas fa-fire text-warning"></i>
                            Bat Rank: <?= $myBatRank ? '#' . $myBatRank : 'Unranked' ?>
                        </a>
                        <a href="../NavBarList/best_bowler_ranking.php" class="pd-rank-chip">
                            <i class="fas fa-bullseye text-info"></i>
                            Bowl Rank: <?= $myBowlRank ? '#' . $myBowlRank : 'Unranked' ?>
                        </a>
                        <a href="../NavBarList/pos_ranking.php" class="pd-rank-chip">
                            <i class="fas fa-crown text-warning"></i>
                            MVP Rank: <?= $myPosRank ? '#' . $myPosRank : 'Unranked' ?>
                        </a>
                    </div>
                    <div class="pd-quick-actions">
                        <a href="player_profile.php" class="pd-action-btn pd-action-primary">
                            <i class="fas fa-user-edit"></i>Edit Profile
                        </a>
                        <a href="../NavBarList/my_matches.php" class="pd-action-btn pd-action-ghost">
                            <i class="fas fa-calendar-check"></i>My Matches
                        </a>
                        <a href="../NavBarList/point_tables.php" class="pd-action-btn pd-action-ghost">
                            <i class="fas fa-table"></i>Points Table
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <!-- 2. Match Center: Live & Next Fixture -->
        <?php if ($liveMatch || $upcomingMatch): ?>
            <div class="pd-section-head">
                <h2 class="pd-section-title"><i class="fas fa-broadcast-tower text-danger"></i> Match Center</h2>
                <a href="../NavBarList/matches.php" class="pd-section-link">All Matches <i class="fas fa-arrow-right ms-1"></i></a>
            </div>
            <div class="row g-3 mb-4">
                <?php if ($liveMatch): ?>
                    <div class="<?= $upcomingMatch ? 'col-lg-6' : 'col-12' ?>">
                        <div class="pd-match-card pd-match-live">
                            <div class="pd-match-top">
                                <span class="pd-live-pill"><span class="pd-live-dot"></span>Live Now</span>
                                <span class="small fw-bold text-muted"><?= htmlspecialchars($liveMatch['tournament_name'] ?? 'League Match') ?></span>
                            </div>
                            <div class="pd-match-teams">
                                <div class="pd-m-team">
                                    <img src="<?= htmlspecialchars(resolveDashboardTeamLogo($liveMatch['team1_logo'] ?? null, $liveMatch['team1_logo_public_id'] ?? null, $cloudName), ENT_QUOTES) ?>"
                                         class="pd-m-logo" onerror="this.src='../assets/images/default-team.png'">
                                    <span class="pd-m-name"><?= htmlspecialchars($liveMatch['team1_name'] ?? 'Team 1') ?></span>
                                </div>
                                <span class="pd-m-vs">VS</span>
                                <div class="pd-m-team is-right">
                                    <img src="<?= htmlspecialchars(resolveDashboardTeamLogo($liveMatch['team2_logo'] ?? null, $liveMatch['team2_logo_public_id'] ?? null, $cloudName), ENT_QUOTES) ?>"
                                         class="pd-m-logo" onerror="this.src='../assets/images/default-team.png'">
                                    <span class="pd-m-name"><?= htmlspecialchars($liveMatch['team2_name'] ?? 'Team 2') ?></span>
                                </div>
                            </div>
                            <div class="pd-match-foot">
                                <span><i class="fas fa-map-marker-alt me-1 text-danger"></i><?= htmlspecialchars($liveMatch['venue'] ?? 'Ground') ?> &bull; <?= (int) ($liveMatch['overs'] ?? 0) ?> Ov</span>
                                <a href="../live_stream/live_match.php?id=<?= (int) $liveMatch['id'] ?>" class="btn btn-danger btn-sm rounded-pill px-3 fw-bold">
                                    Watch Live <i class="fas fa-play ms-1"></i>
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($upcomingMatch): ?>
                    <div class="<?= $liveMatch ? 'col-lg-6' : 'col-12' ?>">
                        <div class="pd-match-card">
                            <div class="pd-match-top">
                                <span class="pd-fixture-pill"><i class="far fa-calendar-alt"></i><?= !empty($playerTeamIds) ? 'Next Team Fixture' : 'Upcoming Match' ?></span>
                                <span class="small fw-bold text-muted"><?= htmlspecialchars($upcomingMatch['tournament_name'] ?? ($upcomingMatch['match_type'] ?? 'Match')) ?></span>
                            </div>
                            <div class="pd-match-teams">
                                <div class="pd-m-team">
                                    <img src="<?= htmlspecialchars(resolveDashboardTeamLogo($upcomingMatch['team1_logo'] ?? null, $upcomingMatch['team1_logo_public_id'] ?? null, $cloudName), ENT_QUOTES) ?>"
                                         class="pd-m-logo" onerror="this.src='../assets/images/default-team.png'">
                                    <span class="pd-m-name"><?= htmlspecialchars($upcomingMatch['team1_name'] ?? 'Team 1') ?></span>
                                </div>
                                <span class="pd-m-vs">VS</span>
                                <div class="pd-m-team is-right">
                                    <img src="<?= htmlspecialchars(resolveDashboardTeamLogo($upcomingMatch['team2_logo'] ?? null, $upcomingMatch['team2_logo_public_id'] ?? null, $cloudName), ENT_QUOTES) ?>"
                                         class="pd-m-logo" onerror="this.src='../assets/images/default-team.png'">
                                    <span class="pd-m-name"><?= htmlspecialchars($upcomingMatch['team2_name'] ?? 'Team 2') ?></span>
                                </div>
                            </div>
                            <div class="pd-match-foot">
                                <span>
                                    <i class="far fa-clock me-1 text-primary"></i>
                                    <?= date('d M', strtotime($upcomingMatch['match_date'])) ?> &bull; <?= date('h:i A', strtotime($upcomingMatch['match_time'])) ?> &bull; <?= htmlspecialchars($upcomingMatch['venue'] ?? 'TBD') ?>
                                </span>
                                <a href="../view/view_match.php?id=<?= (int) $upcomingMatch['id'] ?>" class="btn btn-outline-primary btn-sm rounded-pill px-3 fw-bold">
                                    Preview
                                </a>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>

        <!-- 3. Key Performance KPIs -->
        <div class="pd-section-head">
            <h2 class="pd-section-title"><i class="fas fa-chart-line text-primary"></i> Career Snapshot</h2>
            <a href="../view/view_player_profile.php?player_id=<?= $user_id ?>" class="pd-section-link">Full Career Profile <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
        <div class="row g-3 mb-4 pd-grid-2">
            <div class="col-6 col-md-3">
                <div class="pd-kpi-card">
                    <div class="pd-kpi-top">
                        <span class="pd-kpi-label">Matches</span>
                        <span class="pd-kpi-icon" style="color: #2563eb; background: #dbeafe;"><i class="fas fa-baseball-ball"></i></span>
                    </div>
                    <div>
                        <div class="pd-kpi-val"><?= (int) $playerStats['matches_played'] ?></div>
                        <div class="pd-kpi-sub"><?= (int) $playerStats['innings_batted'] ?> Bat Inn &bull; <?= (int) $playerStats['innings_bowled'] ?> Bowl Inn</div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="pd-kpi-card">
                    <div class="pd-kpi-top">
                        <span class="pd-kpi-label">Total Runs</span>
                        <span class="pd-kpi-icon" style="color: #059669; background: #d1fae5;"><i class="fas fa-running"></i></span>
                    </div>
                    <div>
                        <div class="pd-kpi-val"><?= (int) $playerStats['runs_scored'] ?></div>
                        <div class="pd-kpi-sub">Avg <?= number_format((float) $playerStats['batting_average'], 1) ?> &bull; HS <?= (int) $playerStats['highest_score'] ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="pd-kpi-card">
                    <div class="pd-kpi-top">
                        <span class="pd-kpi-label">Wickets</span>
                        <span class="pd-kpi-icon" style="color: #d97706; background: #fef3c7;"><i class="fas fa-bowling-ball"></i></span>
                    </div>
                    <div>
                        <div class="pd-kpi-val"><?= (int) $playerStats['wickets_taken'] ?></div>
                        <div class="pd-kpi-sub">Best <?= htmlspecialchars($playerStats['best_bowling']) ?> &bull; Econ <?= number_format((float) $playerStats['economy_rate'], 2) ?></div>
                    </div>
                </div>
            </div>
            <div class="col-6 col-md-3">
                <div class="pd-kpi-card">
                    <div class="pd-kpi-top">
                        <span class="pd-kpi-label">M.O.M Awards</span>
                        <span class="pd-kpi-icon" style="color: #7c3aed; background: #ede9fe;"><i class="fas fa-star"></i></span>
                    </div>
                    <div>
                        <div class="pd-kpi-val"><?= (int) ($playerStats['man_of_match'] ?? 0) ?></div>
                        <div class="pd-kpi-sub">Catches <?= (int) ($playerStats['catches'] ?? 0) ?> &bull; Stumpings <?= (int) ($playerStats['stumpings'] ?? 0) ?></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 4. Batting & Bowling Career Breakdown -->
        <div class="row g-3 mb-4">
            <div class="col-lg-6">
                <div class="pd-career-card">
                    <div class="pd-career-head">
                        <span><i class="fas fa-baseball-bat-ball text-success me-2"></i>Batting Career</span>
                        <span class="badge bg-success-subtle text-success rounded-pill px-2 py-1"><?= (int) $playerStats['innings_batted'] ?> Innings</span>
                    </div>
                    <div class="pd-career-grid">
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Highest Score</div>
                            <div class="pd-cell-value"><?= (int) $playerStats['highest_score'] ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Average</div>
                            <div class="pd-cell-value"><?= number_format((float) $playerStats['batting_average'], 1) ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Strike Rate</div>
                            <div class="pd-cell-value text-primary"><?= number_format((float) $playerStats['strike_rate'], 1) ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">50s / 100s</div>
                            <div class="pd-cell-value"><?= (int) $playerStats['half_centuries'] ?> / <?= (int) $playerStats['centuries'] ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Fours (4s)</div>
                            <div class="pd-cell-value"><?= (int) $playerStats['fours'] ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Sixes (6s)</div>
                            <div class="pd-cell-value"><?= (int) $playerStats['sixes'] ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-6">
                <div class="pd-career-card">
                    <div class="pd-career-head">
                        <span><i class="fas fa-bowling-ball text-primary me-2"></i>Bowling &amp; Fielding</span>
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-2 py-1"><?= htmlspecialchars($playerStats['overs_bowled']) ?> Overs</span>
                    </div>
                    <div class="pd-career-grid">
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Best Figures</div>
                            <div class="pd-cell-value text-danger"><?= htmlspecialchars($playerStats['best_bowling']) ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Economy</div>
                            <div class="pd-cell-value"><?= number_format((float) $playerStats['economy_rate'], 2) ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Bowling Avg</div>
                            <div class="pd-cell-value"><?= number_format((float) $playerStats['bowling_average'], 1) ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Runs Given</div>
                            <div class="pd-cell-value"><?= (int) $playerStats['runs_conceded'] ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Catches</div>
                            <div class="pd-cell-value"><?= (int) ($playerStats['catches'] ?? 0) ?></div>
                        </div>
                        <div class="pd-career-cell">
                            <div class="pd-cell-label">Run Outs</div>
                            <div class="pd-cell-value"><?= (int) ($playerStats['run_outs'] ?? 0) ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 5. Recent Match Form (Last 5 Completed) -->
        <div class="pd-section-head">
            <h2 class="pd-section-title"><i class="fas fa-history text-info"></i> Recent Match Form</h2>
            <a href="../NavBarList/my_matches.php" class="pd-section-link">Match History <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
        <div class="pd-card mb-4">
            <?php if (empty($recentPerformances)): ?>
                <div class="p-4 text-center text-muted small">
                    No completed match appearances yet. Your last 5 match performances will appear here once matches finish.
                </div>
            <?php else: ?>
                <?php foreach ($recentPerformances as $rm):
                    $isTeam1 = ((int) $rm['player_team_id'] === (int) $rm['team1_id']);
                    $opponentName = $isTeam1 ? ($rm['team2_name'] ?? 'Opponent') : ($rm['team1_name'] ?? 'Opponent');
                    $wonMatch = !empty($rm['winner_id']) && (int) $rm['winner_id'] === (int) $rm['player_team_id'];
                    $lostMatch = !empty($rm['winner_id']) && !$wonMatch;
                    ?>
                    <a href="../view_match_summary.php?id=<?= (int) $rm['match_id'] ?>" class="pd-recent-row">
                        <div class="pd-recent-left">
                            <div class="pd-recent-opp">
                                vs <?= htmlspecialchars($opponentName) ?>
                                <?php if ($wonMatch): ?>
                                    <span class="badge bg-success-subtle text-success ms-1" style="font-size: 0.65rem;">WON</span>
                                <?php elseif ($lostMatch): ?>
                                    <span class="badge bg-danger-subtle text-danger ms-1" style="font-size: 0.65rem;">LOST</span>
                                <?php endif; ?>
                            </div>
                            <div class="pd-recent-meta">
                                <?= date('d M Y', strtotime($rm['match_date'])) ?> &bull; <?= htmlspecialchars($rm['match_type'] ?? 'Match') ?>
                            </div>
                        </div>
                        <div class="pd-recent-stats">
                            <?php if ((int) $rm['balls_faced'] > 0 || (int) $rm['runs_scored'] > 0): ?>
                                <span class="pd-perf-pill pd-perf-bat">
                                    <i class="fas fa-baseball-bat-ball me-1"></i><?= (int) $rm['runs_scored'] ?> (<?= (int) $rm['balls_faced'] ?>)
                                </span>
                            <?php endif; ?>
                            <?php if (!empty($rm['overs_bowled']) && $rm['overs_bowled'] !== '0.0' || (int) $rm['wickets_taken'] > 0): ?>
                                <span class="pd-perf-pill pd-perf-bowl">
                                    <i class="fas fa-bowling-ball me-1"></i><?= (int) $rm['wickets_taken'] ?>/<?= (int) $rm['runs_conceded'] ?>
                                </span>
                            <?php endif; ?>
                            <i class="fas fa-chevron-right text-muted small"></i>
                        </div>
                    </a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <!-- 6. Tournament Leaderboards (Top 5) -->
        <div class="pd-section-head">
            <h2 class="pd-section-title"><i class="fas fa-trophy text-warning"></i> Tournament Leaders (Top 5)</h2>
            <a href="../NavBarList/pos_ranking.php" class="pd-section-link">Full Standings <i class="fas fa-arrow-right ms-1"></i></a>
        </div>
        <div class="row g-3">
            <!-- Best Batter Top 5 -->
            <div class="col-lg-4">
                <div class="pd-leader-card">
                    <div class="pd-leader-head">
                        <span class="pd-leader-title"><i class="fas fa-running text-success"></i>Best Batter</span>
                        <span class="badge bg-success-subtle text-success rounded-pill"><?= $myBatRank ? 'You: #' . $myBatRank : 'Top 5' ?></span>
                    </div>
                    <div>
                        <?php if (empty($bestBattingRankings)): ?>
                            <div class="p-4 text-center text-muted small">No batting rankings yet.</div>
                        <?php else: ?>
                            <?php foreach (array_slice($bestBattingRankings, 0, 5) as $idx => $p):
                                $rankNum = $idx + 1;
                                $sr = $p['total_balls'] > 0 ? ($p['total_runs'] / $p['total_balls']) * 100 : 0;
                                $p_modal = $p;
                                $p_modal['total_runs'] = $p['career_runs'] ?: 0;
                                $p_modal['total_wickets'] = $p['career_wickets'] ?: 0;
                                $p_modal['total_matches'] = $p['career_matches'] ?: 0;
                                $p_modal['resolved_avatar'] = resolveDashboardPlayerAvatar($p['profile_image'] ?? null, $p['profile_image_url'] ?? null, $cloudName);
                                ?>
                                <div class="pd-leader-row <?= ((int) $p['player_id'] === $user_id) ? 'is-me' : '' ?>"
                                     onclick='openPlayerCard(<?= htmlspecialchars(json_encode($p_modal), ENT_QUOTES, "UTF-8") ?>)'>
                                    <span class="pd-rank-badge r<?= $rankNum ?>"><?= $rankNum ?></span>
                                    <img src="<?= htmlspecialchars($p_modal['resolved_avatar'], ENT_QUOTES) ?>"
                                         class="pd-leader-avatar"
                                         onerror="this.src='../assets/images/default-player.png'">
                                    <div class="pd-leader-info">
                                        <div class="pd-leader-name"><?= htmlspecialchars($p['name']) ?></div>
                                        <div class="pd-leader-sub"><?= htmlspecialchars($p['team_name'] ?? 'No Team') ?></div>
                                    </div>
                                    <div class="pd-leader-pts">
                                        <div class="pd-leader-score text-success"><?= number_format((float) $p['performance_score']) ?> pts</div>
                                        <div class="pd-leader-metric"><?= (int) $p['total_runs'] ?> R &bull; SR <?= number_format($sr, 0) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="pd-leader-foot">
                        <span class="text-muted fw-semibold">Orange Cap Standings</span>
                        <a href="../NavBarList/best_batter_ranking.php" class="pd-section-link">View All &rarr;</a>
                    </div>
                </div>
            </div>

            <!-- Best Bowler Top 5 -->
            <div class="col-lg-4">
                <div class="pd-leader-card">
                    <div class="pd-leader-head">
                        <span class="pd-leader-title"><i class="fas fa-bowling-ball text-primary"></i>Best Bowler</span>
                        <span class="badge bg-primary-subtle text-primary rounded-pill"><?= $myBowlRank ? 'You: #' . $myBowlRank : 'Top 5' ?></span>
                    </div>
                    <div>
                        <?php if (empty($bestBowlingRankings)): ?>
                            <div class="p-4 text-center text-muted small">No bowling rankings yet.</div>
                        <?php else: ?>
                            <?php foreach (array_slice($bestBowlingRankings, 0, 5) as $idx => $p):
                                $rankNum = $idx + 1;
                                $econ = $p['total_balls'] > 0 ? ($p['total_runs_conceded'] * 6) / $p['total_balls'] : 0;
                                $p_modal = $p;
                                $p_modal['total_runs'] = $p['career_runs'] ?: 0;
                                $p_modal['total_wickets'] = $p['career_wickets'] ?: 0;
                                $p_modal['total_matches'] = $p['career_matches'] ?: 0;
                                $p_modal['resolved_avatar'] = resolveDashboardPlayerAvatar($p['profile_image'] ?? null, $p['profile_image_url'] ?? null, $cloudName);
                                ?>
                                <div class="pd-leader-row <?= ((int) $p['player_id'] === $user_id) ? 'is-me' : '' ?>"
                                     onclick='openPlayerCard(<?= htmlspecialchars(json_encode($p_modal), ENT_QUOTES, "UTF-8") ?>)'>
                                    <span class="pd-rank-badge r<?= $rankNum ?>"><?= $rankNum ?></span>
                                    <img src="<?= htmlspecialchars($p_modal['resolved_avatar'], ENT_QUOTES) ?>"
                                         class="pd-leader-avatar"
                                         onerror="this.src='../assets/images/default-player.png'">
                                    <div class="pd-leader-info">
                                        <div class="pd-leader-name"><?= htmlspecialchars($p['name']) ?></div>
                                        <div class="pd-leader-sub"><?= htmlspecialchars($p['team_name'] ?? 'No Team') ?></div>
                                    </div>
                                    <div class="pd-leader-pts">
                                        <div class="pd-leader-score text-primary"><?= number_format((float) $p['performance_score']) ?> pts</div>
                                        <div class="pd-leader-metric"><?= (int) $p['total_wickets'] ?> W &bull; Ec <?= number_format($econ, 2) ?></div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="pd-leader-foot">
                        <span class="text-muted fw-semibold">Purple Cap Standings</span>
                        <a href="../NavBarList/best_bowler_ranking.php" class="pd-section-link">View All &rarr;</a>
                    </div>
                </div>
            </div>

            <!-- Player of the Series Top 5 -->
            <div class="col-lg-4">
                <div class="pd-leader-card">
                    <div class="pd-leader-head">
                        <span class="pd-leader-title"><i class="fas fa-crown text-warning"></i>Player of Series</span>
                        <span class="badge bg-warning-subtle text-warning-emphasis rounded-pill"><?= $myPosRank ? 'You: #' . $myPosRank : 'Top 5' ?></span>
                    </div>
                    <div>
                        <?php if (empty($bestSeriesRankings)): ?>
                            <div class="p-4 text-center text-muted small">No series rankings yet.</div>
                        <?php else: ?>
                            <?php foreach (array_slice($bestSeriesRankings, 0, 5) as $idx => $p):
                                $rankNum = $idx + 1;
                                $p_modal = $p;
                                $p_modal['total_runs'] = $p['total_runs'] ?: 0;
                                $p_modal['total_wickets'] = $p['total_wickets'] ?: 0;
                                $p_modal['total_matches'] = $p['total_matches'] ?: 0;
                                $p_modal['resolved_avatar'] = resolveDashboardPlayerAvatar($p['profile_image'] ?? null, $p['profile_image_url'] ?? null, $cloudName);
                                ?>
                                <div class="pd-leader-row <?= ((int) $p['player_id'] === $user_id) ? 'is-me' : '' ?>"
                                     onclick='openPlayerCard(<?= htmlspecialchars(json_encode($p_modal), ENT_QUOTES, "UTF-8") ?>)'>
                                    <span class="pd-rank-badge r<?= $rankNum ?>"><?= $rankNum ?></span>
                                    <img src="<?= htmlspecialchars($p_modal['resolved_avatar'], ENT_QUOTES) ?>"
                                         class="pd-leader-avatar"
                                         onerror="this.src='../assets/images/default-player.png'">
                                    <div class="pd-leader-info">
                                        <div class="pd-leader-name"><?= htmlspecialchars($p['name']) ?></div>
                                        <div class="pd-leader-sub"><?= htmlspecialchars($p['team_name'] ?? 'No Team') ?></div>
                                    </div>
                                    <div class="pd-leader-pts">
                                        <div class="pd-leader-score text-dark"><?= number_format((float) $p['points']) ?> pts</div>
                                        <div class="pd-leader-metric"><?= (int) $p['total_runs'] ?>R &bull; <?= (int) $p['total_wickets'] ?>W</div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                    <div class="pd-leader-foot">
                        <span class="text-muted fw-semibold">MVP Impact Points</span>
                        <a href="../NavBarList/pos_ranking.php" class="pd-section-link">View All &rarr;</a>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<!-- Player Card Modal -->
<div class="modal fade" id="playerCardModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-body p-0 text-center position-relative">
                <button type="button"
                    class="btn-close position-absolute top-0 end-0 m-3 z-3 bg-white p-2 rounded-circle shadow-sm"
                    data-bs-dismiss="modal" aria-label="Close"></button>

                <div style="height: 100px; background: linear-gradient(135deg, #07142b 0%, #1e3a8a 100%);"></div>

                <div class="position-relative" style="margin-top: -60px;">
                    <img id="modalPlayerImg" src="../assets/images/default-player.png" alt="Player"
                        class="rounded-3 shadow-lg border border-4 border-white"
                        style="width: 132px; height: 132px; object-fit: cover; object-position: top; background: #fff;"
                        onerror="this.src='../assets/images/default-player.png'">
                </div>

                <div class="p-4 pt-3">
                    <h4 class="fw-bold mb-1 text-dark" id="modalPlayerName">Player Name</h4>
                    <p class="text-muted small mb-4" id="modalTeamName">Team Name</p>

                    <div class="d-flex justify-content-center gap-4 mb-4">
                        <div class="text-center">
                            <h5 class="fw-bold mb-0 text-primary" id="modalMatches">0</h5>
                            <small class="text-secondary text-uppercase" style="font-size: 0.7rem;">Matches</small>
                        </div>
                        <div class="vr bg-light"></div>
                        <div class="text-center">
                            <h5 class="fw-bold mb-0 text-success" id="modalRuns">0</h5>
                            <small class="text-secondary text-uppercase" style="font-size: 0.7rem;">Runs</small>
                        </div>
                        <div class="vr bg-light"></div>
                        <div class="text-center">
                            <h5 class="fw-bold mb-0 text-danger" id="modalWickets">0</h5>
                            <small class="text-secondary text-uppercase" style="font-size: 0.7rem;">Wickets</small>
                        </div>
                    </div>

                    <a id="modalProfileLink" href="#" class="btn btn-primary w-100 rounded-pill py-2 fw-bold shadow-sm">
                        View Full Stats
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    function openPlayerCard(player) {
        const imgPath = player.resolved_avatar
            ? player.resolved_avatar
            : (player.profile_image ? '../uploads/users/' + player.profile_image : '../assets/images/default-player.png');
        document.getElementById('modalPlayerImg').src = imgPath;
        document.getElementById('modalPlayerName').innerText = player.name || 'Player';
        document.getElementById('modalTeamName').innerText = player.team_name || 'No Team';
        document.getElementById('modalMatches').innerText = player.total_matches || 0;
        document.getElementById('modalRuns').innerText = player.total_runs || 0;
        document.getElementById('modalWickets').innerText = player.total_wickets || 0;
        document.getElementById('modalProfileLink').href = '../view/view_player_profile.php?player_id=' + player.player_id;

        const modal = new bootstrap.Modal(document.getElementById('playerCardModal'));
        modal.show();
    }
</script>

<?php require_once '../includes/footer.php'; ?>
