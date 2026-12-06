<?php
/**
 * Riot API helpers for StatTrax.
 * Loaded by the Riot pages after bootstrap.php (needs db() and e()).
 *
 * API key lookup order (same pattern as src/db.php, keep it out of Git):
 *   1. STATTRAX_RIOT_API_KEY environment variable
 *   2. 'riot_api_key' in the server config file (/etc/stattrax-db.php)
 *
 * Development keys from developer.riotgames.com expire every 24 hours.
 */

require_once __DIR__ . '/riot/RiotSync.php'; // also loads RiotApiClient

const RIOT_SYNC_COUNT     = 20;  // matches checked per "Sync"
const RIOT_LOOKUP_COUNT   = 10;  // matches shown on the lookup page
const RIOT_RANK_CACHE_TTL = 300; // seconds to cache ranked info in the session

function riotApiKey(): string
{
    $key = getenv('STATTRAX_RIOT_API_KEY');
    if ($key !== false && $key !== '') {
        return $key;
    }

    $configFile = getenv('STATTRAX_DB_CONFIG') ?: '/etc/stattrax-db.php';
    if (is_readable($configFile)) {
        $loaded = require $configFile;
        if (is_array($loaded) && !empty($loaded['riot_api_key'])) {
            return (string) $loaded['riot_api_key'];
        }
    }
    return '';
}

function riotClient(string $platform): RiotApiClient
{
    return new RiotApiClient(riotApiKey(), $platform);
}

/** Riot PUUIDs are exactly 78 characters; the demo seed data uses fake ones. */
function hasRealPuuid(?string $puuid): bool
{
    return $puuid !== null && strlen($puuid) === 78;
}

/** "Name#TAG" -> [name, tag], or null if malformed. */
function parseRiotId(string $riotId): ?array
{
    $parts = explode('#', trim($riotId), 2);
    if (count($parts) !== 2 || trim($parts[0]) === '' || trim($parts[1]) === '') {
        return null;
    }
    return [trim($parts[0]), trim($parts[1])];
}

function riotPlatformOptions(string $selected): string
{
    $html = '';
    foreach (RiotApiClient::PLATFORMS as $code => $p) {
        $sel = $code === $selected ? ' selected' : '';
        $html .= '<option value="' . e($code) . '"' . $sel . '>' . e($p['label']) . '</option>';
    }
    return $html;
}

function riotPlatformLabel(string $code): string
{
    return RiotApiClient::PLATFORMS[$code]['label'] ?? $code;
}

function kdaRatio(int $k, int $d, int $a): string
{
    return $d === 0 ? 'Perfect' : number_format(($k + $a) / $d, 2);
}

function formatDuration(int $seconds): string
{
    return sprintf('%d:%02d', intdiv($seconds, 60), $seconds % 60);
}

/** Ranked queues we display, in order. */
function riotQueueLabels(): array
{
    return ['RANKED_SOLO_5x5' => 'Ranked Solo/Duo', 'RANKED_FLEX_SR' => 'Ranked Flex'];
}

// ---- CSRF for the Riot forms ----
function riotCsrfToken(): string
{
    if (empty($_SESSION['riot_csrf'])) {
        $_SESSION['riot_csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['riot_csrf'];
}

function riotCsrfField(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(riotCsrfToken()) . '">';
}

// ---- One-time messages across the POST -> redirect ----
function riotFlash(string $type, string $message): void
{
    $_SESSION['riot_flash'][] = ['type' => $type, 'msg' => $message];
}

function riotRenderFlashes(): string
{
    $html = '';
    foreach ($_SESSION['riot_flash'] ?? [] as $f) {
        $class = $f['type'] === 'error' ? 'notice error' : 'notice';
        $html .= '<div class="' . $class . '">' . e($f['msg']) . '</div>';
    }
    unset($_SESSION['riot_flash']);
    return $html;
}
