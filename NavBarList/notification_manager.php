<?php
require_once '../includes/db.php';
require_once '../includes/onesignal_utils.php';
require_once '../includes/point_table_helpers.php';

if (file_exists(__DIR__ . '/../vendor/autoload.php')) {
    require_once __DIR__ . '/../vendor/autoload.php';
    if (class_exists('Dotenv\Dotenv') && file_exists(__DIR__ . '/../.env')) {
        $dotenv = Dotenv\Dotenv::createImmutable(__DIR__ . '/../');
        try {
            $dotenv->load();
        } catch (Exception $e) {
        }
    }
}

if (class_exists('Cloudinary\\Configuration\\Configuration')) {
    \Cloudinary\Configuration\Configuration::instance([
        'cloud' => [
            'cloud_name' => $_ENV['CLOUDINARY_CLOUD_NAME'] ?? "",
            'api_key'    => $_ENV['CLOUDINARY_API_KEY'] ?? "",
            'api_secret' => $_ENV['CLOUDINARY_API_SECRET'] ?? "",
        ],
        'url' => [
            'secure' => true
        ]
    ]);
}

require_login();

function buildHtmlToImageDocument(string $html, string $css): string
{
    return "<!DOCTYPE html>
<html>
<head>
    <meta charset='UTF-8'>
    <style>{$css}</style>
</head>
<body>{$html}</body>
</html>";
}

function generateNotificationBannerViaApi(string $html, string $css, int $width, int $height, int $delayMs = 2000): ?string
{
    $apiKey = $_ENV['HTML2IMAGE_API_KEY'] ?? '';
    if (empty($apiKey) || $apiKey === 'your_html2image_api_key_here') {
        return null;
    }

    $document = buildHtmlToImageDocument($html, $css);
    $url = 'https://www.html2image.net/api/api.php?key=' . urlencode($apiKey)
        . '&type=png&width=' . $width
        . '&height=' . $height
        . '&delay=' . $delayMs
        . '&transparent=false';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => 'source=' . urlencode($document),
        CURLOPT_HTTPHEADER => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_TIMEOUT => 60,
    ]);

    $response = curl_exec($ch);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($curlErr) {
        error_log('Notification banner HTML2Image cURL error: ' . $curlErr);
        return null;
    }

    $result = json_decode((string) $response, true);
    if (!is_array($result)) {
        error_log('Notification banner HTML2Image invalid response: ' . substr((string) $response, 0, 200));
        return null;
    }

    if (($result['Status'] ?? '') === 'OK' && !empty($result['Link'])) {
        return $result['Link'];
    }

    error_log('Notification banner HTML2Image error: ' . ($result['Message'] ?? json_encode($result)));
    return null;
}

function uploadNotificationBannerToCloudinary(?string $imageUrl, string $folder): ?string
{
    if (!$imageUrl) {
        return null;
    }

    if (class_exists('\Cloudinary\Api\Upload\UploadApi')) {
        try {
            $uploadApi = new \Cloudinary\Api\Upload\UploadApi();
            $cloudRes = $uploadApi->upload($imageUrl, [
                'folder' => $folder,
                'upload_preset' => $_ENV['CLOUDINARY_UPLOAD_PRESET'] ?? ""
            ]);
            return $cloudRes['secure_url'] ?? $imageUrl;
        } catch (Exception $e) {
            error_log('Notification banner Cloudinary upload error: ' . $e->getMessage());
        }
    }

    return $imageUrl;
}

function buildRankingCategoryIcon(string $type): string
{
    if ($type === 'batsman') {
        return "
        <svg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
            <path d='M16.5 3.5L20.5 7.5L10.5 17.5L6.5 13.5L16.5 3.5Z' fill='#FBBF24' stroke='#FEF3C7' stroke-width='1.4' stroke-linejoin='round'/>
            <path d='M8.5 15.5L4.2 19.8' stroke='#FDE68A' stroke-width='2.4' stroke-linecap='round'/>
            <circle cx='6' cy='6' r='2.3' fill='#EF4444' stroke='#FCA5A5' stroke-width='1.1'/>
        </svg>";
    }

    if ($type === 'bowler') {
        return "
        <svg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
            <circle cx='12' cy='12' r='8.5' fill='#DC2626' stroke='#FCA5A5' stroke-width='1.5'/>
            <path d='M7.2 6.8C9.8 9.8 9.8 14.2 7.2 17.2M16.8 6.8C14.2 9.8 14.2 14.2 16.8 17.2' stroke='#FEF2F2' stroke-width='1.5' stroke-linecap='round' stroke-dasharray='1.8 1.8'/>
        </svg>";
    }

    return "
    <svg viewBox='0 0 24 24' fill='none' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
        <path d='M8 4H16V8.2C16 10.6 14.2 12.5 12 12.5C9.8 12.5 8 10.6 8 8.2V4Z' fill='#FBBF24'/>
        <path d='M12 12.5V16.8M8.8 19.8H15.2' stroke='#FDE68A' stroke-width='2' stroke-linecap='round'/>
        <path d='M8 5.4H5.2C4.7 5.4 4.3 5.8 4.3 6.3V7.2C4.3 9.2 5.8 10.7 7.8 10.7H8.3' stroke='#FBBF24' stroke-width='1.7' stroke-linecap='round'/>
        <path d='M16 5.4H18.8C19.3 5.4 19.7 5.8 19.7 6.3V7.2C19.7 9.2 18.2 10.7 16.2 10.7H15.7' stroke='#FBBF24' stroke-width='1.7' stroke-linecap='round'/>
    </svg>";
}

function buildRankingMedalMarkup(int $rank): string
{
    $medalConfig = [
        1 => ['fill' => '#FBBF24', 'ring' => '#FEF3C7', 'stroke' => '#B45309', 'ribbonL' => '#B45309', 'ribbonR' => '#D97706', 'label' => '#1'],
        2 => ['fill' => '#E2E8F0', 'ring' => '#FFFFFF', 'stroke' => '#64748B', 'ribbonL' => '#1E40AF', 'ribbonR' => '#2563EB', 'label' => '#2'],
        3 => ['fill' => '#D97706', 'ring' => '#FDE68A', 'stroke' => '#78350F', 'ribbonL' => '#991B1B', 'ribbonR' => '#B91C1C', 'label' => '#3'],
    ];

    $c = $medalConfig[$rank] ?? ['fill' => '#F59E0B', 'ring' => '#FDE68A', 'stroke' => '#78350F', 'ribbonL' => '#1E293B', 'ribbonR' => '#334155', 'label' => '#' . $rank];

    return "
    <svg viewBox='0 0 56 64' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
        <path d='M16 2h10l3 16H19z' fill='{$c['ribbonL']}'/>
        <path d='M30 2h10l-3 16H27z' fill='{$c['ribbonR']}'/>
        <circle cx='28' cy='38' r='17' fill='{$c['fill']}' stroke='{$c['stroke']}' stroke-width='3'/>
        <circle cx='28' cy='38' r='12' fill='none' stroke='{$c['ring']}' stroke-width='1.2' opacity='0.7'/>
        <text x='28' y='43' text-anchor='middle' font-size='14' font-weight='900' font-family='Barlow Condensed, Outfit, sans-serif' fill='#0B1628'>{$c['label']}</text>
    </svg>";
}

function buildRankingCrownMarkup(): string
{
    return "
    <svg viewBox='0 0 36 24' fill='none' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
        <path d='M3 19L6.5 6L13.5 12.5L18 3L22.5 12.5L29.5 6L33 19H3Z' fill='#FBBF24' stroke='#FEF3C7' stroke-width='1.5' stroke-linejoin='round'/>
        <rect x='4' y='20' width='28' height='2.6' rx='1.3' fill='#F59E0B'/>
    </svg>";
}

function sanitizeBannerColor(?string $color, string $fallback = '#FBBF24'): string
{
    $c = trim((string) $color);
    return preg_match('/^#[0-9A-Fa-f]{3,8}$/', $c) ? $c : $fallback;
}

function buildMatchInfoIcon(string $type): string
{
    if ($type === 'calendar') {
        return "
        <svg viewBox='0 0 24 24' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
            <rect x='3' y='5' width='18' height='16' rx='3' fill='rgba(255,255,255,0.16)' stroke='#ffffff' stroke-width='1.8'/>
            <path d='M7 3v4M17 3v4M3 9h18' stroke='#fbbf24' stroke-width='1.8' stroke-linecap='round'/>
            <rect x='7' y='12' width='4' height='4' rx='1' fill='#fbbf24'/>
        </svg>";
    }

    return "
    <svg viewBox='0 0 24 24' xmlns='http://www.w3.org/2000/svg' aria-hidden='true'>
        <path d='M12 21s6-5.2 6-11a6 6 0 1 0-12 0c0 5.8 6 11 6 11Z' fill='rgba(255,255,255,0.16)' stroke='#ffffff' stroke-width='1.8'/>
        <circle cx='12' cy='10' r='2.5' fill='#fbbf24'/>
    </svg>";
}

/**
 * Generates an IPL/ICC-inspired broadcast podium leaderboard banner from HTML/CSS
 */
function generateRankingBanner($data)
{
    $type = (string) ($data['type'] ?? 'pos');
    $title = htmlspecialchars((string) ($data['title'] ?? 'League Leaderboard'), ENT_QUOTES, 'UTF-8');
    $rawPlayers = array_values(array_slice((array) ($data['players'] ?? []), 0, 3));
    if (empty($rawPlayers)) {
        return null;
    }

    $themes = [
        'batsman' => [
            'kicker' => 'ORANGE CAP LEADERBOARD',
            'accent' => '#F59E0B',
            'accentSoft' => 'rgba(245, 158, 11, 0.22)',
            'accentBorder' => 'rgba(251, 191, 36, 0.50)',
            'glow' => 'rgba(245, 158, 11, 0.24)',
            'footerTag' => 'TOP RUN SCORERS & STRIKERS',
        ],
        'bowler' => [
            'kicker' => 'BOWLING MASTERS LEADERBOARD',
            'accent' => '#38BDF8',
            'accentSoft' => 'rgba(56, 189, 248, 0.20)',
            'accentBorder' => 'rgba(56, 189, 248, 0.50)',
            'glow' => 'rgba(16, 185, 129, 0.24)',
            'footerTag' => 'WICKET TAKERS & ECONOMY LEADERS',
        ],
        'pos' => [
            'kicker' => 'MVP CHAMPIONSHIP LEADERBOARD',
            'accent' => '#FBBF24',
            'accentSoft' => 'rgba(251, 191, 36, 0.22)',
            'accentBorder' => 'rgba(251, 191, 36, 0.55)',
            'glow' => 'rgba(212, 168, 67, 0.26)',
            'footerTag' => 'PLAYER OF THE SERIES CONTENDERS',
        ],
    ];
    $theme = $themes[$type] ?? $themes['pos'];
    $categoryIcon = buildRankingCategoryIcon($type);

    // Order slots for broadcast podium when 3 players exist: #2 (left), #1 (center hero), #3 (right)
    $indexedPlayers = [];
    foreach ($rawPlayers as $idx => $pl) {
        $indexedPlayers[] = ['rank' => $idx + 1, 'player' => $pl];
    }
    if (count($indexedPlayers) === 3) {
        $orderedSlots = [$indexedPlayers[1], $indexedPlayers[0], $indexedPlayers[2]];
    } else {
        $orderedSlots = $indexedPlayers;
    }

    $playersHtml = '';
    foreach ($orderedSlots as $slot) {
        $rank = (int) $slot['rank'];
        $player = $slot['player'];
        $pName = htmlspecialchars((string) ($player['player_name'] ?? 'Player'), ENT_QUOTES, 'UTF-8');
        $tName = htmlspecialchars((string) ($player['team_name'] ?? 'No Team'), ENT_QUOTES, 'UTF-8');
        $tColor = sanitizeBannerColor($player['team_color'] ?? '#FBBF24');
        $pImg = htmlspecialchars((string) ($player['player_image'] ?? ''), ENT_QUOTES, 'UTF-8');
        $pScore = htmlspecialchars((string) ($player['score'] ?? '0'), ENT_QUOTES, 'UTF-8');

        $medal = buildRankingMedalMarkup($rank);
        $crown = $rank === 1 ? "<div class='hero-crown'>" . buildRankingCrownMarkup() . "</div>" : '';
        $cardClass = $rank === 1 ? 'podium-card podium-card--first' : ($rank === 2 ? 'podium-card podium-card--second' : 'podium-card podium-card--third');
        $tierLabel = $rank === 1 ? 'LEADER' : ($rank === 2 ? 'RUNNER UP' : '3RD PLACE');

        $playersHtml .= "
        <div class='{$cardClass}'>
            <div class='card-top-bar' style='background: linear-gradient(90deg, transparent, {$tColor}, transparent);'></div>
            {$crown}
            <div class='tier-chip'>{$tierLabel}</div>
            <div class='avatar-stage'>
                <div class='avatar-ring' style='border-color: {$tColor}; box-shadow: 0 0 24px rgba(0,0,0,0.65);'>
                    <img src='{$pImg}' class='player-img' alt='{$pName}' />
                </div>
                <div class='rank-medal'>{$medal}</div>
            </div>
            <div class='player-name'>{$pName}</div>
            <div class='team-pill'>
                <span class='team-dot' style='background: {$tColor};'></span>
                <span class='team-label'>{$tName}</span>
            </div>
            <div class='points-pill'>
                <span class='points-val'>{$pScore}</span>
                <span class='points-unit'>PTS</span>
            </div>
        </div>";
    }

    $html = "
    <div class='banner-container'>
        <div class='bg-scrim'></div>
        <div class='pitch-lines'></div>
        <div class='frame-border'></div>
        <div class='banner-inner'>
            <div class='top-bar'>
                <div class='league-chip'>
                    <span class='league-dot'></span>
                    <span>CPT LEAGUE OFFICIAL</span>
                </div>
                <div class='kicker-pill'>
                    <span class='kicker-icon'>{$categoryIcon}</span>
                    <span>{$theme['kicker']}</span>
                </div>
            </div>

            <div class='headline-wrap'>
                <div class='headline-text'>{$title}</div>
                <div class='headline-rule'></div>
            </div>

            <div class='podium-row'>
                {$playersHtml}
            </div>

            <div class='footer-bar'>
                <span>OFFICIAL TOURNAMENT STANDINGS</span>
                <span class='footer-accent'>{$theme['footerTag']}</span>
            </div>
        </div>
    </div>";

    $cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? 'dffnuolqw';
    $stadiumBg = "https://res.cloudinary.com/{$cloudName}/image/upload/v1777031427/Night-Lights-at-Narendra-Modi-Stadium_cbq1o1.webp";
    $css = "
    @import url('https://fonts.googleapis.com/css2?family=Barlow+Condensed:wght@700;800&family=Outfit:wght@500;600;700;800;900&display=swap');
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { width: 800px; height: 450px; font-family: 'Outfit', sans-serif; background: #050B14; overflow: hidden; }
    .banner-container {
        width: 800px; height: 450px; position: relative; color: #F8FAFC; overflow: hidden;
        background:
            radial-gradient(circle at 50% 10%, {$theme['glow']}, transparent 46%),
            radial-gradient(circle at 15% 85%, rgba(8, 127, 91, 0.20), transparent 42%),
            linear-gradient(160deg, #061020 0%, #0B1628 52%, #050B14 100%);
    }
    .banner-container::before {
        content: ''; position: absolute; inset: 0;
        background: url('{$stadiumBg}') center/cover no-repeat;
        opacity: 0.80; z-index: 0;
    }
    .bg-scrim {
        position: absolute; inset: 0; z-index: 1;
        background: linear-gradient(180deg, rgba(4, 9, 20, 0.38) 0%, rgba(4, 9, 20, 0.14) 50%, rgba(4, 9, 20, 0.54) 100%);
    }
    .pitch-lines {
        position: absolute; inset: 0; z-index: 1; opacity: 0.16;
        background-image: repeating-linear-gradient(125deg, transparent, transparent 48px, rgba(251, 191, 36, 0.14) 48px, rgba(251, 191, 36, 0.14) 49px);
    }
    .frame-border {
        position: absolute; inset: 10px; border-radius: 16px;
        border: 1px solid rgba(251, 191, 36, 0.28); z-index: 2; pointer-events: none;
    }
    .banner-inner {
        position: relative; z-index: 3; width: 100%; height: 100%;
        padding: 20px 28px 16px;
        display: flex; flex-direction: column; justify-content: space-between;
    }
    .top-bar {
        display: flex; align-items: center; justify-content: space-between;
    }
    .league-chip {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 5px 12px; border-radius: 999px;
        background: rgba(15, 23, 42, 0.78); border: 1px solid rgba(255, 255, 255, 0.16);
        font-size: 10.5px; font-weight: 800; letter-spacing: 1.6px; color: #E2E8F0;
    }
    .league-dot {
        width: 7px; height: 7px; border-radius: 50%; background: #10B981;
        box-shadow: 0 0 8px #10B981;
    }
    .kicker-pill {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 5px 13px; border-radius: 999px;
        background: {$theme['accentSoft']}; border: 1px solid {$theme['accentBorder']};
        font-size: 10.5px; font-weight: 800; letter-spacing: 1.4px; color: #FEF3C7;
    }
    .kicker-icon { width: 15px; height: 15px; display: inline-flex; }
    .kicker-icon svg { width: 100%; height: 100%; display: block; }
    .headline-wrap {
        text-align: center; margin-top: 2px;
    }
    .headline-text {
        font-family: 'Barlow Condensed', 'Outfit', sans-serif;
        font-size: 34px; font-weight: 800; line-height: 1; letter-spacing: 2px;
        text-transform: uppercase; color: #FFFFFF;
        text-shadow: 0 4px 16px rgba(0, 0, 0, 0.65);
    }
    .headline-rule {
        width: 110px; height: 3px; border-radius: 999px; margin: 6px auto 0;
        background: linear-gradient(90deg, transparent, {$theme['accent']}, transparent);
    }
    .podium-row {
        display: flex; align-items: flex-end; justify-content: center; gap: 18px;
        margin: 18px 0 4px;
    }
    .podium-card {
        position: relative; width: 224px; padding: 14px 12px 13px;
        border-radius: 16px; text-align: center;
        background: linear-gradient(170deg, rgba(16, 30, 52, 0.90) 0%, rgba(6, 13, 25, 0.96) 100%);
        border: 1px solid rgba(255, 255, 255, 0.14);
        box-shadow: 0 16px 32px rgba(0, 0, 0, 0.52);
        display: flex; flex-direction: column; align-items: center;
        overflow: visible;
    }
    .podium-card--first {
        width: 252px; padding: 16px 14px 15px;
        border: 1.5px solid rgba(251, 191, 36, 0.65);
        background: linear-gradient(168deg, rgba(27, 45, 76, 0.94) 0%, rgba(7, 15, 29, 0.98) 100%);
        box-shadow: 0 20px 42px rgba(0, 0, 0, 0.7), 0 0 28px {$theme['glow']};
    }
    .podium-card--second {
        border-color: rgba(203, 213, 225, 0.35);
    }
    .podium-card--third {
        border-color: rgba(217, 119, 6, 0.40);
    }
    .card-top-bar {
        position: absolute; top: 0; left: 16px; right: 16px; height: 2px; border-radius: 2px;
    }
    .hero-crown {
        position: absolute; top: -17px; left: 50%; transform: translateX(-50%);
        width: 34px; height: 22px; filter: drop-shadow(0 4px 8px rgba(0,0,0,0.65));
    }
    .hero-crown svg { width: 100%; height: 100%; display: block; }
    .tier-chip {
        font-size: 9.5px; font-weight: 800; letter-spacing: 1.5px;
        color: #94A3B8; margin-bottom: 8px; text-transform: uppercase;
    }
    .podium-card--first .tier-chip { color: #FDE68A; }
    .avatar-stage {
        position: relative; margin-bottom: 10px;
    }
    .avatar-ring {
        width: 96px; height: 96px; border-radius: 50%; border: 3px solid #FBBF24;
        padding: 3px; background: rgba(15, 23, 42, 0.9); overflow: hidden;
    }
    .podium-card--first .avatar-ring {
        width: 112px; height: 112px; border-width: 3.5px;
    }
    .player-img {
        width: 100%; height: 100%; border-radius: 50%; object-fit: cover; object-position: top; display: block;
    }
    .rank-medal {
        position: absolute; bottom: -6px; right: -8px; width: 34px; height: 39px;
        filter: drop-shadow(0 4px 8px rgba(0,0,0,0.6));
    }
    .podium-card--first .rank-medal {
        width: 38px; height: 44px; bottom: -6px; right: -6px;
    }
    .rank-medal svg { width: 100%; height: 100%; display: block; }
    .player-name {
        width: 100%; font-family: 'Barlow Condensed', 'Outfit', sans-serif;
        font-size: 23px; font-weight: 800; letter-spacing: 0.6px; color: #FFFFFF;
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis; line-height: 1.1;
    }
    .podium-card--first .player-name { font-size: 26px; }
    .team-pill {
        display: inline-flex; align-items: center; justify-content: center; gap: 6px;
        max-width: 100%; margin-top: 4px;
    }
    .team-dot { width: 7px; height: 7px; border-radius: 50%; flex-shrink: 0; }
    .team-label {
        font-size: 11px; font-weight: 700; letter-spacing: 1px; text-transform: uppercase;
        color: #CBD5E1; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .points-pill {
        margin-top: 9px; display: inline-flex; align-items: baseline; gap: 4px;
        padding: 4px 14px; border-radius: 999px;
        background: rgba(255, 255, 255, 0.08); border: 1px solid rgba(255, 255, 255, 0.16);
    }
    .podium-card--first .points-pill {
        background: linear-gradient(135deg, #FBBF24 0%, #D97706 100%);
        border-color: rgba(254, 243, 199, 0.7);
        box-shadow: 0 6px 16px rgba(245, 158, 11, 0.35);
    }
    .points-val {
        font-family: 'Barlow Condensed', 'Outfit', sans-serif;
        font-size: 20px; font-weight: 800; color: #FFFFFF; line-height: 1;
    }
    .points-unit {
        font-size: 10px; font-weight: 800; letter-spacing: 1px; color: #94A3B8;
    }
    .podium-card--first .points-val,
    .podium-card--first .points-unit { color: #0B1628; }
    .footer-bar {
        display: flex; align-items: center; justify-content: space-between;
        padding-top: 8px; border-top: 1px solid rgba(255, 255, 255, 0.10);
        font-size: 10px; font-weight: 700; letter-spacing: 1.5px; color: #94A3B8;
    }
    .footer-accent { color: {$theme['accent']}; }";

    $imageUrl = generateNotificationBannerViaApi($html, $css, 800, 450);
    return uploadNotificationBannerToCloudinary($imageUrl, 'ranking_banners');
}

/**
 * Generates an open-stadium broadcast Match Announcement banner from HTML/CSS
 */
function generateMatchBanner($data)
{
    $tournamentName = htmlspecialchars((string) ($data['tournament_name'] ?? 'Cricket Tournament'), ENT_QUOTES, 'UTF-8');
    $teamAName = htmlspecialchars((string) ($data['teamA_name'] ?? 'Team A'), ENT_QUOTES, 'UTF-8');
    $teamBName = htmlspecialchars((string) ($data['teamB_name'] ?? 'Team B'), ENT_QUOTES, 'UTF-8');
    $teamALogo = htmlspecialchars((string) ($data['teamA_logo'] ?? ''), ENT_QUOTES, 'UTF-8');
    $teamBLogo = htmlspecialchars((string) ($data['teamB_logo'] ?? ''), ENT_QUOTES, 'UTF-8');
    $teamAColor = sanitizeBannerColor($data['teamA_color'] ?? '#F59E0B', '#F59E0B');
    $teamBColor = sanitizeBannerColor($data['teamB_color'] ?? '#38BDF8', '#38BDF8');
    $dateTime = htmlspecialchars((string) ($data['date_time'] ?? 'Date TBA'), ENT_QUOTES, 'UTF-8');
    $venue = htmlspecialchars((string) ($data['venue'] ?? 'Venue TBA'), ENT_QUOTES, 'UTF-8');
    $matchType = htmlspecialchars((string) ($data['match_type'] ?? 'League Match'), ENT_QUOTES, 'UTF-8');

    $calendarIcon = buildMatchInfoIcon('calendar');
    $locationIcon = buildMatchInfoIcon('location');
    $trophyIcon = buildRankingCategoryIcon('pos');

    $html = "
    <div class='banner-container'>
        <div class='bg-scrim'></div>
        <div class='frame-border'></div>
        <div class='banner-content'>
            <div class='top-bar'>
                <div class='tournament-tag'>
                    <span class='tag-icon'>{$trophyIcon}</span>
                    <span>{$tournamentName}</span>
                </div>
                <div class='upcoming-pill'>
                    <span class='upcoming-dot'></span>
                    <span>UPCOMING MATCH</span>
                </div>
            </div>

            <div class='match-arena'>
                <div class='team-panel'>
                    <div class='logo-ring' style='border-color: {$teamAColor};'>
                        <div class='logo-wrapper'>
                            <img src='{$teamALogo}' alt='{$teamAName}' />
                        </div>
                    </div>
                    <div class='team-name'>{$teamAName}</div>
                    <div class='team-accent' style='background: {$teamAColor};'></div>
                </div>

                <div class='vs-hub'>
                    <div class='vs-badge'>VS</div>
                    <div class='match-type-pill'>{$matchType}</div>
                </div>

                <div class='team-panel'>
                    <div class='logo-ring' style='border-color: {$teamBColor};'>
                        <div class='logo-wrapper'>
                            <img src='{$teamBLogo}' alt='{$teamBName}' />
                        </div>
                    </div>
                    <div class='team-name'>{$teamBName}</div>
                    <div class='team-accent' style='background: {$teamBColor};'></div>
                </div>
            </div>

            <div class='match-footer'>
                <div class='footer-pill'>
                    <span class='footer-icon'>{$calendarIcon}</span>
                    <span>{$dateTime}</span>
                </div>
                <div class='footer-pill'>
                    <span class='footer-icon'>{$locationIcon}</span>
                    <span>{$venue}</span>
                </div>
            </div>
        </div>
    </div>";

    $cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? 'dffnuolqw';
    $stadiumBg = "https://res.cloudinary.com/{$cloudName}/image/upload/v1777031427/Night-Lights-at-Narendra-Modi-Stadium_cbq1o1.webp";
    $css = "
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800;900&display=swap');
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { width: 800px; height: 450px; font-family: 'Outfit', sans-serif; background: #050B16; overflow: hidden; }
    .banner-container {
        width: 800px; height: 450px; color: #F8FAFC; position: relative; overflow: hidden;
        background:
            radial-gradient(circle at 18% 52%, rgba(251, 191, 36, 0.14), transparent 36%),
            radial-gradient(circle at 82% 52%, rgba(56, 189, 248, 0.14), transparent 36%),
            linear-gradient(155deg, #071121 0%, #0D1D35 50%, #050C18 100%);
    }
    .banner-container::before {
        content: ''; position: absolute; inset: 0;
        background: url('{$stadiumBg}') center/cover no-repeat;
        opacity: 0.80; z-index: 0;
    }
    .bg-scrim {
        position: absolute; inset: 0; z-index: 1;
        background: linear-gradient(180deg, rgba(4, 9, 20, 0.42) 0%, rgba(4, 9, 20, 0.14) 50%, rgba(4, 9, 20, 0.56) 100%);
    }
    .frame-border {
        position: absolute; inset: 12px; z-index: 2; border-radius: 18px;
        border: 1px solid rgba(255, 255, 255, 0.14); pointer-events: none;
    }
    .banner-content {
        position: relative; z-index: 3; width: 100%; height: 100%;
        display: flex; flex-direction: column; justify-content: space-between;
        padding: 24px 34px 22px;
    }
    .top-bar {
        display: flex; align-items: center; justify-content: center; gap: 12px;
    }
    .tournament-tag {
        display: inline-flex; align-items: center; gap: 7px;
        background: rgba(15, 23, 42, 0.80); padding: 6px 16px; border-radius: 999px;
        font-weight: 700; font-size: 12.5px; color: #FDE68A; text-transform: uppercase; letter-spacing: 1.8px;
        border: 1px solid rgba(251, 191, 36, 0.40); box-shadow: 0 4px 14px rgba(0, 0, 0, 0.35);
    }
    .tag-icon { display: inline-flex; width: 15px; height: 15px; }
    .tag-icon svg { width: 15px; height: 15px; display: block; }
    .upcoming-pill {
        display: inline-flex; align-items: center; gap: 7px;
        background: rgba(245, 158, 11, 0.22); padding: 6px 14px; border-radius: 999px;
        font-weight: 800; font-size: 11.5px; color: #FDE68A; letter-spacing: 1.5px;
        border: 1px solid rgba(251, 191, 36, 0.50);
    }
    .upcoming-dot {
        width: 8px; height: 8px; border-radius: 50%; background: #F59E0B;
        box-shadow: 0 0 8px rgba(245, 158, 11, 0.9);
    }
    .match-arena {
        display: flex; align-items: flex-start; justify-content: space-between; gap: 18px;
        flex: 1; padding: 24px 20px 14px; margin: 12px 0;
        background: rgba(8, 15, 30, 0.12);
        border: 1px solid rgba(255, 255, 255, 0.14); border-radius: 18px;
        box-shadow: inset 0 1px 0 rgba(255, 255, 255, 0.08);
    }
    .team-panel {
        flex: 1; display: flex; flex-direction: column; align-items: center; justify-content: flex-start;
        text-align: center; min-width: 0; padding: 0 8px;
    }
    .logo-ring {
        width: 146px; height: 146px; border-radius: 50%; padding: 4px; flex-shrink: 0;
        border: 3px solid #FBBF24;
        display: flex; align-items: center; justify-content: center;
        margin: 0 auto 14px; background: rgba(15, 23, 42, 0.65);
        box-shadow: 0 12px 28px rgba(0, 0, 0, 0.60);
    }
    .logo-wrapper {
        width: 132px; height: 132px; border-radius: 50%; overflow: hidden; flex-shrink: 0;
        background: #FFFFFF; display: flex; align-items: center; justify-content: center;
        padding: 15px;
    }
    .logo-wrapper img {
        width: 100%; height: 100%; object-fit: contain; display: block;
    }
    .team-name {
        font-size: 21px; font-weight: 800; line-height: 1.2; color: #FFFFFF;
        text-shadow: 0 2px 12px rgba(0, 0, 0, 0.95), 0 0 6px rgba(0, 0, 0, 0.85);
        max-width: 248px; min-height: 50px; word-wrap: break-word;
        display: flex; align-items: center; justify-content: center;
    }
    .team-accent {
        width: 52px; height: 4px; border-radius: 999px; margin-top: 8px;
    }
    .vs-hub {
        display: flex; flex-direction: column; align-items: center; justify-content: flex-start;
        flex-shrink: 0; width: 146px; gap: 12px; padding-top: 40px;
    }
    .vs-badge {
        width: 70px; height: 70px; border-radius: 50%;
        display: flex; align-items: center; justify-content: center;
        font-size: 27px; font-weight: 900; letter-spacing: 1px; color: #FFFFFF;
        background: linear-gradient(135deg, #EF4444 0%, #B91C1C 100%);
        border: 2px solid rgba(255, 255, 255, 0.35);
        box-shadow: 0 0 0 6px rgba(239, 68, 68, 0.16), 0 10px 24px rgba(0, 0, 0, 0.50);
    }
    .match-type-pill {
        background: rgba(255, 255, 255, 0.12); border: 1px solid rgba(255, 255, 255, 0.24);
        color: #E2E8F0; padding: 5px 14px; border-radius: 999px;
        font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: 1.4px;
        white-space: nowrap;
    }
    .match-footer {
        display: flex; justify-content: center; gap: 12px; width: 100%; padding-top: 4px;
    }
    .footer-pill {
        display: inline-flex; align-items: center; gap: 8px;
        padding: 8px 20px; border-radius: 999px;
        background: rgba(15, 23, 42, 0.80); border: 1px solid rgba(148, 163, 184, 0.26);
        font-size: 15px; font-weight: 600; color: #F1F5F9;
        box-shadow: 0 4px 14px rgba(0, 0, 0, 0.32);
        max-width: 355px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .footer-icon { width: 18px; height: 18px; display: inline-flex; align-items: center; justify-content: center; flex-shrink: 0; }
    .footer-icon svg { width: 18px; height: 18px; display: block; }";

    $imageUrl = generateNotificationBannerViaApi($html, $css, 800, 450);
    return uploadNotificationBannerToCloudinary($imageUrl, 'match_announcements');
}

/**
 * Generates an open-stadium Qualified Teams Points Table banner from HTML/CSS
 */
function generatePointTableBanner($data)
{
    $tableName = htmlspecialchars((string) ($data['table_name'] ?? 'Points Table'), ENT_QUOTES, 'UTF-8');
    $teams = array_values((array) ($data['teams'] ?? []));
    $compact = count($teams) > 6;
    $trophyIcon = buildRankingCategoryIcon('pos');

    $rowsHtml = '';
    foreach ($teams as $team) {
        $isQualified = !empty($team['is_qualified']);
        $rowClass = $isQualified ? 'team-item qualified-row' : 'team-item';
        $pos = htmlspecialchars((string) ($team['pos'] ?? ''), ENT_QUOTES, 'UTF-8');
        $teamName = htmlspecialchars((string) ($team['team_name'] ?? 'Team'), ENT_QUOTES, 'UTF-8');
        $won = htmlspecialchars((string) ($team['won'] ?? 0), ENT_QUOTES, 'UTF-8');
        $lost = htmlspecialchars((string) ($team['lost'] ?? 0), ENT_QUOTES, 'UTF-8');
        $pts = htmlspecialchars((string) ($team['points'] ?? 0), ENT_QUOTES, 'UTF-8');
        $nrr = htmlspecialchars((string) ($team['nrr'] ?? '0.000'), ENT_QUOTES, 'UTF-8');
        $qBadge = $isQualified ? "<span class='q-badge'>Q</span>" : '';

        $rowsHtml .= "
        <div class='{$rowClass}'>
            <div class='pos'>{$pos}</div>
            <div class='name'>
                <span class='team-title'>{$teamName}</span>
                {$qBadge}
            </div>
            <div class='stat'>{$won}</div>
            <div class='stat'>{$lost}</div>
            <div class='stat pts'>{$pts}</div>
            <div class='stat nrr'>{$nrr}</div>
        </div>";
    }

    $compactClass = $compact ? 'is-compact' : '';
    $html = "
    <div class='banner-container {$compactClass}'>
        <div class='bg-scrim'></div>
        <div class='frame-border'></div>
        <div class='banner-content'>
            <div class='top-bar'>
                <div class='kicker-pill'>
                    <span class='kicker-icon'>{$trophyIcon}</span>
                    <span>QUALIFIED TEAMS STANDINGS</span>
                </div>
            </div>
            <div class='table-name'>{$tableName}</div>

            <div class='standings-wrap'>
                <div class='header-row'>
                    <div class='pos'>#</div>
                    <div class='name'>Team Name</div>
                    <div class='stat'>W</div>
                    <div class='stat'>L</div>
                    <div class='stat'>Pts</div>
                    <div class='stat nrr'>NRR</div>
                </div>
                <div class='teams-list'>
                    {$rowsHtml}
                </div>
            </div>
        </div>
    </div>";

    $cloudName = $_ENV['CLOUDINARY_CLOUD_NAME'] ?? 'dffnuolqw';
    $stadiumBg = "https://res.cloudinary.com/{$cloudName}/image/upload/v1778068401/cricket-46_1024422-11592_z50wdm.jpg";
    $css = "
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@500;600;700;800;900&display=swap');
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { width: 800px; height: 600px; font-family: 'Outfit', sans-serif; background: #050B16; overflow: hidden; }
    .banner-container {
        width: 800px; height: 600px; color: #FFFFFF; position: relative; overflow: hidden;
        background: linear-gradient(160deg, #071121 0%, #0D1D35 52%, #050C18 100%);
    }
    .banner-container::before {
        content: ''; position: absolute; inset: 0;
        background: url('{$stadiumBg}') center/cover no-repeat;
        opacity: 0.80; z-index: 0;
    }
    .bg-scrim {
        position: absolute; inset: 0; z-index: 1;
        background: linear-gradient(180deg, rgba(4, 9, 20, 0.44) 0%, rgba(4, 9, 20, 0.24) 50%, rgba(4, 9, 20, 0.56) 100%);
    }
    .frame-border {
        position: absolute; inset: 12px; z-index: 2; border-radius: 18px;
        border: 1px solid rgba(255, 255, 255, 0.14); pointer-events: none;
    }
    .banner-content {
        position: relative; z-index: 3; width: 100%; height: 100%;
        padding: 28px 38px 26px;
        display: flex; flex-direction: column; align-items: center;
    }
    .top-bar {
        display: flex; align-items: center; justify-content: center; margin-bottom: 8px;
    }
    .kicker-pill {
        display: inline-flex; align-items: center; gap: 7px;
        padding: 5px 15px; border-radius: 999px;
        background: rgba(15, 23, 42, 0.78); border: 1px solid rgba(251, 191, 36, 0.42);
        font-size: 11.5px; font-weight: 800; letter-spacing: 1.8px; color: #FDE68A;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.35);
    }
    .kicker-icon { width: 15px; height: 15px; display: inline-flex; }
    .kicker-icon svg { width: 100%; height: 100%; display: block; }
    .table-name {
        font-size: 36px; font-weight: 800; color: #FBBF24; text-transform: uppercase;
        text-align: center; letter-spacing: 1.2px; margin-bottom: 18px;
        text-shadow: 0 3px 14px rgba(0, 0, 0, 0.85);
    }
    .standings-wrap {
        width: 100%; flex: 1; display: flex; flex-direction: column;
    }
    .header-row {
        display: flex; align-items: center; width: 100%;
        background: rgba(15, 23, 42, 0.76);
        border: 1px solid rgba(255, 255, 255, 0.16);
        padding: 11px 18px; border-radius: 12px; margin-bottom: 10px;
        font-weight: 800; font-size: 14px; text-transform: uppercase; letter-spacing: 1.4px; color: #CBD5E1;
    }
    .teams-list {
        width: 100%; display: flex; flex-direction: column; gap: 8px;
    }
    .team-item {
        display: flex; align-items: center; width: 100%;
        background: rgba(15, 23, 42, 0.62);
        border: 1px solid rgba(255, 255, 255, 0.14);
        padding: 13px 18px; border-radius: 12px;
        font-size: 18px; font-weight: 700; color: #F8FAFC;
        box-shadow: 0 6px 16px rgba(0, 0, 0, 0.30);
    }
    .qualified-row {
        background: rgba(6, 78, 59, 0.72);
        border: 1px solid rgba(52, 211, 153, 0.52);
        box-shadow: inset 4px 0 0 #10B981, 0 8px 18px rgba(0, 0, 0, 0.35);
        color: #ECFDF5;
    }
    .is-compact .teams-list { gap: 6px; }
    .is-compact .team-item { padding: 9px 16px; font-size: 16px; }
    .pos { width: 48px; color: #94A3B8; font-weight: 800; }
    .qualified-row .pos { color: #6EE7B7; }
    .name {
        flex: 1; min-width: 0; display: flex; align-items: center; gap: 8px; padding-right: 10px;
    }
    .team-title {
        white-space: nowrap; overflow: hidden; text-overflow: ellipsis;
    }
    .q-badge {
        display: inline-flex; align-items: center; justify-content: center;
        padding: 2px 7px; border-radius: 6px; flex-shrink: 0;
        background: #10B981; color: #052E16;
        font-size: 11px; font-weight: 900; letter-spacing: 0.5px;
    }
    .stat { width: 66px; text-align: center; font-variant-numeric: tabular-nums; }
    .pts { color: #FBBF24; font-weight: 800; }
    .nrr { width: 96px; font-family: ui-monospace, SFMono-Regular, monospace; font-size: 15px; color: #E2E8F0; text-align: right; }";

    $imageUrl = generateNotificationBannerViaApi($html, $css, 800, 600);
    return uploadNotificationBannerToCloudinary($imageUrl, 'point_table_announcements');
}


if (!isset($_SESSION['role']) || $_SESSION['role'] !== 'admin') {
    header("Location: ../index.php");
    exit();
}

$success_msg = '';
$error_msg = '';

// Fetch upcoming matches for dropdown
$matches_stmt = $pdo->query("
    SELECT m.id, m.match_date, m.match_time, t1.team_name as t1_name, t2.team_name as t2_name 
    FROM matches m
    JOIN teams t1 ON m.team1_id = t1.id
    JOIN teams t2 ON m.team2_id = t2.id
    WHERE m.status = 'upcoming'
    ORDER BY m.match_date ASC, m.match_time ASC
");
$upcoming_matches = $matches_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch points tables for dropdown
$tables_stmt = $pdo->query("SELECT id, table_name FROM point_tables ORDER BY created_at DESC");
$points_tables = $tables_stmt->fetchAll(PDO::FETCH_ASSOC);


if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['send_notification'])) {
    $type = $_POST['notification_type'];
    $rankings = [];
    $title_msg = '';

    try {
        if ($type === 'batsman') {
            $title_msg = "🔥 The Elite Batting Leaderboard! 🔥";
            $stmt = $pdo->query("
                SELECT 
                    u.name as player_name, 
                    u.profile_image,
                    u.profile_image_url,
                    t.team_name,
                    t.team_color,
                    SUM(
                        ms.runs_scored 
                        + CASE 
                            WHEN ms.balls_faced > 0 AND (ms.runs_scored / ms.balls_faced * 100) >= 160 THEN 15
                            WHEN ms.balls_faced > 0 AND (ms.runs_scored / ms.balls_faced * 100) >= 140 THEN 10
                            WHEN ms.balls_faced > 0 AND (ms.runs_scored / ms.balls_faced * 100) >= 120 THEN 5
                            ELSE 0
                          END 
                        + (ms.fours * 1 + ms.sixes * 2) 
                        + CASE 
                            WHEN ms.runs_scored >= 100 THEN 20
                            WHEN ms.runs_scored >= 50 THEN 12
                            WHEN ms.runs_scored >= 30 THEN 5
                            ELSE 0
                          END 
                        + CASE 
                            WHEN ms.runs_scored = 0 AND EXISTS (
                                SELECT 1 FROM ball_by_ball bbb 
                                WHERE bbb.match_id = ms.match_id 
                                AND bbb.wicket_player_id = ms.player_id
                            ) THEN -5
                            ELSE 0
                          END 
                        + CASE 
                            WHEN m.winner_id = ms.team_id THEN 5
                            ELSE 0
                          END 
                    ) as best_batter_score
                FROM match_statistics ms
                JOIN users u ON ms.player_id = u.id
                JOIN matches m ON ms.match_id = m.id
                LEFT JOIN teams t ON ms.team_id = t.id
                WHERE ms.balls_faced > 0 AND m.status = 'completed'
                GROUP BY u.id, u.name, u.profile_image, u.profile_image_url, t.team_name, t.team_color
                ORDER BY best_batter_score DESC, 
                         (SUM(ms.runs_scored) / NULLIF(SUM(ms.balls_faced), 0) * 100) DESC, 
                         SUM(ms.runs_scored) DESC
                LIMIT 3
            ");
            $rankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } elseif ($type === 'bowler') {
            $title_msg = "🎯 Bowling Masters Revealed! 🎯";
            $stmt = $pdo->query("
                SELECT 
                    u.name as player_name, 
                    u.profile_image,
                    u.profile_image_url,
                    t.team_name,
                    t.team_color,
                    SUM(
                        (ms.wickets_taken * 25) 
                        + CASE 
                            WHEN ms.overs_bowled >= 2.0 THEN
                                CASE 
                                    WHEN (ms.runs_conceded * 6 / NULLIF(match_balls, 0)) <= 5.00 THEN 15
                                    WHEN (ms.runs_conceded * 6 / NULLIF(match_balls, 0)) <= 6.50 THEN 10
                                    WHEN (ms.runs_conceded * 6 / NULLIF(match_balls, 0)) <= 7.50 THEN 5
                                    ELSE 0
                                END
                            ELSE 0
                          END 
                        + (ms.maidens * 10) 
                        + CASE 
                            WHEN ms.wickets_taken >= 5 THEN 25
                            WHEN ms.wickets_taken = 4 THEN 15
                            WHEN ms.wickets_taken = 3 THEN 10
                            ELSE 0
                          END 
                        + CASE 
                            WHEN match_dot_balls >= 20 THEN 15
                            WHEN match_dot_balls >= 15 THEN 10
                            WHEN match_dot_balls >= 10 THEN 5
                            ELSE 0
                          END 
                        + CASE WHEN m.winner_id = ms.team_id THEN 5 ELSE 0 END 
                    ) as best_bowler_score
                FROM (
                    SELECT ms.*, 
                        (FLOOR(ms.overs_bowled) * 6 + ROUND((ms.overs_bowled - FLOOR(ms.overs_bowled)) * 10)) as match_balls,
                        (SELECT COUNT(*) FROM ball_by_ball bbb 
                            WHERE bbb.match_id = ms.match_id 
                            AND bbb.bowler_id = ms.player_id 
                            AND bbb.runs_scored = 0 
                            AND (bbb.extra_type IS NULL OR bbb.extra_type NOT IN ('wide', 'no ball'))
                        ) as match_dot_balls
                    FROM match_statistics ms
                ) ms
                JOIN users u ON ms.player_id = u.id
                JOIN matches m ON ms.match_id = m.id
                LEFT JOIN teams t ON ms.team_id = t.id
                WHERE ms.match_balls > 0 AND m.status = 'completed'
                GROUP BY u.id, u.name, u.profile_image, u.profile_image_url, t.team_name, t.team_color
                HAVING best_bowler_score > 0
                ORDER BY best_bowler_score DESC, 
                         SUM(ms.wickets_taken) DESC
                LIMIT 3
            ");
            $rankings = $stmt->fetchAll(PDO::FETCH_ASSOC);

        } elseif ($type === 'pos') {
            $title_msg = "🏆 Ultimate MVP Race: Player of the Series! 🏆";

            // Replicate POS logic briefly
            $matches_stmt = $pdo->query("SELECT id, winner_id FROM matches WHERE status = 'completed'");
            $completed_matches = $matches_stmt->fetchAll(PDO::FETCH_KEY_PAIR);

            if (!empty($completed_matches)) {
                $completed_ids_str = implode(',', array_keys($completed_matches));
                $stats_stmt = $pdo->query("SELECT * FROM match_statistics WHERE match_id IN ($completed_ids_str)");
                $all_stats = $stats_stmt->fetchAll(PDO::FETCH_ASSOC);

                $fielding_stmt = $pdo->query("
                    SELECT match_id, fielder_id, 
                           COUNT(CASE WHEN wicket_type='caught' THEN 1 END) as catches,
                           COUNT(CASE WHEN wicket_type='run out' THEN 1 END) as run_outs,
                           COUNT(CASE WHEN wicket_type='stumped' THEN 1 END) as stumpings
                    FROM ball_by_ball 
                    WHERE match_id IN ($completed_ids_str) AND fielder_id IS NOT NULL 
                    GROUP BY match_id, fielder_id
                ");
                $all_fielding = $fielding_stmt->fetchAll(PDO::FETCH_ASSOC);

                $wicket_stmt = $pdo->query("SELECT match_id, wicket_player_id FROM ball_by_ball WHERE match_id IN ($completed_ids_str) AND wicket_player_id IS NOT NULL");
                $dismissals = $wicket_stmt->fetchAll(PDO::FETCH_ASSOC);
                $out_map = [];
                foreach ($dismissals as $d) {
                    $out_map[$d['match_id']][$d['wicket_player_id']] = true;
                }

                $players_stmt = $pdo->query("
                    SELECT u.id, u.name, u.profile_image, u.profile_image_url, tp.team_id, t.team_name, t.team_color
                    FROM users u 
                    LEFT JOIN team_players tp ON u.id = tp.player_id
                    LEFT JOIN teams t ON tp.team_id = t.id 
                    WHERE u.role='player'
                ");
                $all_players = $players_stmt->fetchAll(PDO::FETCH_ASSOC);
                $player_info = [];
                $player_data = [];
                foreach ($all_players as $p) {
                    $player_info[$p['id']] = $p;
                    $player_data[$p['id']] = ['matches' => []];
                }

                foreach ($all_stats as $s) {
                    $pid = $s['player_id'];
                    $mid = $s['match_id'];
                    if (!isset($player_data[$pid]))
                        continue;
                    if (!isset($player_data[$pid]['matches'][$mid])) {
                        $player_data[$pid]['matches'][$mid] = ['bat' => ['runs' => 0, 'balls' => 0], 'bowl' => ['wickets' => 0, 'conceded' => 0, 'legal_balls' => 0], 'field' => ['catches' => 0, 'run_outs' => 0, 'stumpings' => 0]];
                    }
                    $player_data[$pid]['matches'][$mid]['bat']['runs'] += $s['runs_scored'];
                    $player_data[$pid]['matches'][$mid]['bat']['balls'] += $s['balls_faced'];
                    $player_data[$pid]['matches'][$mid]['bowl']['wickets'] += $s['wickets_taken'];
                    $player_data[$pid]['matches'][$mid]['bowl']['conceded'] += $s['runs_conceded'];
                    $parts = explode('.', (string) ($s['overs_bowled'] ?? '0.0'));
                    $balls = ((int) $parts[0] * 6) + (int) ($parts[1] ?? 0);
                    $player_data[$pid]['matches'][$mid]['bowl']['legal_balls'] += $balls;
                }

                foreach ($all_fielding as $f) {
                    $pid = $f['fielder_id'];
                    $mid = $f['match_id'];
                    if (!isset($player_data[$pid]))
                        continue;
                    if (!isset($player_data[$pid]['matches'][$mid])) {
                        $player_data[$pid]['matches'][$mid] = ['bat' => ['runs' => 0, 'balls' => 0], 'bowl' => ['wickets' => 0, 'conceded' => 0, 'legal_balls' => 0], 'field' => ['catches' => 0, 'run_outs' => 0, 'stumpings' => 0]];
                    }
                    $player_data[$pid]['matches'][$mid]['field'] = ['catches' => $f['catches'], 'run_outs' => $f['run_outs'], 'stumpings' => $f['stumpings']];
                }

                $scores = [];
                foreach ($player_data as $pid => $data) {
                    $total_points = 0;
                    $matches_played = count($data['matches']);
                    if ($matches_played === 0)
                        continue;

                    $matches_30_runs = 0;
                    $matches_with_wickets = 0;

                    foreach ($data['matches'] as $mid => $m_stats) {
                        $match_points = 0;
                        $runs = $m_stats['bat']['runs'] ?? 0;
                        $balls = $m_stats['bat']['balls'] ?? 0;
                        $is_out = isset($out_map[$mid][$pid]);

                        $match_points += $runs;
                        if ($runs >= 100)
                            $match_points += 20;
                        elseif ($runs >= 50)
                            $match_points += 10;
                        if ($balls > 0) {
                            $sr = ($runs / $balls) * 100;
                            if ($sr >= 150)
                                $match_points += 10;
                            elseif ($sr >= 120)
                                $match_points += 5;
                        }
                        if ($runs == 0 && $is_out)
                            $match_points -= 5;

                        $wickets = $m_stats['bowl']['wickets'] ?? 0;
                        $conceded = $m_stats['bowl']['conceded'] ?? 0;
                        $legal_balls = $m_stats['bowl']['legal_balls'] ?? 0;

                        $match_points += ($wickets * 25);
                        if ($wickets >= 5)
                            $match_points += 20;
                        elseif ($wickets >= 3)
                            $match_points += 10;
                        if ($legal_balls >= 12) {
                            $econ = ($conceded / $legal_balls) * 6;
                            if ($econ <= 6.0)
                                $match_points += 10;
                            elseif ($econ <= 7.5)
                                $match_points += 5;
                        }

                        $catches = $m_stats['field']['catches'] ?? 0;
                        $runouts = $m_stats['field']['run_outs'] ?? 0;
                        $stumps = $m_stats['field']['stumpings'] ?? 0;
                        $match_points += ($catches * 8) + ($runouts * 12) + ($stumps * 10);

                        $p_team = $player_info[$pid]['team_id'];
                        if (isset($completed_matches[$mid]) && $completed_matches[$mid] == $p_team) {
                            $match_points += 5;
                        }

                        $total_points += $match_points;
                        if ($runs >= 30)
                            $matches_30_runs++;
                        if ($wickets >= 1)
                            $matches_with_wickets++;
                    }

                    if ($matches_played >= 3)
                        $total_points += 10;
                    if ($matches_30_runs >= 3)
                        $total_points += 10;
                    if ($matches_with_wickets >= 3)
                        $total_points += 10;

                    if ($total_points > 0) {
                        $scores[$pid] = $total_points;
                        $rankings_data[$pid] = [
                            'player_name' => $player_info[$pid]['name'],
                            'team_name' => $player_info[$pid]['team_name'] ?: 'No Team',
                            'team_color' => $player_info[$pid]['team_color'] ?: '#fbbf24',
                            'profile_image' => $player_info[$pid]['profile_image'],
                            'profile_image_url' => $player_info[$pid]['profile_image_url'],
                            'score' => $total_points
                        ];
                    }
                }

                arsort($scores);
                $rankings = [];
                $count = 0;
                foreach ($scores as $pid => $pt) {
                    $rankings[] = $rankings_data[$pid];
                    $count++;
                    if ($count >= 3)
                        break;
                }
            }
        } elseif ($type === 'match_announcement') {
            if (empty($_POST['match_id'])) {
                $error_msg = "Please select a match first.";
            } else {
                $match_id = (int) $_POST['match_id'];
                $stmt = $pdo->prepare("
                    SELECT m.*, 
                           t1.team_name as t1n, t1.team_code as t1c, t1.team_logo_public_id as t1l, t1.team_color as t1col,
                           t2.team_name as t2n, t2.team_code as t2c, t2.team_logo_public_id as t2l, t2.team_color as t2col,
                           tn.tournament_name, tn.tournament_logo_public_id
                    FROM matches m 
                    JOIN teams t1 ON m.team1_id = t1.id 
                    JOIN teams t2 ON m.team2_id = t2.id 
                    LEFT JOIN tournaments tn ON m.tournament_id = tn.id
                    WHERE m.id = ?");
                $stmt->execute([$match_id]);
                $match = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($match) {
                    $match_date_fmt = date("F j, Y", strtotime($match['match_date']));
                    $match_time_fmt = date("h:i A", strtotime($match['match_time']));
                    
                    $title_msg = "Next Match: {$match['t1c']} VS {$match['t2c']}";
                    $content_msg = "{$match['t1n']} VS {$match['t2n']}, be ready guys!";

                    $target_player_ids = getPlayerIdsForTeams($pdo, [$match['team1_id'], $match['team2_id']]);

                    if (!empty($target_player_ids)) {
                        $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
                        $host = $_SERVER['HTTP_HOST'];
                        $base_url = "$protocol://$host/CPT_LEAGUE/";

                        // Fetch Tournament Logo for large_icon
                        $tournament_logo_url = $match['tournament_logo_public_id'] ? "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . $match['tournament_logo_public_id'] : ($base_url . "assets/images/logo.jpg");

                        // Prepare data for the banner
                        $banner_data = [
                            'tournament_name' => $match['tournament_name'] ?: 'Cricket Tournament',
                            'teamA_name' => $match['t1n'],
                            'teamB_name' => $match['t2n'],
                            'teamA_logo' => "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . ($match['t1l'] ?: 'default_team_logo'),
                            'teamB_logo' => "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . ($match['t2l'] ?: 'default_team_logo'),
                            'teamA_color' => $match['t1col'] ?: '#fbbf24',
                            'teamB_color' => $match['t2col'] ?: '#fbbf24',
                            'date_time' => date('d M, Y', strtotime($match['match_date'])) . " | " . $match_time_fmt,
                            'venue' => $match['venue'],
                            'match_type' => $match['match_type']
                        ];

                        $match_banner = generateMatchBanner($banner_data);

                        sendOneSignalNotification(
                            $target_player_ids,
                            $title_msg,
                            $content_msg,
                            [
                                'type' => 'match_announcement',
                                'match_id' => $match_id,
                                'big_picture' => $match_banner ?: ($base_url . "assets/images/cricket-bg.jpg"),
                                'large_icon' => $tournament_logo_url,
                                'small_icon' => 'ic_stat_notify',
                                'android_sound' => 'notification_sound'
                            ],
                            $base_url . "view/view_match.php?id=$match_id"
                        );
                        $success_msg = "Match announcement sent successfully to the playing teams!";
                    } else {
                        $error_msg = "No devices found for the players in this match.";
                    }
                }
            }
        } elseif ($type === 'qualify_teams') {
            if (empty($_POST['table_id'])) {
                $error_msg = "Please select a points table first.";
            } else {
                $table_id = (int) $_POST['table_id'];
                $stmt = $pdo->prepare("
                    SELECT pt.*, t.tournament_name, t.tournament_logo_public_id 
                    FROM point_tables pt
                    LEFT JOIN tournaments t ON pt.tournament_id = t.id
                    WHERE pt.id = ?
                ");
                $stmt->execute([$table_id]);
                $table = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($table) {
                    ensurePointTableSchema($pdo);
                    $stmt = $pdo->prepare("
                        SELECT t.id, t.team_name, t.team_code, t.team_logo
                        FROM point_table_entries pte
                        JOIN teams t ON pte.team_id = t.id
                        WHERE pte.point_table_id = ?
                        ORDER BY t.team_name
                    ");
                    $stmt->execute([$table_id]);
                    $teams = $stmt->fetchAll(PDO::FETCH_ASSOC);

                    $computedStandings = computePointTableStandings($pdo, $table, $teams, false);
                    $table_data = array_map(static function (array $row): array {
                        return [
                            'team_name' => $row['team_name'],
                            'won' => $row['won'],
                            'lost' => $row['lost'] + $row['draw'] + $row['nr'],
                            'points' => $row['points'],
                            'nrr' => number_format($row['nrr'], 3),
                        ];
                    }, $computedStandings);

                    $qualify_count = $table['qualify_count'] ?? 4;
                    
                    // Prepare data for Point Table Banner
                    $banner_teams = [];
                    foreach($table_data as $index => $row) {
                        $banner_teams[] = [
                            'pos' => $index + 1,
                            'team_name' => $row['team_name'],
                            'won' => $row['won'],
                            'lost' => $row['lost'],
                            'points' => $row['points'],
                            'nrr' => $row['nrr'],
                            'is_qualified' => ($index < $qualify_count)
                        ];
                    }

                    $table_name = $table['table_name'];
                    $title_msg = $table_name;
                    $content_msg = "Check out the latest standings for {$table_name}! Top teams are moving closer to the finals. 🏆🏏";

                    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
                    $host = $_SERVER['HTTP_HOST'];
                    $base_url = "$protocol://$host/CPT_LEAGUE/";

                    $pt_banner = generatePointTableBanner([
                        'table_name' => $table_name,
                        'teams' => $banner_teams
                    ]);

                    $tournament_logo_url = $table['tournament_logo_public_id'] ? "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . $table['tournament_logo_public_id'] : ($base_url . "assets/images/logo.jpg");

                    $registered_player_ids = $pdo->query("SELECT onesignal_player_id FROM user_devices WHERE user_id IS NOT NULL AND onesignal_player_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
                    $guest_player_ids = getGuestPlayerIds($pdo);
                    $all_player_ids = array_unique(array_merge($registered_player_ids, $guest_player_ids));

                    if (!empty($all_player_ids)) {
                        sendOneSignalNotification(
                            $all_player_ids,
                            $title_msg,
                            $content_msg,
                            [
                                'type' => 'qualified_teams',
                                'table_id' => $table_id,
                                'big_picture' => $pt_banner ?: ($base_url . "assets/images/home_bg.jpg"),
                                'large_icon' => $tournament_logo_url,
                                'small_icon' => 'ic_stat_notify',
                                'android_sound' => 'notification_sound'
                            ],
                            $base_url . "view/view_point_table.php?id=$table_id"
                        );
                        $success_msg = "Point table announcement sent successfully to all members!";
                    } else {
                        $error_msg = "No devices found to send notifications.";
                    }
                }
            }
        }

        // Build the content msg
        if ($type === 'batsman' || $type === 'bowler' || $type === 'pos') {
            // Build the content msg
            $content_msg = "";
            if ($type === 'batsman') {
                $content_msg = "The runs are flowing! Here are the top performers dominating the crease. Who will claim the Orange Cap? 🏏✨\n\n";
            } elseif ($type === 'bowler') {
                $content_msg = "Precision, pace, and spin! These bowling titans are tearing through line-ups. Check out the current wicket-takers. ⚡️🔥\n\n";
            } elseif ($type === 'pos') {
                $content_msg = "The battle for glory is heating up! These all-round superstars are leading the charge for the Ultimate Trophy. 🌟🥇\n\n";
            }

            $count = 1;
            $top_score = 0;
            $medals = [1 => "\u{1F947}", 2 => "\u{1F948}", 3 => "\u{1F949}"];

            foreach ($rankings as $index => $row) {
                $p_name = $row['player_name'];
                $t_name = $row['team_name'] ?: 'No Team';
                $score = 0;

                if ($type === 'batsman')
                    $score = $row['best_batter_score'];
                elseif ($type === 'bowler')
                    $score = $row['best_bowler_score'];
                elseif ($type === 'pos')
                    $score = $row['score'];

                if ($index === 0)
                    $top_score = $score;

                $medal_emoji = $medals[$count] ?? '';
                $content_msg .= "Rank- $count $medal_emoji $p_name ($t_name) - " . number_format($score, 0) . " points\n";
                $count++;
            }

            if ($count > 1) { // We got at least 1 ranking
                $registered_player_ids = $pdo->query("SELECT onesignal_player_id FROM user_devices WHERE user_id IS NOT NULL AND onesignal_player_id IS NOT NULL")->fetchAll(PDO::FETCH_COLUMN);
                $guest_player_ids = getGuestPlayerIds($pdo);
                $all_player_ids = array_unique(array_merge($registered_player_ids, $guest_player_ids));

                if (!empty($all_player_ids)) {
                    $protocol = (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') ? "https" : "http";
                    $host = $_SERVER['HTTP_HOST'];
                    $base_url = "$protocol://$host/CPT_LEAGUE/";

                    $target_url = "";
                    if ($type === 'batsman')
                        $target_url = $base_url . "NavBarList/best_batter_ranking.php";
                    elseif ($type === 'bowler')
                        $target_url = $base_url . "NavBarList/best_bowler_ranking.php";
                    elseif ($type === 'pos')
                        $target_url = $base_url . "NavBarList/pos_ranking.php";

                    $ranking_icon = $base_url . "assets/images/logo.jpg";
                    $ranking_banner = $base_url . "assets/images/cricket-bg.jpg";

                    if ($type === 'batsman') {
                        $ranking_icon = $base_url . "assets/images/batting.jpg";
                        $banner_title = "Best Batting Ranking";
                    } elseif ($type === 'bowler') {
                        $ranking_icon = $base_url . "assets/images/bowling.jpg";
                        $banner_title = "Best Bowling Ranking";
                    } elseif ($type === 'pos') {
                        $banner_title = "Player of Series Ranking";
                    }

                    // Fetch Tournament Logo for large_icon
                    $t_logo_stmt = $pdo->query("SELECT tournament_logo_public_id FROM tournaments WHERE tournament_logo_public_id IS NOT NULL AND tournament_logo_public_id != '' ORDER BY created_at DESC LIMIT 1");
                    $t_logo_id = $t_logo_stmt->fetchColumn();
                    $tournament_logo_url = $t_logo_id ? "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . $t_logo_id : ($base_url . "assets/images/logo.jpg");

                    // Prepare Top 3 Players Data for the Banner
                    $banner_players = [];
                    foreach (array_slice($rankings, 0, 3) as $row) {
                        $p_score = 0;
                        if ($type === 'batsman') $p_score = $row['best_batter_score'];
                        elseif ($type === 'bowler') $p_score = $row['best_bowler_score'];
                        elseif ($type === 'pos') $p_score = $row['score'];

                        $p_img = $row['profile_image_url'] ?? null;
                        if (!$p_img && !empty($row['profile_image'])) {
                            $rawImg = trim((string) $row['profile_image']);
                            if (preg_match('/^https?:\/\//i', $rawImg)) {
                                $p_img = $rawImg;
                            } elseif (str_contains($rawImg, '/')) {
                                $p_img = "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . ltrim($rawImg, '/');
                            } elseif (is_file(__DIR__ . '/../uploads/users/' . basename($rawImg))) {
                                $p_img = $base_url . "uploads/users/" . rawurlencode(basename($rawImg));
                            } else {
                                $p_img = "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/" . $rawImg;
                            }
                        }
                        if (!$p_img) $p_img = "https://res.cloudinary.com/" . ($_ENV['CLOUDINARY_CLOUD_NAME'] ?? "dffnuolqw") . "/image/upload/v1745678901/default_user_ovz6zt.png";

                        $banner_players[] = [
                            'player_name' => $row['player_name'],
                            'team_name' => $row['team_name'] ?: 'No Team',
                            'team_color' => $row['team_color'] ?? '#fbbf24',
                            'player_image' => $p_img,
                            'score' => number_format($p_score, 0)
                        ];
                    }

                    $ranking_banner = generateRankingBanner([
                        'title' => $banner_title,
                        'type' => $type,
                        'players' => $banner_players
                    ]);

                    if (!$ranking_banner) {
                        $ranking_banner = $base_url . "assets/images/cricket-bg.jpg";
                    }

                    sendOneSignalNotification(
                        $all_player_ids,
                        $title_msg,
                        trim($content_msg),
                        [
                            'type' => 'ranking_announcement',
                            'large_icon' => $tournament_logo_url,
                            'small_icon' => 'ic_stat_notify',
                            'android_sound' => 'notification_sound',
                            'big_picture' => $ranking_banner
                        ],
                        $target_url
                    );
                    $success_msg = "Notification sent to all members successfully!";
                } else {
                    $error_msg = "No devices found to send notifications.";
                }
            } else {
                $error_msg = "No ranking data available to send.";
            }
        }

    } catch (Exception $e) {
        $error_msg = "Error: " . $e->getMessage();
    }
}

$page_title = "Notifications Manager";
require_once '../includes/header.php';
?>

<style>
    @import url('https://fonts.googleapis.com/css2?family=Outfit:wght@300;400;500;600;700;800&display=swap');

    body {
        font-family: 'Outfit', sans-serif;
        background-color: #f8fafc;
    }

    .page-header {
        background: linear-gradient(135deg, #6366f1 0%, #4f46e5 100%);
        color: white;
        padding: 3rem 1rem;
        margin-bottom: 2rem;
        border-radius: 0 0 2rem 2rem;
        box-shadow: 0 10px 30px rgba(99, 102, 241, 0.2);
    }

    .table-card {
        background: white;
        border-radius: 1.5rem;
        border: none;
        box-shadow: 0 15px 35px rgba(0, 0, 0, 0.05);
        overflow: hidden;
    }

    .table thead th {
        background-color: #f1f5f9;
        font-weight: 700;
        text-transform: uppercase;
        font-size: 0.85rem;
        letter-spacing: 0.5px;
        color: #475569;
        padding: 1rem;
        border-bottom: 2px solid #e2e8f0;
    }

    .table tbody td {
        padding: 1.2rem 1rem;
        vertical-align: middle;
        border-bottom: 1px solid #f1f5f9;
        color: #334155;
        font-weight: 500;
    }

    .table tbody tr:last-child td {
        border-bottom: none;
    }

    .table tbody tr {
        transition: all 0.2s ease;
    }

    .table tbody tr:hover {
        background-color: #f8fafc;
    }

    .btn-send {
        background: linear-gradient(135deg, #10b981 0%, #059669 100%);
        color: white;
        border: none;
        border-radius: 50px;
        padding: 0.6rem 1.5rem;
        font-weight: 600;
        font-size: 0.9rem;
        transition: all 0.3s ease;
        box-shadow: 0 4px 15px rgba(16, 185, 129, 0.2);
    }

    .btn-send:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 25px rgba(16, 185, 129, 0.3);
        color: white;
    }

    .btn-send i {
        margin-right: 0.5rem;
    }

    .icon-wrapper {
        width: 45px;
        height: 45px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        font-size: 1.2rem;
        margin-right: 1rem;
    }

    .icon-bat {
        background: #e0e7ff;
        color: #4f46e5;
    }

    .icon-bowl {
        background: #dcfce7;
        color: #16a34a;
    }

    .icon-pos {
        background: #fef3c7;
        color: #d97706;
    }

    /* Mobile Responsive Styles (<460px, <400px) */
    @media (max-width: 460px) {
        .page-header {
            padding: 1.5rem 1rem;
            border-radius: 0 0 1rem 1rem;
        }

        .page-header h1 {
            font-size: 1.4rem;
        }

        .table thead {
            display: none;
        }

        .table tbody td {
            padding: 0.8rem 0.5rem;
            vertical-align: middle;
        }

        .table tbody td:first-child {
            display: none;
            /* Hide S.No to save horizontal space */
        }

        .icon-wrapper {
            width: 35px;
            height: 35px;
            font-size: 1rem;
            margin-right: 0.5rem;
            flex-shrink: 0;
        }

        .table tbody td h6 {
            font-size: 0.85rem;
            line-height: 1.2;
            margin-bottom: 0.2rem !important;
        }

        .table tbody td small {
            font-size: 0.7rem;
            line-height: 1.2;
        }

        .btn-send {
            padding: 0.5rem 0.8rem;
            font-size: 0.8rem;
            white-space: nowrap;
        }
    }

    @media (max-width: 400px) {
        .page-header h1 {
            font-size: 1.25rem;
        }

        .icon-wrapper {
            width: 30px;
            height: 30px;
            font-size: 0.9rem;
            margin-right: 0.4rem;
        }

        .table tbody td h6 {
            font-size: 0.8rem;
        }

        .table tbody td small {
            font-size: 0.65rem;
        }

        .btn-send {
            padding: 0.4rem 0.6rem;
            font-size: 0.75rem;
        }

        .btn-send i {
            margin-right: 0.2rem;
        }
    }

    .btn-send:disabled {
        opacity: 0.85;
        cursor: wait;
        transform: none;
        box-shadow: 0 4px 15px rgba(16, 185, 129, 0.2);
    }
</style>

<div class="page-header px-4">
    <div class="row align-items-center">
        <div class="col-md-2 col-12 text-start mb-3 mb-md-0">
            <a href="../admin/admin_dashboard.php" class="btn btn-link text-white text-decoration-none p-0">
                <i class="fas fa-arrow-left me-1"></i> Dashboard
            </a>
        </div>
        <div class="col-md-8 col-12 text-center">
            <h1 class="fw-bold mb-0">Notifications Manager</h1>
        </div>
        <div class="col-md-2 d-none d-md-block"></div>
    </div>
    <p class="opacity-75 mb-0 mt-2 text-center">Broadcast latest ranking updates to all users</p>
</div>

<div class="container mb-5">
    <?php if ($success_msg): ?>
        <div class="alert alert-success rounded-4 border-0 shadow-sm mb-4 d-flex align-items-center" id="autoDismissAlert">
            <i class="fas fa-check-circle fs-4 me-3"></i>
            <div><?= htmlspecialchars($success_msg) ?></div>
        </div>
        <script>
            setTimeout(function () {
                var alertBox = document.getElementById('autoDismissAlert');
                if (alertBox) {
                    alertBox.style.transition = 'opacity 0.5s ease';
                    alertBox.style.opacity = '0';
                    setTimeout(() => alertBox.remove(), 500);
                }
            }, 3000);
        </script>
    <?php endif; ?>

    <?php if ($error_msg): ?>
        <div class="alert alert-danger rounded-4 border-0 shadow-sm mb-4 d-flex align-items-center">
            <i class="fas fa-exclamation-circle fs-4 me-3"></i>
            <div><?= htmlspecialchars($error_msg) ?></div>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-xl-10">
            <div class="table-card">
                <div class="table-responsive">
                    <table class="table mb-0">
                        <thead>
                            <tr>
                                <th class="text-center" style="width: 80px;">S.No</th>
                                <th>Notification Name</th>
                                <th class="text-end" style="width: 200px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <!-- Best Batsman -->
                            <tr>
                                <td class="text-center fw-bold text-muted">1</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="icon-wrapper icon-bat">
                                            <i class="fas fa-baseball-bat-ball"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-dark">Best Batsman Ranking Notification</h6>
                                            <small class="text-muted">Sends top 3 batters to all members</small>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="">
                                        <input type="hidden" name="notification_type" value="batsman">
                                        <button type="submit" name="send_notification" class="btn btn-send"
                                            onclick="return confirm('Send Best Batsman ranking to all members?');">
                                            <i class="fas fa-paper-plane"></i> Send
                                        </button>
                                    </form>
                                </td>
                            </tr>

                            <!-- Best Bowler -->
                            <tr>
                                <td class="text-center fw-bold text-muted">2</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="icon-wrapper icon-bowl">
                                            <i class="fas fa-bowling-ball"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-dark">Best Bowler Ranking Notification</h6>
                                            <small class="text-muted">Sends top 3 bowlers to all members</small>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="">
                                        <input type="hidden" name="notification_type" value="bowler">
                                        <button type="submit" name="send_notification" class="btn btn-send"
                                            onclick="return confirm('Send Best Bowler ranking to all members?');">
                                            <i class="fas fa-paper-plane"></i> Send
                                        </button>
                                    </form>
                                </td>
                            </tr>

                            <!-- Player of the Series -->
                            <tr>
                                <td class="text-center fw-bold text-muted">3</td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="icon-wrapper icon-pos">
                                            <i class="fas fa-trophy"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-dark">Player of the Series Notification</h6>
                                            <small class="text-muted">Sends top 3 POS players to all members</small>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <form method="POST" action="">
                                        <input type="hidden" name="notification_type" value="pos">
                                        <button type="submit" name="send_notification" class="btn btn-send"
                                            onclick="return confirm('Send Player of the Series ranking to all members?');">
                                            <i class="fas fa-paper-plane"></i> Send
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <!-- Match Announcement -->
                            <tr>
                                <td class="text-center fw-bold text-muted">4</td>
                                <td>
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="icon-wrapper icon-bat" style="background:#e0f2fe; color:#0284c7;">
                                            <i class="fas fa-calendar-check"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-dark">Match Announcement Notification</h6>
                                            <small class="text-muted">Sends a reminder to teams of an upcoming
                                                match</small>
                                        </div>
                                    </div>
                                    <form method="POST" action=""
                                        class="d-flex mt-2 align-items-center gap-2 flex-wrap">
                                        <input type="hidden" name="notification_type" value="match_announcement">
                                        <select name="match_id" class="form-select form-select-sm border shadow-sm"
                                            style="max-width: 350px;" required>
                                            <option value="">Select a match</option>
                                            <?php foreach ($upcoming_matches as $match): ?>
                                                <option value="<?= $match['id'] ?>">
                                                    <?= htmlspecialchars($match['t1_name'] . " vs " . $match['t2_name'] . ", " . date('M d H:i', strtotime($match['match_date'] . ' ' . $match['match_time']))) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="send_notification" class="btn btn-send py-1 px-3"
                                            onclick="return confirm('Send match announcement to playing teams?');"
                                            style="font-size:0.8rem;">
                                            <i class="fas fa-paper-plane mb-0"></i> Send
                                        </button>
                                    </form>
                                </td>
                                <td></td>
                            </tr>

                            <!-- Point Table Qualify Teams -->
                            <tr>
                                <td class="text-center fw-bold text-muted">5</td>
                                <td>
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="icon-wrapper icon-pos" style="background:#dcfce7; color:#15803d;">
                                            <i class="fas fa-list-ol"></i>
                                        </div>
                                        <div>
                                            <h6 class="mb-0 fw-bold text-dark">Point Table Qualified Teams Announcement
                                            </h6>
                                            <small class="text-muted">Sends the list of qualified teams to all
                                                members</small>
                                        </div>
                                    </div>
                                    <form method="POST" action=""
                                        class="d-flex mt-2 align-items-center gap-2 flex-wrap">
                                        <input type="hidden" name="notification_type" value="qualify_teams">
                                        <select name="table_id" class="form-select form-select-sm border shadow-sm"
                                            style="max-width: 350px;" required>
                                            <option value="">Select a Points Table</option>
                                            <?php foreach ($points_tables as $pt): ?>
                                                <option value="<?= $pt['id'] ?>">
                                                    <?= htmlspecialchars($pt['table_name']) ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                        <button type="submit" name="send_notification" class="btn btn-send py-1 px-3"
                                            onclick="return confirm('Send qualified teams announcement to all members?');"
                                            style="font-size:0.8rem;">
                                            <i class="fas fa-paper-plane mb-0"></i> Send
                                        </button>
                                    </form>
                                </td>
                                <td></td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.querySelectorAll('form button[name="send_notification"]').forEach(function (button) {
        const form = button.closest('form');
        if (!form) return;

        form.addEventListener('submit', function () {
            if (!form.querySelector('input[type="hidden"][name="send_notification"]')) {
                const sendInput = document.createElement('input');
                sendInput.type = 'hidden';
                sendInput.name = 'send_notification';
                sendInput.value = button.value || '1';
                form.appendChild(sendInput);
            }

            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span>Sending...';
        });
    });
</script>

<?php require_once '../includes/footer.php'; ?>
