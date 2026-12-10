<?php
// includes/profile_components.php
// Shared design system tokens, avatar/logo resolvers, Cloudinary/InfinityFree image replacement, and reusable UI helpers for Admin & Player profiles.

if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
}

function getProfileEnv(string $key, string $default = ''): string
{
    $value = $_ENV[$key] ?? $_SERVER[$key] ?? getenv($key);
    if ($value === false || $value === null || $value === '') {
        return $default;
    }

    return trim((string) $value);
}

function getProfileCloudName(): string
{
    $cfg = getProfileCloudinaryConfig();
    return $cfg['cloud_name'] !== '' ? $cfg['cloud_name'] : 'dffnuolqw';
}

function getProfileCloudinaryConfig(): array
{
    $cloudName = getProfileEnv('CLOUDINARY_CLOUD_NAME');
    $apiKey = getProfileEnv('CLOUDINARY_API_KEY');
    $apiSecret = getProfileEnv('CLOUDINARY_API_SECRET');
    $uploadPreset = getProfileEnv('CLOUDINARY_UPLOAD_PRESET');

    $cloudinaryUrl = getProfileEnv('CLOUDINARY_URL');
    if (($cloudName === '' || $apiKey === '' || $apiSecret === '') && $cloudinaryUrl !== '') {
        $parsed = @parse_url($cloudinaryUrl);
        if (is_array($parsed)) {
            if ($cloudName === '' && !empty($parsed['host'])) {
                $cloudName = (string) $parsed['host'];
            }
            if ($apiKey === '' && isset($parsed['user'])) {
                $apiKey = rawurldecode((string) $parsed['user']);
            }
            if ($apiSecret === '' && isset($parsed['pass'])) {
                $apiSecret = rawurldecode((string) $parsed['pass']);
            }
        }
    }

    return [
        'cloud_name' => $cloudName,
        'api_key' => $apiKey,
        'api_secret' => $apiSecret,
        'upload_preset' => $uploadPreset,
    ];
}

function configureProfileCloudinary(): bool
{
    $cfg = getProfileCloudinaryConfig();
    if ($cfg['cloud_name'] === '' || $cfg['api_key'] === '' || $cfg['api_secret'] === '') {
        return false;
    }
    if (!class_exists('Cloudinary\\Configuration\\Configuration')) {
        return false;
    }

    \Cloudinary\Configuration\Configuration::instance([
        'cloud' => [
            'cloud_name' => $cfg['cloud_name'],
            'api_key' => $cfg['api_key'],
            'api_secret' => $cfg['api_secret'],
        ],
        'url' => [
            'secure' => true,
        ],
    ]);

    return true;
}

function extractProfileCloudinaryPublicId(?string $url): ?string
{
    $url = trim((string) $url);
    if ($url === '') {
        return null;
    }

    if (!preg_match('#^https?://res\.cloudinary\.com/[^/]+/(?:image|video|raw)/upload/(.+)$#i', $url, $m)) {
        return null;
    }

    $tail = strtok($m[1], '?');
    $segments = array_values(array_filter(explode('/', (string) $tail), static fn($s) => $s !== ''));
    if (empty($segments)) {
        return null;
    }

    $versionIndex = null;
    foreach ($segments as $i => $seg) {
        if (preg_match('/^v\d+$/', $seg)) {
            $versionIndex = $i;
            break;
        }
    }

    if ($versionIndex !== null) {
        $segments = array_slice($segments, $versionIndex + 1);
    } else {
        while (count($segments) > 1 && str_contains($segments[0], ',')) {
            array_shift($segments);
        }
    }

    if (empty($segments)) {
        return null;
    }

    $last = array_pop($segments);
    $lastWithoutExt = preg_replace('/\.[a-z0-9]{1,8}$/i', '', $last);
    if ($lastWithoutExt === '') {
        return null;
    }
    $segments[] = $lastWithoutExt;

    return rawurldecode(implode('/', $segments));
}

function uploadProfileImageToCloudinary(string $filePath, string $folder = 'users'): ?array
{
    if (!is_file($filePath)) {
        return null;
    }

    $cfg = getProfileCloudinaryConfig();
    if ($cfg['cloud_name'] === '') {
        return null;
    }

    // 1. Try Cloudinary PHP SDK when signed credentials are configured
    if (configureProfileCloudinary() && class_exists('Cloudinary\\Api\\Upload\\UploadApi')) {
        try {
            $options = ['folder' => $folder];
            if ($cfg['upload_preset'] !== '') {
                $options['upload_preset'] = $cfg['upload_preset'];
            }
            $uploadApi = new \Cloudinary\Api\Upload\UploadApi();
            $result = $uploadApi->upload($filePath, $options);
            if (!empty($result['secure_url'])) {
                return [
                    'url' => (string) $result['secure_url'],
                    'public_id' => (string) ($result['public_id'] ?? extractProfileCloudinaryPublicId((string) $result['secure_url']) ?? ''),
                ];
            }
        } catch (\Throwable $e) {
            error_log('Cloudinary profile SDK upload failed, falling back to cURL: ' . $e->getMessage());
        }
    }

    // 2. Fallback: direct cURL upload (signed if api_key/api_secret present, otherwise unsigned preset)
    if (!function_exists('curl_init')) {
        return null;
    }

    $postFields = ['file' => new \CURLFile($filePath)];
    if ($cfg['api_key'] !== '' && $cfg['api_secret'] !== '') {
        $timestamp = time();
        $paramsToSign = [
            'folder' => $folder,
            'timestamp' => $timestamp,
        ];
        ksort($paramsToSign);
        $pairs = [];
        foreach ($paramsToSign as $k => $v) {
            $pairs[] = $k . '=' . $v;
        }
        $signature = sha1(implode('&', $pairs) . $cfg['api_secret']);

        $postFields['folder'] = $folder;
        $postFields['timestamp'] = $timestamp;
        $postFields['api_key'] = $cfg['api_key'];
        $postFields['signature'] = $signature;
    } elseif ($cfg['upload_preset'] !== '') {
        $postFields['upload_preset'] = $cfg['upload_preset'];
        $postFields['folder'] = $folder;
    } else {
        return null;
    }

    $ch = curl_init('https://api.cloudinary.com/v1_1/' . rawurlencode($cfg['cloud_name']) . '/image/upload');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $postFields,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 25,
    ]);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        error_log('Cloudinary profile cURL upload error: ' . $curlErr);
        return null;
    }

    $decoded = json_decode((string) $response, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($decoded['secure_url'])) {
        return [
            'url' => (string) $decoded['secure_url'],
            'public_id' => (string) ($decoded['public_id'] ?? extractProfileCloudinaryPublicId((string) $decoded['secure_url']) ?? ''),
        ];
    }

    error_log('Cloudinary profile cURL upload HTTP ' . $httpCode . ': ' . substr((string) $response, 0, 250));
    return null;
}

function destroyProfileCloudinaryAsset(?string $publicId): bool
{
    $publicId = trim((string) $publicId);
    if ($publicId === '') {
        return true;
    }

    $cfg = getProfileCloudinaryConfig();
    if ($cfg['cloud_name'] === '' || $cfg['api_key'] === '' || $cfg['api_secret'] === '') {
        return false;
    }

    if (configureProfileCloudinary() && class_exists('Cloudinary\\Api\\Upload\\UploadApi')) {
        try {
            $uploadApi = new \Cloudinary\Api\Upload\UploadApi();
            $res = $uploadApi->destroy($publicId, [
                'resource_type' => 'image',
                'invalidate' => true,
            ]);
            $status = $res['result'] ?? '';
            if (in_array($status, ['ok', 'not found'], true)) {
                return true;
            }
        } catch (\Throwable $e) {
            error_log('Cloudinary profile SDK destroy failed (' . $publicId . '): ' . $e->getMessage());
        }
    }

    if (!function_exists('curl_init')) {
        return false;
    }

    $timestamp = time();
    $sigPayload = 'invalidate=true&public_id=' . $publicId . '&timestamp=' . $timestamp . $cfg['api_secret'];
    $signature = sha1($sigPayload);

    $ch = curl_init('https://api.cloudinary.com/v1_1/' . rawurlencode($cfg['cloud_name']) . '/image/destroy');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query([
            'public_id' => $publicId,
            'timestamp' => $timestamp,
            'invalidate' => 'true',
            'api_key' => $cfg['api_key'],
            'signature' => $signature,
        ]),
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 25,
    ]);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($curlErr) {
        error_log('Cloudinary profile cURL destroy error (' . $publicId . '): ' . $curlErr);
        return false;
    }

    $decoded = json_decode((string) $response, true);
    $result = is_array($decoded) ? ($decoded['result'] ?? '') : '';
    if ($httpCode >= 200 && $httpCode < 300 && in_array($result, ['ok', 'not found'], true)) {
        return true;
    }

    error_log('Cloudinary profile cURL destroy HTTP ' . $httpCode . ' (' . $publicId . '): ' . substr((string) $response, 0, 250));
    return false;
}

function handleProfileImageUpload(array $file, string $prefix = 'user_'): array
{
    $allowed = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
    $filename = (string) ($file['name'] ?? '');
    $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));

    if (!in_array($ext, $allowed, true)) {
        return [
            'ok' => false,
            'error' => 'Invalid image format. Only JPG, PNG, GIF, and WEBP are allowed.',
        ];
    }

    if ((int) ($file['size'] ?? 0) > 8 * 1024 * 1024) {
        return [
            'ok' => false,
            'error' => 'Profile image must be 8MB or smaller.',
        ];
    }

    $newname = uniqid($prefix, true) . '.' . $ext;
    $uploadDir = __DIR__ . '/../uploads/users/';
    $destination = $uploadDir . $newname;

    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true)) {
        return [
            'ok' => false,
            'error' => 'Failed to create upload directory.',
        ];
    }

    if (!move_uploaded_file((string) ($file['tmp_name'] ?? ''), $destination)) {
        return [
            'ok' => false,
            'error' => 'Failed to save uploaded profile image.',
        ];
    }

    $cloudRes = uploadProfileImageToCloudinary($destination, 'users');

    return [
        'ok' => true,
        'profile_image' => $newname,
        'profile_image_url' => $cloudRes['url'] ?? null,
        'cloudinary_public_id' => $cloudRes['public_id'] ?? null,
        'local_path' => $destination,
        'error' => '',
    ];
}

function deletePreviousProfileImages(array $oldUser, ?string $newFilename = null, ?string $newCloudPublicId = null, ?string $newCloudUrl = null): void
{
    $uploadDir = __DIR__ . '/../uploads/users/';
    $oldLocal = trim((string) ($oldUser['profile_image'] ?? ''));

    // 1. Delete previous file in InfinityFree uploads/users/
    if ($oldLocal !== '' && !preg_match('/^https?:\/\//i', $oldLocal)) {
        $candidates = array_unique([
            basename($oldLocal),
            ltrim($oldLocal, '/\\'),
        ]);
        foreach ($candidates as $relName) {
            if ($relName === '' || $relName === $newFilename) {
                continue;
            }
            $fullPath = $uploadDir . $relName;
            if (is_file($fullPath)) {
                @unlink($fullPath);
            }
        }
    }

    // 2. Delete previous asset in Cloudinary
    $newPublicIdResolved = trim((string) ($newCloudPublicId ?: extractProfileCloudinaryPublicId($newCloudUrl)));
    $oldPublicIds = array_filter([
        trim((string) ($oldUser['profile_image_public_id'] ?? '')),
        extractProfileCloudinaryPublicId($oldUser['profile_image_url'] ?? null),
        extractProfileCloudinaryPublicId($oldLocal),
    ]);

    if ($oldLocal !== '' && !preg_match('/^https?:\/\//i', $oldLocal) && str_contains($oldLocal, '/')) {
        $stripped = preg_replace('/\.[a-z0-9]{1,8}$/i', '', ltrim($oldLocal, '/'));
        if ($stripped !== '') {
            $oldPublicIds[] = $stripped;
        }
    }

    foreach (array_unique($oldPublicIds) as $pid) {
        if ($pid === '' || $pid === $newPublicIdResolved) {
            continue;
        }
        destroyProfileCloudinaryAsset($pid);
    }
}

function cleanupFailedProfileUpload(?array $uploadResult): void
{
    if (!$uploadResult || empty($uploadResult['ok'])) {
        return;
    }

    if (!empty($uploadResult['local_path']) && is_file($uploadResult['local_path'])) {
        @unlink($uploadResult['local_path']);
    }
    if (!empty($uploadResult['cloudinary_public_id'])) {
        destroyProfileCloudinaryAsset((string) $uploadResult['cloudinary_public_id']);
    }
}

function resolveCpAvatarUrl(?string $profileImage, ?string $profileImageUrl, string $fallbackAsset, string $cloudName): string
{
    if (!empty($profileImageUrl)) {
        return $profileImageUrl;
    }

    $raw = trim((string) $profileImage);
    if ($raw !== '') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }
        $localPath = __DIR__ . '/../uploads/users/' . $raw;
        if (file_exists($localPath)) {
            return '../uploads/users/' . $raw . '?v=' . filemtime($localPath);
        }
        if (str_contains($raw, '/')) {
            return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $raw;
        }
        return '../uploads/users/' . $raw;
    }

    return $fallbackAsset;
}

function resolveCpTeamLogoUrl(?string $teamLogo, ?string $teamLogoPublicId, string $cloudName): string
{
    if (!empty($teamLogoPublicId)) {
        return 'https://res.cloudinary.com/' . $cloudName . '/image/upload/' . $teamLogoPublicId;
    }

    $raw = trim((string) $teamLogo);
    if ($raw !== '') {
        if (preg_match('/^https?:\/\//i', $raw)) {
            return $raw;
        }
        return '../uploads/teams/' . $raw;
    }

    return '../assets/images/default-team.png';
}

function cpFormatValue(?string $value, string $fallback = 'Not provided'): string
{
    $trimmed = trim((string) ($value ?? ''));
    return $trimmed !== '' ? $trimmed : $fallback;
}

function renderProfileDesignSystemHead(): string
{
    return '<link rel="preconnect" href="https://fonts.googleapis.com">'
        . '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>'
        . '<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800&family=Plus+Jakarta+Sans:wght@600;700;800&display=swap" rel="stylesheet">';
}

function renderProfileDesignSystemCss(): string
{
    return <<<'CSS'
<style>
    .cp-shell {
        --cp-navy: #0B1628;
        --cp-navy-mid: #132238;
        --cp-green: #087F5B;
        --cp-green-dark: #066347;
        --cp-gold: #D4A843;
        --cp-slate: #64748B;
        --cp-cloud: #F4F6F9;
        --cp-white: #FFFFFF;
        --cp-border: #E2E8F0;
        --cp-text: #0F172A;

        background-color: var(--cp-cloud);
        min-height: calc(100vh - 110px);
        padding: 24px 16px 48px;
        font-family: 'Inter', system-ui, -apple-system, sans-serif;
        color: var(--cp-text);
        overflow-x: hidden;
    }

    .cp-container {
        max-width: 1320px;
        margin: 0 auto;
    }

    /* Top Management Ribbon */
    .cp-topbar {
        background: var(--cp-navy);
        color: var(--cp-white);
        border-radius: 12px;
        padding: 12px 16px;
        margin-bottom: 16px;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        flex-wrap: wrap;
        border-bottom: 2px solid var(--cp-gold);
    }

    .cp-topbar-brand {
        display: flex;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .cp-topbar-kicker {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        font-size: 0.78rem;
        font-weight: 800;
        letter-spacing: 0.08em;
        text-transform: uppercase;
        color: var(--cp-white);
        white-space: nowrap;
    }

    .cp-topbar-divider {
        width: 1px;
        height: 16px;
        background: rgba(255, 255, 255, 0.22);
    }

    .cp-topbar-crumb {
        font-size: 0.8rem;
        font-weight: 600;
        color: #CBD5E1;
        white-space: nowrap;
    }

    .cp-topbar-nav {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
    }

    .cp-top-link {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 6px 12px;
        border-radius: 8px;
        background: rgba(255, 255, 255, 0.08);
        border: 1px solid rgba(255, 255, 255, 0.16);
        color: #F8FAFC;
        font-size: 0.78rem;
        font-weight: 600;
        text-decoration: none;
        transition: background-color 180ms ease, border-color 180ms ease;
    }

    .cp-top-link:hover {
        background: rgba(255, 255, 255, 0.16);
        border-color: var(--cp-gold);
        color: var(--cp-white);
    }

    /* Compact Sports Hero Card */
    .cp-hero {
        position: relative;
        overflow: hidden;
        border-radius: 16px;
        color: var(--cp-white);
        padding: 24px 28px;
        margin-bottom: 24px;
        box-shadow: 0 8px 24px rgba(11, 22, 40, 0.14);
        animation: cpFadeIn 220ms ease-out;
    }

    .cp-hero--admin {
        background: linear-gradient(125deg, #0B1628 0%, #132238 65%, #1A3150 100%);
    }

    .cp-hero--player {
        background: linear-gradient(125deg, #0B1628 0%, #0D352B 52%, #087F5B 100%);
    }

    .cp-hero-bg {
        position: absolute;
        inset: 0;
        pointer-events: none;
        overflow: hidden;
    }

    .cp-hero-pitch-svg {
        position: absolute;
        right: -24px;
        bottom: -24px;
        width: 340px;
        height: 200px;
        opacity: 0.14;
    }

    .cp-hero-inner {
        position: relative;
        z-index: 2;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 20px;
        flex-wrap: wrap;
    }

    .cp-hero-left {
        display: flex;
        align-items: center;
        gap: 20px;
        min-width: 0;
        flex: 1 1 460px;
    }

    .cp-avatar-frame {
        position: relative;
        width: 96px;
        height: 96px;
        flex-shrink: 0;
    }

    .cp-avatar-img {
        width: 100%;
        height: 100%;
        border-radius: 50%;
        object-fit: cover;
        object-position: top;
        border: 3px solid var(--cp-gold);
        background: var(--cp-navy-mid);
        transition: transform 200ms ease;
    }

    .cp-avatar-frame:hover .cp-avatar-img {
        transform: scale(1.03);
    }

    .cp-avatar-edit-dot {
        position: absolute;
        right: 0;
        bottom: 0;
        width: 30px;
        height: 30px;
        border-radius: 50%;
        background: var(--cp-gold);
        color: var(--cp-navy);
        border: 2px solid var(--cp-navy);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.72rem;
        cursor: pointer;
        transition: transform 180ms ease, background-color 180ms ease;
    }

    .cp-avatar-edit-dot:hover {
        background: #e5be5c;
        transform: scale(1.08);
    }

    .cp-hero-identity {
        min-width: 0;
    }

    .cp-hero-name {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        font-size: clamp(1.35rem, 2.3vw, 1.85rem);
        font-weight: 800;
        color: var(--cp-white);
        letter-spacing: -0.02em;
        line-height: 1.18;
        margin: 0 0 4px;
        word-break: break-word;
    }

    .cp-hero-sub {
        font-size: 0.9rem;
        color: #CBD5E1;
        margin: 0 0 12px;
        font-weight: 500;
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .cp-badge-row {
        display: flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 8px;
    }

    .cp-status-pill {
        display: inline-flex;
        align-items: center;
        gap: 6px;
        padding: 4px 12px;
        border-radius: 6px;
        font-size: 0.74rem;
        font-weight: 700;
        letter-spacing: 0.02em;
        white-space: nowrap;
    }

    .cp-pill-green {
        background: var(--cp-green);
        color: var(--cp-white);
    }

    .cp-pill-gold {
        background: rgba(212, 168, 67, 0.2);
        border: 1px solid rgba(212, 168, 67, 0.55);
        color: #FDE68A;
    }

    .cp-pill-outline {
        background: rgba(255, 255, 255, 0.1);
        border: 1px solid rgba(255, 255, 255, 0.22);
        color: #F1F5F9;
    }

    .cp-hero-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-shrink: 0;
        flex-wrap: wrap;
    }

    .cp-btn-edit-primary {
        background: var(--cp-white);
        color: var(--cp-navy);
        border: 1px solid var(--cp-white);
        border-radius: 8px;
        padding: 10px 18px;
        font-size: 0.84rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        text-decoration: none;
        transition: transform 160ms ease, background-color 160ms ease, box-shadow 160ms ease;
    }

    .cp-btn-edit-primary:hover {
        background: #F8FAFC;
        color: var(--cp-navy);
        transform: translateY(-1px);
        box-shadow: 0 6px 14px rgba(0, 0, 0, 0.2);
    }

    .cp-btn-hero-secondary {
        background: rgba(255, 255, 255, 0.12);
        color: var(--cp-white);
        border: 1px solid rgba(255, 255, 255, 0.28);
        border-radius: 8px;
        padding: 10px 14px;
        font-size: 0.84rem;
        font-weight: 600;
        display: inline-flex;
        align-items: center;
        gap: 7px;
        text-decoration: none;
        transition: background-color 160ms ease;
    }

    .cp-btn-hero-secondary:hover {
        background: rgba(255, 255, 255, 0.22);
        color: var(--cp-white);
    }

    /* Grids & Cards */
    .cp-grid-admin {
        display: grid;
        grid-template-columns: minmax(0, 35fr) minmax(0, 65fr);
        gap: 24px;
        align-items: start;
    }

    .cp-grid-player {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 24px;
        align-items: start;
        margin-bottom: 24px;
    }

    .cp-grid-admin > *,
    .cp-grid-player > * {
        min-width: 0;
    }

    .cp-card {
        background: var(--cp-white);
        border: 1px solid var(--cp-border);
        border-radius: 16px;
        box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
        overflow: hidden;
        margin-bottom: 24px;
        animation: cpSlideUp 240ms ease-out;
    }

    .cp-card:last-child {
        margin-bottom: 0;
    }

    .cp-card-head {
        padding: 16px 24px;
        border-bottom: 1px solid var(--cp-border);
        background: #FAFBFD;
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
    }

    .cp-card-title {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        font-size: 0.96rem;
        font-weight: 800;
        color: var(--cp-navy);
        margin: 0;
        display: flex;
        align-items: center;
        gap: 8px;
    }

    .cp-card-title i {
        color: var(--cp-green);
        font-size: 0.92rem;
    }

    .cp-card-sub {
        font-size: 0.76rem;
        font-weight: 600;
        color: var(--cp-slate);
    }

    .cp-card-body {
        padding: 20px 24px;
    }

    /* Key-Value Information Layouts */
    .cp-kv-stack {
        display: flex;
        flex-direction: column;
        gap: 16px;
    }

    .cp-kv-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding-bottom: 12px;
        border-bottom: 1px solid #F1F5F9;
    }

    .cp-kv-row:last-child {
        padding-bottom: 0;
        border-bottom: none;
    }

    .cp-info-grid-2 {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 16px;
    }

    .cp-field-box {
        padding: 12px 14px;
        border-radius: 10px;
        background: #F8FAFC;
        border: 1px solid #EEF2F6;
        min-width: 0;
    }

    .cp-field-box--full {
        grid-column: span 2;
    }

    .cp-field-label {
        font-size: 0.71rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--cp-slate);
        margin-bottom: 4px;
        display: block;
    }

    .cp-field-value {
        font-size: 0.92rem;
        font-weight: 600;
        color: var(--cp-text);
        word-break: break-word;
        line-height: 1.45;
    }

    /* Horizontal Player Stats Strip */
    .cp-stats-strip {
        display: grid;
        grid-template-columns: repeat(6, minmax(0, 1fr));
        gap: 16px;
        margin-bottom: 24px;
    }

    .cp-stat-tile {
        background: var(--cp-white);
        border: 1px solid var(--cp-border);
        border-top: 3px solid var(--cp-navy);
        border-radius: 12px;
        padding: 16px 14px;
        text-align: center;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.03);
        transition: transform 180ms ease, border-top-color 180ms ease;
        min-width: 0;
    }

    .cp-stat-tile:hover {
        transform: translateY(-2px);
        border-top-color: var(--cp-green);
    }

    .cp-stat-val {
        font-family: 'Plus Jakarta Sans', 'Inter', sans-serif;
        font-size: 1.55rem;
        font-weight: 800;
        color: var(--cp-navy);
        line-height: 1.15;
        font-variant-numeric: tabular-nums;
        margin-bottom: 4px;
    }

    .cp-stat-lbl {
        font-size: 0.72rem;
        font-weight: 700;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--cp-slate);
    }

    /* Mode Visibility & Edit Drawer */
    .cp-mode-hidden {
        display: none !important;
    }

    .cp-edit-section-head {
        font-size: 0.74rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.06em;
        color: var(--cp-green);
        margin: 0 0 14px;
        padding-bottom: 8px;
        border-bottom: 1px solid var(--cp-border);
    }

    .cp-form-label {
        display: block;
        font-size: 0.78rem;
        font-weight: 700;
        color: #334155;
        margin-bottom: 6px;
    }

    .cp-form-control {
        width: 100%;
        padding: 10px 12px;
        border: 1px solid #CBD5E1;
        border-radius: 8px;
        background: #F8FAFC;
        color: var(--cp-text);
        font-size: 0.88rem;
        transition: border-color 160ms ease, box-shadow 160ms ease, background-color 160ms ease;
    }

    .cp-form-control:focus {
        outline: none;
        background: var(--cp-white);
        border-color: var(--cp-green);
        box-shadow: 0 0 0 3px rgba(8, 127, 91, 0.14);
    }

    .cp-form-control.is-invalid {
        border-color: #DC2626;
    }

    .cp-btn-save {
        background: var(--cp-green);
        color: var(--cp-white);
        border: none;
        border-radius: 8px;
        padding: 10px 20px;
        font-size: 0.86rem;
        font-weight: 700;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        cursor: pointer;
        transition: background-color 160ms ease;
    }

    .cp-btn-save:hover {
        background: var(--cp-green-dark);
        color: var(--cp-white);
    }

    .cp-btn-cancel {
        background: var(--cp-white);
        color: #334155;
        border: 1px solid #CBD5E1;
        border-radius: 8px;
        padding: 10px 18px;
        font-size: 0.86rem;
        font-weight: 600;
        cursor: pointer;
        text-decoration: none;
        transition: background-color 160ms ease, border-color 160ms ease;
    }

    .cp-btn-cancel:hover {
        background: #F8FAFC;
        border-color: #94A3B8;
        color: var(--cp-navy);
    }

    .cp-photo-staged {
        display: none;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        background: #ECFDF5;
        border: 1px solid #A7F3D0;
        color: #065F46;
        border-radius: 10px;
        padding: 10px 14px;
        margin-bottom: 16px;
        font-size: 0.84rem;
        font-weight: 600;
        flex-wrap: wrap;
    }

    .cp-photo-staged.is-visible {
        display: flex;
    }

    /* Security Action Box */
    .cp-security-action {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 14px;
        border-radius: 10px;
        background: #F8FAFC;
        border: 1px solid var(--cp-border);
        text-decoration: none;
        color: var(--cp-navy);
        font-weight: 700;
        font-size: 0.84rem;
        transition: border-color 160ms ease, background-color 160ms ease;
    }

    .cp-security-action:hover {
        border-color: var(--cp-green);
        background: #F0FDF9;
        color: var(--cp-navy);
    }

    /* Tables & Match Rows for Player Career */
    .cp-table-scroll {
        overflow-x: auto;
        width: 100%;
    }

    .cp-table {
        width: 100%;
        border-collapse: collapse;
        min-width: 520px;
        font-variant-numeric: tabular-nums;
    }

    .cp-table th {
        font-size: 0.7rem;
        font-weight: 800;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--cp-slate);
        padding: 8px 10px;
        border-bottom: 2px solid var(--cp-border);
        text-align: center;
    }

    .cp-table th:first-child,
    .cp-table td:first-child {
        text-align: left;
    }

    .cp-table td {
        padding: 12px 10px;
        font-size: 0.9rem;
        font-weight: 700;
        color: var(--cp-text);
        border-bottom: 1px solid #F1F5F9;
        text-align: center;
    }

    .cp-breakdown-bar {
        display: flex;
        height: 10px;
        border-radius: 999px;
        overflow: hidden;
        background: #E2E8F0;
        margin: 8px 0;
    }

    .cp-match-item {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 12px 0;
        border-bottom: 1px solid #F1F5F9;
        text-decoration: none;
        color: inherit;
    }

    .cp-match-item:last-child {
        border-bottom: none;
        padding-bottom: 0;
    }

    .cp-match-item:hover .cp-match-opp {
        color: var(--cp-green);
    }

    .cp-res-chip {
        width: 30px;
        height: 30px;
        border-radius: 8px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.74rem;
        font-weight: 800;
        flex-shrink: 0;
    }

    .cp-res-w { background: #DCFCE7; color: #166534; }
    .cp-res-l { background: #FEE2E2; color: #991B1B; }
    .cp-res-n { background: #E2E8F0; color: #475569; }

    @keyframes cpFadeIn {
        from { opacity: 0; transform: translateY(-6px); }
        to { opacity: 1; transform: translateY(0); }
    }

    @keyframes cpSlideUp {
        from { opacity: 0; transform: translateY(8px); }
        to { opacity: 1; transform: translateY(0); }
    }

    @media (prefers-reduced-motion: reduce) {
        .cp-hero, .cp-card, .cp-stat-tile, .cp-btn-edit-primary, .cp-avatar-img {
            animation: none !important;
            transition: none !important;
        }
    }

    /* Responsive Breakpoints: 1024px, 768px, 480px, 390px */
    @media (max-width: 1120px) {
        .cp-stats-strip {
            grid-template-columns: repeat(3, minmax(0, 1fr));
        }
    }

    @media (max-width: 991px) {
        .cp-grid-admin,
        .cp-grid-player {
            grid-template-columns: minmax(0, 1fr);
            gap: 16px;
        }
    }

    @media (max-width: 768px) {
        .cp-shell {
            padding: 16px 12px 36px;
        }

        .cp-hero {
            padding: 20px;
            margin-bottom: 16px;
        }

        .cp-card-head,
        .cp-card-body {
            padding: 16px;
        }

        .cp-info-grid-2 {
            grid-template-columns: minmax(0, 1fr);
            gap: 12px;
        }

        .cp-field-box--full {
            grid-column: span 1;
        }
    }

    @media (max-width: 520px) {
        .cp-stats-strip {
            grid-template-columns: repeat(2, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 16px;
        }

        .cp-hero-left {
            gap: 14px;
        }

        .cp-avatar-frame {
            width: 76px;
            height: 76px;
        }

        .cp-hero-actions {
            width: 100%;
        }

        .cp-btn-edit-primary,
        .cp-btn-hero-secondary {
            flex: 1;
            justify-content: center;
        }
    }

    @media (max-width: 390px) {
        .cp-shell {
            padding: 12px 10px 32px;
        }

        .cp-hero {
            padding: 16px 14px;
            border-radius: 14px;
        }

        .cp-stat-val {
            font-size: 1.32rem;
        }

        .cp-match-item {
            flex-direction: column;
            align-items: flex-start;
            gap: 8px;
        }
    }
</style>
CSS;
}

function renderCpCropModalHtml(string $title = 'Crop Profile Photo'): string
{
    $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
    return <<<HTML
<div class="modal fade" id="cropModal" tabindex="-1" aria-labelledby="cropModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 16px; overflow: hidden;">
            <div class="modal-header border-0 py-3 px-4" style="background: #0B1628; color: #FFFFFF;">
                <h5 class="modal-title fw-bold" id="cropModalLabel">{$safeTitle}</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-4">
                <div style="max-height: 400px; overflow: hidden; border-radius: 10px;">
                    <img id="imageToCrop" src="" style="max-width: 100%;" alt="Crop Preview">
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-0">
                <button type="button" class="btn btn-light rounded-2 px-4 fw-semibold" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn text-white rounded-2 px-4 fw-bold" style="background: #087F5B;" id="cropBtn">Apply Crop</button>
            </div>
        </div>
    </div>
</div>
HTML;
}
