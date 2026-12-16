<?php
require_once '../includes/db.php';
// Public access - no login required

// Fetch players with team info
$players = [];
try {
    $stmt = $pdo->query("
        SELECT u.id, u.name, u.email, u.profile_image, u.playing_role, u.created_at,
               t.id as team_id, t.team_name, t.team_code, t.team_logo, t.created_by as team_creator,
               cs.career_runs,
               cs.career_wickets,
               cm.career_matches
        FROM users u
        LEFT JOIN team_players tp ON u.id = tp.player_id
        LEFT JOIN teams t ON tp.team_id = t.id AND t.status = 'active'
        -- Join with Career Stats Subquery
        LEFT JOIN (
            SELECT ms_inner.player_id, 
                   SUM(ms_inner.runs_scored) as career_runs, 
                   SUM(ms_inner.wickets_taken) as career_wickets
            FROM match_statistics ms_inner
            JOIN matches m_inner ON ms_inner.match_id = m_inner.id
            WHERE m_inner.status = 'completed'
            GROUP BY ms_inner.player_id
        ) cs ON u.id = cs.player_id
        -- Join with Career Matches Subquery (Playing 11 in completed matches)
        LEFT JOIN (
            SELECT ms_match.player_id, COUNT(DISTINCT ms_match.match_id) as career_matches
            FROM match_squads ms_match
            JOIN matches m_match ON ms_match.match_id = m_match.id
            WHERE ms_match.playing_11 = 1 AND m_match.status = 'completed'
            GROUP BY ms_match.player_id
        ) cm ON u.id = cm.player_id
        WHERE u.role = 'player'
        ORDER BY u.name ASC
    ");
    $players = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error gracefully
}

// Build distinct Team and Role filter options from loaded players
$teamOptions = [];
$roleOptionsMap = [];
$roleOrder = [
    'batsman' => 1,
    'wicket-keeper' => 2,
    'wicketkeeper' => 2,
    'all-rounder' => 3,
    'allrounder' => 3,
    'bowler' => 4,
];

foreach ($players as $playerRow) {
    $tid = (int) ($playerRow['team_id'] ?? 0);
    $tName = trim((string) ($playerRow['team_name'] ?? ''));
    if ($tid > 0 && $tName !== '' && !isset($teamOptions[$tid])) {
        $teamOptions[$tid] = $tName;
    }

    $roleRaw = trim((string) ($playerRow['playing_role'] ?? ''));
    if ($roleRaw !== '') {
        $roleKey = strtolower($roleRaw);
        if (!isset($roleOptionsMap[$roleKey])) {
            $roleOptionsMap[$roleKey] = $roleRaw;
        }
    }
}
natcasesort($teamOptions);
uksort($roleOptionsMap, static function (string $a, string $b) use ($roleOrder, $roleOptionsMap): int {
    $oa = $roleOrder[$a] ?? 99;
    $ob = $roleOrder[$b] ?? 99;
    if ($oa !== $ob) {
        return $oa <=> $ob;
    }
    return strcasecmp($roleOptionsMap[$a], $roleOptionsMap[$b]);
});
$isAdminUser = (isset($_SESSION['role']) && $_SESSION['role'] === 'admin');

$page_title = "Players List";
require_once '../includes/header.php';
?>

<style>
    /* CSS Variables for Consistency */
    :root {
        --primary-color: #3b82f6;
        --success-light: #dcfce7;
        --warning-light: #fef9c3;
        --bg-gradient: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 100%);
        --card-hover-transform: translateY(-5px);
    }

    body {
        background: #f1f5f9;
    }

    .players-page-container {
        min-height: calc(100vh - 76px);
        background: var(--bg-gradient);
    }

    /* Header, Filters, Tabs & Search Layout */
    .players-controls-grid {
        display: grid;
        grid-template-columns: auto minmax(0, 1fr) auto auto auto;
        grid-template-areas:
            "title spacer filters search action"
            "tabs tabs tabs tabs tabs";
        align-items: center;
        row-gap: 1rem;
        column-gap: 0.65rem;
    }

    .players-controls-grid.no-admin-controls {
        grid-template-columns: auto minmax(0, 1fr) auto auto;
        grid-template-areas:
            "title spacer filters search";
    }

    .players-page-title {
        grid-area: title;
        white-space: nowrap;
        font-size: 1.65rem;
        font-weight: 700;
        line-height: 1.25;
    }

    .players-actions-group {
        grid-area: action;
        display: flex;
        align-items: center;
        justify-content: flex-end;
    }

    .players-create-btn {
        block-size: 40px;
        padding-inline: 1.1rem;
        font-size: 0.9rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        white-space: nowrap;
    }

    .players-filters-row {
        grid-area: filters;
        display: flex;
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.5rem;
        min-inline-size: 0;
    }

    .players-filter-item {
        min-inline-size: 0;
    }

    .players-filter-team {
        flex: 0 1 180px;
        min-inline-size: 135px;
    }

    .players-filter-role {
        flex: 0 1 155px;
        min-inline-size: 120px;
    }

    .players-filter-icon {
        position: absolute;
        inset-inline-start: 13px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 5;
        font-size: 0.82rem;
        pointer-events: none;
    }

    .players-filter-select {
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

    .search-wrapper {
        grid-area: search;
        inline-size: 250px;
        min-inline-size: 0;
    }

    .search-wrapper .form-control {
        block-size: 40px;
        font-size: 0.9rem;
        border: 0;
        box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
    }

    .search-icon {
        position: absolute;
        inset-inline-start: 15px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 5;
        font-size: 0.85rem;
        pointer-events: none;
    }

    .players-tabs-nav {
        grid-area: tabs;
        justify-self: center;
        display: inline-flex;
        flex-wrap: nowrap;
        background: #ffffff;
        padding: 4px;
        border-radius: 50rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.06);
        gap: 4px;
    }

    .icon-circle {
        width: 48px;
        height: 48px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
    }

    .bg-secondary-light {
        background-color: #e2e8f0;
    }

    /* Custom Pills */
    .custom-pills .nav-link {
        color: #64748b;
        font-weight: 600;
        font-size: 0.9rem;
        padding: 0.45rem 1.25rem;
        white-space: nowrap;
        transition: all 0.25s ease;
    }

    .custom-pills .nav-link.active {
        background-color: var(--primary-color);
        color: white;
        box-shadow: 0 4px 6px -1px rgba(59, 130, 246, 0.35);
    }

    /* Player Card */
    .player-card {
        border-radius: 16px;
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        background: white;
        cursor: pointer;
        overflow: hidden;
    }

    .player-card:hover {
        transform: var(--card-hover-transform);
        box-shadow: 0 12px 20px -5px rgba(0, 0, 0, 0.1) !important;
    }

    .player-thumb {
        width: 64px;
        height: 64px;
        object-fit: cover;
        border: 2px solid #f8fafc;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
    }

    .team-badge-sm {
        bottom: -5px;
        right: -5px;
        width: 30px;
        height: 30px;
        background: white;
        border-radius: 50%;
        padding: 3px;
        box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        overflow: hidden;
    }

    .team-badge-sm img {
        width: 100% !important;
        height: 100% !important;
        object-fit: contain !important;
        border-radius: 50%;
    }

    /* Overlays */
    .overlay-backdrop,
    .lightbox-backdrop {
        position: fixed;
        top: 0;
        left: 0;
        width: 100vw;
        height: 100vh;
        background: rgba(15, 23, 42, 0.85);
        /* Slate-900 with opacity */
        backdrop-filter: blur(8px);
        z-index: 1050;
        display: none;
        align-items: center;
        justify-content: center;
        opacity: 0;
        transition: opacity 0.3s ease;
    }

    .overlay-backdrop.show,
    .lightbox-backdrop.show {
        display: flex;
        opacity: 1;
    }

    .overlay-modal {
        background: white;
        width: 90%;
        max-width: 400px;
        border-radius: 24px;
        padding: 30px;
        position: relative;
        transform: scale(0.9);
        transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1);
        box-shadow: 0 25px 50px -12px rgba(0, 0, 0, 0.25);
    }

    .overlay-backdrop.show .overlay-modal {
        transform: scale(1);
    }

    .btn-close-overlay,
    .lightbox-close {
        position: absolute;
        top: 15px;
        right: 20px;
        background: none;
        border: none;
        font-size: 1.5rem;
        color: #94a3b8;
        cursor: pointer;
        transition: color 0.2s;
        z-index: 10;
    }

    .btn-close-overlay:hover,
    .lightbox-close:hover {
        color: #ef4444;
    }

    .overlay-avatar {
        width: 140px;
        height: 140px;
        border-radius: 50%;
        object-fit: cover;
        border: 4px solid white;
    }

    .overlay-avatar-wrapper {
        position: relative;
        width: 140px;
        height: 140px;
    }

    .lightbox-img {
        max-width: 90%;
        max-height: 85vh;
        border-radius: 12px;
        transform: scale(0.95);
        transition: transform 0.3s;
    }

    .lightbox-backdrop.show .lightbox-img {
        transform: scale(1);
    }

    .lightbox-close {
        top: 20px;
        right: 20px;
        color: white;
        font-size: 2rem;
    }

    @media (max-width: 991.98px) {
        .players-controls-grid,
        .players-controls-grid.no-admin-controls {
            grid-template-columns: minmax(0, 1fr) auto;
            grid-template-areas:
                "title action"
                "filters filters"
                "tabs tabs"
                "search search";
            row-gap: 0.7rem;
            column-gap: 0.5rem;
        }

        .players-controls-grid.no-admin-controls {
            grid-template-areas:
                "title title"
                "filters filters"
                "search search";
        }

        .players-page-title {
            justify-self: start;
            font-size: 1.45rem;
        }

        .players-actions-group {
            justify-self: end;
        }

        .players-filters-row {
            inline-size: 100%;
            gap: 0.5rem;
        }

        .players-filter-team,
        .players-filter-role {
            flex: 1 1 0;
            min-inline-size: 0;
        }

        .players-tabs-nav {
            inline-size: 100%;
            justify-self: stretch;
        }

        .players-tabs-nav .nav-item {
            flex: 1 1 0;
        }

        .custom-pills .nav-link {
            inline-size: 100%;
            text-align: center;
            padding: 0.45rem 0.6rem;
        }

        .search-wrapper {
            inline-size: 100%;
        }
    }

    @media (max-width: 480px) {
        .players-controls-grid,
        .players-controls-grid.no-admin-controls {
            row-gap: 0.58rem;
        }

        .players-page-title {
            font-size: 1.25rem;
        }

        .players-create-btn {
            block-size: 34px;
            padding-inline: 0.85rem;
            font-size: 0.8rem;
        }

        .players-filters-row {
            gap: 0.4rem;
        }

        .players-filter-icon {
            inset-inline-start: 11px;
            font-size: 0.76rem;
        }

        .players-filter-select {
            block-size: 36px;
            padding: 0.3rem 1.55rem 0.3rem 1.85rem;
            font-size: 0.82rem;
            background-size: 11px 9px;
            background-position: right 0.5rem center;
        }

        .custom-pills .nav-link {
            font-size: 0.82rem;
            padding: 0.38rem 0.45rem;
        }

        .search-wrapper .form-control {
            block-size: 37px;
            font-size: 0.84rem;
        }
    }

    @media (max-width: 400px) {
        .players-controls-grid,
        .players-controls-grid.no-admin-controls {
            row-gap: 0.52rem;
            column-gap: 0.35rem;
        }

        .players-page-title {
            font-size: 1.12rem;
        }

        .players-page-title i {
            margin-right: 0.38rem !important;
        }

        .players-create-btn {
            block-size: 31px;
            padding-inline: 0.7rem;
            font-size: 0.74rem;
        }

        .players-create-btn i {
            margin-right: 0.3rem !important;
        }

        .players-filters-row {
            gap: 0.35rem;
        }

        .players-filter-icon {
            inset-inline-start: 9px;
            font-size: 0.7rem;
        }

        .players-filter-select {
            block-size: 34px;
            padding: 0.25rem 1.35rem 0.25rem 1.62rem;
            font-size: 0.76rem;
            background-size: 9px 7px;
            background-position: right 0.42rem center;
        }

        .custom-pills .nav-link {
            font-size: 0.76rem;
            padding: 0.34rem 0.35rem;
        }

        .search-wrapper .form-control {
            block-size: 35px;
            font-size: 0.8rem;
            padding-left: 2.3rem !important;
        }

        .search-icon {
            inset-inline-start: 12px;
            font-size: 0.78rem;
        }
    }
</style>

<div class="players-page-container">
    <div class="container-fluid py-4" style="max-width: 1600px;">
        <!-- Header, Filters, Status Tabs & Search -->
        <div id="playersControlsGrid" class="players-controls-grid <?= $isAdminUser ? '' : 'no-admin-controls' ?> mb-4">
            <h2 class="players-page-title text-dark m-0">
                <i class="fas fa-users me-2 text-primary"></i>Players Directory
            </h2>

            <?php if ($isAdminUser): ?>
                <div class="players-actions-group">
                    <a href="../admin/create_team.php" class="btn btn-primary rounded-pill shadow-sm players-create-btn">
                        <i class="fas fa-plus me-1"></i>Create Team
                    </a>
                </div>
            <?php endif; ?>

            <div class="players-filters-row">
                <div class="players-filter-item players-filter-team position-relative">
                    <i class="fas fa-shield-alt text-muted players-filter-icon" aria-hidden="true"></i>
                    <select id="teamFilter" class="form-select players-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter players by team">
                        <option value="">All Teams</option>
                        <?php foreach ($teamOptions as $tid => $tName): ?>
                            <option value="<?= (int) $tid ?>"><?= htmlspecialchars($tName) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="players-filter-item players-filter-role position-relative">
                    <i class="fas fa-user-tag text-muted players-filter-icon" aria-hidden="true"></i>
                    <select id="roleFilter" class="form-select players-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter players by playing role">
                        <option value="">All Roles</option>
                        <?php foreach ($roleOptionsMap as $roleKey => $roleLabel): ?>
                            <option value="<?= htmlspecialchars($roleKey) ?>"><?= htmlspecialchars($roleLabel) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>

            <?php if ($isAdminUser): ?>
                <ul class="nav nav-pills custom-pills players-tabs-nav" id="playerTabs" role="tablist">
                    <li class="nav-item" role="presentation">
                        <button class="nav-link active rounded-pill" id="selected-tab" data-status="selected" type="button">
                            Selected
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link rounded-pill" id="available-tab" data-status="available" type="button">
                            Available
                        </button>
                    </li>
                    <li class="nav-item" role="presentation">
                        <button class="nav-link rounded-pill" id="all-tab" data-status="all" type="button">
                            Show All
                        </button>
                    </li>
                </ul>
            <?php endif; ?>

            <div class="search-wrapper position-relative">
                <i class="fas fa-search search-icon text-muted" aria-hidden="true"></i>
                <input type="text" id="searchPlayers" class="form-control ps-5 rounded-pill"
                    placeholder="Search name, team, or role..." aria-label="Search players by name, team, or role">
            </div>
        </div>

        <!-- Empty State -->
        <?php if (empty($players)): ?>
            <div class="empty-state text-center py-5">
                <div class="mb-3">
                    <div class="icon-circle bg-secondary-light mx-auto" style="width: 80px; height: 80px; font-size: 2rem;">
                        <i class="fas fa-user-friends text-secondary"></i>
                    </div>
                </div>
                <h4 class="text-muted fw-bold">No players found</h4>
                <p class="text-muted">The player roster is currently empty.</p>
            </div>
        <?php else: ?>

            <!-- Unified Players Grid -->
            <?php
            // Check if user is player to show sections
            $showSections = isset($_SESSION['role']) && $_SESSION['role'] == 'player';

            if ($showSections) {
                $myTeamPlayers = [];
                $otherTeamsPlayers = [];
                $notSelectedPlayers = [];
                $currentUserId = $_SESSION['user_id'];

                // Find current user's team ID
                $myTeamId = null;
                foreach ($players as $p) {
                    if ($p['id'] == $currentUserId) {
                        $myTeamId = $p['team_id'];
                        break;
                    }
                }

                foreach ($players as $player) {
                    if (empty($player['team_name'])) {
                        $notSelectedPlayers[] = $player;
                    } elseif ($player['team_creator'] == $currentUserId || ($myTeamId && $player['team_id'] == $myTeamId)) {
                        $myTeamPlayers[] = $player;
                    } else {
                        $otherTeamsPlayers[] = $player;
                    }
                }

                // Sort Other Teams Players by Team Name then Player Name
                usort($otherTeamsPlayers, function ($a, $b) {
                    if ($a['team_name'] === $b['team_name']) {
                        return strcmp($a['name'], $b['name']);
                    }
                    return strcmp($a['team_name'], $b['team_name']);
                });

                $sections = [
                    ['title' => 'My Team Players', 'players' => $myTeamPlayers, 'class' => 'text-primary'],
                    ['title' => 'Other Teams Players', 'players' => $otherTeamsPlayers, 'class' => 'text-dark'],
                    ['title' => 'Not Selected Players', 'players' => $notSelectedPlayers, 'class' => 'text-muted']
                ];
            } else {
                // Admin/Guest sees all in one list
                $sections = [
                    ['title' => '', 'players' => $players, 'class' => '']
                ];
            }
            ?>

            <?php foreach ($sections as $section): ?>
                <?php if (!empty($section['players'])): ?>
                    <div class="player-section-block">
                        <?php if ($showSections): ?>
                            <h4 class="mb-3 fw-bold border-bottom pb-2 mt-4 <?= $section['class'] ?>">
                                <?= htmlspecialchars($section['title']) ?>
                                <span class="badge bg-light text-dark border ms-2 small section-count-badge" style="font-size: 0.6em; vertical-align: middle;">
                                    <?= count($section['players']) ?>
                                </span>
                            </h4>
                        <?php endif; ?>

                        <div class="row g-4"
                            id="playersGrid<?= $showSections ? '-' . preg_replace('/[^a-zA-Z0-9]/', '', $section['title']) : '' ?>">
                            <?php foreach ($section['players'] as $player):
                                $status = !empty($player['team_name']) ? 'selected' : 'available';
                                $defaultAvatar = '../assets/images/default_player.png';
                                $playerImg = $player['profile_image'] ? '../uploads/users/' . htmlspecialchars($player['profile_image']) : $defaultAvatar;
                                $teamLogo = $player['team_logo'] ? '../uploads/teams/' . htmlspecialchars($player['team_logo']) : null;
                                $roleKey = strtolower(trim((string) ($player['playing_role'] ?? '')));
                                ?>
                                <div class="col-12 col-md-6 col-lg-4 col-xl-3 player-item" data-selection-status="<?= $status ?>"
                                    data-player-id="<?= $player['id'] ?>" data-team-id="<?= (int) ($player['team_id'] ?? 0) ?>"
                                    data-role-key="<?= htmlspecialchars($roleKey) ?>"
                                    data-name="<?= htmlspecialchars($player['name']) ?>"
                                    data-role="<?= htmlspecialchars($player['playing_role']) ?>"
                                    data-matches="<?= $player['career_matches'] ?: 0 ?>" data-runs="<?= $player['career_runs'] ?: 0 ?>"
                                    data-wickets="<?= $player['career_wickets'] ?: 0 ?>"
                                    data-team="<?= $player['team_name'] ?: 'Available' ?>" data-image="<?= $playerImg ?>">

                                <div class="card h-100 border-0 shadow-sm player-card">
                                    <div class="card-body p-3">
                                        <div class="d-flex align-items-center mb-3">
                                            <div class="position-relative flex-shrink-0">
                                                <img src="<?= $playerImg ?>" alt="<?= htmlspecialchars($player['name']) ?>"
                                                    class="rounded-circle player-thumb cursor-pointer">
                                                <?php if ($teamLogo): ?>
                                                    <div class="team-badge-sm position-absolute"
                                                        title="<?= htmlspecialchars($player['team_name']) ?>">
                                                        <img src="<?= $teamLogo ?>" alt="Team">
                                                    </div>
                                                <?php endif; ?>
                                            </div>

                                            <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                                                <div class="position-absolute top-0 end-0 m-2 text-danger delete-player-btn"
                                                     onclick="deletePlayer(<?= $player['id'] ?>, event)"
                                                     title="Delete Player">
                                                    <div class="icon-circle bg-danger-subtle"
                                                        style="width: 32px; height: 32px; font-size: 0.9rem;">
                                                        <i class="fas fa-trash-alt"></i>
                                                    </div>
                                                </div>
                                            <?php endif; ?>
                                            <div class="ms-3 overflow-hidden">
                                                <h6 class="player-name fw-bold text-truncate mb-0">
                                                    <?= htmlspecialchars($player['name']) ?>
                                                </h6>
                                                <div class="player-badge-role text-muted small text-truncate">
                                                    <?= htmlspecialchars($player['playing_role']) ?>
                                                </div>
                                                <?php if ($player['team_name']): ?>
                                                    <span
                                                        class="badge bg-success-subtle text-success border border-success-subtle rounded-pill mt-1 fw-normal"
                                                        style="font-size: 0.7rem;">
                                                        <?= htmlspecialchars($player['team_name']) ?>
                                                    </span>
                                                <?php else: ?>
                                                    <span
                                                        class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-pill mt-1 fw-normal"
                                                        style="font-size: 0.7rem;">
                                                        Available
                                                    </span>
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="player-stats-mini row g-0 text-center rounded-3 bg-light py-2">
                                            <div class="col-4 border-end">
                                                <div class="fw-bold text-dark"><?= $player['career_matches'] ?: 0 ?></div>
                                                <div class="text-muted" style="font-size: 0.65rem;">MAT</div>
                                            </div>
                                            <div class="col-4 border-end">
                                                <div class="fw-bold text-dark"><?= $player['career_runs'] ?: 0 ?></div>
                                                <div class="text-muted" style="font-size: 0.65rem;">RUNS</div>
                                            </div>
                                            <div class="col-4">
                                                <div class="fw-bold text-dark"><?= $player['career_wickets'] ?: 0 ?></div>
                                                <div class="text-muted" style="font-size: 0.65rem;">WKTS</div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        </div>
                    </div>
                <?php endif; ?>
            <?php endforeach; ?>

            <div id="noFilterMatchState" class="empty-state text-center py-5 d-none">
                <div class="mb-3">
                    <div class="icon-circle bg-secondary-light mx-auto" style="width: 72px; height: 72px; font-size: 1.75rem;">
                        <i class="fas fa-filter text-secondary"></i>
                    </div>
                </div>
                <h5 class="text-muted fw-bold">No players match your filters</h5>
                <p class="text-muted small mb-0">Try changing the team, role, tab, or search term.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Player Details Overlay -->
<div id="playerOverlay" class="overlay-backdrop">
    <div class="overlay-modal">
        <button class="btn-close-overlay"><i class="fas fa-times"></i></button>

        <div class="text-center mb-4">
            <div class="overlay-avatar-wrapper mx-auto mb-3">
                <img src="" id="overlayImg" alt="Player" class="overlay-avatar shadow">
            </div>
            <h3 id="overlayName" class="fw-bold mb-1"></h3>
            <div id="overlayTeam" class="text-primary fw-bold mb-1"></div>
            <span id="overlayRole" class="badge bg-secondary rounded-pill px-3 py-2 mb-3"></span>

            <div class="player-stats-mini row g-0 text-center rounded-3 bg-light py-2 mb-4">
                <div class="col-4 border-end">
                    <div id="overlayMatches" class="fw-bold text-dark">-</div>
                    <div class="text-muted" style="font-size: 0.7rem;">MATCHES</div>
                </div>
                <div class="col-4 border-end">
                    <div id="overlayRuns" class="fw-bold text-dark">-</div>
                    <div class="text-muted" style="font-size: 0.7rem;">RUNS</div>
                </div>
                <div class="col-4">
                    <div id="overlayWickets" class="fw-bold text-dark">-</div>
                    <div class="text-muted" style="font-size: 0.7rem;">WICKETS</div>
                </div>
            </div>
        </div>

        <div class="d-grid">
            <a href="#" id="viewStatsBtn" class="btn btn-primary btn-lg rounded-pill shadow-sm">
                <i class="fas fa-chart-bar me-2"></i>View Full Profile
            </a>
        </div>
    </div>
</div>

<!-- Image Lightbox -->
<div id="imageLightbox" class="lightbox-backdrop">
    <button class="lightbox-close"><i class="fas fa-times"></i></button>
    <img src="" id="lightboxImg" class="lightbox-img shadow-lg" alt="Full View">
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        const searchInput = document.getElementById('searchPlayers');
        const teamFilter = document.getElementById('teamFilter');
        const roleFilter = document.getElementById('roleFilter');
        const tabButtons = document.querySelectorAll('#playerTabs button');
        const noMatchState = document.getElementById('noFilterMatchState');

        // Overlays
        const playerOverlay = document.getElementById('playerOverlay');
        const imageLightbox = document.getElementById('imageLightbox');

        // Elements
        const overlayImg = document.getElementById('overlayImg');
        const overlayName = document.getElementById('overlayName');
        const overlayTeam = document.getElementById('overlayTeam');
        const overlayRole = document.getElementById('overlayRole');
        const overlayMatches = document.getElementById('overlayMatches');
        const overlayRuns = document.getElementById('overlayRuns');
        const overlayWickets = document.getElementById('overlayWickets');
        const viewStatsBtn = document.getElementById('viewStatsBtn');
        const lightboxImg = document.getElementById('lightboxImg');

        let currentStatusFilter = 'selected'; // Default for admin
        if (!document.querySelector('#playerTabs')) currentStatusFilter = 'all'; // Default for public

        function setActiveStatusTab(status) {
            currentStatusFilter = status;
            tabButtons.forEach(btn => {
                btn.classList.toggle('active', btn.dataset.status === status);
            });
        }

        function filterPlayers() {
            const term = searchInput.value.toLowerCase().trim();
            const selectedTeamId = teamFilter ? teamFilter.value.trim() : '';
            const selectedRoleKey = roleFilter ? roleFilter.value.trim().toLowerCase() : '';
            const cards = document.querySelectorAll('.player-item');
            let totalVisible = 0;

            cards.forEach(card => {
                const status = card.dataset.selectionStatus;
                const name = (card.dataset.name || '').toLowerCase();
                const role = (card.dataset.role || '').toLowerCase();
                const roleKey = (card.dataset.roleKey || role).toLowerCase();
                const team = (card.dataset.team || '').toLowerCase();
                const teamId = String(card.dataset.teamId || '0');

                const matchesSearch = !term || name.includes(term) || role.includes(term) || team.includes(term);
                const matchesStatus = (currentStatusFilter === 'all') || (status === currentStatusFilter);
                const matchesTeam = !selectedTeamId || teamId === selectedTeamId;
                const matchesRole = !selectedRoleKey || roleKey === selectedRoleKey;

                if (matchesSearch && matchesStatus && matchesTeam && matchesRole) {
                    card.classList.remove('d-none');
                    totalVisible++;
                } else {
                    card.classList.add('d-none');
                }
            });

            document.querySelectorAll('.player-section-block').forEach(sectionBlock => {
                const visibleInSection = sectionBlock.querySelectorAll('.player-item:not(.d-none)').length;
                sectionBlock.classList.toggle('d-none', visibleInSection === 0);
                const badge = sectionBlock.querySelector('.section-count-badge');
                if (badge) {
                    badge.textContent = String(visibleInSection);
                }
            });

            if (noMatchState) {
                noMatchState.classList.toggle('d-none', totalVisible > 0);
            }
        }

        // Event Listeners for Filters
        searchInput.addEventListener('input', filterPlayers);

        if (teamFilter) {
            teamFilter.addEventListener('change', () => {
                if (teamFilter.value && currentStatusFilter === 'available' && tabButtons.length > 0) {
                    setActiveStatusTab('selected');
                }
                filterPlayers();
            });
        }

        if (roleFilter) {
            roleFilter.addEventListener('change', filterPlayers);
        }

        tabButtons.forEach(btn => {
            btn.addEventListener('click', () => {
                const nextStatus = btn.dataset.status;
                if (nextStatus === 'available' && teamFilter && teamFilter.value) {
                    teamFilter.value = '';
                }
                setActiveStatusTab(nextStatus);
                filterPlayers();
            });
        });

        // Run initial filter
        filterPlayers();

        // Interaction Delegate
        document.addEventListener('click', function (e) {
            // Find closest player card or thumb
            const card = e.target.closest('.player-card');
            const imgTrigger = e.target.closest('.player-thumb');

            // If not clicking a card, ignore
            if (!card) return;

            // Prevent default behavior if needed (though div doesn't have default)
            // e.preventDefault();

            const parentItem = card.closest('.player-item');
            if (!parentItem) return;

            // If clicked on image specifically -> Lightbox
            if (imgTrigger) {
                e.preventDefault(); // Stop any link behavior if wrapped
                e.stopPropagation();

                // Get image source from data attribute or fallback to img src
                const imgSrc = parentItem.dataset.image || imgTrigger.src;
                lightboxImg.src = imgSrc;

                openModal(imageLightbox);
                return;
            }

            // Else -> Player Details Overlay
            // Avoid Admin Delete Button triggering this
            if (e.target.closest('.delete-player-btn')) return;

            overlayImg.src = parentItem.dataset.image;
            overlayName.textContent = parentItem.dataset.name;

            const teamName = parentItem.dataset.team;
            overlayTeam.textContent = (teamName && teamName !== 'Available') ? teamName : 'Available Player';
            overlayTeam.className = (teamName && teamName !== 'Available') ? 'text-success fw-bold mb-1' : 'text-warning fw-bold mb-1';

            overlayRole.textContent = parentItem.dataset.role;
            overlayMatches.textContent = parentItem.dataset.matches;
            overlayRuns.textContent = parentItem.dataset.runs;
            overlayWickets.textContent = parentItem.dataset.wickets;
            viewStatsBtn.href = `../view/view_player_profile.php?player_id=${parentItem.dataset.playerId}`;

            openModal(playerOverlay);
        });

        // Modal Helpers
        function openModal(el) {
            el.classList.add('show');
            document.body.style.overflow = 'hidden';
        }

        function closeModal(el) {
            el.classList.remove('show');
            document.body.style.overflow = '';
        }

        // Close buttons
        playerOverlay.querySelector('.btn-close-overlay').addEventListener('click', () => closeModal(playerOverlay));
        imageLightbox.querySelector('.lightbox-close').addEventListener('click', () => closeModal(imageLightbox));

        // Click outside to close
        [playerOverlay, imageLightbox].forEach(el => {
            el.addEventListener('click', (e) => {
                if (e.target === el) closeModal(el);
            });
        });

        // ESC key close
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeModal(playerOverlay);
                closeModal(imageLightbox);
            }
        });

        // 🗑️ Delete Player Function
        window.deletePlayer = function(playerId, event) {
            if (event) {
                event.preventDefault();
                event.stopPropagation();
            }

            if (!confirm('WARNING: Are you sure you want to delete this player? This action cannot be undone.')) {
                return;
            }

            // Find the player card element
            const playerCard = document.querySelector(`.player-item[data-player-id="${playerId}"]`);
            if (!playerCard) return;

            const deleteBtn = playerCard.querySelector('.delete-player-btn');
            if (deleteBtn && deleteBtn.dataset.deleting === '1') return;
            if (deleteBtn) {
                deleteBtn.dataset.deleting = '1';
                deleteBtn.style.pointerEvents = 'none';
                deleteBtn.style.opacity = '0.5';
            }

            // Make AJAX Request
            const formData = new FormData();
            formData.append('player_id', playerId);

            fetch('../admin/delete_player_ajax.php', {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Smoothly remove from UI
                    playerCard.style.transition = 'all 0.5s ease';
                    playerCard.style.opacity = '0';
                    playerCard.style.transform = 'scale(0.8)';
                    
                    setTimeout(() => {
                        playerCard.remove();
                        filterPlayers();
                        // Check if grid is empty, show empty state if needed
                        const remainingCards = document.querySelectorAll('.player-item');
                        if (remainingCards.length === 0) {
                            location.reload(); // Refresh to show empty state
                        }
                    }, 500);
                } else {
                    if (deleteBtn) {
                        deleteBtn.dataset.deleting = '0';
                        deleteBtn.style.pointerEvents = '';
                        deleteBtn.style.opacity = '';
                    }
                    alert('Error: ' + (data.message || 'Failed to delete player.'));
                }
            })
            .catch(error => {
                console.error('Error:', error);
                if (deleteBtn) {
                    deleteBtn.dataset.deleting = '0';
                    deleteBtn.style.pointerEvents = '';
                    deleteBtn.style.opacity = '';
                }
                alert('An error occurred while deleting the player.');
            });
        };
    });
</script>

<?php require_once '../includes/footer.php'; ?>