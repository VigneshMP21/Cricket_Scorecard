<?php
require_once '../includes/db.php';
require_once '../includes/profile_components.php';
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

header('Content-Type: application/json');

if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$player_id = isset($_POST['player_id']) ? (int) $_POST['player_id'] : 0;

if ($player_id <= 0) {
    echo json_encode(['success' => false, 'message' => 'Player ID required']);
    exit();
}

try {
    // 1. Fetch player's local & Cloudinary image metadata before deleting DB record
    $stmt = $pdo->prepare("SELECT id, role, profile_image, profile_image_url FROM users WHERE id = ?");
    $stmt->execute([$player_id]);
    $player = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$player || ($player['role'] ?? '') !== 'player') {
        echo json_encode(['success' => false, 'message' => 'Player not found']);
        exit();
    }

    $pdo->beginTransaction();

    // 2. Delete from players table (doesn't have cascade in schema for user_id)
    $stmt = $pdo->prepare("DELETE FROM players WHERE user_id = ?");
    $stmt->execute([$player_id]);

    // 3. Delete user (triggers cascade delete for team_players, match_stats, etc.)
    $stmt = $pdo->prepare("DELETE FROM users WHERE id = ? AND role = 'player'");
    $deleted = $stmt->execute([$player_id]) && $stmt->rowCount() > 0;

    if (!$deleted) {
        $pdo->rollBack();
        echo json_encode(['success' => false, 'message' => 'Failed to delete player']);
        exit();
    }

    $pdo->commit();

    // 4. After DB commit, delete profile photo from both InfinityFree storage & Cloudinary
    $defaultAssets = ['default-player.png', 'default-admin.png', 'logo.jpg', 'logo.webp'];
    $localFile = basename(trim((string) ($player['profile_image'] ?? '')));
    if ($localFile !== '' && in_array(strtolower($localFile), $defaultAssets, true)) {
        $player['profile_image'] = '';
    }

    deletePreviousProfileImages($player, '', null, null);

    echo json_encode(['success' => true]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("Delete Player Error (ID {$player_id}): " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Database error while deleting player']);
}
