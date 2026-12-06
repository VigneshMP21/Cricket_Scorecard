<?php
require_once '../includes/db.php';
require_once '../includes/tournament_helpers.php';
require_login();

ini_set('display_errors', 0);
error_reporting(E_ALL);

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

ensureTournamentSchema($pdo);

$tournament_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if (!$tournament_id) {
    header("Location: ../NavBarList/tournament_list.php");
    exit();
}

// Fetch tournament, saved prizes, and saved organizers
$tournament = null;
$existingPrizes = [];
$existingOrganizers = [];
$existingOrganizersById = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM tournaments WHERE id = ?");
    $stmt->execute([$tournament_id]);
    $tournament = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$tournament) {
        header("Location: ../NavBarList/tournament_list.php");
        exit();
    }

    $legacyPrize = isset($tournament['prize_amount']) && $tournament['prize_amount'] !== null
        ? (float) $tournament['prize_amount']
        : null;
    $existingPrizes = getTournamentPrizes($pdo, $tournament_id, $legacyPrize);
    $existingOrganizers = getTournamentOrganizers($pdo, $tournament_id);
    foreach ($existingOrganizers as $org) {
        $existingOrganizersById[(int) $org['id']] = $org;
    }
} catch (PDOException $e) {
    error_log("Database error: " . $e->getMessage());
    header("Location: ../NavBarList/tournament_list.php");
    exit();
}

$savedStart = $tournament['start_date'] ?? '';
$savedYear = !empty($tournament['tournament_year'])
    ? (int) $tournament['tournament_year']
    : ($savedStart ? (int) date('Y', strtotime($savedStart)) : (int) date('Y'));
$savedDescription = trim((string) ($tournament['description'] ?? ''));

$form = [
    'tournament_name' => $tournament['tournament_name'] ?? '',
    'tournament_year' => $savedYear,
    'venue' => $tournament['venue'] ?? '',
    'start_date' => $savedStart,
    'end_date' => $tournament['end_date'] ?? '',
    'format' => $tournament['format'] ?? 'T20',
    'overs' => isset($tournament['overs']) ? (int) $tournament['overs'] : 20,
    'ground_type' => $tournament['ground_type'] ?? 'Grass',
    'prize_count' => count($existingPrizes),
    'prize_amounts' => array_map(fn($p) => $p['prize_amount'], $existingPrizes),
    'entry_fee' => $tournament['entry_fee'] ?? '',
    'max_teams' => isset($tournament['max_teams']) ? (int) $tournament['max_teams'] : 8,
    'description' => $savedDescription !== '' ? $tournament['description'] : DEFAULT_TOURNAMENT_DESCRIPTION,
    'add_organizer_details' => !empty($existingOrganizers),
    'organizers' => $existingOrganizers,
    'logo_preview' => resolveTournamentMediaUrl($tournament['tournament_logo'] ?? null, $tournament['tournament_logo_public_id'] ?? null),
    'banner_preview' => resolveTournamentMediaUrl($tournament['tournament_banner'] ?? null, $tournament['tournament_banner_public_id'] ?? null),
    'remove_tournament_logo' => false,
    'remove_tournament_banner' => false,
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $postedOrgNames = is_array($_POST['organizer_names'] ?? null) ? $_POST['organizer_names'] : [];
    $postedOrgMobiles = is_array($_POST['organizer_mobiles'] ?? null) ? $_POST['organizer_mobiles'] : [];
    $postedOrgIds = is_array($_POST['organizer_existing_id'] ?? null) ? $_POST['organizer_existing_id'] : [];
    $postedRemoveFlags = is_array($_POST['organizer_remove_image'] ?? null) ? $_POST['organizer_remove_image'] : [];

    $postedOrgs = [];
    foreach ($postedOrgNames as $idx => $oName) {
        $eid = isset($postedOrgIds[$idx]) ? (int) $postedOrgIds[$idx] : 0;
        $prevOrg = ($eid > 0 && isset($existingOrganizersById[$eid])) ? $existingOrganizersById[$eid] : null;
        $removeImg = !empty($postedRemoveFlags[$idx]);
        $postedOrgs[] = [
            'id' => $prevOrg ? $eid : 0,
            'organizer_name' => trim((string) $oName),
            'mobile_number' => trim((string) ($postedOrgMobiles[$idx] ?? '')),
            'profile_image' => (!$removeImg && $prevOrg) ? ($prevOrg['profile_image'] ?? '') : '',
            'profile_image_url' => (!$removeImg && $prevOrg) ? ($prevOrg['profile_image_url'] ?? '') : '',
            'remove_existing_image' => $removeImg,
        ];
    }

    $removeLogoRequested = !empty($_POST['remove_tournament_logo']);
    $removeBannerRequested = !empty($_POST['remove_tournament_banner']);

    $form = array_merge($form, [
        'tournament_name' => trim((string) ($_POST['tournament_name'] ?? '')),
        'tournament_year' => trim((string) ($_POST['tournament_year'] ?? (string) $savedYear)),
        'venue' => trim((string) ($_POST['venue'] ?? '')),
        'start_date' => trim((string) ($_POST['start_date'] ?? '')),
        'end_date' => trim((string) ($_POST['end_date'] ?? '')),
        'format' => trim((string) ($_POST['format'] ?? '')),
        'overs' => trim((string) ($_POST['overs'] ?? '20')),
        'ground_type' => trim((string) ($_POST['ground_type'] ?? 'Grass')),
        'prize_count' => (int) ($_POST['prize_count'] ?? 0),
        'prize_amounts' => is_array($_POST['prize_amounts'] ?? null) ? $_POST['prize_amounts'] : [],
        'entry_fee' => trim((string) ($_POST['entry_fee'] ?? '')),
        'max_teams' => trim((string) ($_POST['max_teams'] ?? '8')),
        'description' => trim((string) ($_POST['description'] ?? '')) !== '' ? trim((string) $_POST['description']) : DEFAULT_TOURNAMENT_DESCRIPTION,
        'add_organizer_details' => !empty($_POST['add_organizer_details']),
        'organizers' => $postedOrgs,
        'remove_tournament_logo' => $removeLogoRequested,
        'remove_tournament_banner' => $removeBannerRequested,
        'logo_preview' => $removeLogoRequested ? '' : $form['logo_preview'],
        'banner_preview' => $removeBannerRequested ? '' : $form['banner_preview'],
    ]);

    try {
        $required_fields = [
            'tournament_name' => 'Tournament Name',
            'tournament_year' => 'Tournament Year',
            'venue' => 'Venue',
            'start_date' => 'Start Date',
            'end_date' => 'End Date',
            'overs' => 'Overs',
            'format' => 'Format',
        ];
        foreach ($required_fields as $field => $label) {
            if (trim((string) ($_POST[$field] ?? '')) === '') {
                throw new Exception("{$label} is required.");
            }
        }

        $tournament_name = trim((string) $_POST['tournament_name']);
        $tournament_year = validateTournamentYear($_POST['tournament_year']);
        $venue = trim((string) $_POST['venue']);
        $format = trim((string) $_POST['format']);
        if (mb_strlen($format) > 100) {
            throw new Exception("Format must be 100 characters or less.");
        }
        $overs = parseTournamentOvers($_POST['overs']);
        $ground_type = trim((string) ($_POST['ground_type'] ?? ''));
        if ($ground_type === '') {
            $ground_type = 'Grass';
        }
        if (mb_strlen($ground_type) > 100) {
            throw new Exception("Ground Type must be 100 characters or less.");
        }

        $max_teams = (int) ($_POST['max_teams'] ?? 8);
        if ($max_teams < 2 || $max_teams > 16) {
            throw new Exception("Max Teams must be between 2 and 16.");
        }

        $entry_fee_raw = trim((string) ($_POST['entry_fee'] ?? ''));
        if ($entry_fee_raw !== '' && (!is_numeric($entry_fee_raw) || (float) $entry_fee_raw < 0)) {
            throw new Exception("Entry Fee must be a non-negative amount.");
        }
        $entry_fee = $entry_fee_raw !== '' ? round((float) $entry_fee_raw, 2) : null;

        $description = trim((string) ($_POST['description'] ?? ''));
        if ($description === '') {
            $description = DEFAULT_TOURNAMENT_DESCRIPTION;
        }

        // Validate dates
        $start_date_ts = strtotime($_POST['start_date']);
        $end_date_ts = strtotime($_POST['end_date']);
        if ($start_date_ts === false || $end_date_ts === false) {
            throw new Exception("Invalid date format.");
        }
        if ($start_date_ts > $end_date_ts) {
            throw new Exception("End date must be after start date.");
        }

        // Duplicate name check excluding current tournament
        $dupStmt = $pdo->prepare("SELECT COUNT(*) FROM tournaments WHERE tournament_name = ? AND id != ?");
        $dupStmt->execute([$tournament_name, $tournament_id]);
        if ($dupStmt->fetchColumn() > 0) {
            throw new Exception("Another tournament with this name already exists.");
        }

        // Validate prizes, organizers, and uploaded images BEFORE DB mutation
        $prizeData = parseAndValidatePrizes($_POST);
        $organizerData = parseAndValidateOrganizers($_POST, $_FILES, $existingOrganizersById);

        $hasLogoUpload = isset($_FILES['tournament_logo']) && $_FILES['tournament_logo']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($hasLogoUpload) {
            validateUploadedTournamentImage($_FILES['tournament_logo'], 2 * 1024 * 1024, 'Tournament Logo');
        }
        $hasBannerUpload = isset($_FILES['tournament_banner']) && $_FILES['tournament_banner']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($hasBannerUpload) {
            validateUploadedTournamentImage($_FILES['tournament_banner'], 5 * 1024 * 1024, 'Tournament Banner');
        }

        // Handle tournament logo & banner uploads/removals cleanly with rollback tracking
        $logo_path = $tournament['tournament_logo'];
        $logo_public_id = $tournament['tournament_logo_public_id'] ?? null;
        $newLogoUploaded = false;
        $logoRemovedOnly = !$hasLogoUpload && $removeLogoRequested;
        if ($logoRemovedOnly) {
            $logo_path = null;
            $logo_public_id = null;
        }

        $banner_path = $tournament['tournament_banner'];
        $banner_public_id = $tournament['tournament_banner_public_id'] ?? null;
        $newBannerUploaded = false;
        $bannerRemovedOnly = !$hasBannerUpload && $removeBannerRequested;
        if ($bannerRemovedOnly) {
            $banner_path = null;
            $banner_public_id = null;
        }
        $orgSync = ['uploaded' => [], 'superseded' => []];

        try {
            if ($hasLogoUpload) {
                $savedLogo = saveUploadedTournamentImage($_FILES['tournament_logo'], 'logo', 2 * 1024 * 1024, 'Tournament Logo');
                $logo_path = $savedLogo['db_path'];
                $logo_res = uploadTournamentAssetToCloudinary($savedLogo['disk_path'], 'tournaments');
                $logo_public_id = $logo_res['public_id'] ?? null;
                $newLogoUploaded = true;
            }

            if ($hasBannerUpload) {
                $savedBanner = saveUploadedTournamentImage($_FILES['tournament_banner'], 'banner', 5 * 1024 * 1024, 'Tournament Banner');
                $banner_path = $savedBanner['db_path'];
                $banner_res = uploadTournamentAssetToCloudinary($savedBanner['disk_path'], 'tournaments');
                $banner_public_id = $banner_res['public_id'] ?? null;
                $newBannerUploaded = true;
            }

            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                UPDATE tournaments SET
                    tournament_name = ?, tournament_year = ?, description = ?, start_date = ?, end_date = ?,
                    venue = ?, overs = ?, format = ?, ground_type = ?,
                    prize_count = ?, prize_amount = ?, entry_fee = ?,
                    tournament_logo = ?, tournament_logo_public_id = ?,
                    tournament_banner = ?, tournament_banner_public_id = ?,
                    max_teams = ?
                WHERE id = ?
            ");

            $stmt->execute([
                $tournament_name,
                $tournament_year,
                $description,
                $_POST['start_date'],
                $_POST['end_date'],
                $venue,
                $overs,
                $format,
                $ground_type,
                $prizeData['count'],
                $prizeData['total'],
                $entry_fee,
                $logo_path,
                $logo_public_id,
                $banner_path,
                $banner_public_id,
                $max_teams,
                $tournament_id,
            ]);

            saveTournamentPrizes($pdo, $tournament_id, $prizeData['amounts']);
            $orgSync = saveTournamentOrganizers($pdo, $tournament_id, $organizerData, $existingOrganizers, true);

            $pdo->commit();
        } catch (Throwable $dbErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($newLogoUploaded) {
                deleteLocalTournamentAsset($logo_path);
                if ($logo_public_id && $logo_public_id !== ($tournament['tournament_logo_public_id'] ?? null)) {
                    deleteTournamentAssetFromCloudinary($logo_public_id);
                }
            }
            if ($newBannerUploaded) {
                deleteLocalTournamentAsset($banner_path);
                if ($banner_public_id && $banner_public_id !== ($tournament['tournament_banner_public_id'] ?? null)) {
                    deleteTournamentAssetFromCloudinary($banner_public_id);
                }
            }
            foreach ($orgSync['uploaded'] as $orgAsset) {
                deleteLocalTournamentAsset($orgAsset['local_path'] ?? null);
                deleteTournamentAssetFromCloudinary($orgAsset['public_id'] ?? null);
            }
            throw $dbErr;
        }

        // Remove superseded or cleared tournament & organizer images from server and Cloudinary only after DB commit succeeds
        if ($newLogoUploaded || $logoRemovedOnly) {
            $oldLogo = $tournament['tournament_logo'] ?? null;
            $oldLogoPid = $tournament['tournament_logo_public_id'] ?? null;
            $logoPathForDelete = ($oldLogo && $oldLogo !== $logo_path) ? $oldLogo : null;
            $resolvedOldLogoPid = trim((string) ($oldLogoPid ?: extractCloudinaryPublicIdFromUrl($oldLogo)));
            $logoPidForDelete = ($resolvedOldLogoPid !== '' && $resolvedOldLogoPid !== $logo_public_id) ? $resolvedOldLogoPid : null;
            deleteTournamentMediaAsset($pdo, $logoPathForDelete, $logoPidForDelete, $oldLogo, $tournament_id);
        }
        if ($newBannerUploaded || $bannerRemovedOnly) {
            $oldBanner = $tournament['tournament_banner'] ?? null;
            $oldBannerPid = $tournament['tournament_banner_public_id'] ?? null;
            $bannerPathForDelete = ($oldBanner && $oldBanner !== $banner_path) ? $oldBanner : null;
            $resolvedOldBannerPid = trim((string) ($oldBannerPid ?: extractCloudinaryPublicIdFromUrl($oldBanner)));
            $bannerPidForDelete = ($resolvedOldBannerPid !== '' && $resolvedOldBannerPid !== $banner_public_id) ? $resolvedOldBannerPid : null;
            deleteTournamentMediaAsset($pdo, $bannerPathForDelete, $bannerPidForDelete, $oldBanner, $tournament_id);
        }
        foreach ($orgSync['superseded'] as $oldOrgAsset) {
            deleteTournamentMediaAsset(
                $pdo,
                $oldOrgAsset['local_path'] ?? null,
                $oldOrgAsset['public_id'] ?? null,
                $oldOrgAsset['remote_url'] ?? null,
                $tournament_id
            );
        }

        header("Location: ../NavBarList/tournament_list.php?success=2");
        exit();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$isEdit = true;
$page_title = "Edit Tournament - " . htmlspecialchars($form['tournament_name']);
require_once '../includes/header.php';
?>

<div class="main-container">
    <div class="row justify-content-center">
        <div class="col-xl-9 col-lg-10">
            <div class="glass-card">
                <div class="card-header-custom">
                    <h4 class="card-header-title">
                        <i class="fas fa-edit"></i>
                        Edit Tournament
                    </h4>
                </div>

                <div class="card-body p-4 p-md-5">
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                            <i class="fas fa-exclamation-circle fs-4 me-3"></i>
                            <div><?= htmlspecialchars($error) ?></div>
                        </div>
                    <?php endif; ?>

                    <form id="editTournamentForm" data-mode="edit" method="POST" action=""
                        enctype="multipart/form-data" class="needs-validation" novalidate>

                        <?php require __DIR__ . '/../includes/tournament_form_fields.php'; ?>

                        <!-- Action Buttons -->
                        <div class="d-flex justify-content-between align-items-center gap-2 pt-5 mt-4 border-top">
                            <a href="../NavBarList/tournament_list.php" class="btn btn-action btn-back">
                                <i class="fas fa-arrow-left"></i> Cancel
                            </a>
                            <button type="submit" class="btn btn-action btn-create">
                                <i class="fas fa-save"></i> Update Tournament
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
