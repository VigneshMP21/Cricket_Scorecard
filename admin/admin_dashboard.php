<?php
// admin/admin_dashboard.php
// Professional Cricket League Admin Operations Dashboard

require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/env_loader.php';
loadProjectEnv(__DIR__ . '/..');
require_login();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$adminId = (int) ($_SESSION['user_id'] ?? 0);
$adminFallbackName = $_SESSION['user_name'] ?? 'Admin';
$cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? $_SERVER['CLOUDINARY_CLOUD_NAME'] ?? getenv('CLOUDINARY_CLOUD_NAME') ?: 'dffnuolqw';

function resolveAdminDashPlayerAvatar(?string $profileImage, ?string $profileImageUrl, string $cloudName): string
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

function resolveAdminDashTeamLogo(?string $teamLogo, ?string $teamLogoPublicId, string $cloudName): string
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

function resolveAdminDashTournamentLogo(?string $logo, ?string $publicId, string $cloudName): string
{
    if (!empty($publicId)) {
        return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $publicId;
    }

    $raw = trim((string) $logo);
    if ($raw !== '') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }
        return '../uploads/tournaments/' . $raw;
    }

    return '';
}

function formatAdminMatchTime(?string $time): string
{
    $raw = trim((string) $time);
    if ($raw === '') {
        return 'TBD';
    }
    $ts = strtotime($raw);
    return $ts !== false ? date('h:i A', $ts) : $raw;
}

// 1. Logged-in Admin Identity
$adminProfile = [];
try {
    $stmt = $pdo->prepare("SELECT id, name, full_name, profile_image, profile_image_url FROM users WHERE id = ?");
    $stmt->execute([$adminId]);
    $adminProfile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $adminProfile = [];
}

$adminDisplayName = trim((string) ($adminProfile['full_name'] ?? '')) !== ''
    ? $adminProfile['full_name']
    : ($adminProfile['name'] ?? $adminFallbackName);

// 2. League Operations Telemetry Stats
$stats = [
    'total_tournaments' => 0,
    'active_tournaments' => 0,
    'total_teams' => 0,
    'total_matches' => 0,
    'total_players' => 0,
    'live_matches' => 0,
    'upcoming_matches' => 0,
    'completed_matches' => 0,
    'total_runs' => 0,
    'total_wickets' => 0,
];

try {
    $todayDate = date('Y-m-d');
    $stats['total_tournaments'] = (int) $pdo->query("SELECT COUNT(*) FROM tournaments")->fetchColumn();
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM tournaments WHERE start_date <= ? AND end_date >= ?");
    $stmt->execute([$todayDate, $todayDate]);
    $stats['active_tournaments'] = (int) $stmt->fetchColumn();

    $stats['total_teams'] = (int) $pdo->query("SELECT COUNT(*) FROM teams")->fetchColumn();
    $stats['total_matches'] = (int) $pdo->query("SELECT COUNT(*) FROM matches")->fetchColumn();
    $stats['total_players'] = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'player'")->fetchColumn();
    $stats['live_matches'] = (int) $pdo->query("SELECT COUNT(*) FROM matches WHERE status IN ('live', 'ongoing')")->fetchColumn();
    $stats['upcoming_matches'] = (int) $pdo->query("SELECT COUNT(*) FROM matches WHERE status IN ('upcoming', 'scheduled')")->fetchColumn();
    $stats['completed_matches'] = (int) $pdo->query("SELECT COUNT(*) FROM matches WHERE status = 'completed'")->fetchColumn();

    $aggRow = $pdo->query("
        SELECT COALESCE(SUM(ms.runs_scored), 0) AS total_runs,
               COALESCE(SUM(ms.wickets_taken), 0) AS total_wickets
        FROM match_statistics ms
        JOIN matches m ON ms.match_id = m.id
        WHERE m.status = 'completed'
    ")->fetch(PDO::FETCH_ASSOC);

    if ($aggRow) {
        $stats['total_runs'] = (int) ($aggRow['total_runs'] ?? 0);
        $stats['total_wickets'] = (int) ($aggRow['total_wickets'] ?? 0);
    }
} catch (PDOException $e) {
    error_log("Admin Dashboard Stats Error: " . $e->getMessage());
}

// 3. Match Operations Queues (Live, Upcoming, Recent Completed + Innings Snapshots)
$liveMatchesList = [];
$upcomingMatchesList = [];
$completedMatchesList = [];
$inningsByMatch = [];

try {
    $liveMatchesList = $pdo->query("
        SELECT m.*,
               t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo, t1.team_logo_public_id AS team1_logo_public_id,
               t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo, t2.team_logo_public_id AS team2_logo_public_id,
               tr.tournament_name
        FROM matches m
        LEFT JOIN teams t1 ON m.team1_id = t1.id
        LEFT JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN tournaments tr ON m.tournament_id = tr.id
        WHERE m.status IN ('live', 'ongoing')
        ORDER BY m.match_date DESC, m.match_time DESC
        LIMIT 3
    ")->fetchAll(PDO::FETCH_ASSOC);

    $upcomingMatchesList = $pdo->query("
        SELECT m.*,
               t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo, t1.team_logo_public_id AS team1_logo_public_id,
               t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo, t2.team_logo_public_id AS team2_logo_public_id,
               tr.tournament_name
        FROM matches m
        LEFT JOIN teams t1 ON m.team1_id = t1.id
        LEFT JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN tournaments tr ON m.tournament_id = tr.id
        WHERE m.status IN ('upcoming', 'scheduled')
        ORDER BY m.match_date ASC, m.match_time ASC, m.id ASC
        LIMIT 4
    ")->fetchAll(PDO::FETCH_ASSOC);

    $completedMatchesList = $pdo->query("
        SELECT m.*,
               t1.team_name AS team1_name, t1.team_code AS team1_code, t1.team_logo AS team1_logo, t1.team_logo_public_id AS team1_logo_public_id,
               t2.team_name AS team2_name, t2.team_code AS team2_code, t2.team_logo AS team2_logo, t2.team_logo_public_id AS team2_logo_public_id,
               tr.tournament_name
        FROM matches m
        LEFT JOIN teams t1 ON m.team1_id = t1.id
        LEFT JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN tournaments tr ON m.tournament_id = tr.id
        WHERE m.status = 'completed'
        ORDER BY m.match_date DESC, m.match_time DESC, m.id DESC
        LIMIT 4
    ")->fetchAll(PDO::FETCH_ASSOC);

    $scoreMatchIds = array_values(array_unique(array_merge(
        array_column($liveMatchesList, 'id'),
        array_column($completedMatchesList, 'id')
    )));

    if (!empty($scoreMatchIds)) {
        $inClause = implode(',', array_map('intval', $scoreMatchIds));
        $innStmt = $pdo->query("
            SELECT match_id, inning_number, batting_team_id, total_runs, wickets, overs_bowled
            FROM innings
            WHERE match_id IN ($inClause) AND inning_number <= 2
            ORDER BY match_id ASC, inning_number ASC
        ");
        foreach ($innStmt->fetchAll(PDO::FETCH_ASSOC) as $innRow) {
            $mid = (int) $innRow['match_id'];
            $tid = (int) $innRow['batting_team_id'];
            $inningsByMatch[$mid][$tid] = $innRow;
        }
    }
} catch (PDOException $e) {
    error_log("Admin Dashboard Matches Query Error: " . $e->getMessage());
}

// 4. Tournaments Overview (Latest 4 Tournaments with Match Completion Progress)
$tournamentsOverview = [];
try {
    $tRows = $pdo->query("
        SELECT t.id, t.tournament_name, t.tournament_code, t.start_date, t.end_date, t.venue, t.overs, t.format,
               t.tournament_logo, t.tournament_logo_public_id,
               (SELECT COUNT(*) FROM teams tm WHERE tm.tournament_id = t.id) AS team_count,
               (SELECT COUNT(*) FROM matches m WHERE m.tournament_id = t.id) AS total_matches,
               (SELECT COUNT(*) FROM matches m WHERE m.tournament_id = t.id AND m.status = 'completed') AS completed_matches
        FROM tournaments t
        ORDER BY CASE WHEN t.start_date <= CURDATE() AND t.end_date >= CURDATE() THEN 0 ELSE 1 END,
                 t.start_date DESC
        LIMIT 4
    ")->fetchAll(PDO::FETCH_ASSOC);

    $todayStr = date('Y-m-d');
    foreach ($tRows as $tRow) {
        if ($todayStr < (string) $tRow['start_date']) {
            $tRow['calc_status'] = 'upcoming';
        } elseif ($todayStr <= (string) $tRow['end_date']) {
            $tRow['calc_status'] = 'ongoing';
        } else {
            $tRow['calc_status'] = 'completed';
        }
        $tournamentsOverview[] = $tRow;
    }
} catch (PDOException $e) {
    $tournamentsOverview = [];
}

// 5. Performance Leaderboards (Top 5 Batters, Top 5 Bowlers, Top 5 Player of the Series)
$topBatters = [];
$topBowlers = [];
$bestSeriesRankings = [];
$hasCompletedMatches = $stats['completed_matches'] > 0;

if ($hasCompletedMatches) {
    try {
        $topBatters = $pdo->query("
            SELECT p.id AS player_id,
                   p.name,
                   p.profile_image,
                   p.profile_image_url,
                   COALESCE((
                       SELECT t2.team_name
                       FROM team_players tp2
                       JOIN teams t2 ON tp2.team_id = t2.id
                       WHERE tp2.player_id = p.id
                       ORDER BY tp2.id DESC
                       LIMIT 1
                   ), 'No Team') AS team_name,
                   COALESCE(SUM(ms.runs_scored), 0) AS total_runs,
                   COALESCE(SUM(ms.balls_faced), 0) AS total_balls,
                   COALESCE(SUM(ms.wickets_taken), 0) AS total_wickets,
                   COUNT(DISTINCT ms.match_id) AS total_matches
            FROM users p
            INNER JOIN match_statistics ms ON p.id = ms.player_id
            INNER JOIN matches m ON ms.match_id = m.id
            WHERE p.role = 'player' AND m.status = 'completed'
            GROUP BY p.id, p.name, p.profile_image, p.profile_image_url
            HAVING total_runs > 0
            ORDER BY total_runs DESC, total_balls ASC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($topBatters as &$tb) {
            $tb['avatar_url'] = resolveAdminDashPlayerAvatar($tb['profile_image'] ?? null, $tb['profile_image_url'] ?? null, $cloudName);
        }
        unset($tb);

        $topBowlers = $pdo->query("
            SELECT p.id AS player_id,
                   p.name,
                   p.profile_image,
                   p.profile_image_url,
                   COALESCE((
                       SELECT t2.team_name
                       FROM team_players tp2
                       JOIN teams t2 ON tp2.team_id = t2.id
                       WHERE tp2.player_id = p.id
                       ORDER BY tp2.id DESC
                       LIMIT 1
                   ), 'No Team') AS team_name,
                   COALESCE(SUM(ms.runs_scored), 0) AS total_runs,
                   COALESCE(SUM(ms.wickets_taken), 0) AS total_wickets,
                   COALESCE(SUM(ms.runs_conceded), 0) AS total_conceded,
                   COUNT(DISTINCT ms.match_id) AS total_matches
            FROM users p
            INNER JOIN match_statistics ms ON p.id = ms.player_id
            INNER JOIN matches m ON ms.match_id = m.id
            WHERE p.role = 'player' AND m.status = 'completed'
            GROUP BY p.id, p.name, p.profile_image, p.profile_image_url
            HAVING total_wickets > 0
            ORDER BY total_wickets DESC, total_conceded ASC
            LIMIT 5
        ")->fetchAll(PDO::FETCH_ASSOC);

        foreach ($topBowlers as &$tw) {
            $tw['avatar_url'] = resolveAdminDashPlayerAvatar($tw['profile_image'] ?? null, $tw['profile_image_url'] ?? null, $cloudName);
        }
        unset($tw);

        // Accurate Player of the Series Top 5
        $completed_matches = $pdo->query("SELECT id, winner_id FROM matches WHERE status = 'completed'")->fetchAll(PDO::FETCH_KEY_PAIR);
        if (!empty($completed_matches)) {
            $completed_ids_str = implode(',', array_map('intval', array_keys($completed_matches)));
            $all_stats = $pdo->query("SELECT * FROM match_statistics WHERE match_id IN ($completed_ids_str)")->fetchAll(PDO::FETCH_ASSOC);

            $all_fielding = $pdo->query("
                SELECT match_id, fielder_id,
                       COUNT(CASE WHEN wicket_type='caught' THEN 1 END) AS catches,
                       COUNT(CASE WHEN wicket_type='run out' THEN 1 END) AS run_outs,
                       COUNT(CASE WHEN wicket_type='stumped' THEN 1 END) AS stumpings
                FROM ball_by_ball
                WHERE match_id IN ($completed_ids_str) AND fielder_id IS NOT NULL
                GROUP BY match_id, fielder_id
            ")->fetchAll(PDO::FETCH_ASSOC);

            $dismissals = $pdo->query("
                SELECT match_id, wicket_player_id
                FROM ball_by_ball
                WHERE match_id IN ($completed_ids_str) AND wicket_player_id IS NOT NULL
            ")->fetchAll(PDO::FETCH_ASSOC);
            $out_map = [];
            foreach ($dismissals as $d) {
                $out_map[$d['match_id']][$d['wicket_player_id']] = true;
            }

            $all_players = $pdo->query("
                SELECT u.id, u.name, u.profile_image, u.profile_image_url,
                       COALESCE((
                           SELECT tp2.team_id
                           FROM team_players tp2
                           WHERE tp2.player_id = u.id
                           ORDER BY tp2.id DESC
                           LIMIT 1
                       ), u.team_id) AS team_id,
                       COALESCE((
                           SELECT t2.team_name
                           FROM team_players tp2
                           JOIN teams t2 ON tp2.team_id = t2.id
                           WHERE tp2.player_id = u.id
                           ORDER BY tp2.id DESC
                           LIMIT 1
                       ), 'No Team') AS team_name
                FROM users u
                WHERE u.role = 'player'
            ")->fetchAll(PDO::FETCH_ASSOC);

            $player_info = [];
            $player_data = [];
            foreach ($all_players as $pl) {
                $player_info[$pl['id']] = $pl;
                $player_data[$pl['id']] = [
                    'matches' => [],
                    'career_runs' => 0,
                    'career_wickets' => 0,
                ];
            }

            foreach ($all_stats as $s) {
                $pid = $s['player_id'];
                $mid = $s['match_id'];
                if (!isset($player_data[$pid])) {
                    continue;
                }
                if (!isset($player_data[$pid]['matches'][$mid])) {
                    $player_data[$pid]['matches'][$mid] = [
                        'bat' => ['runs' => 0, 'balls' => 0],
                        'bowl' => ['wickets' => 0, 'conceded' => 0, 'legal_balls' => 0],
                        'field' => ['catches' => 0, 'run_outs' => 0, 'stumpings' => 0],
                    ];
                }
                $player_data[$pid]['matches'][$mid]['bat']['runs'] += (int) $s['runs_scored'];
                $player_data[$pid]['matches'][$mid]['bat']['balls'] += (int) $s['balls_faced'];
                $player_data[$pid]['matches'][$mid]['bowl']['wickets'] += (int) $s['wickets_taken'];
                $player_data[$pid]['matches'][$mid]['bowl']['conceded'] += (int) $s['runs_conceded'];

                $parts = explode('.', (string) ($s['overs_bowled'] ?? '0.0'));
                $ovInt = isset($parts[0]) ? (int) $parts[0] : 0;
                $blInt = isset($parts[1]) ? (int) $parts[1] : 0;
                $player_data[$pid]['matches'][$mid]['bowl']['legal_balls'] += ($ovInt * 6 + $blInt);

                $player_data[$pid]['career_runs'] += (int) $s['runs_scored'];
                $player_data[$pid]['career_wickets'] += (int) $s['wickets_taken'];
            }

            foreach ($all_fielding as $f) {
                $pid = $f['fielder_id'];
                $mid = $f['match_id'];
                if (!isset($player_data[$pid])) {
                    continue;
                }
                if (!isset($player_data[$pid]['matches'][$mid])) {
                    $player_data[$pid]['matches'][$mid] = [
                        'bat' => ['runs' => 0, 'balls' => 0],
                        'bowl' => ['wickets' => 0, 'conceded' => 0, 'legal_balls' => 0],
                        'field' => ['catches' => 0, 'run_outs' => 0, 'stumpings' => 0],
                    ];
                }
                $player_data[$pid]['matches'][$mid]['field'] = [
                    'catches' => (int) $f['catches'],
                    'run_outs' => (int) $f['run_outs'],
                    'stumpings' => (int) $f['stumpings'],
                ];
            }

            $scores = [];
            $rankings_data = [];
            foreach ($player_data as $pid => $data) {
                $total_points = 0;
                $matches_played = count($data['matches']);
                if ($matches_played === 0) {
                    continue;
                }

                $matches_30_runs = 0;
                $matches_with_wickets = 0;

                foreach ($data['matches'] as $mid => $m_stats) {
                    $match_points = 0;
                    $runs = $m_stats['bat']['runs'];
                    $balls = $m_stats['bat']['balls'];
                    $is_out = isset($out_map[$mid][$pid]);

                    $match_points += $runs;
                    if ($runs >= 100) {
                        $match_points += 20;
                    } elseif ($runs >= 50) {
                        $match_points += 10;
                    }

                    if ($balls > 0) {
                        $sr = ($runs / $balls) * 100;
                        if ($sr >= 150) {
                            $match_points += 10;
                        } elseif ($sr >= 120) {
                            $match_points += 5;
                        }
                    }
                    if ($runs === 0 && $is_out) {
                        $match_points -= 5;
                    }

                    $wickets = $m_stats['bowl']['wickets'];
                    $conceded = $m_stats['bowl']['conceded'];
                    $legal_balls = $m_stats['bowl']['legal_balls'];

                    $match_points += ($wickets * 25);
                    if ($wickets >= 5) {
                        $match_points += 20;
                    } elseif ($wickets >= 3) {
                        $match_points += 10;
                    }

                    if ($legal_balls >= 12) {
                        $econ = ($conceded / $legal_balls) * 6;
                        if ($econ <= 6.0) {
                            $match_points += 10;
                        } elseif ($econ <= 7.5) {
                            $match_points += 5;
                        }
                    }

                    $match_points += ($m_stats['field']['catches'] * 8);
                    $match_points += ($m_stats['field']['run_outs'] * 12);
                    $match_points += ($m_stats['field']['stumpings'] * 10);

                    $p_team = $player_info[$pid]['team_id'];
                    if (isset($completed_matches[$mid]) && (int) $completed_matches[$mid] === (int) $p_team) {
                        $match_points += 5;
                    }

                    $total_points += $match_points;
                    if ($runs >= 30) {
                        $matches_30_runs++;
                    }
                    if ($wickets >= 1) {
                        $matches_with_wickets++;
                    }
                }

                if ($matches_played >= 3) {
                    $total_points += 10;
                }
                if ($matches_30_runs >= 3) {
                    $total_points += 10;
                }
                if ($matches_with_wickets >= 3) {
                    $total_points += 10;
                }

                if ($total_points > 0) {
                    $scores[$pid] = $total_points;
                    $rankings_data[$pid] = [
                        'player_id' => $pid,
                        'name' => $player_info[$pid]['name'],
                        'profile_image' => $player_info[$pid]['profile_image'],
                        'profile_image_url' => $player_info[$pid]['profile_image_url'] ?? '',
                        'avatar_url' => resolveAdminDashPlayerAvatar(
                            $player_info[$pid]['profile_image'] ?? null,
                            $player_info[$pid]['profile_image_url'] ?? null,
                            $cloudName
                        ),
                        'team_name' => $player_info[$pid]['team_name'],
                        'points' => $total_points,
                        'total_matches' => $matches_played,
                        'total_runs' => $data['career_runs'],
                        'total_wickets' => $data['career_wickets'],
                    ];
                }
            }

            arsort($scores);
            foreach (array_slice(array_keys($scores), 0, 5) as $pid) {
                $bestSeriesRankings[] = $rankings_data[$pid];
            }
        }
    } catch (PDOException $e) {
        error_log("Admin Dashboard Rankings Error: " . $e->getMessage());
    }
}

$page_title = "Admin Dashboard";
require_once '../includes/header.php';
?>

<style>
    .admin-dashboard-shell {
        background: linear-gradient(180deg, #f1f5f9 0%, #f8fafc 45%, #eef2f7 100%);
        min-height: calc(100vh - 110px);
        padding: 24px 16px 48px;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        color: #0f172a;
        overflow-x: hidden;
    }

    .ops-container {
        max-width: 1240px;
        margin: 0 auto;
    }

    /* 1. Admin Broadcast Hero */
    .ops-hero {
        position: relative;
        overflow: hidden;
        border-radius: 22px;
        background: linear-gradient(135deg, #07142b 0%, #102a5c 52%, #1d4ed8 100%);
        color: #ffffff;
        padding: 24px 28px;
        margin-bottom: 20px;
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.16);
    }

    .ops-hero::after {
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

    .ops-hero-inner {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
    }

    .ops-hero-copy {
        flex: 1 1 430px;
        min-width: 0;
    }

    .ops-eyebrow {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
        margin-bottom: 8px;
    }

    .ops-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 0.05em;
        text-transform: uppercase;
        padding: 4px 10px;
        border-radius: 999px;
        white-space: nowrap;
    }

    .ops-pill-console {
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.22);
        color: #e2e8f0;
    }

    .ops-pill-live {
        background: #dc2626;
        color: #ffffff;
        box-shadow: 0 4px 12px rgba(220, 38, 38, 0.35);
    }

    .ops-pill-standby {
        background: rgba(16, 185, 129, 0.2);
        border: 1px solid rgba(16, 185, 129, 0.45);
        color: #6ee7b7;
    }

    .ops-pill-queue {
        background: rgba(250, 204, 21, 0.18);
        border: 1px solid rgba(250, 204, 21, 0.42);
        color: #fef08a;
    }

    .ops-pulse-dot {
        width: 7px;
        height: 7px;
        border-radius: 50%;
        background: #ffffff;
        display: inline-block;
        animation: opsPulse 1.5s infinite;
    }

    @keyframes opsPulse {
        0%, 100% { opacity: 1; transform: scale(1); }
        50% { opacity: 0.4; transform: scale(1.25); }
    }

    .ops-hero-title {
        font-size: clamp(1.35rem, 2.5vw, 1.85rem);
        font-weight: 800;
        letter-spacing: -0.02em;
        line-height: 1.2;
        margin: 0 0 4px;
        color: #ffffff;
    }

    .ops-hero-subtitle {
        font-size: 0.86rem;
        color: #cbd5e1;
        margin: 0;
        line-height: 1.45;
    }

    .ops-hero-actions {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 9px;
        flex: 0 0 auto;
    }

    .ops-hero-btn {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
        padding: 10px 16px;
        border-radius: 12px;
        font-size: 0.8rem;
        font-weight: 700;
        text-decoration: none;
        transition: all 0.18s ease;
        white-space: nowrap;
        border: 1px solid transparent;
    }

    .ops-hero-btn-primary {
        background: linear-gradient(135deg, #facc15 0%, #eab308 100%);
        color: #0f172a;
        box-shadow: 0 6px 16px rgba(234, 179, 8, 0.32);
    }

    .ops-hero-btn-primary:hover {
        background: linear-gradient(135deg, #fde047 0%, #facc15 100%);
        color: #0f172a;
        transform: translateY(-1px);
    }

    .ops-hero-btn-glass {
        background: rgba(255, 255, 255, 0.12);
        border-color: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    .ops-hero-btn-glass:hover {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
        transform: translateY(-1px);
    }

    /* 2. Telemetry KPI Strip */
    .ops-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 22px;
    }

    .ops-kpi-card {
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 14px 15px;
        text-decoration: none;
        color: inherit;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        transition: transform 0.18s ease, box-shadow 0.18s ease, border-color 0.18s ease;
        min-width: 0;
    }

    a.ops-kpi-card:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
        border-color: #93c5fd;
    }

    .ops-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
    }

    .ops-kpi-label {
        font-size: 0.7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ops-kpi-icon {
        width: 30px;
        height: 30px;
        border-radius: 9px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8rem;
        flex-shrink: 0;
    }

    .ops-kpi-value {
        font-size: 1.45rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.15;
        font-variant-numeric: tabular-nums;
        margin-bottom: 3px;
    }

    .ops-kpi-sub {
        font-size: 0.72rem;
        color: #64748b;
        font-weight: 600;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Section Header */
    .ops-section-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 12px;
    }

    .ops-section-title {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 0.82rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: #1e293b;
        margin: 0;
    }

    .ops-section-link {
        font-size: 0.78rem;
        font-weight: 700;
        color: #1d4ed8;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }

    .ops-section-link:hover {
        text-decoration: underline;
    }

    /* 3. Match Operations Desk */
    .ops-ops-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.3fr) minmax(0, 1fr);
        gap: 18px;
        margin-bottom: 24px;
        align-items: start;
    }

    .ops-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
        overflow: hidden;
        margin-bottom: 18px;
    }

    .ops-panel:last-child {
        margin-bottom: 0;
    }

    .ops-panel-head {
        padding: 13px 18px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .ops-panel-title {
        font-size: 0.9rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .ops-panel-body {
        padding: 14px 18px;
    }

    /* Live Match Broadcast Desk */
    .ops-live-card {
        background: linear-gradient(135deg, #0f172a 0%, #1e293b 100%);
        border: 1px solid rgba(239, 68, 68, 0.45);
        border-radius: 16px;
        padding: 16px;
        color: #ffffff;
        margin-bottom: 12px;
        box-shadow: 0 12px 24px rgba(15, 23, 42, 0.14);
    }

    .ops-live-card:last-child {
        margin-bottom: 0;
    }

    .ops-live-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 14px;
        flex-wrap: wrap;
    }

    .ops-live-meta {
        font-size: 0.74rem;
        font-weight: 600;
        color: #cbd5e1;
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .ops-live-teams {
        display: grid;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        align-items: center;
        gap: 12px;
        margin-bottom: 14px;
    }

    .ops-team-col {
        display: flex;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .ops-team-col.is-right {
        flex-direction: row-reverse;
        text-align: right;
    }

    .ops-team-logo-sq {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        object-fit: contain;
        background: #ffffff;
        padding: 4px;
        border: 1px solid rgba(226, 232, 240, 0.9);
        flex-shrink: 0;
    }

    .ops-team-text {
        min-width: 0;
    }

    .ops-team-title {
        font-size: 0.9rem;
        font-weight: 800;
        color: #ffffff;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ops-team-score {
        font-size: 0.82rem;
        font-weight: 700;
        color: #fde047;
        font-variant-numeric: tabular-nums;
    }

    .ops-vs-circle {
        width: 34px;
        height: 34px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.22);
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.7rem;
        font-weight: 800;
    }

    .ops-live-actions {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        padding-top: 12px;
        border-top: 1px solid rgba(255, 255, 255, 0.12);
    }

    .ops-btn-score {
        background: #dc2626;
        color: #ffffff;
        border-radius: 999px;
        padding: 7px 14px;
        font-size: 0.78rem;
        font-weight: 700;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 6px;
        flex: 1 1 auto;
        justify-content: center;
    }

    .ops-btn-score:hover {
        background: #b91c1c;
        color: #ffffff;
    }

    .ops-btn-live-ghost {
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.2);
        color: #ffffff;
        border-radius: 999px;
        padding: 7px 12px;
        font-size: 0.76rem;
        font-weight: 700;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
    }

    .ops-btn-live-ghost:hover {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    /* Standby Box */
    .ops-standby-box {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 14px;
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 14px;
        padding: 14px 16px;
        flex-wrap: wrap;
    }

    /* Upcoming Queue Row */
    .ops-fixture-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid #f1f5f9;
    }

    .ops-fixture-row:first-child {
        padding-top: 2px;
    }

    .ops-fixture-row:last-child {
        border-bottom: none;
        padding-bottom: 2px;
    }

    .ops-fixture-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
        flex: 1;
    }

    .ops-date-box {
        width: 52px;
        border-radius: 12px;
        background: #eff6ff;
        border: 1px solid #dbeafe;
        padding: 6px 4px;
        text-align: center;
        flex-shrink: 0;
    }

    .ops-date-day {
        font-size: 0.95rem;
        font-weight: 800;
        color: #1d4ed8;
        line-height: 1.1;
    }

    .ops-date-month {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #475569;
    }

    .ops-fixture-info {
        min-width: 0;
        flex: 1;
    }

    .ops-fixture-matchup {
        display: flex;
        align-items: center;
        gap: 7px;
        font-size: 0.88rem;
        font-weight: 700;
        color: #0f172a;
        margin-bottom: 3px;
        flex-wrap: wrap;
    }

    .ops-mini-logo {
        width: 22px;
        height: 22px;
        border-radius: 6px;
        object-fit: contain;
        background: #ffffff;
        border: 1px solid #e2e8f0;
        padding: 1px;
        flex-shrink: 0;
    }

    .ops-fixture-sub {
        font-size: 0.74rem;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .ops-type-tag {
        background: #eef2ff;
        color: #4338ca;
        font-size: 0.66rem;
        font-weight: 800;
        padding: 2px 7px;
        border-radius: 999px;
        text-transform: uppercase;
        letter-spacing: 0.03em;
    }

    .ops-fixture-actions {
        display: flex;
        align-items: center;
        gap: 6px;
        flex-shrink: 0;
    }

    .ops-btn-start {
        background: #059669;
        color: #ffffff;
        border-radius: 999px;
        padding: 6px 12px;
        font-size: 0.74rem;
        font-weight: 700;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        white-space: nowrap;
    }

    .ops-btn-start:hover {
        background: #047857;
        color: #ffffff;
    }

    .ops-btn-icon {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        border: 1px solid #e2e8f0;
        background: #ffffff;
        color: #475569;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.74rem;
        text-decoration: none;
    }

    .ops-btn-icon:hover {
        background: #f8fafc;
        color: #1d4ed8;
        border-color: #93c5fd;
    }

    /* Management Dock */
    .ops-dock-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .ops-dock-tile {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 12px;
        border-radius: 14px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        text-decoration: none;
        color: #0f172a;
        transition: all 0.16s ease;
        min-width: 0;
    }

    .ops-dock-tile:hover {
        background: #eff6ff;
        border-color: #93c5fd;
        transform: translateY(-1px);
    }

    .ops-dock-icon {
        width: 36px;
        height: 36px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.92rem;
        flex-shrink: 0;
    }

    .ops-dock-copy {
        min-width: 0;
    }

    .ops-dock-name {
        font-size: 0.82rem;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ops-dock-sub {
        font-size: 0.69rem;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Recent Results */
    .ops-result-item {
        padding: 11px 0;
        border-bottom: 1px solid #f1f5f9;
        display: block;
        text-decoration: none;
        color: inherit;
    }

    .ops-result-item:first-child {
        padding-top: 2px;
    }

    .ops-result-item:last-child {
        border-bottom: none;
        padding-bottom: 2px;
    }

    .ops-result-item:hover .ops-result-winner {
        text-decoration: underline;
    }

    .ops-result-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 6px;
        font-size: 0.72rem;
        color: #64748b;
        font-weight: 600;
    }

    .ops-result-scores {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 5px;
    }

    .ops-result-team {
        display: flex;
        align-items: center;
        gap: 6px;
        min-width: 0;
        flex: 1;
        font-size: 0.82rem;
        font-weight: 700;
        color: #0f172a;
    }

    .ops-result-team-name {
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ops-result-num {
        font-size: 0.78rem;
        font-weight: 800;
        color: #1e293b;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    .ops-result-winner {
        font-size: 0.74rem;
        font-weight: 700;
        color: #059669;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    /* 4. Tournaments Overview Grid */
    .ops-tournaments-grid {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 14px;
        margin-bottom: 24px;
    }

    .ops-tourn-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 15px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        gap: 12px;
        min-width: 0;
    }

    .ops-tourn-head {
        display: flex;
        align-items: flex-start;
        gap: 10px;
    }

    .ops-tourn-logo {
        width: 40px;
        height: 40px;
        border-radius: 10px;
        object-fit: contain;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        padding: 3px;
        flex-shrink: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        color: #1d4ed8;
    }

    .ops-tourn-name {
        font-size: 0.88rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.25;
        margin-bottom: 3px;
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
    }

    .ops-tourn-meta {
        font-size: 0.72rem;
        color: #64748b;
    }

    .ops-progress-wrap {
        background: #e2e8f0;
        height: 6px;
        border-radius: 999px;
        overflow: hidden;
        margin: 6px 0 4px;
    }

    .ops-progress-fill {
        height: 100%;
        border-radius: 999px;
        background: linear-gradient(90deg, #1d4ed8, #10b981);
    }

    .ops-tourn-links {
        display: flex;
        gap: 6px;
    }

    .ops-tourn-btn {
        flex: 1;
        text-align: center;
        font-size: 0.72rem;
        font-weight: 700;
        padding: 6px 8px;
        border-radius: 9px;
        border: 1px solid #e2e8f0;
        background: #f8fafc;
        color: #334155;
        text-decoration: none;
        white-space: nowrap;
    }

    .ops-tourn-btn:hover {
        background: #eff6ff;
        color: #1d4ed8;
        border-color: #93c5fd;
    }

    /* 5. Leaderboards */
    .ops-lb-tabs {
        display: none;
        gap: 8px;
        margin-bottom: 12px;
        background: #e2e8f0;
        padding: 4px;
        border-radius: 12px;
    }

    .ops-lb-tab-btn {
        flex: 1;
        border: none;
        background: transparent;
        color: #475569;
        font-size: 0.76rem;
        font-weight: 700;
        padding: 8px 6px;
        border-radius: 9px;
        cursor: pointer;
        white-space: nowrap;
    }

    .ops-lb-tab-btn.is-active {
        background: #ffffff;
        color: #0f172a;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.08);
    }

    .ops-lb-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr));
        gap: 16px;
    }

    .ops-lb-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        overflow: hidden;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
    }

    .ops-lb-head {
        padding: 13px 16px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
    }

    .ops-lb-title {
        font-size: 0.88rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .ops-lb-more {
        font-size: 0.72rem;
        font-weight: 700;
        color: #1d4ed8;
        text-decoration: none;
        white-space: nowrap;
    }

    .ops-lb-more:hover {
        text-decoration: underline;
    }

    .ops-lb-row {
        display: flex;
        align-items: center;
        gap: 10px;
        padding: 11px 16px;
        border-bottom: 1px solid #f1f5f9;
        cursor: pointer;
        transition: background 0.14s ease;
    }

    .ops-lb-row:last-child {
        border-bottom: none;
    }

    .ops-lb-row:hover {
        background: #f8fafc;
    }

    .ops-rank-badge {
        width: 24px;
        height: 24px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.74rem;
        font-weight: 800;
        background: #f1f5f9;
        color: #64748b;
        flex-shrink: 0;
    }

    .ops-rank-1 { background: #fef3c7; color: #b45309; }
    .ops-rank-2 { background: #e2e8f0; color: #334155; }
    .ops-rank-3 { background: #ffedd5; color: #c2410c; }

    .ops-player-avatar {
        width: 38px;
        height: 38px;
        border-radius: 50%;
        object-fit: cover;
        object-position: top;
        border: 1.5px solid #e2e8f0;
        flex-shrink: 0;
        background: #f8fafc;
    }

    .ops-player-meta {
        min-width: 0;
        flex: 1;
    }

    .ops-player-name {
        font-size: 0.85rem;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ops-player-team {
        font-size: 0.72rem;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .ops-stat-pill {
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        white-space: nowrap;
        font-variant-numeric: tabular-nums;
    }

    /* Responsive Breakpoints */
    @media (max-width: 1100px) {
        .ops-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }

        .ops-tournaments-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 991px) {
        .ops-ops-grid {
            grid-template-columns: 1fr;
        }

        .ops-lb-tabs {
            display: flex;
        }

        .ops-lb-grid {
            grid-template-columns: 1fr;
        }

        .ops-lb-card {
            display: none;
        }

        .ops-lb-card.is-mobile-active {
            display: block;
        }
    }

    @media (max-width: 767px) {
        .admin-dashboard-shell {
            padding: 16px 12px 36px;
        }

        .ops-hero {
            padding: 20px 18px;
            border-radius: 18px;
        }

        .ops-hero-actions {
            width: 100%;
        }

        .ops-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .ops-tournaments-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 480px) {
        .admin-dashboard-shell {
            padding: 14px 10px 30px;
        }

        .ops-hero {
            padding: 16px 14px;
            margin-bottom: 14px;
        }

        .ops-hero-btn {
            padding: 9px 10px;
            font-size: 0.74rem;
        }

        .ops-panel-head,
        .ops-panel-body {
            padding-left: 14px;
            padding-right: 14px;
        }

        .ops-team-logo-sq {
            width: 40px;
            height: 40px;
            border-radius: 10px;
        }

        .ops-team-title {
            font-size: 0.8rem;
        }

        .ops-fixture-row {
            flex-direction: column;
            align-items: stretch;
            gap: 10px;
        }

        .ops-fixture-actions {
            justify-content: flex-end;
        }

        .ops-dock-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 8px;
        }

        .ops-dock-tile {
            padding: 10px;
        }
    }

    @media (max-width: 400px) {
        .ops-hero-actions {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 7px;
        }

        .ops-hero-btn {
            padding: 8px 6px;
            font-size: 0.7rem;
        }

        .ops-dock-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 7px;
        }

        .ops-dock-tile {
            padding: 9px 8px;
            gap: 8px;
        }

        .ops-dock-icon {
            width: 30px;
            height: 30px;
            font-size: 0.8rem;
        }

        .ops-kpi-value {
            font-size: 1.28rem;
        }

        .ops-live-teams {
            gap: 6px;
        }

        .ops-team-col {
            gap: 7px;
        }

        .ops-vs-circle {
            width: 28px;
            height: 28px;
            font-size: 0.65rem;
        }
    }
</style>

<div class="admin-dashboard-shell">
    <div class="ops-container">
        <!-- 1. Broadcast Admin Command Hero -->
        <section class="ops-hero">
            <div class="ops-hero-inner">
                <div class="ops-hero-copy">
                    <div class="ops-eyebrow">
                        <span class="ops-pill ops-pill-console">
                            <i class="fas fa-shield-alt"></i> League Control Center
                        </span>
                        <?php if ($stats['live_matches'] > 0): ?>
                            <span class="ops-pill ops-pill-live">
                                <span class="ops-pulse-dot"></span> <?= $stats['live_matches'] ?> Live Now
                            </span>
                        <?php else: ?>
                            <span class="ops-pill ops-pill-standby">
                                <i class="fas fa-check-circle"></i> Match Desk Ready
                            </span>
                        <?php endif; ?>
                        <span class="ops-pill ops-pill-queue">
                            <i class="fas fa-calendar-day"></i> <?= $stats['upcoming_matches'] ?> Scheduled
                        </span>
                    </div>
                    <h1 class="ops-hero-title">Welcome back, <?= htmlspecialchars($adminDisplayName) ?></h1>
                    <p class="ops-hero-subtitle">
                        Operate live scorecards, launch upcoming fixtures, manage tournaments &amp; point tables, and broadcast alerts.
                    </p>
                </div>

                <div class="ops-hero-actions">
                    <a href="create_match.php" class="ops-hero-btn ops-hero-btn-primary">
                        <i class="fas fa-plus-circle"></i> Schedule Match
                    </a>
                    <a href="create_team.php" class="ops-hero-btn ops-hero-btn-glass">
                        <i class="fas fa-users"></i> Create Team
                    </a>
                    <a href="create_tournament.php" class="ops-hero-btn ops-hero-btn-glass">
                        <i class="fas fa-trophy"></i> New Tournament
                    </a>
                    <a href="../NavBarList/notification_manager.php" class="ops-hero-btn ops-hero-btn-glass">
                        <i class="fas fa-bell"></i> Notifications
                    </a>
                </div>
            </div>
        </section>

        <!-- 2. Telemetry KPI Strip -->
        <section class="ops-kpi-grid" aria-label="League Telemetry">
            <a href="../NavBarList/tournament_list.php" class="ops-kpi-card">
                <div class="ops-kpi-top">
                    <span class="ops-kpi-label">Tournaments</span>
                    <span class="ops-kpi-icon bg-primary-subtle text-primary"><i class="fas fa-trophy"></i></span>
                </div>
                <div class="ops-kpi-value"><?= number_format($stats['total_tournaments']) ?></div>
                <div class="ops-kpi-sub"><?= $stats['active_tournaments'] ?> Active Now</div>
            </a>

            <a href="../NavBarList/teams.php" class="ops-kpi-card">
                <div class="ops-kpi-top">
                    <span class="ops-kpi-label">Teams</span>
                    <span class="ops-kpi-icon bg-success-subtle text-success"><i class="fas fa-shield-alt"></i></span>
                </div>
                <div class="ops-kpi-value"><?= number_format($stats['total_teams']) ?></div>
                <div class="ops-kpi-sub">Registered Squads</div>
            </a>

            <a href="../NavBarList/players_list.php" class="ops-kpi-card">
                <div class="ops-kpi-top">
                    <span class="ops-kpi-label">Players</span>
                    <span class="ops-kpi-icon bg-info-subtle text-info"><i class="fas fa-user-friends"></i></span>
                </div>
                <div class="ops-kpi-value"><?= number_format($stats['total_players']) ?></div>
                <div class="ops-kpi-sub">Player Roster</div>
            </a>

            <a href="../NavBarList/matches.php" class="ops-kpi-card">
                <div class="ops-kpi-top">
                    <span class="ops-kpi-label">Live / Next</span>
                    <span class="ops-kpi-icon bg-danger-subtle text-danger"><i class="fas fa-broadcast-tower"></i></span>
                </div>
                <div class="ops-kpi-value"><?= $stats['live_matches'] ?> / <?= $stats['upcoming_matches'] ?></div>
                <div class="ops-kpi-sub">Match Operations</div>
            </a>

            <a href="../NavBarList/matches.php" class="ops-kpi-card">
                <div class="ops-kpi-top">
                    <span class="ops-kpi-label">Completed</span>
                    <span class="ops-kpi-icon bg-warning-subtle text-warning"><i class="fas fa-flag-checkered"></i></span>
                </div>
                <div class="ops-kpi-value"><?= number_format($stats['completed_matches']) ?></div>
                <div class="ops-kpi-sub">Of <?= number_format($stats['total_matches']) ?> Total</div>
            </a>

            <div class="ops-kpi-card">
                <div class="ops-kpi-top">
                    <span class="ops-kpi-label">League Runs</span>
                    <span class="ops-kpi-icon bg-secondary-subtle text-secondary"><i class="fas fa-fire"></i></span>
                </div>
                <div class="ops-kpi-value"><?= number_format($stats['total_runs']) ?></div>
                <div class="ops-kpi-sub"><?= number_format($stats['total_wickets']) ?> Wickets Taken</div>
            </div>
        </section>

        <!-- 3. Match Operations Desk -->
        <section class="ops-ops-grid">
            <!-- Left Column: Live Match Control + Upcoming Fixture Queue -->
            <div>
                <div class="ops-panel">
                    <div class="ops-panel-head">
                        <h2 class="ops-panel-title">
                            <i class="fas fa-satellite-dish text-danger"></i>
                            Live Match Control
                        </h2>
                        <a href="../NavBarList/matches.php" class="ops-section-link">
                            All Matches <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                    <div class="ops-panel-body">
                        <?php if (empty($liveMatchesList)): ?>
                            <div class="ops-standby-box">
                                <div>
                                    <div class="fw-bold text-dark small mb-1">No live match in progress right now</div>
                                    <div class="text-secondary" style="font-size: 0.76rem;">
                                        Start one of your scheduled matches below or create a new fixture.
                                    </div>
                                </div>
                                <a href="create_match.php" class="btn btn-sm btn-primary rounded-pill fw-bold px-3">
                                    <i class="fas fa-plus me-1"></i>Schedule Match
                                </a>
                            </div>
                        <?php else: ?>
                            <?php foreach ($liveMatchesList as $lm): ?>
                                <?php
                                $mid = (int) $lm['id'];
                                $t1Logo = resolveAdminDashTeamLogo($lm['team1_logo'] ?? null, $lm['team1_logo_public_id'] ?? null, $cloudName);
                                $t2Logo = resolveAdminDashTeamLogo($lm['team2_logo'] ?? null, $lm['team2_logo_public_id'] ?? null, $cloudName);
                                $t1Inn = $inningsByMatch[$mid][(int) $lm['team1_id']] ?? null;
                                $t2Inn = $inningsByMatch[$mid][(int) $lm['team2_id']] ?? null;
                                $t1ScoreText = $t1Inn ? ((int) $t1Inn['total_runs'] . '/' . (int) $t1Inn['wickets'] . ' (' . $t1Inn['overs_bowled'] . ' ov)') : 'Yet to bat';
                                $t2ScoreText = $t2Inn ? ((int) $t2Inn['total_runs'] . '/' . (int) $t2Inn['wickets'] . ' (' . $t2Inn['overs_bowled'] . ' ov)') : 'Yet to bat';
                                ?>
                                <div class="ops-live-card">
                                    <div class="ops-live-top">
                                        <span class="ops-pill ops-pill-live">
                                            <span class="ops-pulse-dot"></span> LIVE
                                        </span>
                                        <div class="ops-live-meta">
                                            <span><?= htmlspecialchars($lm['tournament_name'] ?: 'League Match') ?></span>
                                            <?php if (!empty($lm['match_type'])): ?>
                                                <span>&bull; <?= htmlspecialchars($lm['match_type']) ?></span>
                                            <?php endif; ?>
                                            <span>&bull; <?= (int) ($lm['overs'] ?? 0) ?> Ov</span>
                                        </div>
                                    </div>

                                    <div class="ops-live-teams">
                                        <div class="ops-team-col">
                                            <img src="<?= htmlspecialchars($t1Logo) ?>" alt="<?= htmlspecialchars($lm['team1_name']) ?>" class="ops-team-logo-sq">
                                            <div class="ops-team-text">
                                                <div class="ops-team-title"><?= htmlspecialchars($lm['team1_name']) ?></div>
                                                <div class="ops-team-score"><?= htmlspecialchars($t1ScoreText) ?></div>
                                            </div>
                                        </div>

                                        <div class="ops-vs-circle">VS</div>

                                        <div class="ops-team-col is-right">
                                            <img src="<?= htmlspecialchars($t2Logo) ?>" alt="<?= htmlspecialchars($lm['team2_name']) ?>" class="ops-team-logo-sq">
                                            <div class="ops-team-text">
                                                <div class="ops-team-title"><?= htmlspecialchars($lm['team2_name']) ?></div>
                                                <div class="ops-team-score"><?= htmlspecialchars($t2ScoreText) ?></div>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ops-live-actions">
                                        <a href="start_match/continue_match.php?id=<?= $mid ?>" class="ops-btn-score">
                                            <i class="fas fa-gamepad"></i> Open Score Control
                                        </a>
                                        <a href="../live_stream/live_match.php?id=<?= $mid ?>" class="ops-btn-live-ghost">
                                            <i class="fas fa-play-circle"></i> Watch Live
                                        </a>
                                        <a href="../view/view_match.php?id=<?= $mid ?>" class="ops-btn-live-ghost">
                                            <i class="fas fa-eye"></i> Info
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="ops-panel">
                    <div class="ops-panel-head">
                        <h2 class="ops-panel-title">
                            <i class="fas fa-clock text-primary"></i>
                            Upcoming Fixture Queue
                        </h2>
                        <a href="create_match.php" class="ops-section-link">
                            + New Fixture
                        </a>
                    </div>
                    <div class="ops-panel-body">
                        <?php if (empty($upcomingMatchesList)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-calendar-times fa-2x text-muted opacity-50 mb-2"></i>
                                <div class="fw-bold text-secondary small mb-2">No upcoming matches scheduled</div>
                                <a href="create_match.php" class="btn btn-sm btn-outline-primary rounded-pill px-3 fw-bold">
                                    Schedule First Match
                                </a>
                            </div>
                        <?php else: ?>
                            <?php foreach ($upcomingMatchesList as $um): ?>
                                <?php
                                $umId = (int) $um['id'];
                                $dateTs = strtotime((string) ($um['match_date'] ?? ''));
                                $dayText = $dateTs !== false ? date('d', $dateTs) : '--';
                                $monthText = $dateTs !== false ? date('M', $dateTs) : '';
                                $uT1Logo = resolveAdminDashTeamLogo($um['team1_logo'] ?? null, $um['team1_logo_public_id'] ?? null, $cloudName);
                                $uT2Logo = resolveAdminDashTeamLogo($um['team2_logo'] ?? null, $um['team2_logo_public_id'] ?? null, $cloudName);
                                ?>
                                <div class="ops-fixture-row">
                                    <div class="ops-fixture-left">
                                        <div class="ops-date-box">
                                            <div class="ops-date-day"><?= htmlspecialchars($dayText) ?></div>
                                            <div class="ops-date-month"><?= htmlspecialchars($monthText) ?></div>
                                        </div>
                                        <div class="ops-fixture-info">
                                            <div class="ops-fixture-matchup">
                                                <img src="<?= htmlspecialchars($uT1Logo) ?>" alt="" class="ops-mini-logo">
                                                <span><?= htmlspecialchars($um['team1_name']) ?></span>
                                                <span class="text-muted fw-semibold" style="font-size: 0.72rem;">vs</span>
                                                <img src="<?= htmlspecialchars($uT2Logo) ?>" alt="" class="ops-mini-logo">
                                                <span><?= htmlspecialchars($um['team2_name']) ?></span>
                                            </div>
                                            <div class="ops-fixture-sub">
                                                <?php if (!empty($um['match_type'])): ?>
                                                    <span class="ops-type-tag"><?= htmlspecialchars($um['match_type']) ?></span>
                                                <?php endif; ?>
                                                <span><i class="far fa-clock me-1"></i><?= htmlspecialchars(formatAdminMatchTime($um['match_time'] ?? null)) ?></span>
                                                <?php if (!empty($um['venue'])): ?>
                                                    <span><i class="fas fa-map-marker-alt text-danger me-1"></i><?= htmlspecialchars($um['venue']) ?></span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="ops-fixture-actions">
                                        <a href="start_match/initialize_match.php?id=<?= $umId ?>" class="ops-btn-start" title="Initialize &amp; Start Match">
                                            <i class="fas fa-play"></i> Start
                                        </a>
                                        <a href="../edit/edit_match.php?id=<?= $umId ?>" class="ops-btn-icon" title="Edit Match">
                                            <i class="fas fa-pen"></i>
                                        </a>
                                        <a href="../view/view_match.php?id=<?= $umId ?>" class="ops-btn-icon" title="View Details">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Right Column: Management Command Dock + Recent Completed Results -->
            <div>
                <div class="ops-panel">
                    <div class="ops-panel-head">
                        <h2 class="ops-panel-title">
                            <i class="fas fa-th-large text-primary"></i>
                            League Management Dock
                        </h2>
                        <a href="create_point_table.php" class="ops-section-link">
                            + Point Table
                        </a>
                    </div>
                    <div class="ops-panel-body">
                        <div class="ops-dock-grid">
                            <a href="../NavBarList/tournament_list.php" class="ops-dock-tile">
                                <div class="ops-dock-icon bg-primary-subtle text-primary">
                                    <i class="fas fa-trophy"></i>
                                </div>
                                <div class="ops-dock-copy">
                                    <div class="ops-dock-name">Tournaments</div>
                                    <div class="ops-dock-sub">Manage series &amp; brackets</div>
                                </div>
                            </a>

                            <a href="../NavBarList/matches.php" class="ops-dock-tile">
                                <div class="ops-dock-icon bg-danger-subtle text-danger">
                                    <i class="fas fa-baseball-ball"></i>
                                </div>
                                <div class="ops-dock-copy">
                                    <div class="ops-dock-name">Matches Hub</div>
                                    <div class="ops-dock-sub">Live, upcoming &amp; archive</div>
                                </div>
                            </a>

                            <a href="../NavBarList/point_tables.php" class="ops-dock-tile">
                                <div class="ops-dock-icon bg-info-subtle text-info">
                                    <i class="fas fa-table"></i>
                                </div>
                                <div class="ops-dock-copy">
                                    <div class="ops-dock-name">Point Tables</div>
                                    <div class="ops-dock-sub">Standings &amp; NRR rules</div>
                                </div>
                            </a>

                            <a href="../NavBarList/teams.php" class="ops-dock-tile">
                                <div class="ops-dock-icon bg-success-subtle text-success">
                                    <i class="fas fa-users"></i>
                                </div>
                                <div class="ops-dock-copy">
                                    <div class="ops-dock-name">Teams &amp; Squads</div>
                                    <div class="ops-dock-sub">Logos, captains &amp; rosters</div>
                                </div>
                            </a>

                            <a href="../NavBarList/players_list.php" class="ops-dock-tile">
                                <div class="ops-dock-icon bg-warning-subtle text-warning">
                                    <i class="fas fa-id-badge"></i>
                                </div>
                                <div class="ops-dock-copy">
                                    <div class="ops-dock-name">Players Directory</div>
                                    <div class="ops-dock-sub">Roles &amp; player assignment</div>
                                </div>
                            </a>

                            <a href="../NavBarList/team_banner.php" class="ops-dock-tile">
                                <div class="ops-dock-icon bg-secondary-subtle text-secondary">
                                    <i class="fas fa-image"></i>
                                </div>
                                <div class="ops-dock-copy">
                                    <div class="ops-dock-name">Team Banners</div>
                                    <div class="ops-dock-sub">9:16 IPL poster generator</div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>

                <div class="ops-panel">
                    <div class="ops-panel-head">
                        <h2 class="ops-panel-title">
                            <i class="fas fa-check-double text-success"></i>
                            Recent Completed Results
                        </h2>
                        <a href="../NavBarList/matches.php" class="ops-section-link">
                            History <i class="fas fa-arrow-right"></i>
                        </a>
                    </div>
                    <div class="ops-panel-body">
                        <?php if (empty($completedMatchesList)): ?>
                            <div class="text-center py-4 text-muted small">
                                Completed match results will appear here once a match finishes.
                            </div>
                        <?php else: ?>
                            <?php foreach ($completedMatchesList as $cm): ?>
                                <?php
                                $cmId = (int) $cm['id'];
                                $cT1Inn = $inningsByMatch[$cmId][(int) $cm['team1_id']] ?? null;
                                $cT2Inn = $inningsByMatch[$cmId][(int) $cm['team2_id']] ?? null;
                                $cT1Logo = resolveAdminDashTeamLogo($cm['team1_logo'] ?? null, $cm['team1_logo_public_id'] ?? null, $cloudName);
                                $cT2Logo = resolveAdminDashTeamLogo($cm['team2_logo'] ?? null, $cm['team2_logo_public_id'] ?? null, $cloudName);

                                if ((int) ($cm['winner_id'] ?? 0) === (int) $cm['team1_id']) {
                                    $resultLabel = ($cm['team1_name'] ?? 'Team 1') . ' Won';
                                } elseif ((int) ($cm['winner_id'] ?? 0) === (int) $cm['team2_id']) {
                                    $resultLabel = ($cm['team2_name'] ?? 'Team 2') . ' Won';
                                } elseif (($cm['result'] ?? '') === 'tie') {
                                    $resultLabel = 'Match Tied';
                                } else {
                                    $resultLabel = 'Completed';
                                }
                                ?>
                                <a href="../view_match_summary.php?id=<?= $cmId ?>" class="ops-result-item">
                                    <div class="ops-result-top">
                                        <span><?= htmlspecialchars($cm['tournament_name'] ?: 'League Fixture') ?></span>
                                        <span><?= !empty($cm['match_date']) ? date('d M Y', strtotime($cm['match_date'])) : '' ?></span>
                                    </div>
                                    <div class="ops-result-scores">
                                        <div class="ops-result-team">
                                            <img src="<?= htmlspecialchars($cT1Logo) ?>" alt="" class="ops-mini-logo">
                                            <span class="ops-result-team-name"><?= htmlspecialchars($cm['team1_name']) ?></span>
                                        </div>
                                        <div class="ops-result-num">
                                            <?= $cT1Inn ? ((int) $cT1Inn['total_runs'] . '/' . (int) $cT1Inn['wickets']) : '—' ?>
                                        </div>
                                    </div>
                                    <div class="ops-result-scores">
                                        <div class="ops-result-team">
                                            <img src="<?= htmlspecialchars($cT2Logo) ?>" alt="" class="ops-mini-logo">
                                            <span class="ops-result-team-name"><?= htmlspecialchars($cm['team2_name']) ?></span>
                                        </div>
                                        <div class="ops-result-num">
                                            <?= $cT2Inn ? ((int) $cT2Inn['total_runs'] . '/' . (int) $cT2Inn['wickets']) : '—' ?>
                                        </div>
                                    </div>
                                    <div class="ops-result-winner">
                                        <span><i class="fas fa-trophy me-1"></i><?= htmlspecialchars($resultLabel) ?></span>
                                        <span class="text-primary" style="font-size: 0.7rem;">Scorecard &rarr;</span>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </section>

        <!-- 4. Tournaments Overview -->
        <?php if (!empty($tournamentsOverview)): ?>
            <section class="mb-4">
                <div class="ops-section-head">
                    <h2 class="ops-section-title">
                        <i class="fas fa-sitemap text-primary"></i> Tournament Progress Overview
                    </h2>
                    <a href="../NavBarList/tournament_list.php" class="ops-section-link">
                        Manage Tournaments <i class="fas fa-arrow-right"></i>
                    </a>
                </div>

                <div class="ops-tournaments-grid">
                    <?php foreach ($tournamentsOverview as $tRow): ?>
                        <?php
                        $tTotalMatches = (int) ($tRow['total_matches'] ?? 0);
                        $tDoneMatches = (int) ($tRow['completed_matches'] ?? 0);
                        $tPct = $tTotalMatches > 0 ? min(100, (int) round(($tDoneMatches / $tTotalMatches) * 100)) : 0;
                        $tLogoUrl = resolveAdminDashTournamentLogo($tRow['tournament_logo'] ?? null, $tRow['tournament_logo_public_id'] ?? null, $cloudName);
                        $statusBadgeClass = match ($tRow['calc_status']) {
                            'ongoing' => 'bg-danger-subtle text-danger',
                            'upcoming' => 'bg-primary-subtle text-primary',
                            default => 'bg-success-subtle text-success',
                        };
                        ?>
                        <div class="ops-tourn-card">
                            <div>
                                <div class="ops-tourn-head">
                                    <?php if ($tLogoUrl !== ''): ?>
                                        <img src="<?= htmlspecialchars($tLogoUrl) ?>" alt="" class="ops-tourn-logo">
                                    <?php else: ?>
                                        <div class="ops-tourn-logo"><i class="fas fa-trophy"></i></div>
                                    <?php endif; ?>
                                    <div class="min-w-0 flex-grow-1">
                                        <div class="ops-tourn-name"><?= htmlspecialchars($tRow['tournament_name']) ?></div>
                                        <div class="ops-tourn-meta">
                                            <?= (int) ($tRow['team_count'] ?? 0) ?> Teams &bull; <?= (int) ($tRow['overs'] ?? 0) ?> Ov
                                        </div>
                                    </div>
                                    <span class="badge rounded-pill <?= $statusBadgeClass ?>" style="font-size: 0.65rem;">
                                        <?= ucfirst($tRow['calc_status']) ?>
                                    </span>
                                </div>

                                <div class="mt-3">
                                    <div class="d-flex justify-content-between" style="font-size: 0.71rem; color: #64748b; font-weight: 700;">
                                        <span>Match Progress</span>
                                        <span><?= $tDoneMatches ?>/<?= $tTotalMatches ?> (<?= $tPct ?>%)</span>
                                    </div>
                                    <div class="ops-progress-wrap">
                                        <div class="ops-progress-fill" style="width: <?= $tPct ?>%;"></div>
                                    </div>
                                </div>
                            </div>

                            <div class="ops-tourn-links">
                                <a href="../NavBarList/matches.php?tournament_id=<?= (int) $tRow['id'] ?>" class="ops-tourn-btn">
                                    <i class="fas fa-calendar me-1"></i>Fixtures
                                </a>
                                <a href="../NavBarList/point_tables.php?tournament_id=<?= (int) $tRow['id'] ?>" class="ops-tourn-btn">
                                    <i class="fas fa-list-ol me-1"></i>Standings
                                </a>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <!-- 5. Tournament Performance Leaderboards -->
        <section>
            <div class="ops-section-head">
                <h2 class="ops-section-title">
                    <i class="fas fa-medal text-warning"></i> League Performance Leaders
                </h2>
                <a href="../NavBarList/pos_ranking.php" class="ops-section-link">
                    Official Rankings <i class="fas fa-arrow-right"></i>
                </a>
            </div>

            <?php if (!$hasCompletedMatches): ?>
                <div class="bg-white border rounded-4 text-center py-5 shadow-sm">
                    <i class="fas fa-baseball-ball fa-3x text-muted opacity-50 mb-3"></i>
                    <h5 class="text-dark fw-bold mb-1">No completed matches yet</h5>
                    <p class="text-secondary small mb-0">Top batters, top bowlers, and Player of the Series rankings appear once matches finish.</p>
                </div>
            <?php else: ?>
                <div class="ops-lb-tabs" role="tablist" aria-label="Leaderboard switcher">
                    <button type="button" class="ops-lb-tab-btn is-active" data-lb-target="batters">Top Batters</button>
                    <button type="button" class="ops-lb-tab-btn" data-lb-target="bowlers">Top Bowlers</button>
                    <button type="button" class="ops-lb-tab-btn" data-lb-target="pos">Series MVP</button>
                </div>

                <div class="ops-lb-grid">
                    <!-- Top Batters -->
                    <div class="ops-lb-card is-mobile-active" data-lb-panel="batters">
                        <div class="ops-lb-head">
                            <h3 class="ops-lb-title">
                                <i class="fas fa-fire text-primary"></i> Top Batters
                            </h3>
                            <a href="../NavBarList/best_batter_ranking.php" class="ops-lb-more">Full List &rarr;</a>
                        </div>
                        <div>
                            <?php if (empty($topBatters)): ?>
                                <div class="p-4 text-center text-muted small">No batting records yet</div>
                            <?php else: ?>
                                <?php foreach ($topBatters as $idx => $player): ?>
                                    <div class="ops-lb-row" onclick="openPlayerCard(<?= htmlspecialchars(json_encode($player), ENT_QUOTES, 'UTF-8') ?>)">
                                        <span class="ops-rank-badge ops-rank-<?= $idx + 1 ?>"><?= $idx + 1 ?></span>
                                        <img src="<?= htmlspecialchars($player['avatar_url']) ?>"
                                            onerror="this.src='../assets/images/default-player.png'"
                                            alt="<?= htmlspecialchars($player['name']) ?>"
                                            class="ops-player-avatar">
                                        <div class="ops-player-meta">
                                            <div class="ops-player-name"><?= htmlspecialchars($player['name']) ?></div>
                                            <div class="ops-player-team"><?= htmlspecialchars($player['team_name'] ?? 'No Team') ?></div>
                                        </div>
                                        <span class="ops-stat-pill bg-primary-subtle text-primary">
                                            <?= number_format((int) $player['total_runs']) ?> runs
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Top Bowlers -->
                    <div class="ops-lb-card" data-lb-panel="bowlers">
                        <div class="ops-lb-head">
                            <h3 class="ops-lb-title">
                                <i class="fas fa-bowling-ball text-success"></i> Top Bowlers
                            </h3>
                            <a href="../NavBarList/best_bowler_ranking.php" class="ops-lb-more">Full List &rarr;</a>
                        </div>
                        <div>
                            <?php if (empty($topBowlers)): ?>
                                <div class="p-4 text-center text-muted small">No bowling records yet</div>
                            <?php else: ?>
                                <?php foreach ($topBowlers as $idx => $player): ?>
                                    <div class="ops-lb-row" onclick="openPlayerCard(<?= htmlspecialchars(json_encode($player), ENT_QUOTES, 'UTF-8') ?>)">
                                        <span class="ops-rank-badge ops-rank-<?= $idx + 1 ?>"><?= $idx + 1 ?></span>
                                        <img src="<?= htmlspecialchars($player['avatar_url']) ?>"
                                            onerror="this.src='../assets/images/default-player.png'"
                                            alt="<?= htmlspecialchars($player['name']) ?>"
                                            class="ops-player-avatar">
                                        <div class="ops-player-meta">
                                            <div class="ops-player-name"><?= htmlspecialchars($player['name']) ?></div>
                                            <div class="ops-player-team"><?= htmlspecialchars($player['team_name'] ?? 'No Team') ?></div>
                                        </div>
                                        <span class="ops-stat-pill bg-success-subtle text-success">
                                            <?= (int) $player['total_wickets'] ?> wkts
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- Player of the Series -->
                    <div class="ops-lb-card" data-lb-panel="pos">
                        <div class="ops-lb-head">
                            <h3 class="ops-lb-title">
                                <i class="fas fa-crown text-warning"></i> Player of the Series
                            </h3>
                            <a href="../NavBarList/pos_ranking.php" class="ops-lb-more">Full List &rarr;</a>
                        </div>
                        <div>
                            <?php if (empty($bestSeriesRankings)): ?>
                                <div class="p-4 text-center text-muted small">No series points available yet</div>
                            <?php else: ?>
                                <?php foreach ($bestSeriesRankings as $idx => $p): ?>
                                    <div class="ops-lb-row" onclick="openPlayerCard(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, 'UTF-8') ?>)">
                                        <span class="ops-rank-badge ops-rank-<?= $idx + 1 ?>"><?= $idx + 1 ?></span>
                                        <img src="<?= htmlspecialchars($p['avatar_url']) ?>"
                                            onerror="this.src='../assets/images/default-player.png'"
                                            alt="<?= htmlspecialchars($p['name']) ?>"
                                            class="ops-player-avatar">
                                        <div class="ops-player-meta">
                                            <div class="ops-player-name"><?= htmlspecialchars($p['name']) ?></div>
                                            <div class="ops-player-team"><?= htmlspecialchars($p['team_name'] ?? 'No Team') ?></div>
                                        </div>
                                        <span class="ops-stat-pill bg-warning-subtle text-warning">
                                            <?= number_format((int) $p['points']) ?> Pts
                                        </span>
                                    </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endif; ?>
        </section>
    </div>
</div>

<!-- Player Quick Card Modal -->
<div class="modal fade" id="playerCardModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-body p-0 text-center position-relative">
                <button type="button"
                    class="btn-close position-absolute top-0 end-0 m-3 z-3 bg-white p-2 rounded-circle shadow-sm"
                    data-bs-dismiss="modal" aria-label="Close"></button>

                <div style="height: 100px; background: linear-gradient(135deg, #07142b 0%, #1d4ed8 100%);"></div>

                <div class="position-relative" style="margin-top: -60px;">
                    <img id="modalPlayerImg" src="../assets/images/default-player.png"
                        onerror="this.src='../assets/images/default-player.png'"
                        alt="Player"
                        class="rounded-3 shadow-lg border border-4 border-white bg-white"
                        style="width: 128px; height: 128px; object-fit: cover; object-position: top;">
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
        const fallbackAvatar = '../assets/images/default-player.png';
        const imgPath = player.avatar_url || (player.profile_image ? '../uploads/users/' + player.profile_image : fallbackAvatar);
        document.getElementById('modalPlayerImg').src = imgPath;
        document.getElementById('modalPlayerName').innerText = player.name || 'Player';
        document.getElementById('modalTeamName').innerText = player.team_name || 'No Team';
        document.getElementById('modalMatches').innerText = player.total_matches || 0;
        document.getElementById('modalRuns').innerText = player.total_runs || 0;
        document.getElementById('modalWickets').innerText = player.total_wickets || 0;

        const pid = player.player_id || player.id || 0;
        document.getElementById('modalProfileLink').href = '../view/view_player_profile.php?player_id=' + pid;

        const modalEl = document.getElementById('playerCardModal');
        if (window.bootstrap && window.bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        }
    }

    document.querySelectorAll('.ops-lb-tab-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const target = this.getAttribute('data-lb-target');
            document.querySelectorAll('.ops-lb-tab-btn').forEach(function (b) {
                b.classList.remove('is-active');
            });
            this.classList.add('is-active');
            document.querySelectorAll('.ops-lb-card').forEach(function (card) {
                card.classList.toggle('is-mobile-active', card.getAttribute('data-lb-panel') === target);
            });
        });
    });
</script>

<?php require_once '../includes/footer.php'; ?>
