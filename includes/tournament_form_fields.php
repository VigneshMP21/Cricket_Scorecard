<?php
// includes/tournament_form_fields.php
// Shared form styles and fields for Create Tournament & Edit Tournament pages.
// Expects $form (array) and $isEdit (bool) to be set by the calling script.

$prizeAmounts = is_array($form['prize_amounts'] ?? null) ? $form['prize_amounts'] : [];
$prizeCount = (int) ($form['prize_count'] ?? count($prizeAmounts));
$organizersEnabled = !empty($form['add_organizer_details']);
$organizers = is_array($form['organizers'] ?? null) ? $form['organizers'] : [];
$logoPreviewSrc = $form['logo_preview'] ?? '';
$bannerPreviewSrc = $form['banner_preview'] ?? '';
?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap');

    :root {
        --glass-bg: rgba(255, 255, 255, 0.95);
        --glass-border: rgba(255, 255, 255, 0.2);
        --glass-shadow: 0 8px 32px 0 rgba(31, 38, 135, 0.15);
        --primary-gradient: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
        --secondary-gradient: linear-gradient(135deg, #3b82f6 0%, #2563eb 100%);
        --text-primary: #1f2937;
        --text-secondary: #6b7280;
    }

    body {
        font-family: 'Outfit', sans-serif;
        background-color: #f3f4f6;
    }

    .main-container {
        min-height: 100vh;
        padding: 2rem 1rem;
        background: linear-gradient(135deg, #f0fdf4 0%, #dcfce7 100%);
        background-image:
            radial-gradient(at 0% 0%, rgba(99, 102, 241, 0.1) 0px, transparent 50%),
            radial-gradient(at 100% 0%, rgba(168, 85, 247, 0.1) 0px, transparent 50%),
            radial-gradient(at 100% 100%, rgba(59, 130, 246, 0.1) 0px, transparent 50%),
            radial-gradient(at 0% 100%, rgba(236, 72, 153, 0.1) 0px, transparent 50%);
        background-attachment: fixed;
    }

    .glass-card {
        background: var(--glass-bg);
        backdrop-filter: blur(20px);
        -webkit-backdrop-filter: blur(20px);
        border: 1px solid var(--glass-border);
        box-shadow: var(--glass-shadow);
        border-radius: 24px;
        overflow: visible;
        animation: slideUp 0.6s ease-out;
    }

    .card-header-custom {
        background: var(--primary-gradient);
        padding: 2rem;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        position: relative;
        overflow: hidden;
        border-top-left-radius: 24px;
        border-top-right-radius: 24px;
    }

    .card-header-custom::before {
        content: '';
        position: absolute;
        inset: 0;
        background: linear-gradient(45deg, transparent 48%, rgba(255, 255, 255, 0.1) 50%, transparent 52%);
        background-size: 200% 200%;
        animation: shine 10s infinite linear;
    }

    @keyframes shine {
        0% { background-position: 200% 0; }
        100% { background-position: -200% 0; }
    }

    .card-header-title {
        color: white;
        margin: 0;
        font-weight: 700;
        font-size: 1.75rem;
        position: relative;
        z-index: 1;
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .form-label {
        font-weight: 600;
        color: var(--text-primary);
        margin-bottom: 0.5rem;
        font-size: 0.9rem;
    }

    .input-group-text {
        background-color: #f8fafc;
        border: 2px solid #e5e7eb;
        border-right: none;
        border-top-left-radius: 12px !important;
        border-bottom-left-radius: 12px !important;
        color: #64748b;
        transition: border-color 0.25s ease, color 0.25s ease;
    }

    .form-control,
    .form-select {
        border-radius: 12px;
        border: 2px solid #e5e7eb;
        padding: 0.72rem 1rem;
        font-size: 0.95rem;
        transition: border-color 0.25s ease, background-color 0.25s ease;
        background-color: #fff;
        min-height: 48px;
        outline: none !important;
        box-shadow: none !important;
    }

    .form-control.form-control-sm {
        min-height: 36px;
        padding: 0.375rem 0.75rem;
        font-size: 0.875rem;
        border-radius: 10px;
    }

    .input-group > .form-control,
    .input-group > .form-select {
        border-left: none;
    }

    .input-group > .form-control:last-child,
    .input-group > .form-select:last-child {
        border-top-right-radius: 12px !important;
        border-bottom-right-radius: 12px !important;
    }

    .input-group > .form-control.combobox-input {
        border-right: none;
        border-radius: 0 !important;
    }

    .form-control:focus,
    .form-control:focus-visible,
    .form-select:focus,
    .form-select:focus-visible,
    .form-check-input:focus,
    .form-check-input:focus-visible,
    .combobox-toggle:focus,
    .combobox-toggle:focus-visible,
    .btn:focus,
    .btn:focus-visible {
        outline: none !important;
        box-shadow: none !important;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: #6366f1;
    }

    .input-group:focus-within .input-group-text,
    .input-group:focus-within .form-control,
    .input-group:focus-within .combobox-toggle {
        border-color: #6366f1;
    }

    .input-group:focus-within .input-group-text,
    .input-group:focus-within .combobox-toggle {
        color: #4f46e5;
    }

    .input-group:focus-within .combobox-toggle {
        border-left-color: #e0e7ff;
        background-color: #f8fafc;
    }

    :is(.form-control.is-invalid, .was-validated .form-control:invalid) {
        border-color: #dc2626;
    }

    .field-group:has(:is(.form-control.is-invalid, .was-validated .form-control:invalid)) .input-group-text,
    .field-group:has(:is(.form-control.is-invalid, .was-validated .form-control:invalid)) .combobox-toggle {
        border-color: #dc2626;
    }

    .field-group:has(:is(.form-control.is-invalid, .was-validated .form-control:invalid)) .invalid-feedback {
        display: block;
    }

    /* Combobox (typeable input + dropdown suggestions) */
    .combobox-wrapper {
        position: relative;
        z-index: 1;
    }

    .combobox-wrapper.is-open {
        z-index: 1080;
    }

    .combobox-toggle {
        background-color: #fff;
        border: 2px solid #e5e7eb;
        border-left: 1px solid #eef2f7;
        border-top-right-radius: 12px !important;
        border-bottom-right-radius: 12px !important;
        color: #64748b;
        min-width: 44px;
        min-height: 48px;
        padding: 0 0.85rem;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: border-color 0.25s ease, color 0.25s ease, background-color 0.25s ease;
    }

    .combobox-toggle:hover {
        background-color: #eef2ff;
        color: #4f46e5;
    }

    .combobox-toggle i {
        transition: transform 0.2s ease;
        pointer-events: none;
    }

    .combobox-wrapper.is-open .combobox-toggle i {
        transform: rotate(180deg);
    }

    .combobox-menu {
        display: none;
        position: absolute;
        top: calc(100% + 4px);
        left: 0;
        right: 0;
        z-index: 1085;
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 14px;
        max-height: 220px;
        overflow-y: auto;
        padding: 0.35rem;
    }

    .combobox-wrapper.is-open .combobox-menu {
        display: block;
    }

    .combobox-option[hidden] {
        display: none !important;
    }

    .combobox-option {
        padding: 0.6rem 0.9rem;
        border-radius: 10px;
        cursor: pointer;
        font-size: 0.93rem;
        color: var(--text-primary);
        display: flex;
        align-items: center;
        justify-content: space-between;
        transition: background-color 0.15s ease;
    }

    .combobox-option:hover,
    .combobox-option.active {
        background-color: #eef2ff;
        color: #4338ca;
        font-weight: 600;
    }

    .combobox-option.selected-check::after {
        content: '\f00c';
        font-family: 'Font Awesome 6 Free', 'Font Awesome 5 Free';
        font-weight: 900;
        font-size: 0.8rem;
        color: #4f46e5;
    }

    .section-title {
        color: var(--text-secondary);
        font-size: 0.85rem;
        text-transform: uppercase;
        letter-spacing: 0.1em;
        font-weight: 700;
        margin: 2rem 0 1.5rem;
        display: flex;
        align-items: center;
        gap: 1rem;
    }

    .section-title::after {
        content: '';
        flex-grow: 1;
        height: 1px;
        background: #e5e7eb;
    }

    .btn-action {
        border-radius: 12px;
        padding: 0.75rem 1.5rem;
        font-weight: 600;
        transition: all 0.3s ease;
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        border: none;
    }

    .btn-create {
        background: var(--primary-gradient);
        color: white;
        box-shadow: 0 4px 6px -1px rgba(99, 102, 241, 0.3);
    }

    .btn-create:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 15px -3px rgba(99, 102, 241, 0.4);
        color: white;
    }

    .btn-back {
        background: white;
        color: var(--text-primary);
        border: 1px solid #e5e7eb;
    }

    .btn-back:hover {
        background: #f9fafb;
        border-color: #d1d5db;
        transform: translateY(-2px);
    }

    @media (max-width: 480px) {
        .btn-action {
            padding: 0.56rem 1rem;
            font-size: 0.85rem;
            gap: 0.38rem;
            white-space: nowrap;
        }
    }

    @media (max-width: 400px) {
        .main-container {
            padding: 1.25rem 0.75rem;
        }

        .glass-card > .card-body {
            padding: 1.25rem !important;
        }

        .btn-action {
            padding: 0.44rem 0.75rem;
            font-size: 0.77rem;
            border-radius: 10px;
            gap: 0.3rem;
            white-space: nowrap;
        }
    }

    @keyframes slideUp {
        from { opacity: 0; transform: translateY(20px); }
        to { opacity: 1; transform: translateY(0); }
    }

    .upload-box {
        border: 2px dashed #cbd5e1;
        border-radius: 16px;
        padding: 2rem;
        text-align: center;
        transition: all 0.3s ease;
        background: #f8fafc;
        cursor: pointer;
        position: relative;
    }

    .upload-box:hover {
        border-color: #6366f1;
        background: #eef2ff;
    }

    .upload-box input[type="file"] {
        position: absolute;
        inset: 0;
        width: 100%;
        height: 100%;
        opacity: 0;
        cursor: pointer;
        z-index: 2;
    }

    /* Prize Structure Box */
    .prize-dynamic-box {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 1rem;
    }

    /* Organizer Panel */
    .organizer-toggle-card {
        background: #f8fafc;
        border: 1px solid #e2e8f0;
        border-radius: 14px;
        padding: 0.9rem 1.15rem;
    }

    .organizer-toggle-card .form-check-input {
        width: 1.2rem;
        height: 1.2rem;
        margin-top: 0.15rem;
        accent-color: #4f46e5;
        cursor: pointer;
        border: 2px solid #cbd5e1;
        box-shadow: none !important;
        outline: none !important;
    }

    .organizer-toggle-card .form-check-input:checked {
        background-color: #4f46e5;
        border-color: #4f46e5;
    }

    .btn-org-add {
        padding: 0.35rem 0.9rem !important;
        font-size: 0.85rem !important;
        font-weight: 600 !important;
        border: 1.5px solid #4f46e5 !important;
        color: #4f46e5 !important;
        background: #ffffff !important;
        border-radius: 999px !important;
        line-height: 1.3;
    }

    .btn-org-add:hover:not(:disabled) {
        background: #4f46e5 !important;
        color: #ffffff !important;
        transform: translateY(-1px);
    }

    .btn-org-add:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        transform: none !important;
    }

    .btn-org-remove {
        padding: 0.3rem 0.8rem !important;
        font-size: 0.82rem !important;
        font-weight: 600 !important;
        border: 1.5px solid #dc2626 !important;
        color: #dc2626 !important;
        background: #ffffff !important;
        border-radius: 999px !important;
        line-height: 1.3;
    }

    .btn-org-remove:hover {
        background: #dc2626 !important;
        color: #ffffff !important;
    }

    .organizer-card {
        background: #ffffff;
        border: 1px solid #e2e8f0;
        border-radius: 16px;
        padding: 1.1rem 1.25rem;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.04);
    }

    .organizer-avatar-preview {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        object-fit: cover;
        border: 2px solid #e2e8f0;
        background: #f1f5f9;
        flex-shrink: 0;
    }

    .organizer-avatar-placeholder {
        width: 60px;
        height: 60px;
        border-radius: 50%;
        border: 2px dashed #cbd5e1;
        background: #f8fafc;
        color: #94a3b8;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.25rem;
        flex-shrink: 0;
    }

    .organizer-avatar-box {
        position: relative;
        width: 60px;
        height: 60px;
        flex-shrink: 0;
    }

    .btn-clear-media {
        position: absolute;
        top: 8px;
        right: 8px;
        z-index: 5;
        width: 28px;
        height: 28px;
        border-radius: 50%;
        border: none;
        background: rgba(220, 38, 38, 0.92);
        color: #ffffff;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 0.8rem;
        line-height: 1;
        box-shadow: 0 2px 8px rgba(15, 23, 42, 0.22);
        cursor: pointer;
        transition: transform 0.15s ease, background-color 0.15s ease;
    }

    .btn-clear-media:hover {
        background: #b91c1c;
        transform: scale(1.06);
    }

    .btn-clear-media.btn-clear-org-x {
        top: -4px;
        right: -4px;
        width: 22px;
        height: 22px;
        font-size: 0.7rem;
    }

    .crop-stage-wrap {
        max-height: 55vh;
        min-height: 260px;
        background: #0f172a;
        border-radius: 14px;
        overflow: hidden;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .crop-stage-wrap img {
        max-width: 100%;
        max-height: 55vh;
        display: block;
    }

    .crop-toolbar-btn {
        padding: 0.35rem 0.75rem !important;
        font-size: 0.82rem !important;
        border-radius: 999px !important;
        border: 1.5px solid #cbd5e1 !important;
        background: #ffffff !important;
        color: #334155 !important;
        font-weight: 600 !important;
    }

    .crop-toolbar-btn.active,
    .crop-toolbar-btn:hover {
        border-color: #4f46e5 !important;
        background: #eef2ff !important;
        color: #4338ca !important;
    }
</style>

<!-- Basic Info Section -->
<div class="section-title">
    <i class="fas fa-info-circle"></i> Basic Information
</div>

<div class="row g-4">
    <div class="col-md-5 field-group">
        <label class="form-label" for="tournamentName">Tournament Name <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text rounded-start-4">
                <i class="fas fa-signature"></i>
            </span>
            <input type="text" class="form-control" id="tournamentName" name="tournament_name"
                value="<?= htmlspecialchars($form['tournament_name']) ?>" required
                placeholder="e.g. Premier League <?= date('Y') ?>">
        </div>
        <div class="invalid-feedback">Please provide a tournament name.</div>
    </div>
    <div class="col-md-3 field-group">
        <label class="form-label" for="tournamentYear">Tournament Year <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text rounded-start-4">
                <i class="fas fa-calendar"></i>
            </span>
            <input type="text" class="form-control" id="tournamentYear" name="tournament_year"
                inputmode="numeric" maxlength="4" pattern="19\d{2}|20\d{2}|2100"
                autocomplete="off" autocorrect="off" autocapitalize="none" spellcheck="false" enterkeyhint="next"
                value="<?= htmlspecialchars((string) $form['tournament_year']) ?>" required
                placeholder="<?= date('Y') ?>">
        </div>
        <div class="invalid-feedback">Please enter a valid 4-digit year (1900–2100).</div>
    </div>
    <div class="col-md-4 field-group">
        <label class="form-label" for="tournamentVenue">Venue <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text rounded-start-4">
                <i class="fas fa-map-marker-alt"></i>
            </span>
            <input type="text" class="form-control" id="tournamentVenue" name="venue"
                value="<?= htmlspecialchars($form['venue']) ?>" required
                placeholder="e.g. City Stadium">
        </div>
        <div class="invalid-feedback">Please provide a venue.</div>
    </div>
</div>

<!-- Schedule Section -->
<div class="section-title">
    <i class="fas fa-calendar-alt"></i> Schedule
</div>

<div class="row g-4">
    <div class="col-md-6 field-group">
        <label class="form-label" for="startDate">Start Date <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text rounded-start-4">
                <i class="fas fa-hourglass-start"></i>
            </span>
            <input type="date" class="form-control" id="startDate" name="start_date"
                value="<?= htmlspecialchars($form['start_date']) ?>" required>
        </div>
        <div class="invalid-feedback">Please select a start date.</div>
    </div>
    <div class="col-md-6 field-group">
        <label class="form-label" for="endDate">End Date <span class="text-danger">*</span></label>
        <div class="input-group">
            <span class="input-group-text rounded-start-4">
                <i class="fas fa-hourglass-end"></i>
            </span>
            <input type="date" class="form-control" id="endDate" name="end_date"
                value="<?= htmlspecialchars($form['end_date']) ?>" required>
        </div>
        <div class="invalid-feedback">Please select an end date.</div>
    </div>
</div>

<!-- Format Configuration -->
<div class="section-title">
    <i class="fas fa-cogs"></i> Configuration
</div>

<div class="row g-4">
    <!-- Format Combobox -->
    <div class="col-md-4 field-group">
        <label class="form-label" for="formatInput">Format <span class="text-danger">*</span></label>
        <div class="combobox-wrapper" data-combobox="format">
            <div class="input-group">
                <span class="input-group-text">
                    <i class="fas fa-list-ul"></i>
                </span>
                <input type="text" class="form-control combobox-input" id="formatInput" name="format"
                    value="<?= htmlspecialchars($form['format']) ?>"
                    placeholder="Select or type format"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="formatMenu"
                    required>
                <button type="button" class="combobox-toggle"
                    aria-label="Show format suggestions"
                    aria-expanded="false"
                    aria-controls="formatMenu">
                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
            <div class="invalid-feedback">Please select or enter a tournament format.</div>
            <ul class="combobox-menu list-unstyled mb-0 shadow-lg" id="formatMenu" role="listbox" hidden>
                <?php foreach (TOURNAMENT_FORMAT_OPTIONS as $opt): ?>
                    <li role="option" class="combobox-option" data-value="<?= htmlspecialchars($opt) ?>"
                        data-label="<?= htmlspecialchars($opt) ?>" tabindex="-1">
                        <span><?= htmlspecialchars($opt) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- Overs Combobox -->
    <div class="col-md-4 field-group">
        <label class="form-label" for="oversInput">Overs <span class="text-danger">*</span></label>
        <div class="combobox-wrapper" data-combobox="overs">
            <div class="input-group">
                <span class="input-group-text">
                    <i class="fas fa-bowling-ball"></i>
                </span>
                <input type="text" class="form-control combobox-input" id="oversInput" name="overs"
                    value="<?= htmlspecialchars((string) $form['overs']) ?>"
                    placeholder="Select or type overs (e.g. 12)"
                    inputmode="numeric"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="oversMenu"
                    required>
                <button type="button" class="combobox-toggle"
                    aria-label="Show overs suggestions"
                    aria-expanded="false"
                    aria-controls="oversMenu">
                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
            <div class="invalid-feedback">Please enter a valid number of overs (1–500).</div>
            <ul class="combobox-menu list-unstyled mb-0 shadow-lg" id="oversMenu" role="listbox" hidden>
                <?php foreach (TOURNAMENT_OVER_OPTIONS as $opt): ?>
                    <li role="option" class="combobox-option" data-value="<?= $opt ?>"
                        data-label="<?= $opt ?> Overs" tabindex="-1">
                        <span><?= $opt ?> Overs</span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>

    <!-- Ground Type Combobox -->
    <div class="col-md-4 field-group">
        <label class="form-label" for="groundTypeInput">Ground Type</label>
        <div class="combobox-wrapper" data-combobox="ground_type">
            <div class="input-group">
                <span class="input-group-text">
                    <i class="fas fa-leaf"></i>
                </span>
                <input type="text" class="form-control combobox-input" id="groundTypeInput" name="ground_type"
                    value="<?= htmlspecialchars($form['ground_type']) ?>"
                    placeholder="Select or type ground type"
                    autocomplete="off"
                    role="combobox"
                    aria-autocomplete="list"
                    aria-expanded="false"
                    aria-controls="groundTypeMenu">
                <button type="button" class="combobox-toggle"
                    aria-label="Show ground type suggestions"
                    aria-expanded="false"
                    aria-controls="groundTypeMenu">
                    <i class="fas fa-chevron-down" aria-hidden="true"></i>
                </button>
            </div>
            <ul class="combobox-menu list-unstyled mb-0 shadow-lg" id="groundTypeMenu" role="listbox" hidden>
                <?php foreach (TOURNAMENT_GROUND_OPTIONS as $opt): ?>
                    <li role="option" class="combobox-option" data-value="<?= htmlspecialchars($opt) ?>"
                        data-label="<?= htmlspecialchars($opt) ?>" tabindex="-1">
                        <span><?= htmlspecialchars($opt) ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </div>
    </div>
</div>

<!-- Details & Assets -->
<div class="section-title">
    <i class="fas fa-coins"></i> Details &amp; Assets
</div>

<div class="row g-4">
    <div class="col-md-6">
        <div class="row g-4">
            <div class="col-12 field-group">
                <label class="form-label" for="prizeCount">How many prizes?</label>
                <div class="input-group">
                    <span class="input-group-text rounded-start-4">
                        <i class="fas fa-award"></i>
                    </span>
                    <input type="number" class="form-control" id="prizeCount" name="prize_count"
                        min="0" max="<?= MAX_TOURNAMENT_PRIZES ?>" step="1" inputmode="numeric"
                        value="<?= $prizeCount > 0 ? $prizeCount : '' ?>"
                        placeholder="e.g. 3 (leave blank or 0 for none)">
                </div>
                <small class="text-muted d-block mt-1">Enter between 0 and <?= MAX_TOURNAMENT_PRIZES ?> prizes to generate amount inputs.</small>
                <div class="invalid-feedback">Please enter a whole number between 0 and <?= MAX_TOURNAMENT_PRIZES ?>.</div>
            </div>

            <div class="col-12 <?= $prizeCount > 0 ? '' : 'd-none' ?>" id="prizeDynamicWrapper">
                <div class="prize-dynamic-box">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="fw-bold small text-uppercase text-secondary">Prize Structure</span>
                        <span class="badge bg-primary-subtle text-primary rounded-pill px-3 py-1" id="prizeTotalBadge">Total: ₹0</span>
                    </div>
                    <div class="row g-3" id="prizeInputsContainer">
                        <?php for ($i = 0; $i < $prizeCount; $i++):
                            $pos = $i + 1;
                            $ord = ordinalLabel($pos);
                            $val = $prizeAmounts[$i] ?? '';
                            if ($val !== '' && is_numeric($val)) {
                                $val = rtrim(rtrim(number_format((float) $val, 2, '.', ''), '0'), '.');
                            }
                        ?>
                            <div class="col-12 field-group prize-row">
                                <label class="form-label small mb-1" for="prizeAmount<?= $pos ?>"><?= $ord ?> Prize Amount (₹) <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <span class="input-group-text rounded-start-4">
                                        <i class="fas fa-trophy"></i>
                                    </span>
                                    <input type="number" class="form-control prize-amount-input"
                                        id="prizeAmount<?= $pos ?>" name="prize_amounts[]"
                                        min="0" step="0.01" inputmode="decimal"
                                        value="<?= htmlspecialchars((string) $val) ?>"
                                        placeholder="Enter <?= $ord ?> prize amount" required>
                                </div>
                                <div class="invalid-feedback">Please enter a valid <?= $ord ?> prize amount.</div>
                            </div>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <div class="col-12 field-group">
                <label class="form-label" for="entryFee">Entry Fee (₹)</label>
                <div class="input-group">
                    <span class="input-group-text rounded-start-4">
                        <i class="fas fa-ticket-alt"></i>
                    </span>
                    <input type="number" class="form-control" id="entryFee" name="entry_fee"
                        placeholder="500" min="0" step="0.01"
                        value="<?= htmlspecialchars((string) ($form['entry_fee'] ?? '')) ?>">
                </div>
            </div>

            <div class="col-12 field-group">
                <label class="form-label" for="maxTeams">Max Teams <span class="text-danger">*</span></label>
                <div class="input-group">
                    <span class="input-group-text rounded-start-4">
                        <i class="fas fa-users"></i>
                    </span>
                    <input type="number" class="form-control" id="maxTeams" name="max_teams"
                        min="2" max="16" value="<?= htmlspecialchars((string) $form['max_teams']) ?>" required>
                </div>
                <div class="invalid-feedback">Max teams must be between 2 and 16.</div>
            </div>
        </div>
    </div>

    <div class="col-md-6">
        <label class="form-label" for="tournamentLogo">Tournament Logo</label>
        <input type="hidden" name="remove_tournament_logo" id="removeTournamentLogoFlag"
            value="<?= !empty($form['remove_tournament_logo']) ? '1' : '0' ?>">
        <div class="upload-box mb-3 d-flex flex-column justify-content-center align-items-center" style="height: 160px;">
            <input type="file" name="tournament_logo" id="tournamentLogo"
                accept="image/jpeg,image/png,image/gif,image/webp,image/jfif,image/bmp">
            <button type="button" id="clearLogoBtn"
                class="btn-clear-media <?= $logoPreviewSrc ? '' : 'd-none' ?>"
                title="Cancel / remove logo" aria-label="Remove logo">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
            <div class="text-center <?= $logoPreviewSrc ? 'd-none' : '' ?>" id="uploadPlaceholder">
                <i class="fas fa-image text-muted fs-2 mb-2"></i>
                <h6 class="fw-bold mb-1"><?= $isEdit ? 'Replace Logo' : 'Upload Logo' ?></h6>
                <small class="text-muted d-block small">PNG, JPG, WEBP (Max 2MB) • Crop before save</small>
            </div>
            <div id="logoPreview" class="<?= $logoPreviewSrc ? '' : 'd-none' ?> w-100 h-100 text-center"
                data-saved-src="<?= htmlspecialchars($logoPreviewSrc) ?>">
                <img src="<?= htmlspecialchars($logoPreviewSrc) ?>" alt="Tournament logo preview"
                    class="h-100 rounded-3 shadow-sm object-fit-contain">
            </div>
        </div>

        <label class="form-label" for="tournamentBanner">Tournament Banner</label>
        <input type="hidden" name="remove_tournament_banner" id="removeTournamentBannerFlag"
            value="<?= !empty($form['remove_tournament_banner']) ? '1' : '0' ?>">
        <div class="upload-box d-flex flex-column justify-content-center align-items-center" style="height: 160px;">
            <input type="file" name="tournament_banner" id="tournamentBanner"
                accept="image/jpeg,image/png,image/gif,image/webp,image/jfif,image/bmp">
            <button type="button" id="clearBannerBtn"
                class="btn-clear-media <?= $bannerPreviewSrc ? '' : 'd-none' ?>"
                title="Cancel / remove banner" aria-label="Remove banner">
                <i class="fas fa-times" aria-hidden="true"></i>
            </button>
            <div class="text-center <?= $bannerPreviewSrc ? 'd-none' : '' ?>" id="bannerPlaceholder">
                <i class="fas fa-panorama text-muted fs-2 mb-2"></i>
                <h6 class="fw-bold mb-1"><?= $isEdit ? 'Replace Banner' : 'Upload Banner' ?></h6>
                <small class="text-muted d-block small">Recommended: 1200x400 (Max 5MB) • Crop before save</small>
            </div>
            <div id="bannerPreview" class="<?= $bannerPreviewSrc ? '' : 'd-none' ?> w-100 h-100 text-center"
                data-saved-src="<?= htmlspecialchars($bannerPreviewSrc) ?>">
                <img src="<?= htmlspecialchars($bannerPreviewSrc) ?>" alt="Tournament banner preview"
                    class="h-100 rounded-3 shadow-sm object-fit-cover w-100">
            </div>
        </div>
    </div>
</div>

<!-- Description -->
<div class="row mt-4">
    <div class="col-12 field-group">
        <div class="d-flex justify-content-between align-items-center mb-1">
            <label class="form-label mb-0" for="tournamentDescription">Description</label>
            <small class="text-muted">Pre-filled with default description (editable)</small>
        </div>
        <textarea class="form-control" id="tournamentDescription" name="description" rows="3"
            placeholder="Enter tournament details..."><?= htmlspecialchars($form['description']) ?></textarea>
    </div>
</div>

<!-- Organizer Details -->
<div class="section-title">
    <i class="fas fa-user-tie"></i> Organizer Details
</div>

<div class="organizer-toggle-card mb-3">
    <div class="form-check m-0">
        <input class="form-check-input" type="checkbox" id="addOrganizerCheckbox" name="add_organizer_details" value="1"
            aria-expanded="<?= $organizersEnabled ? 'true' : 'false' ?>"
            aria-controls="organizerDetailsPanel"
            <?= $organizersEnabled ? 'checked' : '' ?>>
        <label class="form-check-label fw-semibold ms-1" for="addOrganizerCheckbox">
            Add Organizer Details
        </label>
    </div>
</div>

<div id="organizerDetailsPanel" class="<?= $organizersEnabled ? '' : 'd-none' ?>">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <span class="badge bg-indigo-subtle text-primary bg-primary-subtle rounded-pill px-3 py-2 fw-semibold" id="organizerCountBadge">
                <?= count($organizers) ?> / <?= MAX_TOURNAMENT_ORGANIZERS ?> Organizers
            </span>
        </div>
        <button type="button" class="btn btn-sm btn-outline-primary btn-org-add rounded-pill px-3 fw-semibold" id="addOrganizerBtn"
            <?= count($organizers) >= MAX_TOURNAMENT_ORGANIZERS ? 'disabled' : '' ?>>
            <i class="fas fa-plus me-1"></i> Add Organizer
        </button>
    </div>

    <div id="organizerList" class="d-flex flex-column gap-3">
        <?php foreach ($organizers as $idx => $org):
            $orgNum = $idx + 1;
            $existingId = (int) ($org['id'] ?? $org['existing_id'] ?? 0);
            $orgName = $org['organizer_name'] ?? '';
            $orgMobile = $org['mobile_number'] ?? '';
            $orgImgSrc = resolveTournamentMediaUrl(
                $org['profile_image'] ?? null,
                $org['profile_image_public_id'] ?? null,
                $org['profile_image_url'] ?? null
            );
            $disabledAttr = $organizersEnabled ? '' : 'disabled';
        ?>
            <div class="organizer-card" data-organizer-row>
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h6 class="fw-bold mb-0 text-dark organizer-row-title">Organizer #<?= $orgNum ?></h6>
                    <button type="button" class="btn btn-sm btn-outline-danger btn-org-remove rounded-pill px-3 remove-organizer-btn">
                        <i class="fas fa-trash-alt me-1"></i> Remove
                    </button>
                </div>

                <input type="hidden" name="organizer_existing_id[]" value="<?= $existingId ?>" <?= $disabledAttr ?>>
                <input type="hidden" name="organizer_remove_image[]" value="<?= !empty($org['remove_existing_image']) ? '1' : '0' ?>" class="organizer-remove-img-flag" <?= $disabledAttr ?>>

                <div class="row g-3 align-items-start">
                    <div class="col-md-4">
                        <label class="form-label small" for="orgImage<?= $orgNum ?>">Organizer Profile Image</label>
                        <div class="d-flex align-items-center gap-3">
                            <div class="organizer-avatar-box">
                                <img src="<?= htmlspecialchars($orgImgSrc) ?>" alt="Organizer profile preview"
                                    class="organizer-avatar-preview <?= $orgImgSrc ? '' : 'd-none' ?>"
                                    data-saved-src="<?= htmlspecialchars($orgImgSrc) ?>">
                                <div class="organizer-avatar-placeholder <?= $orgImgSrc ? 'd-none' : '' ?>">
                                    <i class="fas fa-user" aria-hidden="true"></i>
                                </div>
                                <button type="button"
                                    class="btn-clear-media btn-clear-org-x clear-org-photo-btn <?= $orgImgSrc ? '' : 'd-none' ?>"
                                    title="Cancel / remove photo" aria-label="Remove organizer photo">
                                    <i class="fas fa-times" aria-hidden="true"></i>
                                </button>
                            </div>
                            <div class="flex-grow-1">
                                <input type="file" class="form-control form-control-sm organizer-image-input"
                                    id="orgImage<?= $orgNum ?>" name="organizer_images[]"
                                    accept="image/jpeg,image/png,image/gif,image/webp,image/jfif,image/bmp" <?= $disabledAttr ?>>
                            </div>
                        </div>
                    </div>

                    <div class="col-md-4 field-group">
                        <label class="form-label small" for="orgName<?= $orgNum ?>">Organizer Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control organizer-name-input"
                            id="orgName<?= $orgNum ?>" name="organizer_names[]"
                            value="<?= htmlspecialchars($orgName) ?>" maxlength="150"
                            placeholder="Enter organizer name" required <?= $disabledAttr ?>>
                        <div class="invalid-feedback">Please enter organizer name.</div>
                    </div>

                    <div class="col-md-4 field-group">
                        <label class="form-label small" for="orgMobile<?= $orgNum ?>">Mobile Number <span class="text-danger">*</span></label>
                        <input type="tel" class="form-control organizer-mobile-input"
                            id="orgMobile<?= $orgNum ?>" name="organizer_mobiles[]"
                            value="<?= htmlspecialchars($orgMobile) ?>"
                            inputmode="tel" maxlength="20" pattern="\+?[0-9\s\-]{10,19}"
                            placeholder="e.g. 9876543210" required <?= $disabledAttr ?>>
                        <div class="invalid-feedback">Please enter a valid 10–15 digit mobile number.</div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <div id="organizerLimitNote" class="small text-muted mt-2 <?= count($organizers) >= MAX_TOURNAMENT_ORGANIZERS ? '' : 'd-none' ?>">
        Maximum of <?= MAX_TOURNAMENT_ORGANIZERS ?> organizers reached.
    </div>
</div>

<!-- Shared Image Cropper Modal -->
<div class="modal fade" id="tournamentImageCropModal" tabindex="-1" aria-labelledby="tournamentCropModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-0 py-3 px-4" style="background: var(--primary-gradient); color: #ffffff;">
                <h5 class="modal-title fw-bold" id="tournamentCropModalLabel">
                    <i class="fas fa-crop-alt me-2"></i>Crop Image
                </h5>
                <button type="button" class="btn-close btn-close-white" id="cropModalCloseBtn" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div class="d-flex flex-wrap gap-2" id="cropAspectControls">
                        <button type="button" class="crop-toolbar-btn" data-aspect="1">1:1 Square</button>
                        <button type="button" class="crop-toolbar-btn" data-aspect="3">3:1 Banner</button>
                        <button type="button" class="crop-toolbar-btn" data-aspect="1.7778">16:9 Wide</button>
                        <button type="button" class="crop-toolbar-btn" data-aspect="free">Free</button>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="crop-toolbar-btn" id="cropRotateLeftBtn" title="Rotate left 90°">
                            <i class="fas fa-undo"></i>
                        </button>
                        <button type="button" class="crop-toolbar-btn" id="cropRotateRightBtn" title="Rotate right 90°">
                            <i class="fas fa-redo"></i>
                        </button>
                        <button type="button" class="crop-toolbar-btn" id="cropResetBtn" title="Reset crop">
                            <i class="fas fa-sync-alt"></i> Reset
                        </button>
                    </div>
                </div>
                <div class="crop-stage-wrap">
                    <img id="tournamentCropImage" src="" alt="Crop target">
                </div>
            </div>
            <div class="modal-footer border-0 px-4 pb-4 pt-0">
                <button type="button" class="btn btn-light rounded-pill px-4 fw-semibold" id="cropCancelBtn" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary rounded-pill px-4 fw-semibold" id="cropApplyBtn">
                    <i class="fas fa-check me-1"></i>Crop &amp; Use Image
                </button>
            </div>
        </div>
    </div>
</div>

<?php
$tournamentFormJsPath = __DIR__ . '/../assets/js/tournament_form.js';
if (is_file($tournamentFormJsPath)):
?>
<script>
<?php readfile($tournamentFormJsPath); ?>
</script>
<?php endif; ?>

