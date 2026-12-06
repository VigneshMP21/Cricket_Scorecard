<?php
require_once '../includes/db.php';
require_once '../includes/onesignal_utils.php';
require_once '../includes/html2image_utils.php';
require_once '../includes/tournament_helpers.php';

require_login();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

ensureTournamentSchema($pdo);

function generateTournamentAnnouncementBanner(array $data): ?string
{
    $title = htmlspecialchars((string) ($data['title'] ?? 'Tournament'), ENT_QUOTES, 'UTF-8');
    $venue = htmlspecialchars((string) ($data['venue'] ?? 'Venue TBA'), ENT_QUOTES, 'UTF-8');
    $period = htmlspecialchars((string) ($data['period'] ?? ''), ENT_QUOTES, 'UTF-8');
    $format = htmlspecialchars((string) ($data['format'] ?? 'League'), ENT_QUOTES, 'UTF-8');
    $overs = htmlspecialchars((string) ($data['overs'] ?? '20'), ENT_QUOTES, 'UTF-8');
    $description = htmlspecialchars((string) ($data['description'] ?? 'Get ready for the next chapter of competition.'), ENT_QUOTES, 'UTF-8');
    $logo_url = htmlspecialchars((string) ($data['logo_url'] ?? ''), ENT_QUOTES, 'UTF-8');
    $banner_url = htmlspecialchars((string) ($data['banner_url'] ?? ''), ENT_QUOTES, 'UTF-8');
    $logo_fallback = htmlspecialchars(strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['title'] ?? 'TR')), 0, 2)) ?: 'TR', ENT_QUOTES, 'UTF-8');

    $hero_image = $banner_url !== '' ? "<img class='hero-image' src='{$banner_url}' alt='Tournament banner' />" : '';
    $logo_markup = $logo_url !== ''
        ? "<img class='logo-image' src='{$logo_url}' alt='Tournament logo' />"
        : "<span class='logo-fallback'>{$logo_fallback}</span>";

    $html = "
    <div class='banner-shell'>
        {$hero_image}
        <div class='overlay'></div>
        <div class='content'>
            <div class='eyebrow'>Tournament Announcement</div>
            <div class='headline'>{$title}</div>
            <div class='description'>{$description}</div>
            <div class='meta-grid'>
                <div class='meta-card'>
                    <div class='meta-label'>Venue</div>
                    <div class='meta-value'>{$venue}</div>
                </div>
                <div class='meta-card'>
                    <div class='meta-label'>Schedule</div>
                    <div class='meta-value'>{$period}</div>
                </div>
                <div class='meta-card'>
                    <div class='meta-label'>Format</div>
                    <div class='meta-value'>{$format}</div>
                </div>
                <div class='meta-card'>
                    <div class='meta-label'>Overs</div>
                    <div class='meta-value'>{$overs} Overs</div>
                </div>
            </div>
        </div>
        <div class='logo-shell'>{$logo_markup}</div>
    </div>";

    $css = "
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;700;800&display=swap');
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { width: 1024px; height: 576px; font-family: 'Outfit', sans-serif; }
    .banner-shell {
        width: 1024px; height: 576px; position: relative; overflow: hidden; color: #f8fafc;
        background:
            radial-gradient(circle at top left, rgba(251, 191, 36, 0.20), transparent 30%),
            radial-gradient(circle at bottom right, rgba(14, 165, 233, 0.18), transparent 34%),
            linear-gradient(140deg, #081120 0%, #0f2840 50%, #07111b 100%);
    }
    .hero-image {
        position: absolute; inset: 0; width: 100%; height: 100%; object-fit: cover; opacity: 0.22;
        transform: scale(1.06);
    }
    .overlay {
        position: absolute; inset: 0;
        background: linear-gradient(115deg, rgba(2, 6, 23, 0.92) 12%, rgba(2, 6, 23, 0.64) 58%, rgba(2, 6, 23, 0.86) 100%);
    }
    .content { position: relative; z-index: 2; padding: 54px; width: 72%; display: flex; flex-direction: column; gap: 18px; }
    .eyebrow {
        display: inline-flex; width: fit-content; align-items: center; padding: 10px 18px; border-radius: 999px;
        background: rgba(15, 23, 42, 0.62); border: 1px solid rgba(251, 191, 36, 0.36);
        color: #fbbf24; font-size: 15px; font-weight: 700; letter-spacing: 0.18em; text-transform: uppercase;
    }
    .headline { font-size: 58px; line-height: 1.02; font-weight: 800; max-width: 620px; }
    .description { font-size: 21px; line-height: 1.55; color: #dbeafe; max-width: 620px; }
    .meta-grid { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; margin-top: 8px; max-width: 620px; }
    .meta-card {
        padding: 18px 20px; border-radius: 20px; background: rgba(15, 23, 42, 0.58);
        border: 1px solid rgba(148, 163, 184, 0.22); backdrop-filter: blur(8px);
    }
    .meta-label { font-size: 13px; letter-spacing: 0.12em; text-transform: uppercase; color: #93c5fd; margin-bottom: 8px; }
    .meta-value { font-size: 24px; line-height: 1.25; font-weight: 700; color: #ffffff; }
    .logo-shell {
        position: absolute; right: 54px; top: 52px; z-index: 2; width: 180px; height: 180px; border-radius: 34px;
        background: rgba(248, 250, 252, 0.10); border: 1px solid rgba(248, 250, 252, 0.18);
        display: flex; align-items: center; justify-content: center; box-shadow: 0 18px 40px rgba(2, 6, 23, 0.32); overflow: hidden;
    }
    .logo-image { width: 100%; height: 100%; object-fit: contain; padding: 18px; }
    .logo-fallback { font-size: 54px; font-weight: 800; color: #fbbf24; letter-spacing: 0.08em; }";

    $image_url = generate_html2image_link($html, $css, 1024, 576, 2500);
    return upload_generated_image_to_cloudinary($image_url, 'tournament_notifications');
}

// Default form state
$form = [
    'tournament_name' => '',
    'tournament_year' => date('Y'),
    'venue' => '',
    'start_date' => '',
    'end_date' => '',
    'format' => '',
    'overs' => 20,
    'ground_type' => 'Grass',
    'prize_count' => 0,
    'prize_amounts' => [],
    'entry_fee' => '',
    'max_teams' => 8,
    'description' => DEFAULT_TOURNAMENT_DESCRIPTION,
    'add_organizer_details' => false,
    'organizers' => [],
    'logo_preview' => '',
    'banner_preview' => '',
];

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Preserve typed values if validation fails
    $postedOrgNames = is_array($_POST['organizer_names'] ?? null) ? $_POST['organizer_names'] : [];
    $postedOrgMobiles = is_array($_POST['organizer_mobiles'] ?? null) ? $_POST['organizer_mobiles'] : [];
    $postedOrgs = [];
    foreach ($postedOrgNames as $idx => $oName) {
        $postedOrgs[] = [
            'id' => 0,
            'organizer_name' => trim((string) $oName),
            'mobile_number' => trim((string) ($postedOrgMobiles[$idx] ?? '')),
            'profile_image' => '',
            'profile_image_url' => '',
        ];
    }

    $form = array_merge($form, [
        'tournament_name' => trim((string) ($_POST['tournament_name'] ?? '')),
        'tournament_year' => trim((string) ($_POST['tournament_year'] ?? date('Y'))),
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
    ]);

    try {
        // Validate required fields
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
        $start_date = strtotime($_POST['start_date']);
        $end_date = strtotime($_POST['end_date']);

        if ($start_date === false || $end_date === false) {
            throw new Exception("Invalid date format.");
        }
        if ($start_date > $end_date) {
            throw new Exception("End date must be after start date.");
        }
        if ($start_date < strtotime('today')) {
            throw new Exception("Start date cannot be in the past.");
        }

        // Check if tournament name already exists
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM tournaments WHERE tournament_name = ?");
        $stmt->execute([$tournament_name]);
        if ($stmt->fetchColumn() > 0) {
            throw new Exception("A tournament with this name already exists. Please choose a different name.");
        }

        // Validate prizes, organizers, and uploaded images BEFORE mutating DB
        $prizeData = parseAndValidatePrizes($_POST);
        $organizerData = parseAndValidateOrganizers($_POST, $_FILES);

        $hasLogoUpload = isset($_FILES['tournament_logo']) && $_FILES['tournament_logo']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($hasLogoUpload) {
            validateUploadedTournamentImage($_FILES['tournament_logo'], 2 * 1024 * 1024, 'Tournament Logo');
        }

        $hasBannerUpload = isset($_FILES['tournament_banner']) && $_FILES['tournament_banner']['error'] !== UPLOAD_ERR_NO_FILE;
        if ($hasBannerUpload) {
            validateUploadedTournamentImage($_FILES['tournament_banner'], 5 * 1024 * 1024, 'Tournament Banner');
        }

        // Generate unique tournament code
        $words = preg_split('/\s+/', $tournament_name) ?: ['TR'];
        $base_code = '';
        foreach ($words as $word) {
            $base_code .= strtoupper(substr($word, 0, 1));
        }
        $base_code = substr(preg_replace('/[^A-Z0-9]/', '', $base_code), 0, 5) ?: 'TR';

        $code = $base_code;
        $attempts = 0;
        while (true) {
            $stmt = $pdo->prepare("SELECT COUNT(*) FROM tournaments WHERE tournament_code = ?");
            $stmt->execute([$code]);
            if ((int) $stmt->fetchColumn() === 0) {
                break;
            }
            $code = $base_code . rand(10, 99);
            $attempts++;
            if ($attempts > 10) {
                $code = $base_code . time();
                break;
            }
        }

        // Handle tournament logo & banner uploads cleanly with rollback tracking on any failure
        $logo_full_path = null;
        $logo_db_path = null;
        $banner_full_path = null;
        $banner_db_path = null;
        $tournament_logo_url = null;
        $tournament_logo_public_id = null;
        $tournament_banner_url = null;
        $tournament_banner_public_id = null;
        $orgSync = ['uploaded' => [], 'superseded' => []];

        try {
            if ($hasLogoUpload) {
                $savedLogo = saveUploadedTournamentImage($_FILES['tournament_logo'], 'logo', 2 * 1024 * 1024, 'Tournament Logo');
                $logo_full_path = $savedLogo['disk_path'];
                $logo_db_path = $savedLogo['db_path'];
                $logo_res = uploadTournamentAssetToCloudinary($logo_full_path, 'tournaments');
                if ($logo_res) {
                    $tournament_logo_url = $logo_res['url'];
                    $tournament_logo_public_id = $logo_res['public_id'];
                }
            }

            if ($hasBannerUpload) {
                $savedBanner = saveUploadedTournamentImage($_FILES['tournament_banner'], 'banner', 5 * 1024 * 1024, 'Tournament Banner');
                $banner_full_path = $savedBanner['disk_path'];
                $banner_db_path = $savedBanner['db_path'];
                $banner_res = uploadTournamentAssetToCloudinary($banner_full_path, 'tournaments');
                if ($banner_res) {
                    $tournament_banner_url = $banner_res['url'];
                    $tournament_banner_public_id = $banner_res['public_id'];
                }
            }

            // Persist tournament, prizes, and organizers atomically
            $pdo->beginTransaction();
            $stmt = $pdo->prepare("
                INSERT INTO tournaments (
                    tournament_name, tournament_code, tournament_year, description, start_date, end_date,
                    venue, overs, format, ground_type, prize_count, prize_amount, entry_fee,
                    tournament_logo, tournament_logo_public_id,
                    tournament_banner, tournament_banner_public_id,
                    max_teams, created_by, status
                ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'upcoming')
            ");

            $stmt->execute([
                $tournament_name,
                $code,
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
                $logo_db_path,
                $tournament_logo_public_id,
                $banner_db_path,
                $tournament_banner_public_id,
                $max_teams,
                $_SESSION['user_id'],
            ]);

            $tournament_id = (int) $pdo->lastInsertId();
            saveTournamentPrizes($pdo, $tournament_id, $prizeData['amounts']);
            $orgSync = saveTournamentOrganizers($pdo, $tournament_id, $organizerData, [], true);

            $pdo->commit();
        } catch (Throwable $dbErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            deleteLocalTournamentAsset($logo_db_path);
            deleteLocalTournamentAsset($banner_db_path);
            deleteTournamentAssetFromCloudinary($tournament_logo_public_id);
            deleteTournamentAssetFromCloudinary($tournament_banner_public_id);
            foreach ($orgSync['uploaded'] as $orgAsset) {
                deleteLocalTournamentAsset($orgAsset['local_path'] ?? null);
                deleteTournamentAssetFromCloudinary($orgAsset['public_id'] ?? null);
            }
            throw $dbErr;
        }

        // 🔔 Send Push Notification to all players (Registered & Guests) via centralized util
        $registered_player_ids = $pdo->query("SELECT onesignal_player_id FROM user_devices WHERE user_id IS NOT NULL AND onesignal_player_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
        $guest_player_ids = getGuestPlayerIds($pdo);
        $all_player_ids = array_unique(array_merge($registered_player_ids, $guest_player_ids));

        if (!empty($all_player_ids)) {
            $start_date_formatted = date('d M Y', strtotime($_POST['start_date']));
            $end_date_formatted = date('d M Y', strtotime($_POST['end_date']));
            $schedule_label = $start_date_formatted === $end_date_formatted
                ? $start_date_formatted
                : $start_date_formatted . ' - ' . $end_date_formatted;

            $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
            $protocol = $isHttps ? "https" : "http";
            $host = $_SERVER['HTTP_HOST'];
            $base_url = "$protocol://$host/CPT_LEAGUE/";
            $notification_banner_url = generateTournamentAnnouncementBanner([
                'title' => $tournament_name,
                'venue' => $venue,
                'period' => $schedule_label,
                'format' => $format,
                'overs' => $overs,
                'description' => $description,
                'logo_url' => $tournament_logo_url,
                'banner_url' => $tournament_banner_url,
            ]);
            $notification_big_picture = $notification_banner_url ?: ($tournament_banner_url ?: ($base_url . "assets/images/home_bg.jpg"));
            $notification_large_icon = $tournament_logo_url ?: ($base_url . "assets/images/logo.jpg");

            if ($notification_big_picture) {
                $payload = [
                    'tournament_id' => $tournament_id,
                    'type' => 'tournament',
                    'big_picture' => $notification_big_picture,
                    'image' => $notification_big_picture,
                    'large_icon' => $notification_large_icon,
                    'small_icon' => 'ic_stat_notify',
                    'android_sound' => 'notification_sound',
                    'target_url' => $base_url . "NavBarList/tournament_list.php",
                ];

                sendOneSignalNotification(
                    $all_player_ids,
                    "🏆 $tournament_name is officially Live!",
                    "Exciting matches starting at $venue from $start_date_formatted. Register your team now!",
                    $payload
                );
            } else {
                error_log("❌ Notification skipped - image missing or Cloudinary upload failed.");
            }
        }

        header("Location: ../NavBarList/tournament_list.php?success=1");
        exit();
    } catch (Exception $e) {
        $error = $e->getMessage();
    }
}

$isEdit = false;
$page_title = "Create Tournament";
require_once '../includes/header.php';
?>

<div class="main-container">
    <div class="row justify-content-center">
        <div class="col-xl-9 col-lg-10">
            <div class="glass-card">
                <div class="card-header-custom">
                    <h4 class="card-header-title">
                        <i class="fas fa-trophy"></i>
                        Create New Tournament
                    </h4>
                </div>

                <div class="card-body p-4 p-md-5">
                    <?php if (isset($error)): ?>
                        <div class="alert alert-danger rounded-3 border-0 shadow-sm d-flex align-items-center mb-4" role="alert">
                            <i class="fas fa-exclamation-circle fs-4 me-3"></i>
                            <div><?= htmlspecialchars($error) ?></div>
                        </div>
                    <?php endif; ?>

                    <form id="createTournamentForm" data-mode="create" method="POST" action=""
                        enctype="multipart/form-data" class="needs-validation" novalidate>

                        <?php require __DIR__ . '/../includes/tournament_form_fields.php'; ?>

                        <!-- Action Buttons -->
                        <div class="d-flex justify-content-between align-items-center gap-2 pt-5 mt-4 border-top">
                            <button type="button" class="btn btn-action btn-back" onclick="window.history.back()">
                                <i class="fas fa-arrow-left"></i> Back
                            </button>
                            <button type="submit" class="btn btn-action btn-create">
                                <i class="fas fa-save"></i> Create Tournament
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require_once '../includes/footer.php'; ?>
