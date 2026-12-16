<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/env_loader.php';
require_once __DIR__ . '/../includes/profile_components.php';

loadProjectEnv(__DIR__ . '/..');
require_login();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'player') {
    header("Location: ../index.php");
    exit();
}

$cloudName = getProfileCloudName();
$user_id = (int) $_SESSION['user_id'];
$user = null;
$playerTeam = null;
$playerTeamIds = [];
$errors = [];
$success = '';

try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        header("Location: ../login/login.php");
        exit();
    }
} catch (PDOException $e) {
    $errors[] = "Database error occurred while loading player profile.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $previousUser = $user;
    $uploadResult = null;

    try {
        $update_data = [];

        // Cricket Profile Updates
        foreach (['playing_role', 'batting_hand', 'batting_order', 'bowling_type', 'bowling_arm'] as $cField) {
            if (isset($_POST[$cField])) {
                $val = trim((string) $_POST[$cField]);
                if ($val !== '') {
                    $update_data[$cField] = $val;
                }
            }
        }

        // Personal Details Updates
        if (isset($_POST['full_name'])) {
            $fullName = trim((string) $_POST['full_name']);
            if ($fullName === '') {
                $errors[] = "Full name is required.";
            } else {
                $update_data['name'] = $fullName;
                $update_data['full_name'] = $fullName;
            }
        }
        if (isset($_POST['email'])) {
            $email = trim($_POST['email']);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Please enter a valid email address.";
            } else {
                $update_data['email'] = $email;
            }
        }
        if (isset($_POST['phone']) && trim($_POST['phone']) !== '') {
            $update_data['phone'] = trim($_POST['phone']);
        }
        if (isset($_POST['dob']) && trim($_POST['dob']) !== '') {
            $update_data['dob'] = trim($_POST['dob']);
        }
        if (isset($_POST['address'])) {
            $update_data['address'] = trim($_POST['address']);
        }
        if (isset($_POST['city']) && trim($_POST['city']) !== '') {
            $update_data['city'] = trim($_POST['city']);
        }
        if (isset($_POST['bio'])) {
            $update_data['bio'] = trim($_POST['bio']);
        }

        // Handle profile image upload (InfinityFree + Cloudinary replacement)
        if (empty($errors) && isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
            $uploadResult = handleProfileImageUpload($_FILES['profile_image'], 'player_');
            if (!$uploadResult['ok']) {
                $errors[] = $uploadResult['error'];
            } else {
                $update_data['profile_image'] = $uploadResult['profile_image'];
                $update_data['profile_image_url'] = $uploadResult['profile_image_url'];
            }
        }

        if (empty($errors) && !empty($update_data)) {
            $set_parts = [];
            $params = [];

            foreach ($update_data as $column => $value) {
                $set_parts[] = "$column = ?";
                $params[] = $value;
            }

            $params[] = $user_id;
            $stmt = $pdo->prepare("UPDATE users SET " . implode(', ', $set_parts) . " WHERE id = ?");
            $stmt->execute($params);

            if (isset($update_data['name'])) {
                $_SESSION['name'] = $update_data['name'];
            }

            if ($uploadResult && !empty($uploadResult['ok'])) {
                $_SESSION['profile_image'] = $uploadResult['profile_image'];
                $_SESSION['profile_image_url'] = $uploadResult['profile_image_url'] ?? '';
                deletePreviousProfileImages(
                    $previousUser,
                    $uploadResult['profile_image'],
                    $uploadResult['cloudinary_public_id'],
                    $uploadResult['profile_image_url']
                );
            }

            $success = "Player profile updated successfully.";

            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        } elseif (!empty($errors)) {
            cleanupFailedProfileUpload($uploadResult);
        }
    } catch (PDOException $e) {
        cleanupFailedProfileUpload($uploadResult);
        error_log("Player Profile Update Error: " . $e->getMessage());
        $errors[] = "Database error occurred while updating profile.";
    }
}

// Fetch player team assignment and real dynamic career stats
$careerStats = [
    'matches_played' => 0,
    'innings_batted' => 0,
    'runs_scored' => 0,
    'balls_faced' => 0,
    'highest_score' => 0,
    'batting_average' => 0,
    'strike_rate' => 0,
    'fours' => 0,
    'sixes' => 0,
    'centuries' => 0,
    'half_centuries' => 0,
    'innings_bowled' => 0,
    'wickets_taken' => 0,
    'runs_conceded' => 0,
    'overs_bowled' => '0.0',
    'economy_rate' => 0,
    'bowling_average' => 0,
    'best_bowling' => '-',
    'catches' => 0,
    'run_outs' => 0,
    'stumpings' => 0,
    'man_of_match' => 0,
];
$recentMatches = [];

if ($user) {
    try {
        $tStmt = $pdo->prepare("
            SELECT t.id, t.team_name, t.team_code, t.team_logo, t.team_logo_public_id, t.captain_id, t.vice_captain_id
            FROM team_players tp
            JOIN teams t ON tp.team_id = t.id
            WHERE tp.player_id = ?
            ORDER BY tp.id DESC
        ");
        $tStmt->execute([$user_id]);
        $teamsRows = $tStmt->fetchAll(PDO::FETCH_ASSOC);

        if (!empty($teamsRows)) {
            $playerTeam = $teamsRows[0];
            $playerTeamIds = array_map(static fn($r) => (int) $r['id'], $teamsRows);
        } elseif (!empty($user['team_id'])) {
            $fbStmt = $pdo->prepare("
                SELECT id, team_name, team_code, team_logo, team_logo_public_id, captain_id, vice_captain_id
                FROM teams
                WHERE id = ?
            ");
            $fbStmt->execute([(int) $user['team_id']]);
            $fbTeam = $fbStmt->fetch(PDO::FETCH_ASSOC);
            if ($fbTeam) {
                $playerTeam = $fbTeam;
                $playerTeamIds = [(int) $fbTeam['id']];
            }
        }

        // Real match count
        $mStmt = $pdo->prepare("
            SELECT COUNT(DISTINCT ms.match_id)
            FROM match_squads ms
            JOIN matches m ON ms.match_id = m.id
            WHERE ms.player_id = ? AND ms.playing_11 = 1 AND m.status = 'completed'
        ");
        $mStmt->execute([$user_id]);
        $realMatches = (int) $mStmt->fetchColumn();

        // Batting & totals
        $aStmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(ms.runs_scored), 0) AS runs_scored,
                COALESCE(SUM(ms.balls_faced), 0) AS balls_faced,
                COALESCE(SUM(ms.fours), 0) AS fours,
                COALESCE(SUM(ms.sixes), 0) AS sixes,
                COALESCE(SUM(ms.runs_conceded), 0) AS runs_conceded,
                COALESCE(SUM(ms.wickets_taken), 0) AS wickets_taken,
                MAX(ms.runs_scored) AS highest_score,
                COUNT(CASE WHEN ms.runs_scored >= 100 THEN 1 END) AS centuries,
                COUNT(CASE WHEN ms.runs_scored >= 50 AND ms.runs_scored < 100 THEN 1 END) AS half_centuries
            FROM match_statistics ms
            JOIN matches m ON ms.match_id = m.id
            WHERE ms.player_id = ? AND m.status = 'completed'
        ");
        $aStmt->execute([$user_id]);
        $aggStats = $aStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $innBatStmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM match_statistics ms
            JOIN matches m ON ms.match_id = m.id
            WHERE ms.player_id = ? AND ms.balls_faced > 0 AND m.status = 'completed'
        ");
        $innBatStmt->execute([$user_id]);
        $inningsBatted = (int) $innBatStmt->fetchColumn();

        // Bowling performances
        $bStmt = $pdo->prepare("
            SELECT ms.runs_conceded, ms.wickets_taken, ms.overs_bowled
            FROM match_statistics ms
            JOIN matches m ON ms.match_id = m.id
            WHERE ms.player_id = ? AND m.status = 'completed' AND (ms.overs_bowled != '0.0' OR ms.wickets_taken > 0)
        ");
        $bStmt->execute([$user_id]);
        $bowlPerfs = $bStmt->fetchAll(PDO::FETCH_ASSOC);

        $inningsBowled = count($bowlPerfs);
        $totalBallsBowled = 0;
        $bestWkts = 0;
        $bestRuns = null;

        foreach ($bowlPerfs as $perf) {
            $ovParts = explode('.', (string) $perf['overs_bowled']);
            $ov = isset($ovParts[0]) ? (int) $ovParts[0] : 0;
            $bl = isset($ovParts[1]) ? (int) $ovParts[1] : 0;
            $totalBallsBowled += ($ov * 6 + $bl);

            $w = (int) $perf['wickets_taken'];
            $r = (int) $perf['runs_conceded'];
            if ($w > $bestWkts || ($w === $bestWkts && ($bestRuns === null || $r < $bestRuns))) {
                $bestWkts = $w;
                $bestRuns = $r;
            }
        }

        $oversDecimal = $totalBallsBowled / 6;
        $oversDisplay = floor($totalBallsBowled / 6) . '.' . ($totalBallsBowled % 6);
        $bestBowlDisplay = $inningsBowled > 0 ? ($bestWkts . '/' . ($bestRuns ?? 0)) : '-';

        $psStmt = $pdo->prepare("SELECT * FROM player_stats WHERE player_id = ?");
        $psStmt->execute([$user_id]);
        $storedStats = $psStmt->fetch(PDO::FETCH_ASSOC) ?: [];

        $runsScored = (int) ($aggStats['runs_scored'] ?? 0);
        $ballsFaced = (int) ($aggStats['balls_faced'] ?? 0);
        $wicketsTaken = (int) ($aggStats['wickets_taken'] ?? 0);
        $runsConceded = (int) ($aggStats['runs_conceded'] ?? 0);

        $careerStats = array_merge($careerStats, $storedStats);
        $careerStats['matches_played'] = $realMatches;
        $careerStats['innings_batted'] = $inningsBatted;
        $careerStats['runs_scored'] = $runsScored;
        $careerStats['balls_faced'] = $ballsFaced;
        $careerStats['highest_score'] = max((int) ($aggStats['highest_score'] ?? 0), (int) ($storedStats['highest_score'] ?? 0));
        $careerStats['batting_average'] = $inningsBatted > 0 ? ($runsScored / $inningsBatted) : 0;
        $careerStats['strike_rate'] = $ballsFaced > 0 ? (($runsScored / $ballsFaced) * 100) : 0;
        $careerStats['fours'] = (int) ($aggStats['fours'] ?? 0);
        $careerStats['sixes'] = (int) ($aggStats['sixes'] ?? 0);
        $careerStats['centuries'] = (int) ($aggStats['centuries'] ?? 0);
        $careerStats['half_centuries'] = (int) ($aggStats['half_centuries'] ?? 0);
        $careerStats['innings_bowled'] = $inningsBowled;
        $careerStats['wickets_taken'] = $wicketsTaken;
        $careerStats['runs_conceded'] = $runsConceded;
        $careerStats['overs_bowled'] = $oversDisplay;
        $careerStats['best_bowling'] = $bestBowlDisplay;
        $careerStats['economy_rate'] = $oversDecimal > 0 ? ($runsConceded / $oversDecimal) : 0;
        $careerStats['bowling_average'] = $wicketsTaken > 0 ? ($runsConceded / $wicketsTaken) : 0;

        // Recent 5 completed matches
        $rStmt = $pdo->prepare("
            SELECT
                m.id AS match_id,
                m.match_date,
                m.match_type,
                m.winner_id,
                m.team1_id,
                m.team2_id,
                t1.team_name AS team1_name,
                t2.team_name AS team2_name,
                tr.tournament_name,
                COALESCE(ms.team_id, sq.team_id) AS player_team_id,
                COALESCE(SUM(ms.runs_scored), 0) AS runs_scored,
                COALESCE(SUM(ms.balls_faced), 0) AS balls_faced,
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
            GROUP BY m.id, m.match_date, m.match_type, m.winner_id, m.team1_id, m.team2_id,
                     t1.team_name, t2.team_name, tr.tournament_name, ms.team_id, sq.team_id
            ORDER BY m.match_date DESC, m.id DESC
            LIMIT 5
        ");
        $rStmt->execute([$user_id, $user_id, $user_id, $user_id]);
        $recentMatches = $rStmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Player Profile Career Stats Error: " . $e->getMessage());
    }
}

$age = null;
if (!empty($user['dob'])) {
    try {
        $birthDate = new DateTime($user['dob']);
        $today = new DateTime();
        $age = $today->diff($birthDate)->y;
    } catch (Exception $e) {
        $age = null;
    }
}

$displayName = trim((string) ($user['full_name'] ?? '')) !== ''
    ? $user['full_name']
    : ($user['name'] ?? 'Player');
$avatarUrl = resolveCpAvatarUrl(
    $user['profile_image'] ?? null,
    $user['profile_image_url'] ?? null,
    '../assets/images/default-player.png',
    $cloudName
);
$teamLogoUrl = $playerTeam
    ? resolveCpTeamLogoUrl($playerTeam['team_logo'] ?? null, $playerTeam['team_logo_public_id'] ?? null, $cloudName)
    : '';

$playingRole = trim((string) ($user['playing_role'] ?? ''));
$roleLabel = $playingRole !== '' ? $playingRole : 'Player';
$isPrimaryBowler = strcasecmp($playingRole, 'Bowler') === 0;
$playerStatus = !empty($user['status']) ? ucfirst((string) $user['status']) : 'Active Player';
$jerseyNumber = !empty($user['jersey_number']) ? ('#' . (int) $user['jersey_number']) : '';

$leadershipTag = '';
if ($playerTeam) {
    if ((int) ($playerTeam['captain_id'] ?? 0) === $user_id) {
        $leadershipTag = 'Captain (C)';
    } elseif ((int) ($playerTeam['vice_captain_id'] ?? 0) === $user_id) {
        $leadershipTag = 'Vice-Captain (VC)';
    }
}

// Role-aware career KPI tiles
$kpiTiles = $isPrimaryBowler
    ? [
        ['label' => 'Matches', 'value' => number_format((int) $careerStats['matches_played'])],
        ['label' => 'Wickets', 'value' => number_format((int) $careerStats['wickets_taken'])],
        ['label' => 'Best Bowling', 'value' => (string) $careerStats['best_bowling']],
        ['label' => 'Economy', 'value' => number_format((float) $careerStats['economy_rate'], 2)],
        ['label' => 'Total Runs', 'value' => number_format((int) $careerStats['runs_scored'])],
        ['label' => 'Strike Rate', 'value' => number_format((float) $careerStats['strike_rate'], 1)],
    ]
    : [
        ['label' => 'Matches', 'value' => number_format((int) $careerStats['matches_played'])],
        ['label' => 'Total Runs', 'value' => number_format((int) $careerStats['runs_scored'])],
        ['label' => 'Wickets', 'value' => number_format((int) $careerStats['wickets_taken'])],
        ['label' => 'Batting Avg', 'value' => number_format((float) $careerStats['batting_average'], 2)],
        ['label' => 'Strike Rate', 'value' => number_format((float) $careerStats['strike_rate'], 1)],
        ['label' => 'Highest Score', 'value' => number_format((int) $careerStats['highest_score'])],
    ];

// Scoring breakdown calculations
$totalRuns = (int) $careerStats['runs_scored'];
$runs4s = ((int) $careerStats['fours']) * 4;
$runs6s = ((int) $careerStats['sixes']) * 6;
$runsRunning = max(0, $totalRuns - ($runs4s + $runs6s));
$pct4s = $totalRuns > 0 ? round(($runs4s / $totalRuns) * 100, 1) : 0;
$pct6s = $totalRuns > 0 ? round(($runs6s / $totalRuns) * 100, 1) : 0;
$pctRun = $totalRuns > 0 ? max(0, round(100 - $pct4s - $pct6s, 1)) : 0;

$memberSince = !empty($user['created_at']) ? date('d M Y', strtotime($user['created_at'])) : 'Not available';
$lastLogin = !empty($user['last_login']) ? date('d M Y, h:i A', strtotime($user['last_login'])) : 'Not available';
$startInEditMode = !empty($errors);

$page_title = "Player Profile | " . $displayName;
require_once '../includes/header.php';
echo renderProfileDesignSystemHead();
echo renderProfileDesignSystemCss();
?>

<div class="cp-shell">
    <div class="cp-container">
        <!-- Top Management Ribbon -->
        <div class="cp-topbar">
            <div class="cp-topbar-brand">
                <span class="cp-topbar-kicker">Cricket Management</span>
                <span class="cp-topbar-divider"></span>
                <span class="cp-topbar-crumb">Player Portfolio</span>
            </div>
            <div class="cp-topbar-nav">
                <a href="player_dashboard.php" class="cp-top-link">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <a href="../view/view_player_profile.php?player_id=<?= $user_id ?>" class="cp-top-link">
                    <i class="fas fa-chart-bar"></i> Public Stats
                </a>
                <a href="change_password.php" class="cp-top-link">
                    <i class="fas fa-key"></i> Password
                </a>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success border-0 shadow-sm rounded-3 mb-3 cp-auto-alert" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-3" role="alert">
                <strong class="d-block mb-1"><i class="fas fa-exclamation-triangle me-2"></i>Please review the form:</strong>
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Compact Stadium Navy-to-Green Cricket Player Hero -->
        <section class="cp-hero cp-hero--player" aria-label="Player Portfolio Header">
            <div class="cp-hero-bg" aria-hidden="true">
                <svg class="cp-hero-pitch-svg" viewBox="0 0 360 220" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <ellipse cx="265" cy="195" rx="135" ry="70" stroke="#FFFFFF" stroke-width="1.5" />
                    <ellipse cx="265" cy="195" rx="85" ry="42" stroke="#D4A843" stroke-width="1.5" stroke-dasharray="5 5" />
                    <rect x="235" y="132" width="60" height="82" stroke="#FFFFFF" stroke-width="1.4" />
                    <line x1="220" y1="154" x2="310" y2="154" stroke="#D4A843" stroke-width="1.4" />
                </svg>
            </div>

            <div class="cp-hero-inner">
                <div class="cp-hero-left">
                    <div class="cp-avatar-frame">
                        <img id="heroAvatarImg"
                            src="<?= htmlspecialchars($avatarUrl) ?>"
                            onerror="this.src='../assets/images/default-player.png'"
                            alt="<?= htmlspecialchars($displayName) ?>"
                            class="cp-avatar-img">
                        <button type="button" class="cp-avatar-edit-dot" id="heroPhotoTriggerBtn" title="Change profile photo" aria-label="Change profile photo">
                            <i class="fas fa-camera"></i>
                        </button>
                    </div>

                    <div class="cp-hero-identity">
                        <h1 class="cp-hero-name"><?= htmlspecialchars($displayName) ?></h1>
                        <p class="cp-hero-sub">
                            <span><?= htmlspecialchars($roleLabel) ?></span>
                            <?php if ($playerTeam): ?>
                                <span>&bull; <?= htmlspecialchars($playerTeam['team_name']) ?></span>
                            <?php endif; ?>
                            <?php if ($jerseyNumber !== ''): ?>
                                <span>&bull; Jersey <?= htmlspecialchars($jerseyNumber) ?></span>
                            <?php endif; ?>
                        </p>
                        <div class="cp-badge-row">
                            <span class="cp-status-pill cp-pill-green">
                                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($playerStatus) ?>
                            </span>
                            <span class="cp-status-pill cp-pill-outline">
                                <i class="fas fa-baseball-ball"></i> <?= htmlspecialchars($roleLabel) ?>
                            </span>
                            <?php if ($leadershipTag !== ''): ?>
                                <span class="cp-status-pill cp-pill-gold">
                                    <i class="fas fa-crown"></i> <?= htmlspecialchars($leadershipTag) ?>
                                </span>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>

                <div class="cp-hero-actions">
                    <button type="button" class="cp-btn-edit-primary" id="toggleEditModeBtn">
                        <i class="fas fa-pen"></i> <span id="toggleEditLabel"><?= $startInEditMode ? 'View Portfolio' : 'Edit Profile' ?></span>
                    </button>
                </div>
            </div>
        </section>

        <!-- Staged Photo Notification -->
        <div class="cp-photo-staged" id="photoStagedNotice">
            <span><i class="fas fa-image me-2"></i>New cropped profile photo attached. Save your changes to update.</span>
            <button type="button" class="cp-btn-save py-1 px-3" id="quickSavePhotoBtn">
                <i class="fas fa-save"></i> Save Photo
            </button>
        </div>

        <!-- VIEW MODE -->
        <div id="playerViewSection" class="<?= $startInEditMode ? 'cp-mode-hidden' : '' ?>">
            <!-- Horizontal Career Statistics Strip (Real Data) -->
            <section class="cp-stats-strip" aria-label="Player Career Statistics">
                <?php foreach ($kpiTiles as $tile): ?>
                    <div class="cp-stat-tile">
                        <div class="cp-stat-val"><?= htmlspecialchars($tile['value']) ?></div>
                        <div class="cp-stat-lbl"><?= htmlspecialchars($tile['label']) ?></div>
                    </div>
                <?php endforeach; ?>
            </section>

            <?php if (empty($user['playing_role']) || empty($user['batting_hand'])): ?>
                <div class="d-flex align-items-center justify-content-between gap-3 p-3 mb-4 rounded-3 border bg-white shadow-sm flex-wrap"
                    style="border-left: 4px solid #D4A843 !important;">
                    <div class="small fw-semibold text-dark">
                        <i class="fas fa-info-circle text-warning me-2"></i>
                        Your playing role or batting style is not set yet. Update your cricket profile so captains and scorers have complete details.
                    </div>
                    <button type="button" class="cp-btn-save py-1 px-3" id="completeProfileBtn">Complete Profile</button>
                </div>
            <?php endif; ?>

            <!-- Two-Column Cricket Information & Personal Details -->
            <div class="cp-grid-player">
                <!-- Left Card: Cricket Information -->
                <section class="cp-card" aria-labelledby="cricketInfoHeading">
                    <div class="cp-card-head">
                        <h2 class="cp-card-title" id="cricketInfoHeading">
                            <i class="fas fa-baseball-bat-ball"></i> Cricket Information
                        </h2>
                        <?php if ($playerTeam): ?>
                            <span class="cp-card-sub d-inline-flex align-items-center gap-2">
                                <img src="<?= htmlspecialchars($teamLogoUrl) ?>"
                                    onerror="this.src='../assets/images/default-team.png'"
                                    alt="" width="20" height="20" class="rounded-1 object-fit-contain bg-white border">
                                <?= htmlspecialchars($playerTeam['team_code'] ?: $playerTeam['team_name']) ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="cp-card-body">
                        <div class="cp-info-grid-2">
                            <div class="cp-field-box">
                                <span class="cp-field-label">Playing Role</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['playing_role'] ?? '', 'Not provided')) ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Batting Style</span>
                                <div class="cp-field-value">
                                    <?= !empty($user['batting_hand']) ? htmlspecialchars($user['batting_hand']) . '-handed' : 'Not provided' ?>
                                </div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Batting Position</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['batting_order'] ?? '', 'Not provided')) ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Bowling Style</span>
                                <div class="cp-field-value">
                                    <?php if (!empty($user['bowling_type'])): ?>
                                        <?= htmlspecialchars($user['bowling_type']) ?>
                                        <?= !empty($user['bowling_arm']) ? ' (' . htmlspecialchars($user['bowling_arm']) . '-arm)' : '' ?>
                                    <?php else: ?>
                                        Not provided
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Team / Club</span>
                                <div class="cp-field-value"><?= $playerTeam ? htmlspecialchars($playerTeam['team_name']) : 'Unassigned' ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Man of the Match</span>
                                <div class="cp-field-value"><?= (int) $careerStats['man_of_match'] ?> Awards</div>
                            </div>
                            <?php if ($jerseyNumber !== ''): ?>
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Jersey Number</span>
                                    <div class="cp-field-value"><?= htmlspecialchars($jerseyNumber) ?></div>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- Right Card: Personal Details -->
                <section class="cp-card" aria-labelledby="playerPersonalHeading">
                    <div class="cp-card-head">
                        <h2 class="cp-card-title" id="playerPersonalHeading">
                            <i class="fas fa-user"></i> Personal Details
                        </h2>
                        <span class="cp-card-sub">Member since <?= htmlspecialchars($memberSince) ?></span>
                    </div>
                    <div class="cp-card-body">
                        <div class="cp-info-grid-2">
                            <div class="cp-field-box">
                                <span class="cp-field-label">Full Name</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['full_name'] ?: ($user['name'] ?? ''), 'Not provided')) ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Email Address</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['email'] ?? '', 'Not available')) ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Phone Number</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['phone'] ?? '', 'Not provided')) ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Age / Date of Birth</span>
                                <div class="cp-field-value">
                                    <?php if (!empty($user['dob'])): ?>
                                        <?= $age !== null ? (int) $age . ' yrs (' . htmlspecialchars(date('d M Y', strtotime($user['dob']))) . ')' : htmlspecialchars(date('d M Y', strtotime($user['dob']))) ?>
                                    <?php else: ?>
                                        Not provided
                                    <?php endif; ?>
                                </div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Location (City)</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['city'] ?? '', 'Not provided')) ?></div>
                            </div>
                            <div class="cp-field-box">
                                <span class="cp-field-label">Address</span>
                                <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['address'] ?? '', 'Not provided')) ?></div>
                            </div>
                            <div class="cp-field-box cp-field-box--full">
                                <span class="cp-field-label">Professional Biography</span>
                                <div class="cp-field-value" style="font-weight: 500;">
                                    <?php if (trim((string) ($user['bio'] ?? '')) !== ''): ?>
                                        <?= nl2br(htmlspecialchars($user['bio'])) ?>
                                    <?php else: ?>
                                        <span class="text-secondary">Not provided</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </section>
            </div>

            <!-- Career Overview & Recent Match Performance (Data-Driven) -->
            <div class="cp-grid-player mb-0">
                <section class="cp-card" aria-labelledby="careerOverviewHeading">
                    <div class="cp-card-head">
                        <h2 class="cp-card-title" id="careerOverviewHeading">
                            <i class="fas fa-chart-pie"></i> Career Overview &amp; Fielding
                        </h2>
                        <a href="../view/view_player_profile.php?player_id=<?= $user_id ?>" class="text-decoration-none fw-bold small" style="color: var(--cp-green);">
                            Full Portfolio &rarr;
                        </a>
                    </div>
                    <div class="cp-card-body">
                        <div class="cp-table-scroll mb-3">
                            <table class="cp-table" style="min-width: 440px;">
                                <thead>
                                    <tr>
                                        <th>Discipline</th>
                                        <th>Inn</th>
                                        <th>Runs / Wkts</th>
                                        <th>Avg / Econ</th>
                                        <th>Best / HS</th>
                                        <th>4s / 6s</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <tr>
                                        <td class="text-secondary">Batting</td>
                                        <td><?= (int) $careerStats['innings_batted'] ?></td>
                                        <td><?= (int) $careerStats['runs_scored'] ?></td>
                                        <td><?= number_format((float) $careerStats['batting_average'], 2) ?></td>
                                        <td><?= (int) $careerStats['highest_score'] ?></td>
                                        <td><?= (int) $careerStats['fours'] ?> / <?= (int) $careerStats['sixes'] ?></td>
                                    </tr>
                                    <tr>
                                        <td class="text-secondary">Bowling</td>
                                        <td><?= (int) $careerStats['innings_bowled'] ?></td>
                                        <td><?= (int) $careerStats['wickets_taken'] ?> wkts</td>
                                        <td><?= number_format((float) $careerStats['economy_rate'], 2) ?></td>
                                        <td><?= htmlspecialchars((string) $careerStats['best_bowling']) ?></td>
                                        <td><?= htmlspecialchars((string) $careerStats['overs_bowled']) ?> ov</td>
                                    </tr>
                                </tbody>
                            </table>
                        </div>

                        <div class="p-3 rounded-3 border bg-light mb-3">
                            <div class="d-flex justify-content-between small fw-bold text-dark">
                                <span>Scoring Distribution</span>
                                <span><?= $totalRuns > 0 ? ($pct4s + $pct6s) . '% Boundary Share' : 'No completed runs yet' ?></span>
                            </div>
                            <?php if ($totalRuns > 0): ?>
                                <div class="cp-breakdown-bar">
                                    <div style="width: <?= $pct4s ?>%; background: #0B1628;"></div>
                                    <div style="width: <?= $pct6s ?>%; background: #087F5B;"></div>
                                    <div style="width: <?= $pctRun ?>%; background: #D4A843;"></div>
                                </div>
                                <div class="d-flex flex-wrap gap-3 small text-secondary fw-semibold">
                                    <span>4s: <?= $runs4s ?> (<?= $pct4s ?>%)</span>
                                    <span>6s: <?= $runs6s ?> (<?= $pct6s ?>%)</span>
                                    <span>Running: <?= $runsRunning ?> (<?= $pctRun ?>%)</span>
                                </div>
                            <?php endif; ?>
                        </div>

                        <div class="d-flex justify-content-between text-center gap-2">
                            <div class="cp-field-box flex-fill">
                                <span class="cp-field-label">Catches</span>
                                <div class="cp-field-value"><?= (int) $careerStats['catches'] ?></div>
                            </div>
                            <div class="cp-field-box flex-fill">
                                <span class="cp-field-label">Run Outs</span>
                                <div class="cp-field-value"><?= (int) $careerStats['run_outs'] ?></div>
                            </div>
                            <div class="cp-field-box flex-fill">
                                <span class="cp-field-label">Stumpings</span>
                                <div class="cp-field-value"><?= (int) $careerStats['stumpings'] ?></div>
                            </div>
                        </div>
                    </div>
                </section>

                <section class="cp-card" aria-labelledby="recentMatchesHeading">
                    <div class="cp-card-head">
                        <h2 class="cp-card-title" id="recentMatchesHeading">
                            <i class="fas fa-history"></i> Recent Match Performance
                        </h2>
                        <span class="cp-card-sub">Completed Fixtures</span>
                    </div>
                    <div class="cp-card-body">
                        <?php if (empty($recentMatches)): ?>
                            <div class="text-center py-4 text-secondary small">
                                No completed match performances recorded yet.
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
                                $resClass = ($winId > 0 && $pTid > 0) ? ($winId === $pTid ? 'cp-res-w' : 'cp-res-l') : 'cp-res-n';
                                $resLetter = ($winId > 0 && $pTid > 0) ? ($winId === $pTid ? 'W' : 'L') : '-';

                                $rmRuns = (int) ($rm['runs_scored'] ?? 0);
                                $rmBalls = (int) ($rm['balls_faced'] ?? 0);
                                $rmWkts = (int) ($rm['wickets_taken'] ?? 0);
                                $rmConc = (int) ($rm['runs_conceded'] ?? 0);
                                $rmOvers = trim((string) ($rm['overs_bowled'] ?? '0.0'));
                                $didBat = $rmBalls > 0 || $rmRuns > 0;
                                $didBowl = ($rmOvers !== '' && $rmOvers !== '0.0' && $rmOvers !== '0') || $rmWkts > 0;
                                ?>
                                <a href="../view_match_summary.php?id=<?= (int) $rm['match_id'] ?>" class="cp-match-item">
                                    <div class="d-flex align-items-center gap-3 min-w-0">
                                        <span class="cp-res-chip <?= $resClass ?>"><?= $resLetter ?></span>
                                        <div class="min-w-0">
                                            <div class="fw-bold text-dark text-truncate cp-match-opp" style="font-size: 0.88rem;">
                                                vs <?= htmlspecialchars($oppName) ?>
                                            </div>
                                            <div class="text-secondary" style="font-size: 0.74rem;">
                                                <?= !empty($rm['match_date']) ? date('d M Y', strtotime($rm['match_date'])) : 'TBD' ?>
                                                <?php if (!empty($rm['tournament_name'])): ?>
                                                    &bull; <?= htmlspecialchars($rm['tournament_name']) ?>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                        <?php if ($didBat): ?>
                                            <span class="badge bg-primary-subtle text-primary rounded-pill px-2 py-1">
                                                <?= $rmRuns ?> (<?= $rmBalls ?>)
                                            </span>
                                        <?php endif; ?>
                                        <?php if ($didBowl): ?>
                                            <span class="badge bg-success-subtle text-success rounded-pill px-2 py-1">
                                                <?= $rmWkts ?>/<?= $rmConc ?> (<?= htmlspecialchars($rmOvers) ?>)
                                            </span>
                                        <?php endif; ?>
                                        <?php if (!$didBat && !$didBowl): ?>
                                            <span class="badge bg-light text-secondary border rounded-pill px-2 py-1">XI</span>
                                        <?php endif; ?>
                                    </div>
                                </a>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </section>
            </div>
        </div>

        <!-- EDIT MODE: Grouped Cricket & Personal Form -->
        <section id="playerEditSection" class="cp-card <?= $startInEditMode ? '' : 'cp-mode-hidden' ?>" aria-labelledby="editPlayerFormHeading">
            <div class="cp-card-head">
                <h2 class="cp-card-title" id="editPlayerFormHeading">
                    <i class="fas fa-sliders-h"></i> Edit Player Profile
                </h2>
                <button type="button" class="cp-btn-cancel py-1 px-3" id="cancelTopBtn">Cancel</button>
            </div>
            <div class="cp-card-body">
                <form method="POST" enctype="multipart/form-data" id="profileForm" action="" novalidate>
                    <input type="file" class="d-none" id="profile_image" name="profile_image" accept="image/*">

                    <!-- Group 1: Photo -->
                    <div class="mb-4">
                        <h3 class="cp-edit-section-head">1. Player Photograph</h3>
                        <div class="d-flex align-items-center justify-content-between gap-3 p-3 rounded-3 border bg-light flex-wrap">
                            <div class="d-flex align-items-center gap-3">
                                <img id="currentImage"
                                    src="<?= htmlspecialchars($avatarUrl) ?>"
                                    onerror="this.src='../assets/images/default-player.png'"
                                    alt="Preview"
                                    class="rounded-circle border border-2"
                                    style="width: 64px; height: 64px; object-fit: cover; object-position: top; cursor: pointer;">
                                <div>
                                    <div class="fw-bold text-dark small">Athlete Portrait</div>
                                    <div class="text-secondary" style="font-size: 0.78rem;">Square crop (JPG, PNG, GIF, or WEBP)</div>
                                </div>
                            </div>
                            <button type="button" class="cp-btn-cancel py-2 px-3" id="formPhotoTriggerBtn">
                                <i class="fas fa-upload me-1"></i> Upload Photo
                            </button>
                        </div>
                    </div>

                    <!-- Group 2: Cricket Details -->
                    <div class="mb-4">
                        <h3 class="cp-edit-section-head">2. Cricket Role &amp; Playing Style</h3>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="playing_role" class="cp-form-label">Playing Role *</label>
                                <select class="cp-form-control" id="playing_role" name="playing_role">
                                    <option value="">Select Role</option>
                                    <option value="Batsman" <?= ($user['playing_role'] ?? '') === 'Batsman' ? 'selected' : '' ?>>Batsman</option>
                                    <option value="Bowler" <?= ($user['playing_role'] ?? '') === 'Bowler' ? 'selected' : '' ?>>Bowler</option>
                                    <option value="All-rounder" <?= ($user['playing_role'] ?? '') === 'All-rounder' ? 'selected' : '' ?>>All-rounder</option>
                                    <option value="Wicket-keeper" <?= ($user['playing_role'] ?? '') === 'Wicket-keeper' ? 'selected' : '' ?>>Wicket-keeper</option>
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label for="batting_hand" class="cp-form-label">Batting Style *</label>
                                <select class="cp-form-control" id="batting_hand" name="batting_hand">
                                    <option value="">Select Hand</option>
                                    <option value="Right" <?= ($user['batting_hand'] ?? '') === 'Right' ? 'selected' : '' ?>>Right-handed</option>
                                    <option value="Left" <?= ($user['batting_hand'] ?? '') === 'Left' ? 'selected' : '' ?>>Left-handed</option>
                                </select>
                            </div>

                            <div class="col-md-6" id="battingFields" style="display: none;">
                                <label for="batting_order" class="cp-form-label">Batting Position</label>
                                <select class="cp-form-control" id="batting_order" name="batting_order">
                                    <option value="">Select Order</option>
                                    <option value="Opener" <?= ($user['batting_order'] ?? '') === 'Opener' ? 'selected' : '' ?>>Opener</option>
                                    <option value="Middle Order" <?= ($user['batting_order'] ?? '') === 'Middle Order' ? 'selected' : '' ?>>Middle Order</option>
                                    <option value="Finisher" <?= ($user['batting_order'] ?? '') === 'Finisher' ? 'selected' : '' ?>>Finisher</option>
                                </select>
                            </div>

                            <div class="col-12" id="bowlingFields" style="display: none;">
                                <div class="row g-3">
                                    <div class="col-md-6">
                                        <label for="bowling_type" class="cp-form-label">Bowling Style</label>
                                        <select class="cp-form-control" id="bowling_type" name="bowling_type">
                                            <option value="">Select Type</option>
                                            <option value="Fast" <?= ($user['bowling_type'] ?? '') === 'Fast' ? 'selected' : '' ?>>Fast</option>
                                            <option value="Medium" <?= ($user['bowling_type'] ?? '') === 'Medium' ? 'selected' : '' ?>>Medium</option>
                                            <option value="Spin" <?= ($user['bowling_type'] ?? '') === 'Spin' ? 'selected' : '' ?>>Spin</option>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="bowling_arm" class="cp-form-label">Bowling Arm</label>
                                        <select class="cp-form-control" id="bowling_arm" name="bowling_arm">
                                            <option value="">Select Arm</option>
                                            <option value="Right" <?= ($user['bowling_arm'] ?? '') === 'Right' ? 'selected' : '' ?>>Right-arm</option>
                                            <option value="Left" <?= ($user['bowling_arm'] ?? '') === 'Left' ? 'selected' : '' ?>>Left-arm</option>
                                        </select>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Group 3: Personal Information -->
                    <div class="mb-4">
                        <h3 class="cp-edit-section-head">3. Personal &amp; Contact Information</h3>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="full_name" class="cp-form-label">Full Name</label>
                                <input type="text" class="cp-form-control" id="full_name" name="full_name"
                                    value="<?= htmlspecialchars(trim((string) ($user['full_name'] ?? '')) !== '' ? $user['full_name'] : ($user['name'] ?? '')) ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="cp-form-label">Email Address *</label>
                                <input type="email" class="cp-form-control" id="email" name="email"
                                    value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="cp-form-label">Phone Number</label>
                                <input type="tel" class="cp-form-control" id="phone" name="phone"
                                    value="<?= htmlspecialchars($user['phone'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="dob" class="cp-form-label">Date of Birth</label>
                                <input type="date" class="cp-form-control" id="dob" name="dob"
                                    value="<?= htmlspecialchars($user['dob'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="city" class="cp-form-label">City</label>
                                <input type="text" class="cp-form-control" id="city" name="city"
                                    value="<?= htmlspecialchars($user['city'] ?? '') ?>">
                            </div>
                            <div class="col-md-6">
                                <label for="address" class="cp-form-label">Address</label>
                                <input type="text" class="cp-form-control" id="address" name="address"
                                    value="<?= htmlspecialchars($user['address'] ?? '') ?>">
                            </div>
                            <div class="col-12">
                                <label for="bio" class="cp-form-label">Professional Biography</label>
                                <textarea class="cp-form-control" id="bio" name="bio" rows="3"
                                    placeholder="Describe your cricket journey and playing strengths..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-end gap-2 pt-3 border-top flex-wrap">
                        <button type="button" class="cp-btn-cancel" id="cancelEditBtn">Cancel</button>
                        <button type="submit" class="cp-btn-save" id="saveProfileBtn">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>

<?= renderCpCropModalHtml('Crop Player Photo') ?>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(function () {
            document.querySelectorAll('.cp-auto-alert').forEach(function (el) {
                el.style.transition = 'opacity 0.4s ease';
                el.style.opacity = '0';
                setTimeout(function () { el.remove(); }, 400);
            });
        }, 5000);

        const viewSection = document.getElementById('playerViewSection');
        const editSection = document.getElementById('playerEditSection');
        const toggleBtn = document.getElementById('toggleEditModeBtn');
        const toggleLabel = document.getElementById('toggleEditLabel');
        let isEditMode = <?= $startInEditMode ? 'true' : 'false' ?>;

        function setEditMode(enableEdit) {
            isEditMode = !!enableEdit;
            if (viewSection) viewSection.classList.toggle('cp-mode-hidden', isEditMode);
            if (editSection) editSection.classList.toggle('cp-mode-hidden', !isEditMode);
            if (toggleLabel) toggleLabel.textContent = isEditMode ? 'View Portfolio' : 'Edit Profile';
            if (isEditMode && editSection) {
                editSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                setEditMode(!isEditMode);
            });
        }
        const completeBtn = document.getElementById('completeProfileBtn');
        if (completeBtn) completeBtn.addEventListener('click', function () { setEditMode(true); });
        const cancelEditBtn = document.getElementById('cancelEditBtn');
        if (cancelEditBtn) cancelEditBtn.addEventListener('click', function () { setEditMode(false); });
        const cancelTopBtn = document.getElementById('cancelTopBtn');
        if (cancelTopBtn) cancelTopBtn.addEventListener('click', function () { setEditMode(false); });

        // Dynamic role-dependent cricket fields
        const roleSelect = document.getElementById('playing_role');
        function syncRoleDependentFields() {
            if (!roleSelect) return;
            const role = roleSelect.value;
            const battingFields = document.getElementById('battingFields');
            const bowlingFields = document.getElementById('bowlingFields');
            if (battingFields) {
                battingFields.style.display = (role === 'Batsman' || role === 'All-rounder' || role === 'Wicket-keeper') ? 'block' : 'none';
            }
            if (bowlingFields) {
                bowlingFields.style.display = (role === 'Bowler' || role === 'All-rounder') ? 'block' : 'none';
            }
        }
        if (roleSelect) {
            roleSelect.addEventListener('change', syncRoleDependentFields);
            syncRoleDependentFields();
        }

        // Image Cropper integration
        const imageInput = document.getElementById('profile_image');
        const currentImage = document.getElementById('currentImage');
        const heroAvatarImg = document.getElementById('heroAvatarImg');
        const imageToCrop = document.getElementById('imageToCrop');
        const cropBtn = document.getElementById('cropBtn');
        const cropModalEl = document.getElementById('cropModal');
        const photoStagedNotice = document.getElementById('photoStagedNotice');
        const quickSavePhotoBtn = document.getElementById('quickSavePhotoBtn');
        let cropper = null;
        let cropModal = null;

        if (cropModalEl && window.bootstrap && window.bootstrap.Modal) {
            cropModal = new bootstrap.Modal(cropModalEl);
        }

        function openPhotoPicker() {
            if (imageInput) imageInput.click();
        }

        ['heroPhotoTriggerBtn', 'formPhotoTriggerBtn', 'currentImage'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.addEventListener('click', openPhotoPicker);
        });

        if (imageInput) {
            imageInput.addEventListener('change', function (e) {
                const files = e.target.files;
                if (files && files.length > 0) {
                    const file = files[0];
                    if (file.cropped) return;

                    const reader = new FileReader();
                    reader.onload = function (event) {
                        if (imageToCrop && cropModal) {
                            imageToCrop.src = event.target.result;
                            cropModal.show();
                            if (cropper) {
                                cropper.destroy();
                                cropper = null;
                            }
                        }
                    };
                    reader.readAsDataURL(file);
                    imageInput.value = '';
                }
            });
        }

        if (cropModalEl) {
            cropModalEl.addEventListener('shown.bs.modal', function () {
                if (imageToCrop && window.Cropper) {
                    cropper = new Cropper(imageToCrop, {
                        aspectRatio: 1,
                        viewMode: 1,
                        autoCropArea: 1
                    });
                }
            });

            cropModalEl.addEventListener('hidden.bs.modal', function () {
                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }
            });
        }

        if (cropBtn) {
            cropBtn.addEventListener('click', function () {
                if (!cropper) return;
                const canvas = cropper.getCroppedCanvas({ width: 500, height: 500 });
                canvas.toBlob(function (blob) {
                    const croppedFile = new File([blob], 'profile_cropped.png', { type: 'image/png' });
                    croppedFile.cropped = true;

                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(croppedFile);
                    if (imageInput) imageInput.files = dataTransfer.files;

                    const previewUrl = URL.createObjectURL(blob);
                    if (currentImage) currentImage.src = previewUrl;
                    if (heroAvatarImg) heroAvatarImg.src = previewUrl;
                    if (photoStagedNotice) photoStagedNotice.classList.add('is-visible');

                    if (cropModal) cropModal.hide();
                }, 'image/png');
            });
        }

        const profileForm = document.getElementById('profileForm');
        let isSubmitting = false;

        if (quickSavePhotoBtn && profileForm) {
            quickSavePhotoBtn.addEventListener('click', function () {
                if (typeof profileForm.requestSubmit === 'function') {
                    profileForm.requestSubmit();
                } else {
                    profileForm.submit();
                }
            });
        }

        if (profileForm) {
            profileForm.addEventListener('submit', function (e) {
                if (isSubmitting) {
                    e.preventDefault();
                    return;
                }

                const emailInput = document.getElementById('email');
                if (emailInput && (!emailInput.value.trim() || !emailInput.checkValidity())) {
                    e.preventDefault();
                    emailInput.classList.add('is-invalid');
                    setEditMode(true);
                    emailInput.focus();
                    return;
                } else if (emailInput) {
                    emailInput.classList.remove('is-invalid');
                }

                isSubmitting = true;
                const saveBtn = document.getElementById('saveProfileBtn');
                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving Changes...';
                }
            });
        }
    });
</script>

<?php require_once '../includes/footer.php'; ?>
