<?php
// includes/auth_components.php
// Reusable Authentication Layout, Typography, Lucide SVG Icons, and Helpers

/**
 * Returns an inline Lucide SVG icon by name.
 */
function cpt_lucide_icon(string $name, string $class = '', string $extraAttrs = ''): string
{
    $paths = [
        'arrow-left' => '<path d="m12 19-7-7 7-7"/><path d="M19 12H5"/>',
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'mail' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'lock' => '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
        'eye' => '<path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/><circle cx="12" cy="12" r="3"/>',
        'eye-off' => '<path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49"/><path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/><path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143"/><path d="m2 2 20 20"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'user-check' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><polyline points="16 11 18 13 22 9"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'map-pin' => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'camera' => '<path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3z"/><circle cx="12" cy="13" r="3"/>',
        'upload' => '<path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"/><polyline points="17 8 12 3 7 8"/><line x1="12" x2="12" y1="3" y2="15"/>',
        'trash-2' => '<path d="M3 6h18"/><path d="M19 6v14c0 1-1 2-2 2H7c-1 0-2-1-2-2V6"/><path d="M8 6V4c0-1 1-2 2-2h4c1 0 2 1 2 2v2"/><line x1="10" x2="10" y1="11" y2="17"/><line x1="14" x2="14" y1="11" y2="17"/>',
        'alert-circle' => '<circle cx="12" cy="12" r="10"/><line x1="12" x2="12" y1="8" y2="12"/><line x1="12" x2="12.01" y1="16" y2="16"/>',
        'check-circle-2' => '<circle cx="12" cy="12" r="10"/><path d="m9 12 2 2 4-4"/>',
        'check' => '<path d="M20 6 9 17l-5-5"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'shield-check' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/><path d="m9 12 2 2 4-4"/>',
        'key-round' => '<path d="M2.586 17.414A2 2 0 0 0 2 18.828V21a1 1 0 0 0 1 1h3a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h1a1 1 0 0 0 1-1v-1a1 1 0 0 1 1-1h.172a2 2 0 0 0 1.414-.586l.814-.814a6.5 6.5 0 1 0-4-4z"/><circle cx="16.5" cy="7.5" r=".5" fill="currentColor"/>',
        'megaphone' => '<path d="m3 11 18-5v12L3 14v-3z"/><path d="M11.6 16.8a3 3 0 1 1-5.8-1.6"/>',
    ];

    $inner = $paths[$name] ?? '';
    $classAttr = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';
    $attrs = $extraAttrs !== '' ? ' ' . $extraAttrs : '';

    return '<svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . $classAttr . $attrs . '>' . $inner . '</svg>';
}

/**
 * Returns the base URL using the active request scheme and host.
 */
function cpt_auth_base_url(): string
{
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);
    $scheme = $isHttps ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    return $scheme . '://' . $host . '/CPT_LEAGUE/';
}

/**
 * Redirects authenticated users to their role-specific dashboard.
 */
function cpt_auth_redirect_if_logged_in(): void
{
    if (!isset($_SESSION['user_id'])) {
        return;
    }

    $baseUrl = cpt_auth_base_url();
    $role = $_SESSION['role'] ?? '';
    if ($role === 'admin') {
        header('Location: ' . $baseUrl . 'admin/admin_dashboard.php');
    } elseif ($role === 'player') {
        header('Location: ' . $baseUrl . 'player/player_dashboard.php');
    } else {
        header('Location: ' . $baseUrl . 'audience/audience_dashboard.php');
    }
    exit();
}

/**
 * Renders the HTML <head> and opening split-screen shell.
 *
 * @param array $config {
 *   title: string,
 *   description: string,
 *   kicker: string,
 *   headlineLine1: string,
 *   headlineLine2: string,
 *   subtext: string,
 *   switchPromptHtml: string,
 *   formVariant: 'default'|'register',
 *   includeCropper: bool
 * }
 */
function cpt_render_auth_start(array $config): void
{
    $title = htmlspecialchars($config['title'] ?? 'CPT League', ENT_QUOTES, 'UTF-8');
    $description = htmlspecialchars($config['description'] ?? 'CPT League official cricket management portal.', ENT_QUOTES, 'UTF-8');
    $kicker = htmlspecialchars($config['kicker'] ?? 'Official League Portal', ENT_QUOTES, 'UTF-8');
    $line1 = htmlspecialchars($config['headlineLine1'] ?? 'WELCOME TO', ENT_QUOTES, 'UTF-8');
    $line2 = htmlspecialchars($config['headlineLine2'] ?? 'THE GAME.', ENT_QUOTES, 'UTF-8');
    $subtext = htmlspecialchars($config['subtext'] ?? 'Your league. Your team. Your cricket journey.', ENT_QUOTES, 'UTF-8');
    $switchHtml = $config['switchPromptHtml'] ?? '';
    $formVariant = ($config['formVariant'] ?? 'default') === 'register' ? ' cpt-auth-form-wrap--register' : '';
    $includeCropper = !empty($config['includeCropper']);
    $homeUrl = is_file(__DIR__ . '/../../index.php') ? '../../index.php' : '../index.php';
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="<?= $description ?>">
    <title><?= $title ?> | CPT League</title>
    <link rel="shortcut icon" href="../assets/images/logo.jpg" type="image/x-icon">
    <link rel="icon" type="image/x-icon" href="../assets/images/logo.jpg">

    <!-- Fonts: Barlow Condensed (Sports Headlines) + Inter & Plus Jakarta Sans (UI/Forms) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Inter:wght@400;500;600;700&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">

    <!-- Preload stadium hero image -->
    <link rel="preload" as="image" href="../assets/images/auth-stadium.jpg">

    <?php if ($includeCropper): ?>
        <link href="../assets/vendor/bootstrap/css/bootstrap.min.css" rel="stylesheet">
        <link rel="stylesheet" href="../assets/vendor/cropperjs/cropper.min.css">
    <?php endif; ?>

    <link rel="stylesheet" href="../assets/css/auth.css?v=20261210c">
</head>
<body class="cpt-auth-body">
    <a href="#auth-main-content" class="cpt-skip-link cpt-sr-only">Skip to authentication form</a>

    <div class="cpt-auth-shell">
        <!-- Left Section: Cricket Branding (45%) -->
        <aside class="cpt-auth-brand" aria-label="CPT League Branding">
            <div class="cpt-brand-media" aria-hidden="true">
                <img
                    src="../assets/images/auth-stadium.webp"
                    srcset="../assets/images/auth-stadium-480.webp 480w, ../assets/images/auth-stadium-800.webp 800w, ../assets/images/auth-stadium.webp 864w"
                    sizes="(max-width: 991px) 100vw, 45vw"
                    alt=""
                    width="864"
                    height="1152"
                    class="cpt-brand-img"
                    fetchpriority="high"
                    onerror="if(!this.dataset.fb){this.dataset.fb='1';this.removeAttribute('srcset');this.removeAttribute('sizes');this.src='../assets/images/auth-stadium.jpg';}else if(this.dataset.fb==='1'){this.dataset.fb='2';this.src='../assets/images/bdimg.jpg';}else{this.style.display='none';}">
            </div>
            <div class="cpt-brand-overlay" aria-hidden="true"></div>
            <div class="cpt-brand-geometry" aria-hidden="true">
                <div class="cpt-brand-diagonal"></div>
                <svg class="cpt-brand-pitch-svg" viewBox="0 0 320 320" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="220" cy="220" r="145" stroke="#FFFFFF" stroke-width="1.5" stroke-dasharray="6 6"/>
                    <circle cx="220" cy="220" r="95" stroke="#D4A843" stroke-width="1.5"/>
                    <rect x="192" y="140" width="56" height="120" rx="4" stroke="#FFFFFF" stroke-width="1.5"/>
                    <line x1="178" y1="170" x2="262" y2="170" stroke="#D4A843" stroke-width="1.5"/>
                </svg>
            </div>

            <div class="cpt-brand-content">
                <div class="cpt-brand-header">
                    <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" class="cpt-brand-logo-link" aria-label="CPT League Home">
                        <span class="cpt-brand-logo-frame">
                            <img
                                src="../assets/images/logo.jpg"
                                alt="CPT League"
                                width="48"
                                height="48"
                                class="cpt-brand-logo-img"
                                onerror="if(!this.dataset.fb){this.dataset.fb='1';this.src='https://res.cloudinary.com/dffnuolqw/image/upload/v1776484189/logo_jhar6d.jpg';}">
                        </span>
                        <span class="cpt-brand-wordmark">
                            <span class="cpt-brand-name">CPT LEAGUE</span>
                            <span class="cpt-brand-tag">Cricket Management</span>
                        </span>
                    </a>
                </div>

                <div class="cpt-brand-hero">
                    <div class="cpt-brand-kicker">
                        <span class="cpt-brand-kicker-bar" aria-hidden="true"></span>
                        <span><?= $kicker ?></span>
                    </div>
                    <h2 class="cpt-brand-headline">
                        <?= $line1 ?>
                        <span class="cpt-gold"><?= $line2 ?></span>
                    </h2>
                    <p class="cpt-brand-subtext"><?= $subtext ?></p>
                </div>

                <div class="cpt-brand-footer">
                    <span class="cpt-brand-footer-dot" aria-hidden="true"></span>
                    <span>Official CPT Cricket League Portal</span>
                </div>
            </div>
        </aside>

        <!-- Right Section: Authentication Form (55%) -->
        <div class="cpt-auth-panel">
            <header class="cpt-auth-topbar">
                <a href="<?= htmlspecialchars($homeUrl, ENT_QUOTES, 'UTF-8') ?>" class="cpt-back-link">
                    <?= cpt_lucide_icon('arrow-left') ?>
                    <span>Back to Home</span>
                </a>
                <?php if ($switchHtml !== ''): ?>
                    <div class="cpt-auth-switch-pill"><?= $switchHtml ?></div>
                <?php endif; ?>
            </header>

            <main id="auth-main-content" class="cpt-auth-main" tabindex="-1">
                <div class="cpt-auth-form-wrap<?= $formVariant ?>">
    <?php
}

/**
 * Closes the split-screen shell so full-page top-layer modals/dialogs can live directly under <body>.
 */
function cpt_render_auth_shell_end(): void
{
    if (!empty($GLOBALS['_cpt_auth_shell_closed'])) {
        return;
    }
    $GLOBALS['_cpt_auth_shell_closed'] = true;
    ?>
                </div>
            </main>
        </div>
    </div>
    <?php
}

/**
 * Renders closing layout tags, JS scripts, and Android WebView OneSignal integration.
 */
function cpt_render_auth_end(bool $includeCropper = false): void
{
    cpt_render_auth_shell_end();
    ?>

    <?php if ($includeCropper): ?>
        <script src="../assets/vendor/bootstrap/js/bootstrap.bundle.min.js"></script>
        <script src="../assets/vendor/cropperjs/cropper.min.js"></script>
    <?php endif; ?>

    <script src="../assets/js/auth.js?v=20261210c"></script>

    <!-- OneSignal Player ID Sync (Android WebView) -->
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            if (typeof Android !== 'undefined' && typeof Android.getPlayerId === 'function') {
                const pid = Android.getPlayerId();
                if (pid && pid.length > 0) {
                    const hiddenField = document.getElementById('onesignal_player_id');
                    if (hiddenField) {
                        hiddenField.value = pid;
                    }
                    setTimeout(function () {
                        fetch('//' + window.location.host + '/CPT_LEAGUE/save_player_id.php', {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/json' },
                            body: JSON.stringify({ player_id: pid })
                        }).catch(function (err) {
                            console.error('OneSignal Sync Error:', err);
                        });
                    }, 1000);
                }
            }
        });
    </script>
</body>
</html>
    <?php
}
?>
