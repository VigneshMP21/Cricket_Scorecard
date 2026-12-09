<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/env_loader.php';
loadProjectEnv(__DIR__ . '/..');

$cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? $_SERVER['CLOUDINARY_CLOUD_NAME'] ?? getenv('CLOUDINARY_CLOUD_NAME') ?: 'dffnuolqw';

function resolveProfilePlayerAvatar(?string $profileImage, ?string $profileImageUrl, string $cloudName): string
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

function resolveProfileTeamLogo(?string $teamLogo, ?string $teamLogoPublicId, string $cloudName): string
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

// Validate player_id (support both ?player_id= and ?id=)
$player_id = isset($_GET['player_id']) ? (int) $_GET['player_id'] : (isset($_GET['id']) ? (int) $_GET['id'] : 0);
$player = null;
$playerTeam = null;
$playerTeamIds = [];
$playerStats = null;
$formatSplits = [];
$recentMatches = [];
$error_message = '';

if ($player_id <= 0) {
    $error_message = 'Invalid player ID.';
} else {
    try {
        // 1. Fetch player user record
        $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ? AND role = 'player'");
        $stmt->execute([$player_id]);
        $player = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($player) {
            // Fetch assigned teams cleanly (latest first so join never duplicates stats)
            $tStmt = $pdo->prepare("
                SELECT t.id, t.team_name, t.team_code, t.team_logo, t.team_logo_public_id, t.team_color, t.captain_id, t.vice_captain_id
                FROM team_players tp
                JOIN teams t ON tp.team_id = t.id
                WHERE tp.player_id = ?
                ORDER BY tp.id DESC
            ");
            $tStmt->execute([$player_id]);
            $teamsRows = $tStmt->fetchAll(PDO::FETCH_ASSOC);

            if (!empty($teamsRows)) {
                $playerTeam = $teamsRows[0];
                $playerTeamIds = array_map(static fn($r) => (int) $r['id'], $teamsRows);
            } elseif (!empty($player['team_id'])) {
                $fbStmt = $pdo->prepare("
                    SELECT id, team_name, team_code, team_logo, team_logo_public_id, team_color, captain_id, vice_captain_id
                    FROM teams
                    WHERE id = ?
                ");
                $fbStmt->execute([(int) $player['team_id']]);
                $fbTeam = $fbStmt->fetch(PDO::FETCH_ASSOC);
                if ($fbTeam) {
                    $playerTeam = $fbTeam;
                    $playerTeamIds = [(int) $fbTeam['id']];
                }
            }

            // 2. Dynamic Matches Count
            $stmt = $pdo->prepare("
                SELECT COUNT(DISTINCT ms.match_id)
                FROM match_squads ms
                JOIN matches m ON ms.match_id = m.id
                WHERE ms.player_id = ? AND ms.playing_11 = 1 AND m.status = 'completed'
            ");
            $stmt->execute([$player_id]);
            $real_matches = (int) $stmt->fetchColumn();

            // 3. Aggregated Batting & Cumulative Career Totals
            $stmt = $pdo->prepare("
                SELECT
                    COALESCE(SUM(ms.runs_scored), 0) AS runs_scored,
                    COALESCE(SUM(ms.balls_faced), 0) AS balls_faced,
                    COALESCE(SUM(ms.fours), 0) AS fours,
                    COALESCE(SUM(ms.sixes), 0) AS sixes,
                    COALESCE(SUM(ms.runs_conceded), 0) AS runs_conceded,
                    COALESCE(SUM(ms.wickets_taken), 0) AS wickets_taken,
                    COALESCE(SUM(ms.maidens), 0) AS maidens,
                    MAX(ms.runs_scored) AS highest_score,
                    COUNT(CASE WHEN ms.runs_scored >= 100 THEN 1 END) AS centuries,
                    COUNT(CASE WHEN ms.runs_scored >= 50 AND ms.runs_scored < 100 THEN 1 END) AS half_centuries,
                    COUNT(CASE WHEN ms.runs_scored >= 30 AND ms.runs_scored < 50 THEN 1 END) AS thirties
                FROM match_statistics ms
                JOIN matches m ON ms.match_id = m.id
                WHERE ms.player_id = ? AND m.status = 'completed'
            ");
            $stmt->execute([$player_id]);
            $agg_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $real_wickets = (int) ($agg_stats['wickets_taken'] ?? 0);

            // Innings Batted
            $stmt = $pdo->prepare("
                SELECT COUNT(*)
                FROM match_statistics ms
                JOIN matches m ON ms.match_id = m.id
                WHERE ms.player_id = ? AND ms.balls_faced > 0 AND m.status = 'completed'
            ");
            $stmt->execute([$player_id]);
            $innings_batted = (int) $stmt->fetchColumn();

            // Bowling Performances
            $stmt = $pdo->prepare("
                SELECT ms.runs_conceded, ms.wickets_taken, ms.overs_bowled
                FROM match_statistics ms
                JOIN matches m ON ms.match_id = m.id
                WHERE ms.player_id = ? AND (ms.overs_bowled != '0.0' OR ms.wickets_taken > 0) AND m.status = 'completed'
            ");
            $stmt->execute([$player_id]);
            $bowling_perfs = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $innings_bowled = count($bowling_perfs);
            $total_balls_bowled = 0;
            $five_wickets = 0;
            $three_wickets = 0;
            $best_bowling_wkts = 0;
            $best_bowling_runs = null;

            foreach ($bowling_perfs as $perf) {
                $ov_parts = explode('.', (string) $perf['overs_bowled']);
                $ov = isset($ov_parts[0]) ? (int) $ov_parts[0] : 0;
                $bl = isset($ov_parts[1]) ? (int) $ov_parts[1] : 0;
                $total_balls_bowled += ($ov * 6 + $bl);

                $w = (int) $perf['wickets_taken'];
                $r = (int) $perf['runs_conceded'];

                if ($w >= 5) {
                    $five_wickets++;
                } elseif ($w >= 3) {
                    $three_wickets++;
                }

                if ($w > $best_bowling_wkts || ($w === $best_bowling_wkts && ($best_bowling_runs === null || $r < $best_bowling_runs))) {
                    $best_bowling_wkts = $w;
                    $best_bowling_runs = $r;
                }
            }

            $overs_bowled = floor($total_balls_bowled / 6) . '.' . ($total_balls_bowled % 6);
            $overs_decimal = $total_balls_bowled / 6;
            $best_bowling_display = $innings_bowled > 0 ? ($best_bowling_wkts . '/' . ($best_bowling_runs ?? 0)) : '-';

            // Stored player_stats fallback for fielding / MOTM
            $stmt = $pdo->prepare("SELECT * FROM player_stats WHERE player_id = ?");
            $stmt->execute([$player_id]);
            $stored_stats = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];

            $runs_scored = (int) ($agg_stats['runs_scored'] ?? 0);
            $balls_faced = (int) ($agg_stats['balls_faced'] ?? 0);
            $runs_conceded = (int) ($agg_stats['runs_conceded'] ?? 0);

            $playerStats = $stored_stats;
            $playerStats['matches_played'] = $real_matches;
            $playerStats['innings_batted'] = $innings_batted;
            $playerStats['runs_scored'] = $runs_scored;
            $playerStats['balls_faced'] = $balls_faced;
            $playerStats['wickets_taken'] = $real_wickets;
            $playerStats['centuries'] = (int) ($agg_stats['centuries'] ?? 0);
            $playerStats['half_centuries'] = (int) ($agg_stats['half_centuries'] ?? 0);
            $playerStats['thirties'] = (int) ($agg_stats['thirties'] ?? 0);
            $playerStats['highest_score'] = max((int) ($agg_stats['highest_score'] ?? 0), (int) ($stored_stats['highest_score'] ?? 0));
            $playerStats['fours'] = (int) ($agg_stats['fours'] ?? 0);
            $playerStats['sixes'] = (int) ($agg_stats['sixes'] ?? 0);

            $playerStats['innings_bowled'] = $innings_bowled;
            $playerStats['runs_conceded'] = $runs_conceded;
            $playerStats['overs_bowled'] = $overs_bowled;
            $playerStats['maidens'] = (int) ($agg_stats['maidens'] ?? 0);
            $playerStats['best_bowling'] = $best_bowling_display;
            $playerStats['five_wickets'] = $five_wickets;
            $playerStats['three_wickets'] = $three_wickets;

            $playerStats['batting_average'] = $innings_batted > 0 ? ($runs_scored / $innings_batted) : 0;
            $playerStats['strike_rate'] = $balls_faced > 0 ? (($runs_scored / $balls_faced) * 100) : 0;
            $playerStats['bowling_average'] = $real_wickets > 0 ? ($runs_conceded / $real_wickets) : 0;
            $playerStats['economy_rate'] = $overs_decimal > 0 ? ($runs_conceded / $overs_decimal) : 0;
            $playerStats['bowling_sr'] = $real_wickets > 0 ? ($total_balls_bowled / $real_wickets) : 0;

            foreach (['catches', 'stumpings', 'run_outs', 'man_of_match'] as $k) {
                $playerStats[$k] = (int) ($playerStats[$k] ?? 0);
            }

            // 4. Career Breakdown by Match Type (League, Knockout Match, Final, etc.)
            $splitStmt = $pdo->prepare("
                SELECT
                    COALESCE(NULLIF(TRIM(m.match_type), ''), 'League') AS match_format,
                    COUNT(DISTINCT ms.match_id) AS matches,
                    SUM(CASE WHEN ms.balls_faced > 0 THEN 1 ELSE 0 END) AS bat_inn,
                    COALESCE(SUM(ms.runs_scored), 0) AS runs,
                    COALESCE(SUM(ms.balls_faced), 0) AS balls,
                    MAX(ms.runs_scored) AS hs,
                    COALESCE(SUM(ms.wickets_taken), 0) AS wkts,
                    COALESCE(SUM(ms.runs_conceded), 0) AS runs_conceded
                FROM match_statistics ms
                JOIN matches m ON ms.match_id = m.id
                WHERE ms.player_id = ? AND m.status = 'completed'
                GROUP BY match_format
                ORDER BY matches DESC, runs DESC
            ");
            $splitStmt->execute([$player_id]);
            $formatSplits = $splitStmt->fetchAll(PDO::FETCH_ASSOC);

            // 5. Recent Match Form Log (Latest 8 Completed Matches)
            $recentStmt = $pdo->prepare("
                SELECT
                    m.id AS match_id,
                    m.match_date,
                    m.match_type,
                    m.winner_id,
                    m.result,
                    m.team1_id,
                    m.team2_id,
                    t1.team_name AS team1_name,
                    t1.team_code AS team1_code,
                    t2.team_name AS team2_name,
                    t2.team_code AS team2_code,
                    tr.tournament_name,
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
                LEFT JOIN tournaments tr ON m.tournament_id = tr.id
                LEFT JOIN match_statistics ms ON ms.match_id = m.id AND ms.player_id = ?
                LEFT JOIN match_squads sq ON sq.match_id = m.id AND sq.player_id = ?
                WHERE m.status = 'completed'
                  AND (ms.player_id = ? OR (sq.player_id = ? AND sq.playing_11 = 1))
                GROUP BY m.id, m.match_date, m.match_type, m.winner_id, m.result, m.team1_id, m.team2_id,
                         t1.team_name, t1.team_code, t2.team_name, t2.team_code, tr.tournament_name,
                         ms.team_id, sq.team_id
                ORDER BY m.match_date DESC, m.id DESC
                LIMIT 8
            ");
            $recentStmt->execute([$player_id, $player_id, $player_id, $player_id]);
            $recentMatches = $recentStmt->fetchAll(PDO::FETCH_ASSOC);
        } else {
            $error_message = 'Player not found.';
        }
    } catch (PDOException $e) {
        $error_message = 'Error loading player profile.';
        error_log("View Player Profile Error: " . $e->getMessage());
    }
}

$age = ($player && !empty($player['dob'])) ? date_diff(date_create($player['dob']), date_create('today'))->y : null;

if (!$playerStats) {
    $playerStats = array_fill_keys([
        'matches_played', 'innings_batted', 'runs_scored', 'balls_faced', 'highest_score',
        'batting_average', 'strike_rate', 'centuries', 'half_centuries', 'thirties', 'fours', 'sixes',
        'innings_bowled', 'wickets_taken', 'runs_conceded', 'overs_bowled', 'maidens',
        'best_bowling', 'bowling_average', 'economy_rate', 'bowling_sr', 'five_wickets', 'three_wickets',
        'catches', 'stumpings', 'run_outs', 'man_of_match'
    ], 0);
    $playerStats['best_bowling'] = '-';
    $playerStats['overs_bowled'] = '0.0';
}

$displayName = $player
    ? (trim((string) ($player['full_name'] ?? '')) !== '' ? $player['full_name'] : $player['name'])
    : 'Player Profile';
$avatarUrl = $player
    ? resolveProfilePlayerAvatar($player['profile_image'] ?? null, $player['profile_image_url'] ?? null, $cloudName)
    : '../assets/images/default-player.png';
$teamLogoUrl = $playerTeam
    ? resolveProfileTeamLogo($playerTeam['team_logo'] ?? null, $playerTeam['team_logo_public_id'] ?? null, $cloudName)
    : '';
$playingRole = $player && trim((string) ($player['playing_role'] ?? '')) !== '' ? $player['playing_role'] : 'Cricketer';

$leadershipRole = '';
if ($playerTeam) {
    if ((int) ($playerTeam['captain_id'] ?? 0) === $player_id) {
        $leadershipRole = 'Captain (C)';
    } elseif ((int) ($playerTeam['vice_captain_id'] ?? 0) === $player_id) {
        $leadershipRole = 'Vice-Captain (VC)';
    }
}

// Boundary & Scoring Distribution Metrics
$totalRuns = (int) $playerStats['runs_scored'];
$runsFours = ((int) $playerStats['fours']) * 4;
$runsSixes = ((int) $playerStats['sixes']) * 6;
$runsRunning = max(0, $totalRuns - ($runsFours + $runsSixes));

$pctFours = $totalRuns > 0 ? round(($runsFours / $totalRuns) * 100, 1) : 0;
$pctSixes = $totalRuns > 0 ? round(($runsSixes / $totalRuns) * 100, 1) : 0;
$pctRunning = $totalRuns > 0 ? max(0, round(100 - $pctFours - $pctSixes, 1)) : 0;
$boundaryPct = $totalRuns > 0 ? round((($runsFours + $runsSixes) / $totalRuns) * 100, 1) : 0;

$page_title = "Player Profile | " . $displayName;
require_once '../includes/header.php';
?>

<style>
    .player-profile-shell {
        background: linear-gradient(180deg, #f1f5f9 0%, #f8fafc 45%, #eef2f7 100%);
        min-height: calc(100vh - 110px);
        padding: 22px 16px 48px;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        color: #0f172a;
        overflow-x: hidden;
    }

    .pp-container {
        max-width: 1220px;
        margin: 0 auto;
    }

    /* 1. Broadcast Player Hero */
    .pp-hero {
        position: relative;
        overflow: hidden;
        border-radius: 22px;
        background: linear-gradient(135deg, #07142b 0%, #102a5c 52%, #1d4ed8 100%);
        color: #ffffff;
        padding: 22px 26px 26px;
        margin-bottom: 20px;
        box-shadow: 0 18px 36px rgba(15, 23, 42, 0.16);
    }

    .pp-hero::after {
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

    .pp-hero-top {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
        margin-bottom: 18px;
        flex-wrap: wrap;
    }

    .pp-back-btn {
        display: inline-flex;
        align-items: center;
        gap: 7px;
        padding: 6px 14px;
        border-radius: 999px;
        background: rgba(255, 255, 255, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #ffffff;
        font-size: 0.78rem;
        font-weight: 700;
        text-decoration: none;
        transition: background 0.16s ease;
    }

    .pp-back-btn:hover {
        background: rgba(255, 255, 255, 0.22);
        color: #ffffff;
    }

    .pp-hero-tag {
        font-size: 0.7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #93c5fd;
    }

    .pp-hero-inner {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 22px;
        flex-wrap: wrap;
    }

    .pp-identity {
        display: flex;
        align-items: center;
        gap: 18px;
        flex: 1 1 450px;
        min-width: 0;
    }

    .pp-avatar-wrap {
        position: relative;
        flex-shrink: 0;
    }

    .pp-avatar {
        width: 108px;
        height: 108px;
        border-radius: 22px;
        object-fit: cover;
        object-position: top;
        border: 3px solid rgba(250, 204, 21, 0.9);
        background: #0f172a;
        box-shadow: 0 12px 26px rgba(0, 0, 0, 0.35);
    }

    .pp-team-badge-float {
        position: absolute;
        right: -8px;
        bottom: -8px;
        width: 38px;
        height: 38px;
        border-radius: 10px;
        background: #ffffff;
        padding: 3px;
        object-fit: contain;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.28);
        border: 1px solid #e2e8f0;
    }

    .pp-identity-copy {
        min-width: 0;
    }

    .pp-eyebrow {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 7px;
        margin-bottom: 7px;
    }

    .pp-pill {
        display: inline-flex;
        align-items: center;
        gap: 5px;
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 0.04em;
        text-transform: uppercase;
        padding: 4px 10px;
        border-radius: 999px;
        white-space: nowrap;
    }

    .pp-pill-role {
        background: rgba(255, 255, 255, 0.14);
        border: 1px solid rgba(255, 255, 255, 0.24);
        color: #f8fafc;
    }

    .pp-pill-lead {
        background: linear-gradient(135deg, #facc15 0%, #eab308 100%);
        color: #0f172a;
    }

    .pp-pill-team {
        background: rgba(59, 130, 246, 0.28);
        border: 1px solid rgba(147, 197, 253, 0.4);
        color: #e0f2fe;
    }

    .pp-name {
        font-size: clamp(1.45rem, 2.8vw, 2rem);
        font-weight: 800;
        letter-spacing: -0.02em;
        line-height: 1.15;
        margin: 0 0 6px;
        color: #ffffff;
    }

    .pp-traits {
        font-size: 0.84rem;
        color: #cbd5e1;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 10px;
        margin: 0;
    }

    .pp-hero-summary {
        display: grid;
        grid-template-columns: repeat(4, minmax(74px, 1fr));
        gap: 10px;
        background: rgba(7, 20, 43, 0.45);
        border: 1px solid rgba(255, 255, 255, 0.16);
        border-radius: 16px;
        padding: 12px 14px;
        backdrop-filter: blur(8px);
        flex: 0 0 auto;
    }

    .pp-hero-stat {
        text-align: center;
        padding: 2px 6px;
    }

    .pp-hero-stat-val {
        font-size: 1.32rem;
        font-weight: 800;
        color: #facc15;
        line-height: 1.1;
        font-variant-numeric: tabular-nums;
    }

    .pp-hero-stat-lbl {
        font-size: 0.65rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #cbd5e1;
        margin-top: 3px;
    }

    /* 2. Career Snapshot KPI Strip */
    .pp-kpi-grid {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 12px;
        margin-bottom: 22px;
    }

    .pp-kpi-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 14px 15px;
        box-shadow: 0 4px 14px rgba(15, 23, 42, 0.04);
        min-width: 0;
    }

    .pp-kpi-top {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 6px;
    }

    .pp-kpi-label {
        font-size: 0.69rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .pp-kpi-icon {
        width: 28px;
        height: 28px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.78rem;
        flex-shrink: 0;
    }

    .pp-kpi-value {
        font-size: 1.38rem;
        font-weight: 800;
        color: #0f172a;
        line-height: 1.15;
        font-variant-numeric: tabular-nums;
        margin-bottom: 2px;
    }

    .pp-kpi-sub {
        font-size: 0.71rem;
        font-weight: 600;
        color: #64748b;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* 3. Main Content Grid */
    .pp-main-grid {
        display: grid;
        grid-template-columns: minmax(0, 1.8fr) minmax(0, 1fr);
        gap: 20px;
        align-items: start;
    }

    .pp-main-grid > * {
        min-width: 0;
    }

    .pp-panel {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 18px;
        box-shadow: 0 6px 18px rgba(15, 23, 42, 0.04);
        overflow: hidden;
        margin-bottom: 18px;
    }

    .pp-panel:last-child {
        margin-bottom: 0;
    }

    .pp-panel-head {
        padding: 13px 18px;
        background: #f8fafc;
        border-bottom: 1px solid #e2e8f0;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .pp-panel-title {
        font-size: 0.9rem;
        font-weight: 800;
        color: #0f172a;
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .pp-panel-sub {
        font-size: 0.74rem;
        font-weight: 700;
        color: #64748b;
        white-space: nowrap;
    }

    .pp-panel-body {
        padding: 16px 18px;
    }

    /* Pro Cricket Career Table */
    .pp-table-scroll {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    .pp-stats-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 520px;
        font-variant-numeric: tabular-nums;
    }

    .pp-stats-table th {
        font-size: 0.69rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: #64748b;
        padding: 8px 10px;
        border-bottom: 2px solid #e2e8f0;
        text-align: center;
        white-space: nowrap;
    }

    .pp-stats-table th:first-child,
    .pp-stats-table td:first-child {
        text-align: left;
    }

    .pp-stats-table td {
        font-size: 0.92rem;
        font-weight: 700;
        color: #0f172a;
        padding: 12px 10px;
        border-bottom: 1px solid #f1f5f9;
        text-align: center;
        white-space: nowrap;
    }

    .pp-stats-table tr:last-child td {
        border-bottom: none;
    }

    .pp-highlight-num {
        color: #1d4ed8 !important;
        font-weight: 800 !important;
    }

    .pp-highlight-red {
        color: #dc2626 !important;
        font-weight: 800 !important;
    }

    /* Scoring Breakdown Visual Bar */
    .pp-breakdown-box {
        margin-top: 14px;
        padding: 13px 14px;
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
    }

    .pp-breakdown-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 8px;
        margin-bottom: 8px;
        font-size: 0.76rem;
        font-weight: 700;
        color: #334155;
    }

    .pp-stacked-bar {
        display: flex;
        height: 11px;
        border-radius: 999px;
        overflow: hidden;
        background: #e2e8f0;
        margin-bottom: 10px;
    }

    .pp-seg-4s { background: #2563eb; }
    .pp-seg-6s { background: #f59e0b; }
    .pp-seg-run { background: #94a3b8; }

    .pp-legend-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 14px;
        font-size: 0.74rem;
        color: #475569;
        font-weight: 600;
    }

    .pp-legend-dot {
        width: 9px;
        height: 9px;
        border-radius: 50%;
        display: inline-block;
        margin-right: 5px;
    }

    /* Bowling Summary Strip */
    .pp-bowl-meters {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 10px;
        margin-top: 14px;
    }

    .pp-mini-meter {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 12px;
        text-align: center;
    }

    .pp-mini-meter-val {
        font-size: 1.05rem;
        font-weight: 800;
        color: #0f172a;
        font-variant-numeric: tabular-nums;
    }

    .pp-mini-meter-lbl {
        font-size: 0.67rem;
        font-weight: 700;
        text-transform: uppercase;
        color: #64748b;
        margin-top: 2px;
    }

    /* Recent Matches List */
    .pp-match-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid #f1f5f9;
        text-decoration: none;
        color: inherit;
        transition: background 0.14s ease;
    }

    .pp-match-row:first-child { padding-top: 2px; }
    .pp-match-row:last-child { border-bottom: none; padding-bottom: 2px; }
    .pp-match-row:hover .pp-match-opp { color: #1d4ed8; }

    .pp-match-left {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
        flex: 1;
    }

    .pp-res-pill {
        width: 30px;
        height: 30px;
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 0.74rem;
        font-weight: 800;
        flex-shrink: 0;
    }

    .pp-res-w { background: #dcfce7; color: #15803d; }
    .pp-res-l { background: #fee2e2; color: #b91c1c; }
    .pp-res-n { background: #e2e8f0; color: #475569; }

    .pp-match-meta {
        min-width: 0;
    }

    .pp-match-opp {
        font-size: 0.87rem;
        font-weight: 700;
        color: #0f172a;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .pp-match-sub {
        font-size: 0.73rem;
        color: #64748b;
        display: flex;
        align-items: center;
        gap: 6px;
        flex-wrap: wrap;
    }

    .pp-match-right {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-shrink: 0;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .pp-perf-badge {
        padding: 4px 10px;
        border-radius: 999px;
        font-size: 0.74rem;
        font-weight: 800;
        font-variant-numeric: tabular-nums;
        white-space: nowrap;
    }

    /* Sidebar Bio & Fielding */
    .pp-bio-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .pp-bio-item {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 12px;
        min-width: 0;
    }

    .pp-bio-item.is-full {
        grid-column: span 2;
    }

    .pp-bio-lbl {
        font-size: 0.65rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: #64748b;
        margin-bottom: 2px;
    }

    .pp-bio-val {
        font-size: 0.86rem;
        font-weight: 700;
        color: #0f172a;
        word-break: break-word;
    }

    .pp-motm-banner {
        display: flex;
        align-items: center;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 14px;
        background: linear-gradient(135deg, #fffbeb 0%, #fef3c7 100%);
        border: 1px solid #fde68a;
        margin-bottom: 14px;
    }

    .pp-motm-icon {
        width: 42px;
        height: 42px;
        border-radius: 12px;
        background: #f59e0b;
        color: #ffffff;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.15rem;
        flex-shrink: 0;
    }

    .pp-field-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        padding: 10px 0;
        border-bottom: 1px solid #f1f5f9;
        font-size: 0.86rem;
    }

    .pp-field-row:last-child {
        border-bottom: none;
        padding-bottom: 2px;
    }

    /* Responsive Breakpoints */
    @media (max-width: 1100px) {
        .pp-kpi-grid {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 991px) {
        .pp-main-grid {
            grid-template-columns: minmax(0, 1fr);
        }
    }

    @media (max-width: 767px) {
        .player-profile-shell {
            padding: 16px 12px 36px;
        }

        .pp-hero {
            padding: 18px 16px 20px;
            border-radius: 18px;
        }

        .pp-avatar {
            width: 86px;
            height: 86px;
            border-radius: 18px;
        }

        .pp-hero-summary {
            width: 100%;
        }

        .pp-kpi-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
        }

        .pp-bowl-meters {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 480px) {
        .player-profile-shell {
            padding: 12px 10px 28px;
        }

        .pp-hero {
            padding: 15px 13px 16px;
            margin-bottom: 14px;
        }

        .pp-identity {
            gap: 13px;
        }

        .pp-avatar {
            width: 74px;
            height: 74px;
            border-radius: 16px;
        }

        .pp-team-badge-float {
            width: 30px;
            height: 30px;
            right: -6px;
            bottom: -6px;
        }

        .pp-hero-summary {
            padding: 10px 8px;
            gap: 6px;
        }

        .pp-hero-stat-val {
            font-size: 1.12rem;
        }

        .pp-panel-head,
        .pp-panel-body {
            padding-left: 14px;
            padding-right: 14px;
        }

        .pp-match-row {
            flex-direction: column;
            align-items: flex-start;
            gap: 8px;
        }

        .pp-match-right {
            width: 100%;
            justify-content: flex-start;
            padding-left: 42px;
        }
    }

    @media (max-width: 400px) {
        .pp-hero-summary {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .pp-kpi-value {
            font-size: 1.24rem;
        }
    }
</style>

<div class="player-profile-shell">
    <div class="pp-container">
        <?php if ($error_message): ?>
            <div class="bg-white border rounded-4 p-4 p-md-5 text-center shadow-sm">
                <i class="fas fa-user-slash fa-3x text-danger opacity-75 mb-3"></i>
                <h4 class="fw-bold text-dark mb-2"><?= htmlspecialchars($error_message) ?></h4>
                <p class="text-secondary small mb-4">We could not load this player profile or career statistics.</p>
                <a href="javascript:history.back()" class="btn btn-primary rounded-pill px-4 fw-bold">
                    <i class="fas fa-arrow-left me-2"></i>Go Back
                </a>
            </div>
        <?php else: ?>
            <!-- 1. Broadcast Player Hero -->
            <section class="pp-hero">
                <div class="pp-hero-top">
                    <a href="javascript:history.back()" class="pp-back-btn">
                        <i class="fas fa-arrow-left"></i> Back
                    </a>
                    <span class="pp-hero-tag">CPT League Official Player Profile</span>
                </div>

                <div class="pp-hero-inner">
                    <div class="pp-identity">
                        <div class="pp-avatar-wrap">
                            <img src="<?= htmlspecialchars($avatarUrl) ?>"
                                onerror="this.src='../assets/images/default-player.png'"
                                alt="<?= htmlspecialchars($displayName) ?>"
                                class="pp-avatar">
                            <?php if ($teamLogoUrl !== ''): ?>
                                <img src="<?= htmlspecialchars($teamLogoUrl) ?>"
                                    onerror="this.src='../assets/images/default-team.png'"
                                    alt="<?= htmlspecialchars($playerTeam['team_name'] ?? 'Team') ?>"
                                    class="pp-team-badge-float">
                            <?php endif; ?>
                        </div>

                        <div class="pp-identity-copy">
                            <div class="pp-eyebrow">
                                <span class="pp-pill pp-pill-role">
                                    <i class="fas fa-id-badge"></i> <?= htmlspecialchars($playingRole) ?>
                                </span>
                                <?php if ($leadershipRole !== ''): ?>
                                    <span class="pp-pill pp-pill-lead">
                                        <i class="fas fa-crown"></i> <?= htmlspecialchars($leadershipRole) ?>
                                    </span>
                                <?php endif; ?>
                                <?php if ($playerTeam): ?>
                                    <span class="pp-pill pp-pill-team">
                                        <i class="fas fa-shield-alt"></i> <?= htmlspecialchars($playerTeam['team_name']) ?>
                                    </span>
                                <?php endif; ?>
                            </div>

                            <h1 class="pp-name"><?= htmlspecialchars($displayName) ?></h1>

                            <p class="pp-traits">
                                <?php if (!empty($player['batting_hand'])): ?>
                                    <span><i class="fas fa-baseball-bat-ball me-1 text-warning"></i><?= htmlspecialchars($player['batting_hand']) ?></span>
                                <?php endif; ?>
                                <?php if (!empty($player['bowling_type'])): ?>
                                    <span>&bull; <?= htmlspecialchars($player['bowling_type']) ?></span>
                                <?php endif; ?>
                                <?php if ($age !== null): ?>
                                    <span>&bull; Age <?= (int) $age ?></span>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>

                    <div class="pp-hero-summary">
                        <div class="pp-hero-stat">
                            <div class="pp-hero-stat-val"><?= number_format($playerStats['matches_played']) ?></div>
                            <div class="pp-hero-stat-lbl">Matches</div>
                        </div>
                        <div class="pp-hero-stat">
                            <div class="pp-hero-stat-val"><?= number_format($playerStats['runs_scored']) ?></div>
                            <div class="pp-hero-stat-lbl">Runs</div>
                        </div>
                        <div class="pp-hero-stat">
                            <div class="pp-hero-stat-val"><?= number_format($playerStats['wickets_taken']) ?></div>
                            <div class="pp-hero-stat-lbl">Wickets</div>
                        </div>
                        <div class="pp-hero-stat">
                            <div class="pp-hero-stat-val"><?= number_format($playerStats['man_of_match']) ?></div>
                            <div class="pp-hero-stat-lbl">MOTM</div>
                        </div>
                    </div>
                </div>
            </section>

            <!-- 2. Career Snapshot KPI Strip -->
            <section class="pp-kpi-grid" aria-label="Career Headline Stats">
                <div class="pp-kpi-card">
                    <div class="pp-kpi-top">
                        <span class="pp-kpi-label">Highest Score</span>
                        <span class="pp-kpi-icon bg-primary-subtle text-primary"><i class="fas fa-arrow-up"></i></span>
                    </div>
                    <div class="pp-kpi-value"><?= (int) $playerStats['highest_score'] ?></div>
                    <div class="pp-kpi-sub"><?= $playerStats['innings_batted'] ?> Innings Batted</div>
                </div>

                <div class="pp-kpi-card">
                    <div class="pp-kpi-top">
                        <span class="pp-kpi-label">Bat Avg / SR</span>
                        <span class="pp-kpi-icon bg-info-subtle text-info"><i class="fas fa-bolt"></i></span>
                    </div>
                    <div class="pp-kpi-value"><?= number_format($playerStats['batting_average'], 1) ?></div>
                    <div class="pp-kpi-sub">SR <?= number_format($playerStats['strike_rate'], 1) ?> &bull; <?= $playerStats['balls_faced'] ?> BF</div>
                </div>

                <div class="pp-kpi-card">
                    <div class="pp-kpi-top">
                        <span class="pp-kpi-label">Boundaries</span>
                        <span class="pp-kpi-icon bg-warning-subtle text-warning"><i class="fas fa-fire"></i></span>
                    </div>
                    <div class="pp-kpi-value"><?= $playerStats['fours'] ?> / <?= $playerStats['sixes'] ?></div>
                    <div class="pp-kpi-sub"><?= $boundaryPct ?>% runs from 4s/6s</div>
                </div>

                <div class="pp-kpi-card">
                    <div class="pp-kpi-top">
                        <span class="pp-kpi-label">Best Bowling</span>
                        <span class="pp-kpi-icon bg-danger-subtle text-danger"><i class="fas fa-bowling-ball"></i></span>
                    </div>
                    <div class="pp-kpi-value"><?= htmlspecialchars($playerStats['best_bowling']) ?></div>
                    <div class="pp-kpi-sub"><?= $playerStats['overs_bowled'] ?> Overs Bowled</div>
                </div>

                <div class="pp-kpi-card">
                    <div class="pp-kpi-top">
                        <span class="pp-kpi-label">Economy Rate</span>
                        <span class="pp-kpi-icon bg-success-subtle text-success"><i class="fas fa-tachometer-alt"></i></span>
                    </div>
                    <div class="pp-kpi-value"><?= number_format($playerStats['economy_rate'], 2) ?></div>
                    <div class="pp-kpi-sub">Avg <?= number_format($playerStats['bowling_average'], 1) ?> &bull; <?= $playerStats['maidens'] ?> Mdn</div>
                </div>

                <div class="pp-kpi-card">
                    <div class="pp-kpi-top">
                        <span class="pp-kpi-label">Fielding Impact</span>
                        <span class="pp-kpi-icon bg-secondary-subtle text-secondary"><i class="fas fa-hands"></i></span>
                    </div>
                    <div class="pp-kpi-value"><?= $playerStats['catches'] + $playerStats['run_outs'] + $playerStats['stumpings'] ?></div>
                    <div class="pp-kpi-sub"><?= $playerStats['catches'] ?>C &bull; <?= $playerStats['run_outs'] ?>RO &bull; <?= $playerStats['stumpings'] ?>ST</div>
                </div>
            </section>

            <!-- 3. Main Cricket Analytics & Form Layout -->
            <div class="pp-main-grid">
                <!-- Left Main Column -->
                <div>
                    <!-- Batting Career Summary -->
                    <div class="pp-panel">
                        <div class="pp-panel-head">
                            <h2 class="pp-panel-title">
                                <i class="fas fa-baseball-bat-ball text-primary"></i>
                                Batting Career
                            </h2>
                            <span class="pp-panel-sub">All Completed Matches</span>
                        </div>
                        <div class="pp-panel-body">
                            <div class="pp-table-scroll">
                                <table class="pp-stats-table">
                                    <thead>
                                        <tr>
                                            <th>Format</th>
                                            <th>Mat</th>
                                            <th>Inn</th>
                                            <th>Runs</th>
                                            <th>BF</th>
                                            <th>HS</th>
                                            <th>Avg</th>
                                            <th>SR</th>
                                            <th>4s</th>
                                            <th>6s</th>
                                            <th>50s</th>
                                            <th>100s</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td class="text-secondary">Overall</td>
                                            <td><?= $playerStats['matches_played'] ?></td>
                                            <td><?= $playerStats['innings_batted'] ?></td>
                                            <td class="pp-highlight-num"><?= $playerStats['runs_scored'] ?></td>
                                            <td><?= $playerStats['balls_faced'] ?></td>
                                            <td><?= $playerStats['highest_score'] ?></td>
                                            <td><?= number_format($playerStats['batting_average'], 2) ?></td>
                                            <td><?= number_format($playerStats['strike_rate'], 1) ?></td>
                                            <td><?= $playerStats['fours'] ?></td>
                                            <td><?= $playerStats['sixes'] ?></td>
                                            <td><?= $playerStats['half_centuries'] ?></td>
                                            <td><?= $playerStats['centuries'] ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pp-breakdown-box">
                                <div class="pp-breakdown-head">
                                    <span>Run Scoring Breakdown</span>
                                    <span><?= $totalRuns > 0 ? ($boundaryPct . '% Boundary Share') : 'No runs scored yet' ?></span>
                                </div>
                                <?php if ($totalRuns > 0): ?>
                                    <div class="pp-stacked-bar">
                                        <div class="pp-seg-4s" style="width: <?= $pctFours ?>%;" title="Runs in 4s: <?= $runsFours ?>"></div>
                                        <div class="pp-seg-6s" style="width: <?= $pctSixes ?>%;" title="Runs in 6s: <?= $runsSixes ?>"></div>
                                        <div class="pp-seg-run" style="width: <?= $pctRunning ?>%;" title="Running between wickets: <?= $runsRunning ?>"></div>
                                    </div>
                                    <div class="pp-legend-row">
                                        <span><span class="pp-legend-dot pp-seg-4s"></span>4s: <?= $runsFours ?> runs (<?= $pctFours ?>%)</span>
                                        <span><span class="pp-legend-dot pp-seg-6s"></span>6s: <?= $runsSixes ?> runs (<?= $pctSixes ?>%)</span>
                                        <span><span class="pp-legend-dot pp-seg-run"></span>Running: <?= $runsRunning ?> runs (<?= $pctRunning ?>%)</span>
                                    </div>
                                <?php else: ?>
                                    <div class="text-secondary small">Boundary distribution chart will populate once the player bats in completed matches.</div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Bowling Career Summary -->
                    <div class="pp-panel">
                        <div class="pp-panel-head">
                            <h2 class="pp-panel-title">
                                <i class="fas fa-bowling-ball text-danger"></i>
                                Bowling Career
                            </h2>
                            <span class="pp-panel-sub">All Completed Matches</span>
                        </div>
                        <div class="pp-panel-body">
                            <div class="pp-table-scroll">
                                <table class="pp-stats-table">
                                    <thead>
                                        <tr>
                                            <th>Format</th>
                                            <th>Mat</th>
                                            <th>Inn</th>
                                            <th>Overs</th>
                                            <th>Mdns</th>
                                            <th>Runs</th>
                                            <th>Wkts</th>
                                            <th>BBI</th>
                                            <th>Econ</th>
                                            <th>Avg</th>
                                            <th>SR</th>
                                            <th>5W</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr>
                                            <td class="text-secondary">Overall</td>
                                            <td><?= $playerStats['matches_played'] ?></td>
                                            <td><?= $playerStats['innings_bowled'] ?></td>
                                            <td><?= htmlspecialchars($playerStats['overs_bowled']) ?></td>
                                            <td><?= $playerStats['maidens'] ?></td>
                                            <td><?= $playerStats['runs_conceded'] ?></td>
                                            <td class="pp-highlight-red"><?= $playerStats['wickets_taken'] ?></td>
                                            <td><?= htmlspecialchars($playerStats['best_bowling']) ?></td>
                                            <td><?= number_format($playerStats['economy_rate'], 2) ?></td>
                                            <td><?= number_format($playerStats['bowling_average'], 2) ?></td>
                                            <td><?= number_format($playerStats['bowling_sr'], 1) ?></td>
                                            <td><?= $playerStats['five_wickets'] ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="pp-bowl-meters">
                                <div class="pp-mini-meter">
                                    <div class="pp-mini-meter-val"><?= htmlspecialchars($playerStats['best_bowling']) ?></div>
                                    <div class="pp-mini-meter-lbl">Best Figures</div>
                                </div>
                                <div class="pp-mini-meter">
                                    <div class="pp-mini-meter-val"><?= number_format($playerStats['economy_rate'], 2) ?></div>
                                    <div class="pp-mini-meter-lbl">Economy</div>
                                </div>
                                <div class="pp-mini-meter">
                                    <div class="pp-mini-meter-val"><?= $playerStats['three_wickets'] ?></div>
                                    <div class="pp-mini-meter-lbl">3+ Wkt Hauls</div>
                                </div>
                                <div class="pp-mini-meter">
                                    <div class="pp-mini-meter-val"><?= $playerStats['five_wickets'] ?></div>
                                    <div class="pp-mini-meter-lbl">5+ Wkt Hauls</div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Career Breakdown by Match Type -->
                    <?php if (!empty($formatSplits)): ?>
                        <div class="pp-panel">
                            <div class="pp-panel-head">
                                <h2 class="pp-panel-title">
                                    <i class="fas fa-layer-group text-info"></i>
                                    Breakdown by Match Type
                                </h2>
                                <span class="pp-panel-sub"><?= count($formatSplits) ?> Categories</span>
                            </div>
                            <div class="pp-panel-body">
                                <div class="pp-table-scroll">
                                    <table class="pp-stats-table" style="min-width: 460px;">
                                        <thead>
                                            <tr>
                                                <th>Match Type</th>
                                                <th>Mat</th>
                                                <th>Inn</th>
                                                <th>Runs</th>
                                                <th>HS</th>
                                                <th>SR</th>
                                                <th>Wkts</th>
                                                <th>Runs Conc.</th>
                                            </tr>
                                        </thead>
                                        <tbody>
                                            <?php foreach ($formatSplits as $sp): ?>
                                                <?php
                                                $spBalls = (int) ($sp['balls'] ?? 0);
                                                $spRuns = (int) ($sp['runs'] ?? 0);
                                                $spSr = $spBalls > 0 ? ($spRuns / $spBalls) * 100 : 0;
                                                ?>
                                                <tr>
                                                    <td class="text-dark"><?= htmlspecialchars($sp['match_format']) ?></td>
                                                    <td><?= (int) $sp['matches'] ?></td>
                                                    <td><?= (int) $sp['bat_inn'] ?></td>
                                                    <td class="pp-highlight-num"><?= $spRuns ?></td>
                                                    <td><?= (int) $sp['hs'] ?></td>
                                                    <td><?= number_format($spSr, 1) ?></td>
                                                    <td class="pp-highlight-red"><?= (int) $sp['wkts'] ?></td>
                                                    <td><?= (int) $sp['runs_conceded'] ?></td>
                                                </tr>
                                            <?php endforeach; ?>
                                        </tbody>
                                    </table>
                                </div>
                            </div>
                        </div>
                    <?php endif; ?>

                    <!-- Recent Match Form Log -->
                    <div class="pp-panel">
                        <div class="pp-panel-head">
                            <h2 class="pp-panel-title">
                                <i class="fas fa-history text-success"></i>
                                Recent Match Form
                            </h2>
                            <span class="pp-panel-sub">Last <?= count($recentMatches) ?> Matches</span>
                        </div>
                        <div class="pp-panel-body">
                            <?php if (empty($recentMatches)): ?>
                                <div class="text-center py-4 text-muted small">
                                    No completed match appearances recorded yet for this player.
                                </div>
                            <?php else: ?>
                                <?php foreach ($recentMatches as $rm): ?>
                                    <?php
                                    $pTid = (int) ($rm['player_team_id'] ?? 0);
                                    if ($pTid <= 0 && !empty($playerTeamIds)) {
                                        if (in_array((int) $rm['team1_id'], $playerTeamIds, true)) {
                                            $pTid = (int) $rm['team1_id'];
                                        } elseif (in_array((int) $rm['team2_id'], $playerTeamIds, true)) {
                                            $pTid = (int) $rm['team2_id'];
                                        }
                                    }
                                    $oppName = ($pTid === (int) $rm['team1_id'])
                                        ? ($rm['team2_name'] ?: 'Opponent')
                                        : (($pTid === (int) $rm['team2_id'])
                                            ? ($rm['team1_name'] ?: 'Opponent')
                                            : (($rm['team1_name'] ?? '') . ' vs ' . ($rm['team2_name'] ?? '')));

                                    $winId = (int) ($rm['winner_id'] ?? 0);
                                    if ($winId > 0 && $pTid > 0) {
                                        if ($winId === $pTid) {
                                            $resClass = 'pp-res-w';
                                            $resLetter = 'W';
                                        } else {
                                            $resClass = 'pp-res-l';
                                            $resLetter = 'L';
                                        }
                                    } else {
                                        $resClass = 'pp-res-n';
                                        $resLetter = '-';
                                    }

                                    $rmRuns = (int) ($rm['runs_scored'] ?? 0);
                                    $rmBalls = (int) ($rm['balls_faced'] ?? 0);
                                    $rmWkts = (int) ($rm['wickets_taken'] ?? 0);
                                    $rmConc = (int) ($rm['runs_conceded'] ?? 0);
                                    $rmOvers = trim((string) ($rm['overs_bowled'] ?? '0.0'));
                                    $didBat = $rmBalls > 0 || $rmRuns > 0;
                                    $didBowl = ($rmOvers !== '' && $rmOvers !== '0.0' && $rmOvers !== '0') || $rmWkts > 0;
                                    ?>
                                    <a href="../view_match_summary.php?id=<?= (int) $rm['match_id'] ?>" class="pp-match-row">
                                        <div class="pp-match-left">
                                            <span class="pp-res-pill <?= $resClass ?>"><?= $resLetter ?></span>
                                            <div class="pp-match-meta">
                                                <div class="pp-match-opp">
                                                    vs <?= htmlspecialchars($oppName) ?>
                                                </div>
                                                <div class="pp-match-sub">
                                                    <span><?= !empty($rm['match_date']) ? date('d M Y', strtotime($rm['match_date'])) : 'TBD' ?></span>
                                                    <?php if (!empty($rm['tournament_name'])): ?>
                                                        <span>&bull; <?= htmlspecialchars($rm['tournament_name']) ?></span>
                                                    <?php endif; ?>
                                                    <?php if (!empty($rm['match_type'])): ?>
                                                        <span>&bull; <?= htmlspecialchars($rm['match_type']) ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="pp-match-right">
                                            <?php if ($didBat): ?>
                                                <span class="pp-perf-badge bg-primary-subtle text-primary">
                                                    Bat: <?= $rmRuns ?> (<?= $rmBalls ?>)
                                                </span>
                                            <?php endif; ?>
                                            <?php if ($didBowl): ?>
                                                <span class="pp-perf-badge bg-danger-subtle text-danger">
                                                    Bowl: <?= $rmWkts ?>/<?= $rmConc ?> (<?= htmlspecialchars($rmOvers) ?>)
                                                </span>
                                            <?php endif; ?>
                                            <?php if (!$didBat && !$didBowl): ?>
                                                <span class="pp-perf-badge bg-light text-secondary border">Playing XI</span>
                                            <?php endif; ?>
                                        </div>
                                    </a>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <!-- Right Sidebar Column -->
                <div>
                    <!-- Player Profile & Playing Style -->
                    <div class="pp-panel">
                        <div class="pp-panel-head">
                            <h2 class="pp-panel-title">
                                <i class="fas fa-user-check text-primary"></i>
                                Player Bio &amp; DNA
                            </h2>
                        </div>
                        <div class="pp-panel-body">
                            <div class="pp-bio-grid">
                                <div class="pp-bio-item is-full">
                                    <div class="pp-bio-lbl">Full Name</div>
                                    <div class="pp-bio-val"><?= htmlspecialchars($displayName) ?></div>
                                </div>
                                <div class="pp-bio-item">
                                    <div class="pp-bio-lbl">Date of Birth</div>
                                    <div class="pp-bio-val">
                                        <?= !empty($player['dob']) ? date('d M Y', strtotime($player['dob'])) : '—' ?>
                                    </div>
                                </div>
                                <div class="pp-bio-item">
                                    <div class="pp-bio-lbl">Playing Role</div>
                                    <div class="pp-bio-val"><?= htmlspecialchars($playingRole) ?></div>
                                </div>
                                <div class="pp-bio-item">
                                    <div class="pp-bio-lbl">Batting Hand</div>
                                    <div class="pp-bio-val"><?= htmlspecialchars($player['batting_hand'] ?: '—') ?></div>
                                </div>
                                <div class="pp-bio-item">
                                    <div class="pp-bio-lbl">Batting Order</div>
                                    <div class="pp-bio-val"><?= htmlspecialchars($player['batting_order'] ?: '—') ?></div>
                                </div>
                                <div class="pp-bio-item">
                                    <div class="pp-bio-lbl">Bowling Type</div>
                                    <div class="pp-bio-val"><?= htmlspecialchars($player['bowling_type'] ?: '—') ?></div>
                                </div>
                                <div class="pp-bio-item">
                                    <div class="pp-bio-lbl">Bowling Arm</div>
                                    <div class="pp-bio-val"><?= htmlspecialchars($player['bowling_arm'] ?: '—') ?></div>
                                </div>
                                <?php if (!empty($player['city'])): ?>
                                    <div class="pp-bio-item is-full">
                                        <div class="pp-bio-lbl">Hometown / City</div>
                                        <div class="pp-bio-val"><?= htmlspecialchars($player['city']) ?></div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Awards, Milestones & Fielding -->
                    <div class="pp-panel">
                        <div class="pp-panel-head">
                            <h2 class="pp-panel-title">
                                <i class="fas fa-award text-warning"></i>
                                Milestones &amp; Fielding
                            </h2>
                        </div>
                        <div class="pp-panel-body">
                            <div class="pp-motm-banner">
                                <div class="pp-motm-icon">
                                    <i class="fas fa-trophy"></i>
                                </div>
                                <div>
                                    <div class="fw-bold text-dark" style="font-size: 1.25rem; line-height: 1.1;">
                                        <?= (int) $playerStats['man_of_match'] ?>
                                    </div>
                                    <div class="text-secondary fw-bold" style="font-size: 0.72rem; text-transform: uppercase;">
                                        Man of the Match Awards
                                    </div>
                                </div>
                            </div>

                            <div>
                                <div class="pp-field-row">
                                    <span class="text-secondary fw-semibold">Catches</span>
                                    <span class="fw-bold text-dark"><?= (int) $playerStats['catches'] ?></span>
                                </div>
                                <div class="pp-field-row">
                                    <span class="text-secondary fw-semibold">Run Outs</span>
                                    <span class="fw-bold text-dark"><?= (int) $playerStats['run_outs'] ?></span>
                                </div>
                                <div class="pp-field-row">
                                    <span class="text-secondary fw-semibold">Stumpings</span>
                                    <span class="fw-bold text-dark"><?= (int) $playerStats['stumpings'] ?></span>
                                </div>
                                <div class="pp-field-row">
                                    <span class="text-secondary fw-semibold">30+ Scores</span>
                                    <span class="fw-bold text-primary"><?= (int) $playerStats['thirties'] ?></span>
                                </div>
                                <div class="pp-field-row">
                                    <span class="text-secondary fw-semibold">50s / 100s</span>
                                    <span class="fw-bold text-primary"><?= (int) $playerStats['half_centuries'] ?> / <?= (int) $playerStats['centuries'] ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
