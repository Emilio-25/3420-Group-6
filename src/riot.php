<?php
/**
 * Riot API helpers for StatTrax.
 * Loaded by the Riot pages after bootstrap.php (needs db() and e()).
 *
 * Development keys from developer.riotgames.com expire every 24 hours.
 */

require_once __DIR__ . '/riot/RiotKeyStore.php';
require_once __DIR__ . '/riot/RiotSync.php'; // also loads RiotApiClient

const RIOT_ID_INPUT_PATTERN = '[^#]+#[\p{L}\p{N}]{3,5}';
const RIOT_ID_FORMAT_MESSAGE = 'Enter GameName#TAG with 3–5 letters or numbers after #.';

const RIOT_SYNC_COUNT     = 20;  // matches checked per "Sync"
const RIOT_LOOKUP_COUNT   = 10;  // matches shown on the lookup page
const RIOT_LOOKUP_CACHE_TTL = 60;
const RIOT_RANK_CACHE_TTL = 300; // seconds to cache ranked info in the session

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
    if (count($parts) !== 2 || trim($parts[0]) === '' || !preg_match('/\A[\p{L}\p{N}]{3,5}\z/u', trim($parts[1]))) {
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
