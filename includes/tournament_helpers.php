<?php
// includes/tournament_helpers.php
// Shared schema migration, validation, Cloudinary upload, and persistence helpers for tournaments.

use Cloudinary\Configuration\Configuration;
use Cloudinary\Api\Upload\UploadApi;

if (!defined('DEFAULT_TOURNAMENT_DESCRIPTION')) {
    define(
        'DEFAULT_TOURNAMENT_DESCRIPTION',
        "Experience high-energy cricket action as top teams battle for the championship trophy.\n"
        . "All participating squads must follow official match schedules, squad rules, and fair-play guidelines.\n"
        . "Stay tuned for live scores, standings, and standout tournament awards!"
    );
}

if (!defined('MAX_TOURNAMENT_PRIZES')) {
    define('MAX_TOURNAMENT_PRIZES', 20);
}

if (!defined('MAX_TOURNAMENT_ORGANIZERS')) {
    define('MAX_TOURNAMENT_ORGANIZERS', 5);
}

const TOURNAMENT_FORMAT_OPTIONS = ['T20', 'ODI', 'Test', 'T10', 'The Hundred'];
const TOURNAMENT_OVER_OPTIONS = [6, 8, 10, 20, 50];
const TOURNAMENT_GROUND_OPTIONS = ['Grass', 'Turf', 'Artificial', 'Concrete'];

/**
 * Read an environment variable across $_ENV, $_SERVER, and getenv().
 */
function getTournamentEnv(string $key, string $default = ''): string
{
    if (isset($_ENV[$key]) && $_ENV[$key] !== '') {
        return (string) $_ENV[$key];
    }
    if (isset($_SERVER[$key]) && $_SERVER[$key] !== '') {
        return (string) $_SERVER[$key];
    }
    $val = getenv($key);
    if ($val !== false && $val !== '') {
        return (string) $val;
    }
    return $default;
}

/**
 * Retrieve Cloudinary credentials from runtime environment or project .env.
 *
 * @return array{cloud_name: string, api_key: string, api_secret: string, upload_preset: string}
 */
function getTournamentCloudinaryConfig(): array
{
    if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
        require_once __DIR__ . '/../vendor/autoload.php';
    }
    if (getTournamentEnv('CLOUDINARY_CLOUD_NAME') === '' && file_exists(__DIR__ . '/env_loader.php')) {
        require_once __DIR__ . '/env_loader.php';
        loadProjectEnv(__DIR__ . '/..');
    }

    $cloudName = getTournamentEnv('CLOUDINARY_CLOUD_NAME');
    $apiKey = getTournamentEnv('CLOUDINARY_API_KEY');
    $apiSecret = getTournamentEnv('CLOUDINARY_API_SECRET');
    $uploadPreset = getTournamentEnv('CLOUDINARY_UPLOAD_PRESET');

    $cloudinaryUrl = getTournamentEnv('CLOUDINARY_URL');
    if ($cloudName === '' && $cloudinaryUrl !== '') {
        $parsed = @parse_url($cloudinaryUrl);
        if (is_array($parsed)) {
            $cloudName = $parsed['host'] ?? '';
            $apiKey = $parsed['user'] ?? $apiKey;
            $apiSecret = $parsed['pass'] ?? $apiSecret;
        }
    }

    return [
        'cloud_name' => $cloudName,
        'api_key' => $apiKey,
        'api_secret' => $apiSecret,
        'upload_preset' => $uploadPreset,
    ];
}

/**
 * Configure Cloudinary SDK with current credentials if available.
 */
function configureTournamentCloudinary(): bool
{
    $cfg = getTournamentCloudinaryConfig();
    if ($cfg['cloud_name'] === '' || !class_exists('Cloudinary\\Configuration\\Configuration')) {
        return false;
    }

    Configuration::instance([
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

/**
 * Upload an image file to Cloudinary under a given folder.
 *
 * @return array{url: string, public_id: string}|null
 */
function uploadTournamentAssetToCloudinary(?string $filePath, string $folder = 'tournaments'): ?array
{
    if (!$filePath || !file_exists($filePath) || !configureTournamentCloudinary()) {
        return null;
    }
    if (!class_exists('Cloudinary\\Api\\Upload\\UploadApi')) {
        return null;
    }

    $cfg = getTournamentCloudinaryConfig();
    $options = ['folder' => $folder];
    if ($cfg['upload_preset'] !== '') {
        $options['upload_preset'] = $cfg['upload_preset'];
    }

    try {
        $uploadApi = new UploadApi();
        $result = $uploadApi->upload($filePath, $options);
        if (!empty($result['secure_url'])) {
            return [
                'url' => (string) $result['secure_url'],
                'public_id' => (string) ($result['public_id'] ?? ''),
            ];
        }
    } catch (Throwable $e) {
        error_log("Cloudinary Tournament Upload Error ($folder): " . $e->getMessage());
    }

    return null;
}

/**
 * Extract Cloudinary public_id from a Cloudinary delivery URL when _public_id wasn't stored.
 */
function extractCloudinaryPublicIdFromUrl(?string $url): ?string
{
    if (!$url || !preg_match('#^https?://res\.cloudinary\.com/[^/]+/(?:image|video|raw)/upload/(.+)$#i', trim($url), $m)) {
        return null;
    }

    $tail = strtok($m[1], '?');
    $segments = array_values(array_filter(explode('/', (string) $tail), static fn($s) => $s !== ''));
    if (empty($segments)) {
        return null;
    }

    // Drop transformation segments up to version token ("v123456") or skip known transform-like prefixes
    $versionIndex = null;
    foreach ($segments as $i => $seg) {
        if (preg_match('/^v\d+$/', $seg)) {
            $versionIndex = $i;
            break;
        }
    }
    if ($versionIndex !== null) {
        $segments = array_slice($segments, $versionIndex + 1);
    } elseif (count($segments) > 1 && str_contains($segments[0], ',')) {
        array_shift($segments);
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

    return implode('/', $segments);
}

/**
 * Delete a Cloudinary asset by public_id (non-fatal on error).
 */
function deleteTournamentAssetFromCloudinary(?string $publicId): bool
{
    $publicId = trim((string) $publicId);
    if ($publicId === '') {
        return false;
    }

    $cfg = getTournamentCloudinaryConfig();
    if ($cfg['cloud_name'] === '' || $cfg['api_key'] === '' || $cfg['api_secret'] === '') {
        return false;
    }
    if (!configureTournamentCloudinary() || !class_exists('Cloudinary\\Api\\Upload\\UploadApi')) {
        return false;
    }

    try {
        $uploadApi = new UploadApi();
        $response = $uploadApi->destroy($publicId, [
            'resource_type' => 'image',
            'invalidate' => true,
        ]);
        $status = $response['result'] ?? '';
        if ($status !== 'ok' && $status !== 'not found') {
            error_log('Cloudinary Tournament Delete Warning (' . $publicId . '): ' . json_encode($response));
            return false;
        }
        return true;
    } catch (Throwable $e) {
        error_log('Cloudinary Tournament Delete Error (' . $publicId . '): ' . $e->getMessage());
        return false;
    }
}

/**
 * Idempotently ensure the database schema supports tournament year, custom configs,
 * dynamic prizes, and organizers, preserving all existing records.
 */
function ensureTournamentSchema(PDO $pdo): void
{
    static $ensured = false;
    if ($ensured) {
        return;
    }
    $ensured = true;

    try {
        $colsStmt = $pdo->query("SHOW COLUMNS FROM `tournaments`");
        $columns = [];
        while ($col = $colsStmt->fetch(PDO::FETCH_ASSOC)) {
            $columns[strtolower($col['Field'])] = $col;
        }

        if (!isset($columns['tournament_year'])) {
            $pdo->exec("ALTER TABLE `tournaments` ADD COLUMN `tournament_year` SMALLINT UNSIGNED NULL DEFAULT NULL AFTER `tournament_code`");
            $pdo->exec("UPDATE `tournaments` SET `tournament_year` = YEAR(`start_date`) WHERE `tournament_year` IS NULL AND `start_date` IS NOT NULL");
        }

        if (!isset($columns['prize_count'])) {
            $pdo->exec("ALTER TABLE `tournaments` ADD COLUMN `prize_count` INT NOT NULL DEFAULT 0 AFTER `ground_type`");
        }

        if (!isset($columns['tournament_logo_public_id'])) {
            $pdo->exec("ALTER TABLE `tournaments` ADD COLUMN `tournament_logo_public_id` VARCHAR(150) DEFAULT NULL AFTER `tournament_logo`");
        }

        if (!isset($columns['tournament_banner_public_id'])) {
            $pdo->exec("ALTER TABLE `tournaments` ADD COLUMN `tournament_banner_public_id` VARCHAR(150) DEFAULT NULL AFTER `tournament_banner`");
        }

        if (isset($columns['format']) && stripos((string) $columns['format']['Type'], 'enum') === 0) {
            $pdo->exec("ALTER TABLE `tournaments` MODIFY COLUMN `format` VARCHAR(100) NOT NULL DEFAULT 'T20'");
        }

        if (isset($columns['ground_type']) && stripos((string) $columns['ground_type']['Type'], 'enum') === 0) {
            $pdo->exec("ALTER TABLE `tournaments` MODIFY COLUMN `ground_type` VARCHAR(100) DEFAULT 'Grass'");
        }

        $prizesTableExists = (bool) $pdo->query("SHOW TABLES LIKE 'tournament_prizes'")->fetchColumn();
        if (!$prizesTableExists) {
            $createPrizesSql = "
                CREATE TABLE IF NOT EXISTS `tournament_prizes` (
                    `id` INT NOT NULL AUTO_INCREMENT,
                    `tournament_id` INT NOT NULL,
                    `prize_position` INT NOT NULL,
                    `prize_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uniq_tournament_prize_pos` (`tournament_id`, `prize_position`),
                    KEY `idx_tournament_prizes_tid` (`tournament_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ";
            $pdo->exec($createPrizesSql);
            try {
                $pdo->exec("ALTER TABLE `tournament_prizes` ADD CONSTRAINT `fk_tournament_prizes_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`id`) ON DELETE CASCADE");
            } catch (PDOException $fkErr) {
                // Continue gracefully if parent table engine/charset differs on shared host
            }

            // Backfill legacy prize_amount values as 1st Prize without altering existing amounts
            $pdo->exec("
                INSERT INTO `tournament_prizes` (`tournament_id`, `prize_position`, `prize_amount`)
                SELECT t.`id`, 1, t.`prize_amount`
                FROM `tournaments` t
                LEFT JOIN `tournament_prizes` tp ON tp.`tournament_id` = t.`id`
                WHERE t.`prize_amount` IS NOT NULL AND t.`prize_amount` > 0 AND tp.`id` IS NULL
            ");
            $pdo->exec("
                UPDATE `tournaments` t
                SET t.`prize_count` = (SELECT COUNT(*) FROM `tournament_prizes` tp WHERE tp.`tournament_id` = t.`id`)
                WHERE t.`prize_count` = 0
            ");
        }

        $organizersTableExists = (bool) $pdo->query("SHOW TABLES LIKE 'tournament_organizers'")->fetchColumn();
        if (!$organizersTableExists) {
            $createOrganizersSql = "
                CREATE TABLE IF NOT EXISTS `tournament_organizers` (
                    `id` INT NOT NULL AUTO_INCREMENT,
                    `tournament_id` INT NOT NULL,
                    `sort_order` INT NOT NULL DEFAULT 1,
                    `organizer_name` VARCHAR(150) NOT NULL,
                    `mobile_number` VARCHAR(20) NOT NULL,
                    `profile_image` VARCHAR(255) DEFAULT NULL,
                    `profile_image_url` VARCHAR(500) DEFAULT NULL,
                    `profile_image_public_id` VARCHAR(150) DEFAULT NULL,
                    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    PRIMARY KEY (`id`),
                    KEY `idx_tournament_organizers_tid` (`tournament_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
            ";
            $pdo->exec($createOrganizersSql);
            try {
                $pdo->exec("ALTER TABLE `tournament_organizers` ADD CONSTRAINT `fk_tournament_organizers_tournament` FOREIGN KEY (`tournament_id`) REFERENCES `tournaments` (`id`) ON DELETE CASCADE");
            } catch (PDOException $fkErr) {
                // Non-fatal fallback
            }
        }
    } catch (PDOException $e) {
        error_log('Tournament schema migration warning: ' . $e->getMessage());
    }
}

/**
 * Format ordinal numbers (1 -> 1st, 2 -> 2nd, 3 -> 3rd, etc.).
 */
function ordinalLabel(int $position): string
{
    $mod100 = $position % 100;
    if ($mod100 >= 11 && $mod100 <= 13) {
        return $position . 'th';
    }
    return match ($position % 10) {
        1 => $position . 'st',
        2 => $position . 'nd',
        3 => $position . 'rd',
        default => $position . 'th',
    };
}

/**
 * Validate tournament year (4-digit year 1900-2100).
 */
function validateTournamentYear($raw): int
{
    $val = trim((string) $raw);
    if (!preg_match('/^\d{4}$/', $val)) {
        throw new Exception('Please enter a valid 4-digit Tournament Year (e.g. ' . date('Y') . ').');
    }
    $year = (int) $val;
    if ($year < 1900 || $year > 2100) {
        throw new Exception('Tournament Year must be between 1900 and 2100.');
    }
    return $year;
}

/**
 * Parse and validate overs from either plain numbers ("15") or labels ("20 Overs").
 */
function parseTournamentOvers($raw): int
{
    $val = trim((string) $raw);
    if (preg_match('/^(\d+)\s*(?:overs?)?$/i', $val, $m)) {
        $overs = (int) $m[1];
        if ($overs >= 1 && $overs <= 500) {
            return $overs;
        }
    }
    throw new Exception('Please enter a valid number of overs between 1 and 500.');
}

/**
 * Validate and normalize dynamic prize inputs.
 *
 * @return array{count: int, amounts: float[], total: ?float}
 */
function parseAndValidatePrizes(array $post): array
{
    $rawCount = trim((string) ($post['prize_count'] ?? '0'));
    if ($rawCount === '') {
        $rawCount = '0';
    }
    if (!preg_match('/^\d+$/', $rawCount)) {
        throw new Exception('Number of prizes must be a whole number.');
    }

    $count = (int) $rawCount;
    if ($count < 0 || $count > MAX_TOURNAMENT_PRIZES) {
        throw new Exception('Number of prizes must be between 0 and ' . MAX_TOURNAMENT_PRIZES . '.');
    }

    if ($count === 0) {
        return ['count' => 0, 'amounts' => [], 'total' => null];
    }

    $rawAmounts = $post['prize_amounts'] ?? [];
    if (!is_array($rawAmounts) || count($rawAmounts) < $count) {
        throw new Exception("Please enter all {$count} prize amounts.");
    }

    $amounts = [];
    for ($i = 0; $i < $count; $i++) {
        $posLabel = ordinalLabel($i + 1);
        $rawVal = trim((string) ($rawAmounts[$i] ?? ''));
        if ($rawVal === '' || !is_numeric($rawVal) || (float) $rawVal < 0) {
            throw new Exception("Please enter a valid non-negative {$posLabel} Prize Amount.");
        }
        $amounts[] = round((float) $rawVal, 2);
    }

    $total = round(array_sum($amounts), 2);
    return [
        'count' => $count,
        'amounts' => $amounts,
        'total' => $total,
    ];
}

/**
 * Validate an uploaded image before saving to disk or starting DB mutations.
 */
function validateUploadedTournamentImage(array $fileInfo, int $maxBytes, string $label = 'Image'): string
{
    if ($fileInfo['error'] === UPLOAD_ERR_INI_SIZE || $fileInfo['error'] === UPLOAD_ERR_FORM_SIZE) {
        throw new Exception("{$label} exceeds the allowed file size limit.");
    }
    if ($fileInfo['error'] !== UPLOAD_ERR_OK) {
        throw new Exception("Failed to upload {$label}.");
    }
    if (($fileInfo['size'] ?? 0) > $maxBytes) {
        $mb = round($maxBytes / (1024 * 1024), 1);
        throw new Exception("{$label} file size too large. Maximum {$mb}MB allowed.");
    }

    $allowedExts = ['jpg', 'jpeg', 'png', 'gif', 'webp', 'jfif', 'bmp'];
    $ext = strtolower(pathinfo((string) ($fileInfo['name'] ?? ''), PATHINFO_EXTENSION));
    if (!in_array($ext, $allowedExts, true)) {
        throw new Exception("Invalid {$label} format. Only JPG, PNG, GIF, WEBP, JFIF, and BMP are allowed.");
    }

    $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png', 'image/gif', 'image/webp', 'image/x-ms-bmp', 'image/bmp'];
    $detectedMime = '';
    if (!empty($fileInfo['tmp_name']) && file_exists($fileInfo['tmp_name'])) {
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $detectedMime = (string) finfo_file($finfo, $fileInfo['tmp_name']);
                finfo_close($finfo);
            }
        } elseif (function_exists('getimagesize')) {
            $info = @getimagesize($fileInfo['tmp_name']);
            $detectedMime = $info['mime'] ?? '';
        }
    }

    if ($detectedMime !== '' && !in_array($detectedMime, $allowedMimes, true)) {
        throw new Exception("{$label} file is not a valid image.");
    }

    return $ext;
}

/**
 * Save uploaded image safely to uploads/tournaments/.
 */
function saveUploadedTournamentImage(array $fileInfo, string $prefix, int $maxBytes, string $label = 'Image'): array
{
    $ext = validateUploadedTournamentImage($fileInfo, $maxBytes, $label);

    $uploadDir = __DIR__ . '/../uploads/tournaments/';
    if (!is_dir($uploadDir)) {
        mkdir($uploadDir, 0755, true);
    }

    $fileName = $prefix . '_' . time() . '_' . rand(1000, 9999) . '.' . $ext;
    $destPath = $uploadDir . $fileName;
    if (!move_uploaded_file($fileInfo['tmp_name'], $destPath)) {
        throw new Exception("Failed to save uploaded {$label}.");
    }

    return [
        'disk_path' => $destPath,
        'db_path' => 'uploads/tournaments/' . $fileName,
    ];
}

/**
 * Normalize a relative local upload path strictly within uploads/, returning null for external URLs or unsafe paths.
 */
function normalizeLocalTournamentAssetPath(?string $path): ?string
{
    if (!$path) {
        return null;
    }

    $trimmed = trim(str_replace('\\', '/', $path));
    if ($trimmed === '') {
        return null;
    }

    // Handle full site URLs pointing to local /uploads/ storage (but never Cloudinary/external URLs)
    if (preg_match('#^(?:https?:)?//#i', $trimmed)) {
        $parsedHost = (string) (parse_url($trimmed, PHP_URL_HOST) ?? '');
        $parsedPath = (string) (parse_url($trimmed, PHP_URL_PATH) ?? '');
        if (stripos($parsedHost, 'cloudinary.com') !== false || !preg_match('#(?:^|/)(uploads/.+)$#i', $parsedPath, $m)) {
            return null;
        }
        $trimmed = $m[1];
    }

    // Strip leading app subfolder prefixes (/CPT_LEAGUE/, CPT_LEAGUE/) or relative parent prefixes (../, ./)
    $trimmed = (string) preg_replace('#^(?:\.\./|\./|/)+#', '', $trimmed);
    $trimmed = (string) preg_replace('#^CPT_LEAGUE/#i', '', $trimmed);
    $trimmed = ltrim($trimmed, '/');

    if ($trimmed === '' || preg_match('#(^|/)\.\.(/|$)#', $trimmed) || !str_starts_with($trimmed, 'uploads/')) {
        return null;
    }

    return $trimmed;
}

/**
 * Resolve all candidate filesystem paths on shared hosts (InfinityFree/XAMPP) for a normalized uploads/... path.
 *
 * @return string[]
 */
function getCandidateLocalAssetPaths(string $normalized): array
{
    $normalized = ltrim(str_replace('\\', '/', $normalized), '/');
    $candidates = [];

    $projectRoot = str_replace('\\', '/', dirname(__DIR__));
    $candidates[] = $projectRoot . '/' . $normalized;

    $realProjectRoot = @realpath(dirname(__DIR__));
    if ($realProjectRoot) {
        $candidates[] = str_replace('\\', '/', $realProjectRoot) . '/' . $normalized;
    }

    // Relative fallback when running from admin/, edit/, NavBarList/, etc.
    $candidates[] = '../' . $normalized;
    $candidates[] = $normalized;

    $docRoot = trim((string) ($_SERVER['DOCUMENT_ROOT'] ?? ''));
    if ($docRoot !== '') {
        $cleanDocRoot = rtrim(str_replace('\\', '/', $docRoot), '/');
        $candidates[] = $cleanDocRoot . '/CPT_LEAGUE/' . $normalized;
        $candidates[] = $cleanDocRoot . '/' . $normalized;
    }

    return array_values(array_unique($candidates));
}

/**
 * Resolve the best display src for a tournament/organizer image (local file, stored URL, or Cloudinary public_id).
 */
function resolveTournamentMediaUrl(?string $localOrUrl, ?string $publicId = null, ?string $remoteUrl = null, string $prefix = '../'): string
{
    $raw = trim((string) $localOrUrl);
    if ($raw !== '' && preg_match('#^https?://#i', $raw)) {
        return $raw;
    }

    $normalized = normalizeLocalTournamentAssetPath($raw);
    if ($normalized !== null) {
        $diskPath = __DIR__ . '/../' . $normalized;
        if (is_file($diskPath)) {
            return $prefix . $normalized;
        }
    }

    if ($remoteUrl && preg_match('#^https?://#i', trim($remoteUrl))) {
        return trim($remoteUrl);
    }

    $publicId = trim((string) $publicId);
    if ($publicId !== '') {
        $cfg = getTournamentCloudinaryConfig();
        if ($cfg['cloud_name'] !== '') {
            return 'https://res.cloudinary.com/' . $cfg['cloud_name'] . '/image/upload/' . ltrim($publicId, '/');
        }
    }

    if ($normalized !== null) {
        return $prefix . $normalized;
    }

    return '';
}

/**
 * Unlink a relative local uploaded tournament image safely across InfinityFree and local servers.
 */
function deleteLocalTournamentAsset(?string $relativePath): bool
{
    $normalized = normalizeLocalTournamentAssetPath($relativePath);
    if ($normalized === null) {
        return false;
    }

    // Strict containment guarantee: normalized path must stay strictly under uploads/<subfolder>/<filename>
    if (!preg_match('#^uploads/[a-z0-9_\-]+/.+$#i', $normalized) || preg_match('#(^|/)\.\.(/|$)#', $normalized)) {
        return false;
    }

    $deleted = false;
    foreach (getCandidateLocalAssetPaths($normalized) as $candidate) {
        clearstatcache(true, $candidate);
        if (!file_exists($candidate) || !is_file($candidate)) {
            continue;
        }

        if (@unlink($candidate)) {
            $deleted = true;
            continue;
        }

        @chmod($candidate, 0666);
        clearstatcache(true, $candidate);
        if (@unlink($candidate)) {
            $deleted = true;
        } else {
            error_log('Tournament local asset unlink failed for path: ' . $candidate);
        }
    }

    return $deleted;
}

/**
 * Check whether a local path or Cloudinary public_id is still referenced by another tournament or organizer row.
 */
function isTournamentLocalAssetReferencedElsewhere(PDO $pdo, string $normalizedPath, int $excludeTournamentId = 0): bool
{
    try {
        $stmt1 = $pdo->prepare("SELECT COUNT(*) FROM `tournaments` WHERE `id` != ? AND (`tournament_logo` = ? OR `tournament_banner` = ?)");
        $stmt1->execute([$excludeTournamentId, $normalizedPath, $normalizedPath]);
        if ((int) $stmt1->fetchColumn() > 0) {
            return true;
        }

        $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM `tournament_organizers` WHERE `tournament_id` != ? AND `profile_image` = ?");
        $stmt2->execute([$excludeTournamentId, $normalizedPath]);
        return (int) $stmt2->fetchColumn() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

function isTournamentPublicIdReferencedElsewhere(PDO $pdo, string $publicId, int $excludeTournamentId = 0): bool
{
    try {
        $stmt1 = $pdo->prepare("SELECT COUNT(*) FROM `tournaments` WHERE `id` != ? AND (`tournament_logo_public_id` = ? OR `tournament_banner_public_id` = ?)");
        $stmt1->execute([$excludeTournamentId, $publicId, $publicId]);
        if ((int) $stmt1->fetchColumn() > 0) {
            return true;
        }

        $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM `tournament_organizers` WHERE `tournament_id` != ? AND `profile_image_public_id` = ?");
        $stmt2->execute([$excludeTournamentId, $publicId]);
        return (int) $stmt2->fetchColumn() > 0;
    } catch (PDOException $e) {
        return false;
    }
}

/**
 * Delete a tournament/organizer image from both server storage and Cloudinary safely when no other row references it.
 */
function deleteTournamentMediaAsset(PDO $pdo, ?string $localOrUrl, ?string $publicId = null, ?string $remoteUrl = null, int $excludeTournamentId = 0): void
{
    $normalizedLocal = normalizeLocalTournamentAssetPath($localOrUrl);
    if ($normalizedLocal !== null && !isTournamentLocalAssetReferencedElsewhere($pdo, $normalizedLocal, $excludeTournamentId)) {
        deleteLocalTournamentAsset($normalizedLocal);
    }

    $resolvedPublicId = trim((string) $publicId);
    if ($resolvedPublicId === '') {
        $resolvedPublicId = (string) (extractCloudinaryPublicIdFromUrl($remoteUrl) ?? extractCloudinaryPublicIdFromUrl($localOrUrl) ?? '');
    }
    if ($resolvedPublicId !== '' && !isTournamentPublicIdReferencedElsewhere($pdo, $resolvedPublicId, $excludeTournamentId)) {
        deleteTournamentAssetFromCloudinary($resolvedPublicId);
    }
}

/**
 * Parse and validate dynamic organizer fields & uploaded profile images.
 *
 * @return array{enabled: bool, items: array<int, array<string, mixed>>}
 */
function parseAndValidateOrganizers(array $post, array $files, array $existingById = []): array
{
    $enabled = !empty($post['add_organizer_details']);
    if (!$enabled) {
        return ['enabled' => false, 'items' => []];
    }

    $names = $post['organizer_names'] ?? [];
    $mobiles = $post['organizer_mobiles'] ?? [];
    $existingIds = $post['organizer_existing_id'] ?? [];
    $removeFlags = $post['organizer_remove_image'] ?? [];

    if (!is_array($names) || count($names) === 0) {
        throw new Exception('Please add at least 1 organizer or uncheck Add Organizer Details.');
    }

    if (count($names) > MAX_TOURNAMENT_ORGANIZERS) {
        throw new Exception('You can add a maximum of ' . MAX_TOURNAMENT_ORGANIZERS . ' organizers.');
    }

    $items = [];
    $uploadedFiles = $files['organizer_images'] ?? null;

    foreach ($names as $idx => $rawName) {
        $orgNum = $idx + 1;
        $name = trim((string) $rawName);
        $mobileRaw = trim((string) ($mobiles[$idx] ?? ''));
        $existingId = isset($existingIds[$idx]) ? (int) $existingIds[$idx] : 0;
        $removeImg = !empty($removeFlags[$idx]);

        if ($name === '') {
            throw new Exception("Organizer #{$orgNum}: Organizer Name is required.");
        }
        if (mb_strlen($name) > 150) {
            throw new Exception("Organizer #{$orgNum}: Organizer Name must be 150 characters or less.");
        }

        $digitsOnly = preg_replace('/\D/', '', $mobileRaw);
        if ($mobileRaw === '' || !preg_match('/^\+?[0-9\s\-]{10,19}$/', $mobileRaw) || strlen($digitsOnly) < 10 || strlen($digitsOnly) > 15) {
            throw new Exception("Organizer #{$orgNum}: Please enter a valid mobile number (10–15 digits).");
        }

        $prev = ($existingId > 0 && isset($existingById[$existingId])) ? $existingById[$existingId] : null;
        $profileImage = (!$removeImg && $prev) ? ($prev['profile_image'] ?? null) : null;
        $profileImageUrl = (!$removeImg && $prev) ? ($prev['profile_image_url'] ?? null) : null;
        $profilePublicId = (!$removeImg && $prev) ? ($prev['profile_image_public_id'] ?? null) : null;
        $newFileInfo = null;

        if ($uploadedFiles && isset($uploadedFiles['error'][$idx]) && $uploadedFiles['error'][$idx] !== UPLOAD_ERR_NO_FILE) {
            $singleFile = [
                'name' => $uploadedFiles['name'][$idx] ?? '',
                'type' => $uploadedFiles['type'][$idx] ?? '',
                'tmp_name' => $uploadedFiles['tmp_name'][$idx] ?? '',
                'error' => $uploadedFiles['error'][$idx] ?? UPLOAD_ERR_NO_FILE,
                'size' => $uploadedFiles['size'][$idx] ?? 0,
            ];
            validateUploadedTournamentImage($singleFile, 2 * 1024 * 1024, "Organizer #{$orgNum} Profile Image");
            $newFileInfo = $singleFile;
        }

        $items[] = [
            'existing_id' => $prev ? $existingId : 0,
            'sort_order' => $orgNum,
            'organizer_name' => $name,
            'mobile_number' => $mobileRaw,
            'existing_profile_image' => $prev['profile_image'] ?? null,
            'existing_profile_image_public_id' => $prev['profile_image_public_id'] ?? null,
            'profile_image' => $profileImage,
            'profile_image_url' => $profileImageUrl,
            'profile_image_public_id' => $profilePublicId,
            'remove_existing_image' => $removeImg,
            'new_file' => $newFileInfo,
        ];
    }

    return ['enabled' => true, 'items' => $items];
}

/**
 * Persist dynamic prize rows for a tournament (replaces existing rows cleanly).
 */
function saveTournamentPrizes(PDO $pdo, int $tournamentId, array $amounts): void
{
    $pdo->prepare("DELETE FROM `tournament_prizes` WHERE `tournament_id` = ?")->execute([$tournamentId]);

    if (empty($amounts)) {
        return;
    }

    $stmt = $pdo->prepare("INSERT INTO `tournament_prizes` (`tournament_id`, `prize_position`, `prize_amount`) VALUES (?, ?, ?)");
    foreach ($amounts as $index => $amount) {
        $stmt->execute([$tournamentId, $index + 1, $amount]);
    }
}

/**
 * Persist tournament organizers inside the active transaction without deleting old assets before commit.
 * Caller should delete returned `superseded` assets only after commit, or roll back `uploaded` assets on failure.
 *
 * @return array{
 *   uploaded: array<int, array{local_path: ?string, public_id: ?string}>,
 *   superseded: array<int, array{local_path: ?string, public_id: ?string, remote_url: ?string}>
 * }
 */
function saveTournamentOrganizers(PDO $pdo, int $tournamentId, array $organizersData, array $previousOrganizers = [], bool $deferCleanup = false): array
{
    $keptLocalPaths = [];
    $keptPublicIds = [];
    $preparedRows = [];
    $newlyUploaded = [];

    try {
        foreach ($organizersData['items'] as $item) {
            $profileImage = $item['profile_image'];
            $profileImageUrl = $item['profile_image_url'];
            $profilePublicId = $item['profile_image_public_id'];

            if (!empty($item['new_file'])) {
                $saved = saveUploadedTournamentImage($item['new_file'], 'org', 2 * 1024 * 1024, "Organizer #{$item['sort_order']} Profile Image");
                $profileImage = $saved['db_path'];
                $cloud = uploadTournamentAssetToCloudinary($saved['disk_path'], 'tournaments/organizers');
                $profileImageUrl = $cloud['url'] ?? null;
                $profilePublicId = $cloud['public_id'] ?? null;

                $newlyUploaded[] = [
                    'local_path' => $profileImage,
                    'public_id' => $profilePublicId,
                ];
            }

            if ($profileImage) {
                $keptLocalPaths[] = $profileImage;
            }
            if ($profilePublicId) {
                $keptPublicIds[] = $profilePublicId;
            }

            $preparedRows[] = [
                'sort_order' => $item['sort_order'],
                'organizer_name' => $item['organizer_name'],
                'mobile_number' => $item['mobile_number'],
                'profile_image' => $profileImage,
                'profile_image_url' => $profileImageUrl,
                'profile_image_public_id' => $profilePublicId,
            ];
        }

        $pdo->prepare("DELETE FROM `tournament_organizers` WHERE `tournament_id` = ?")->execute([$tournamentId]);

        if (!empty($preparedRows)) {
            $stmt = $pdo->prepare("
                INSERT INTO `tournament_organizers` (
                    `tournament_id`, `sort_order`, `organizer_name`, `mobile_number`,
                    `profile_image`, `profile_image_url`, `profile_image_public_id`
                ) VALUES (?, ?, ?, ?, ?, ?, ?)
            ");
            foreach ($preparedRows as $row) {
                $stmt->execute([
                    $tournamentId,
                    $row['sort_order'],
                    $row['organizer_name'],
                    $row['mobile_number'],
                    $row['profile_image'],
                    $row['profile_image_url'],
                    $row['profile_image_public_id'],
                ]);
            }
        }
    } catch (Throwable $e) {
        foreach ($newlyUploaded as $asset) {
            deleteLocalTournamentAsset($asset['local_path'] ?? null);
            deleteTournamentAssetFromCloudinary($asset['public_id'] ?? null);
        }
        throw $e;
    }

    $superseded = [];
    foreach ($previousOrganizers as $old) {
        $oldLocal = $old['profile_image'] ?? null;
        $oldPublicId = $old['profile_image_public_id'] ?? null;
        $oldRemoteUrl = $old['profile_image_url'] ?? null;

        $removeLocal = !empty($oldLocal) && !in_array($oldLocal, $keptLocalPaths, true);
        $resolvedOldPid = trim((string) ($oldPublicId ?: extractCloudinaryPublicIdFromUrl($oldRemoteUrl) ?: extractCloudinaryPublicIdFromUrl($oldLocal)));
        $removeCloud = $resolvedOldPid !== '' && !in_array($resolvedOldPid, $keptPublicIds, true);

        if ($removeLocal || $removeCloud) {
            $entry = [
                'local_path' => $removeLocal ? $oldLocal : null,
                'public_id' => $removeCloud ? $resolvedOldPid : null,
                'remote_url' => $oldRemoteUrl,
            ];
            if ($deferCleanup) {
                $superseded[] = $entry;
            } else {
                deleteTournamentMediaAsset($pdo, $entry['local_path'], $entry['public_id'], $entry['remote_url'], $tournamentId);
            }
        }
    }

    return [
        'uploaded' => $newlyUploaded,
        'superseded' => $superseded,
    ];
}

/**
 * Fetch saved prizes for a tournament, falling back to legacy prize_amount when needed.
 *
 * @return array<int, array{prize_position: int, prize_amount: float}>
 */
function getTournamentPrizes(PDO $pdo, int $tournamentId, ?float $legacyPrizeAmount = null): array
{
    try {
        $stmt = $pdo->prepare("SELECT `prize_position`, `prize_amount` FROM `tournament_prizes` WHERE `tournament_id` = ? ORDER BY `prize_position` ASC");
        $stmt->execute([$tournamentId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
        if (!empty($rows)) {
            return $rows;
        }
    } catch (PDOException $e) {
        error_log('Fetch tournament prizes warning: ' . $e->getMessage());
    }

    if ($legacyPrizeAmount !== null && $legacyPrizeAmount > 0) {
        return [['prize_position' => 1, 'prize_amount' => $legacyPrizeAmount]];
    }

    return [];
}

/**
 * Fetch saved organizers for a tournament ordered by sort_order.
 */
function getTournamentOrganizers(PDO $pdo, int $tournamentId): array
{
    try {
        $stmt = $pdo->prepare("SELECT * FROM `tournament_organizers` WHERE `tournament_id` = ? ORDER BY `sort_order` ASC, `id` ASC");
        $stmt->execute([$tournamentId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log('Fetch tournament organizers warning: ' . $e->getMessage());
        return [];
    }
}
?>
