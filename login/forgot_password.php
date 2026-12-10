<?php
// login/forgot_password.php
// OTP-based Forgot Password page

require_once '../includes/db.php';
require_once '../includes/auth_components.php';
date_default_timezone_set('Asia/Kolkata');

// Redirect if already logged in
cpt_auth_redirect_if_logged_in();

// Initialize variables
$email = '';
$otp = '';
$new_password = '';
$confirm_password = '';
$error = '';
$success = '';
$otp_sent = '';
$show_otp_form = false;

// Process AJAX resend OTP request before any HTML output
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['resend_otp'])) {
    $email = mysqli_real_escape_string($conn, trim((string) ($_POST['email'] ?? '')));

    if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $otp_code = str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
        $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

        $update_sql = "UPDATE users SET otp_code = ?, otp_expiry = ? WHERE email = ?";
        $update_stmt = mysqli_prepare($conn, $update_sql);
        if ($update_stmt) {
            mysqli_stmt_bind_param($update_stmt, "sss", $otp_code, $otp_expiry, $email);
            if (mysqli_stmt_execute($update_stmt)) {
                $user_name = 'Player';
                $name_sql = "SELECT name FROM users WHERE email = ?";
                $name_stmt = mysqli_prepare($conn, $name_sql);
                if ($name_stmt) {
                    mysqli_stmt_bind_param($name_stmt, "s", $email);
                    mysqli_stmt_execute($name_stmt);
                    mysqli_stmt_bind_result($name_stmt, $fetched_name);
                    if (mysqli_stmt_fetch($name_stmt) && !empty($fetched_name)) {
                        $user_name = $fetched_name;
                    }
                    mysqli_stmt_close($name_stmt);
                }

                if (sendOTPEmail($email, $user_name, $otp_code)) {
                    echo '<div class="cpt-alert cpt-alert--success">New verification code sent to your email.</div>';
                } else {
                    echo '<div class="cpt-alert cpt-alert--error">Failed to send verification code. Please try again.</div>';
                }
            } else {
                echo '<div class="cpt-alert cpt-alert--error">Failed to generate new verification code. Please try again.</div>';
            }
            mysqli_stmt_close($update_stmt);
        } else {
            echo '<div class="cpt-alert cpt-alert--error">Unable to process request right now.</div>';
        }
    } else {
        echo '<div class="cpt-alert cpt-alert--error">Please provide a valid email address.</div>';
    }
    exit;
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        if (isset($_POST['send_otp'])) {
            // Step 1: Send OTP
            $email = mysqli_real_escape_string($conn, trim((string) ($_POST['email'] ?? '')));

            if ($email === '') {
                $error = "Please enter your email address.";
            } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $error = "Please enter a valid email address.";
            } else {
                $sql = "SELECT id, name FROM users WHERE email = ?";
                $stmt = mysqli_prepare($conn, $sql);
                if (!$stmt) {
                    throw new Exception("Database prepare failed: " . mysqli_error($conn));
                }
                mysqli_stmt_bind_param($stmt, "s", $email);
                if (!mysqli_stmt_execute($stmt)) {
                    throw new Exception("Database execute failed: " . mysqli_stmt_error($stmt));
                }
                $result = mysqli_stmt_get_result($stmt);

                if ($row = mysqli_fetch_assoc($result)) {
                    $otp_code = str_pad((string) mt_rand(0, 999999), 6, '0', STR_PAD_LEFT);
                    $otp_expiry = date('Y-m-d H:i:s', strtotime('+10 minutes'));

                    $update_sql = "UPDATE users SET otp_code = ?, otp_expiry = ? WHERE email = ?";
                    $update_stmt = mysqli_prepare($conn, $update_sql);
                    if (!$update_stmt) {
                        throw new Exception("OTP update prepare failed: " . mysqli_error($conn));
                    }
                    mysqli_stmt_bind_param($update_stmt, "sss", $otp_code, $otp_expiry, $email);

                    if (mysqli_stmt_execute($update_stmt)) {
                        if (sendOTPEmail($email, $row['name'], $otp_code)) {
                            $otp_sent = "A 6-digit verification code has been sent to your email. Please check your inbox.";
                            $show_otp_form = true;
                        } else {
                            $error = "Failed to send verification email. Please try again.";
                        }
                    } else {
                        throw new Exception("OTP update execute failed: " . mysqli_stmt_error($update_stmt));
                    }
                    mysqli_stmt_close($update_stmt);
                } else {
                    $error = "Unable to find a registered account for that email address. Please verify and try again.";
                }
                mysqli_stmt_close($stmt);
            }
        } elseif (isset($_POST['verify_reset'])) {
            // Step 2: Verify OTP and reset password
            $email = mysqli_real_escape_string($conn, trim((string) ($_POST['email'] ?? '')));
            $otp = trim((string) ($_POST['otp'] ?? ''));
            $new_password = (string) ($_POST['new_password'] ?? '');
            $confirm_password = (string) ($_POST['confirm_password'] ?? '');

            if ($email === '' || $otp === '' || $new_password === '' || $confirm_password === '') {
                $error = "All fields are required.";
                $show_otp_form = true;
            } elseif (!preg_match('/^\d{6}$/', $otp)) {
                $error = "Please enter a valid 6-digit verification code.";
                $show_otp_form = true;
            } elseif (strlen($new_password) < 6) {
                $error = "Password must be at least 6 characters.";
                $show_otp_form = true;
            } elseif ($new_password !== $confirm_password) {
                $error = "Passwords do not match.";
                $show_otp_form = true;
            } else {
                $sql = "SELECT id, otp_code, otp_expiry FROM users WHERE email = ?";
                $stmt = mysqli_prepare($conn, $sql);
                mysqli_stmt_bind_param($stmt, "s", $email);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_bind_result($stmt, $user_id, $stored_otp, $stored_expiry);
                mysqli_stmt_fetch($stmt);
                mysqli_stmt_close($stmt);

                if ($stored_otp && trim($stored_otp) === trim($otp) && $stored_expiry > date('Y-m-d H:i:s')) {
                    $hashed_password = password_hash($new_password, PASSWORD_DEFAULT);

                    $update_sql = "UPDATE users SET password = ?, otp_code = NULL, otp_expiry = NULL WHERE email = ?";
                    $update_stmt = mysqli_prepare($conn, $update_sql);
                    mysqli_stmt_bind_param($update_stmt, "ss", $hashed_password, $email);

                    if (mysqli_stmt_execute($update_stmt)) {
                        $confirmation_email = $email;
                        $email_sent = sendPasswordResetConfirmation($confirmation_email);

                        $success = "Password has been reset successfully! You can now sign in.";
                        if ($email_sent) {
                            $success .= " A confirmation email has been sent to your address.";
                        }

                        $email = $otp = $new_password = $confirm_password = '';
                        $show_otp_form = false;
                    } else {
                        $error = "Failed to reset password. Please try again.";
                        $show_otp_form = true;
                    }
                    mysqli_stmt_close($update_stmt);
                } else {
                    if (!$stored_otp) {
                        $error = "No active verification code found. Please request a new code.";
                    } elseif (trim($stored_otp) !== trim($otp)) {
                        $error = "Invalid verification code. Please check and try again.";
                    } elseif ($stored_expiry <= date('Y-m-d H:i:s')) {
                        $error = "This verification code has expired. Please request a new code.";
                    } else {
                        $error = "Invalid or expired verification code. Please request a new code.";
                    }
                    $show_otp_form = true;
                }
            }
        }
    } catch (Exception $e) {
        error_log("Forgot Password Error: " . $e->getMessage());
        $error = "An internal error occurred. Please try again later.";
    }
}

cpt_render_auth_start([
    'title' => $show_otp_form ? 'Reset Password' : 'Forgot Password',
    'description' => 'Reset your CPT League account password securely using email verification.',
    'kicker' => 'Account Recovery',
    'headlineLine1' => 'BACK IN',
    'headlineLine2' => 'THE CREASE.',
    'subtext' => 'Verify your email and regain secure access to your CPT League account.',
    'switchPromptHtml' => 'Remembered it? <a href="login.php">Sign in</a>',
    'formVariant' => 'default',
    'includeCropper' => false,
]);
?>

<div class="cpt-stepper" aria-label="Password recovery progress">
    <div class="cpt-step-item <?= !$show_otp_form && $success === '' ? 'is-active' : 'is-done' ?>">
        <span class="cpt-step-num">1</span>
        <span>Identify</span>
    </div>
    <span class="cpt-step-sep" aria-hidden="true"></span>
    <div class="cpt-step-item <?= $show_otp_form ? 'is-active' : ($success !== '' ? 'is-done' : '') ?>">
        <span class="cpt-step-num">2</span>
        <span>Reset Password</span>
    </div>
</div>

<div class="cpt-form-header">
    <h1 class="cpt-form-title">
        <?= $show_otp_form ? 'Reset Password' : 'Forgot Password?' ?>
    </h1>
    <p class="cpt-form-subtitle">
        <?= $show_otp_form
            ? 'Enter the 6-digit verification code sent to your email and choose a new password.'
            : 'Enter your registered email address and we will send you a 6-digit verification code.' ?>
    </p>
</div>

<?php if ($error !== ''): ?>
    <div class="cpt-alert cpt-alert--error" role="alert">
        <?= cpt_lucide_icon('alert-circle') ?>
        <div><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
<?php endif; ?>

<?php if ($otp_sent !== ''): ?>
    <div class="cpt-alert cpt-alert--success" role="status">
        <?= cpt_lucide_icon('check-circle-2') ?>
        <div><?= htmlspecialchars($otp_sent, ENT_QUOTES, 'UTF-8') ?></div>
    </div>
<?php endif; ?>

<?php if ($success !== ''): ?>
    <div class="cpt-alert cpt-alert--success" role="status">
        <?= cpt_lucide_icon('check-circle-2') ?>
        <div><?= htmlspecialchars($success, ENT_QUOTES, 'UTF-8') ?></div>
    </div>

    <a href="login.php" class="cpt-btn-primary">
        <span>Continue to Sign In</span>
        <?= cpt_lucide_icon('arrow-right', 'cpt-btn-arrow') ?>
    </a>
<?php endif; ?>

<?php if (!$show_otp_form && $success === ''): ?>
    <!-- Step 1: Enter Email Form -->
    <form id="emailForm" method="POST" action="" novalidate data-cpt-validate>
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
                    enterkeyhint="done"
                    required
                    data-error="email-error"
                    data-required-msg="Please enter your registered email address."
                    data-invalid-msg="Please enter a valid email address.">
            </div>
            <div id="email-error" class="cpt-field-error">
                <?= cpt_lucide_icon('alert-circle') ?>
                <span class="cpt-err-text"></span>
            </div>
        </div>

        <button type="submit" name="send_otp" value="1" class="cpt-btn-primary" data-loading-label="Sending Code...">
            <progress class="cpt-btn-spinner" aria-label="Sending verification code"></progress>
            <span class="cpt-btn-text">Reset Password</span>
            <?= cpt_lucide_icon('arrow-right', 'cpt-btn-arrow') ?>
        </button>
    </form>
<?php endif; ?>

<?php if ($show_otp_form): ?>
    <!-- Step 2: OTP Verification and New Password Form -->
    <form id="resetForm" method="POST" action="" novalidate data-cpt-validate>
        <input type="hidden" name="email" value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>">

        <div class="cpt-field">
            <label for="otp" class="cpt-label">
                Verification Code (6 Digits) <span class="cpt-label-req" aria-hidden="true">*</span>
            </label>
            <div class="cpt-input-box">
                <?= cpt_lucide_icon('key-round', 'cpt-input-icon') ?>
                <input
                    type="text"
                    class="cpt-input cpt-input--otp"
                    id="otp"
                    name="otp"
                    maxlength="6"
                    inputmode="numeric"
                    autocomplete="one-time-code"
                    pattern="[0-9]{6}"
                    placeholder="000000"
                    enterkeyhint="next"
                    required
                    data-error="otp-error"
                    data-required-msg="Please enter the 6-digit verification code.">
            </div>
            <div id="otp-error" class="cpt-field-error">
                <?= cpt_lucide_icon('alert-circle') ?>
                <span class="cpt-err-text"></span>
            </div>
            <div class="cpt-resend-row">
                <span>Didn't receive the code?</span>
                <button type="button" id="resendOtpBtn" class="cpt-resend-btn">Resend Code</button>
            </div>
        </div>

        <div class="cpt-field">
            <label for="new_password" class="cpt-label">
                New Password <span class="cpt-label-req" aria-hidden="true">*</span>
            </label>
            <div class="cpt-input-box">
                <?= cpt_lucide_icon('lock', 'cpt-input-icon') ?>
                <input
                    type="password"
                    class="cpt-input cpt-input--password"
                    id="new_password"
                    name="new_password"
                    placeholder="Min 6 characters"
                    autocomplete="new-password"
                    minlength="6"
                    enterkeyhint="next"
                    required
                    aria-describedby="pwMinRule"
                    data-error="new-password-error"
                    data-required-msg="Please enter a new password.">
                <button
                    type="button"
                    class="cpt-pw-toggle"
                    data-target="new_password"
                    aria-pressed="false"
                    aria-label="Show new password">
                    <?= cpt_lucide_icon('eye', 'icon-eye') ?>
                    <?= cpt_lucide_icon('eye-off', 'icon-eye-off') ?>
                </button>
            </div>
            <div id="new-password-error" class="cpt-field-error">
                <?= cpt_lucide_icon('alert-circle') ?>
                <span class="cpt-err-text"></span>
            </div>

            <div id="pwStrengthBox" class="cpt-pw-strength" data-level="0">
                <div class="cpt-pw-bars" aria-hidden="true">
                    <span class="cpt-pw-bar"></span>
                    <span class="cpt-pw-bar"></span>
                    <span class="cpt-pw-bar"></span>
                    <span class="cpt-pw-bar"></span>
                </div>
                <div class="cpt-pw-meta">
                    <span id="pwMinRule" class="cpt-pw-rule">
                        <?= cpt_lucide_icon('check-circle-2') ?>
                        <span>At least 6 characters required</span>
                    </span>
                    <span id="pwStrengthLabel" class="cpt-pw-label">Enter password</span>
                </div>
            </div>
        </div>

        <div class="cpt-field">
            <label for="confirm_password" class="cpt-label">
                Confirm New Password <span class="cpt-label-req" aria-hidden="true">*</span>
            </label>
            <div class="cpt-input-box">
                <?= cpt_lucide_icon('lock', 'cpt-input-icon') ?>
                <input
                    type="password"
                    class="cpt-input cpt-input--password"
                    id="confirm_password"
                    name="confirm_password"
                    placeholder="Re-enter your new password"
                    autocomplete="new-password"
                    minlength="6"
                    enterkeyhint="done"
                    required
                    data-error="confirm-password-error"
                    data-required-msg="Please confirm your new password.">
                <button
                    type="button"
                    class="cpt-pw-toggle"
                    data-target="confirm_password"
                    aria-pressed="false"
                    aria-label="Show confirm password">
                    <?= cpt_lucide_icon('eye', 'icon-eye') ?>
                    <?= cpt_lucide_icon('eye-off', 'icon-eye-off') ?>
                </button>
            </div>
            <div id="confirm-password-error" class="cpt-field-error">
                <?= cpt_lucide_icon('alert-circle') ?>
                <span class="cpt-err-text"></span>
            </div>
            <div id="pwMatchFeedback" class="cpt-pw-match" aria-live="polite"></div>
        </div>

        <button type="submit" name="verify_reset" value="1" class="cpt-btn-primary" data-loading-label="Updating Password...">
            <progress class="cpt-btn-spinner" aria-label="Updating password"></progress>
            <span class="cpt-btn-text">Update Password</span>
            <?= cpt_lucide_icon('arrow-right', 'cpt-btn-arrow') ?>
        </button>

        <a href="forgot_password.php" class="cpt-btn-secondary">
            <?= cpt_lucide_icon('arrow-left') ?>
            <span>Use a Different Email</span>
        </a>
    </form>
<?php endif; ?>

<p class="cpt-form-footer-note">
    <a href="login.php"><?= cpt_lucide_icon('arrow-left') ?> Back to Sign In</a>
</p>

<?php
cpt_render_auth_end(false);

/**
 * Send OTP email
 */
function sendOTPEmail($email, $name, $otp_code)
{
    require_once __DIR__ . '/../includes/mailer.php';

    $safeName = htmlspecialchars((string) $name, ENT_QUOTES, 'UTF-8');
    $safeOtp = htmlspecialchars((string) $otp_code, ENT_QUOTES, 'UTF-8');
    $istTz = new DateTimeZone('Asia/Kolkata');
    $nowIst = new DateTimeImmutable('now', $istTz);
    $current_year = $nowIst->format('Y');
    $expiry_time = $nowIst->modify('+10 minutes')->format('h:i A') . ' IST';

    $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; line-height: 1.6; color: #1E293B; margin: 0; padding: 0; background-color: #F4F6F9; }
        .container { max-width: 600px; margin: 20px auto; background: #ffffff; border-radius: 14px; overflow: hidden; border: 1px solid #E2E8F0; }
        .header { background: linear-gradient(135deg, #0B1628 0%, #087F5B 100%); padding: 36px 24px; text-align: center; color: white; border-bottom: 3px solid #D4A843; }
        .header h1 { margin: 0; font-size: 22px; font-weight: 800; letter-spacing: 0.5px; }
        .content { padding: 36px; }
        .content h2 { color: #0B1628; margin-top: 0; font-size: 19px; font-weight: 700; }
        .otp-container { background: #F8FAFC; border: 2px dashed #CBD5E1; border-radius: 12px; padding: 26px; text-align: center; margin: 24px 0; }
        .otp-code { font-family: 'Courier New', Courier, monospace; font-size: 36px; font-weight: 800; color: #087F5B; letter-spacing: 8px; margin: 0; }
        .expiry-notice { font-size: 13px; color: #64748B; margin-top: 8px; }
        .security-box { background: #FFFBEB; border-left: 4px solid #D4A843; padding: 16px 20px; border-radius: 6px; margin: 24px 0; }
        .security-box h3 { margin: 0 0 6px 0; font-size: 15px; color: #92400E; }
        .security-box p { margin: 0; font-size: 13px; color: #92400E; }
        .footer { background: #F8FAFC; padding: 24px; text-align: center; color: #64748B; font-size: 12px; border-top: 1px solid #E2E8F0; }
        .footer p { margin: 4px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>CPT LEAGUE</h1>
            <p style="margin: 6px 0 0; opacity: 0.88; font-size: 13px;">Secure Account Verification</p>
        </div>
        <div class="content">
            <h2>Hello {$safeName},</h2>
            <p>We received a request to reset the password for your CPT League account. Use the verification code below to proceed:</p>
            <div class="otp-container">
                <div class="otp-code">{$safeOtp}</div>
                <div class="expiry-notice">Valid for 10 minutes (until {$expiry_time})</div>
            </div>
            <div class="security-box">
                <h3>Security Reminder</h3>
                <p>Never share this code with anyone. CPT League support will never ask for your OTP or password.</p>
            </div>
            <p>If you didn't request a password reset, you can safely ignore this email.</p>
            <p style="margin-top: 24px;">Best regards,<br><strong>CPT League Team</strong></p>
        </div>
        <div class="footer">
            <p><strong>CPT League</strong></p>
            <p>&copy; {$current_year} CPT League. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
HTML;

    return sendSmtpEmail([
        'to' => $email,
        'toName' => (string) $name,
        'fromName' => 'CPT Cricket Scorecard',
        'subject' => 'Password Reset OTP - CPT Cricket Scorecard',
        'htmlBody' => $htmlBody,
        'altBody' => "Password Reset OTP: {$otp_code}\n\nThis OTP is valid for 10 minutes. Do not share it with anyone.\n\nIf you didn't request this, please ignore this email.",
        'context' => 'forgot_password_otp',
    ]);
}

/**
 * Send password reset confirmation email
 */
function sendPasswordResetConfirmation($email)
{
    require_once __DIR__ . '/../includes/mailer.php';

    $current_year = date('Y');
    $loginUrl = htmlspecialchars(cpt_auth_base_url() . "login/login.php", ENT_QUOTES, 'UTF-8');

    $htmlBody = <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; line-height: 1.6; color: #1E293B; margin: 0; padding: 0; background-color: #F4F6F9; }
        .container { max-width: 600px; margin: 20px auto; background: #ffffff; border-radius: 14px; overflow: hidden; border: 1px solid #E2E8F0; }
        .header { background: linear-gradient(135deg, #0B1628 0%, #087F5B 100%); padding: 36px 24px; text-align: center; color: white; border-bottom: 3px solid #D4A843; }
        .header h1 { margin: 0; font-size: 22px; font-weight: 800; }
        .content { padding: 36px; text-align: center; }
        .content h2 { color: #0B1628; margin-top: 0; font-size: 20px; font-weight: 700; }
        .info-card { background: #F8FAFC; border-radius: 10px; padding: 20px 24px; text-align: left; margin: 24px 0; border: 1px solid #E2E8F0; }
        .info-card h3 { margin: 0 0 10px 0; font-size: 15px; color: #0B1628; }
        .info-card ul { margin: 0; padding-left: 20px; color: #475569; font-size: 14px; }
        .info-card li { margin-bottom: 6px; }
        .btn { display: inline-block; background: #087F5B; color: #ffffff !important; padding: 13px 30px; text-decoration: none; border-radius: 8px; font-weight: 700; margin-top: 16px; }
        .footer { background: #F8FAFC; padding: 24px; text-align: center; color: #64748B; font-size: 12px; border-top: 1px solid #E2E8F0; }
        .footer p { margin: 4px 0; }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <h1>CPT LEAGUE</h1>
            <p style="margin: 6px 0 0; opacity: 0.88; font-size: 13px;">Password Successfully Reset</p>
        </div>
        <div class="content">
            <h2>Password Reset Successful</h2>
            <p>Your CPT League account password has been updated. You can now sign in using your new credentials.</p>
            <a href="{$loginUrl}" class="btn">Sign In to Account</a>
            <div class="info-card">
                <h3>Security Tips</h3>
                <ul>
                    <li>Do not share your password with anyone.</li>
                    <li>Update your password immediately if you suspect unauthorized access.</li>
                    <li>Use a unique password for your CPT League account.</li>
                </ul>
            </div>
            <p style="font-size: 13px; color: #64748B;">If you did not perform this action, please contact support immediately.</p>
        </div>
        <div class="footer">
            <p><strong>CPT League</strong></p>
            <p>&copy; {$current_year} CPT League. All rights reserved.</p>
        </div>
    </div>
</body>
</html>
HTML;

    return sendSmtpEmail([
        'to' => $email,
        'fromName' => 'CPT Cricket Scorecard',
        'subject' => 'Password Reset Successful - CPT Cricket Scorecard',
        'htmlBody' => $htmlBody,
        'altBody' => "Your password has been successfully reset. If you did not make this change, please contact support immediately.",
        'context' => 'forgot_password_confirmation',
    ]);
}
?>
