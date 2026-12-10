<?php
// includes/landing_live_matches.php
// Lightweight read-only JSON endpoint for refreshing Live Match Centre cards when matches are live.

require_once __DIR__ . '/db.php';
require_once __DIR__ . '/landing_data.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store, no-cache, must-revalidate');

$prefix = isset($_GET['prefix']) && $_GET['prefix'] === 'CPT_LEAGUE/' ? 'CPT_LEAGUE/' : '';

try {
    $data = cpt_fetch_landing_data($pdo, $prefix);
    echo json_encode([
        'success' => true,
        'live' => $data['matches']['live'],
        'stats' => $data['stats'],
    ]);
} catch (Throwable $e) {
    echo json_encode(['success' => false]);
}
?>
