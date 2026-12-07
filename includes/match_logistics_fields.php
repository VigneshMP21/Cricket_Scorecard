<?php
// includes/match_logistics_fields.php
// Shared Match Logistics fields (Date, Time, Venue, Select Tournament, Select Match Type)
// Expects: $matchLogistics (array), $tournaments (array), $matchTypeOptions (array)

$selectedMatchDate = (string) ($matchLogistics['match_date'] ?? '');
$selectedMatchTime = (string) ($matchLogistics['match_time'] ?? '');
$selectedVenue = (string) ($matchLogistics['venue'] ?? '');
$selectedTournamentId = ($matchLogistics['tournament_id'] ?? null) !== null && $matchLogistics['tournament_id'] !== ''
    ? (int) $matchLogistics['tournament_id']
    : null;
$selectedMatchType = normalizeMatchTypeSelection($matchLogistics['match_type'] ?? 'League');
if (!isset($matchTypeOptions) || !is_array($matchTypeOptions)) {
    $matchTypeOptions = getMatchTypeOptionsForForm($selectedMatchType);
}
?>
<!-- Match Details Section -->
<div class="section-title">
    <i class="fas fa-info-circle"></i> Match Logistics
</div>

<div class="row g-4 mb-4">
    <div class="col-md-6">
        <label class="form-label" for="matchDate">Date <span class="text-danger">*</span></label>
        <input type="date" class="form-control" id="matchDate" name="match_date"
            value="<?= htmlspecialchars($selectedMatchDate) ?>" required>
        <div class="invalid-feedback">Required</div>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="matchTime">Time <span class="text-danger">*</span></label>
        <input type="time" class="form-control" id="matchTime" name="match_time"
            value="<?= htmlspecialchars($selectedMatchTime) ?>" required>
        <div class="invalid-feedback">Required</div>
    </div>
    <div class="col-12">
        <label class="form-label" for="matchVenue">Venue <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text bg-white border-end-0"
                style="border-radius: 12px 0 0 12px; border: 2px solid var(--input-border);">
                <i class="fas fa-map-marker-alt text-muted"></i>
            </span>
            <input type="text" class="form-control border-start-0 ps-0" id="matchVenue" name="venue"
                value="<?= htmlspecialchars($selectedVenue) ?>" required
                placeholder="Stadium / Ground Name" style="border-radius: 0 12px 12px 0;">
        </div>
        <div class="invalid-feedback">Please provide a venue.</div>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="tournamentSelect">Select Tournament</label>
        <select class="form-select" id="tournamentSelect" name="tournament_id">
            <option value="">No Tournament (Independent Match)</option>
            <?php foreach ($tournaments as $tournament): ?>
                <option value="<?= (int) $tournament['id'] ?>"
                    <?= ($selectedTournamentId !== null && (int) $tournament['id'] === $selectedTournamentId) ? 'selected' : '' ?>>
                    <?= htmlspecialchars($tournament['tournament_name']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="col-md-6">
        <label class="form-label" for="matchTypeSelect">Select Match Type</label>
        <select class="form-select" id="matchTypeSelect" name="match_type" required>
            <?php foreach ($matchTypeOptions as $mtValue => $mtLabel): ?>
                <option value="<?= htmlspecialchars((string) $mtValue) ?>"
                    <?= strcasecmp((string) $mtValue, $selectedMatchType) === 0 ? 'selected' : '' ?>>
                    <?= htmlspecialchars((string) $mtLabel) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
</div>
