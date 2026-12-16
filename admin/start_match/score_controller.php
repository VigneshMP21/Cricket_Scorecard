<?php
require_once '../../includes/db.php';
if (session_status() === PHP_SESSION_NONE)
    session_start();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../../NavBarList/matches.php?error=3");
    exit();
}


$match_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if (!$match_id) {
    header("Location: ../../NavBarList/matches.php");
    exit();
}

try {
    // 1. Fetch Match Details
    $stmt = $pdo->prepare("
        SELECT m.*, 
               t1.team_name as team1_name, t1.team_logo as team1_logo,
               t2.team_name as team2_name, t2.team_logo as team2_logo,
               m.overs as total_overs
        FROM matches m
        JOIN teams t1 ON m.team1_id = t1.id
        JOIN teams t2 ON m.team2_id = t2.id
        LEFT JOIN tournaments tr ON m.tournament_id = tr.id
        WHERE m.id = ?
    ");
    $stmt->execute([$match_id]);
    $match = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$match)
        die("Match not found");

    // 2. Fetch Current Innings
    $stmt = $pdo->prepare("SELECT * FROM innings WHERE match_id = ? ORDER BY inning_number DESC LIMIT 1");
    $stmt->execute([$match_id]);
    $current_inning = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$current_inning)
        die("Innings not initialized");

    // 2b. Calculate Target & Remaining (for initial render)
    $target = 0;
    $required_runs = 0;
    $balls_remaining = 0;
    $total_match_overs = ($current_inning['inning_number'] >= 3) ? 1 : (int) ($match['total_overs'] ?? 20);

    if ($current_inning['inning_number'] == 2) {
        $stmt = $pdo->prepare("SELECT total_runs FROM innings WHERE match_id = ? AND inning_number = 1");
        $stmt->execute([$match_id]);
        $first_inn_runs = $stmt->fetchColumn();
        $target = ($first_inn_runs !== false) ? (int) $first_inn_runs + 1 : 0;
    } elseif ($current_inning['inning_number'] == 4) {
        $stmt = $pdo->prepare("SELECT total_runs FROM innings WHERE match_id = ? AND inning_number = 3");
        $stmt->execute([$match_id]);
        $third_inn_runs = $stmt->fetchColumn();
        $target = ($third_inn_runs !== false) ? (int) $third_inn_runs + 1 : 0;
    }

    if ($target > 0) {
        $required_runs = max(0, $target - $current_inning['total_runs']);
        $total_balls = $total_match_overs * 6;
        $ov = floatval($current_inning['overs_bowled']);
        $balls_bowled = (floor($ov) * 6) + (($ov * 10) % 10);
        $balls_remaining = max(0, $total_balls - $balls_bowled);
    }

    $batting_team_id = $current_inning['batting_team_id'];
    $bowling_team_id = $current_inning['bowling_team_id'];

    $batting_team_name = ($batting_team_id == $match['team1_id']) ? $match['team1_name'] : $match['team2_name'];
    $batting_team_logo = ($batting_team_id == $match['team1_id']) ? $match['team1_logo'] : $match['team2_logo'];

    $bowling_team_name = ($bowling_team_id == $match['team1_id']) ? $match['team1_name'] : $match['team2_name'];
    $bowling_team_logo = ($bowling_team_id == $match['team1_id']) ? $match['team1_logo'] : $match['team2_logo'];

    // 3. Fetch Squads for Selection
    // Batting Squad
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.playing_role,
               (SELECT COUNT(*) FROM ball_by_ball b 
                WHERE b.match_id = ? AND b.inning_number = ? AND b.wicket_player_id = u.id AND b.wicket_type IS NOT NULL) as is_out
        FROM match_squads ms
        JOIN users u ON ms.player_id = u.id
        WHERE ms.match_id = ? AND ms.team_id = ?
    ");
    $stmt->execute([$match_id, $current_inning['inning_number'], $match_id, $batting_team_id]);
    $batting_squad = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Bowling Squad
    $stmt = $pdo->prepare("
        SELECT u.id, u.name, u.playing_role
        FROM match_squads ms
        JOIN users u ON ms.player_id = u.id
        WHERE ms.match_id = ? AND ms.team_id = ?
    ");
    $stmt->execute([$match_id, $bowling_team_id]);
    $bowling_squad = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // 4. Get Current Players
    $striker = null;
    $non_striker = null;
    $bowler = null;

    if ($match['current_striker_id']) {
        $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ?");
        $stmt->execute([$match['current_striker_id']]);
        $striker = $stmt->fetchColumn();
    }
    if ($match['current_non_striker_id']) {
        $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ?");
        $stmt->execute([$match['current_non_striker_id']]);
        $non_striker = $stmt->fetchColumn();
    }
    if ($match['current_bowler_id']) {
        $stmt = $pdo->prepare("SELECT name FROM users WHERE id = ?");
        $stmt->execute([$match['current_bowler_id']]);
        $bowler = $stmt->fetchColumn();
    }

    // 5. Fetch Match Statistics for current players
    $striker_stats = ['runs_scored' => 0, 'balls_faced' => 0, 'fours' => 0, 'sixes' => 0, 'strike_rate' => 0];
    $non_striker_stats = ['runs_scored' => 0, 'balls_faced' => 0, 'fours' => 0, 'sixes' => 0, 'strike_rate' => 0];
    $bowler_stats = ['overs_bowled' => '0.0', 'runs_conceded' => 0, 'wickets_taken' => 0];

    if ($match['current_striker_id']) {
        $stmt = $pdo->prepare("SELECT * FROM match_statistics WHERE match_id = ? AND player_id = ? AND inning_number = ?");
        $stmt->execute([$match_id, $match['current_striker_id'], $current_inning['inning_number']]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res)
            $striker_stats = $res;
    }
    if ($match['current_non_striker_id']) {
        $stmt = $pdo->prepare("SELECT * FROM match_statistics WHERE match_id = ? AND player_id = ? AND inning_number = ?");
        $stmt->execute([$match_id, $match['current_non_striker_id'], $current_inning['inning_number']]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res)
            $non_striker_stats = $res;
    }
    if ($match['current_bowler_id']) {
        $stmt = $pdo->prepare("SELECT * FROM match_statistics WHERE match_id = ? AND player_id = ? AND inning_number = ?");
        $stmt->execute([$match_id, $match['current_bowler_id'], $current_inning['inning_number']]);
        $res = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($res)
            $bowler_stats = $res;
    }

} catch (PDOException $e) {
    die("Error: " . $e->getMessage());
}

$page_title = "Score Controller";
require_once '../../includes/header.php';
?>

<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@600;700;800&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">

<div class="sc-console-shell py-3 py-md-4">
    <div class="container-fluid px-2 px-sm-3 px-xl-4">
        <div class="row justify-content-center">
            <div class="col-12 col-xl-11 col-xxl-10">

                <!-- 1. Broadcast Match Strip Header -->
                <div class="sc-match-banner mb-3 mb-md-4">
                    <div class="sc-match-banner-inner">
                        <!-- Team 1 -->
                        <div class="sc-team-side sc-team-left">
                            <div class="sc-logo-ring">
                                <img src="<?= $batting_team_logo ? '/CPT_LEAGUE/uploads/teams/' . $batting_team_logo : '/CPT_LEAGUE/assets/images/default-team.png' ?>"
                                    alt="<?= htmlspecialchars($batting_team_name) ?>"
                                    class="sc-team-logo-img">
                            </div>
                            <div class="sc-team-meta">
                                <h4 class="fw-bold mb-1 sc-team-title"><?= htmlspecialchars($batting_team_name) ?></h4>
                                <span class="badge sc-role-badge sc-role-batting">Batting</span>
                            </div>
                        </div>

                        <div class="sc-vs-divider">
                            <span class="sc-vs-badge">VS</span>
                        </div>

                        <!-- Team 2 -->
                        <div class="sc-team-side sc-team-right">
                            <div class="sc-team-meta text-end">
                                <h4 class="fw-bold mb-1 sc-team-title"><?= htmlspecialchars($bowling_team_name) ?></h4>
                                <span class="badge sc-role-badge sc-role-bowling">Bowling</span>
                            </div>
                            <div class="sc-logo-ring sc-logo-ring-bowling">
                                <img src="<?= $bowling_team_logo ? '/CPT_LEAGUE/uploads/teams/' . $bowling_team_logo : '/CPT_LEAGUE/assets/images/default-team.png' ?>"
                                    alt="<?= htmlspecialchars($bowling_team_name) ?>"
                                    class="sc-team-logo-img">
                            </div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 g-lg-4 align-items-start">
                    <div class="col-lg-8">
                        <!-- 2. Live Scoreboard Card -->
                        <div class="sc-scoreboard-card mb-3 mb-md-4">
                            <div class="sc-scoreboard-body">
                                <div class="sc-score-top-pill-row">
                                    <span class="sc-live-console-pill">
                                        <span class="sc-live-pulse"></span>
                                        LIVE SCORING
                                    </span>
                                    <span class="sc-overs-chip">
                                        Overs <strong id="displayOvers"><?= $current_inning['overs_bowled'] ?> /
                                            <?= $match['total_overs'] ?></strong>
                                    </span>
                                </div>

                                <div class="sc-score-hero">
                                    <div class="sc-score-kicker letter-spacing-2">Current Score</div>
                                    <h1 class="display-1 fw-bold mb-0 sc-score-value" id="displayScore">
                                        <?= $current_inning['total_runs'] ?> <span class="text-danger">/
                                            <?= $current_inning['wickets'] ?></span>
                                    </h1>
                                </div>

                                <!-- Target Section -->
                                <div id="targetDisplay" style="<?= $target > 0 ? 'display:block;' : 'display:none;' ?>"
                                    class="sc-target-strip mt-3">
                                    <div class="sc-target-badge">
                                        TARGET <span id="displayTarget"><?= $target ?></span>
                                    </div>
                                    <p class="sc-target-req mb-0">
                                        Need <span id="reqRuns" class="text-white fw-bold"><?= $required_runs ?></span> runs in
                                        <span id="reqBalls" class="text-white fw-bold"><?= $balls_remaining ?></span> balls
                                    </p>
                                </div>

                                <div class="sc-innings-split mt-3 mt-md-4">
                                    <div class="sc-split-col sc-split-batting">
                                        <small class="sc-split-label">Batting Now</small>
                                        <div class="fw-bold sc-split-team sc-split-team-bat" id="battingTeamDisplay">
                                            <?= htmlspecialchars($batting_team_name) ?>
                                        </div>
                                    </div>
                                    <div class="sc-split-divider"></div>
                                    <div class="sc-split-col sc-split-bowling">
                                        <small class="sc-split-label">Fielding / To Bat</small>
                                        <div class="fw-bold sc-split-team sc-split-team-bowl" id="bowlingTeamDisplay">
                                            <?= htmlspecialchars($bowling_team_name) ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- 3. Player Telemetry Section -->
                        <div class="row g-3 g-md-4">
                            <!-- Batting Display -->
                            <div class="col-md-6">
                                <div class="sc-panel-card sc-panel-batting h-100">
                                    <div class="sc-panel-header">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                            <h5 class="fw-bold mb-0 sc-panel-title">
                                                <span class="sc-icon-chip sc-icon-chip-bat"><i class="fas fa-bat-ball"></i></span>
                                                Batting
                                            </h5>
                                            <div class="d-flex gap-1 sc-panel-actions">
                                                <button class="btn btn-sm sc-mini-btn sc-mini-btn-primary scoring-btn"
                                                    data-bs-toggle="modal" data-bs-target="#strikerModal"
                                                    title="Select Striker">
                                                    <i class="fas fa-user-plus"></i> Str
                                                </button>
                                                <button class="btn btn-sm sc-mini-btn sc-mini-btn-primary scoring-btn"
                                                    data-bs-toggle="modal" data-bs-target="#nonStrikerModal"
                                                    title="Select Non-Striker">
                                                    <i class="fas fa-user-plus"></i> Non
                                                </button>
                                                <button class="btn btn-sm sc-mini-btn sc-mini-btn-gold scoring-btn"
                                                    onclick="swapBatters()" title="Change Striker">
                                                    <i class="fas fa-exchange-alt"></i>
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="sc-panel-body">
                                        <!-- Striker Box -->
                                        <div class="sc-batter-slot sc-batter-striker mb-3">
                                            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                                <span class="sc-slot-tag sc-slot-tag-active">Striker *</span>
                                                <div class="sc-score-pill sc-score-pill-active">
                                                    <span id="strRuns"><?= $striker_stats['runs_scored'] ?></span>(<span
                                                        id="strBalls"><?= $striker_stats['balls_faced'] ?></span>)
                                                </div>
                                            </div>
                                            <div class="sc-batter-row">
                                                <h4 class="fw-bold mb-0 sc-player-name" id="displayStriker">
                                                    <?= $striker ? htmlspecialchars($striker) : 'Select Striker' ?>
                                                </h4>
                                                <div class="sc-stat-chips">
                                                    <span class="sc-stat-chip">4s <strong id="str4s"><?= $striker_stats['fours'] ?></strong></span>
                                                    <span class="sc-stat-chip">6s <strong id="str6s"><?= $striker_stats['sixes'] ?></strong></span>
                                                    <span class="sc-stat-chip">SR <strong id="strSR"><?= number_format($striker_stats['strike_rate'], 1) ?></strong></span>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Non-Striker Box -->
                                        <div class="sc-batter-slot sc-batter-nonstriker">
                                            <div class="d-flex justify-content-between align-items-center mb-1 gap-2">
                                                <span class="sc-slot-tag">Non-Striker</span>
                                                <div class="sc-score-pill">
                                                    <span id="nonStrRuns"><?= $non_striker_stats['runs_scored'] ?></span>(<span
                                                        id="nonStrBalls"><?= $non_striker_stats['balls_faced'] ?></span>)
                                                </div>
                                            </div>
                                            <div class="sc-batter-row">
                                                <h4 class="fw-bold mb-0 sc-player-name sc-player-name-secondary" id="displayNonStriker">
                                                    <?= $non_striker ? htmlspecialchars($non_striker) : 'Select Non-Striker' ?>
                                                </h4>
                                                <div class="sc-stat-chips">
                                                    <span class="sc-stat-chip">4s <strong id="nonStr4s"><?= $non_striker_stats['fours'] ?></strong></span>
                                                    <span class="sc-stat-chip">6s <strong id="nonStr6s"><?= $non_striker_stats['sixes'] ?></strong></span>
                                                    <span class="sc-stat-chip">SR <strong id="nonStrSR"><?= number_format($non_striker_stats['strike_rate'], 1) ?></strong></span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Bowling Display -->
                            <div class="col-md-6">
                                <div class="sc-panel-card sc-panel-bowling h-100">
                                    <div class="sc-panel-header">
                                        <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                            <h5 class="fw-bold mb-0 sc-panel-title">
                                                <span class="sc-icon-chip sc-icon-chip-bowl"><i class="fas fa-baseball-ball"></i></span>
                                                Bowling
                                            </h5>
                                            <button class="btn btn-sm sc-mini-btn sc-mini-btn-danger rounded-pill scoring-btn"
                                                data-bs-toggle="modal" data-bs-target="#bowlerModal">
                                                <i class="fas fa-user-edit me-1"></i>Select Bowler
                                            </button>
                                        </div>
                                    </div>
                                    <div class="sc-panel-body d-flex flex-column justify-content-between">
                                        <div>
                                            <span class="sc-slot-tag sc-slot-tag-bowl mb-1 d-inline-block">Current Bowler</span>
                                            <h4 class="fw-bold mb-3 sc-player-name" id="displayBowler">
                                                <?= $bowler ? htmlspecialchars($bowler) : 'Select Bowler' ?>
                                            </h4>
                                            <div class="sc-bowler-figures">
                                                <div class="sc-figure-box">
                                                    <strong id="bowlOvers"><?= $bowler_stats['overs_bowled'] ?></strong>
                                                    <span>Overs</span>
                                                </div>
                                                <div class="sc-figure-box">
                                                    <strong id="bowlRuns"><?= $bowler_stats['runs_conceded'] ?></strong>
                                                    <span>Runs</span>
                                                </div>
                                                <div class="sc-figure-box sc-figure-box-wkt">
                                                    <strong id="bowlWickets"><?= $bowler_stats['wickets_taken'] ?></strong>
                                                    <span>Wickets</span>
                                                </div>
                                            </div>
                                        </div>

                                        <div class="sc-this-over-box mt-3">
                                            <small class="sc-this-over-label">This Over</small>
                                            <div class="d-flex gap-2 mt-2 flex-wrap" id="currentOverBubbles">
                                                <!-- Bubbles -->
                                                <div class="current-over-ball border d-flex align-items-center justify-content-center text-muted">-</div>
                                                <div class="current-over-ball border d-flex align-items-center justify-content-center text-muted">-</div>
                                                <div class="current-over-ball border d-flex align-items-center justify-content-center text-muted">-</div>
                                                <div class="current-over-ball border d-flex align-items-center justify-content-center text-muted">-</div>
                                                <div class="current-over-ball border d-flex align-items-center justify-content-center text-muted">-</div>
                                                <div class="current-over-ball border d-flex align-items-center justify-content-center text-muted">-</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="col-lg-4">
                        <!-- 4. Score Controller Panel -->
                        <div class="sc-controls-card">
                            <div class="sc-controls-header">
                                <div class="d-flex align-items-center justify-content-between">
                                    <h4 class="fw-bold mb-0 sc-controls-title">
                                        <i class="fas fa-gamepad me-2"></i>Controls
                                    </h4>
                                    <span class="sc-controls-kicker">SCORING PAD</span>
                                </div>
                            </div>
                            <div class="sc-controls-body">

                                <!-- Run Buttons -->
                                <div class="sc-section-label">Add Runs</div>
                                <div class="sc-run-pad mb-4">
                                    <button class="btn sc-run-key run-btn scoring-btn" onclick="addRuns(0)">0</button>
                                    <button class="btn sc-run-key run-btn scoring-btn" onclick="addRuns(1)">1</button>
                                    <button class="btn sc-run-key run-btn scoring-btn" onclick="addRuns(2)">2</button>
                                    <button class="btn sc-run-key run-btn scoring-btn" onclick="addRuns(3)">3</button>
                                    <button class="btn sc-run-key sc-run-key-4 run-btn scoring-btn" onclick="addRuns(4)">4</button>
                                    <button class="btn sc-run-key sc-run-key-6 run-btn scoring-btn" onclick="addRuns(6)">6</button>
                                </div>

                                <!-- Extras & Wicket -->
                                <div class="sc-section-label">Extras & Dismissal</div>
                                <div class="d-grid gap-2 mb-4">
                                    <button class="btn btn-warning sc-extra-trigger-btn w-100 fw-bold scoring-btn"
                                        type="button" onclick="openExtraOverlay('wide')">
                                        <span class="d-inline-flex align-items-center justify-content-center gap-2">
                                            <i class="fas fa-plus-circle"></i>
                                            <span>Extra Run</span>
                                        </span>
                                        <small class="sc-extra-subtag">WD • NB • LB • Throw Bye</small>
                                    </button>
                                    <button class="btn btn-danger sc-wicket-trigger-btn w-100 fw-bold scoring-btn"
                                        type="button" onclick="openWicketModal()">
                                        <i class="fas fa-skull-crossbones me-2"></i>WICKET
                                    </button>
                                </div>

                                <!-- Undo & End Match -->
                                <div class="sc-section-label">Match Actions</div>
                                <div class="sc-actions-grid mb-4">
                                    <button id="pauseMatchBtn" class="btn btn-warning sc-action-btn sc-action-pause fw-bold"
                                        onclick="togglePause()">
                                        <i class="fas fa-pause me-1"></i>Pause Match
                                    </button>
                                    <button class="btn btn-dark sc-action-btn fw-bold" onclick="performUndo()">
                                        <i class="fas fa-undo me-1"></i>Undo
                                    </button>
                                    <button class="btn btn-outline-dark sc-action-btn fw-bold" onclick="stopMatch()">
                                        <i class="fas fa-stop me-1"></i>Stop Match
                                    </button>
                                    <button id="endMatchBtn" class="btn btn-outline-danger sc-action-btn fw-bold"
                                        onclick="endMatch()">Match Completed
                                    </button>
                                    <button id="superOverBtn" class="btn btn-outline-dark sc-action-btn sc-action-full fw-bold"
                                        onclick="startSuperOver()" style="display:none;">
                                        <i class="fas fa-history me-1"></i>Super Over
                                    </button>
                                    <button id="superOver2ndBtn" class="btn btn-outline-dark sc-action-btn sc-action-full fw-bold"
                                        onclick="startSuperOver2nd()" style="display:none;" disabled>
                                        <i class="fas fa-forward me-1"></i>Start Super Over 2nd Innings
                                    </button>
                                    <button id="menuOptionsBtn" class="btn btn-outline-primary sc-action-btn sc-action-full sc-action-menu fw-bold"
                                        data-bs-toggle="modal" data-bs-target="#menuOptionsModal">
                                        <i class="fas fa-bars me-1"></i>Menu Options
                                    </button>
                                </div>

                                <!-- Innings Control -->
                                <div class="sc-section-label">Innings Control</div>
                                <div class="d-grid gap-2 mb-4">
                                    <button id="endInningsBtn" class="btn btn-warning sc-innings-btn fw-bold" onclick="endInnings()"
                                        disabled>
                                        <i class="fas fa-stop-circle me-1"></i> End Innings
                                    </button>
                                    <button id="startSecondInningsBtn" class="btn btn-success sc-innings-btn fw-bold"
                                        onclick="startSecondInnings()" disabled>
                                        <i class="fas fa-play-circle me-1"></i> Start 2nd Innings
                                    </button>
                                </div>

                                <!-- Live Voice Commentary -->
                                <div class="commentary-control-card" id="commentaryControlCard">
                                    <div class="d-flex align-items-start justify-content-between gap-3 mb-3">
                                        <div>
                                            <div class="commentary-kicker">Live Voice Commentary</div>
                                            <div class="commentary-status-line">
                                                <span class="commentary-dot" id="commentaryDot"></span>
                                                <span id="commentaryStatusText">Offline</span>
                                            </div>
                                        </div>
                                        <span class="commentary-live-pill" id="commentaryLivePill">STANDBY</span>
                                    </div>
                                    <div class="commentary-meta-grid">
                                        <div>
                                            <span>Viewers</span>
                                            <strong id="commentaryViewerCount">0</strong>
                                        </div>
                                        <div>
                                            <span>Mic</span>
                                            <strong id="commentaryMicState">Off</strong>
                                        </div>
                                    </div>
                                    <div class="d-grid gap-2 mt-3">
                                        <button id="commentaryToggleBtn" class="btn btn-success fw-bold" type="button"
                                            onclick="liveCommentaryBroadcaster.toggle()" aria-pressed="false">
                                            <i class="fas fa-microphone me-1"></i>Start Live Commentary
                                        </button>
                                    </div>
                                    <div class="small text-muted mt-2" id="commentaryRoomText">Click start and allow
                                        microphone permission.</div>
                                </div>

                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modals -->

<!-- Striker Modal -->
<div class="modal fade" id="strikerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold">Select Striker</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="list-group list-group-flush">
                    <?php foreach ($batting_squad as $player): ?>
                        <button type="button"
                            class="list-group-item list-group-item-action p-3 d-flex justify-content-between align-items-center player-option <?= $player['is_out'] ? 'bg-light text-muted opacity-50' : '' ?>"
                            data-player-id="<?= $player['id'] ?>" data-is-out="<?= $player['is_out'] ?>"
                            onclick="updatePlayer('striker', <?= $player['id'] ?>)" <?= $player['is_out'] ? 'disabled' : '' ?>>
                            <span class="fw-bold"><?= htmlspecialchars($player['name']) ?>
                                <?= $player['is_out'] ? '<small>(Out)</small>' : '' ?></span>
                            <span class="badge bg-light text-dark border"><?= $player['playing_role'] ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Non-Striker Modal -->
<div class="modal fade" id="nonStrikerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold">Select Non-Striker</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="list-group list-group-flush">
                    <?php foreach ($batting_squad as $player): ?>
                        <button type="button"
                            class="list-group-item list-group-item-action p-3 d-flex justify-content-between align-items-center player-option <?= $player['is_out'] ? 'bg-light text-muted opacity-50' : '' ?>"
                            data-player-id="<?= $player['id'] ?>" data-is-out="<?= $player['is_out'] ?>"
                            onclick="updatePlayer('non_striker', <?= $player['id'] ?>)" <?= $player['is_out'] ? 'disabled' : '' ?>>
                            <span class="fw-bold"><?= htmlspecialchars($player['name']) ?>
                                <?= $player['is_out'] ? '<small>(Out)</small>' : '' ?></span>
                            <span class="badge bg-light text-dark border"><?= $player['playing_role'] ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Bowler Modal -->
<div class="modal fade" id="bowlerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Select Bowler</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="list-group list-group-flush">
                    <?php foreach ($bowling_squad as $player): ?>
                        <button type="button"
                            class="list-group-item list-group-item-action p-3 d-flex justify-content-between align-items-center bowler-option"
                            data-player-id="<?= $player['id'] ?>" onclick="updatePlayer('bowler', <?= $player['id'] ?>)">
                            <span class="fw-bold"><?= htmlspecialchars($player['name']) ?></span>
                            <span class="badge bg-light text-dark border"><?= $player['playing_role'] ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Extra Detail Modal -->
<div class="modal fade" id="extraModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-warning text-dark">
                <h5 class="modal-title fw-bold" id="extraModalTitle">Extra Runs</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-grid gap-2 mb-3" style="grid-template-columns: repeat(4, minmax(0, 1fr));">
                    <button class="btn btn-sm btn-outline-warning text-dark fw-bold py-2 extra-type-switch scoring-btn"
                        type="button" data-extra-type="wide" onclick="openExtraOverlay('wide')">WD</button>
                    <button class="btn btn-sm btn-outline-warning text-dark fw-bold py-2 extra-type-switch scoring-btn"
                        type="button" data-extra-type="no ball" onclick="openExtraOverlay('no ball')">NB</button>
                    <button class="btn btn-sm btn-outline-info text-dark fw-bold py-2 extra-type-switch scoring-btn"
                        type="button" data-extra-type="leg bye" onclick="openExtraOverlay('leg bye')">Leg Bye</button>
                    <button class="btn btn-sm btn-outline-primary fw-bold py-2 extra-type-switch scoring-btn"
                        type="button" data-extra-type="bye" onclick="openExtraOverlay('bye')">Throw Bye</button>
                </div>

                <!-- Standard Extra Runs (WD, NB, Leg Bye) -->
                <div id="extraStandardRunsSection">
                    <div class="small text-muted fw-bold text-uppercase mb-2" id="extraRunsLabel">Runs</div>
                    <div class="row g-2 mb-3">
                        <div class="col-4"><button id="extraZeroBtn"
                                class="btn btn-light border fw-bold w-100 py-3 fs-4 scoring-btn"
                                onclick="scoreExtraRuns(0)">0</button></div>
                        <div class="col-4"><button class="btn btn-light border fw-bold w-100 py-3 fs-4 scoring-btn"
                                onclick="scoreExtraRuns(1)">1</button></div>
                        <div class="col-4"><button class="btn btn-light border fw-bold w-100 py-3 fs-4 scoring-btn"
                                onclick="scoreExtraRuns(2)">2</button></div>
                        <div class="col-4"><button class="btn btn-light border fw-bold w-100 py-3 fs-4 scoring-btn"
                                onclick="scoreExtraRuns(3)">3</button></div>
                        <div class="col-4"><button class="btn btn-info text-white fw-bold w-100 py-3 fs-4 scoring-btn"
                                onclick="scoreExtraRuns(4)">4</button></div>
                        <div class="col-4"><button class="btn btn-success text-white fw-bold w-100 py-3 fs-4 scoring-btn"
                                onclick="scoreExtraRuns(6)">6</button></div>
                    </div>
                </div>

                <!-- Throw Bye Runs + Batter Runs -->
                <div id="extraThrowByeSection" style="display: none;">
                    <div class="small text-muted fw-bold text-uppercase mb-2">Throw Bye Run</div>
                    <div class="d-grid gap-2 mb-3" style="grid-template-columns: repeat(5, minmax(0, 1fr));">
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-run-btn scoring-btn"
                            data-runs="1" onclick="selectThrowByeRuns(1)">1</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-run-btn scoring-btn"
                            data-runs="2" onclick="selectThrowByeRuns(2)">2</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-run-btn scoring-btn"
                            data-runs="3" onclick="selectThrowByeRuns(3)">3</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-run-btn scoring-btn"
                            data-runs="4" onclick="selectThrowByeRuns(4)">4</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-run-btn scoring-btn"
                            data-runs="6" onclick="selectThrowByeRuns(6)">6</button>
                    </div>

                    <div class="small text-muted fw-bold text-uppercase mb-2">Batter Run</div>
                    <div class="d-grid gap-2 mb-3" style="grid-template-columns: repeat(6, minmax(0, 1fr));">
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-batter-btn scoring-btn"
                            data-runs="0" onclick="selectThrowByeBatterRuns(0)">0</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-batter-btn scoring-btn"
                            data-runs="1" onclick="selectThrowByeBatterRuns(1)">1</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-batter-btn scoring-btn"
                            data-runs="2" onclick="selectThrowByeBatterRuns(2)">2</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-batter-btn scoring-btn"
                            data-runs="3" onclick="selectThrowByeBatterRuns(3)">3</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-batter-btn scoring-btn"
                            data-runs="4" onclick="selectThrowByeBatterRuns(4)">4</button>
                        <button type="button" class="btn btn-light border fw-bold py-2 fs-5 throw-bye-batter-btn scoring-btn"
                            data-runs="6" onclick="selectThrowByeBatterRuns(6)">6</button>
                    </div>

                    <div class="alert alert-light border py-2 px-3 mb-3 text-center small fw-semibold" id="throwByeSummary">
                        Batter: 0 + Throw Bye: 1 = Total: 1 Run
                    </div>

                    <button type="button" class="btn btn-primary w-100 py-3 fw-bold mb-3 scoring-btn"
                        id="confirmThrowByeBtn" onclick="submitThrowBye()">
                        Apply Throw Bye (1 Run)
                    </button>
                </div>

                <div>
                    <button class="btn btn-outline-danger fw-bold w-100 py-3 scoring-btn" type="button"
                        onclick="openExtraWicketModal()">
                        <i class="fas fa-skull-crossbones me-1"></i>Wicket
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Wicket Type Modal -->
<div class="modal fade" id="wicketModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Wicket Type</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4">
                <div class="row g-3">
                    <div class="col-6"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="initWicket('caught')">Caught</button></div>
                    <div class="col-6"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="addWicket('bowled')">Bowled</button></div>
                    <div class="col-6"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="initWicket('run out')">Run Out</button></div>
                    <div class="col-6"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="addWicket('lbw')">LBW</button></div>
                    <div class="col-6"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="initWicket('stumped')">Stumped</button></div>
                    <div class="col-6"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="addWicket('hit wicket')">Hit Wicket</button></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Run Out Player Modal -->
<div class="modal fade" id="runOutPlayerModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Select Player to Dismiss</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p>Which player was run out?</p>
                <div class="d-grid gap-3" id="runOutOptions">
                    <!-- Populated by JS -->
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Run Out Runs Modal -->
<div class="modal fade" id="runOutRunsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Runs Before Run-Out</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <p>How many runs were completed before the run-out?</p>
                <div class="row g-2 justify-content-center">
                    <div class="col-3"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="selectRunOutRuns(0)">0</button></div>
                    <div class="col-3"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="selectRunOutRuns(1)">1</button></div>
                    <div class="col-3"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="selectRunOutRuns(2)">2</button></div>
                    <div class="col-3"><button class="btn btn-outline-danger w-100 py-3 fw-bold"
                            onclick="selectRunOutRuns(3)">3</button></div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Fielder Modal -->
<div class="modal fade" id="fielderModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-danger text-white">
                <h5 class="modal-title fw-bold">Select Fielder</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="list-group list-group-flush">
                    <?php foreach ($bowling_squad as $player): ?>
                        <button type="button"
                            class="list-group-item list-group-item-action p-3 d-flex justify-content-between align-items-center"
                            onclick="selectFielder(<?= $player['id'] ?>)">
                            <span class="fw-bold"><?= htmlspecialchars($player['name']) ?></span>
                            <span class="badge bg-light text-dark border"><?= $player['playing_role'] ?></span>
                        </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Menu Options Modal -->
<div class="modal fade" id="menuOptionsModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0">
            <div class="modal-header bg-dark text-white">
                <h5 class="modal-title fw-bold">Menu Options</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-4 text-center">
                <div class="overlay-options-grid">
                    <button class="btn overlay-btn py-3 fw-bold" onclick="triggerOverlay('partnership')">
                        <i class="fas fa-users me-2"></i> Partnership Display
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold" onclick="triggerOverlay('batting_team')">
                        <i class="fas fa-address-card me-2"></i> Batting Team Display
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold" onclick="triggerOverlay('bowling_team')">
                        <i class="fas fa-id-card me-2"></i> Bowling Team Display
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold" onclick="triggerOverlay('comparison_graph')">
                        <i class="fas fa-chart-line me-2"></i> Comparison Graph
                    </button>
                    <button id="targetOverlayBtn" class="btn overlay-btn py-3 fw-bold scoring-btn"
                        onclick="triggerOverlay('target')">
                        <i class="fas fa-bullseye me-2"></i> Target Overlay
                    </button>
                    <button id="projectedScoreBtn" class="btn overlay-btn py-3 fw-bold scoring-btn"
                        onclick="triggerOverlay('projected_score')">
                        <i class="fas fa-calculator me-2"></i> Projected Score
                    </button>
                    <button id="graphRunsWicketsBtn" class="btn overlay-btn py-3 fw-bold scoring-btn"
                        onclick="triggerOverlay('runs_wickets_graph')">
                        <i class="fas fa-chart-bar me-2"></i> Graph (Runs/Wickets)
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold scoring-btn"
                        onclick="triggerOverlay('batting_scorecard')">
                        <i class="fas fa-table me-2"></i> Batting Scorecard
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold scoring-btn"
                        onclick="triggerOverlay('bowler_scorecard')">
                        <i class="fas fa-bowling-ball me-2"></i> Bowler Scorecard
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold" onclick="triggerOverlay('upcoming_matches')">
                        <i class="fas fa-calendar-alt me-2"></i> Upcoming Matches
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold" onclick="triggerOverlay('previous_matches')">
                        <i class="fas fa-history me-2"></i> Previous Matches
                    </button>
                    <button class="btn overlay-btn py-3 fw-bold scoring-btn" onclick="triggerOverlay('next_match')">
                        <i class="fas fa-forward me-2"></i> Next Match
                    </button>

                </div>
            </div>
        </div>
    </div>
</div>
<!-- Overlay Control Alert -->
<div id="overlayControl" class="alert alert-warning position-fixed bottom-0 end-0 m-3 shadow-lg sc-overlay-toast"
    style="display:none; z-index: 1060;">
    <div class="d-flex align-items-center justify-content-between gap-3">
        <div class="sc-overlay-toast-text">
            <i class="fas fa-broadcast-tower me-2"></i>
            <strong id="activeOverlayName">Overlay</strong> is active
        </div>
        <button id="stopOverlayBtn" type="button" class="btn btn-danger btn-sm fw-bold flex-shrink-0" onclick="stopOverlay()">
            <i class="fas fa-stop me-1"></i> STOP
        </button>
    </div>
</div>


<script src="https://cdn.jsdelivr.net/npm/peerjs@1.5.4/dist/peerjs.min.js"></script>
<script>
    const MATCH_ID = <?= $match_id ?>;
    const TOTAL_OVERS = <?= $match['total_overs'] ?? 20 ?>;
    const COMMENTARY_API_URL = '../../live_stream/live_commentary_api.php';
    const MENU_OVERLAY_TYPES = [
        'batting_team',
        'bowling_team',
        'partnership',
        'comparison_graph',
        'target',
        'projected_score',
        'runs_wickets_graph',
        'batting_scorecard',
        'bowler_scorecard',
        'upcoming_matches',
        'previous_matches',
        'next_match'
    ];
    const OVERLAY_DISPLAY_NAMES = {
        batting_team: 'Batting Team',
        bowling_team: 'Bowling Team',
        partnership: 'Partnership',
        comparison_graph: 'Comparison Graph',
        target: 'Target',
        projected_score: 'Projected Score',
        runs_wickets_graph: 'Runs & Wickets Graph',
        batting_scorecard: 'Batting Scorecard',
        bowler_scorecard: 'Bowler Scorecard',
        upcoming_matches: 'Upcoming Matches',
        previous_matches: 'Previous Matches',
        next_match: 'Next Match'
    };
    let currentData = null; // Store data for local checks
    let currentInningNum = <?= $current_inning['inning_number'] ?>;
    let pendingWicketType = null;
    let pendingWicketPlayerId = null;
    let pendingRunOutRuns = 0;
    let pendingExtraType = null;
    let isEndingMatch = false;
    let isOverlayRequestPending = false;

    class LiveCommentaryBroadcaster {
        constructor() {
            this.peer = null;
            this.peerId = null;
            this.localStream = null;
            this.calls = new Map();
            this.failedPeers = new Map();
            this.pollTimer = null;
            this.recoveryTimer = null;
            this.isLive = false;
            this.roomId = null;
            this.isBusy = false;
            this.busyAction = null;

            window.addEventListener('online', () => {
                this.log('Network online event received.');
                if (this.isLive) this.recoverPeer('network-online');
            });
            window.addEventListener('offline', () => {
                this.warn('Network offline event received.');
                this.setStatus('Commentary disconnected. Waiting for network...', 'error');
            });
            window.addEventListener('pagehide', () => this.stop(true));
            window.addEventListener('beforeunload', () => this.stop(true));
        }

        log(...args) {
            console.log('[LiveCommentary][host]', ...args);
        }

        warn(...args) {
            console.warn('[LiveCommentary][host]', ...args);
        }

        error(...args) {
            console.error('[LiveCommentary][host]', ...args);
        }

        isSecureAllowed() {
            return window.isSecureContext
                || location.protocol === 'https:'
                || ['localhost', '127.0.0.1'].includes(location.hostname);
        }

        buildPeerId(prefix) {
            const bytes = new Uint8Array(8);
            if (window.crypto && window.crypto.getRandomValues) {
                window.crypto.getRandomValues(bytes);
            } else {
                for (let i = 0; i < bytes.length; i++) bytes[i] = Math.floor(Math.random() * 256);
            }
            const random = Array.from(bytes).map(b => b.toString(16).padStart(2, '0')).join('');
            return `cpt-${prefix}-${MATCH_ID}-${random}`;
        }

        peerOptions() {
            return {
                debug: 2,
                config: {
                    iceServers: [
                        { urls: 'stun:stun.l.google.com:19302' },
                        { urls: 'stun:stun1.l.google.com:19302' },
                        { urls: 'stun:stun2.l.google.com:19302' }
                    ],
                    iceCandidatePoolSize: 2
                }
            };
        }

        async toggle() {
            if (this.isBusy) {
                this.log('Toggle ignored because commentary is busy.', { isLive: this.isLive, busyAction: this.busyAction });
                return;
            }

            if (this.isLive) {
                this.isBusy = true;
                this.busyAction = 'stop';
                this.setButtons();

                try {
                    await this.stop(false);
                } finally {
                    this.isBusy = false;
                    this.busyAction = null;
                    this.setButtons();
                }
                return;
            }

            await this.start();
        }

        async start() {
            if (this.isLive || this.isBusy) {
                this.log('Start ignored because commentary is already live or busy.', { isLive: this.isLive, isBusy: this.isBusy });
                return;
            }

            this.isBusy = true;
            this.busyAction = 'start';
            this.setButtons();

            try {
                this.assertEnvironment();
                this.setStatus('Requesting microphone permission...', 'connecting');
                this.setMicState('Starting...');

                this.localStream = await this.captureMicrophone();
                this.assertUsableLocalStream();
                this.bindLocalTrackEvents();
                this.setMicState('On');

                this.setStatus('Creating commentator PeerJS connection...', 'connecting');
                await this.createPeer();

                this.setStatus('Opening private commentary room...', 'connecting');
                const startState = await this.postAction('start', { host_peer_id: this.peerId });
                if (!startState.success) throw new Error(startState.message || 'Unable to start commentary.');
                if (!startState.room_id) throw new Error('Commentary API did not return a room_id.');

                this.isLive = true;
                this.roomId = startState.room_id;
                this.log('Room connected.', {
                    roomId: this.roomId,
                    peerId: this.peerId,
                    viewerCount: startState.viewer_count || 0
                });
                this.setStatus('Live. Waiting for live match viewers...', 'live');
                this.updateRoomText();

                await this.pollViewers();
                this.pollTimer = setInterval(() => {
                    this.pollViewers().catch(err => {
                        this.warn('Viewer poll failed.', err);
                    });
                }, 3000);
            } catch (err) {
                this.error('Live commentary start failed.', err);
                this.setStatus(this.formatStartError(err), 'error');
                await this.stop(false, true);
            } finally {
                this.isBusy = false;
                this.busyAction = null;
                this.setButtons();
            }
        }

        assertEnvironment() {
            if (!this.isSecureAllowed()) {
                throw new Error('Open this page with HTTPS to use microphone and WebRTC commentary.');
            }
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('This browser does not support microphone capture.');
            }
            if (typeof Peer === 'undefined') {
                throw new Error('PeerJS failed to load. Check the PeerJS CDN/network.');
            }
            this.log('Environment OK.', {
                secureContext: window.isSecureContext,
                host: location.host,
                userAgent: navigator.userAgent
            });
        }

        async captureMicrophone() {
            const advancedConstraints = {
                video: false,
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true,
                    channelCount: { ideal: 1 },
                    sampleRate: { ideal: 48000 }
                }
            };
            const fallbackConstraints = {
                video: false,
                audio: {
                    echoCancellation: true,
                    noiseSuppression: true,
                    autoGainControl: true
                }
            };

            if (navigator.permissions && navigator.permissions.query) {
                try {
                    const permission = await navigator.permissions.query({ name: 'microphone' });
                    this.log('Microphone permission state before prompt:', permission.state);
                } catch (err) {
                    this.warn('Microphone permission query is not available in this browser.', err);
                }
            }

            try {
                const stream = await navigator.mediaDevices.getUserMedia(advancedConstraints);
                this.log('Microphone access success with optimized constraints.');
                return stream;
            } catch (err) {
                this.warn('Optimized microphone constraints failed.', err);
                if (this.isTerminalMicrophoneError(err)) {
                    throw err;
                }
            }

            try {
                const stream = await navigator.mediaDevices.getUserMedia(fallbackConstraints);
                this.log('Microphone access success with fallback constraints.');
                return stream;
            } catch (err) {
                this.warn('Fallback microphone constraints failed.', err);
                if (this.isTerminalMicrophoneError(err)) {
                    throw err;
                }
            }

            const stream = await navigator.mediaDevices.getUserMedia({ video: false, audio: true });
            this.log('Microphone access success with basic audio constraints.');
            return stream;
        }

        isTerminalMicrophoneError(err) {
            return err && ['NotAllowedError', 'PermissionDeniedError', 'NotFoundError', 'DevicesNotFoundError', 'SecurityError'].includes(err.name);
        }

        hasLiveMicrophone() {
            return !!(
                this.localStream &&
                this.localStream.getAudioTracks().some(track => track.readyState === 'live' && track.enabled)
            );
        }

        assertUsableLocalStream() {
            if (!this.localStream) {
                throw new Error('Microphone stream is undefined.');
            }

            const audioTracks = this.localStream.getAudioTracks();
            if (!audioTracks.length) {
                throw new Error('Microphone stream has no audio track.');
            }

            const liveTracks = audioTracks.filter(track => track.readyState === 'live');
            if (!liveTracks.length) {
                throw new Error('Microphone audio track is not live.');
            }

            liveTracks.forEach(track => {
                track.enabled = true;
                this.log('Microphone track ready.', {
                    label: track.label,
                    enabled: track.enabled,
                    muted: track.muted,
                    readyState: track.readyState,
                    settings: typeof track.getSettings === 'function' ? track.getSettings() : {}
                });
            });
        }

        bindLocalTrackEvents() {
            this.localStream.getAudioTracks().forEach(track => {
                track.onmute = () => {
                    this.warn('Microphone track muted by browser/device.', track.label);
                    this.setMicState('Muted');
                    this.setStatus('Mic muted by device. Check microphone permission.', 'error');
                };
                track.onunmute = () => {
                    this.log('Microphone track unmuted.', track.label);
                    this.setMicState('On');
                    if (this.isLive) this.setStatus('Live. Microphone active.', 'live');
                };
                track.onended = () => {
                    this.warn('Microphone track ended.', track.label);
                    this.setMicState('Stopped');
                    if (this.isLive) {
                        this.setStatus('Mic stopped. Restart commentary.', 'error');
                        this.stop(false);
                    }
                };
            });
        }

        async createPeer() {
            return new Promise((resolve, reject) => {
                this.destroyPeerOnly();
                this.peerId = this.buildPeerId('host');
                this.log('Creating commentator peer.', this.peerId);
                this.peer = new Peer(this.peerId, this.peerOptions());

                let settled = false;
                const timeout = setTimeout(() => {
                    if (settled) return;
                    settled = true;
                    reject(new Error('PeerJS commentator connection timed out.'));
                }, 15000);

                this.peer.on('open', id => {
                    if (settled) return;
                    settled = true;
                    clearTimeout(timeout);
                    this.peerId = id;
                    this.log('Commentator peer open.', id);
                    resolve(id);
                });

                this.peer.on('disconnected', () => {
                    this.warn('Commentator peer disconnected from PeerJS signaling.');
                    if (!this.isLive) return;
                    this.setStatus('Reconnecting commentator peer...', 'connecting');
                    try {
                        if (this.peer && !this.peer.destroyed) this.peer.reconnect();
                    } catch (err) {
                        this.warn('PeerJS reconnect threw.', err);
                    }
                    this.recoverPeer('peer-disconnected');
                });

                this.peer.on('close', () => {
                    this.warn('Commentator peer closed.');
                    if (this.isLive) this.recoverPeer('peer-closed');
                });

                this.peer.on('error', err => {
                    this.error('Commentator PeerJS error.', err);
                    if (!settled) {
                        settled = true;
                        clearTimeout(timeout);
                        reject(new Error(this.describePeerError(err)));
                        return;
                    }
                    if (this.isLive) {
                        this.setStatus(this.describePeerError(err), 'error');
                        this.recoverPeer('peer-error');
                    }
                });
            });
        }

        async recoverPeer(reason = 'unknown') {
            if (this.recoveryTimer || !this.isLive) return;
            if (!this.hasLiveMicrophone()) {
                this.warn('Recovery skipped because local microphone stream is not live.');
                this.setStatus('Mic stopped. Restart commentary.', 'error');
                return;
            }

            this.warn('Reconnect triggered.', reason);
            this.setStatus('Reconnecting commentary stream...', 'connecting');
            this.recoveryTimer = setTimeout(async () => {
                this.recoveryTimer = null;
                this.closeCalls('peer recovery');

                try {
                    await this.createPeer();
                    this.setStatus('Commentary reconnected. Calling viewers...', 'live');
                    await this.pollViewers();
                } catch (err) {
                    this.error('Peer recovery failed.', err);
                    if (this.isLive) this.recoverPeer('recovery-failed');
                }
            }, 2500);
        }

        async pollViewers() {
            if (!this.isLive) return;
            if (!this.peer || this.peer.destroyed || !this.peer.open) {
                this.warn('Viewer poll skipped because commentator peer is not open.');
                this.recoverPeer('poll-with-closed-peer');
                return;
            }
            if (!this.hasLiveMicrophone()) {
                this.setStatus('Mic stopped. Restart commentary.', 'error');
                await this.stop(false);
                return;
            }

            const data = await this.getAction('viewers');
            if (!data.success) throw new Error(data.message || 'Viewer polling failed.');

            if (!data.active) {
                this.warn('API says commentary is inactive; stopping local broadcaster.');
                await this.stop(false);
                return;
            }

            if (data.room_id && this.roomId && data.room_id !== this.roomId) {
                this.warn('Room id changed during broadcast.', { oldRoomId: this.roomId, newRoomId: data.room_id });
                this.roomId = data.room_id;
            }

            const viewers = Array.isArray(data.viewers) ? data.viewers : [];
            const viewerIds = viewers.map(viewer => viewer.peer_id).filter(Boolean);
            this.syncActiveViewerCalls(viewerIds);

            const viewerCount = Number(data.viewer_count || viewerIds.length || 0);
            this.setViewerCount(viewerCount);
            this.updateRoomText(viewerCount);
            this.log('Viewer heartbeat poll.', { viewerCount, viewerIds, roomId: data.room_id });

            if (viewerIds.length === 0) {
                this.setStatus('Live. Waiting for live match viewers...', 'live');
                return;
            }

            this.setStatus(`Live. Calling ${viewerIds.length} viewer${viewerIds.length === 1 ? '' : 's'}...`, 'live');
            viewerIds.forEach(peerId => this.callViewer(peerId));
        }

        syncActiveViewerCalls(activePeerIds) {
            const active = new Set(activePeerIds);
            Array.from(this.calls.keys()).forEach(peerId => {
                if (!active.has(peerId)) {
                    this.removeCall(peerId, 'viewer heartbeat expired', false);
                }
            });
        }

        callViewer(peerId) {
            if (!peerId) {
                this.warn('Skipping empty viewer peer id.');
                return;
            }
            if (!this.peer || this.peer.destroyed || !this.peer.open) {
                this.warn('Cannot call viewer because PeerJS is not open.', peerId);
                this.recoverPeer('call-with-closed-peer');
                return;
            }
            if (!this.hasLiveMicrophone()) {
                this.warn('Cannot call viewer because local MediaStream is missing or stopped.', peerId);
                this.setStatus('Mic stream missing. Restart commentary.', 'error');
                return;
            }

            const existing = this.calls.get(peerId);
            if (existing && !existing.closed) return;

            const lastFail = this.failedPeers.get(peerId) || 0;
            if (Date.now() - lastFail < 6000) {
                this.log('Skipping viewer call during retry backoff.', peerId);
                return;
            }

            try {
                this.log('Calling viewer peer.', { peerId, roomId: this.roomId, tracks: this.localStream.getAudioTracks().length });
                const call = this.peer.call(peerId, this.localStream, {
                    metadata: { matchId: MATCH_ID, roomId: this.roomId, hostPeerId: this.peerId },
                    sdpTransform: sdp => this.optimizeOpusSdp(sdp)
                });

                if (!call) {
                    throw new Error('peer.call() returned an empty call object.');
                }

                const entry = {
                    call,
                    connected: false,
                    closed: false,
                    startedAt: Date.now(),
                    timeoutId: null
                };
                this.calls.set(peerId, entry);

                entry.timeoutId = setTimeout(() => {
                    if (!entry.connected && !entry.closed) {
                        this.warn('Viewer call timed out before WebRTC connected.', peerId);
                        this.removeCall(peerId, 'call timeout', true, call);
                    }
                }, 22000);

                call.on('stream', stream => {
                    this.log('Unexpected remote stream received from viewer.', { peerId, streamId: stream && stream.id });
                });
                call.on('close', () => this.removeCall(peerId, 'call closed', false, call));
                call.on('error', err => {
                    this.warn('Viewer call failed.', peerId, err);
                    this.removeCall(peerId, 'call error', true, call);
                });

                setTimeout(() => this.attachPeerConnectionDebug(peerId, entry), 0);
            } catch (err) {
                this.warn('Unable to call viewer.', peerId, err);
                this.failedPeers.set(peerId, Date.now());
            }
        }

        attachPeerConnectionDebug(peerId, entry) {
            const pc = entry.call && entry.call.peerConnection;
            if (!pc) {
                this.warn('MediaConnection has no RTCPeerConnection yet.', peerId);
                return;
            }

            const updateState = () => {
                if (this.calls.get(peerId) !== entry) return;

                const iceState = pc.iceConnectionState || 'unknown';
                const connectionState = pc.connectionState || 'unknown';
                this.log('Viewer WebRTC state.', { peerId, iceState, connectionState });

                if (iceState === 'connected' || iceState === 'completed' || connectionState === 'connected') {
                    entry.connected = true;
                    if (entry.timeoutId) {
                        clearTimeout(entry.timeoutId);
                        entry.timeoutId = null;
                    }
                    this.setStatus('Live commentary connected to viewers.', 'live');
                }

                if (iceState === 'failed' || iceState === 'closed' || connectionState === 'failed' || connectionState === 'closed') {
                    this.removeCall(peerId, `WebRTC ${connectionState}/${iceState}`, true, entry.call);
                }

                if (iceState === 'disconnected' || connectionState === 'disconnected') {
                    setTimeout(() => {
                        if (entry.closed) return;
                        const currentIce = pc.iceConnectionState || 'unknown';
                        const currentConnection = pc.connectionState || 'unknown';
                        const isConnected = currentIce === 'connected' || currentIce === 'completed' || currentConnection === 'connected';
                        if (!isConnected && (currentIce === 'disconnected' || currentConnection === 'disconnected')) {
                            this.removeCall(peerId, 'WebRTC disconnected', true, entry.call);
                        }
                    }, 7000);
                }
            };

            if (typeof pc.addEventListener === 'function') {
                pc.addEventListener('iceconnectionstatechange', updateState);
                pc.addEventListener('connectionstatechange', updateState);
                pc.addEventListener('icecandidateerror', event => {
                    this.warn('ICE candidate error.', {
                        peerId,
                        errorCode: event.errorCode,
                        errorText: event.errorText,
                        url: event.url
                    });
                });
            } else {
                pc.oniceconnectionstatechange = updateState;
                pc.onconnectionstatechange = updateState;
            }
            updateState();
        }

        removeCall(peerId, reason, markFailed, expectedCall = null) {
            const entry = this.calls.get(peerId);
            if (!entry) return;
            if (expectedCall && entry.call !== expectedCall) {
                this.log('Ignoring stale viewer call cleanup.', { peerId, reason });
                try { expectedCall.close(); } catch (e) { }
                return;
            }

            entry.closed = true;
            if (entry.timeoutId) clearTimeout(entry.timeoutId);
            this.calls.delete(peerId);
            if (markFailed) this.failedPeers.set(peerId, Date.now());
            try { entry.call.close(); } catch (e) { }
            this.log('Viewer call removed.', { peerId, reason, markFailed });
        }

        optimizeOpusSdp(sdp) {
            try {
                if (!sdp || typeof sdp !== 'string') return sdp;
                const opusMatch = sdp.match(/a=rtpmap:(\d+) opus\/48000/i);
                if (!opusMatch) return sdp;

                const opusPayload = opusMatch[1];
                const lines = sdp.split('\r\n');
                const optimized = lines.map(line => {
                    if (!line.startsWith('m=audio')) return line;
                    const parts = line.split(' ');
                    const header = parts.slice(0, 3);
                    const payloads = parts.slice(3).filter(p => p !== opusPayload);
                    return header.concat([opusPayload], payloads).join(' ');
                });

                const fmtp = `a=fmtp:${opusPayload} minptime=10;useinbandfec=1;usedtx=1;stereo=0;sprop-stereo=0;maxaveragebitrate=24000;maxplaybackrate=48000`;
                const fmtpIndex = optimized.findIndex(line => line.startsWith(`a=fmtp:${opusPayload}`));
                if (fmtpIndex >= 0) {
                    optimized[fmtpIndex] = fmtp;
                } else {
                    const rtpIndex = optimized.findIndex(line => line.startsWith(`a=rtpmap:${opusPayload}`));
                    if (rtpIndex >= 0) optimized.splice(rtpIndex + 1, 0, fmtp);
                }

                this.log('Applied Opus voice optimization to SDP.');
                return optimized.join('\r\n');
            } catch (err) {
                this.warn('SDP optimization failed; using original SDP.', err);
                return sdp;
            }
        }

        closeCalls(reason = 'cleanup') {
            Array.from(this.calls.keys()).forEach(peerId => this.removeCall(peerId, reason, false));
        }

        async stop(useBeacon = false, fromFailedStart = false) {
            const wasLive = this.isLive;
            this.isLive = false;
            this.isBusy = fromFailedStart ? false : this.isBusy;

            if (this.pollTimer) {
                clearInterval(this.pollTimer);
                this.pollTimer = null;
            }
            if (this.recoveryTimer) {
                clearTimeout(this.recoveryTimer);
                this.recoveryTimer = null;
            }

            this.closeCalls('commentary stop');
            this.destroyPeerOnly();

            if (this.localStream) {
                this.localStream.getTracks().forEach(track => {
                    try { track.stop(); } catch (err) { this.warn('Failed to stop local track.', err); }
                });
                this.localStream = null;
                this.log('Microphone tracks stopped.');
            }

            this.peerId = null;
            this.roomId = null;
            this.failedPeers.clear();
            this.setMicState('Off');
            this.setViewerCount(0);
            this.updateRoomText();
            if (!fromFailedStart) {
                this.setStatus('Commentary disconnected', 'idle');
            }
            this.setButtons();

            if (wasLive) {
                if (useBeacon && navigator.sendBeacon) {
                    const body = new URLSearchParams({ action: 'stop', match_id: MATCH_ID });
                    navigator.sendBeacon(COMMENTARY_API_URL, new Blob([body.toString()], {
                        type: 'application/x-www-form-urlencoded'
                    }));
                    this.log('Stop sent with sendBeacon.');
                } else {
                    try {
                        await this.postAction('stop');
                        this.log('Commentary room stopped.');
                    } catch (err) {
                        this.warn('Stop commentary API failed.', err);
                    }
                }
            }
        }

        destroyPeerOnly() {
            if (this.peer && !this.peer.destroyed) {
                try { this.peer.destroy(); } catch (err) { this.warn('Failed to destroy peer.', err); }
            }
            this.peer = null;
        }

        async getAction(action, extra = {}) {
            const params = new URLSearchParams({ action, match_id: MATCH_ID, ...extra });
            const response = await fetch(`${COMMENTARY_API_URL}?${params.toString()}`, {
                cache: 'no-store',
                credentials: 'same-origin'
            });
            return this.parseApiResponse(response);
        }

        async postAction(action, extra = {}) {
            const body = new URLSearchParams({ action, match_id: MATCH_ID, ...extra });
            const response = await fetch(COMMENTARY_API_URL, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                credentials: 'same-origin',
                body
            });
            return this.parseApiResponse(response);
        }

        async parseApiResponse(response) {
            const text = await response.text();
            let data = null;
            try {
                data = text ? JSON.parse(text) : {};
            } catch (err) {
                throw new Error(`Commentary API returned invalid JSON: ${text.slice(0, 160)}`);
            }

            if (!response.ok) {
                throw new Error(data.message || `Commentary API HTTP ${response.status}`);
            }
            return data;
        }

        describePeerError(err) {
            const type = err && err.type ? err.type : 'peer-error';
            const message = err && err.message ? err.message : 'PeerJS connection error.';
            return `PeerJS ${type}: ${message}`;
        }

        formatStartError(err) {
            if (!err) return 'Could not start commentary.';
            if (err.name === 'NotAllowedError' || err.name === 'PermissionDeniedError') {
                return 'Mic blocked. Allow microphone permission and try again.';
            }
            if (err.name === 'NotFoundError' || err.name === 'DevicesNotFoundError') {
                return 'No microphone found on this device.';
            }
            if (err.name === 'NotReadableError') {
                return 'Mic is busy in another app. Close it and try again.';
            }
            if (err.name === 'SecurityError') {
                return 'Mic blocked because this page is not in a secure context.';
            }
            return err.message || 'Could not start commentary.';
        }

        setStatus(text, state = 'idle') {
            const status = document.getElementById('commentaryStatusText');
            const card = document.getElementById('commentaryControlCard');
            const pill = document.getElementById('commentaryLivePill');
            if (status) status.innerText = text;
            if (!card || !pill) return;

            card.classList.remove('is-live', 'is-connecting', 'is-error');
            if (state === 'live') {
                card.classList.add('is-live');
                pill.innerText = 'LIVE';
            } else if (state === 'connecting') {
                card.classList.add('is-connecting');
                pill.innerText = 'CONNECTING';
            } else if (state === 'error') {
                card.classList.add('is-error');
                pill.innerText = 'CHECK';
            } else {
                pill.innerText = 'STANDBY';
            }
            this.log('UI status:', text);
        }

        setButtons() {
            const toggleBtn = document.getElementById('commentaryToggleBtn');
            if (!toggleBtn) return;

            toggleBtn.disabled = this.isBusy;
            toggleBtn.setAttribute('aria-pressed', this.isLive ? 'true' : 'false');

            if (this.isBusy) {
                const label = this.busyAction === 'stop' ? 'Stopping Commentary' : 'Starting Commentary';
                toggleBtn.className = 'btn btn-warning fw-bold';
                toggleBtn.innerHTML = `<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>${label}`;
                return;
            }

            if (this.isLive) {
                toggleBtn.className = 'btn btn-outline-danger fw-bold';
                toggleBtn.innerHTML = '<i class="fas fa-microphone-slash me-1"></i>Stop Commentary';
                return;
            }

            toggleBtn.className = 'btn btn-success fw-bold';
            toggleBtn.innerHTML = '<i class="fas fa-microphone me-1"></i>Start Live Commentary';
        }

        setMicState(text) {
            const el = document.getElementById('commentaryMicState');
            if (el) el.innerText = text;
        }

        setViewerCount(count) {
            const el = document.getElementById('commentaryViewerCount');
            if (el) el.innerText = String(count);
        }

        updateRoomText(viewerCount = null) {
            const text = document.getElementById('commentaryRoomText');
            if (!text) return;
            if (this.roomId) {
                const viewerText = viewerCount === null ? '' : ` | viewers: ${viewerCount}`;
                text.innerText = `Private room: ${this.roomId.slice(0, 12)}...${viewerText}`;
            } else {
                text.innerText = 'Click start and allow microphone permission.';
            }
        }
    }

    const liveCommentaryBroadcaster = new LiveCommentaryBroadcaster();
    window.liveCommentaryBroadcaster = liveCommentaryBroadcaster;

    // Initial Load
    fetchData();
    setInterval(fetchData, 3000); // Poll every 3s to keep sync

    function fetchData() {
        fetch(`../../live_stream/get_live_data.php?id=${MATCH_ID}&t=${new Date().getTime()}`)
            .then(r => r.json())
            .then(data => {
                if (data && data.success) {
                    // Check for innings change to refresh squads
                    if (data.score.inning_number != currentInningNum) {
                        location.reload();
                        return;
                    }
                    currentData = data;
                    updateUI(data);
                }
            })
            .catch(err => console.error("Sync Error:", err));
    }

    function getBallDisplay(ball) {
        const extraType = (ball.extra_type || '').toLowerCase();
        const runs = parseInt(ball.runs_scored || 0);
        const extraRuns = parseInt(ball.extra_runs || 0);
        const hasWicket = !!ball.wicket_type;
        let text = runs === 0 ? '•' : String(runs);
        let bg = 'bg-light text-muted';

        if (extraType === 'wide') {
            const completedRuns = Math.max(0, extraRuns - 1);
            text = completedRuns > 0 ? `WD+${completedRuns}` : 'WD';
            if (hasWicket) text += '+W';
            bg = 'bg-warning text-dark border-warning';
        } else if (extraType === 'no ball') {
            text = runs > 0 ? `NB+${runs}` : 'NB';
            if (hasWicket) text += '+W';
            bg = 'bg-warning text-dark border-warning';
        } else if (extraType === 'leg bye') {
            text = extraRuns > 0 ? `LB+${extraRuns}` : 'LB';
            if (hasWicket) text += '+W';
            bg = 'bg-info text-white border-info';
        } else if (extraType === 'bye') {
            if (runs > 0 && extraRuns > 0) {
                text = `${runs}+TB${extraRuns}`;
            } else {
                text = extraRuns > 0 ? `TB+${extraRuns}` : 'TB';
            }
            if (hasWicket) text += '+W';
            bg = 'bg-primary text-white border-primary';
        } else if (hasWicket) {
            text = 'W';
            bg = 'bg-danger text-white border-danger';
        } else if (runs === 4) {
            text = '4';
            bg = 'bg-primary text-white border-primary';
        } else if (runs === 6) {
            text = '6';
            bg = 'bg-success text-white border-success';
        }

        return {
            text,
            bg,
            compound: text.length > 2
        };
    }

    function updateUI(data) {
        const superOver2ndBtn = document.getElementById('superOver2ndBtn');
        const superOverBtn = document.getElementById('superOverBtn');
        const s = data.score;
        const sc = data.scorecard;

        // Reset display states
        superOverBtn.style.display = 'none';
        superOver2ndBtn.style.display = 'none';
        const start2ndBtn = document.getElementById('startSecondInningsBtn');
        start2ndBtn.style.display = 'none';

        // 1st Innings -> 2nd Innings transition (Persistent Visibility)
        if (s.inning_number <= 2) {
            start2ndBtn.style.display = 'block';
            // Only clickable during Inning 1 break
            start2ndBtn.disabled = !(s.inning_number == 1 && s.is_break);
        }

        // Super Over Button Visibility Logic (After 2nd Innings Tie)
        const is2ndInningOver = (s.inning_number == 2 && (s.is_finished || s.wickets >= 10 || parseFloat(s.overs) >= s.total_overs));

        if (is2ndInningOver) {
            const inn1 = sc.find(i => i.inning_number == 1);
            if (inn1 && parseInt(s.runs) > 0 && parseInt(s.runs) === parseInt(inn1.runs)) {
                superOverBtn.style.display = 'block';
            }
        } else if (s.inning_number == 3) {
            // During Super Over 1st Innings, show "Start SO 2nd Innings" button
            superOver2ndBtn.style.display = 'block';
            if (s.is_finished || s.is_break) {
                superOver2ndBtn.disabled = false;
                superOver2ndBtn.classList.remove('btn-outline-dark');
                superOver2ndBtn.classList.add('btn-dark');
            } else {
                superOver2ndBtn.disabled = true;
                superOver2ndBtn.classList.add('btn-outline-dark');
                superOver2ndBtn.classList.remove('btn-dark');
            }
        }

        // 1. Score Header
        const m = data.match_info;
        document.getElementById('displayScore').innerHTML = `${s.runs} <span class="text-danger">/${s.wickets}</span>`;
        // Overs Format: Current / Total
        document.getElementById('displayOvers').innerText = `${s.overs} / ${s.total_overs}`;

        // 1b. Target Display Update
        const targetDisplay = document.getElementById('targetDisplay');
        if (s.target > 0) {
            targetDisplay.style.display = 'block';
            document.getElementById('displayTarget').innerText = s.target;
            document.getElementById('reqRuns').innerText = s.required_runs;
            document.getElementById('reqBalls').innerText = s.balls_remaining;
        } else {
            targetDisplay.style.display = 'none';
        }

        // Update Team Names in Display
        document.getElementById('battingTeamDisplay').innerText = m.batting_team_name;
        document.getElementById('bowlingTeamDisplay').innerText = m.bowling_team_name;

        // 2. Batting Section
        const p = data.current_players;

        // Striker
        if (p.striker && p.striker.id > 0) {
            const sStats = p.striker.match_stats || { runs_scored: 0, balls_faced: 0, fours: 0, sixes: 0, strike_rate: 0 };
            document.getElementById('displayStriker').innerText = p.striker.name || ('Player ' + p.striker.id);
            document.getElementById('strRuns').innerText = sStats.runs_scored || 0;
            document.getElementById('strBalls').innerText = sStats.balls_faced || 0;
            document.getElementById('str4s').innerText = sStats.fours || 0;
            document.getElementById('str6s').innerText = sStats.sixes || 0;
            document.getElementById('strSR').innerText = parseFloat(sStats.strike_rate || 0).toFixed(1);
        } else {
            document.getElementById('displayStriker').innerHTML = '<span class="text-muted fst-italic">Select Striker</span>';
        }

        // Non-Striker
        if (p.non_striker && p.non_striker.id > 0) {
            const nsStats = p.non_striker.match_stats || { runs_scored: 0, balls_faced: 0, fours: 0, sixes: 0, strike_rate: 0 };
            document.getElementById('displayNonStriker').innerText = p.non_striker.name || ('Player ' + p.non_striker.id);
            document.getElementById('nonStrRuns').innerText = nsStats.runs_scored || 0;
            document.getElementById('nonStrBalls').innerText = nsStats.balls_faced || 0;
            document.getElementById('nonStr4s').innerText = nsStats.fours || 0;
            document.getElementById('nonStr6s').innerText = nsStats.sixes || 0;
            document.getElementById('nonStrSR').innerText = parseFloat(nsStats.strike_rate || 0).toFixed(1);
        } else {
            document.getElementById('displayNonStriker').innerHTML = '<span class="text-muted fst-italic">Select Non-Striker</span>';
        }

        // Filter Player Lists
        filterPlayerList('striker', p.non_striker ? p.non_striker.id : 0);
        filterPlayerList('non_striker', p.striker ? p.striker.id : 0);

        // 3. Bowling Section
        if (p.bowler && p.bowler.id > 0) {
            const bStats = p.bowler.match_stats || { overs_bowled: '0.0', runs_conceded: 0, wickets_taken: 0 };
            document.getElementById('displayBowler').innerText = p.bowler.name;
            document.getElementById('bowlOvers').innerText = bStats.overs_bowled || '0.0';
            document.getElementById('bowlRuns').innerText = bStats.runs_conceded || 0;
            document.getElementById('bowlWickets').innerText = bStats.wickets_taken || 0;
        } else {
            document.getElementById('displayBowler').innerHTML = '<span class="text-muted fst-italic">Select Bowler</span>';
        }

        // 3.5 Sync Squad Modals
        syncSquadsUI(data.squads);

        // Filter Player Lists
        filterPlayerList('striker', p.non_striker ? p.non_striker.id : 0);
        filterPlayerList('non_striker', p.striker ? p.striker.id : 0);

        // Filter Bowler List (Last over bowler)
        if (data.last_over_bowler_id) {
            filterBowlerList(data.last_over_bowler_id);
        }

        // 4. Current Over Bubbles
        const bubbles = document.getElementById('currentOverBubbles');
        bubbles.innerHTML = '';

        // Reset "This Over" display if over is complete and a new bowler has been selected
        let overBalls = data.current_over || [];
        const currentBowler = p.bowler ? p.bowler.id : null;
        if (overBalls.length >= 6 && currentBowler) {
            // Check if the balls in the current_over array belong to the current bowler
            // If they belong to someone else, it means the over just finished and we picked a new bowler
            const lastBallBowlerId = overBalls[overBalls.length - 1].bowler_id;
            if (lastBallBowlerId != currentBowler) {
                overBalls = [];
            }
        }

        let ballCount = 0;
        if (overBalls.length > 0) {
            overBalls.forEach(ball => {
                const display = getBallDisplay(ball);

                const el = document.createElement('div');
                el.className = `current-over-ball border d-flex align-items-center justify-content-center fw-bold ${display.bg} ${display.compound ? 'current-over-ball-compound' : ''}`;
                el.innerText = display.text;
                bubbles.appendChild(el);

                if (ball.extra_type !== 'wide' && ball.extra_type !== 'no ball') {
                    ballCount++;
                }
            });
        }

        // Fill remaining slots up to 6 legal balls
        for (let i = ballCount; i < 6; i++) {
            const el = document.createElement('div');
            el.className = "current-over-ball bg-light border d-flex align-items-center justify-content-center text-muted";
            el.innerText = '-';
            bubbles.appendChild(el);
        }

        // 5. Innings Control Buttons State (End Innings)
        const endBtn = document.getElementById('endInningsBtn');
        const isBreak = s.is_break;
        const inningNum = s.inning_number;

        // "End Inning" button should be enabled ONLY during active play of the 1st innings of each phase
        // Phase 1 (Normal Match 1st Innings) = Inning 1
        // Phase 2 (Super Over 1st Innings) = Inning 3
        const isInningPhase1 = (parseInt(inningNum) === 1 || parseInt(inningNum) === 3);
        const isLocked = (s.is_break == 1 || s.is_finished == 1 || data.match_info.status === 'completed');

        endBtn.disabled = (!isInningPhase1 || isLocked);

        // "Match Completed" button management - Always on until match is fully completed
        const matchBtn = document.getElementById('endMatchBtn');
        if (matchBtn) {
            const completed = (data.match_info.status === 'completed');
            matchBtn.disabled = (completed || isEndingMatch);
            if (completed && !isEndingMatch) {
                matchBtn.innerHTML = '<i class="fas fa-check-circle me-1"></i>Match Completed';
            }
        }

        // Disable all scoring controls if in break, match completed, overs completed, or PAUSED
        const isMatchCompleted = (data.match_info.status === 'completed');
        const isMatchFinished = data.score.is_finished;
        const isOversCompleted = (parseFloat(s.overs) >= parseFloat(s.total_overs));
        const isPaused = data.match_info.is_paused == 1;
        const controlsDisabled = isBreak || isMatchCompleted || isMatchFinished || isOversCompleted || isPaused;

        // Update Pause Button state
        const pauseBtn = document.getElementById('pauseMatchBtn');
        if (isPaused) {
            pauseBtn.innerHTML = '<i class="fas fa-play me-1"></i>Resume Match';
            pauseBtn.classList.remove('btn-warning');
            pauseBtn.classList.add('btn-success');
        } else {
            pauseBtn.innerHTML = '<i class="fas fa-pause me-1"></i>Pause Match';
            pauseBtn.classList.remove('btn-success');
            pauseBtn.classList.add('btn-warning');
        }
        // Pause button should be clickable unless match is fully over
        pauseBtn.disabled = isMatchCompleted;

        document.querySelectorAll('.scoring-btn').forEach(btn => {
            btn.disabled = controlsDisabled;
        });

        // Also disable player/bowler change buttons (Menu Options is managed separately below)
        document.querySelectorAll('[data-bs-toggle="modal"]').forEach(btn => {
            if (btn.id === 'menuOptionsBtn') return;
            btn.disabled = controlsDisabled;
        });

        // Overlay Restoration (STOP Button & Menu Options lock)
        const activeOType = (data.match_info && data.match_info.overlay_type) ? data.match_info.overlay_type : '';
        const isMenuOverlayActive = MENU_OVERLAY_TYPES.includes(activeOType);

        syncMenuOptionsControls({ inningNum, controlsDisabled, activeOType });

        const overlayCtrl = document.getElementById('overlayControl');
        if (overlayCtrl) {
            if (isMenuOverlayActive) {
                document.getElementById('activeOverlayName').innerText = OVERLAY_DISPLAY_NAMES[activeOType] || 'Overlay';
                overlayCtrl.style.display = 'block';
            } else {
                overlayCtrl.style.display = 'none';
            }
        }
    }

    function syncMenuOptionsControls({ inningNum, controlsDisabled, activeOType }) {
        const isMenuOverlayActive = Boolean(activeOType && MENU_OVERLAY_TYPES.includes(activeOType));
        const isSuperOver = parseInt(inningNum, 10) >= 3;
        const disableMenuBtn = isSuperOver || controlsDisabled || isMenuOverlayActive || isOverlayRequestPending;

        const menuBtn = document.getElementById('menuOptionsBtn');
        if (menuBtn) {
            menuBtn.disabled = disableMenuBtn;
            menuBtn.style.pointerEvents = disableMenuBtn ? 'none' : 'auto';
            menuBtn.style.opacity = disableMenuBtn ? '0.6' : '1';
            menuBtn.setAttribute('aria-disabled', disableMenuBtn ? 'true' : 'false');

            if (isSuperOver) {
                menuBtn.title = "Menu options are disabled in Super Over";
            } else if (isMenuOverlayActive) {
                menuBtn.title = "Stop the active overlay before using Menu Options";
            } else if (controlsDisabled) {
                menuBtn.title = "Menu options are disabled while scoring is paused or locked";
            } else {
                menuBtn.title = "";
            }
        }

        document.querySelectorAll('#menuOptionsModal .overlay-btn').forEach(btn => {
            if (isMenuOverlayActive || isOverlayRequestPending) {
                btn.disabled = true;
            } else if (btn.id === 'targetOverlayBtn') {
                btn.disabled = controlsDisabled || (inningNum != 2);
            } else if (btn.id === 'projectedScoreBtn') {
                btn.disabled = controlsDisabled || (inningNum != 1);
            } else if (btn.classList.contains('scoring-btn')) {
                btn.disabled = controlsDisabled;
            } else {
                btn.disabled = false;
            }
        });
    }

    function syncSquadsUI(squads) {
        if (!squads) return;

        // Determine which squad is batting and which is bowling
        const battingTeamId = currentData.score.batting_team_id; // Added later or check innings data
        // But get_live_data returns team1 and team2 squads. 
        // We can just iterate over all buttons in all 3 player modals and update them.

        const allSquadPlayers = [...squads.team1, ...squads.team2];
        const playerStatusMap = {};
        allSquadPlayers.forEach(p => {
            playerStatusMap[p.id] = { isOut: (p.is_out == 1), name: p.name };
        });

        // Update Batting Modals (Striker & Non-Striker)
        document.querySelectorAll('.player-option').forEach(btn => {
            const pid = btn.dataset.playerId;
            const status = playerStatusMap[pid];
            if (status) {
                btn.dataset.isOut = status.isOut ? '1' : '0';
                if (status.isOut) {
                    btn.classList.add('bg-light', 'text-muted', 'opacity-50');
                    btn.disabled = true;
                    if (!btn.querySelector('small')) {
                        btn.querySelector('.fw-bold').innerHTML += ' <small>(Out)</small>';
                    }
                } else {
                    btn.classList.remove('bg-light', 'text-muted', 'opacity-50');
                    btn.disabled = false;
                    const small = btn.querySelector('small');
                    if (small && small.innerText.includes('(Out)')) small.remove();
                }
            }
        });
    }

    function filterPlayerList(type, excludeId) {
        // Find modal for type
        let modalId = type === 'striker' ? '#strikerModal' : '#nonStrikerModal';
        let items = document.querySelectorAll(`${modalId} .player-option`);

        // Get current striker/non-striker from global data
        const strikerId = currentData && currentData.current_players.striker ? currentData.current_players.striker.id : null;
        const nonStrikerId = currentData && currentData.current_players.non_striker ? currentData.current_players.non_striker.id : null;

        items.forEach(item => {
            const pId = item.dataset.playerId;
            const isOut = item.dataset.isOut === '1';

            // Hide if player is OUT, or if player is already selected for the OTHER slot
            if (isOut) {
                item.classList.add('d-none');
            } else if (pId == excludeId) {
                item.classList.add('d-none');
            } else if (type === 'striker' && pId == nonStrikerId) {
                item.classList.add('d-none');
            } else if (type === 'non_striker' && pId == strikerId) {
                item.classList.add('d-none');
            } else {
                item.classList.remove('d-none');
            }
        });
    }

    function filterBowlerList(excludeId) {
        let items = document.querySelectorAll('#bowlerModal .bowler-option');
        items.forEach(item => {
            if (item.dataset.playerId == excludeId) {
                item.classList.add('d-none');
            } else {
                item.classList.remove('d-none');
            }
        });
    }

    function updatePlayer(type, playerId) {
        if (!currentData || !currentData.current_players) return;

        // Prevent selecting same player for both roles
        const strikerId = currentData.current_players.striker ? currentData.current_players.striker.id : null;
        const nonStrikerId = currentData.current_players.non_striker ? currentData.current_players.non_striker.id : null;

        if (type === 'striker' && playerId == nonStrikerId) {
            alert("Player is already Non-Striker!");
            return;
        }
        if (type === 'non_striker' && playerId == strikerId) {
            alert("Player is already Striker!");
            return;
        }

        if (!playerId || playerId == 0 || playerId == "undefined") {
            console.warn("Attempted to update player with invalid ID", { type, playerId });
            return;
        }

        const formData = new FormData();
        formData.append('action', 'update_player');
        formData.append('type', type);
        formData.append('player_id', playerId);

        sendRequest(formData, () => {
            closeModals();
        });
    }

    function swapBatters() {
        if (!confirm("Swap Striker and Non-Striker?")) return;
        const formData = new FormData();
        formData.append('action', 'swap_batters');
        sendRequest(formData);
    }

    function togglePause() {
        const isCurrentlyPaused = currentData && currentData.match_info && currentData.match_info.is_paused == 1;
        const action = isCurrentlyPaused ? 'resume_match' : 'pause_match';
        const msg = isCurrentlyPaused ? "Resume match scoring?" : "Pause match? This will display a 'Time Break' overlay.";

        if (!confirm(msg)) return;

        const formData = new FormData();
        formData.append('action', action);
        sendRequest(formData);
    }

    function endInnings() {
        if (!confirm("Are you sure you want to END the current innings?")) return;
        const formData = new FormData();
        formData.append('action', 'end_innings');
        sendRequest(formData, (data) => {
            const payload = (data && data.data) ? data.data : {};
            const finalScore = payload.final_score ?? (currentData && currentData.score ? currentData.score.runs : 0);
            const finalWickets = payload.wickets ?? (currentData && currentData.score ? currentData.score.wickets : 0);
            alert("Innings Ended! Final Score: " + finalScore + "/" + finalWickets);
            fetchData();
        });
    }

    function startSecondInnings() {
        if (!confirm("Start 2nd Innings now? Teams have been swapped.")) return;
        const btn = document.getElementById('startSecondInningsBtn');
        const origHtml = btn ? btn.innerHTML : '';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i> Starting...';
        }
        const formData = new FormData();
        formData.append('action', 'start_second_innings');
        sendRequest(formData, (data) => {
            const extra = (data && data.data && data.data.next_match_notified && data.data.next_match_label)
                ? `\nNotification sent to next match teams (${data.data.next_match_label}).`
                : '';
            alert("2nd Innings Started!" + extra);
            location.reload();
        }, () => {
            if (btn) {
                btn.innerHTML = origHtml;
            }
        });
    }

    function stopMatch() {
        if (!confirm("Stop match and move to Upcoming?")) return;
        const formData = new FormData();
        formData.append('action', 'stop_match');
        sendRequest(formData, () => {
            window.location.href = '../../NavBarList/matches.php';
        });
    }

    function validatePlayers() {
        if (!currentData || !currentData.current_players) return false;
        const p = currentData.current_players;
        if (!p.striker || !p.striker.id || p.striker.id == 0) {
            alert("Select Striker");
            return false;
        }
        if (!p.non_striker || !p.non_striker.id || p.non_striker.id == 0) {
            alert("Select Non-Striker");
            return false;
        }
        if (!p.bowler || !p.bowler.id || p.bowler.id == 0) {
            alert("Select Bowler");
            return false;
        }
        return true;
    }

    function addRuns(runs) {
        if (!validatePlayers()) return;
        const formData = new FormData();
        formData.append('action', 'score_update');
        formData.append('runs', runs);
        formData.append('is_wicket', 'false');
        sendRequest(formData);
    }

    function shortExtraLabel(type) {
        if (type === 'wide') return 'WD';
        if (type === 'no ball') return 'NB';
        if (type === 'leg bye') return 'LB';
        if (type === 'bye') return 'TB';
        return 'Extra';
    }

    function normalizeExtraType(type) {
        const clean = String(type || '').toLowerCase().trim();
        if (clean === 'wide') return 'wide';
        if (clean === 'no ball') return 'no ball';
        if (clean === 'leg bye') return 'leg bye';
        if (clean === 'bye' || clean === 'throw bye') return 'bye';
        return 'wide';
    }

    let pendingThrowByeRuns = 1;
    let pendingThrowByeBatterRuns = 0;

    function resetPendingExtra() {
        pendingExtraType = null;
        pendingThrowByeRuns = 1;
        pendingThrowByeBatterRuns = 0;
    }

    function updateThrowByeUI() {
        document.querySelectorAll('#extraModal .throw-bye-run-btn').forEach((btn) => {
            const val = parseInt(btn.dataset.runs || '0', 10);
            const active = val === pendingThrowByeRuns;
            btn.classList.toggle('btn-primary', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('btn-light', !active);
        });

        document.querySelectorAll('#extraModal .throw-bye-batter-btn').forEach((btn) => {
            const val = parseInt(btn.dataset.runs || '0', 10);
            const active = val === pendingThrowByeBatterRuns;
            btn.classList.toggle('btn-dark', active);
            btn.classList.toggle('text-white', active);
            btn.classList.toggle('btn-light', !active);
        });

        const total = pendingThrowByeBatterRuns + pendingThrowByeRuns;
        const unit = total === 1 ? 'Run' : 'Runs';
        const summary = document.getElementById('throwByeSummary');
        const confirmBtn = document.getElementById('confirmThrowByeBtn');
        if (summary) {
            summary.innerText = `Batter: ${pendingThrowByeBatterRuns} + Throw Bye: ${pendingThrowByeRuns} = Total: ${total} ${unit}`;
        }
        if (confirmBtn) {
            confirmBtn.innerText = `Apply Throw Bye (${total} ${unit})`;
        }
    }

    function selectThrowByeRuns(runs) {
        pendingThrowByeRuns = Math.max(1, parseInt(runs || '1', 10));
        updateThrowByeUI();
    }

    function selectThrowByeBatterRuns(runs) {
        pendingThrowByeBatterRuns = Math.max(0, parseInt(runs || '0', 10));
        updateThrowByeUI();
    }

    function openExtraOverlay(type) {
        if (!validatePlayers()) return;
        pendingExtraType = normalizeExtraType(type);
        pendingRunOutRuns = 0;

        const titleMap = {
            'wide': 'WD Details',
            'no ball': 'NB Details',
            'leg bye': 'Leg Bye Details',
            'bye': 'Throw Bye Details'
        };
        const labelMap = {
            'wide': 'Runs completed',
            'no ball': 'Batter runs',
            'leg bye': 'Leg Bye runs',
            'bye': 'Throw Bye runs'
        };

        document.getElementById('extraModalTitle').innerText = titleMap[pendingExtraType] || 'Extra Runs';
        document.getElementById('extraRunsLabel').innerText = labelMap[pendingExtraType] || 'Runs';

        const isThrowBye = pendingExtraType === 'bye';
        const stdSection = document.getElementById('extraStandardRunsSection');
        const tbSection = document.getElementById('extraThrowByeSection');
        if (stdSection) stdSection.style.display = isThrowBye ? 'none' : 'block';
        if (tbSection) tbSection.style.display = isThrowBye ? 'block' : 'none';

        if (isThrowBye) {
            pendingThrowByeRuns = 1;
            pendingThrowByeBatterRuns = 0;
            updateThrowByeUI();
        }

        const zeroBtn = document.getElementById('extraZeroBtn');
        if (zeroBtn) {
            const isLegBye = pendingExtraType === 'leg bye';
            zeroBtn.disabled = isLegBye;
            zeroBtn.classList.toggle('opacity-50', isLegBye);
        }

        document.querySelectorAll('#extraModal .extra-type-switch').forEach((btn) => {
            const isCurrent = btn.dataset.extraType === pendingExtraType;
            btn.classList.toggle('active', isCurrent);
            btn.setAttribute('aria-pressed', isCurrent ? 'true' : 'false');
        });

        bootstrap.Modal.getOrCreateInstance(document.getElementById('extraModal')).show();
    }

    function scoreExtraRuns(runs) {
        if (!pendingExtraType) return;
        if ((pendingExtraType === 'leg bye' || pendingExtraType === 'bye') && runs <= 0) return;
        addExtra(pendingExtraType, runs);
    }

    function submitThrowBye() {
        if (pendingExtraType !== 'bye' || pendingThrowByeRuns <= 0) return;
        addExtra('bye', pendingThrowByeRuns, pendingThrowByeBatterRuns);
    }

    function addExtra(type, runs = 0, batterRuns = 0) {
        if (!validatePlayers()) return;
        const formData = new FormData();
        formData.append('action', 'score_update');
        formData.append('is_wicket', 'false');
        formData.append('extra_type', type);
        if (type === 'bye') {
            formData.append('runs', batterRuns);
            formData.append('batter_runs', batterRuns);
            formData.append('throw_bye_runs', runs);
        } else {
            formData.append('runs', runs);
        }
        sendRequest(formData, () => {
            closeModals();
            resetPendingExtra();
        });
    }

    function openWicketModal() {
        if (!validatePlayers()) return;
        pendingWicketType = null;
        pendingWicketPlayerId = null;
        pendingRunOutRuns = 0;
        resetPendingExtra();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('wicketModal')).show();
    }

    function openExtraWicketModal() {
        if (!validatePlayers() || !pendingExtraType) return;
        pendingWicketType = null;
        pendingWicketPlayerId = null;
        pendingRunOutRuns = 0;

        const extraModal = bootstrap.Modal.getInstance(document.getElementById('extraModal'));
        if (extraModal) extraModal.hide();
        bootstrap.Modal.getOrCreateInstance(document.getElementById('wicketModal')).show();
    }

    // Wicket Handling
    function initWicket(type) {
        if (!validatePlayers()) return;
        pendingWicketType = type;

        // 1. Hide Wicket Choice Modal
        const wModal = bootstrap.Modal.getInstance(document.getElementById('wicketModal'));
        if (wModal) wModal.hide();

        // 2. Specialized Flow
        if (type === 'run out') {
            // Need to know who is out: Striker or Non-Striker?
            const container = document.getElementById('runOutOptions');
            const p = currentData.current_players;
            container.innerHTML = '';

            if (p.striker) {
                container.innerHTML += `<button class="btn btn-outline-danger py-3 fw-bold" onclick="selectRunOutPlayer(${p.striker.id}, '${p.striker.name.replace(/'/g, "\\'")}')">${p.striker.name} (Striker)</button>`;
            }
            if (p.non_striker) {
                container.innerHTML += `<button class="btn btn-outline-danger py-3 fw-bold" onclick="selectRunOutPlayer(${p.non_striker.id}, '${p.non_striker.name.replace(/'/g, "\\'")}')">${p.non_striker.name} (Non-Striker)</button>`;
            }

            new bootstrap.Modal(document.getElementById('runOutPlayerModal')).show();
        } else if (['caught', 'stumped'].includes(type)) {
            // Need Fielder
            new bootstrap.Modal(document.getElementById('fielderModal')).show();
        } else {
            // Direct Wicket (Bowled, LBW, Hit Wicket)
            addWicket(type);
        }
    }

    // Capture who was run out
    function selectRunOutPlayer(playerId, playerName) {
        pendingWicketPlayerId = playerId;
        bootstrap.Modal.getInstance(document.getElementById('runOutPlayerModal')).hide();
        // Now ask for runs before run-out
        new bootstrap.Modal(document.getElementById('runOutRunsModal')).show();
    }

    function selectRunOutRuns(runs) {
        pendingRunOutRuns = runs;
        bootstrap.Modal.getInstance(document.getElementById('runOutRunsModal')).hide();
        // Finally ask for fielder
        new bootstrap.Modal(document.getElementById('fielderModal')).show();
    }

    function selectFielder(fielderId) {
        if (pendingWicketType) {
            addWicket(pendingWicketType, fielderId, pendingWicketPlayerId);
        }
    }

    function addWicket(type, fielderId = null, wicketPlayerId = null) {
        const formData = new FormData();
        formData.append('action', 'score_update');
        formData.append('runs', pendingRunOutRuns); // Allocation of runs for run-out
        formData.append('is_wicket', 'true');
        formData.append('wicket_type', type);
        if (pendingExtraType) formData.append('extra_type', pendingExtraType);
        if (pendingExtraType === 'bye') {
            const batRuns = pendingRunOutRuns > 0 ? pendingRunOutRuns : pendingThrowByeBatterRuns;
            formData.append('batter_runs', batRuns);
            formData.append('throw_bye_runs', pendingThrowByeRuns);
        }
        if (fielderId) formData.append('fielder_id', fielderId);
        if (wicketPlayerId) formData.append('wicket_player_id', wicketPlayerId);

        sendRequest(formData, () => {
            closeModals();
            pendingWicketType = null;
            pendingWicketPlayerId = null;
            pendingRunOutRuns = 0;
            resetPendingExtra();
        });
    }

    function performUndo() {
        if (!confirm("Undo last action?")) return;
        const formData = new FormData();
        formData.append('action', 'undo');
        sendRequest(formData);
    }

    function endMatch() {
        if (isEndingMatch) return;
        if (!confirm("Are you sure you want to END the match? This cannot be undone.")) return;

        setEndMatchLoading(true);

        const formData = new FormData();
        formData.append('action', 'end_match');
        let shouldResetButton = true;

        sendRequest(formData, (resp) => {
            shouldResetButton = false;
            const msg = (resp && resp.data && resp.data.already_completed)
                ? 'Match was already completed.'
                : 'Match Ended!';
            alert(msg);
            window.location.href = '../../view_match_summary.php?id=' + MATCH_ID;
        }, () => {
            if (shouldResetButton) {
                setEndMatchLoading(false);
            }
        });
    }

    function setEndMatchLoading(isLoading) {
        isEndingMatch = isLoading;
        const button = document.getElementById('endMatchBtn');
        if (!button) return;

        button.disabled = isLoading;
        button.innerHTML = isLoading
            ? '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Completing...'
            : 'Match Completed';
    }

    function startSuperOver() {
        if (!confirm("Start Super Over? This will reset players for a 1-over tie-break.")) return;
        const formData = new FormData();
        formData.append('action', 'start_super_over');
        sendRequest(formData, () => {
            alert('Super Over Initiated!');
            location.reload();
        });
    }

    function startSuperOver2nd() {
        if (!confirm("Start Super Over 2nd Innings? Teams will be swapped.")) return;
        const formData = new FormData();
        formData.append('action', 'start_super_over_2nd');
        sendRequest(formData, () => {
            alert('Super Over 2nd Innings Started!');
            location.reload();
        });
    }

    function syncOverlayStateFromCurrentData() {
        if (!currentData || !currentData.score || !currentData.match_info) return;
        const s = currentData.score;
        const isBreak = s.is_break;
        const isMatchCompleted = (currentData.match_info.status === 'completed');
        const isMatchFinished = s.is_finished;
        const isOversCompleted = (parseFloat(s.overs) >= parseFloat(s.total_overs));
        const isPaused = currentData.match_info.is_paused == 1;
        const controlsDisabled = isBreak || isMatchCompleted || isMatchFinished || isOversCompleted || isPaused;
        syncMenuOptionsControls({
            inningNum: s.inning_number,
            controlsDisabled,
            activeOType: currentData.match_info.overlay_type || ''
        });
    }

    function setOverlayControlButtonsBusy(busy) {
        const stopBtn = document.getElementById('stopOverlayBtn');
        if (stopBtn) stopBtn.disabled = busy;
    }

    function triggerOverlay(type) {
        const currentOverlay = (currentData && currentData.match_info && currentData.match_info.overlay_type)
            ? currentData.match_info.overlay_type
            : '';
        if (isOverlayRequestPending || MENU_OVERLAY_TYPES.includes(currentOverlay)) {
            return;
        }

        isOverlayRequestPending = true;
        syncOverlayStateFromCurrentData();

        const formData = new FormData();
        formData.append('action', 'trigger_overlay');
        formData.append('overlay_type', type);
        sendRequest(formData, () => {
            if (currentData && currentData.match_info) {
                currentData.match_info.overlay_type = type;
            }
            closeModals();
            // Show stop control for certain overlays
            if (MENU_OVERLAY_TYPES.includes(type)) {
                document.getElementById('activeOverlayName').innerText = OVERLAY_DISPLAY_NAMES[type] || 'Overlay';
                document.getElementById('overlayControl').style.display = 'block';
            } else {
                alert(type.charAt(0).toUpperCase() + type.slice(1) + ' overlay triggered!');
            }
        }, () => {
            isOverlayRequestPending = false;
            syncOverlayStateFromCurrentData();
        });
    }

    function stopOverlay() {
        if (isOverlayRequestPending) return;
        isOverlayRequestPending = true;
        setOverlayControlButtonsBusy(true);

        const formData = new FormData();
        formData.append('action', 'trigger_overlay');
        formData.append('overlay_type', 'clear');
        sendRequest(formData, () => {
            if (currentData && currentData.match_info) {
                currentData.match_info.overlay_type = 'clear';
            }
            document.getElementById('overlayControl').style.display = 'none';
        }, () => {
            isOverlayRequestPending = false;
            setOverlayControlButtonsBusy(false);
            syncOverlayStateFromCurrentData();
        });
    }

    function closeModals() {
        var modals = document.querySelectorAll('.modal');
        modals.forEach(modal => {
            var bsModal = bootstrap.Modal.getInstance(modal);
            if (bsModal) bsModal.hide();
        });
    }

    // Add listeners to filter lists when modals are shown
    document.addEventListener('DOMContentLoaded', function () {
        const sModal = document.getElementById('strikerModal');
        const nsModal = document.getElementById('nonStrikerModal');
        const bModal = document.getElementById('bowlerModal');

        if (sModal) {
            sModal.addEventListener('show.bs.modal', function () {
                const nsId = currentData && currentData.current_players.non_striker ? currentData.current_players.non_striker.id : null;
                filterPlayerList('striker', nsId);
            });
        }
        if (nsModal) {
            nsModal.addEventListener('show.bs.modal', function () {
                const sId = currentData && currentData.current_players.striker ? currentData.current_players.striker.id : null;
                filterPlayerList('non_striker', sId);
            });
        }
        if (bModal) {
            bModal.addEventListener('show.bs.modal', function () {
                filterBowlerList(currentData ? currentData.last_over_bowler_id : null);
            });
        }
        const mModal = document.getElementById('menuOptionsModal');
        if (mModal) {
            mModal.addEventListener('show.bs.modal', function (e) {
                const activeOType = (currentData && currentData.match_info && currentData.match_info.overlay_type)
                    ? currentData.match_info.overlay_type
                    : '';
                if (isOverlayRequestPending || MENU_OVERLAY_TYPES.includes(activeOType)) {
                    e.preventDefault();
                }
            });
        }
    });

    function sendRequest(formData, callback, finalCallback) {
        fetch('update_score.php?id=' + MATCH_ID, {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    if (callback) callback(data);
                    fetchData();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(console.error)
            .finally(() => {
                if (finalCallback) finalCallback();
            });
    }
</script>

<style>
    :root {
        --sc-navy: #0b1628;
        --sc-navy-mid: #13223b;
        --sc-stadium-black: #060d19;
        --sc-green: #087f5b;
        --sc-green-bright: #10b981;
        --sc-gold: #d4a843;
        --sc-gold-soft: rgba(212, 168, 67, 0.16);
        --sc-surface: #ffffff;
        --sc-surface-soft: #f8fafc;
        --sc-border: #e2e8f0;
        --sc-text: #0f172a;
        --sc-muted: #64748b;
    }

    .sc-console-shell {
        background:
            radial-gradient(circle at 12% 0%, rgba(8, 127, 91, 0.08) 0%, transparent 40%),
            radial-gradient(circle at 88% 8%, rgba(212, 168, 67, 0.1) 0%, transparent 36%),
            linear-gradient(180deg, #eef3f8 0%, #f8fafc 45%, #edf2f7 100%);
        color: var(--sc-text);
        font-family: 'Plus Jakarta Sans', -apple-system, BlinkMacSystemFont, sans-serif;
        min-height: 100vh;
        overflow-x: hidden;
    }

    /* 1. Broadcast Match Strip Header */
    .sc-match-banner {
        background: linear-gradient(135deg, var(--sc-stadium-black) 0%, var(--sc-navy) 52%, var(--sc-navy-mid) 100%);
        border: 1px solid rgba(212, 168, 67, 0.28);
        border-radius: 20px;
        box-shadow: 0 14px 34px rgba(11, 22, 40, 0.16);
        overflow: hidden;
        position: relative;
    }

    .sc-match-banner::before {
        background: linear-gradient(90deg, transparent 0%, rgba(212, 168, 67, 0.72) 50%, transparent 100%);
        content: "";
        height: 2px;
        left: 0;
        position: absolute;
        top: 0;
        width: 100%;
    }

    .sc-match-banner::after {
        background: repeating-linear-gradient(
            -55deg,
            rgba(255, 255, 255, 0.025) 0px,
            rgba(255, 255, 255, 0.025) 14px,
            transparent 14px,
            transparent 32px
        );
        content: "";
        inset: 0;
        pointer-events: none;
        position: absolute;
    }

    .sc-match-banner-inner {
        align-items: center;
        display: grid;
        gap: 16px;
        grid-template-columns: minmax(0, 1fr) auto minmax(0, 1fr);
        padding: 18px 24px;
        position: relative;
        z-index: 1;
    }

    .sc-team-side {
        align-items: center;
        display: flex;
        gap: 14px;
        min-width: 0;
    }

    .sc-team-right {
        justify-content: flex-end;
    }

    .sc-logo-ring {
        align-items: center;
        background: rgba(255, 255, 255, 0.96);
        border: 2.5px solid var(--sc-gold);
        border-radius: 50%;
        box-shadow: 0 8px 20px rgba(0, 0, 0, 0.28);
        display: flex;
        flex-shrink: 0;
        height: 60px;
        justify-content: center;
        overflow: hidden;
        padding: 4px;
        width: 60px;
    }

    .sc-logo-ring-bowling {
        border-color: rgba(148, 163, 184, 0.75);
    }

    .sc-team-logo-img {
        height: 100%;
        object-fit: contain;
        width: 100%;
    }

    .sc-team-meta {
        min-width: 0;
    }

    .sc-team-title {
        color: #ffffff;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: clamp(1.15rem, 2.2vw, 1.55rem);
        letter-spacing: 0.03em;
        line-height: 1.08;
        overflow-wrap: anywhere;
        text-transform: uppercase;
    }

    .sc-role-badge {
        border-radius: 999px;
        font-size: 0.68rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        padding: 4px 10px;
        text-transform: uppercase;
    }

    .sc-role-batting {
        background: rgba(16, 185, 129, 0.22);
        border: 1px solid rgba(52, 211, 153, 0.45);
        color: #6ee7b7;
    }

    .sc-role-bowling {
        background: rgba(148, 163, 184, 0.16);
        border: 1px solid rgba(148, 163, 184, 0.32);
        color: #cbd5e1;
    }

    .sc-vs-divider {
        display: flex;
        justify-content: center;
    }

    .sc-vs-badge {
        align-items: center;
        background: linear-gradient(135deg, var(--sc-gold) 0%, #b78726 100%);
        border: 2px solid rgba(255, 255, 255, 0.25);
        border-radius: 12px;
        box-shadow: 0 6px 16px rgba(212, 168, 67, 0.35);
        color: #091322;
        display: inline-flex;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.1rem;
        font-weight: 800;
        height: 40px;
        justify-content: center;
        letter-spacing: 0.08em;
        width: 48px;
    }

    /* 2. Master Scoreboard Card */
    .sc-scoreboard-card {
        background:
            radial-gradient(circle at 50% 0%, rgba(8, 127, 91, 0.24) 0%, transparent 62%),
            linear-gradient(155deg, #07101e 0%, #0d1a30 58%, #091426 100%);
        border: 1px solid rgba(212, 168, 67, 0.24);
        border-radius: 22px;
        box-shadow: 0 20px 44px rgba(11, 22, 40, 0.2);
        color: #ffffff;
        overflow: hidden;
        position: relative;
    }

    .sc-scoreboard-body {
        padding: 22px 26px 24px;
        text-align: center;
    }

    .sc-score-top-pill-row {
        align-items: center;
        display: flex;
        flex-wrap: wrap;
        gap: 10px;
        justify-content: space-between;
        margin-bottom: 14px;
    }

    .sc-live-console-pill {
        align-items: center;
        background: rgba(16, 185, 129, 0.14);
        border: 1px solid rgba(52, 211, 153, 0.38);
        border-radius: 999px;
        color: #6ee7b7;
        display: inline-flex;
        font-size: 0.72rem;
        font-weight: 800;
        gap: 7px;
        letter-spacing: 0.1em;
        padding: 5px 12px;
    }

    .sc-live-pulse {
        animation: commentaryPulse 1.5s infinite;
        background: #34d399;
        border-radius: 50%;
        display: inline-block;
        height: 7px;
        width: 7px;
    }

    .sc-overs-chip {
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.15);
        border-radius: 999px;
        color: #cbd5e1;
        font-size: 0.84rem;
        font-weight: 600;
        padding: 5px 14px;
    }

    .sc-overs-chip strong {
        color: #ffffff;
        font-variant-numeric: tabular-nums;
        margin-left: 4px;
    }

    .sc-score-kicker {
        color: #94a3b8;
        font-size: 0.74rem;
        font-weight: 700;
        letter-spacing: 0.16em;
        margin-bottom: 2px;
        text-transform: uppercase;
    }

    .sc-score-value {
        color: #ffffff;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: clamp(3.4rem, 7vw, 5.2rem);
        font-variant-numeric: tabular-nums;
        letter-spacing: 0.01em;
        line-height: 0.94;
        text-shadow: 0 8px 26px rgba(0, 0, 0, 0.35);
    }

    .sc-score-value .text-danger {
        color: #fb7185 !important;
    }

    .sc-target-strip {
        align-items: center;
        background: linear-gradient(90deg, rgba(212, 168, 67, 0.14), rgba(212, 168, 67, 0.06));
        border: 1px solid rgba(212, 168, 67, 0.34);
        border-radius: 14px;
        display: inline-flex;
        flex-wrap: wrap;
        gap: 10px 14px;
        justify-content: center;
        padding: 9px 18px;
    }

    .sc-target-badge {
        background: var(--sc-gold);
        border-radius: 8px;
        color: #091322;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.05rem;
        font-weight: 800;
        letter-spacing: 0.06em;
        padding: 2px 10px;
    }

    .sc-target-req {
        color: #e2e8f0;
        font-size: 0.94rem;
        font-weight: 500;
    }

    .sc-innings-split {
        align-items: center;
        background: rgba(255, 255, 255, 0.045);
        border: 1px solid rgba(255, 255, 255, 0.09);
        border-radius: 16px;
        display: grid;
        grid-template-columns: minmax(0, 1fr) 1px minmax(0, 1fr);
        padding: 12px 16px;
    }

    .sc-split-divider {
        background: rgba(255, 255, 255, 0.14);
        height: 36px;
    }

    .sc-split-col {
        min-width: 0;
        padding: 0 10px;
    }

    .sc-split-label {
        color: #94a3b8;
        display: block;
        font-size: 0.7rem;
        font-weight: 700;
        letter-spacing: 0.08em;
        margin-bottom: 3px;
        text-transform: uppercase;
    }

    .sc-split-team {
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.3rem;
        letter-spacing: 0.03em;
        line-height: 1.1;
        overflow-wrap: anywhere;
        text-transform: uppercase;
    }

    .sc-split-team-bat {
        color: var(--sc-gold);
    }

    .sc-split-team-bowl {
        color: #cbd5e1;
    }

    /* 3. Batting & Bowling Telemetry Cards */
    .sc-panel-card {
        background: var(--sc-surface);
        border: 1px solid var(--sc-border);
        border-radius: 18px;
        box-shadow: 0 10px 28px rgba(15, 23, 42, 0.06);
        overflow: hidden;
        position: relative;
    }

    .sc-panel-batting::before,
    .sc-panel-bowling::before {
        content: "";
        display: block;
        height: 3px;
        width: 100%;
    }

    .sc-panel-batting::before {
        background: linear-gradient(90deg, var(--sc-green), #2563eb);
    }

    .sc-panel-bowling::before {
        background: linear-gradient(90deg, #e11d48, #f97316);
    }

    .sc-panel-header {
        background: #ffffff;
        border-bottom: 1px solid #f1f5f9;
        padding: 16px 20px 14px;
    }

    .sc-panel-title {
        align-items: center;
        color: var(--sc-navy);
        display: inline-flex;
        font-size: 1.04rem;
        gap: 9px;
    }

    .sc-icon-chip {
        align-items: center;
        border-radius: 10px;
        display: inline-flex;
        font-size: 0.85rem;
        height: 32px;
        justify-content: center;
        width: 32px;
    }

    .sc-icon-chip-bat {
        background: rgba(8, 127, 91, 0.12);
        color: var(--sc-green);
    }

    .sc-icon-chip-bowl {
        background: rgba(225, 29, 72, 0.11);
        color: #e11d48;
    }

    .sc-mini-btn {
        border-radius: 9px;
        font-size: 0.76rem;
        font-weight: 700;
        padding: 5px 10px;
        transition: all 0.2s ease;
    }

    .sc-mini-btn-primary {
        background: #f1f5f9;
        border: 1px solid #cbd5e1;
        color: var(--sc-navy);
    }

    .sc-mini-btn-primary:hover {
        background: var(--sc-navy);
        border-color: var(--sc-navy);
        color: #ffffff;
    }

    .sc-mini-btn-gold {
        background: rgba(212, 168, 67, 0.16);
        border: 1px solid rgba(212, 168, 67, 0.45);
        color: #92670d;
    }

    .sc-mini-btn-gold:hover {
        background: var(--sc-gold);
        color: #0b1628;
    }

    .sc-mini-btn-danger {
        background: rgba(225, 29, 72, 0.08);
        border: 1px solid rgba(225, 29, 72, 0.35);
        color: #be123c;
    }

    .sc-mini-btn-danger:hover {
        background: #e11d48;
        color: #ffffff;
    }

    .sc-panel-body {
        padding: 18px 20px 20px;
    }

    .sc-batter-slot {
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 13px 14px;
        transition: border-color 0.2s ease;
    }

    .sc-batter-striker {
        background: linear-gradient(135deg, rgba(8, 127, 91, 0.06) 0%, rgba(255, 255, 255, 1) 100%);
        border-color: rgba(8, 127, 91, 0.32);
    }

    .sc-batter-nonstriker {
        background: #f8fafc;
    }

    .sc-slot-tag {
        color: var(--sc-muted);
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .sc-slot-tag-active {
        color: var(--sc-green);
    }

    .sc-slot-tag-bowl {
        color: #be123c;
    }

    .sc-score-pill {
        background: #ffffff;
        border: 1px solid #cbd5e1;
        border-radius: 999px;
        color: var(--sc-navy);
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1rem;
        font-variant-numeric: tabular-nums;
        font-weight: 700;
        padding: 2px 11px;
    }

    .sc-score-pill-active {
        background: var(--sc-green);
        border-color: var(--sc-green);
        color: #ffffff;
    }

    .sc-batter-row {
        align-items: center;
        display: flex;
        flex-wrap: wrap;
        gap: 8px 12px;
        justify-content: space-between;
        margin-top: 4px;
    }

    .sc-player-name {
        color: var(--sc-navy);
        font-size: 1.08rem;
        line-height: 1.2;
        overflow-wrap: anywhere;
    }

    .sc-player-name-secondary {
        color: #334155;
    }

    .sc-stat-chips {
        display: flex;
        flex-wrap: wrap;
        gap: 6px;
    }

    .sc-stat-chip {
        background: rgba(15, 23, 42, 0.045);
        border-radius: 7px;
        color: var(--sc-muted);
        font-size: 0.72rem;
        font-weight: 600;
        padding: 3px 7px;
    }

    .sc-stat-chip strong {
        color: var(--sc-navy);
        font-variant-numeric: tabular-nums;
        margin-left: 2px;
    }

    .sc-bowler-figures {
        display: grid;
        gap: 8px;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .sc-figure-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 8px;
        text-align: center;
    }

    .sc-figure-box strong {
        color: var(--sc-navy);
        display: block;
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.35rem;
        font-variant-numeric: tabular-nums;
        line-height: 1.05;
    }

    .sc-figure-box span {
        color: var(--sc-muted);
        font-size: 0.68rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }

    .sc-figure-box-wkt {
        background: rgba(225, 29, 72, 0.05);
        border-color: rgba(225, 29, 72, 0.22);
    }

    .sc-figure-box-wkt strong {
        color: #be123c;
    }

    .sc-this-over-box {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
        border-radius: 14px;
        padding: 12px 14px;
    }

    .sc-this-over-label {
        color: var(--sc-muted);
        font-size: 0.7rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    /* 4. Score Controller Command Center */
    .sc-controls-card {
        background: var(--sc-surface);
        border: 1px solid var(--sc-border);
        border-radius: 20px;
        box-shadow: 0 18px 40px rgba(15, 23, 42, 0.09);
        overflow: hidden;
    }

    .sc-controls-header {
        background: linear-gradient(135deg, var(--sc-navy) 0%, #172a4a 100%);
        border-bottom: 2px solid rgba(212, 168, 67, 0.45);
        color: #ffffff;
        padding: 18px 22px;
    }

    .sc-controls-title {
        font-size: 1.12rem;
        letter-spacing: 0.02em;
    }

    .sc-controls-title i {
        color: var(--sc-gold);
    }

    .sc-controls-kicker {
        background: rgba(212, 168, 67, 0.16);
        border: 1px solid rgba(212, 168, 67, 0.35);
        border-radius: 999px;
        color: #fcd34d;
        font-size: 0.65rem;
        font-weight: 800;
        letter-spacing: 0.1em;
        padding: 4px 10px;
    }

    .sc-controls-body {
        padding: 20px;
    }

    .sc-section-label {
        color: var(--sc-muted);
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.09em;
        margin-bottom: 10px;
        text-transform: uppercase;
    }

    .sc-run-pad {
        display: grid;
        gap: 10px;
        grid-template-columns: repeat(3, minmax(0, 1fr));
    }

    .sc-run-key {
        background: #f8fafc;
        border: 1px solid #dbe3ee;
        border-radius: 14px;
        box-shadow: 0 3px 0 #cbd5e1;
        color: var(--sc-navy);
        font-family: 'Barlow Condensed', sans-serif;
        font-size: 1.65rem;
        font-weight: 700;
        min-height: 58px;
        padding: 10px 0;
        transition: transform 0.14s ease, box-shadow 0.14s ease, background-color 0.15s ease;
    }

    .sc-run-key:hover:not(:disabled) {
        background: #ffffff;
        border-color: var(--sc-navy);
        transform: translateY(-2px);
    }

    .sc-run-key:active:not(:disabled) {
        box-shadow: 0 1px 0 #cbd5e1;
        transform: translateY(1px);
    }

    .sc-run-key-4 {
        background: linear-gradient(135deg, #0284c7 0%, #0ea5e9 100%);
        border-color: #0369a1;
        box-shadow: 0 3px 0 #075985;
        color: #ffffff;
    }

    .sc-run-key-4:hover:not(:disabled) {
        background: linear-gradient(135deg, #0369a1 0%, #0284c7 100%);
        border-color: #075985;
        color: #ffffff;
    }

    .sc-run-key-6 {
        background: linear-gradient(135deg, var(--sc-green) 0%, #10b981 100%);
        border-color: #065f46;
        box-shadow: 0 3px 0 #064e3b;
        color: #ffffff;
    }

    .sc-run-key-6:hover:not(:disabled) {
        background: linear-gradient(135deg, #065f46 0%, var(--sc-green) 100%);
        border-color: #064e3b;
        color: #ffffff;
    }

    .sc-extra-trigger-btn {
        align-items: center;
        background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%);
        border: 1px solid #d97706;
        border-radius: 14px;
        box-shadow: 0 8px 18px rgba(245, 158, 11, 0.22);
        color: #111827;
        display: flex;
        flex-direction: column;
        font-size: 1.05rem;
        gap: 2px;
        justify-content: center;
        min-height: 56px;
        padding: 10px 14px;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    .sc-extra-trigger-btn:hover:not(:disabled) {
        color: #091322;
        transform: translateY(-1px);
    }

    .sc-extra-subtag {
        color: rgba(17, 24, 39, 0.72);
        font-size: 0.67rem;
        font-weight: 700;
        letter-spacing: 0.06em;
        text-transform: uppercase;
    }

    .sc-wicket-trigger-btn {
        background: linear-gradient(135deg, #dc2626 0%, #e11d48 100%);
        border: none;
        border-radius: 14px;
        box-shadow: 0 10px 22px rgba(225, 29, 72, 0.28);
        font-size: 1.08rem;
        letter-spacing: 0.07em;
        min-height: 54px;
        padding: 12px 16px;
        transition: transform 0.15s ease, box-shadow 0.15s ease;
    }

    .sc-wicket-trigger-btn:hover:not(:disabled) {
        box-shadow: 0 12px 26px rgba(225, 29, 72, 0.36);
        transform: translateY(-1px);
    }

    .sc-actions-grid {
        display: grid;
        gap: 8px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .sc-action-btn {
        border-radius: 11px;
        font-size: 0.82rem;
        min-height: 42px;
        padding: 8px 10px;
    }

    .sc-action-full {
        grid-column: 1 / -1;
    }

    .sc-action-menu {
        background: rgba(11, 22, 40, 0.04);
        border-color: var(--sc-navy);
        color: var(--sc-navy);
    }

    .sc-action-menu:hover:not(:disabled) {
        background: var(--sc-navy);
        border-color: var(--sc-navy);
        color: #ffffff;
    }

    .sc-innings-btn {
        border-radius: 12px;
        font-size: 0.88rem;
        min-height: 44px;
    }

    .sc-overlay-toast {
        max-width: calc(100vw - 24px);
        min-width: min(300px, calc(100vw - 24px));
        border-radius: 14px;
    }

    /* Modals Polish */
    #strikerModal .modal-content,
    #nonStrikerModal .modal-content,
    #bowlerModal .modal-content,
    #fielderModal .modal-content,
    #extraModal .modal-content,
    #wicketModal .modal-content,
    #runOutPlayerModal .modal-content,
    #runOutRunsModal .modal-content,
    #menuOptionsModal .modal-content {
        border-radius: 20px !important;
        box-shadow: 0 24px 60px rgba(7, 16, 31, 0.28);
        overflow: hidden;
    }

    #strikerModal .modal-header,
    #nonStrikerModal .modal-header,
    #menuOptionsModal .modal-header {
        background: linear-gradient(135deg, var(--sc-navy) 0%, #172a4a 100%) !important;
    }

    #bowlerModal .modal-header,
    #wicketModal .modal-header,
    #runOutPlayerModal .modal-header,
    #runOutRunsModal .modal-header,
    #fielderModal .modal-header {
        background: linear-gradient(135deg, #be123c 0%, #e11d48 100%) !important;
    }

    #extraModal .modal-header {
        background: linear-gradient(135deg, #f59e0b 0%, #fbbf24 100%) !important;
    }

    .player-option,
    .bowler-option,
    #fielderModal .list-group-item {
        transition: background-color 0.16s ease;
    }

    .player-option:hover:not(:disabled),
    .bowler-option:hover:not(:disabled),
    #fielderModal .list-group-item:hover {
        background-color: #f1f5f9;
    }

    #menuOptionsModal .modal-dialog {
        max-width: 680px;
    }

    .overlay-options-grid {
        display: grid;
        gap: 12px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .overlay-btn {
        align-items: center;
        background: var(--overlay-gradient, linear-gradient(135deg, #2563eb 0%, #06b6d4 100%));
        border: none;
        border-radius: 14px;
        box-shadow: 0 10px 18px rgba(15, 23, 42, 0.16);
        color: white !important;
        display: flex;
        font-size: 0.82rem;
        gap: 8px;
        justify-content: center;
        letter-spacing: 0.5px;
        line-height: 1.15;
        min-height: 64px;
        overflow: hidden;
        padding: 12px 10px !important;
        position: relative;
        text-align: center;
        text-transform: uppercase;
        transition: all 0.3s ease;
        white-space: normal;
        width: 100%;
    }

    .overlay-btn::after {
        background: linear-gradient(120deg, transparent 0%, rgba(255, 255, 255, 0.22) 48%, transparent 100%);
        content: "";
        inset: 0;
        opacity: 0;
        pointer-events: none;
        position: absolute;
        transition: opacity 0.25s ease;
    }

    .overlay-btn:nth-child(1) { --overlay-gradient: linear-gradient(135deg, #2563eb 0%, #06b6d4 100%); }
    .overlay-btn:nth-child(2) { --overlay-gradient: linear-gradient(135deg, #7c3aed 0%, #ec4899 100%); }
    .overlay-btn:nth-child(3) { --overlay-gradient: linear-gradient(135deg, #059669 0%, #84cc16 100%); }
    .overlay-btn:nth-child(4) { --overlay-gradient: linear-gradient(135deg, #ea580c 0%, #f59e0b 100%); }
    .overlay-btn:nth-child(5) { --overlay-gradient: linear-gradient(135deg, #dc2626 0%, #f97316 100%); }
    .overlay-btn:nth-child(6) { --overlay-gradient: linear-gradient(135deg, #0f766e 0%, #14b8a6 100%); }
    .overlay-btn:nth-child(7) { --overlay-gradient: linear-gradient(135deg, #4f46e5 0%, #8b5cf6 100%); }
    .overlay-btn:nth-child(8) { --overlay-gradient: linear-gradient(135deg, #0369a1 0%, #38bdf8 100%); }
    .overlay-btn:nth-child(9) { --overlay-gradient: linear-gradient(135deg, #be123c 0%, #fb7185 100%); }
    .overlay-btn:nth-child(10) { --overlay-gradient: linear-gradient(135deg, #15803d 0%, #22c55e 100%); }
    .overlay-btn:nth-child(11) { --overlay-gradient: linear-gradient(135deg, #9333ea 0%, #2563eb 100%); }
    .overlay-btn:nth-child(12) { --overlay-gradient: linear-gradient(135deg, #475569 0%, #111827 100%); }

    .overlay-btn:hover {
        background: var(--overlay-gradient, linear-gradient(135deg, #2563eb 0%, #06b6d4 100%));
        filter: brightness(1.05);
        transform: translateY(-2px);
        box-shadow: 0 14px 24px rgba(15, 23, 42, 0.22);
    }

    .overlay-btn:hover::after {
        opacity: 1;
    }

    .overlay-btn:active {
        transform: translateY(0);
    }

    .overlay-btn:disabled,
    .overlay-btn.disabled {
        cursor: not-allowed;
        filter: grayscale(0.2);
        opacity: 0.55;
        transform: none;
    }

    .overlay-btn i {
        flex-shrink: 0;
        font-size: 1rem;
        margin-right: 0 !important;
        position: relative;
        z-index: 1;
    }

    .commentary-control-card {
        border: 1px solid rgba(8, 127, 91, 0.22);
        border-radius: 16px;
        background: linear-gradient(180deg, #ffffff 0%, #f4fbf8 100%);
        padding: 16px;
        box-shadow: 0 10px 24px rgba(8, 127, 91, 0.08);
    }

    .commentary-kicker {
        color: var(--sc-green);
        font-size: 0.72rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
    }

    .commentary-status-line {
        align-items: center;
        color: #1e293b;
        display: flex;
        font-size: 0.92rem;
        font-weight: 700;
        gap: 8px;
        margin-top: 4px;
    }

    .commentary-dot {
        background: #adb5bd;
        border-radius: 50%;
        display: inline-block;
        height: 10px;
        width: 10px;
    }

    .commentary-live-pill {
        background: #eef2f7;
        border-radius: 999px;
        color: #475569;
        font-size: 0.68rem;
        font-weight: 900;
        letter-spacing: 0.08em;
        padding: 6px 9px;
    }

    .commentary-meta-grid {
        display: grid;
        gap: 8px;
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .commentary-meta-grid div {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 12px;
        padding: 10px 12px;
    }

    .commentary-meta-grid span {
        color: #64748b;
        display: block;
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
    }

    .commentary-meta-grid strong {
        color: #111827;
        display: block;
        font-size: 1rem;
        line-height: 1.2;
    }

    .commentary-control-card.is-live {
        border-color: rgba(8, 127, 91, 0.45);
    }

    .commentary-control-card.is-live .commentary-dot {
        animation: commentaryPulse 1.4s infinite;
        background: #22c55e;
    }

    .commentary-control-card.is-live .commentary-live-pill {
        background: #dcfce7;
        color: #166534;
    }

    .commentary-control-card.is-connecting .commentary-dot {
        background: #f59e0b;
    }

    .commentary-control-card.is-error {
        border-color: rgba(220, 53, 69, 0.45);
    }

    .commentary-control-card.is-error .commentary-dot {
        background: #dc3545;
    }

    .commentary-control-card.is-error .commentary-live-pill {
        background: #fee2e2;
        color: #991b1b;
    }

    .current-over-ball {
        background: #ffffff;
        border-radius: 50%;
        font-size: 0.82rem;
        height: 36px;
        line-height: 1;
        min-width: 36px;
        width: 36px;
    }

    .current-over-ball-compound {
        border-radius: 999px;
        font-size: 0.68rem;
        min-width: 50px;
        padding: 0 7px;
        width: auto;
    }

    @keyframes commentaryPulse {
        0% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0.45); }
        70% { box-shadow: 0 0 0 8px rgba(34, 197, 94, 0); }
        100% { box-shadow: 0 0 0 0 rgba(34, 197, 94, 0); }
    }

    @media (max-width: 768px) {
        .sc-match-banner-inner {
            gap: 10px;
            padding: 14px 16px;
        }

        .sc-logo-ring {
            height: 48px;
            width: 48px;
        }

        .sc-scoreboard-body {
            padding: 18px 16px 20px;
        }

        .sc-panel-header {
            padding: 14px 16px 12px;
        }

        .sc-panel-body {
            padding: 14px 16px 16px;
        }

        .sc-controls-header {
            padding: 15px 16px;
        }

        .sc-controls-body {
            padding: 16px;
        }
    }

    @media (max-width: 480px) {
        #menuOptionsModal .modal-dialog {
            margin: 0.65rem;
        }

        #menuOptionsModal .modal-body {
            padding: 0.9rem !important;
        }

        .overlay-options-grid {
            gap: 9px;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .overlay-btn {
            border-radius: 12px;
            font-size: 0.72rem !important;
            min-height: 56px;
            padding: 10px 7px !important;
        }

        .overlay-btn i {
            font-size: 0.86rem !important;
        }

        .sc-match-banner {
            border-radius: 16px;
        }

        .sc-match-banner-inner {
            gap: 8px;
            padding: 12px;
        }

        .sc-team-side {
            gap: 8px;
        }

        .sc-logo-ring {
            height: 40px;
            width: 40px;
            padding: 3px;
        }

        .sc-team-title {
            font-size: 0.96rem;
        }

        .sc-role-badge {
            font-size: 0.58rem;
            padding: 3px 7px;
        }

        .sc-vs-badge {
            border-radius: 9px;
            font-size: 0.9rem;
            height: 30px;
            width: 36px;
        }

        .sc-scoreboard-card {
            border-radius: 18px;
        }

        .sc-scoreboard-body {
            padding: 14px 12px 16px;
        }

        .sc-live-console-pill {
            font-size: 0.64rem;
            padding: 4px 9px;
        }

        .sc-overs-chip {
            font-size: 0.76rem;
            padding: 4px 10px;
        }

        .sc-score-value {
            font-size: 3rem !important;
        }

        .sc-target-strip {
            padding: 8px 12px;
            width: 100%;
        }

        .sc-target-req {
            font-size: 0.82rem;
        }

        .sc-innings-split {
            padding: 10px 8px;
        }

        .sc-split-team {
            font-size: 1.05rem;
        }

        .sc-panel-title {
            font-size: 0.96rem;
        }

        .sc-icon-chip {
            height: 28px;
            width: 28px;
            font-size: 0.75rem;
        }

        .sc-mini-btn {
            font-size: 0.68rem;
            padding: 4px 8px;
        }

        .sc-batter-slot {
            padding: 11px 12px;
        }

        .sc-player-name {
            font-size: 0.96rem;
        }

        .sc-figure-box strong {
            font-size: 1.2rem;
        }

        .current-over-ball {
            font-size: 0.7rem;
            height: 29px;
            min-width: 29px;
            width: 29px;
        }

        .current-over-ball-compound {
            font-size: 0.62rem;
            min-width: 44px;
            padding: 0 6px;
            width: auto;
        }

        .sc-run-key {
            font-size: 1.38rem;
            min-height: 48px;
            padding: 8px 0;
        }

        .sc-extra-trigger-btn,
        .sc-wicket-trigger-btn {
            min-height: 48px;
            font-size: 0.96rem;
        }

        .sc-action-btn {
            font-size: 0.76rem;
            min-height: 40px;
            padding: 7px 8px;
        }

        .modal-body .p-3 {
            padding: 0.65rem 0.85rem !important;
        }

        .player-option .fw-bold,
        .bowler-option .fw-bold {
            font-size: 0.85rem !important;
        }
    }

    @media (max-width: 360px) {
        .sc-match-banner-inner {
            gap: 6px;
            padding: 10px;
        }

        .sc-team-side {
            flex-direction: column;
            align-items: flex-start;
            gap: 5px;
        }

        .sc-team-right {
            align-items: flex-end;
            flex-direction: column-reverse;
        }

        .sc-team-right .sc-team-meta {
            text-align: right !important;
        }

        .sc-team-left .sc-team-meta {
            text-align: left !important;
        }
    }
</style>

<?php require_once '../../includes/footer.php'; ?>
