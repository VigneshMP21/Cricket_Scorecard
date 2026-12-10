<?php
// login/login.php
// User login page

require_once '../includes/db.php';
require_once '../includes/auth_components.php';

// Redirect if already logged in
cpt_auth_redirect_if_logged_in();

// Initialize variables
$email = isset($_COOKIE['remember_email']) ? (string) $_COOKIE['remember_email'] : '';
$password = '';
$error = '';
$success = '';

if (isset($_GET['account_deleted']) && $_GET['account_deleted'] == 1) {
    $success = "Your account has been successfully deleted. We're sorry to see you go.";
}

// Process login form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $email = sanitize_input($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');

    if ($email === '' || $password === '') {
        $error = "Please enter both your email address and password.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";
    } else {
        try {
            $stmt = $pdo->prepare("SELECT id, name, email, password, role, profile_image, profile_image_url FROM users WHERE email = ? LIMIT 1");
            $stmt->execute([$email]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($row && password_verify($password, $row['password'])) {
                session_regenerate_id(true);

                $_SESSION['user_id'] = $row['id'];
                $_SESSION['user_name'] = $row['name'];
                $_SESSION['user_email'] = $row['email'];
                $_SESSION['role'] = $row['role'];
                $_SESSION['profile_image'] = $row['profile_image'];
                $_SESSION['profile_image_url'] = $row['profile_image_url'] ?? '';

                // Persistent "Remember me" (Selector:Validator)
                if (isset($_POST['remember'])) {
                    $selector = bin2hex(random_bytes(12));
                    $validator = bin2hex(random_bytes(32));
                    $validator_hash = hash('sha256', $validator);
                    $expiry = date("Y-m-d H:i:s", strtotime("+30 days"));

                    try {
                        $token_stmt = $pdo->prepare("INSERT INTO remember_tokens (user_id, selector, validator_hash, expires_at) VALUES (?, ?, ?, ?)");
                        $token_stmt->execute([$row['id'], $selector, $validator_hash, $expiry]);

                        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
                            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
                            || (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443);

                        setcookie('remember_token', $selector . ':' . $validator, [
                            'expires' => time() + (30 * 24 * 60 * 60),
                            'path' => '/',
                            'secure' => $isHttps,
                            'httponly' => true,
                            'samesite' => 'Lax',
                        ]);
                    } catch (PDOException $e) {
                        error_log("Remember token storage error: " . $e->getMessage());
                    }
                }

                session_write_close();

                // Link OneSignal Player ID if provided
                $onesignal_player_id = sanitize_input($_POST['onesignal_player_id'] ?? '');
                if ($onesignal_player_id !== '') {
                    try {
                        $dev_stmt = $pdo->prepare("
                            INSERT INTO user_devices (user_id, onesignal_player_id)
                            VALUES (?, ?)
                            ON DUPLICATE KEY UPDATE user_id = ?, updated_at = NOW()
                        ");
                        $dev_stmt->execute([$row['id'], $onesignal_player_id, $row['id']]);
                        $_SESSION['player_id'] = $onesignal_player_id;
                    } catch (PDOException $e) {
                        error_log("OneSignal Link Error: " . $e->getMessage());
                    }
                }

                // Role-based redirect
                $base_url = cpt_auth_base_url();
                if ($row['role'] === 'admin') {
                    header("Location: " . $base_url . "admin/admin_dashboard.php");
                } elseif ($row['role'] === 'player') {
                    header("Location: " . $base_url . "player/player_dashboard.php");
                } else {
                    header("Location: " . $base_url . "audience/audience_dashboard.php");
                }
                exit();
            } else {
                // Generic error to prevent account enumeration
                $error = "Invalid email address or password. Please check your credentials and try again.";
            }
        } catch (PDOException $e) {
            error_log("Login DB Error: " . $e->getMessage());
            $error = "Unable to sign in right now. Please try again shortly.";
        }
    }
}

cpt_render_auth_start([
    'title' => 'Sign In',
    'description' => 'Sign in to your CPT League account to manage matches, teams, and player profiles.',
    'kicker' => 'Official League Portal',
    'headlineLine1' => 'WELCOME TO',
    'headlineLine2' => 'THE GAME.',
    'subtext' => 'Your league. Your team. Your cricket journey.',
    'switchPromptHtml' => 'New here? <a href="register.php">Create an account</a>',
    'formVariant' => 'default',
    'includeCropper' => false,
]);
?>

<div class="cpt-form-header">
    <h1 class="cpt-form-title">Welcome Back</h1>
    <p class="cpt-form-subtitle">Sign in to continue your CPT League journey.</p>
</div>

<?php if ($error !== ''): ?>
    <div class="cpt-alert cpt-alert--error" role="alert">
        <?= cpt_lucide_icon('alert-circle') ?>
        <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
<?php endif; ?>

<?php if ($success !== ''): ?>
    <div class="cpt-alert cpt-alert--success" role="status">
        <?= cpt_lucide_icon('check-circle-2') ?>
        <div><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
<?php endif; ?>

<form method="POST" action="" id="loginForm" novalidate data-cpt-validate>
    <input type="hidden" id="onesignal_player_id" name="onesignal_player_id" value="">

    <div class="cpt-field">
        <label for="email" class="cpt-label">
            Email Address <span class="cpt-label-req" aria-hidden="true">*</span>
        </label>
        <div class="cpt-input-box">
            <?= cpt_lucide_icon('mail', 'cpt-input-icon') ?>
            <input
                type="email"
                class="cpt-input"
                id="email"
                name="email"
                value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                placeholder="you@example.com"
                autocomplete="username"
                autocapitalize="none"
                autocorrect="off"
                spellcheck="false"
                enterkeyhint="next"
                required
                data-error="email-error"
                data-required-msg="Please enter your email address."
                data-invalid-msg="Please enter a valid email address.">
        </div>
        <div id="email-error" class="cpt-field-error">
            <?= cpt_lucide_icon('alert-circle') ?>
            <span class="cpt-err-text"></span>
        </div>
    </div>

    <div class="cpt-field">
        <label for="password" class="cpt-label">
            Password <span class="cpt-label-req" aria-hidden="true">*</span>
        </label>
        <div class="cpt-input-box">
            <?= cpt_lucide_icon('lock', 'cpt-input-icon') ?>
            <input
                type="password"
                class="cpt-input cpt-input--password"
                id="password"
                name="password"
                placeholder="Enter your password"
                autocomplete="current-password"
                enterkeyhint="done"
                required
                data-error="password-error"
                data-required-msg="Please enter your password.">
            <button
                type="button"
                class="cpt-pw-toggle"
                data-target="password"
                aria-pressed="false"
                aria-label="Show password">
                <?= cpt_lucide_icon('eye', 'icon-eye') ?>
                <?= cpt_lucide_icon('eye-off', 'icon-eye-off') ?>
            </button>
        </div>
        <div id="password-error" class="cpt-field-error">
            <?= cpt_lucide_icon('alert-circle') ?>
            <span class="cpt-err-text"></span>
        </div>
    </div>

    <div class="cpt-form-row">
        <label for="remember" class="cpt-checkbox-wrap">
            <input class="cpt-checkbox" type="checkbox" id="remember" name="remember" checked>
            <span>Remember me</span>
        </label>
        <a href="forgot_password.php" class="cpt-text-link">Forgot Password?</a>
    </div>

    <button type="submit" class="cpt-btn-primary" data-loading-label="Signing In...">
        <progress class="cpt-btn-spinner" aria-label="Signing in"></progress>
        <span class="cpt-btn-text">Sign In</span>
        <?= cpt_lucide_icon('arrow-right', 'cpt-btn-arrow') ?>
    </button>

    <p class="cpt-form-footer-note">
        New to CPT League?
        <a href="register.php">Create an account</a>
    </p>
</form>

<?php
cpt_render_auth_end(false);
?>
