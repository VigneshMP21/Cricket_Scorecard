<?php
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/env_loader.php';
require_once __DIR__ . '/../includes/profile_components.php';

loadProjectEnv(__DIR__ . '/..');
require_login();

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$cloudName = getProfileCloudName();
$user_id = (int) $_SESSION['user_id'];
$user = null;
$errors = [];
$success = '';

try {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$user_id]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$user) {
        header("Location: ../login/login.php");
        exit();
    }
} catch (PDOException $e) {
    $errors[] = "Database error occurred while loading administrator profile.";
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $user) {
    $previousUser = $user;
    $uploadResult = null;

    try {
        $update_data = [];

        if (isset($_POST['full_name'])) {
            $fullName = trim((string) $_POST['full_name']);
            if ($fullName === '') {
                $errors[] = "Full name is required.";
            } else {
                $update_data['name'] = $fullName;
                $update_data['full_name'] = $fullName;
            }
        }

        if (isset($_POST['email'])) {
            $email = trim($_POST['email']);
            if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Please enter a valid email address.";
            } else {
                $update_data['email'] = $email;
            }
        }

        if (isset($_POST['phone'])) {
            $phone = trim($_POST['phone']);
            if ($phone === '') {
                $errors[] = "Phone number is required.";
            } else {
                $update_data['phone'] = $phone;
            }
        }

        if (isset($_POST['dob'])) {
            $dob = trim($_POST['dob']);
            if ($dob === '') {
                $errors[] = "Date of birth is required.";
            } else {
                $update_data['dob'] = $dob;
            }
        }

        if (isset($_POST['city'])) {
            $city = trim($_POST['city']);
            if ($city === '') {
                $errors[] = "City is required.";
            } else {
                $update_data['city'] = $city;
            }
        }

        if (isset($_POST['address'])) {
            $address = trim($_POST['address']);
            if ($address === '') {
                $errors[] = "Address is required.";
            } else {
                $update_data['address'] = $address;
            }
        }

        if (isset($_POST['bio'])) {
            $update_data['bio'] = trim($_POST['bio']);
        }

        if (empty($errors) && isset($_FILES['profile_image']) && $_FILES['profile_image']['error'] === 0) {
            $uploadResult = handleProfileImageUpload($_FILES['profile_image'], 'admin_');
            if (!$uploadResult['ok']) {
                $errors[] = $uploadResult['error'];
            } else {
                $update_data['profile_image'] = $uploadResult['profile_image'];
                $update_data['profile_image_url'] = $uploadResult['profile_image_url'];
            }
        }

        if (empty($errors) && !empty($update_data)) {
            $set_parts = [];
            $params = [];

            foreach ($update_data as $column => $value) {
                $set_parts[] = "$column = ?";
                $params[] = $value;
            }

            $params[] = $user_id;
            $stmt = $pdo->prepare("UPDATE users SET " . implode(', ', $set_parts) . " WHERE id = ?");
            $stmt->execute($params);

            if (isset($update_data['name'])) {
                $_SESSION['name'] = $update_data['name'];
            }

            if ($uploadResult && !empty($uploadResult['ok'])) {
                $_SESSION['profile_image'] = $uploadResult['profile_image'];
                $_SESSION['profile_image_url'] = $uploadResult['profile_image_url'] ?? '';
                deletePreviousProfileImages(
                    $previousUser,
                    $uploadResult['profile_image'],
                    $uploadResult['cloudinary_public_id'],
                    $uploadResult['profile_image_url']
                );
            }

            $success = "Administrator profile updated successfully.";

            $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
            $stmt->execute([$user_id]);
            $user = $stmt->fetch(PDO::FETCH_ASSOC);
        } elseif (!empty($errors)) {
            cleanupFailedProfileUpload($uploadResult);
        }
    } catch (PDOException $e) {
        cleanupFailedProfileUpload($uploadResult);
        error_log("Admin Profile Update Error: " . $e->getMessage());
        $errors[] = "Database error occurred while updating profile.";
    }
}

$age = null;
if (!empty($user['dob'])) {
    try {
        $birthDate = new DateTime($user['dob']);
        $today = new DateTime();
        $age = $today->diff($birthDate)->y;
    } catch (Exception $e) {
        $age = null;
    }
}

$displayName = trim((string) ($user['full_name'] ?? '')) !== ''
    ? $user['full_name']
    : ($user['name'] ?? 'Administrator');
$avatarUrl = resolveCpAvatarUrl(
    $user['profile_image'] ?? null,
    $user['profile_image_url'] ?? null,
    '../assets/images/default-admin.png',
    $cloudName
);

$accountStatus = !empty($user['status']) ? ucfirst((string) $user['status']) : 'Active';
$accessLevel = (($user['role'] ?? '') === 'admin') ? 'Full League Administration' : ucfirst((string) ($user['role'] ?? 'Admin'));
$memberSince = !empty($user['created_at']) ? date('d M Y', strtotime($user['created_at'])) : 'Not available';
$lastLogin = !empty($user['last_login']) ? date('d M Y, h:i A', strtotime($user['last_login'])) : 'Not available';
$startInEditMode = !empty($errors);

$page_title = "Administrator Profile";
require_once '../includes/header.php';
echo renderProfileDesignSystemHead();
echo renderProfileDesignSystemCss();
?>

<div class="cp-shell">
    <div class="cp-container">
        <!-- Top Management Ribbon -->
        <div class="cp-topbar">
            <div class="cp-topbar-brand">
                <span class="cp-topbar-kicker">Cricket Management</span>
                <span class="cp-topbar-divider"></span>
                <span class="cp-topbar-crumb">Administrator Profile</span>
            </div>
            <div class="cp-topbar-nav">
                <a href="admin_dashboard.php" class="cp-top-link">
                    <i class="fas fa-arrow-left"></i> Dashboard
                </a>
                <a href="../NavBarList/notification_manager.php" class="cp-top-link">
                    <i class="fas fa-bell"></i> Notifications
                </a>
            </div>
        </div>

        <?php if ($success): ?>
            <div class="alert alert-success border-0 shadow-sm rounded-3 mb-3 cp-auto-alert" role="alert">
                <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success) ?>
            </div>
        <?php endif; ?>

        <?php if (!empty($errors)): ?>
            <div class="alert alert-danger border-0 shadow-sm rounded-3 mb-3" role="alert">
                <strong class="d-block mb-1"><i class="fas fa-exclamation-triangle me-2"></i>Please review the form:</strong>
                <ul class="mb-0 ps-3">
                    <?php foreach ($errors as $error): ?>
                        <li><?= htmlspecialchars($error) ?></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>

        <!-- Compact Sports Administration Hero Header -->
        <section class="cp-hero cp-hero--admin" aria-label="Administrator Header">
            <div class="cp-hero-bg" aria-hidden="true">
                <svg class="cp-hero-pitch-svg" viewBox="0 0 360 220" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="250" cy="180" r="145" stroke="#FFFFFF" stroke-width="1.5" stroke-dasharray="6 6" />
                    <circle cx="250" cy="180" r="95" stroke="#D4A843" stroke-width="1.5" />
                    <rect x="218" y="88" width="64" height="120" rx="4" stroke="#FFFFFF" stroke-width="1.5" />
                    <line x1="204" y1="124" x2="296" y2="124" stroke="#D4A843" stroke-width="1.5" />
                </svg>
            </div>

            <div class="cp-hero-inner">
                <div class="cp-hero-left">
                    <div class="cp-avatar-frame">
                        <img id="heroAvatarImg"
                            src="<?= htmlspecialchars($avatarUrl) ?>"
                            onerror="this.src='../assets/images/default-admin.png'"
                            alt="<?= htmlspecialchars($displayName) ?>"
                            class="cp-avatar-img">
                        <button type="button" class="cp-avatar-edit-dot" id="heroPhotoTriggerBtn" title="Upload profile photo" aria-label="Upload profile photo">
                            <i class="fas fa-camera"></i>
                        </button>
                    </div>

                    <div class="cp-hero-identity">
                        <h1 class="cp-hero-name"><?= htmlspecialchars($displayName) ?></h1>
                        <p class="cp-hero-sub">
                            <span><?= htmlspecialchars($user['email'] ?? 'Not available') ?></span>
                            <span>&bull; Cricket Operations</span>
                        </p>
                        <div class="cp-badge-row">
                            <span class="cp-status-pill cp-pill-green">
                                <i class="fas fa-check-circle"></i> <?= htmlspecialchars($accountStatus) ?>
                            </span>
                            <span class="cp-status-pill cp-pill-gold">
                                <i class="fas fa-shield-alt"></i> Administrator
                            </span>
                            <span class="cp-status-pill cp-pill-outline">
                                ID #<?= $user_id ?>
                            </span>
                        </div>
                    </div>
                </div>

                <div class="cp-hero-actions">
                    <button type="button" class="cp-btn-edit-primary" id="toggleEditModeBtn">
                        <i class="fas fa-pen"></i> <span id="toggleEditLabel"><?= $startInEditMode ? 'View Profile' : 'Edit Profile' ?></span>
                    </button>
                </div>
            </div>
        </section>

        <!-- Staged Photo Notification -->
        <div class="cp-photo-staged <?= $startInEditMode ? '' : '' ?>" id="photoStagedNotice">
            <span><i class="fas fa-image me-2"></i>New cropped profile photo attached. Save your changes to update.</span>
            <button type="button" class="cp-btn-save py-1 px-3" id="quickSavePhotoBtn">
                <i class="fas fa-save"></i> Save Photo
            </button>
        </div>

        <!-- VIEW MODE: Responsive 35:65 Admin Information Layout -->
        <div id="adminViewSection" class="<?= $startInEditMode ? 'cp-mode-hidden' : '' ?>">
            <div class="cp-grid-admin">
                <!-- Left Column (35%): Account Information + Account Security -->
                <div>
                    <section class="cp-card" aria-labelledby="accountInfoHeading">
                        <div class="cp-card-head">
                            <h2 class="cp-card-title" id="accountInfoHeading">
                                <i class="fas fa-id-badge"></i> Account Information
                            </h2>
                        </div>
                        <div class="cp-card-body">
                            <div class="cp-kv-stack">
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Account Role</span>
                                    <span class="cp-field-value">Administrator</span>
                                </div>
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Access Level</span>
                                    <span class="cp-field-value text-end"><?= htmlspecialchars($accessLevel) ?></span>
                                </div>
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Member Since</span>
                                    <span class="cp-field-value"><?= htmlspecialchars($memberSince) ?></span>
                                </div>
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Last Synchronization</span>
                                    <span class="cp-field-value"><?= htmlspecialchars($lastLogin) ?></span>
                                </div>
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Account Status</span>
                                    <span class="cp-status-pill cp-pill-green"><?= htmlspecialchars($accountStatus) ?></span>
                                </div>
                            </div>
                        </div>
                    </section>

                    <section class="cp-card" aria-labelledby="accountSecurityHeading">
                        <div class="cp-card-head">
                            <h2 class="cp-card-title" id="accountSecurityHeading">
                                <i class="fas fa-lock"></i> Account Security
                            </h2>
                        </div>
                        <div class="cp-card-body">
                            <div class="cp-kv-stack mb-3">
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Last Login</span>
                                    <span class="cp-field-value"><?= htmlspecialchars($lastLogin) ?></span>
                                </div>
                                <div class="cp-kv-row">
                                    <span class="cp-field-label mb-0">Verification</span>
                                    <span class="cp-field-value text-success">Verified Admin Session</span>
                                </div>
                            </div>

                            <a href="change_password.php" class="cp-security-action">
                                <span><i class="fas fa-key me-2 text-success"></i>Password Management</span>
                                <span class="text-secondary" style="font-size: 0.78rem;">Change &rarr;</span>
                            </a>
                        </div>
                    </section>
                </div>

                <!-- Right Column (65%): Personal Details -->
                <div>
                    <section class="cp-card" aria-labelledby="personalDetailsHeading">
                        <div class="cp-card-head">
                            <h2 class="cp-card-title" id="personalDetailsHeading">
                                <i class="fas fa-user-tie"></i> Personal Details
                            </h2>
                            <button type="button" class="btn btn-sm btn-outline-secondary rounded-2 fw-semibold" id="inlineEditShortcutBtn">
                                <i class="fas fa-pen me-1"></i>Edit
                            </button>
                        </div>
                        <div class="cp-card-body">
                            <div class="cp-info-grid-2">
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Full Name</span>
                                    <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['full_name'] ?: ($user['name'] ?? ''), 'Not provided')) ?></div>
                                </div>
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Email Address</span>
                                    <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['email'] ?? '', 'Not available')) ?></div>
                                </div>
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Phone Number</span>
                                    <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['phone'] ?? '', 'Not provided')) ?></div>
                                </div>
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Date of Birth</span>
                                    <div class="cp-field-value">
                                        <?php if (!empty($user['dob'])): ?>
                                            <?= htmlspecialchars(date('d M Y', strtotime($user['dob']))) ?>
                                            <?= $age !== null ? " (" . (int) $age . " yrs)" : "" ?>
                                        <?php else: ?>
                                            Not provided
                                        <?php endif; ?>
                                    </div>
                                </div>
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Location (City)</span>
                                    <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['city'] ?? '', 'Not provided')) ?></div>
                                </div>
                                <div class="cp-field-box">
                                    <span class="cp-field-label">Street Address</span>
                                    <div class="cp-field-value"><?= htmlspecialchars(cpFormatValue($user['address'] ?? '', 'Not provided')) ?></div>
                                </div>
                                <div class="cp-field-box cp-field-box--full">
                                    <span class="cp-field-label">Professional Biography</span>
                                    <div class="cp-field-value" style="font-weight: 500;">
                                        <?php if (trim((string) ($user['bio'] ?? '')) !== ''): ?>
                                            <?= nl2br(htmlspecialchars($user['bio'])) ?>
                                        <?php else: ?>
                                            <span class="text-secondary">Not provided</span>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </section>
                </div>
            </div>
        </div>

        <!-- EDIT MODE: Structured Admin Profile Form -->
        <section id="adminEditSection" class="cp-card <?= $startInEditMode ? '' : 'cp-mode-hidden' ?>" aria-labelledby="editAdminFormHeading">
            <div class="cp-card-head">
                <h2 class="cp-card-title" id="editAdminFormHeading">
                    <i class="fas fa-sliders-h"></i> Edit Administrator Profile
                </h2>
                <button type="button" class="cp-btn-cancel py-1 px-3" id="cancelTopBtn">Cancel</button>
            </div>
            <div class="cp-card-body">
                <form method="POST" enctype="multipart/form-data" id="profileForm" novalidate>
                    <input type="file" class="d-none" id="profile_image" name="profile_image" accept="image/*">

                    <!-- Group 1: Profile Image Upload -->
                    <div class="mb-4">
                        <h3 class="cp-edit-section-head">1. Profile Photograph</h3>
                        <div class="d-flex align-items-center justify-content-between gap-3 p-3 rounded-3 border bg-light flex-wrap">
                            <div class="d-flex align-items-center gap-3">
                                <img id="currentImage"
                                    src="<?= htmlspecialchars($avatarUrl) ?>"
                                    onerror="this.src='../assets/images/default-admin.png'"
                                    alt="Preview"
                                    class="rounded-circle border border-2"
                                    style="width: 64px; height: 64px; object-fit: cover; object-position: top; cursor: pointer;">
                                <div>
                                    <div class="fw-bold text-dark small">Administrator Avatar</div>
                                    <div class="text-secondary" style="font-size: 0.78rem;">Square crop (JPG, PNG, GIF, or WEBP)</div>
                                </div>
                            </div>
                            <button type="button" class="cp-btn-cancel py-2 px-3" id="formPhotoTriggerBtn">
                                <i class="fas fa-upload me-1"></i> Upload Photo
                            </button>
                        </div>
                    </div>

                    <!-- Group 2: Personal Identity -->
                    <div class="mb-4">
                        <h3 class="cp-edit-section-head">2. Personal &amp; Contact Information</h3>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="full_name" class="cp-form-label">Full Name</label>
                                <input type="text" class="cp-form-control" id="full_name" name="full_name"
                                    value="<?= htmlspecialchars($displayName === 'Administrator' ? ($user['name'] ?? '') : $displayName) ?>" placeholder="Enter full name">
                            </div>
                            <div class="col-md-6">
                                <label for="email" class="cp-form-label">Email Address *</label>
                                <input type="email" class="cp-form-control" id="email" name="email"
                                    value="<?= htmlspecialchars($user['email'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="phone" class="cp-form-label">Phone Number *</label>
                                <input type="tel" class="cp-form-control" id="phone" name="phone"
                                    value="<?= htmlspecialchars($user['phone'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="dob" class="cp-form-label">Date of Birth *</label>
                                <input type="date" class="cp-form-control" id="dob" name="dob"
                                    value="<?= htmlspecialchars($user['dob'] ?? '') ?>" required>
                            </div>
                        </div>
                    </div>

                    <!-- Group 3: Location & Biography -->
                    <div class="mb-4">
                        <h3 class="cp-edit-section-head">3. Location &amp; Biography</h3>
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label for="city" class="cp-form-label">City *</label>
                                <input type="text" class="cp-form-control" id="city" name="city"
                                    value="<?= htmlspecialchars($user['city'] ?? '') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label for="address" class="cp-form-label">Address *</label>
                                <input type="text" class="cp-form-control" id="address" name="address"
                                    value="<?= htmlspecialchars($user['address'] ?? '') ?>" required>
                            </div>
                            <div class="col-12">
                                <label for="bio" class="cp-form-label">Professional Biography</label>
                                <textarea class="cp-form-control" id="bio" name="bio" rows="3"
                                    placeholder="Outline administrative responsibilities and experience..."><?= htmlspecialchars($user['bio'] ?? '') ?></textarea>
                            </div>
                        </div>
                    </div>

                    <div class="d-flex align-items-center justify-content-end gap-2 pt-3 border-top flex-wrap">
                        <button type="button" class="cp-btn-cancel" id="cancelEditBtn">Cancel</button>
                        <button type="submit" class="cp-btn-save" id="saveProfileBtn">
                            <i class="fas fa-save"></i> Save Changes
                        </button>
                    </div>
                </form>
            </div>
        </section>
    </div>
</div>

<?= renderCpCropModalHtml('Crop Administrator Photo') ?>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        setTimeout(function () {
            document.querySelectorAll('.cp-auto-alert').forEach(function (el) {
                el.style.transition = 'opacity 0.4s ease';
                el.style.opacity = '0';
                setTimeout(function () { el.remove(); }, 400);
            });
        }, 5000);

        const viewSection = document.getElementById('adminViewSection');
        const editSection = document.getElementById('adminEditSection');
        const toggleBtn = document.getElementById('toggleEditModeBtn');
        const toggleLabel = document.getElementById('toggleEditLabel');
        let isEditMode = <?= $startInEditMode ? 'true' : 'false' ?>;

        function setEditMode(enableEdit) {
            isEditMode = !!enableEdit;
            if (viewSection) viewSection.classList.toggle('cp-mode-hidden', isEditMode);
            if (editSection) editSection.classList.toggle('cp-mode-hidden', !isEditMode);
            if (toggleLabel) toggleLabel.textContent = isEditMode ? 'View Profile' : 'Edit Profile';
            if (isEditMode && editSection) {
                editSection.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
            }
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', function () {
                setEditMode(!isEditMode);
            });
        }
        const inlineShortcut = document.getElementById('inlineEditShortcutBtn');
        if (inlineShortcut) inlineShortcut.addEventListener('click', function () { setEditMode(true); });
        const cancelEditBtn = document.getElementById('cancelEditBtn');
        if (cancelEditBtn) cancelEditBtn.addEventListener('click', function () { setEditMode(false); });
        const cancelTopBtn = document.getElementById('cancelTopBtn');
        if (cancelTopBtn) cancelTopBtn.addEventListener('click', function () { setEditMode(false); });

        // Image Cropper integration
        const imageInput = document.getElementById('profile_image');
        const currentImage = document.getElementById('currentImage');
        const heroAvatarImg = document.getElementById('heroAvatarImg');
        const imageToCrop = document.getElementById('imageToCrop');
        const cropBtn = document.getElementById('cropBtn');
        const cropModalEl = document.getElementById('cropModal');
        const photoStagedNotice = document.getElementById('photoStagedNotice');
        const quickSavePhotoBtn = document.getElementById('quickSavePhotoBtn');
        let cropper = null;
        let cropModal = null;

        if (cropModalEl && window.bootstrap && window.bootstrap.Modal) {
            cropModal = new bootstrap.Modal(cropModalEl);
        }

        function openPhotoPicker() {
            if (imageInput) imageInput.click();
        }

        ['heroPhotoTriggerBtn', 'formPhotoTriggerBtn', 'currentImage'].forEach(function (id) {
            const el = document.getElementById(id);
            if (el) el.addEventListener('click', openPhotoPicker);
        });

        if (imageInput) {
            imageInput.addEventListener('change', function (e) {
                const files = e.target.files;
                if (files && files.length > 0) {
                    const file = files[0];
                    if (file.cropped) return;

                    const reader = new FileReader();
                    reader.onload = function (event) {
                        if (imageToCrop && cropModal) {
                            imageToCrop.src = event.target.result;
                            cropModal.show();
                            if (cropper) {
                                cropper.destroy();
                                cropper = null;
                            }
                        }
                    };
                    reader.readAsDataURL(file);
                    imageInput.value = '';
                }
            });
        }

        if (cropModalEl) {
            cropModalEl.addEventListener('shown.bs.modal', function () {
                if (imageToCrop && window.Cropper) {
                    cropper = new Cropper(imageToCrop, {
                        aspectRatio: 1,
                        viewMode: 1,
                        autoCropArea: 1
                    });
                }
            });

            cropModalEl.addEventListener('hidden.bs.modal', function () {
                if (cropper) {
                    cropper.destroy();
                    cropper = null;
                }
            });
        }

        if (cropBtn) {
            cropBtn.addEventListener('click', function () {
                if (!cropper) return;
                const canvas = cropper.getCroppedCanvas({ width: 500, height: 500 });
                canvas.toBlob(function (blob) {
                    const croppedFile = new File([blob], 'profile_cropped.png', { type: 'image/png' });
                    croppedFile.cropped = true;

                    const dataTransfer = new DataTransfer();
                    dataTransfer.items.add(croppedFile);
                    if (imageInput) imageInput.files = dataTransfer.files;

                    const previewUrl = URL.createObjectURL(blob);
                    if (currentImage) currentImage.src = previewUrl;
                    if (heroAvatarImg) heroAvatarImg.src = previewUrl;
                    if (photoStagedNotice) photoStagedNotice.classList.add('is-visible');

                    if (cropModal) cropModal.hide();
                }, 'image/png');
            });
        }

        const profileForm = document.getElementById('profileForm');
        let isSubmitting = false;

        if (quickSavePhotoBtn && profileForm) {
            quickSavePhotoBtn.addEventListener('click', function () {
                if (typeof profileForm.requestSubmit === 'function') {
                    profileForm.requestSubmit();
                } else {
                    profileForm.submit();
                }
            });
        }

        if (profileForm) {
            profileForm.addEventListener('submit', function (e) {
                if (isSubmitting) {
                    e.preventDefault();
                    return;
                }

                const requiredIds = ['email', 'phone', 'dob', 'city', 'address'];
                let valid = true;
                requiredIds.forEach(function (id) {
                    const el = document.getElementById(id);
                    if (!el) return;
                    const empty = !el.value.trim();
                    const invalidType = el.type === 'email' && !el.checkValidity();
                    if (empty || invalidType) {
                        el.classList.add('is-invalid');
                        valid = false;
                    } else {
                        el.classList.remove('is-invalid');
                    }
                });

                if (!valid) {
                    e.preventDefault();
                    setEditMode(true);
                    return;
                }

                isSubmitting = true;
                const saveBtn = document.getElementById('saveProfileBtn');
                if (saveBtn) {
                    saveBtn.disabled = true;
                    saveBtn.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span>Saving Changes...';
                }
            });
        }
    });
</script>

<?php require_once '../includes/footer.php'; ?>
