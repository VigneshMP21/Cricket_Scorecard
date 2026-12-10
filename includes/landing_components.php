<?php
// includes/landing_components.php
// Modular, accessible UI sections for the CPT League landing page.

function cpt_l_icon(string $name, string $class = '', int $size = 20): string
{
    $paths = [
        'arrow-right' => '<path d="M5 12h14"/><path d="m12 5 7 7-7 7"/>',
        'arrow-up' => '<path d="m5 12 7-7 7 7"/><path d="M12 19V5"/>',
        'menu' => '<line x1="4" x2="20" y1="12" y2="12"/><line x1="4" x2="20" y1="6" y2="6"/><line x1="4" x2="20" y1="18" y2="18"/>',
        'x' => '<path d="M18 6 6 18"/><path d="m6 6 12 12"/>',
        'play' => '<polygon points="6 3 20 12 6 21 6 3"/>',
        'trophy' => '<path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6"/><path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18"/><path d="M4 22h16"/><path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22"/><path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22"/><path d="M18 2H6v7a6 6 0 0 0 12 0V2Z"/>',
        'users' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M22 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/>',
        'user' => '<path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/>',
        'user-plus' => '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><line x1="19" x2="19" y1="8" y2="14"/><line x1="22" x2="16" y1="11" y2="11"/>',
        'shield' => '<path d="M20 13c0 5-3.5 7.5-7.66 8.95a1 1 0 0 1-.67-.01C7.5 20.5 4 18 4 13V6a1 1 0 0 1 1-1c2 0 4.5-1.2 6.24-2.72a1.17 1.17 0 0 1 1.52 0C14.51 3.81 17 5 19 5a1 1 0 0 1 1 1z"/>',
        'calendar' => '<path d="M8 2v4"/><path d="M16 2v4"/><rect width="18" height="18" x="3" y="4" rx="2"/><path d="M3 10h18"/>',
        'map-pin' => '<path d="M20 10c0 4.993-5.539 10.193-7.399 11.799a1 1 0 0 1-1.202 0C9.539 20.193 4 14.993 4 10a8 8 0 0 1 16 0"/><circle cx="12" cy="10" r="3"/>',
        'mail' => '<rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/>',
        'phone' => '<path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"/>',
        'send' => '<path d="m22 2-7 20-4-9-9-4Z"/><path d="M22 2 11 13"/>',
        'activity' => '<path d="M22 12h-2.48a2 2 0 0 0-1.93 1.46l-2.35 8.36a.25.25 0 0 1-.48 0L9.24 2.18a.25.25 0 0 0-.48 0l-2.35 8.36A2 2 0 0 1 4.49 12H2"/>',
        'log-in' => '<path d="M15 3h4a2 2 0 0 1 2 2v14a2 2 0 0 1-2 2h-4"/><polyline points="10 17 15 12 10 7"/><line x1="15" x2="3" y1="12" y2="12"/>',
        'instagram' => '<rect width="20" height="20" x="2" y="2" rx="5" ry="5"/><path d="M16 11.37A4 4 0 1 1 12.63 8 4 4 0 0 1 16 11.37z"/><line x1="17.5" x2="17.51" y1="6.5" y2="6.5"/>',
        'linkedin' => '<path d="M16 8a6 6 0 0 1 6 6v7h-4v-7a2 2 0 0 0-2-2 2 2 0 0 0-2 2v7h-4v-7a6 6 0 0 1 6-6z"/><rect width="4" height="12" x="2" y="9"/><circle cx="4" cy="4" r="2"/>',
        'github' => '<path d="M15 22v-4a4.8 4.8 0 0 0-1-3.5c3 0 6-2 6-5.5.08-1.25-.27-2.48-1-3.5.28-1.15.28-2.35 0-3.5 0 0-1 0-3 1.5-2.64-.5-5.36-.5-8 0C6 2 5 2 5 2c-.3 1.15-.3 2.35 0 3.5A5.403 5.403 0 0 0 4 9c0 3.5 3 5.5 6 5.5-.39.49-.68 1.05-.85 1.65-.17.6-.22 1.23-.15 1.85v4"/><path d="M9 18c-4.51 2-5-2-7-2"/>',
    ];
    $inner = $paths[$name] ?? '';
    $cls = $class !== '' ? ' class="' . htmlspecialchars($class, ENT_QUOTES, 'UTF-8') . '"' : '';
    return '<svg xmlns="http://www.w3.org/2000/svg" width="' . $size . '" height="' . $size . '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"' . $cls . '>' . $inner . '</svg>';
}

function cpt_e(?string $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function cpt_render_landing_nav(string $prefix, array $sectionFlags): void
{
    $navItems = [
        ['href' => '#hero', 'label' => 'Home', 'active' => true],
        ['href' => '#live-matches', 'label' => 'Live Matches', 'active' => false],
    ];
    if (!empty($sectionFlags['tournaments'])) {
        $navItems[] = ['href' => '#tournaments', 'label' => 'Tournaments', 'active' => false];
    }
    if (!empty($sectionFlags['teams'])) {
        $navItems[] = ['href' => '#teams', 'label' => 'Teams', 'active' => false];
    }
    if (!empty($sectionFlags['players'])) {
        $navItems[] = ['href' => '#players', 'label' => 'Players', 'active' => false];
    }
    $navItems[] = ['href' => '#contact', 'label' => 'Contact', 'active' => false];
    ?>
    <header class="cpt-nav-header" id="siteHeader">
        <div class="cpt-container cpt-nav-inner">
            <a href="#hero" class="cpt-brand-link" aria-label="CPT League Home">
                <img
                    src="<?= cpt_e($prefix . 'assets/images/logo.jpg') ?>"
                    alt="CPT League Logo"
                    width="44"
                    height="44"
                    class="cpt-nav-logo"
                    onerror="if(!this.dataset.fb){this.dataset.fb='1';this.src='https://res.cloudinary.com/dffnuolqw/image/upload/v1776484189/logo_jhar6d.jpg';}">
                <span class="cpt-nav-wordmark">
                    <span class="cpt-nav-title">CPT LEAGUE</span>
                    <span class="cpt-nav-sub">Cricket Portal</span>
                </span>
            </a>

            <nav aria-label="Primary">
                <ul class="cpt-nav-links">
                    <?php foreach ($navItems as $item): ?>
                        <li>
                            <a href="<?= cpt_e($item['href']) ?>" class="cpt-nav-link<?= $item['active'] ? ' is-active' : '' ?>"<?= $item['active'] ? ' aria-current="page"' : '' ?>>
                                <?= cpt_e($item['label']) ?>
                            </a>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </nav>

            <div class="cpt-nav-actions">
                <a href="<?= cpt_e($prefix . 'login/login.php') ?>" class="cpt-nav-login">
                    <?= cpt_l_icon('log-in', '', 16) ?>
                    <span>Login</span>
                </a>
                <a href="<?= cpt_e($prefix . 'login/register.php') ?>" class="cpt-nav-join">
                    <span>Join League</span>
                    <?= cpt_l_icon('arrow-right', '', 16) ?>
                </a>
            </div>

            <button
                type="button"
                id="mobileMenuOpen"
                class="cpt-menu-toggle"
                aria-label="Open navigation menu"
                aria-expanded="false"
                aria-controls="mobileNavDrawer">
                <?= cpt_l_icon('menu', '', 22) ?>
            </button>
        </div>
    </header>

    <dialog id="mobileNavDrawer" class="cpt-mobile-drawer" aria-label="Mobile Navigation">
        <div class="cpt-drawer-head">
            <span class="cpt-nav-title">CPT LEAGUE</span>
            <button type="button" id="mobileMenuClose" class="cpt-drawer-close" aria-label="Close navigation menu" autofocus>
                <?= cpt_l_icon('x', '', 20) ?>
            </button>
        </div>
        <nav class="cpt-drawer-nav" aria-label="Mobile Primary">
            <?php foreach ($navItems as $item): ?>
                <a href="<?= cpt_e($item['href']) ?>" class="cpt-drawer-link">
                    <span><?= cpt_e($item['label']) ?></span>
                    <?= cpt_l_icon('arrow-right', '', 16) ?>
                </a>
            <?php endforeach; ?>
        </nav>
        <div class="cpt-drawer-actions">
            <a href="<?= cpt_e($prefix . 'login/login.php') ?>" class="cpt-nav-login" style="justify-content: center;">
                <?= cpt_l_icon('log-in', '', 16) ?>
                <span>Login</span>
            </a>
            <a href="<?= cpt_e($prefix . 'login/register.php') ?>" class="cpt-nav-join" style="justify-content: center;">
                <span>Join League</span>
                <?= cpt_l_icon('arrow-right', '', 16) ?>
            </a>
        </div>
    </dialog>
    <?php
}

function cpt_render_landing_hero(string $prefix, array $stats = []): void
{
    $statItems = [
        ['key' => 'tournaments', 'label' => 'Tournaments', 'count' => (int) ($stats['tournaments'] ?? 0), 'icon' => 'trophy'],
        ['key' => 'teams', 'label' => 'Teams', 'count' => (int) ($stats['teams'] ?? 0), 'icon' => 'shield'],
        ['key' => 'players', 'label' => 'Players', 'count' => (int) ($stats['players'] ?? 0), 'icon' => 'users'],
        ['key' => 'matches', 'label' => 'Matches', 'count' => (int) ($stats['matches'] ?? 0), 'icon' => 'activity'],
    ];
    ?>
    <section id="hero" class="cpt-hero" aria-label="CPT League Hero">
        <!-- Layer 1: Full-Bleed Photorealistic Night Stadium -->
        <div class="cpt-hero-stadium-layer" aria-hidden="true">
            <picture>
                <source
                    type="image/webp"
                    srcset="<?= cpt_e($prefix . 'assets/images/hero-stadium-night-960.webp') ?> 960w, <?= cpt_e($prefix . 'assets/images/hero-stadium-night.webp') ?> 1920w"
                    sizes="100vw">
                <img
                    src="<?= cpt_e($prefix . 'assets/images/hero-stadium-night.jpg') ?>"
                    alt=""
                    width="1920"
                    height="1080"
                    class="cpt-hero-stadium-img"
                    fetchpriority="high"
                    decoding="async"
                    onerror="if(!this.dataset.fb){this.dataset.fb='1';this.src='<?= cpt_e($prefix . 'assets/images/auth-stadium.jpg') ?>';}">
            </picture>
        </div>

        <!-- Layer 2: Cinematic Stadium Floodlights, Volumetric Glow & Readability Scrims -->
        <div class="cpt-hero-scrim-layer" aria-hidden="true">
            <div class="cpt-hero-floodlight-glow"></div>
            <div class="cpt-hero-pitch-lines"></div>
        </div>

        <!-- Layer 3: Photorealistic CPT League Batsman Cutout -->
        <div class="cpt-hero-athlete-layer" aria-hidden="true">
            <div class="cpt-hero-athlete-shadow"></div>
            <picture>
                <source
                    type="image/webp"
                    srcset="<?= cpt_e($prefix . 'assets/images/hero-batsman-480.webp') ?> 480w, <?= cpt_e($prefix . 'assets/images/hero-batsman.webp') ?> 687w"
                    sizes="(max-width: 767px) 78vw, 38vw">
                <img
                    src="<?= cpt_e($prefix . 'assets/images/hero-batsman.webp') ?>"
                    alt="CPT League batsman playing a cover drive under night stadium floodlights"
                    width="687"
                    height="1080"
                    class="cpt-hero-athlete-img"
                    fetchpriority="high"
                    decoding="async">
            </picture>
        </div>

        <!-- Layer 4: Full-Hero Interactive Three.js 3D Cricket Ball & Atmospheric Particles -->
        <canvas id="hero3dCanvas" class="cpt-hero-webgl-canvas" aria-hidden="true"></canvas>

        <!-- Layer 5: Foreground Accessible HTML Editorial Content -->
        <div class="cpt-container cpt-hero-content-wrap">
            <div class="cpt-hero-copy">
                <div class="cpt-eyebrow" data-hero-stagger>
                    <span class="cpt-eyebrow-line" aria-hidden="true"></span>
                    <span>THE OFFICIAL HOME OF CPT LEAGUE</span>
                </div>

                <h1 class="cpt-hero-h1">
                    <span class="cpt-line-mask"><span class="cpt-line-inner" data-hero-line>THE GAME.</span></span>
                    <span class="cpt-line-mask"><span class="cpt-line-inner" data-hero-line>THE GLORY.</span></span>
                    <span class="cpt-line-mask"><span class="cpt-line-inner cpt-gold" data-hero-line>THE LEAGUE.</span></span>
                </h1>

                <p class="cpt-hero-desc" data-hero-stagger>
                    Every ball. Every run. Every victory. Experience the passion of cricket with live scores, competitive tournaments, and unforgettable moments.
                </p>

                <div class="cpt-hero-ctas" data-hero-stagger>
                    <a href="<?= cpt_e($prefix . 'audience/audience_dashboard.php') ?>" class="cpt-btn-hero-primary" data-magnetic>
                        <span class="cpt-btn-sheen" aria-hidden="true"></span>
                        <?= cpt_l_icon('play', '', 16) ?>
                        <span>WATCH LIVE MATCHES</span>
                    </a>
                    <a href="<?= cpt_e($prefix . 'login/register.php') ?>" class="cpt-btn-hero-secondary" data-magnetic>
                        <span>JOIN THE LEAGUE</span>
                        <?= cpt_l_icon('arrow-right', '', 16) ?>
                    </a>
                </div>
            </div>
        </div>

        <!-- Layer 6: Integrated Bottom Horizontal League Statistics Strip -->
        <div id="stats" class="cpt-hero-stats-bar" aria-label="League Statistics">
            <div class="cpt-container">
                <div class="cpt-hero-stats-grid">
                    <?php foreach ($statItems as $item): ?>
                        <div class="cpt-hero-stat-item">
                            <span class="cpt-hero-stat-icon" aria-hidden="true">
                                <?= cpt_l_icon($item['icon'], '', 18) ?>
                            </span>
                            <div class="cpt-hero-stat-meta">
                                <span
                                    class="cpt-hero-stat-value"
                                    data-count-target="<?= $item['count'] ?>"
                                    data-stat-key="<?= cpt_e($item['key']) ?>">
                                    <?= number_format($item['count']) ?>
                                </span>
                                <span class="cpt-hero-stat-label"><?= cpt_e($item['label']) ?></span>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_match_card(array $m, string $bucket, string $prefix): void
{
    $id = (int) ($m['id'] ?? 0);
    $tourney = trim((string) ($m['tournament_name'] ?? '')) !== '' ? (string) $m['tournament_name'] : 'CPT League Match';
    $matchUrl = $bucket === 'live'
        ? $prefix . 'live_stream/live_match.php?id=' . $id
        : $prefix . 'view/view_match.php?id=' . $id;
    $ctaText = $bucket === 'live' ? 'Watch Live' : 'View Scorecard';
    $venue = trim((string) ($m['venue'] ?? '')) !== '' ? (string) $m['venue'] : 'League Ground';
    $when = trim((string) ($m['date_label'] ?? '') . ' ' . (string) ($m['time_label'] ?? ''));
    ?>
    <article class="cpt-match-card">
        <div>
            <div class="cpt-match-top">
                <span class="cpt-match-tourney"><?= cpt_e($tourney) ?></span>
                <?php if ($bucket === 'live'): ?>
                    <span class="cpt-status-chip cpt-status-chip--live">
                        <span class="cpt-live-dot" aria-hidden="true"></span>
                        <span>Live</span>
                    </span>
                <?php elseif ($bucket === 'upcoming'): ?>
                    <span class="cpt-status-chip cpt-status-chip--upcoming">Upcoming</span>
                <?php else: ?>
                    <span class="cpt-status-chip cpt-status-chip--completed">Completed</span>
                <?php endif; ?>
            </div>

            <div class="cpt-match-teams">
                <div class="cpt-match-team-row">
                    <div class="cpt-match-team-id">
                        <img
                            src="<?= cpt_e($m['team1_logo_url'] ?? ($prefix . 'assets/images/default-team.png')) ?>"
                            alt="<?= cpt_e($m['team1_name'] ?? 'Team 1') ?>"
                            width="36"
                            height="36"
                            loading="lazy"
                            class="cpt-team-mini-logo"
                            onerror="this.onerror=null;this.src='<?= cpt_e($prefix . 'assets/images/default-team.png') ?>';">
                        <span class="cpt-match-team-name"><?= cpt_e($m['team1_name'] ?? 'Team 1') ?></span>
                    </div>
                    <div class="cpt-match-score-box">
                        <span class="cpt-match-score"><?= cpt_e($bucket === 'upcoming' ? ($m['team1_code'] ?? 'T1') : ($m['team1_score'] ?? '0/0')) ?></span>
                        <?php if ($bucket !== 'upcoming' && !empty($m['team1_overs'])): ?>
                            <span class="cpt-match-overs"><?= cpt_e($m['team1_overs']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="cpt-match-team-row">
                    <div class="cpt-match-team-id">
                        <img
                            src="<?= cpt_e($m['team2_logo_url'] ?? ($prefix . 'assets/images/default-team.png')) ?>"
                            alt="<?= cpt_e($m['team2_name'] ?? 'Team 2') ?>"
                            width="36"
                            height="36"
                            loading="lazy"
                            class="cpt-team-mini-logo"
                            onerror="this.onerror=null;this.src='<?= cpt_e($prefix . 'assets/images/default-team.png') ?>';">
                        <span class="cpt-match-team-name"><?= cpt_e($m['team2_name'] ?? 'Team 2') ?></span>
                    </div>
                    <div class="cpt-match-score-box">
                        <span class="cpt-match-score"><?= cpt_e($bucket === 'upcoming' ? ($m['team2_code'] ?? 'T2') : ($m['team2_score'] ?? '0/0')) ?></span>
                        <?php if ($bucket !== 'upcoming' && !empty($m['team2_overs'])): ?>
                            <span class="cpt-match-overs"><?= cpt_e($m['team2_overs']) ?></span>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <div>
            <div class="cpt-match-meta">
                <?php if ($bucket === 'completed' && !empty($m['result_label'])): ?>
                    <span class="cpt-match-result"><?= cpt_e($m['result_label']) ?></span>
                <?php endif; ?>
                <span><?= cpt_e($venue) ?> &bull; <?= cpt_e($when) ?></span>
            </div>
            <a href="<?= cpt_e($matchUrl) ?>" class="cpt-match-cta<?= $bucket === 'live' ? ' cpt-match-cta--live' : '' ?>">
                <span><?= cpt_e($ctaText) ?></span>
                <?= cpt_l_icon('arrow-right', '', 15) ?>
            </a>
        </div>
    </article>
    <?php
}

function cpt_render_live_match_centre(array $matches, string $prefix): void
{
    $live = $matches['live'] ?? [];
    $upcoming = $matches['upcoming'] ?? [];
    $completed = $matches['completed'] ?? [];
    $defaultTab = !empty($live) ? 'live' : (!empty($upcoming) ? 'upcoming' : 'completed');
    ?>
    <section id="live-matches" class="cpt-section cpt-section--navy" data-reveal-section>
        <div class="cpt-container">
            <div class="cpt-section-head">
                <div>
                    <span class="cpt-section-kicker">THE ACTION NEVER STOPS</span>
                    <h2 class="cpt-section-title">Live Match Centre</h2>
                    <p class="cpt-section-sub">Follow live innings, upcoming fixtures, and completed match results across CPT League.</p>
                </div>

                <div class="cpt-tabs-bar" role="tablist" aria-label="Match status filter">
                    <button type="button" role="tab" class="cpt-tab-btn" id="tab-live" aria-controls="panel-live" aria-selected="<?= $defaultTab === 'live' ? 'true' : 'false' ?>" data-match-tab="live">
                        <span>Live</span>
                        <span class="cpt-tab-count" id="liveCountBadge"><?= count($live) ?></span>
                    </button>
                    <button type="button" role="tab" class="cpt-tab-btn" id="tab-upcoming" aria-controls="panel-upcoming" aria-selected="<?= $defaultTab === 'upcoming' ? 'true' : 'false' ?>" data-match-tab="upcoming">
                        <span>Upcoming</span>
                        <span class="cpt-tab-count"><?= count($upcoming) ?></span>
                    </button>
                    <button type="button" role="tab" class="cpt-tab-btn" id="tab-completed" aria-controls="panel-completed" aria-selected="<?= $defaultTab === 'completed' ? 'true' : 'false' ?>" data-match-tab="completed">
                        <span>Completed</span>
                        <span class="cpt-tab-count"><?= count($completed) ?></span>
                    </button>
                </div>
            </div>

            <div id="panel-live" role="tabpanel" aria-labelledby="tab-live"<?= $defaultTab !== 'live' ? ' hidden' : '' ?>>
                <?php if (!empty($live)): ?>
                    <div class="cpt-matches-grid" id="liveMatchesGrid">
                        <?php foreach ($live as $m) {
                            cpt_render_match_card($m, 'live', $prefix);
                        } ?>
                    </div>
                <?php else: ?>
                    <div class="cpt-empty-state">
                        <?= cpt_l_icon('activity', '', 32) ?>
                        <h3>No Matches Currently Live</h3>
                        <p>There are no live innings in progress right now. Check upcoming fixtures or explore completed scorecards.</p>
                        <a href="<?= cpt_e($prefix . 'NavBarList/matches.php') ?>" class="cpt-section-link">
                            <span>Browse All Matches</span>
                            <?= cpt_l_icon('arrow-right', '', 16) ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <div id="panel-upcoming" role="tabpanel" aria-labelledby="tab-upcoming"<?= $defaultTab !== 'upcoming' ? ' hidden' : '' ?>>
                <?php if (!empty($upcoming)): ?>
                    <div class="cpt-matches-grid">
                        <?php foreach ($upcoming as $m) {
                            cpt_render_match_card($m, 'upcoming', $prefix);
                        } ?>
                    </div>
                <?php else: ?>
                    <div class="cpt-empty-state">
                        <?= cpt_l_icon('calendar', '', 32) ?>
                        <h3>No Upcoming Fixtures Scheduled</h3>
                        <p>New fixtures will appear here as soon as tournament schedules are published.</p>
                        <a href="<?= cpt_e($prefix . 'NavBarList/matches.php') ?>" class="cpt-section-link">
                            <span>View Match Archive</span>
                            <?= cpt_l_icon('arrow-right', '', 16) ?>
                        </a>
                    </div>
                <?php endif; ?>
            </div>

            <div id="panel-completed" role="tabpanel" aria-labelledby="tab-completed"<?= $defaultTab !== 'completed' ? ' hidden' : '' ?>>
                <?php if (!empty($completed)): ?>
                    <div class="cpt-matches-grid">
                        <?php foreach ($completed as $m) {
                            cpt_render_match_card($m, 'completed', $prefix);
                        } ?>
                    </div>
                <?php else: ?>
                    <div class="cpt-empty-state">
                        <?= cpt_l_icon('trophy', '', 32) ?>
                        <h3>No Completed Matches Yet</h3>
                        <p>Completed match results and detailed scorecards will appear here after matches conclude.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_stats_section(array $stats): void
{
    $items = [
        ['key' => 'tournaments', 'label' => 'Total Tournaments', 'count' => (int) ($stats['tournaments'] ?? 0), 'icon' => 'trophy'],
        ['key' => 'teams', 'label' => 'Total Teams', 'count' => (int) ($stats['teams'] ?? 0), 'icon' => 'shield'],
        ['key' => 'players', 'label' => 'Registered Players', 'count' => (int) ($stats['players'] ?? 0), 'icon' => 'users'],
        ['key' => 'matches', 'label' => 'Total Matches', 'count' => (int) ($stats['matches'] ?? 0), 'icon' => 'activity'],
    ];
    ?>
    <section id="stats" class="cpt-section cpt-section--dark" aria-label="League Statistics" data-reveal-section>
        <div class="cpt-container">
            <div class="cpt-section-head">
                <div>
                    <span class="cpt-section-kicker">BY THE NUMBERS</span>
                    <h2 class="cpt-section-title">League Analytics</h2>
                    <p class="cpt-section-sub">Live database totals reflecting active CPT League tournaments, squads, players, and matches.</p>
                </div>
            </div>

            <div class="cpt-stats-grid">
                <?php foreach ($items as $item): ?>
                    <article class="cpt-stat-card" data-tilt-card>
                        <div class="cpt-stat-icon" aria-hidden="true">
                            <?= cpt_l_icon($item['icon'], '', 22) ?>
                        </div>
                        <div class="cpt-stat-number" data-count-target="<?= $item['count'] ?>" data-stat-key="<?= cpt_e($item['key']) ?>">
                            <?= number_format($item['count']) ?>
                        </div>
                        <div class="cpt-stat-label"><?= cpt_e($item['label']) ?></div>
                        <div class="cpt-stat-rule" aria-hidden="true">
                            <span class="cpt-stat-rule-fill"></span>
                        </div>
                        <svg class="cpt-stat-iso-bg" viewBox="0 0 80 80" fill="none" aria-hidden="true">
                            <circle cx="40" cy="40" r="32" stroke="currentColor" stroke-width="1.5" stroke-dasharray="4 4"/>
                            <rect x="28" y="16" width="24" height="48" rx="4" stroke="currentColor" stroke-width="1.5"/>
                        </svg>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_teams_section(array $teams, string $prefix): void
{
    if (empty($teams)) {
        return;
    }
    ?>
    <section id="teams" class="cpt-section cpt-section--pitch" data-reveal-section>
        <div class="cpt-container">
            <div class="cpt-section-head">
                <div>
                    <span class="cpt-section-kicker">COMPETING SQUADS</span>
                    <h2 class="cpt-section-title">MEET THE CONTENDERS</h2>
                    <p class="cpt-section-sub">Active squads competing across CPT League tournaments.</p>
                </div>
                <a href="<?= cpt_e($prefix . 'NavBarList/teams.php') ?>" class="cpt-section-link">
                    <span>All Teams</span>
                    <?= cpt_l_icon('arrow-right', '', 16) ?>
                </a>
            </div>

            <div class="cpt-teams-grid">
                <?php foreach ($teams as $tm): ?>
                    <?php
                    $accent = (string) ($tm['team_color'] ?? '#087F5B');
                    $teamId = (int) ($tm['id'] ?? 0);
                    ?>
                    <article class="cpt-team-card" style="--team-accent: <?= cpt_e($accent) ?>;" data-tilt-card>
                        <div class="cpt-team-card-glow" aria-hidden="true"></div>
                        <div>
                            <div class="cpt-team-head">
                                <img
                                    src="<?= cpt_e($tm['logo_url'] ?? ($prefix . 'assets/images/default-team.png')) ?>"
                                    alt="<?= cpt_e($tm['team_name'] ?? 'Team Logo') ?>"
                                    width="56"
                                    height="56"
                                    loading="lazy"
                                    class="cpt-team-logo"
                                    onerror="this.onerror=null;this.src='<?= cpt_e($prefix . 'assets/images/default-team.png') ?>';">
                                <div>
                                    <?php if (!empty($tm['team_code'])): ?>
                                        <span class="cpt-team-code"><?= cpt_e($tm['team_code']) ?></span>
                                    <?php endif; ?>
                                    <h3 class="cpt-team-name"><?= cpt_e($tm['team_name'] ?? 'Team') ?></h3>
                                </div>
                            </div>

                            <div class="cpt-team-meta">
                                <div>
                                    <span class="cpt-team-stat-val"><?= (int) ($tm['player_count'] ?? 0) ?></span>
                                    <span class="cpt-team-stat-lbl">Squad Players</span>
                                </div>
                                <div>
                                    <span class="cpt-team-stat-val"><?= (int) ($tm['matches_won'] ?? 0) ?> / <?= (int) ($tm['matches_played'] ?? 0) ?></span>
                                    <span class="cpt-team-stat-lbl">Wins / Played</span>
                                </div>
                            </div>

                            <?php if (!empty($tm['captain_display'])): ?>
                                <p class="cpt-team-captain">Captain: <strong><?= cpt_e($tm['captain_display']) ?></strong></p>
                            <?php endif; ?>
                        </div>

                        <a href="<?= cpt_e($prefix . 'view/view_team.php?team_id=' . $teamId) ?>" class="cpt-match-cta">
                            <span>View Team</span>
                            <?= cpt_l_icon('arrow-right', '', 15) ?>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_players_section(array $players, string $prefix): void
{
    if (empty($players)) {
        return;
    }
    ?>
    <section id="players" class="cpt-section cpt-section--dark" data-reveal-section>
        <div class="cpt-container">
            <div class="cpt-section-head">
                <div>
                    <span class="cpt-section-kicker">PLAYER SPOTLIGHT</span>
                    <h2 class="cpt-section-title">THE STARS OF THE LEAGUE</h2>
                    <p class="cpt-section-sub">Featured registered athletes making their mark on the pitch.</p>
                </div>
                <a href="<?= cpt_e($prefix . 'NavBarList/players_list.php') ?>" class="cpt-section-link">
                    <span>All Players</span>
                    <?= cpt_l_icon('arrow-right', '', 16) ?>
                </a>
            </div>

            <div class="cpt-players-grid">
                <?php foreach ($players as $pl): ?>
                    <?php $pid = (int) ($pl['id'] ?? 0); ?>
                    <article class="cpt-player-card">
                        <div class="cpt-player-media">
                            <img
                                src="<?= cpt_e($pl['avatar_url'] ?? ($prefix . 'assets/images/default-player.png')) ?>"
                                alt="<?= cpt_e($pl['display_name'] ?? 'Player') ?>"
                                width="320"
                                height="340"
                                loading="lazy"
                                class="cpt-player-photo"
                                onerror="this.onerror=null;this.src='<?= cpt_e($prefix . 'assets/images/default-player.png') ?>';">
                            <div class="cpt-player-scrim" aria-hidden="true"></div>
                            <span class="cpt-player-role-pill"><?= cpt_e($pl['role_label'] ?? 'Player') ?></span>
                        </div>
                        <div class="cpt-player-body">
                            <h3 class="cpt-player-name"><?= cpt_e($pl['display_name'] ?? 'CPT Player') ?></h3>
                            <p class="cpt-player-team">
                                <?= !empty($pl['team_name']) ? cpt_e($pl['team_name']) : 'CPT League Squad' ?>
                            </p>
                            <div class="cpt-player-stats">
                                <div>
                                    <strong><?= (int) ($pl['career_matches'] ?? 0) ?></strong>
                                    <span>Matches</span>
                                </div>
                                <div>
                                    <strong><?= (int) ($pl['career_runs'] ?? 0) ?></strong>
                                    <span>Runs</span>
                                </div>
                                <div>
                                    <strong><?= (int) ($pl['career_wickets'] ?? 0) ?></strong>
                                    <span>Wickets</span>
                                </div>
                            </div>
                            <a href="<?= cpt_e($prefix . 'view/view_player_profile.php?player_id=' . $pid) ?>" class="cpt-match-cta" style="margin-top: auto;">
                                <span>View Profile</span>
                                <?= cpt_l_icon('arrow-right', '', 15) ?>
                            </a>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_tournaments_section(array $tournaments, string $prefix): void
{
    if (empty($tournaments)) {
        return;
    }
    ?>
    <section id="tournaments" class="cpt-section cpt-section--navy" data-reveal-section>
        <div class="cpt-container">
            <div class="cpt-section-head">
                <div>
                    <span class="cpt-section-kicker">CHAMPIONSHIP SERIES</span>
                    <h2 class="cpt-section-title">THE ROAD TO GLORY</h2>
                    <p class="cpt-section-sub">Official CPT League competitions, fixtures, and points standings.</p>
                </div>
                <a href="<?= cpt_e($prefix . 'NavBarList/tournament_list.php') ?>" class="cpt-section-link">
                    <span>All Tournaments</span>
                    <?= cpt_l_icon('arrow-right', '', 16) ?>
                </a>
            </div>

            <div class="cpt-tourney-layout">
                <div class="cpt-tourney-grid">
                    <?php foreach ($tournaments as $tr): ?>
                        <?php
                        $tid = (int) ($tr['id'] ?? 0);
                        $status = $tr['calc_status'] ?? 'upcoming';
                        $chipClass = $status === 'ongoing' ? 'cpt-status-chip--live' : ($status === 'upcoming' ? 'cpt-status-chip--upcoming' : 'cpt-status-chip--completed');
                        ?>
                        <article class="cpt-tourney-card">
                            <div>
                                <div class="cpt-match-top" style="margin-bottom: 12px; padding-bottom: 12px;">
                                    <div class="cpt-tourney-head">
                                        <img
                                            src="<?= cpt_e($tr['logo_url'] ?? ($prefix . 'assets/images/logo.jpg')) ?>"
                                            alt="<?= cpt_e($tr['tournament_name'] ?? 'Tournament') ?>"
                                            width="48"
                                            height="48"
                                            loading="lazy"
                                            class="cpt-tourney-logo"
                                            onerror="this.onerror=null;this.src='<?= cpt_e($prefix . 'assets/images/logo.jpg') ?>';">
                                        <div>
                                            <h3 class="cpt-team-name"><?= cpt_e($tr['tournament_name'] ?? 'Tournament') ?></h3>
                                            <span class="cpt-team-code"><?= cpt_e(($tr['format'] ?? 'T20') . (!empty($tr['overs']) ? ' • ' . $tr['overs'] . ' Overs' : '')) ?></span>
                                        </div>
                                    </div>
                                    <span class="cpt-status-chip <?= cpt_e($chipClass) ?>"><?= cpt_e($tr['status_label'] ?? 'Active') ?></span>
                                </div>

                                <div class="cpt-tourney-meta">
                                    <span><?= (int) ($tr['team_count'] ?? 0) ?> Teams</span>
                                    <span>&bull; <?= (int) ($tr['match_count'] ?? 0) ?> Matches</span>
                                    <?php if (!empty($tr['venue'])): ?>
                                        <span>&bull; <?= cpt_e($tr['venue']) ?></span>
                                    <?php endif; ?>
                                </div>
                                <div class="cpt-tourney-meta" style="margin-top: 6px;">
                                    <span><?= cpt_e($tr['date_range'] ?? '') ?></span>
                                </div>
                            </div>

                            <div class="cpt-tourney-actions">
                                <a href="<?= cpt_e($prefix . 'view/view_tournament.php?id=' . $tid) ?>" class="cpt-match-cta" style="flex: 1;">
                                    <span>Tournament Details</span>
                                    <?= cpt_l_icon('arrow-right', '', 15) ?>
                                </a>
                                <a href="<?= cpt_e($prefix . 'NavBarList/point_tables.php?tournament_id=' . $tid) ?>" class="cpt-match-cta" style="flex: 1;">
                                    <span>Points Table</span>
                                </a>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>

                <aside class="cpt-trophy-stage" aria-label="Championship Trophy Preview">
                    <canvas id="trophy3dCanvas" class="cpt-trophy-canvas" aria-hidden="true"></canvas>
                    <span class="cpt-trophy-caption">CPT Championship Cup</span>
                </aside>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_journey_section(string $prefix): void
{
    ?>
    <section id="journey" class="cpt-section cpt-section--dark" aria-label="Quick Access Journeys" data-reveal-section>
        <div class="cpt-container">
            <div class="cpt-section-head">
                <div>
                    <span class="cpt-section-kicker">CHOOSE YOUR ROLE</span>
                    <h2 class="cpt-section-title">Step Into CPT League</h2>
                    <p class="cpt-section-sub">Direct access for league administrators, registered players, and live match spectators.</p>
                </div>
            </div>

            <div class="cpt-journey-grid">
                <article class="cpt-journey-card" data-tilt-card>
                    <div>
                        <div class="cpt-journey-emblem" aria-hidden="true">
                            <?= cpt_l_icon('shield', '', 26) ?>
                        </div>
                        <h3 class="cpt-journey-title">YOUR LEAGUE. YOUR CONTROL.</h3>
                        <p class="cpt-journey-desc">Access your account and manage your cricket journey.</p>
                    </div>
                    <a href="<?= cpt_e($prefix . 'login/login.php') ?>" class="cpt-match-cta">
                        <span>Sign In</span>
                        <?= cpt_l_icon('arrow-right', '', 16) ?>
                    </a>
                </article>

                <article class="cpt-journey-card cpt-journey-card--featured" data-tilt-card>
                    <div>
                        <div class="cpt-journey-emblem" aria-hidden="true">
                            <?= cpt_l_icon('user-plus', '', 26) ?>
                        </div>
                        <h3 class="cpt-journey-title">STEP ONTO THE FIELD.</h3>
                        <p class="cpt-journey-desc">Create your player profile and become part of CPT League.</p>
                    </div>
                    <a href="<?= cpt_e($prefix . 'login/register.php') ?>" class="cpt-match-cta cpt-match-cta--live">
                        <span>Join as a Player</span>
                        <?= cpt_l_icon('arrow-right', '', 16) ?>
                    </a>
                </article>

                <article class="cpt-journey-card" data-tilt-card>
                    <div>
                        <div class="cpt-journey-emblem" aria-hidden="true">
                            <?= cpt_l_icon('play', '', 26) ?>
                        </div>
                        <h3 class="cpt-journey-title">FEEL EVERY MOMENT.</h3>
                        <p class="cpt-journey-desc">Follow live scores and experience the excitement of every match.</p>
                    </div>
                    <a href="<?= cpt_e($prefix . 'audience/audience_dashboard.php') ?>" class="cpt-match-cta">
                        <span>Explore Live Matches</span>
                        <?= cpt_l_icon('arrow-right', '', 16) ?>
                    </a>
                </article>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_final_cta(string $prefix): void
{
    ?>
    <section class="cpt-final-cta" aria-label="Call to Action" data-reveal-section>
        <svg class="cpt-final-cta-pitch" viewBox="0 0 1200 420" fill="none" preserveAspectRatio="xMidYMid slice" aria-hidden="true">
            <circle cx="600" cy="420" r="360" stroke="#D4A843" stroke-width="1.5" stroke-dasharray="8 8"/>
            <circle cx="600" cy="420" r="220" stroke="#FFFFFF" stroke-width="1.2"/>
            <rect x="520" y="180" width="160" height="240" stroke="#FFFFFF" stroke-width="1.2"/>
            <line x1="460" y1="250" x2="740" y2="250" stroke="#D4A843" stroke-width="1.5"/>
        </svg>
        <div class="cpt-container cpt-final-cta-inner">
            <span class="cpt-section-kicker" style="justify-content: center;">READY FOR MATCHDAY</span>
            <h2 class="cpt-final-cta-h2">
                YOUR NEXT INNINGS <span class="cpt-gold">STARTS HERE.</span>
            </h2>
            <p class="cpt-final-cta-p">Join CPT League and become part of the cricket community.</p>
            <div class="cpt-final-cta-btns">
                <a href="<?= cpt_e($prefix . 'login/register.php') ?>" class="cpt-btn-hero-primary" data-magnetic>
                    <span>Register as a Player</span>
                    <?= cpt_l_icon('arrow-right', '', 17) ?>
                </a>
                <a href="<?= cpt_e($prefix . 'NavBarList/matches.php') ?>" class="cpt-btn-hero-secondary" data-magnetic>
                    <span>Explore Matches</span>
                </a>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_contact_section(string $prefix): void
{
    ?>
    <section id="contact" class="cpt-section cpt-section--navy" data-reveal-section>
        <div class="cpt-container cpt-contact-grid">
            <div>
                <span class="cpt-section-kicker">GET IN TOUCH</span>
                <h2 class="cpt-section-title">Contact CPT League</h2>
                <p class="cpt-section-sub">Have a suggestion, match feedback, or question for the organizing committee? Reach out directly or send a message.</p>

                <div class="cpt-contact-info-list">
                    <div class="cpt-contact-item">
                        <span class="cpt-contact-icon" aria-hidden="true"><?= cpt_l_icon('user', '', 19) ?></span>
                        <div>
                            <span class="cpt-contact-lbl">Organizer</span>
                            <span class="cpt-contact-val">M P VIGNESH</span>
                        </div>
                    </div>

                    <div class="cpt-contact-item">
                        <span class="cpt-contact-icon" aria-hidden="true"><?= cpt_l_icon('map-pin', '', 19) ?></span>
                        <div>
                            <span class="cpt-contact-lbl">Location</span>
                            <span class="cpt-contact-val">Bazar street, Chinthala Pattadai, Nagari</span>
                        </div>
                    </div>

                    <div class="cpt-contact-item">
                        <span class="cpt-contact-icon" aria-hidden="true"><?= cpt_l_icon('mail', '', 19) ?></span>
                        <div>
                            <span class="cpt-contact-lbl">Email</span>
                            <span class="cpt-contact-val">mpvignesh2107@gmail.com</span>
                        </div>
                    </div>

                    <div class="cpt-contact-item">
                        <span class="cpt-contact-icon" aria-hidden="true"><?= cpt_l_icon('phone', '', 19) ?></span>
                        <div>
                            <span class="cpt-contact-lbl">Phone</span>
                            <span class="cpt-contact-val">+91-9393211095</span>
                        </div>
                    </div>
                </div>

                <div class="cpt-social-row" aria-label="Social Media">
                    <a href="https://www.instagram.com/vignesh_mp_06/" class="cpt-social-link" target="_blank" rel="noopener noreferrer" aria-label="Instagram">
                        <?= cpt_l_icon('instagram', '', 18) ?>
                    </a>
                    <a href="https://www.linkedin.com/in/vignesh-m-p-b7a60a373/" class="cpt-social-link" target="_blank" rel="noopener noreferrer" aria-label="LinkedIn">
                        <?= cpt_l_icon('linkedin', '', 18) ?>
                    </a>
                    <a href="https://github.com/VigneshMP21/" class="cpt-social-link" target="_blank" rel="noopener noreferrer" aria-label="GitHub">
                        <?= cpt_l_icon('github', '', 18) ?>
                    </a>
                </div>
            </div>

            <div class="cpt-feedback-panel">
                <h3 style="margin: 0 0 6px; font-size: 1.25rem; font-weight: 700;">Send Feedback or Suggestions</h3>
                <p style="margin: 0 0 22px; color: var(--cpt-slate); font-size: 0.9rem;">Messages are delivered directly to the CPT League team.</p>

                <form id="landingContactForm" action="<?= cpt_e($prefix . 'includes/send_feedback.php') ?>" method="POST" novalidate>
                    <div class="cpt-field">
                        <label for="contactName" class="cpt-label">Full Name</label>
                        <input type="text" id="contactName" name="name" class="cpt-input" placeholder="Your full name" autocomplete="name" required>
                        <span id="contactNameErr" class="cpt-field-err" role="alert"></span>
                    </div>

                    <div class="cpt-field">
                        <label for="contactEmail" class="cpt-label">Email Address</label>
                        <input type="email" id="contactEmail" name="email" class="cpt-input" placeholder="you@example.com" autocomplete="email" spellcheck="false" required>
                        <span id="contactEmailErr" class="cpt-field-err" role="alert"></span>
                    </div>

                    <div class="cpt-field">
                        <label for="contactMessage" class="cpt-label">Message or Suggestion</label>
                        <textarea id="contactMessage" name="message" class="cpt-textarea" rows="4" placeholder="Describe your suggestion or issue..." required></textarea>
                        <span id="contactMessageErr" class="cpt-field-err" role="alert"></span>
                    </div>

                    <button type="submit" id="contactSubmitBtn" class="cpt-btn-hero-primary" style="width: 100%;">
                        <?= cpt_l_icon('send', '', 17) ?>
                        <span id="contactBtnLabel">Send Message</span>
                    </button>

                    <div id="contactFormStatus" class="cpt-form-status" role="status" aria-live="polite"></div>
                </form>
            </div>
        </div>
    </section>
    <?php
}

function cpt_render_landing_footer(string $prefix, array $sectionFlags): void
{
    ?>
    <footer class="cpt-footer">
        <div class="cpt-container">
            <div class="cpt-footer-grid">
                <div>
                    <a href="#hero" class="cpt-brand-link" style="margin-bottom: 14px;">
                        <img
                            src="<?= cpt_e($prefix . 'assets/images/logo.jpg') ?>"
                            alt="CPT League Logo"
                            width="44"
                            height="44"
                            loading="lazy"
                            class="cpt-nav-logo"
                            onerror="if(!this.dataset.fb){this.dataset.fb='1';this.src='https://res.cloudinary.com/dffnuolqw/image/upload/v1776484189/logo_jhar6d.jpg';}">
                        <span class="cpt-nav-wordmark">
                            <span class="cpt-nav-title">CPT LEAGUE</span>
                            <span class="cpt-nav-sub">Cricket Management</span>
                        </span>
                    </a>
                    <p style="color: var(--cpt-slate); font-size: 0.88rem; max-width: 300px; margin: 0;">
                        Official CPT Cricket League platform for live match scorecards, tournament standings, teams, and player profiles.
                    </p>
                </div>

                <div>
                    <h3 class="cpt-footer-heading">Quick Links</h3>
                    <ul class="cpt-footer-list">
                        <li><a href="#hero">Home</a></li>
                        <li><a href="<?= cpt_e($prefix . 'login/login.php') ?>">Sign In</a></li>
                        <li><a href="<?= cpt_e($prefix . 'login/register.php') ?>">Player Registration</a></li>
                        <li><a href="#contact">Contact &amp; Feedback</a></li>
                        <li><a href="<?= cpt_e($prefix . 'includes/privacy-policy.php') ?>">Privacy Policy</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="cpt-footer-heading">Cricket</h3>
                    <ul class="cpt-footer-list">
                        <li><a href="<?= cpt_e($prefix . 'audience/audience_dashboard.php') ?>">Live Matches</a></li>
                        <li><a href="<?= cpt_e($prefix . 'NavBarList/matches.php') ?>">Match Centre</a></li>
                        <li><a href="<?= cpt_e($prefix . 'NavBarList/tournament_list.php') ?>">Tournaments</a></li>
                        <li><a href="<?= cpt_e($prefix . 'NavBarList/teams.php') ?>">Teams</a></li>
                        <li><a href="<?= cpt_e($prefix . 'NavBarList/players_list.php') ?>">Players</a></li>
                        <li><a href="<?= cpt_e($prefix . 'NavBarList/point_tables.php') ?>">Points Tables</a></li>
                    </ul>
                </div>

                <div>
                    <h3 class="cpt-footer-heading">Contact</h3>
                    <ul class="cpt-footer-list">
                        <li>M P VIGNESH</li>
                        <li>Chinthala Pattadai, Nagari</li>
                        <li>mpvignesh2107@gmail.com</li>
                        <li>+91-9393211095</li>
                    </ul>
                </div>
            </div>

            <div class="cpt-footer-bottom">
                <p style="margin: 0;">&copy; <?= date('Y') ?> CPT LEAGUE. All rights reserved.</p>
                <a href="#hero" class="cpt-back-top-inline" id="footerBackToTop">
                    <?= cpt_l_icon('arrow-up', '', 15) ?>
                    <span>Back to Top</span>
                </a>
            </div>
        </div>
    </footer>

    <button type="button" id="floatingBackToTop" class="cpt-floating-top" aria-label="Back to top">
        <?= cpt_l_icon('arrow-up', '', 18) ?>
    </button>
    <?php
}
?>
