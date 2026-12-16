<?php
// login/register.php
// Player registration page

require_once '../includes/db.php';
require_once '../includes/onesignal_utils.php';
require_once '../includes/auth_components.php';

$cloud_name = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? "";
$upload_preset = $_ENV['CLOUDINARY_UPLOAD_PRESET'] ?? "";

// Redirect if already logged in
cpt_auth_redirect_if_logged_in();

// OneSignal Credentials
$ONESIGNAL_APP_ID = $_ENV['ONESIGNAL_APP_ID'] ?? '';
$ONESIGNAL_API_KEY = $_ENV['ONESIGNAL_API_KEY'] ?? '';

// Initialize variables
$name = $email = $password = $confirm_password = $phone = $address = '';
$onesignal_player_id = '';
$cloudinary_image_url = null;
$errors = [];
$success = '';
$name_for_modal = 'Player';

// Check announcement status
$show_announcement = false;
if (!isset($_SESSION['announcement_seen'])) {
    $show_announcement = true;
}

// Optimize and compress uploaded profile photo strictly under 2MB without visible quality loss
function cpt_optimize_profile_image(string $sourcePath, string $ext, int $maxBytes = 2097151): bool
{
    if (!is_file($sourcePath)) {
        return false;
    }

    if (!extension_loaded('gd')) {
        $rawSize = @filesize($sourcePath);
        return ($rawSize !== false && $rawSize > 0 && $rawSize <= $maxBytes);
    }

    $img = null;
    if ($ext === 'jpg' || $ext === 'jpeg') {
        $img = @imagecreatefromjpeg($sourcePath);
        if ($img && function_exists('exif_read_data')) {
            $exif = @exif_read_data($sourcePath);
            $orientation = isset($exif['Orientation']) ? (int) $exif['Orientation'] : 1;
            if ($orientation === 3) {
                $img = imagerotate($img, 180, 0);
            } elseif ($orientation === 6) {
                $img = imagerotate($img, -90, 0);
            } elseif ($orientation === 8) {
                $img = imagerotate($img, 90, 0);
            }
        }
    } elseif ($ext === 'png') {
        $img = @imagecreatefrompng($sourcePath);
    }

    if (!$img) {
        $rawSize = @filesize($sourcePath);
        return ($rawSize !== false && $rawSize > 0 && $rawSize <= $maxBytes);
    }

    $origW = imagesx($img);
    $origH = imagesy($img);
    if ($origW <= 0 || $origH <= 0) {
        imagedestroy($img);
        return false;
    }

    $encodeAtSize = static function ($srcImg, int $srcW, int $srcH, int $maxDim, string $outPath, array $qualities) use ($maxBytes): bool {
        $scale = min(1.0, $maxDim / max($srcW, $srcH));
        $targetW = max(1, (int) round($srcW * $scale));
        $targetH = max(1, (int) round($srcH * $scale));

        $canvas = imagecreatetruecolor($targetW, $targetH);
        $white = imagecolorallocate($canvas, 255, 255, 255);
        imagefill($canvas, 0, 0, $white);
        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $srcImg, 0, 0, 0, 0, $targetW, $targetH, $srcW, $srcH);

        $ok = false;
        foreach ($qualities as $quality) {
            if (@imagejpeg($canvas, $outPath, $quality)) {
                clearstatcache(true, $outPath);
                $size = @filesize($outPath);
                if ($size !== false && $size > 0 && $size <= $maxBytes) {
                    $ok = true;
                    break;
                }
            }
        }

        imagedestroy($canvas);
        return $ok;
    };

    // Pass 1: preserve crisp avatar resolution up to 800px with high JPEG quality
    $compressed = $encodeAtSize($img, $origW, $origH, 800, $sourcePath, [92, 88, 84, 80, 75]);

    // Pass 2: safety fallback at 512px if source still exceeded 2MB
    if (!$compressed) {
        $compressed = $encodeAtSize($img, $origW, $origH, 512, $sourcePath, [88, 82, 76, 70]);
    }

    imagedestroy($img);
    clearstatcache(true, $sourcePath);
    $finalSize = @filesize($sourcePath);
    return $compressed && $finalSize !== false && $finalSize > 0 && $finalSize <= $maxBytes;
}

// Process registration form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = sanitize_input($_POST['name'] ?? '');
    $email = sanitize_input($_POST['email'] ?? '');
    $password = (string) ($_POST['password'] ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');
    $phone = sanitize_input($_POST['phone'] ?? '');
    $address = sanitize_input($_POST['address'] ?? '');
    $onesignal_player_id = sanitize_input($_POST['onesignal_player_id'] ?? '');
    if ($onesignal_player_id === '' && !empty($_SESSION['player_id'])) {
        $onesignal_player_id = sanitize_input($_SESSION['player_id']);
    }

    // Handle profile image upload (accepts up to 5MB, stores compressed <2MB)
    $profile_image = '';
    $maxUploadBytes = 5 * 1024 * 1024;
    $maxStoredBytes = (2 * 1024 * 1024) - 1;
    if (isset($_FILES['profile_image'])) {
        $fileErr = (int) $_FILES['profile_image']['error'];
        if ($fileErr === UPLOAD_ERR_OK) {
            $allowed = ['jpg', 'jpeg', 'png'];
            $filename = (string) $_FILES['profile_image']['name'];
            $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

            if ($_FILES['profile_image']['size'] > $maxUploadBytes) {
                $errors[] = "Profile image must be 5MB or smaller";
            }

            if (empty($errors) && in_array($ext, $allowed, true)) {
                $newname = uniqid() . '.jpg';
                $destination = '../uploads/users/' . $newname;
                if (move_uploaded_file($_FILES['profile_image']['tmp_name'], $destination)) {
                    if (!cpt_optimize_profile_image($destination, $ext, $maxStoredBytes)) {
                        @unlink($destination);
                        $errors[] = "Unable to compress profile image under 2MB. Please try another photo.";
                    } else {
                        $profile_image = $newname;

                        // Cloudinary Upload (receives already-compressed <2MB image)
                        $cloudinary_image_url = null;
                        if ($cloud_name && $upload_preset) {
                            $url = "https://api.cloudinary.com/v1_1/$cloud_name/image/upload";
                            $post_fields = [
                                'file' => new CURLFile($destination),
                                'upload_preset' => $upload_preset
                            ];

                            $ch = curl_init();
                            curl_setopt($ch, CURLOPT_URL, $url);
                            curl_setopt($ch, CURLOPT_POST, true);
                            curl_setopt($ch, CURLOPT_POSTFIELDS, $post_fields);
                            curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                            curl_setopt($ch, CURLOPT_TIMEOUT, 20);
                            curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

                            $response = curl_exec($ch);
                            error_log("Cloudinary Response: " . $response);

                            if (curl_errno($ch)) {
                                error_log("Cloudinary CURL Error: " . curl_error($ch));
                            }
                            curl_close($ch);

                            $result = json_decode((string) $response, true);
                            if (!empty($result['secure_url'])) {
                                $cloudinary_image_url = $result['secure_url'];
                                error_log("Cloudinary SUCCESS: " . $cloudinary_image_url);
                            } else {
                                error_log("Cloudinary FAILED RESPONSE: " . $response);
                            }
                        }
                    }
                } else {
                    $errors[] = "Failed to upload profile image";
                }
            } elseif (empty($errors)) {
                $errors[] = "Invalid image format. Only JPG, JPEG, and PNG are allowed";
            }
        } elseif ($fileErr === UPLOAD_ERR_NO_FILE) {
            $errors[] = "Player profile photo is required";
        } else {
            $errors[] = "Failed to upload profile image. Please ensure the file is 5MB or smaller.";
        }
    } else {
        $errors[] = "Player profile photo is required";
    }

    // Backend field validation
    if ($name === '') {
        $errors[] = "Name is required";
    }

    if ($email === '') {
        $errors[] = "Email is required";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Invalid email format";
    }

    if ($password === '') {
        $errors[] = "Password is required";
    } elseif (strlen($password) < 6) {
        $errors[] = "Password must be at least 6 characters";
    }

    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match";
    }

    if ($phone === '') {
        $errors[] = "Phone number is required";
    } elseif (!preg_match('/^[0-9]{10}$/', $phone)) {
        $errors[] = "Phone number must be exactly 10 digits";
    }

    if ($address === '') {
        $errors[] = "Address is required";
    }

    // Check if email already exists
    if (empty($errors)) {
        try {
            $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $stmt->execute([$email]);
            if ($stmt->rowCount() > 0) {
                $errors[] = "This player email is already registered";
            }
        } catch (PDOException $e) {
            error_log("Register email check DB error: " . $e->getMessage());
            $errors[] = "Unable to verify email availability. Please try again.";
        }
    }

    // Insert player record (public registration always assigns 'player' role)
    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);
        $role = 'player';

        try {
            $stmt = $pdo->prepare("INSERT INTO users (name, full_name, email, password, role, phone, address, profile_image, profile_image_url, onesignal_player_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            if ($stmt->execute([$name, $name, $email, $hashed_password, $role, $phone, $address, $profile_image, $cloudinary_image_url, $onesignal_player_id])) {
                $new_user_id = $pdo->lastInsertId();
                $name_for_modal = $name;
                $success = "Player registration successful! You can now login.";
                $_SESSION['announcement_seen'] = true;
                $show_announcement = false;

                // Link OneSignal Player ID to new user in user_devices
                if ($onesignal_player_id !== '') {
                    try {
                        $dev_stmt = $pdo->prepare("
                            INSERT INTO user_devices (user_id, onesignal_player_id)
                            VALUES (?, ?)
                            ON DUPLICATE KEY UPDATE user_id = ?, updated_at = NOW()
                        ");
                        $dev_stmt->execute([$new_user_id, $onesignal_player_id, $new_user_id]);
                        $_SESSION['player_id'] = $onesignal_player_id;

                        $base_url = cpt_auth_base_url();
                        $image_url = null;
                        if ($cloudinary_image_url) {
                            $image_url = str_replace("/upload/", "/upload/f_auto,q_auto/", $cloudinary_image_url);
                        } else {
                            error_log("Cloudinary image URL missing during registration; sending welcome notification without big_picture");
                        }

                        $payload = [
                            'type' => 'welcome',
                            'large_icon' => "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/v1776484189/logo_jhar6d.jpg",
                            'small_icon' => 'ic_stat_notify',
                            'android_sound' => 'notification_sound',
                            'target_url' => $base_url . "login/login.php"
                        ];
                        if ($image_url) {
                            $payload['big_picture'] = $image_url;
                            $payload['image'] = $image_url;
                        }

                        $osResponse = sendOneSignalNotification(
                            [$onesignal_player_id],
                            '🎉 Player Registration Successful!',
                            "Welcome $name! Your player account has been created successfully.",
                            $payload
                        );
                        @file_put_contents(
                            __DIR__ . '/../storage/live_commentary/register_push.log',
                            sprintf(
                                "[%s] uid=%s pid=%s cloud=%s os_resp=%s\n",
                                date('Y-m-d H:i:s'),
                                $new_user_id,
                                $onesignal_player_id,
                                $image_url ? 'ok' : 'missing',
                                is_string($osResponse) ? $osResponse : var_export($osResponse, true)
                            ),
                            FILE_APPEND
                        );
                    } catch (PDOException $e) {
                        error_log("OneSignal Register Link Error: " . $e->getMessage());
                    }
                }

                $name = $email = $password = $confirm_password = $phone = $address = '';
                $onesignal_player_id = '';
            } else {
                $errors[] = "Registration failed. Please try again.";
            }
        } catch (PDOException $e) {
            error_log("Register insert DB error: " . $e->getMessage());
            $errors[] = "Unable to complete registration right now. Please try again.";
        }
    }
}

if ($show_announcement && $success === '') {
    $_SESSION['announcement_seen'] = true;
}

cpt_render_auth_start([
    'title' => 'Player Registration',
    'description' => 'Join CPT League as a registered player and start your official cricket journey.',
    'kicker' => 'Player Onboarding',
    'headlineLine1' => 'YOUR CRICKET JOURNEY',
    'headlineLine2' => 'STARTS HERE.',
    'subtext' => 'Step onto the field. Showcase your talent. Be part of the league.',
    'switchPromptHtml' => 'Already part of CPT League? <a href="login.php">Sign in</a>',
    'formVariant' => 'register',
    'includeCropper' => true,
]);
?>

<div class="cpt-form-header">
    <h1 class="cpt-form-title">Join CPT League</h1>
    <p class="cpt-form-subtitle">Create your player account and begin your cricket journey.</p>
    <button type="button" id="openGuidelinesBtn" class="cpt-guidelines-trigger">
        <?= cpt_lucide_icon('shield-check') ?>
        <span>View Player Registration Guidelines</span>
    </button>
</div>

<?php if (!empty($errors)): ?>
    <div class="cpt-alert cpt-alert--error" role="alert">
        <?= cpt_lucide_icon('alert-circle') ?>
        <div>
            <strong>Please review the following:</strong>
            <ul>
                <?php foreach ($errors as $error): ?>
                    <li><?= htmlspecialchars($error, ENT_QUOTES, 'UTF-8') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
<?php endif; ?>

<form id="registerForm" method="POST" action="" enctype="multipart/form-data" novalidate data-cpt-validate>
    <input type="hidden" id="onesignal_player_id" name="onesignal_player_id" value="">

    <!-- Section A: Player Information -->
    <section class="cpt-form-section" aria-labelledby="sec-player-info">
        <h2 id="sec-player-info" class="cpt-section-heading">
            <span class="cpt-section-heading-dot" aria-hidden="true"></span>
            <span>Player Information</span>
        </h2>

        <div class="cpt-grid-2">
            <div class="cpt-field">
                <label for="name" class="cpt-label">
                    Full Name <span class="cpt-label-req" aria-hidden="true">*</span>
                </label>
                <div class="cpt-input-box">
                    <?= cpt_lucide_icon('user', 'cpt-input-icon') ?>
                    <input
                        type="text"
                        class="cpt-input"
                        id="name"
                        name="name"
                        value="<?= htmlspecialchars($name, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="Enter your full name"
                        autocomplete="name"
                        enterkeyhint="next"
                        required
                        data-error="name-error"
                        data-required-msg="Full name is required.">
                </div>
                <div id="name-error" class="cpt-field-error">
                    <?= cpt_lucide_icon('alert-circle') ?>
                    <span class="cpt-err-text"></span>
                </div>
            </div>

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
                        data-required-msg="Email address is required."
                        data-invalid-msg="Please enter a valid email address.">
                </div>
                <div id="email-error" class="cpt-field-error">
                    <?= cpt_lucide_icon('alert-circle') ?>
                    <span class="cpt-err-text"></span>
                </div>
            </div>

            <div class="cpt-field">
                <label for="phone" class="cpt-label">
                    Phone Number <span class="cpt-label-req" aria-hidden="true">*</span>
                </label>
                <div class="cpt-input-box">
                    <?= cpt_lucide_icon('phone', 'cpt-input-icon') ?>
                    <input
                        type="tel"
                        class="cpt-input"
                        id="phone"
                        name="phone"
                        value="<?= htmlspecialchars($phone, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="10-digit mobile number"
                        inputmode="numeric"
                        autocomplete="tel-national"
                        pattern="[0-9]{10}"
                        maxlength="10"
                        enterkeyhint="next"
                        required
                        data-error="phone-error"
                        data-required-msg="Phone number is required.">
                </div>
                <div id="phone-error" class="cpt-field-error">
                    <?= cpt_lucide_icon('alert-circle') ?>
                    <span class="cpt-err-text"></span>
                </div>
            </div>

            <div class="cpt-field">
                <label for="address" class="cpt-label">
                    Address / City <span class="cpt-label-req" aria-hidden="true">*</span>
                </label>
                <div class="cpt-input-box">
                    <?= cpt_lucide_icon('map-pin', 'cpt-input-icon') ?>
                    <input
                        type="text"
                        class="cpt-input"
                        id="address"
                        name="address"
                        value="<?= htmlspecialchars($address, ENT_QUOTES, 'UTF-8') ?>"
                        placeholder="City or street address"
                        autocomplete="street-address"
                        enterkeyhint="next"
                        required
                        data-error="address-error"
                        data-required-msg="Address or city is required.">
                </div>
                <div id="address-error" class="cpt-field-error">
                    <?= cpt_lucide_icon('alert-circle') ?>
                    <span class="cpt-err-text"></span>
                </div>
            </div>
        </div>
    </section>

    <!-- Section B: Account Security -->
    <section class="cpt-form-section" aria-labelledby="sec-account-security">
        <h2 id="sec-account-security" class="cpt-section-heading">
            <span class="cpt-section-heading-dot" aria-hidden="true"></span>
            <span>Account Security</span>
        </h2>

        <div class="cpt-grid-2">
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
                        placeholder="Min 6 characters"
                        autocomplete="new-password"
                        minlength="6"
                        enterkeyhint="next"
                        required
                        aria-describedby="pwMinRule"
                        data-error="password-error"
                        data-required-msg="Password is required.">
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

            <div class="cpt-field">
                <label for="confirm_password" class="cpt-label">
                    Confirm Password <span class="cpt-label-req" aria-hidden="true">*</span>
                </label>
                <div class="cpt-input-box">
                    <?= cpt_lucide_icon('lock', 'cpt-input-icon') ?>
                    <input
                        type="password"
                        class="cpt-input cpt-input--password"
                        id="confirm_password"
                        name="confirm_password"
                        placeholder="Re-enter password"
                        autocomplete="new-password"
                        minlength="6"
                        enterkeyhint="done"
                        required
                        data-error="confirm-password-error"
                        data-required-msg="Please confirm your password.">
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
    </section>

    <!-- Section C: Player Profile Photo -->
    <section class="cpt-form-section" aria-labelledby="sec-player-photo">
        <h2 id="sec-player-photo" class="cpt-section-heading">
            <span class="cpt-section-heading-dot" aria-hidden="true"></span>
            <span>Player Profile Photo</span>
        </h2>

        <input
            type="file"
            id="profile_image"
            name="profile_image"
            class="cpt-sr-only"
            accept=".jpg,.jpeg,.png,image/jpeg,image/png"
            required>

        <div id="uploadZone" class="cpt-upload-zone">
            <div class="cpt-upload-left">
                <div class="cpt-avatar-preview-wrap">
                    <?= cpt_lucide_icon('camera', 'cpt-avatar-placeholder-icon') ?>
                    <img id="imagePreview" src="" alt="Selected player profile preview" class="cpt-avatar-preview-img">
                </div>
                <div class="cpt-upload-meta">
                    <p id="uploadZoneTitle" class="cpt-upload-title">Upload Player Photo</p>
                    <p id="uploadZoneSub" class="cpt-upload-sub">Drag &amp; drop here or browse &bull; JPG, PNG up to 5MB (saved &lt;2MB)</p>
                </div>
            </div>

            <div class="cpt-upload-actions">
                <button type="button" id="browsePhotoBtn" class="cpt-btn-browse">
                    Browse Files
                </button>
                <button type="button" id="removePhotoBtn" class="cpt-btn-remove-photo" aria-label="Remove selected photo" title="Remove photo">
                    <?= cpt_lucide_icon('trash-2') ?>
                </button>
            </div>
        </div>

        <div id="uploadProgressWrap" class="cpt-upload-progress" aria-live="polite">
            <span>Processing photo...</span>
            <div class="cpt-upload-progress-bar">
                <div id="uploadProgressFill" class="cpt-upload-progress-fill"></div>
            </div>
        </div>

        <div id="photo-error" class="cpt-field-error">
            <?= cpt_lucide_icon('alert-circle') ?>
            <span class="cpt-err-text"></span>
        </div>
    </section>

    <button type="submit" id="btnRegister" class="cpt-btn-primary" data-loading-label="Creating Player Account...">
        <progress class="cpt-btn-spinner" aria-label="Creating player account"></progress>
        <span class="cpt-btn-text">Create Player Account</span>
        <?= cpt_lucide_icon('arrow-right', 'cpt-btn-arrow') ?>
    </button>

    <p class="cpt-form-footer-note">
        Already part of CPT League?
        <a href="login.php">Sign in</a>
    </p>
</form>

<?php
cpt_render_auth_shell_end();
?>

<!-- Photo Crop Modal -->
<div class="modal fade" id="cropModal" tabindex="-1" aria-labelledby="cropModalLabel" aria-hidden="true" data-bs-backdrop="static">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-0 py-3 px-4" style="background: #0B1628; color: #FFFFFF; border-bottom: 3px solid #D4A843 !important;">
                <h5 class="modal-title fw-bold mb-0" id="cropModalLabel">Adjust Your Player Photo</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-3 bg-light">
                <div class="bg-dark rounded-3 overflow-hidden" style="max-height: 380px;">
                    <img id="imageToCrop" src="" style="max-width: 100%; display: block;" alt="Crop preview">
                </div>
            </div>
            <div class="modal-footer border-0 px-4 py-3 bg-white">
                <button type="button" class="btn btn-light rounded-2 px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn text-white rounded-2 px-4 fw-bold" style="background: #087F5B;" id="cropBtn">
                    Crop &amp; Save
                </button>
            </div>
        </div>
    </div>
</div>

<?php if ($success !== ''): ?>
    <!-- Full-Viewport Registration Success Dialog -->
    <dialog class="cpt-dialog cpt-dialog--sm" id="successModal" aria-labelledby="successModalTitle" data-auto-open="true">
        <div class="cpt-success-badge">
            <?= cpt_lucide_icon('check-circle-2') ?>
        </div>
        <h2 id="successModalTitle" class="cpt-form-title" style="font-size: 1.5rem; margin-bottom: 8px;">
            Welcome, <?= htmlspecialchars($name_for_modal, ENT_QUOTES, 'UTF-8') ?>!
        </h2>
        <p class="cpt-form-subtitle" style="margin-bottom: 24px;">
            Your CPT League player account has been created successfully. You are ready to sign in.
        </p>
        <a href="login.php" class="cpt-btn-primary">
            <span>Sign In to Your Account</span>
            <?= cpt_lucide_icon('arrow-right', 'cpt-btn-arrow') ?>
        </a>
    </dialog>
<?php endif; ?>

<!-- Full-Viewport Bilingual Player Registration Guidelines Dialog -->
<dialog
    id="announcementOverlay"
    class="cpt-dialog"
    closedby="any"
    aria-labelledby="announcementModalTitle"
    data-auto-show="<?= $show_announcement ? 'true' : 'false' ?>">
    <div class="cpt-dialog-head">
        <div class="cpt-dialog-head-left">
            <div class="cpt-dialog-emblem" aria-hidden="true">
                <?= cpt_lucide_icon('megaphone') ?>
            </div>
            <div>
                <span class="cpt-dialog-kicker">Official Player Notice</span>
                <h2 id="announcementModalTitle" class="cpt-dialog-title">Player Registration Guidelines</h2>
                <p id="announcementModalSub" class="cpt-dialog-sub">Please review these league requirements before creating your player account.</p>
            </div>
        </div>
        <button type="button" class="cpt-modal-close" id="btnCloseOverlay" aria-label="Close announcement">
            <?= cpt_lucide_icon('x') ?>
        </button>
    </div>

    <div class="cpt-lang-bar">
        <span class="cpt-lang-hint">Select Language / மொழி தேர்வு</span>
        <div class="cpt-lang-segmented" role="group" aria-label="Guideline language">
            <button type="button" class="cpt-lang-btn is-active" data-lang="english" aria-pressed="true">English</button>
            <button type="button" class="cpt-lang-btn" data-lang="tamil" aria-pressed="false">தமிழ் (Tamil)</button>
        </div>
    </div>

    <div class="cpt-dialog-body">
        <!-- English Guidelines -->
        <div id="content-english" class="cpt-guideline-block">
            <div class="cpt-notice-grid">
                <article class="cpt-notice-card">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('user-check') ?></span>
                        <h3 class="cpt-notice-card-title">Genuine Personal Details</h3>
                    </div>
                    <p class="cpt-notice-card-text">Provide your original full name, active email address, and valid 10-digit mobile number for official league records.</p>
                </article>

                <article class="cpt-notice-card">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('camera') ?></span>
                        <h3 class="cpt-notice-card-title">Verified Player Photo</h3>
                    </div>
                    <p class="cpt-notice-card-text">Upload a clear, recent photograph of yourself. This image is used for team rosters and match verification.</p>
                </article>

                <article class="cpt-notice-card">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('key-round') ?></span>
                        <h3 class="cpt-notice-card-title">OTP Account Recovery</h3>
                    </div>
                    <p class="cpt-notice-card-text">Your registered email enables secure 6-digit OTP verification if you ever reset your password via <strong>Forgot Password</strong>.</p>
                </article>

                <article class="cpt-notice-card cpt-notice-card--warn">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('alert-circle') ?></span>
                        <h3 class="cpt-notice-card-title">League Integrity Policy</h3>
                    </div>
                    <p class="cpt-notice-card-text">False, duplicate, or misleading information is prohibited. League Administration may remove non-compliant accounts without prior notice.</p>
                </article>
            </div>
        </div>

        <!-- Tamil Guidelines -->
        <div id="content-tamil" class="cpt-guideline-block" lang="ta" hidden>
            <div class="cpt-notice-grid">
                <article class="cpt-notice-card">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('user-check') ?></span>
                        <h3 class="cpt-notice-card-title">உண்மையான தனிப்பட்ட விவரங்கள்</h3>
                    </div>
                    <p class="cpt-notice-card-text">பதிவு செய்யும் போது உங்கள் உண்மையான முழுப் பெயர், சரியான மின்னஞ்சல் முகவரி மற்றும் 10 இலக்க கைபேசி எண்ணைச் சரியாக வழங்க வேண்டும்.</p>
                </article>

                <article class="cpt-notice-card">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('camera') ?></span>
                        <h3 class="cpt-notice-card-title">சமீபத்திய சுயவிவரப் புகைப்படம்</h3>
                    </div>
                    <p class="cpt-notice-card-text">வீரர் அடையாளச் சரிபார்ப்பிற்காக உங்கள் தெளிவான, சமீபத்திய சொந்தப் புகைப்படத்தை மட்டுமே பதிவேற்ற வேண்டும்.</p>
                </article>

                <article class="cpt-notice-card">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('key-round') ?></span>
                        <h3 class="cpt-notice-card-title">OTP கணக்கு மீட்பு பாதுகாப்பு</h3>
                    </div>
                    <p class="cpt-notice-card-text">கடவுச்சொல்லை மறந்தால் <strong>Forgot Password</strong> வழியாக உங்கள் மின்னஞ்சலுக்கு அனுப்பப்படும் 6 இலக்க <strong>OTP</strong> மூலம் கணக்கை மீட்கலாம்.</p>
                </article>

                <article class="cpt-notice-card cpt-notice-card--warn">
                    <div class="cpt-notice-card-head">
                        <span class="cpt-notice-icon" aria-hidden="true"><?= cpt_lucide_icon('alert-circle') ?></span>
                        <h3 class="cpt-notice-card-title">லீக் விதிமுறைகள் &amp; ஒழுங்குமுறை</h3>
                    </div>
                    <p class="cpt-notice-card-text">தவறான அல்லது போலியான தகவல்கள் கண்டறியப்பட்டால், நிர்வாகம் முன் அறிவிப்பின்றி வீரர் கணக்கை நீக்க முழு அதிகாரம் கொண்டது.</p>
                </article>
            </div>
        </div>
    </div>

    <div class="cpt-dialog-foot">
        <p class="cpt-dialog-foot-note">By proceeding, you confirm that all submitted details are genuine.</p>
        <button type="button" id="btnUnderstand" class="cpt-btn-primary" autofocus>
            <?= cpt_lucide_icon('check-circle-2') ?>
            <span id="btnUnderstandLabel">I Understand &amp; Continue</span>
        </button>
    </div>
</dialog>

<?php
cpt_render_auth_end(true);
?>
