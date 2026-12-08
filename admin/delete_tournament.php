<?php
require_once '../includes/db.php';
require_once '../includes/tournament_helpers.php';
require_login();
if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

ensureTournamentSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['tournament_id'])) {
    $tournament_id = (int) $_POST['tournament_id'];

    try {
        // First, get tournament details for asset cleanup
        $stmt = $pdo->prepare("
            SELECT tournament_name, tournament_logo, tournament_logo_public_id, 
                   tournament_banner, tournament_banner_public_id 
            FROM tournaments WHERE id = ?
        ");
        $stmt->execute([$tournament_id]);
        $tournament = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$tournament) {
            $_SESSION['error'] = "Tournament not found.";
            header("Location: ../NavBarList/tournament_list.php");
            exit();
        }

        // Fetch organizer records before DB cleanup so we know all associated assets
        $organizers = getTournamentOrganizers($pdo, $tournament_id);

        // Fetch team ids & logos (plus team_logo_public_id if present) before deletion
        $teamLogoCols = "id, team_logo";
        try {
            $hasTeamPid = (bool) $pdo->query("SHOW COLUMNS FROM `teams` LIKE 'team_logo_public_id'")->fetchColumn();
            if ($hasTeamPid) {
                $teamLogoCols .= ", team_logo_public_id";
            }
        } catch (PDOException $colErr) {
            // Keep compatible with legacy teams table
        }
        $teams_stmt = $pdo->prepare("SELECT {$teamLogoCols} FROM teams WHERE tournament_id = ?");
        $teams_stmt->execute([$tournament_id]);
        $teams_to_delete = $teams_stmt->fetchAll(PDO::FETCH_ASSOC);
        $team_ids = array_column($teams_to_delete, 'id');

        // Delete DB records atomically before touching server storage / Cloudinary
        $pdo->beginTransaction();
        try {
            $pdo->prepare("DELETE FROM tournament_organizers WHERE tournament_id = ?")->execute([$tournament_id]);
            $pdo->prepare("DELETE FROM tournament_prizes WHERE tournament_id = ?")->execute([$tournament_id]);

            // Unlink any matches pointing to this tournament's point tables before deletion
            $pdo->prepare("UPDATE matches SET point_table_id = NULL WHERE point_table_id IN (SELECT id FROM point_tables WHERE tournament_id = ?)")->execute([$tournament_id]);

            // Delete point table entries first
            $pdo->prepare("DELETE FROM point_table_entries WHERE point_table_id IN (SELECT id FROM point_tables WHERE tournament_id = ?)")->execute([$tournament_id]);

            // Delete point tables
            $pdo->prepare("DELETE FROM point_tables WHERE tournament_id = ?")->execute([$tournament_id]);

            // Delete match-related records
            $match_ids_stmt = $pdo->prepare("SELECT id FROM matches WHERE tournament_id = ?");
            $match_ids_stmt->execute([$tournament_id]);
            $match_ids = $match_ids_stmt->fetchAll(PDO::FETCH_COLUMN);

            if (!empty($match_ids)) {
                $match_ids_placeholder = str_repeat('?,', count($match_ids) - 1) . '?';

                $pdo->prepare("DELETE FROM ball_by_ball WHERE match_id IN ($match_ids_placeholder)")->execute($match_ids);
                $pdo->prepare("DELETE FROM innings WHERE match_id IN ($match_ids_placeholder)")->execute($match_ids);
                $pdo->prepare("DELETE FROM match_squads WHERE match_id IN ($match_ids_placeholder)")->execute($match_ids);
                $pdo->prepare("DELETE FROM match_statistics WHERE match_id IN ($match_ids_placeholder)")->execute($match_ids);
            }

            $pdo->prepare("DELETE FROM matches WHERE tournament_id = ?")->execute([$tournament_id]);

            if (!empty($team_ids)) {
                $team_ids_placeholder = str_repeat('?,', count($team_ids) - 1) . '?';

                $pdo->prepare("UPDATE users SET team_id = NULL WHERE team_id IN ($team_ids_placeholder)")->execute($team_ids);
                $pdo->prepare("DELETE FROM players WHERE team_id IN ($team_ids_placeholder)")->execute($team_ids);
                $pdo->prepare("DELETE FROM team_players WHERE team_id IN ($team_ids_placeholder)")->execute($team_ids);
            }

            $pdo->prepare("DELETE FROM teams WHERE tournament_id = ?")->execute([$tournament_id]);

            // Delete the tournament record itself
            $stmt = $pdo->prepare("DELETE FROM tournaments WHERE id = ?");
            $stmt->execute([$tournament_id]);

            // Log the deletion (best-effort; do not fail deletion if audit_logs schema differs)
            try {
                $auditStmt = $pdo->prepare("INSERT INTO audit_logs (user_id, action, table_name, record_id, old_value) VALUES (?, 'DELETE', 'tournaments', ?, ?)");
                $auditStmt->execute([$_SESSION['user_id'], $tournament_id, json_encode($tournament)]);
            } catch (PDOException $auditErr) {
                error_log("Audit log warning during delete tournament: " . $auditErr->getMessage());
            }

            $pdo->commit();
        } catch (Throwable $txErr) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $txErr;
        }

        // Release server storage & Cloudinary assets ONLY after DB commit succeeds (skipping any shared assets)
        $logoLocalCandidate = $tournament['tournament_logo'] ?? null;
        if ($logoLocalCandidate && !preg_match('#^(?:https?:)?//#i', $logoLocalCandidate) && stripos($logoLocalCandidate, 'uploads/') === false) {
            $logoLocalCandidate = 'uploads/tournaments/' . ltrim($logoLocalCandidate, '/');
        }
        deleteTournamentMediaAsset(
            $pdo,
            $logoLocalCandidate,
            $tournament['tournament_logo_public_id'] ?? null,
            $tournament['tournament_logo'] ?? null,
            $tournament_id
        );

        $bannerLocalCandidate = $tournament['tournament_banner'] ?? null;
        if ($bannerLocalCandidate && !preg_match('#^(?:https?:)?//#i', $bannerLocalCandidate) && stripos($bannerLocalCandidate, 'uploads/') === false) {
            $bannerLocalCandidate = 'uploads/tournaments/' . ltrim($bannerLocalCandidate, '/');
        }
        deleteTournamentMediaAsset(
            $pdo,
            $bannerLocalCandidate,
            $tournament['tournament_banner_public_id'] ?? null,
            $tournament['tournament_banner'] ?? null,
            $tournament_id
        );

        foreach ($organizers as $org) {
            $orgLocalCandidate = $org['profile_image'] ?? null;
            if ($orgLocalCandidate && !preg_match('#^(?:https?:)?//#i', $orgLocalCandidate) && stripos($orgLocalCandidate, 'uploads/') === false) {
                $orgLocalCandidate = 'uploads/tournaments/' . ltrim($orgLocalCandidate, '/');
            }
            deleteTournamentMediaAsset(
                $pdo,
                $orgLocalCandidate,
                $org['profile_image_public_id'] ?? null,
                $org['profile_image_url'] ?? null,
                $tournament_id
            );
        }

        foreach ($teams_to_delete as $team_record) {
            if (!empty($team_record['team_logo'])) {
                $teamLogoRaw = trim((string) $team_record['team_logo']);
                $teamLocalCandidate = str_contains($teamLogoRaw, 'uploads/')
                    ? $teamLogoRaw
                    : ('uploads/teams/' . ltrim($teamLogoRaw, '/'));
                deleteLocalTournamentAsset($teamLocalCandidate);
            }
            if (!empty($team_record['team_logo_public_id'])) {
                deleteTournamentAssetFromCloudinary($team_record['team_logo_public_id']);
            }
        }

        $_SESSION['success'] = "Tournament '" . $tournament['tournament_name'] . "' has been deleted successfully.";
        header("Location: ../NavBarList/tournament_list.php");
        exit();

    } catch (PDOException $e) {
        error_log("Database error in delete tournament: " . $e->getMessage());
        $_SESSION['error'] = "Failed to delete tournament. Please try again.";
        header("Location: ../NavBarList/tournament_list.php");
        exit();
    }
} else {
    header("Location: ../NavBarList/tournament_list.php");
    exit();
}
?>