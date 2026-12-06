<?php
require_once '../includes/db.php';
require_once '../includes/point_table_helpers.php';
// Public access - no login required

ensurePointTableSchema($pdo);

// Handle delete action
if (isset($_GET['delete']) && is_numeric($_GET['delete'])) {
    try {
        $point_table_id = (int) $_GET['delete'];

        // Start transaction
        $pdo->beginTransaction();

        // Delete point table entries first
        $stmt = $pdo->prepare("DELETE FROM point_table_entries WHERE point_table_id = ?");
        $stmt->execute([$point_table_id]);

        // Delete point table
        $stmt = $pdo->prepare("DELETE FROM point_tables WHERE id = ?");
        $stmt->execute([$point_table_id]);

        $pdo->commit();

        // Redirect preserving active filters
        $redirect_params = ['deleted' => 1];
        if (isset($_GET['tournament_id']) && ctype_digit((string) $_GET['tournament_id'])) {
            $redirect_params['tournament_id'] = (int) $_GET['tournament_id'];
        }
        if (isset($_GET['year']) && ctype_digit((string) $_GET['year'])) {
            $redirect_params['year'] = (int) $_GET['year'];
        }
        if (!empty($_GET['table_type'])) {
            $redirect_params['table_type'] = trim((string) $_GET['table_type']);
        }
        header("Location: point_tables.php?" . http_build_query($redirect_params));
        exit();
    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $error = "Failed to delete point table: " . $e->getMessage();
    }
}

// Handle success messages
$success_message = '';
if (isset($_GET['success'])) {
    $success_message = 'Point table created successfully!';
} elseif (isset($_GET['deleted'])) {
    $success_message = 'Point table deleted successfully!';
} elseif (isset($_GET['updated'])) {
    $success_message = 'Point table updated successfully!';
}

// Fetch tournaments & existing years for filters
$tournaments = [];
$available_years_map = [];
try {
    $stmt = $pdo->query("
        SELECT id, tournament_name, tournament_year, start_date
        FROM tournaments
        ORDER BY COALESCE(NULLIF(tournament_year, 0), YEAR(start_date)) DESC, tournament_name ASC
    ");
    while ($tRow = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $effYear = 0;
        if (!empty($tRow['tournament_year'])) {
            $effYear = (int) $tRow['tournament_year'];
        } elseif (!empty($tRow['start_date'])) {
            $ts = strtotime($tRow['start_date']);
            if ($ts !== false) {
                $effYear = (int) date('Y', $ts);
            }
        }
        $tRow['effective_year'] = $effYear;
        if ($effYear > 0) {
            $available_years_map[$effYear] = true;
        }
        $tournaments[] = $tRow;
    }
} catch (PDOException $e) {
    // Handle error
}

$available_years = array_keys($available_years_map);
rsort($available_years, SORT_NUMERIC);

// Gather Point Table Type options (standard types + any legacy DB values)
$type_options = POINT_TABLE_TYPES;
try {
    $dbTypes = $pdo->query("SELECT DISTINCT table_type FROM point_tables WHERE table_type IS NOT NULL AND TRIM(table_type) != ''")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($dbTypes as $dt) {
        $dtTrim = trim((string) $dt);
        if ($dtTrim !== '' && !in_array($dtTrim, $type_options, true)) {
            $type_options[] = $dtTrim;
        }
    }
} catch (PDOException $e) {}

// Resolve active filters
$requested_year = isset($_GET['year']) && ctype_digit((string) $_GET['year']) ? (int) $_GET['year'] : 0;
$selected_year = ($requested_year > 0 && isset($available_years_map[$requested_year])) ? $requested_year : 0;

$selected_tournament_id = isset($_GET['tournament_id']) && ctype_digit((string) $_GET['tournament_id']) ? (int) $_GET['tournament_id'] : 0;
if ($selected_year > 0 && $selected_tournament_id > 0) {
    $matchesYear = false;
    foreach ($tournaments as $tRow) {
        if ((int) $tRow['id'] === $selected_tournament_id && (int) $tRow['effective_year'] === $selected_year) {
            $matchesYear = true;
            break;
        }
    }
    if (!$matchesYear) {
        $selected_tournament_id = 0;
    }
}

$requested_type = trim((string) ($_GET['table_type'] ?? ''));
$selected_type = in_array($requested_type, $type_options, true) ? $requested_type : '';

$filtered_tournament_options = $selected_year > 0
    ? array_values(array_filter($tournaments, static function ($tRow) use ($selected_year) {
        return (int) ($tRow['effective_year'] ?? 0) === $selected_year;
    }))
    : $tournaments;

// Fetch point tables with applied filters
$pointTables = [];
try {
    $sql = "
        SELECT pt.*, t.tournament_name, t.tournament_year, t.start_date,
               COUNT(DISTINCT pte.team_id) as team_count,
               (SELECT GROUP_CONCAT(t2.team_logo) FROM point_table_entries pte2 JOIN teams t2 ON pte2.team_id = t2.id WHERE pte2.point_table_id = pt.id) as team_logos,
               (SELECT COUNT(*) FROM matches m 
                WHERE m.status = 'completed'
                AND m.team1_id IN (SELECT team_id FROM point_table_entries WHERE point_table_id = pt.id)
                AND m.team2_id IN (SELECT team_id FROM point_table_entries WHERE point_table_id = pt.id)
               ) as match_count,
               (SELECT SUM(bbb.runs_scored + bbb.extra_runs) 
                FROM ball_by_ball bbb 
                JOIN matches m ON bbb.match_id = m.id 
                WHERE (
                    (m.team1_id IN (SELECT team_id FROM point_table_entries WHERE point_table_id = pt.id))
                    OR 
                    (m.team2_id IN (SELECT team_id FROM point_table_entries WHERE point_table_id = pt.id))
                )
               ) as total_runs
        FROM point_tables pt
        LEFT JOIN tournaments t ON pt.tournament_id = t.id
        LEFT JOIN point_table_entries pte ON pt.id = pte.point_table_id
        WHERE 1=1
    ";

    $params = [];
    if ($selected_tournament_id > 0) {
        $sql .= " AND pt.tournament_id = ?";
        $params[] = $selected_tournament_id;
    }
    if ($selected_year > 0) {
        $sql .= " AND COALESCE(NULLIF(t.tournament_year, 0), YEAR(t.start_date)) = ?";
        $params[] = $selected_year;
    }
    if ($selected_type !== '') {
        $sql .= " AND pt.table_type = ?";
        $params[] = $selected_type;
    }

    $sql .= " GROUP BY pt.id ORDER BY pt.created_at DESC";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $pointTables = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Handle error
}

$page_title = "Point Tables";
require_once '../includes/header.php';
?>

<style>
    /* Global Styles */
    .letter-spacing-2 {
        letter-spacing: 2px;
    }

    /* Point Table Card */
    .point-table-card {
        transition: transform 0.3s cubic-bezier(0.34, 1.56, 0.64, 1), box-shadow 0.3s ease;
        background: #fff;
    }

    .point-table-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 20px 40px -10px rgba(0, 0, 0, 0.15) !important;
    }

    .team-avatar-wrapper {
        margin-left: -12px;
        transition: transform 0.2s ease;
    }

    .team-avatar-wrapper:first-child {
        margin-left: 0;
    }

    .team-avatar-wrapper:hover {
        transform: translateY(-3px) scale(1.1);
        z-index: 10 !important;
    }

    .team-avatar-wrapper img {
        width: 36px;
        height: 36px;
        object-fit: contain;
        background: #fff;
    }

    .point-system-grid {
        background: #f8fafc;
        border: 1px dashed #cbd5e1;
    }

    /* Dropdown */
    .dropdown-item:active {
        background-color: #e9ecef;
        color: #1e293b;
    }

    /* Header & Filters Bar */
    .pt-header-bar {
        display: flex;
        flex-direction: row;
        justify-content: space-between;
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.9rem;
    }

    .pt-page-title {
        white-space: nowrap;
        flex-shrink: 0;
        font-size: 1.55rem;
        line-height: 1.25;
    }

    .pt-header-controls {
        display: flex;
        flex-direction: row;
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.6rem;
        margin-inline-start: auto;
        min-inline-size: 0;
    }

    .pt-filters-row {
        display: flex;
        flex-direction: row;
        align-items: center;
        flex-wrap: nowrap;
        gap: 0.5rem;
    }

    .pt-filter-tournament {
        width: 195px;
        min-inline-size: 155px;
    }

    .pt-filter-year {
        width: 134px;
        min-inline-size: 124px;
        flex-shrink: 0;
    }

    .pt-filter-type {
        width: 155px;
        min-inline-size: 132px;
        flex-shrink: 0;
    }

    .pt-filter-icon {
        position: absolute;
        left: 13px;
        top: 50%;
        transform: translateY(-50%);
        z-index: 5;
        font-size: 0.82rem;
        pointer-events: none;
    }

    .pt-filter-select {
        height: 40px;
        padding: 0.4rem 2rem 0.4rem 2.2rem;
        font-size: 0.88rem;
        font-weight: 500;
        color: #1e293b;
        background-color: #ffffff;
        cursor: pointer;
        text-overflow: ellipsis;
    }

    .pt-create-btn {
        height: 40px;
        padding: 0 1.05rem;
        font-size: 0.88rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        white-space: nowrap;
        flex-shrink: 0;
        line-height: 1.2;
    }

    /* Responsive Adjustments */
    @media (max-width: 991.98px) {
        .pt-header-bar {
            flex-direction: column;
            align-items: stretch;
            gap: 0.75rem;
        }

        .pt-page-title {
            font-size: 1.45rem;
        }

        .pt-header-controls {
            flex-direction: column;
            align-items: stretch;
            margin-inline-start: 0;
            width: 100%;
            gap: 0.65rem;
        }

        .pt-filters-row {
            width: 100%;
            flex-wrap: wrap;
            gap: 0.5rem;
        }

        .pt-filter-tournament {
            flex: 1 1 200px;
            width: auto;
            min-inline-size: 0;
        }

        .pt-filter-year {
            flex: 0 0 auto;
            width: 122px;
            min-inline-size: 112px;
        }

        .pt-filter-type {
            flex: 1 1 150px;
            width: auto;
            min-inline-size: 130px;
        }

        .pt-create-btn {
            align-self: flex-start;
            height: 36px;
            padding: 0 0.95rem;
            font-size: 0.84rem;
        }
    }

    @media (max-width: 576px) {
        .team-avatar-wrapper img {
            width: 30px;
            height: 30px;
        }

        .pt-filter-tournament {
            flex: 1 1 calc(100% - 130px);
        }

        .pt-filter-type {
            flex: 1 1 100%;
        }
    }

    @media (max-width: 480px) {
        .pt-page-title {
            font-size: 1.3rem;
        }

        .pt-filter-year {
            width: 116px;
            min-inline-size: 110px;
        }

        .pt-filter-tournament {
            flex: 1 1 calc(100% - 126px);
        }

        .pt-filter-icon {
            left: 11px;
            font-size: 0.76rem;
        }

        .pt-filter-select {
            height: 36px;
            padding: 0.32rem 1.65rem 0.32rem 1.9rem;
            font-size: 0.82rem;
            background-size: 11px 9px;
            background-position: right 0.55rem center;
        }

        .pt-create-btn {
            height: 34px;
            padding: 0 0.88rem;
            font-size: 0.8rem;
        }
    }

    @media (max-width: 400px) {
        .pt-page-title {
            font-size: 1.2rem;
        }

        .pt-filters-row {
            gap: 0.4rem;
        }

        .pt-filter-year {
            width: 108px;
            min-inline-size: 104px;
        }

        .pt-filter-tournament {
            flex: 1 1 calc(100% - 116px);
        }

        .pt-filter-icon {
            left: 10px;
            font-size: 0.72rem;
        }

        .pt-filter-select {
            height: 34px;
            padding: 0.28rem 1.45rem 0.28rem 1.72rem;
            font-size: 0.76rem;
            background-size: 10px 8px;
            background-position: right 0.45rem center;
        }

        .pt-create-btn {
            height: 32px;
            padding: 0 0.8rem;
            font-size: 0.76rem;
        }
    }
</style>

<div class="container-fluid py-4"
    style="background: linear-gradient(135deg, #f8fafc 0%, #e2e8f0 50%, #cbd5e1 100%); min-height: calc(100vh - 76px);">
    <div id="pointTablesHeaderBar" class="pt-header-bar mb-4 mb-lg-5">
        <h2 class="pt-page-title text-dark fw-bold m-0"><i class="fas fa-table me-2 text-primary"></i>Point Tables</h2>
        <div class="pt-header-controls">
            <div class="pt-filters-row">
                <div class="pt-filter-tournament position-relative">
                    <i class="fas fa-trophy text-muted pt-filter-icon" aria-hidden="true"></i>
                    <select id="tournamentFilter" name="tournament_id"
                        class="form-select pt-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter point tables by tournament">
                        <option value="">All Tournaments</option>
                        <?php foreach ($filtered_tournament_options as $tRow): ?>
                            <option value="<?= (int) $tRow['id'] ?>"
                                data-year="<?= (int) ($tRow['effective_year'] ?? 0) ?>"
                                <?= $selected_tournament_id === (int) $tRow['id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($tRow['tournament_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pt-filter-year position-relative">
                    <i class="fas fa-calendar-alt text-muted pt-filter-icon" aria-hidden="true"></i>
                    <select id="yearFilter" name="year"
                        class="form-select pt-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter point tables by year">
                        <option value=""<?= $selected_year === 0 ? ' selected' : '' ?>>All Years</option>
                        <?php foreach ($available_years as $yr): ?>
                            <option value="<?= (int) $yr ?>"<?= $selected_year === (int) $yr ? ' selected' : '' ?>><?= (int) $yr ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="pt-filter-type position-relative">
                    <i class="fas fa-layer-group text-muted pt-filter-icon" aria-hidden="true"></i>
                    <select id="typeFilter" name="table_type"
                        class="form-select pt-filter-select rounded-pill shadow-sm border-0"
                        aria-label="Filter point tables by type">
                        <option value=""<?= $selected_type === '' ? ' selected' : '' ?>>All Types</option>
                        <?php foreach ($type_options as $ptType): ?>
                            <option value="<?= htmlspecialchars($ptType) ?>"<?= $selected_type === $ptType ? ' selected' : '' ?>><?= htmlspecialchars($ptType) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
            <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                <a href="../admin/create_point_table.php" class="btn btn-primary rounded-pill shadow-sm fw-bold pt-create-btn">
                    <i class="fas fa-plus me-1"></i>Create Table
                </a>
            <?php endif; ?>
        </div>
    </div>

    <?php if (isset($error)): ?>
        <div class="alert alert-danger alert-dismissible fade show rounded-4 shadow-sm border-0" role="alert">
            <i class="fas fa-exclamation-triangle me-2"></i>
            <?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if ($success_message): ?>
        <div class="alert alert-success alert-dismissible fade show rounded-4 shadow-sm border-0" role="alert">
            <i class="fas fa-check-circle me-2"></i>
            <?= htmlspecialchars($success_message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <?php if (empty($pointTables)): ?>
        <div class="card border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="card-body text-center py-5">
                <div class="mb-4">
                    <span class="fa-stack fa-3x">
                        <i class="fas fa-circle fa-stack-2x text-light"></i>
                        <i class="fas fa-table fa-stack-1x text-secondary"></i>
                    </span>
                </div>
                <h4 class="text-muted fw-bold">No point tables available</h4>
                <p class="text-secondary">Check back later for updated point tables.</p>
            </div>
        </div>
    <?php else: ?>
        <div class="row g-4">
            <?php foreach ($pointTables as $table): ?>
                <div class="col-xl-4 col-lg-6">
                    <div class="card point-table-card border-0 shadow-lg h-100 position-relative">
                        <!-- Status Badge -->
                        <div class="position-absolute top-0 end-0 mt-3 me-3 z-2">
                            <span
                                class="badge rounded-pill bg-white text-<?= $table['status'] == 'active' ? 'success' : 'secondary' ?> shadow-sm border px-3 py-2">
                                <i class="fas fa-circle small me-1"></i><?= ucfirst($table['status']) ?>
                            </span>
                        </div>

                        <!-- Card Header -->
                        <div class="card-header border-0 pt-4 px-4 pb-0 bg-white">
                            <div class="pe-5">
                                <small class="text-uppercase text-muted fw-bold letter-spacing-2 d-block" style="font-size: 0.7rem;">
                                    <?= $table['tournament_name'] ? htmlspecialchars($table['tournament_name']) : 'General League' ?>
                                </small>
                                <div class="d-flex flex-wrap align-items-center gap-1 mt-1">
                                    <?php
                                    $cardType = !empty($table['table_type']) ? $table['table_type'] : 'League Match';
                                    $cardYear = !empty($table['tournament_year'])
                                        ? (int) $table['tournament_year']
                                        : (!empty($table['start_date']) ? (int) date('Y', strtotime($table['start_date'])) : 0);
                                    ?>
                                    <span class="badge rounded-pill bg-primary-subtle text-primary border border-primary-subtle fw-semibold" style="font-size: 0.7rem;">
                                        <i class="fas fa-layer-group me-1"></i><?= htmlspecialchars($cardType) ?>
                                    </span>
                                    <?php if ($cardYear > 0): ?>
                                        <span class="badge rounded-pill bg-light text-secondary border" style="font-size: 0.7rem;">
                                            <?= $cardYear ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                            </div>
                            <h4 class="mt-2 mb-3 fw-bold text-dark"><?= htmlspecialchars($table['table_name']) ?></h4>
                        </div>

                        <div class="card-body px-4 pt-2">
                            <!-- Team Avatars -->
                            <div class="d-flex align-items-center mb-4">
                                <div class="d-flex ps-2">
                                    <?php
                                    if (!empty($table['team_logos'])) {
                                        $logos = array_slice(explode(',', $table['team_logos']), 0, 5);
                                        foreach ($logos as $index => $logo):
                                            ?>
                                            <div class="team-avatar-wrapper shadow-sm" style="z-index: <?= 5 - $index ?>;">
                                                <img src="<?= $logo ? '../uploads/teams/' . $logo : '../images/default-team.png' ?>"
                                                    class="rounded-circle border border-2 border-white" alt="Team">
                                            </div>
                                        <?php endforeach;
                                    } else { ?>
                                        <span class="text-muted small fst-italic">No teams added yet</span>
                                    <?php } ?>
                                </div>
                                <div class="ms-3">
                                    <span class="badge bg-light text-dark border rounded-pill px-3">
                                        <?= $table['team_count'] ?> Teams
                                    </span>
                                </div>
                            </div>

                            <!-- Point System Grid -->
                            <div class="point-system-grid rounded-3 p-3 mb-4">
                                <div class="row text-center g-0">
                                    <div class="col-3 border-end border-light-subtle">
                                        <div class="px-1">
                                            <div class="h5 mb-0 fw-bold text-success"><?= $table['win_points'] ?? 2 ?></div>
                                            <small class="text-secondary"
                                                style="font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.5px;">Win</small>
                                        </div>
                                    </div>
                                    <div class="col-3 border-end border-light-subtle">
                                        <div class="px-1">
                                            <div class="h5 mb-0 fw-bold text-warning"><?= $table['draw_points'] ?? 1 ?></div>
                                            <small class="text-secondary"
                                                style="font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.5px;">Draw</small>
                                        </div>
                                    </div>
                                    <div class="col-3 border-end border-light-subtle">
                                        <div class="px-1">
                                            <div class="h5 mb-0 fw-bold text-danger"><?= $table['loss_points'] ?? 0 ?></div>
                                            <small class="text-secondary"
                                                style="font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.5px;">Loss</small>
                                        </div>
                                    </div>
                                    <div class="col-3">
                                        <div class="px-1">
                                            <div class="h5 mb-0 fw-bold text-info"><?= $table['nr_points'] ?? 1 ?></div>
                                            <small class="text-secondary"
                                                style="font-size: 0.65rem; text-transform: uppercase; letter-spacing: 0.5px;">N/R</small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Footer Info -->
                            <div class="d-flex justify-content-between align-items-center text-muted small">
                                <span><i class="fas fa-baseball-ball me-1"></i> <?= $table['match_count'] ?? 0 ?> Matches</span>
                                <span><i class="fas fa-clock me-1"></i>
                                    <?= date('d M', strtotime($table['updated_at'])) ?></span>
                            </div>
                        </div>

                        <div class="card-footer bg-light border-top-0 p-3">
                            <div class="row g-2">
                                <div class="col">
                                    <a href="../view/view_point_table.php?id=<?= $table['id'] ?>"
                                        class="btn btn-primary w-100 rounded-pill shadow-sm fw-bold">
                                        View Table
                                    </a>
                                </div>
                                <?php if (isset($_SESSION['role']) && $_SESSION['role'] == 'admin'): ?>
                                    <div class="col-auto">
                                        <div class="dropdown">
                                            <button class="btn btn-white border shadow-sm rounded-circle" type="button"
                                                data-bs-toggle="dropdown" aria-expanded="false"
                                                style="width: 38px; height: 38px; padding: 0;">
                                                <i class="fas fa-ellipsis-v text-muted"></i>
                                            </button>
                                            <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0 rounded-3">
                                                <li><a class="dropdown-item py-2"
                                                        href="../edit/edit_point_table.php?id=<?= $table['id'] ?>"><i
                                                            class="fas fa-edit me-2 text-warning"></i>Edit</a></li>
                                                <li>
                                                    <hr class="dropdown-divider">
                                                </li>
                                                <li>
                                                    <a class="dropdown-item py-2 text-danger delete-table-btn" href="#"
                                                        data-bs-toggle="modal" data-bs-target="#deleteConfirmModal"
                                                        data-table-id="<?= $table['id'] ?>"
                                                        data-table-name="<?= htmlspecialchars($table['table_name']) ?>">
                                                        <i class="fas fa-trash me-2"></i>Delete
                                                    </a>
                                                </li>
                                            </ul>
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>


<!-- Delete Confirmation Modal -->
<div class="modal fade" id="deleteConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4">
            <div class="modal-body p-4 text-center">
                <div class="icon-circle bg-danger-light text-danger mx-auto mb-3"
                    style="width: 60px; height: 60px; font-size: 1.5rem; display:flex; align-items:center; justify-content:center; border-radius:50%; background:#fee2e2;">
                    <i class="fas fa-trash-alt"></i>
                </div>
                <h5 class="fw-bold mb-3">Delete Point Table?</h5>
                <p class="text-muted mb-4">
                    Are you sure you want to delete "<strong id="deleteTableName" class="text-dark"></strong>"?<br>
                    This will remove the table and all its data permanently.
                </p>
                <div class="d-flex gap-2 justify-content-center">
                    <button type="button" class="btn btn-light rounded-pill px-4"
                        data-bs-dismiss="modal">Cancel</button>
                    <a href="#" id="confirmDeleteBtn" class="btn btn-danger rounded-pill px-4">Delete Permanently</a>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Filter navigation for Tournament, Year, and Point Table Type
    (function () {
        const tournamentSelect = document.getElementById('tournamentFilter');
        const yearSelect = document.getElementById('yearFilter');
        const typeSelect = document.getElementById('typeFilter');

        function applyFilters(changedSource) {
            const params = new URLSearchParams();
            const yearVal = yearSelect ? yearSelect.value.trim() : '';
            const typeVal = typeSelect ? typeSelect.value.trim() : '';
            let tournamentVal = tournamentSelect ? tournamentSelect.value.trim() : '';

            if (changedSource === 'year' && yearVal && tournamentSelect) {
                const selectedOpt = tournamentSelect.options[tournamentSelect.selectedIndex];
                if (selectedOpt && selectedOpt.dataset.year && selectedOpt.dataset.year !== yearVal) {
                    tournamentVal = '';
                }
            }

            if (tournamentVal) {
                params.set('tournament_id', tournamentVal);
            }
            if (yearVal) {
                params.set('year', yearVal);
            }
            if (typeVal) {
                params.set('table_type', typeVal);
            }

            const qs = params.toString();
            window.location.href = 'point_tables.php' + (qs ? '?' + qs : '');
        }

        tournamentSelect?.addEventListener('change', () => applyFilters('tournament'));
        yearSelect?.addEventListener('change', () => applyFilters('year'));
        typeSelect?.addEventListener('change', () => applyFilters('type'));
    })();

    // Handle delete confirmation modal
    document.querySelectorAll('.delete-table-btn').forEach(btn => {
        btn.addEventListener('click', function (e) {
            e.preventDefault(); // Prevent default link behavior
            const tableId = this.getAttribute('data-table-id');
            const tableName = this.getAttribute('data-table-name');
            const currentParams = new URLSearchParams(window.location.search);
            const deleteParams = new URLSearchParams({ delete: tableId });
            ['tournament_id', 'year', 'table_type'].forEach(key => {
                const val = currentParams.get(key);
                if (val) {
                    deleteParams.set(key, val);
                }
            });

            document.getElementById('deleteTableName').textContent = tableName;
            document.getElementById('confirmDeleteBtn').href = `point_tables.php?${deleteParams.toString()}`;
        });
    });
</script>

<?php require_once '../includes/footer.php'; ?>