<?php
/**
 * POST handler for Riot account Link / Sync / Unlink (player role only).
 * Always redirects back to stats.php.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot.php';
requireRole('user');

$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: stats.php');
    exit;
}
if (!hash_equals(riotCsrfToken(), (string) ($_POST['csrf_token'] ?? ''))) {
    riotFlash('error', 'Your session expired. Refresh the page and try again.');
    header('Location: stats.php');
    exit;
}

try {
    switch ($_POST['action'] ?? '') {
        case 'link':
            $riotId   = parseRiotId((string) ($_POST['riot_id'] ?? ''));
            $platform = (string) ($_POST['platform'] ?? 'na1');
            if ($riotId === null) {
                throw new RuntimeException('Enter your Riot ID as GameName#TAG (for example Faker#KR1).');
            }
            if (!isset(RiotApiClient::PLATFORMS[$platform])) {
                throw new RuntimeException('Pick a valid server.');
            }

            $sync    = new RiotSync(db(), riotClient($platform));
            $account = $sync->linkAccount($userId, $riotId[0], $riotId[1], $platform);
            $result  = $sync->syncMatches($userId, RIOT_SYNC_COUNT);
            unset($_SESSION['riot_rank_cache']);

            riotFlash('ok', sprintf(
                'Linked %s#%s and imported %d match(es).',
                $account['gameName'] ?? $riotId[0],
                $account['tagLine'] ?? $riotId[1],
                $result['imported']
            ));
            break;

        case 'sync':
            $user = oneRow('SELECT RiotPlatform FROM `User` WHERE UserID = ?', [$userId]);
            $sync = new RiotSync(db(), riotClient($user['RiotPlatform'] ?? 'na1'));
            $result = $sync->syncMatches($userId, RIOT_SYNC_COUNT);
            unset($_SESSION['riot_rank_cache']);

            riotFlash('ok', sprintf(
                'Checked %d recent matches: %d new, %d already saved.',
                $result['checked'], $result['imported'], $result['skipped']
            ));
            break;

        case 'unlink':
            // No API call needed, so this works even if the key expired.
            db()->prepare(
                'UPDATE `User`
                    SET PUUID = NULL, RiotGameName = NULL, RiotTagLine = NULL, RiotLastSyncedAt = NULL
                  WHERE UserID = ?'
            )->execute([$userId]);
            unset($_SESSION['riot_rank_cache']);
            riotFlash('ok', 'Riot account unlinked. Your saved match history was kept.');
            break;

        default:
            riotFlash('error', 'Unknown action.');
    }
} catch (PDOException $e) {
    // PDOException extends RuntimeException, so catch it first and keep SQL details out of the page.
    error_log('[StatTrax Riot] ' . $e);
    riotFlash('error', 'Database error while saving Riot data. Did you run database/05_riot_upgrade.sql?');
} catch (RiotApiException | RuntimeException $e) {
    riotFlash('error', $e->getMessage());
} catch (Throwable $e) {
    error_log('[StatTrax Riot] ' . $e);
    riotFlash('error', 'Something went wrong while talking to the database. Check the server error log.');
}

header('Location: stats.php');
exit;
