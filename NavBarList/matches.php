<?php
require_once '../includes/db.php';
require_once '../includes/match_helpers.php';
// Public access - no login required

// Handle success/error messages
$message = '';
$message_type = '';

if (isset($_GET['success'])) {
    switch ($_GET['success']) {
        case '1':
            $message = 'Match scheduled successfully!';
            $message_type = 'success';
            break;
        case '2':
            $message = 'Match deleted successfully!';
            $message_type = 'success';
            break;
        case '3':
            $message = 'Match updated successfully!';
            $message_type = 'success';
            break;
        case '4':
            $message = 'Match stopped successfully! Moved to upcoming matches.';
            $message_type = 'success';
            break;
    }
}

if (isset($_GET['error'])) {
    switch ($_GET['error']) {
        case '1':
            $message = 'Database error occurred. Please try again.';
            $message_type = 'error';
            break;
        case '3':
            $message = 'Match not found.';
            $message_type = 'error';
            break;
        case '4':
            $message = 'Failed to stop match. Please try again.';
            $message_type = 'error';
            break;
    }
}

// Resolve header filter state (Tournament, Year, Point Table) and fetch matching fixtures
$filterState = buildMatchListingFilterState($pdo, $_GET);
$filteredTournaments = $filterState['filtered_tournaments'];
$availableYears = $filterState['available_years'];
$filteredPointTables = $filterState['filtered_point_tables'];
$selectedTournamentId = $filterState['selected_tournament_id'];
$selectedYear = $filterState['selected_year'];
$selectedPointTableId = $filterState['selected_point_table_id'];

// Disambiguate duplicate point table names across tournaments when unfiltered
$ptNameCounts = [];
foreach ($filteredPointTables as $ptRow) {
    $nameKey = strtolower(trim((string) ($ptRow['table_name'] ?? '')));
    $ptNameCounts[$nameKey] = ($ptNameCounts[$nameKey] ?? 0) + 1;
}

$upcomingMatches = [];
$liveMatches = [];
$completedMatches = [];
try {
    $groupedMatches = fetchFilteredMatchesByStatus($pdo, $filterState);
    $upcomingMatches = $groupedMatches['upcoming'];
    $liveMatches = $groupedMatches['live'];
    $completedMatches = $groupedMatches['completed'];
} catch (PDOException $e) {
    error_log('Matches listing query error: ' . $e->getMessage());
}

$page_title = "Matches";
require_once '../includes/header.php';

$default_tab = !empty($liveMatches) ? 'live' : 'upcoming';
?>

<div class="container-fluid py-4"
    style="background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 50%, #cbd5e1 100%); min-height: calc(100vh - 76px);">
    <div id="matchesHeaderBar" class="matches-header-bar mb-3 mb-lg-4">
        <h2 class="matches-page-title text-dark fw-bold m-0"><i class="fas fa-baseball-ball me-2 text-primary"></i>Matches</h2>
        <div class="matches-header-controls">
            <div class="matches-filters-row">
                <div class="matches-filter-item matches-filter-tournament position-relative">
                    <i class="fas fa-trophy text-muted matches-filter-icon" aria-hidden="true"></i>
                    <select id="tournamentFilter" name="tournament_id"
                        class="form-select matches-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter matches by tournament">
                        <option value=""<?= $selectedTournamentId === 0 ? ' selected' : '' ?>>All Tournaments</option>
                        <?php foreach ($filteredTournaments as $tRow): ?>
                            <option value="<?= (int) $tRow['id'] ?>"
                                data-year="<?= (int) ($tRow['effective_year'] ?? 0) ?>"
                                <?= $selectedTournamentId === (int) $tRow['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($tRow['tournament_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="matches-filter-item matches-filter-year position-relative">
                    <i class="fas fa-calendar-alt text-muted matches-filter-icon" aria-hidden="true"></i>
                    <select id="yearFilter" name="year"
                        class="form-select matches-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter matches by year">
                        <option value=""<?= $selectedYear === 0 ? ' selected' : '' ?>>All Years</option>
                        <?php foreach ($availableYears as $yr): ?>
                            <option value="<?= (int) $yr ?>"<?= $selectedYear === (int) $yr ? ' selected' : '' ?>><?= (int) $yr ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="matches-filter-item matches-filter-pt position-relative">
                    <i class="fas fa-table text-muted matches-filter-icon" aria-hidden="true"></i>
                    <select id="pointTableFilter" name="point_table_id"
                        class="form-select matches-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter matches by point table">
                        <option value=""<?= $selectedPointTableId === 0 ? ' selected' : '' ?>>All Point Tables</option>
                        <?php foreach ($filteredPointTables as $ptRow): ?>
                            <?php
                            $ptLabel = (string) ($ptRow['table_name'] ?? '');
                            $ptKey = strtolower(trim($ptLabel));
                            if (($ptNameCounts[$ptKey] ?? 0) > 1 && !empty($ptRow['tournament_name'])) {
                                $ptLabel .= ' (' . $ptRow['tournament_name'] . ')';
                            }
                            ?>
                            <option value="<?= (int) $ptRow['id'] ?>"
                                data-tournament-id="<?= (int) ($ptRow['tournament_id'] ?? 0) ?>"
                                data-year="<?= (int) ($ptRow['effective_year'] ?? 0) ?>"
                                <?= $selectedPointTableId === (int) $ptRow['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($ptLabel) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php if (isset($_SESSION['role']) && ($_SESSION['role'] == 'player' || $_SESSION['role'] == 'admin')): ?>
                <div class="matches-actions-group">
                    <?php if ($_SESSION['role'] == 'player'): ?>
                        <a href="../view/view_player_profile.php?player_id=<?= (int) $_SESSION['user_id'] ?>"
                            class="btn btn-white shadow-sm fw-bold rounded-pill matches-action-btn">
                            <i class="fas fa-user me-1 text-primary"></i>My Profile
                        </a>
                    <?php endif; ?>
                    <?php if ($_SESSION['role'] == 'admin'): ?>
                        <a href="../admin/create_match.php" class="btn btn-primary rounded-pill shadow-sm fw-bold matches-action-btn">
                            <i class="fas fa-plus me-1"></i>Schedule Match
                        </a>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <?php if ($message): ?>
        <div class="alert alert-<?= $message_type == 'success' ? 'success' : 'danger' ?> alert-dismissible fade show rounded-4 shadow-sm border-0"
            role="alert">
            <i class="fas fa-<?= $message_type == 'success' ? 'check-circle' : 'exclamation-triangle' ?> me-2"></i>
            <?= htmlspecialchars($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    <?php endif; ?>

    <!-- Mobile Tabs Navigation -->
    <div class="mobile-tabs-nav mb-4 bg-white rounded-pill shadow-sm p-1 d-flex">
        <button
            class="btn btn-tab flex-grow-1 rounded-pill fw-bold py-2 <?= $default_tab === 'upcoming' ? 'active' : '' ?>"
            onclick="switchTab('upcoming', this)">Upcoming</button>
        <button class="btn btn-tab flex-grow-1 rounded-pill fw-bold py-2 <?= $default_tab === 'live' ? 'active' : '' ?>"
            onclick="switchTab('live', this)">Live</button>
        <button
            class="btn btn-tab flex-grow-1 rounded-pill fw-bold py-2 <?= $default_tab === 'Completed' ? 'active' : '' ?>"
            onclick="switchTab('Completed', this)">Completed</button>
    </div>

    <div class="row g-4">
        <div class="col-lg-4 col-md-6 match-section-col <?= $default_tab === 'upcoming' ? 'active-tab' : '' ?>"
            id="upcoming-section">
            <div class="section-header mb-3 d-flex align-items-center">
                <div class="icon-box bg-warning-light text-warning rounded-circle me-2 p-2">
                    <i class="fas fa-calendar-alt"></i>
                </div>
                <h5 class="fw-bold m-0 text-dark">Upcoming Matches</h5>
            </div>

            <div id="upcoming-list">
                <?php if (empty($upcomingMatches)): ?>
                    <div class="card border-0 shadow-sm rounded-4 text-center py-5 bg-white">
                        <div class="text-muted opacity-50 mb-3">
                            <i class="fas fa-calendar-times fa-3x"></i>
                        </div>
                        <p class="text-muted fw-bold">No upcoming matches scheduled</p>
                    </div>
                <?php else: ?>
                    <div class="matches-list">
                        <?php foreach ($upcomingMatches as $match): ?>
                            <div class="match-card card border-0 shadow-sm mb-3 rounded-4 overflow-hidden">
                                <div
                                    class="card-header bg-white border-bottom-0 pt-3 pb-0 px-3 d-flex justify-content-between align-items-start">
                                    <span class="badge bg-light text-primary border border-primary-subtle rounded-pill px-3">
                                        <?= htmlspecialchars($match['match_type'] ?? 'Match') ?>
                                    </span>
                                    <?php if ($match['tournament_name']): ?>
                                        <small class="text-muted fw-bold text-uppercase"
                                            style="font-size: 0.65rem; letter-spacing: 1px;">
                                            <?= htmlspecialchars($match['tournament_name']) ?>
                                        </small>
                                    <?php endif; ?>
                                </div>

                                <div class="card-body p-3">
                                    <div class="row align-items-center text-center">
                                        <!-- Team 1 -->
                                        <div class="col-4">
                                            <div class="team-logo-container mb-2">
                                                <img src="<?= $match['team1_logo'] ? '../uploads/teams/' . $match['team1_logo'] : '../images/default-team.png' ?>"
                                                    alt="<?= htmlspecialchars($match['team1_name']) ?>"
                                                    class="img-fluid rounded-circle border shadow-sm"
                                                    style="width: 50px; height: 50px; object-fit: contain;">
                                            </div>
                                            <div class="team-name fw-bold text-dark text-truncate" style="font-size: 0.85rem;">
                                                <?= htmlspecialchars($match['team1_name']) ?>
                                            </div>
                                        </div>

                                        <!-- VS -->
                                        <div class="col-4">
                                            <div class="vs-badge-container position-relative">
                                                <div class="badge bg-warning text-dark rounded-circle shadow-sm d-flex align-items-center justify-content-center mx-auto"
                                                    style="width: 40px; height: 40px; font-weight: 800; font-size: 0.9rem;">
                                                    VS
                                                </div>
                                                <div class="small text-muted mt-2 fw-bold" style="font-size: 0.7rem;">
                                                    <?= date('H:i', strtotime($match['match_time'])) ?>
                                                </div>
                                                <div class="small text-muted" style="font-size: 0.7rem;">
                                                    <?= date('d M', strtotime($match['match_date'])) ?>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Team 2 -->
                                        <div class="col-4">
                                            <div class="team-logo-container mb-2">
                                                <img src="<?= $match['team2_logo'] ? '../uploads/teams/' . $match['team2_logo'] : '../images/default-team.png' ?>"
                                                    alt="<?= htmlspecialchars($match['team2_name']) ?>"
                                                    class="img-fluid rounded-circle border shadow-sm"
                                                    style="width: 50px; height: 50px; object-fit: contain;">
                                            </div>
                                            <div class="team-name fw-bold text-dark text-truncate" style="font-size: 0.85rem;">
                                                <?= htmlspecialchars($match['team2_name']) ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="text-center mt-3 pt-3 border-top border-light">
                                        <small class="text-muted d-block mb-2">
                                            <i class="fas fa-map-marker-alt me-1 text-danger"></i>
                                            <?= htmlspecialchars($match['venue']) ?>
                                        </small>

                                        <!-- Action Buttons -->
                                        <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                                            <div class="d-grid gap-2">
                                                <a href="../admin/start_match/initialize_match.php?id=<?= $match['id'] ?>"
                                                    class="btn btn-sm btn-success rounded-pill fw-bold">
                                                    <i class="fas fa-play me-1"></i>Start Match
                                                </a>
                                                <div class="btn-group w-100">
                                                    <a href="../view/view_match.php?id=<?= $match['id'] ?>"
                                                        class="btn btn-sm btn-outline-primary" title="Details"><i
                                                            class="fas fa-eye"></i></a>
                                                    <a href="../edit/edit_match.php?id=<?= $match['id'] ?>"
                                                        class="btn btn-sm btn-outline-warning" title="Edit"><i
                                                            class="fas fa-edit"></i></a>
                                                    <button class="btn btn-sm btn-outline-danger"
                                                        onclick="deleteMatch(<?= $match['id'] ?>, '<?= htmlspecialchars($match['match_code']) ?>')"
                                                        title="Delete"><i class="fas fa-trash"></i></button>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <a href="../view/view_match.php?id=<?= $match['id'] ?>"
                                                class="btn btn-sm btn-outline-primary w-100 rounded-pill fw-bold">
                                                View Details
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Live Matches -->
        <div class="col-lg-4 col-md-6 match-section-col <?= $default_tab === 'live' ? 'active-tab' : '' ?>"
            id="live-section">
            <div class="section-header mb-3 d-flex align-items-center">
                <div class="icon-box bg-danger-light text-danger rounded-circle me-2 p-2">
                    <i class="fas fa-broadcast-tower"></i>
                </div>
                <h5 class="fw-bold m-0 text-dark">Live Now</h5>
            </div>

            <div id="live-list">
                <?php if (empty($liveMatches)): ?>
                    <div class="card border-0 shadow-sm rounded-4 text-center py-5 bg-white">
                        <div class="text-muted opacity-50 mb-3">
                            <i class="fas fa-video-slash fa-3x"></i>
                        </div>
                        <p class="text-muted fw-bold">No live matches currently</p>
                    </div>
                <?php else: ?>
                    <div class="matches-list">
                        <?php foreach ($liveMatches as $match): ?>
                            <div class="match-card live-card card border-0 shadow-sm mb-3 rounded-4 overflow-hidden">
                                <div
                                    class="card-header bg-danger text-white border-bottom-0 pt-2 pb-2 px-3 d-flex justify-content-between align-items-center">
                                    <span class="badge bg-white text-danger fw-bold animate-pulse">
                                        <i class="fas fa-circle me-1 small"></i> LIVE
                                    </span>
                                    <small class="fw-bold opacity-75"><?= $match['overs'] ?> Overs</small>
                                </div>

                                <div class="card-body p-3">
                                    <div class="row align-items-center text-center">
                                        <!-- Team 1 -->
                                        <div class="col-4">
                                            <div class="team-logo-container mb-2">
                                                <img src="<?= $match['team1_logo'] ? '../uploads/teams/' . $match['team1_logo'] : '../images/default-team.png' ?>"
                                                    alt="<?= htmlspecialchars($match['team1_name']) ?>"
                                                    class="img-fluid rounded-circle border border-2 border-white shadow-sm"
                                                    style="width: 55px; height: 55px; object-fit: contain;">
                                            </div>
                                            <div class="team-name fw-bold text-dark text-truncate" style="font-size: 0.85rem;">
                                                <?= htmlspecialchars($match['team1_name']) ?>
                                            </div>
                                        </div>

                                        <!-- VS -->
                                        <div class="col-4">
                                            <div class="vs-badge-container position-relative">
                                                <div class="badge bg-danger text-white rounded-circle shadow-lg d-flex align-items-center justify-content-center mx-auto animate-pulse-shadow"
                                                    style="width: 45px; height: 45px; font-weight: 800; font-size: 1rem;">
                                                    VS
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Team 2 -->
                                        <div class="col-4">
                                            <div class="team-logo-container mb-2">
                                                <img src="<?= $match['team2_logo'] ? '../uploads/teams/' . $match['team2_logo'] : '../images/default-team.png' ?>"
                                                    alt="<?= htmlspecialchars($match['team2_name']) ?>"
                                                    class="img-fluid rounded-circle border border-2 border-white shadow-sm"
                                                    style="width: 55px; height: 55px; object-fit: contain;">
                                            </div>
                                            <div class="team-name fw-bold text-dark text-truncate" style="font-size: 0.85rem;">
                                                <?= htmlspecialchars($match['team2_name']) ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="text-center mt-3 pt-3 border-top border-light">
                                        <p class="mb-2 text-dark small fw-bold">
                                            <?= htmlspecialchars($match['tournament_name'] ?? 'Friendly Match') ?>
                                        </p>

                                        <!-- Action Buttons -->
                                        <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                                            <div class="d-grid gap-2">
                                                <a href="../admin/start_match/continue_match.php?id=<?= $match['id'] ?>"
                                                    class="btn btn-sm btn-danger rounded-pill fw-bold shadow-sm">
                                                    <i class="fas fa-gamepad me-1"></i>Score Control
                                                </a>
                                                <div class="btn-group w-100">
                                                    <a href="../view/view_match.php?id=<?= $match['id'] ?>"
                                                        class="btn btn-sm btn-outline-primary" title="View"><i
                                                            class="fas fa-eye"></i></a>
                                                    <button class="btn btn-sm btn-outline-secondary"
                                                        onclick="stopMatch(<?= $match['id'] ?>, '<?= htmlspecialchars($match['match_code']) ?>')"
                                                        title="Stop"><i class="fas fa-stop"></i></button>
                                                </div>
                                            </div>
                                        <?php else: ?>
                                            <a href="../live_stream/live_match.php?id=<?= $match['id'] ?>"
                                                class="btn btn-sm btn-danger w-100 rounded-pill fw-bold shadow-sm animate-pulse-btn">
                                                <i class="fas fa-play me-1"></i> Watch Live
                                            </a>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Completed Matches -->
        <div class="col-lg-4 col-md-12 match-section-col <?= $default_tab === 'Completed' ? 'active-tab' : '' ?>"
            id="Completed-section">
            <div class="section-header mb-3 d-flex align-items-center">
                <div class="icon-box bg-success-light text-success rounded-circle me-2 p-2">
                    <i class="fas fa-check-double"></i>
                </div>
                <h5 class="fw-bold m-0 text-dark">Completed</h5>
            </div>

            <div id="completed-list">
                <?php if (empty($completedMatches)): ?>
                    <div class="card border-0 shadow-sm rounded-4 text-center py-5 bg-white">
                        <div class="text-muted opacity-50 mb-3">
                            <i class="fas fa-clipboard-check fa-3x"></i>
                        </div>
                        <p class="text-muted fw-bold">No completed matches yet</p>
                    </div>
                <?php else: ?>
                    <div class="matches-list">
                        <?php foreach ($completedMatches as $match): ?>
                            <div class="match-card card border-0 shadow-sm mb-3 rounded-4 overflow-hidden">
                                <div
                                    class="card-header bg-light border-bottom-0 pt-3 pb-0 px-3 d-flex justify-content-between align-items-center">
                                    <small class="text-muted fw-bold"><i
                                            class="far fa-calendar me-1"></i><?= date('d M Y', strtotime($match['match_date'])) ?></small>
                                    <span
                                        class="badge bg-success-subtle text-success border border-success-subtle rounded-pill px-2">
                                        Finished
                                    </span>
                                </div>

                                <div class="card-body p-3">
                                    <div class="row align-items-center text-center mb-3">
                                        <!-- Team 1 -->
                                        <div class="col-4">
                                            <img src="<?= $match['team1_logo'] ? '../uploads/teams/' . $match['team1_logo'] : '../images/default-team.png' ?>"
                                                alt="<?= htmlspecialchars($match['team1_name']) ?>"
                                                class="img-fluid rounded-circle border mb-1"
                                                style="width: 40px; height: 40px; object-fit: contain; <?= ($match['winner_id'] == $match['team1_id']) ? 'border: 2px solid #198754;' : '' ?>">
                                            <div
                                                class="small fw-bold text-truncate <?= ($match['winner_id'] == $match['team1_id']) ? 'text-success' : 'text-muted' ?>">
                                                <?= htmlspecialchars($match['team1_name']) ?>
                                                <?php if ($match['winner_id'] == $match['team1_id']): ?><i
                                                        class="fas fa-check-circle ms-1 small"></i><?php endif; ?>
                                            </div>
                                        </div>

                                        <!-- VS -->
                                        <div class="col-4">
                                            <div class="small fw-bold text-muted">VS</div>
                                        </div>

                                        <!-- Team 2 -->
                                        <div class="col-4">
                                            <img src="<?= $match['team2_logo'] ? '../uploads/teams/' . $match['team2_logo'] : '../images/default-team.png' ?>"
                                                alt="<?= htmlspecialchars($match['team2_name']) ?>"
                                                class="img-fluid rounded-circle border mb-1"
                                                style="width: 40px; height: 40px; object-fit: contain; <?= ($match['winner_id'] == $match['team2_id']) ? 'border: 2px solid #198754;' : '' ?>">
                                            <div
                                                class="small fw-bold text-truncate <?= ($match['winner_id'] == $match['team2_id']) ? 'text-success' : 'text-muted' ?>">
                                                <?= htmlspecialchars($match['team2_name']) ?>
                                                <?php if ($match['winner_id'] == $match['team2_id']): ?><i
                                                        class="fas fa-check-circle ms-1 small"></i><?php endif; ?>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="winner-banner bg-success-subtle text-success text-center py-2 rounded-3 mb-3">
                                        <small class="fw-bold">
                                            <?php if ($match['winner_id']): ?>
                                                <i class="fas fa-trophy me-1"></i>
                                                <?= ($match['winner_id'] == $match['team1_id']) ? htmlspecialchars($match['team1_name']) : htmlspecialchars($match['team2_name']) ?>
                                                Won
                                            <?php elseif ($match['result'] == 'tie'): ?>
                                                <i class="fas fa-handshake me-1"></i> Match Tied
                                            <?php else: ?>
                                                Match Draw/NR
                                            <?php endif; ?>
                                        </small>
                                    </div>

                                    <div class="d-grid">
                                        <a href="../view_match_summary.php?id=<?= $match['id'] ?>"
                                            class="btn btn-sm btn-outline-success rounded-pill">
                                            <i class="fas fa-chart-bar me-1"></i> Full Scorecard
                                        </a>
                                    </div>

                                    <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                                        <div class="text-center mt-2">
                                            <div class="btn-group btn-group-sm">
                                                <a href="../edit/edit_match.php?id=<?= $match['id'] ?>"
                                                    class="btn btn-ghost-secondary text-muted" title="Edit"><i
                                                        class="fas fa-edit"></i></a>
                                                <button class="btn btn-ghost-danger text-danger"
                                                    onclick="deleteMatch(<?= $match['id'] ?>, '<?= htmlspecialchars($match['match_code']) ?>')"
                                                    title="Delete"><i class="fas fa-trash"></i></button>
                                            </div>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<style>
    /* Global Helpers */
    .icon-box {
        width: 32px;
        height: 32px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .bg-warning-light {
        background-color: #fffbeb;
    }

    .bg-danger-light {
        background-color: #fef2f2;
    }

    .bg-success-light {
        background-color: #f0fdf4;
    }

    .matches-list {
        max-height: 650px;
        overflow-y: auto;
        padding-right: 5px;
    }

    /* Scrollbar styling */
    .matches-list::-webkit-scrollbar {
        width: 4px;
    }

    .matches-list::-webkit-scrollbar-track {
        background: transparent;
    }

    .matches-list::-webkit-scrollbar-thumb {
        background: #cbd5e1;
        border-radius: 4px;
    }

    /* Card Styling */
    .match-card {
        transition: transform 0.2s ease, box-shadow 0.2s ease;
    }

    .match-card:hover {
        transform: translateY(-3px);
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.08) !important;
    }

    /* Live Card Specifics */
    .live-card {
        border: 1px solid #fee2e2 !important;
    }

    /* Animations */
    .animate-pulse {
        animation: pulse 2s cubic-bezier(0.4, 0, 0.6, 1) infinite;
    }

    .animate-pulse-shadow {
        animation: pulse-shadow 2s infinite;
    }

    .animate-pulse-btn {
        animation: pulse-transform 2s infinite;
    }

    @keyframes pulse {

        0%,
        100% {
            opacity: 1;
        }

        50% {
            opacity: 0.5;
        }
    }

    @keyframes pulse-shadow {
        0% {
            box-shadow: 0 0 0 0 rgba(220, 38, 38, 0.7);
        }

        70% {
            box-shadow: 0 0 0 10px rgba(220, 38, 38, 0);
        }

        100% {
            box-shadow: 0 0 0 0 rgba(220, 38, 38, 0);
        }
    }

    @keyframes pulse-transform {
        0% {
            transform: scale(1);
        }

        50% {
            transform: scale(1.02);
        }

        100% {
            transform: scale(1);
        }
    }

    /* Buttons */
    .btn-ghost-secondary:hover {
        background: #f1f5f9;
    }

    .btn-ghost-danger:hover {
        background: #fef2f2;
    }

    /* Header & Filters Bar */
    .matches-header-bar {
        display: flex;
        flex-direction: row;
        justify-content: space-between;
        align-items: safe center;
        flex-wrap: nowrap;
        gap: 0.9rem;
    }

    .matches-page-title {
        white-space: nowrap;
        flex-shrink: 0;
        font-size: 1.55rem;
        line-height: 1.25;
    }

    .matches-header-controls {
        display: flex;
        flex-direction: row;
        align-items: safe center;
        flex-wrap: nowrap;
        gap: 0.6rem;
        margin-inline-start: auto;
        min-inline-size: 0;
    }

    .matches-filters-row {
        display: flex;
        flex-direction: row;
        align-items: safe center;
        flex-wrap: nowrap;
        gap: 0.5rem;
        min-inline-size: 0;
    }

    .matches-filter-item {
        min-inline-size: 0;
    }

    .matches-filter-tournament {
        flex: 0 1 190px;
        min-inline-size: 130px;
    }

    .matches-filter-year {
        flex: 0 0 128px;
        min-inline-size: 108px;
    }

    .matches-filter-pt {
        flex: 0 1 185px;
        min-inline-size: 130px;
    }

    .matches-filter-icon {
        position: absolute;
        inset-inline-start: 13px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 5;
        font-size: 0.82rem;
        pointer-events: none;
    }

    .matches-filter-select {
        inline-size: 100%;
        block-size: 40px;
        padding: 0.4rem 2rem 0.4rem 2.2rem;
        font-size: 0.88rem;
        font-weight: 500;
        color: #1e293b;
        background-color: #ffffff;
        cursor: pointer;
        text-overflow: ellipsis;
    }

    .matches-actions-group {
        display: flex;
        align-items: safe center;
        gap: 0.5rem;
        flex-shrink: 0;
    }

    .matches-action-btn {
        block-size: 40px;
        padding-inline: 1.05rem;
        font-size: 0.88rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        white-space: nowrap;
        flex-shrink: 0;
        line-height: 1.2;
    }

    /* Tab Navigation */
    .mobile-tabs-nav .btn-tab {
        border: none;
        background: transparent;
        color: #64748b;
        font-size: 0.9rem;
        transition: all 0.3s ease;
    }

    .mobile-tabs-nav .btn-tab.active {
        background-color: #0d6efd;
        color: white;
        box-shadow: 0 4px 12px rgba(13, 110, 253, 0.2);
    }

    .mobile-tabs-nav {
        display: none !important;
    }

    @media (max-width: 766px) {
        .mobile-tabs-nav {
            display: flex !important;
        }

        .match-section-col {
            display: none;
        }

        .match-section-col.active-tab {
            display: block;
        }

        .container-fluid {
            padding-left: 0 !important;
            padding-right: 0 !important;
        }

        .row {
            --bs-gutter-x: 0;
            margin-left: 0;
            margin-right: 0;
        }

        .match-section-col {
            padding-left: 0;
            padding-right: 0;
        }

        .section-header {
            padding-left: 1rem;
            padding-right: 1rem;
        }

        .match-card {
            border-radius: 0 !important;
            margin-bottom: 1rem !important;
        }

        .mobile-tabs-nav {
            margin-left: 1rem;
            margin-right: 1rem;
        }

        .alert {
            margin-left: 1rem;
            margin-right: 1rem;
        }

        .matches-header-bar {
            padding-inline: 1rem;
        }
    }

    @media (max-width: 991.98px) {
        .matches-header-bar {
            flex-direction: column;
            align-items: stretch;
            gap: 0.75rem;
        }

        .matches-page-title {
            font-size: 1.45rem;
        }

        .matches-header-controls {
            flex-direction: column;
            align-items: stretch;
            margin-inline-start: 0;
            inline-size: 100%;
            gap: 0.6rem;
        }

        .matches-filters-row {
            inline-size: 100%;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .matches-filter-tournament {
            flex: 1 1 200px;
            min-inline-size: 0;
        }

        .matches-filter-year {
            flex: 0 0 122px;
            min-inline-size: 112px;
        }

        .matches-filter-pt {
            flex: 1 1 165px;
            min-inline-size: 0;
        }

        .matches-actions-group {
            align-self: flex-start;
        }

        .matches-action-btn {
            block-size: 36px;
            padding-inline: 0.95rem;
            font-size: 0.84rem;
        }
    }

    @media (min-width: 767px) {
        .match-section-col {
            display: block !important;
        }
    }

    /* Responsive */
    @media (max-width: 576px) {
        .matches-list {
            max-height: 500px;
        }

        .section-header h5 {
            font-size: 1.1rem;
        }

        .matches-filter-tournament {
            flex: 1 1 calc(100% - 130px);
        }

        .matches-filter-pt {
            flex: 1 1 100%;
        }
    }

    @media (max-width: 480px) {
        .matches-page-title {
            font-size: 1.3rem;
        }

        .matches-filter-year {
            flex: 0 0 116px;
            min-inline-size: 110px;
        }

        .matches-filter-tournament {
            flex: 1 1 calc(100% - 126px);
        }

        .matches-filter-icon {
            inset-inline-start: 11px;
            font-size: 0.76rem;
        }

        .matches-filter-select {
            block-size: 36px;
            padding: 0.32rem 1.65rem 0.32rem 1.9rem;
            font-size: 0.82rem;
            background-size: 11px 9px;
            background-position: right 0.55rem center;
        }

        .matches-action-btn {
            block-size: 34px;
            padding-inline: 0.88rem;
            font-size: 0.8rem;
        }
    }

    @media (max-width: 400px) {
        .matches-page-title {
            font-size: 1.2rem;
        }

        .matches-filters-row {
            gap: 0.4rem;
        }

        .matches-filter-year {
            flex: 0 0 108px;
            min-inline-size: 104px;
        }

        .matches-filter-tournament {
            flex: 1 1 calc(100% - 116px);
        }

        .matches-filter-icon {
            inset-inline-start: 10px;
            font-size: 0.72rem;
        }

        .matches-filter-select {
            block-size: 34px;
            padding: 0.28rem 1.45rem 0.28rem 1.72rem;
            font-size: 0.76rem;
            background-size: 10px 8px;
            background-position: right 0.45rem center;
        }

        .matches-action-btn {
            block-size: 32px;
            padding-inline: 0.8rem;
            font-size: 0.76rem;
        }
    }

    @media (max-width: 460px),
    (max-width: 400px) {
        .matches-list {
            max-height: none !important;
            height: auto !important;
            overflow-y: visible !important;
        }
    }
</style>

<script>
    function switchTab(tabName, btn) {
        // Update buttons
        document.querySelectorAll('.btn-tab').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');

        // Update sections
        document.querySelectorAll('.match-section-col').forEach(s => s.classList.remove('active-tab'));
        document.getElementById(tabName + '-section').classList.add('active-tab');
    }

    // Header filter navigation for Tournament, Year, and Point Table
    (function () {
        const tournamentSelect = document.getElementById('tournamentFilter');
        const yearSelect = document.getElementById('yearFilter');
        const pointTableSelect = document.getElementById('pointTableFilter');

        function applyMatchFilters(changedSource) {
            const params = new URLSearchParams();
            const yearVal = yearSelect ? yearSelect.value.trim() : '';
            let tournamentVal = tournamentSelect ? tournamentSelect.value.trim() : '';
            let pointTableVal = pointTableSelect ? pointTableSelect.value.trim() : '';

            if (changedSource === 'year' && yearVal) {
                if (tournamentSelect) {
                    const tOpt = tournamentSelect.options[tournamentSelect.selectedIndex];
                    if (tOpt && tOpt.dataset.year && tOpt.dataset.year !== yearVal) {
                        tournamentVal = '';
                    }
                }
                if (pointTableSelect) {
                    const ptOpt = pointTableSelect.options[pointTableSelect.selectedIndex];
                    if (ptOpt && ptOpt.dataset.year && ptOpt.dataset.year !== yearVal) {
                        pointTableVal = '';
                    }
                }
            }

            if (changedSource === 'tournament' && tournamentVal && pointTableSelect) {
                const ptOpt = pointTableSelect.options[pointTableSelect.selectedIndex];
                if (ptOpt && ptOpt.dataset.tournamentId && ptOpt.dataset.tournamentId !== tournamentVal) {
                    pointTableVal = '';
                }
            }

            if (tournamentVal) {
                params.set('tournament_id', tournamentVal);
            }
            if (yearVal) {
                params.set('year', yearVal);
            }
            if (pointTableVal) {
                params.set('point_table_id', pointTableVal);
            }

            const qs = params.toString();
            window.location.href = 'matches.php' + (qs ? '?' + qs : '');
        }

        tournamentSelect?.addEventListener('change', () => applyMatchFilters('tournament'));
        yearSelect?.addEventListener('change', () => applyMatchFilters('year'));
        pointTableSelect?.addEventListener('change', () => applyMatchFilters('point_table'));
    })();

    let lastResponse = {
        upcoming: document.getElementById('upcoming-list').innerHTML.trim(),
        live: document.getElementById('live-list').innerHTML.trim(),
        completed: document.getElementById('completed-list').innerHTML.trim()
    };

    const BASE_POLL_INTERVAL_MS = 5000;
    const MAX_POLL_BACKOFF_MS = 30000;
    let currentPollDelayMs = BASE_POLL_INTERVAL_MS;
    let pollTimerId = null;
    let isPolling = false;
    let lastHandshakeAt = 0;

    function refreshSecurityHandshake() {
        const now = Date.now();
        if (now - lastHandshakeAt < 10000) {
            return;
        }
        lastHandshakeAt = now;
        const frame = document.getElementById('matchesHandshakeFrame');
        if (frame) {
            frame.src = 'get_matches_ajax.php?init=1&t=' + now;
        }
    }

    function scheduleNextPoll(delayMs = currentPollDelayMs) {
        if (pollTimerId) {
            clearTimeout(pollTimerId);
        }
        pollTimerId = setTimeout(pollMatches, delayMs);
    }

    async function pollMatches() {
        if (isPolling) {
            return;
        }
        if (document.hidden) {
            scheduleNextPoll(currentPollDelayMs);
            return;
        }

        isPolling = true;
        const ajaxParams = new URLSearchParams({ source: 'all' });
        const currentParams = new URLSearchParams(window.location.search);
        ['tournament_id', 'year', 'point_table_id'].forEach(key => {
            const val = currentParams.get(key);
            if (val) {
                ajaxParams.set(key, val);
            }
        });

        try {
            const response = await fetch('get_matches_ajax.php?' + ajaxParams.toString(), {
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const contentType = (response.headers.get('content-type') || '').toLowerCase();
            const rawText = await response.text();
            const trimmed = rawText.trim();

            if (!response.ok || trimmed.startsWith('<') || !contentType.includes('application/json')) {
                if (/aes\.js|__test|<html/i.test(trimmed)) {
                    refreshSecurityHandshake();
                }
                currentPollDelayMs = Math.min(currentPollDelayMs * 2, MAX_POLL_BACKOFF_MS);
                return;
            }

            const data = JSON.parse(trimmed);
            if (data && data.error) {
                currentPollDelayMs = Math.min(currentPollDelayMs * 2, MAX_POLL_BACKOFF_MS);
                return;
            }

            currentPollDelayMs = BASE_POLL_INTERVAL_MS;

            if (data.upcoming && data.upcoming.trim() !== lastResponse.upcoming) {
                document.getElementById('upcoming-list').innerHTML = data.upcoming;
                lastResponse.upcoming = data.upcoming.trim();
            }
            if (data.live && data.live.trim() !== lastResponse.live) {
                document.getElementById('live-list').innerHTML = data.live;
                lastResponse.live = data.live.trim();
            }
            if (data.completed && data.completed.trim() !== lastResponse.completed) {
                document.getElementById('completed-list').innerHTML = data.completed;
                lastResponse.completed = data.completed.trim();
            }
        } catch (err) {
            currentPollDelayMs = Math.min(currentPollDelayMs * 2, MAX_POLL_BACKOFF_MS);
            console.warn('Polling retry scheduled:', err && err.message ? err.message : err);
        } finally {
            isPolling = false;
            scheduleNextPoll(currentPollDelayMs);
        }
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden) {
            currentPollDelayMs = BASE_POLL_INTERVAL_MS;
            pollMatches();
        }
    });

    function deleteMatch(matchId, matchCode) {
        if (confirm(`Are you sure you want to delete match "${matchCode}"? This action cannot be undone.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '../admin/delete_match.php';
            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'match_id';
            idInput.value = matchId;
            form.appendChild(idInput);
            document.body.appendChild(form);
            form.submit();
        }
    }

    function stopMatch(matchId, matchCode) {
        if (confirm(`Are you sure you want to stop match "${matchCode}"? It will be moved to upcoming matches.`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.action = '../admin/stop_match.php';
            const idInput = document.createElement('input');
            idInput.type = 'hidden';
            idInput.name = 'match_id';
            idInput.value = matchId;
            form.appendChild(idInput);
            document.body.appendChild(form);
            form.submit();
        }
    }
</script>

<!-- Silent Handshake Iframe for InfinityFree Security -->
<iframe id="matchesHandshakeFrame" src="get_matches_ajax.php?init=1" aria-hidden="true" tabindex="-1"
    onload="if (!pollTimerId) scheduleNextPoll(1500);"
    style="display:none; width:0; height:0; border:0; visibility:hidden;"></iframe>
<script>
    // Fallback start if iframe load takes longer or is blocked
    if (!pollTimerId) {
        scheduleNextPoll(BASE_POLL_INTERVAL_MS);
    }
</script>

<?php require_once '../includes/footer.php'; ?>