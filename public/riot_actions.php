<?php
/**
 * POST handler for Riot account Link / Sync / Unlink (player role only).
 * Always redirects back to the Riot account settings.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot.php';
requireRole('user');

$userId = currentUserId();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: account_settings.php#riot-account');
    exit;
}
if (!validFormToken('riot', $_POST['csrf_token'] ?? null)) {
    flashMessage('riot', 'error', 'Your session expired. Refresh the page and try again.');
    header('Location: account_settings.php#riot-account');
    exit;
}

try {
    switch ($_POST['action'] ?? '') {
        case 'link':
            $riotId   = parseRiotId((string) ($_POST['riot_id'] ?? ''));
            $platform = (string) ($_POST['platform'] ?? 'na1');
            if ($riotId === null) {
                throw new RuntimeException(RIOT_ID_FORMAT_MESSAGE);
            }
            if (!isset(RiotApiClient::PLATFORMS[$platform])) {
                throw new RuntimeException('Pick a valid server.');
            }

            $sync    = new RiotSync(db(), riotClient($platform));
            $account = $sync->linkAccount($userId, $riotId[0], $riotId[1], $platform);
            $result  = $sync->syncMatches($userId, RIOT_SYNC_COUNT);
            unset($_SESSION['riot_rank_cache']);

            flashMessage('riot', 'ok', sprintf(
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

            flashMessage('riot', 'ok', sprintf(
                'Checked %d recent matches: %d new, %d already saved.',
                $result['checked'], $result['imported'], $result['skipped']
            ));
            break;

        case 'unlink':
            RiotSync::unlinkAccount(db(), $userId);
            unset($_SESSION['riot_rank_cache'], $_SESSION['riot_lookup']);
            flashMessage('riot', 'ok', 'Riot account unlinked. Imported matches, stats, and shared match cards were removed.');
            break;

        default:
            flashMessage('riot', 'error', 'Unknown action.');
    }
} catch (PDOException $e) {
    // PDOException extends RuntimeException, so catch it first and keep SQL details out of the page.
    error_log('[StatTrax Riot] ' . $e);
    flashMessage('riot', 'error', 'Could not update your Riot data. Please try again.');
} catch (RiotApiException | RuntimeException $e) {
    flashMessage('riot', 'error', $e->getMessage());
} catch (Throwable $e) {
    error_log('[StatTrax Riot] ' . $e);
    flashMessage('riot', 'error', 'Something went wrong while talking to the database. Check the server error log.');
}

header('Location: account_settings.php#riot-account');
exit;
