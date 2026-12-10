<?php
// index.php
// Official CPT League interactive 3D landing page

$cptPrefix = is_dir(__DIR__ . '/CPT_LEAGUE/includes') ? 'CPT_LEAGUE/' : '';

require_once $cptPrefix . 'includes/db.php';
require_once $cptPrefix . 'includes/landing_data.php';
require_once $cptPrefix . 'includes/landing_components.php';

// Redirect if already logged in (via session or Remember Me auto-login)
if (isset($_SESSION['user_id'])) {
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $base_url = $scheme . "://" . ($_SERVER['HTTP_HOST'] ?? 'localhost') . "/CPT_LEAGUE/";
    $role = $_SESSION['role'] ?? '';

    if ($role === 'admin') {
        header("Location: " . $base_url . "admin/admin_dashboard.php");
    } elseif ($role === 'player') {
        header("Location: " . $base_url . "player/player_dashboard.php");
    } else {
        header("Location: " . $base_url . "audience/audience_dashboard.php");
    }
    exit();
}

$landingData = cpt_fetch_landing_data($pdo, $cptPrefix);
$sectionFlags = [
    'teams' => !empty($landingData['teams']),
    'players' => !empty($landingData['players']),
    'tournaments' => !empty($landingData['tournaments']),
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CPT League — Official Cricket League &amp; Live Match Portal</title>
    <meta name="description" content="Follow live cricket scores, explore CPT League tournaments, teams, and player profiles, or register to step onto the field.">

    <!-- Open Graph Metadata -->
    <meta property="og:title" content="CPT League — Where Cricket Comes Alive">
    <meta property="og:description" content="Experience every match, follow live scores, discover talented players, and be part of the CPT League cricket journey.">
    <meta property="og:type" content="website">
    <meta property="og:image" content="<?= cpt_e($cptPrefix . 'assets/images/logo.jpg') ?>">

    <link rel="shortcut icon" href="<?= cpt_e($cptPrefix . 'assets/images/logo.jpg') ?>" type="image/x-icon">
    <link rel="icon" type="image/x-icon" href="<?= cpt_e($cptPrefix . 'assets/images/logo.jpg') ?>">

    <!-- Fonts: Barlow Condensed (Sports Headlines) + Inter & Plus Jakarta Sans -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Preload full-bleed hero stadium & athlete cutout -->
    <link rel="preload" as="image" href="<?= cpt_e($cptPrefix . 'assets/images/hero-stadium-night.webp') ?>" type="image/webp" fetchpriority="high">
    <link rel="preload" as="image" href="<?= cpt_e($cptPrefix . 'assets/images/hero-batsman.webp') ?>" type="image/webp" fetchpriority="high">

    <!-- Landing Page Design System -->
    <link rel="stylesheet" href="<?= cpt_e($cptPrefix . 'assets/css/landing.css?v=20261211b') ?>">
</head>
<body class="cpt-landing-body" data-live-api="<?= cpt_e($cptPrefix . 'includes/landing_live_matches.php?prefix=' . rawurlencode($cptPrefix)) ?>">
    <a href="#main-content" class="cpt-skip-link cpt-sr-only">Skip to main content</a>
    <div id="scrollSentinel" class="cpt-scroll-sentinel" aria-hidden="true"></div>

    <?php cpt_render_landing_nav($cptPrefix, $sectionFlags); ?>

    <main id="main-content">
        <?php
        cpt_render_landing_hero($cptPrefix, $landingData['stats']);
        cpt_render_live_match_centre($landingData['matches'], $cptPrefix);
        cpt_render_teams_section($landingData['teams'], $cptPrefix);
        cpt_render_players_section($landingData['players'], $cptPrefix);
        cpt_render_tournaments_section($landingData['tournaments'], $cptPrefix);
        cpt_render_journey_section($cptPrefix);
        cpt_render_final_cta($cptPrefix);
        cpt_render_contact_section($cptPrefix);
        ?>
    </main>

    <?php cpt_render_landing_footer($cptPrefix, $sectionFlags); ?>

    <!-- GSAP + ScrollTrigger (deferred; page remains fully functional if unavailable) -->
    <script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/gsap.min.js"></script>
    <script defer src="https://cdn.jsdelivr.net/npm/gsap@3.12.5/dist/ScrollTrigger.min.js"></script>

    <!-- Core Landing Interactions -->
    <script defer src="<?= cpt_e($cptPrefix . 'assets/js/landing.js?v=20261211b') ?>"></script>

    <!-- Three.js Interactive 3D Cricket Environment & Trophy -->
    <script type="module" src="<?= cpt_e($cptPrefix . 'assets/js/landing-3d.js?v=20261211d') ?>"></script>

    <!-- Android WebView OneSignal Player ID Sync -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Android !== 'undefined' && typeof Android.getPlayerId === 'function') {
                const pid = Android.getPlayerId();
                if (pid && pid.length > 0) {
                    setTimeout(function () {
                        fetch('//' + window.location.host + '/CPT_LEAGUE/save_player_id.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ player_id: pid })
                        }).catch(function () {});
                    }, 1000);
                }
            }
        });
    </script>
</body>
</html>
