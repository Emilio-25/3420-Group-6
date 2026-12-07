<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot.php';
require_once __DIR__ . '/../src/player_matches.php';
requireRole('user');
$pageStyles = ['stats.css'];
$pageTitle = 'My Profile';
$userId = currentUserId();
$riotUser = null;
$riotLinked = false;
$ranks = [];
$rankUnavailable = false;
$recentMatches = [];
$recentMatchesError = false;

try {
    $riotUser = oneRow(
        'SELECT PUUID, RiotGameName, RiotTagLine, RiotPlatform, RiotLastSyncedAt FROM `User` WHERE UserID = ?',
        [$userId]
    );
    $riotLinked = hasRealPuuid($riotUser['PUUID'] ?? null);
} catch (PDOException $error) {
    error_log('[StatTrax Profile] ' . $error->getMessage());
}

if ($riotLinked) {
    $cache = $_SESSION['riot_rank_cache'] ?? null;
    if ($cache && $cache['puuid'] === $riotUser['PUUID'] && time() - $cache['at'] < RIOT_RANK_CACHE_TTL) {
        $ranks = $cache['data'];
    } else {
        try {
            $ranks = riotClient($riotUser['RiotPlatform'])->getRankedEntries($riotUser['PUUID']);
            $_SESSION['riot_rank_cache'] = ['puuid' => $riotUser['PUUID'], 'at' => time(), 'data' => $ranks];
        } catch (RiotApiException $e) {
            $rankUnavailable = true;
        }
    }
}
try {
    $recentMatches = recentRiotMatches($userId, 5);
} catch (PDOException $error) {
    error_log('[StatTrax Profile] ' . $error->getMessage());
    $recentMatchesError = true;
}

$queueLabels = riotQueueLabels();
$ranks = array_filter($ranks, static fn(array $rank): bool => isset($queueLabels[$rank['queueType'] ?? '']));
require __DIR__ . '/../src/partials/header.php';
?>
<h1>My Profile</h1>
<section class="panel no-print">
    <h2><?= e(currentUser()['display']) ?></h2>
    <?php if (!$riotLinked): ?>
        <a class="game-btn secondary" href="account_settings.php#riot-account">Link Riot Account</a>
    <?php endif; ?>
    <?php if ($riotLinked): ?>
        <div class="metric-grid">
            <div class="metric-tile"><span>Riot ID</span><strong><?= e($riotUser['RiotGameName']) ?>#<?= e($riotUser['RiotTagLine']) ?></strong></div>
            <div class="metric-tile"><span>Server</span><strong><?= e(riotPlatformLabel($riotUser['RiotPlatform'])) ?></strong></div>
            <div class="metric-tile"><span>Last synced</span><strong><?= $riotUser['RiotLastSyncedAt'] ? e(date('M j, g:i A', strtotime($riotUser['RiotLastSyncedAt']))) : 'Never' ?></strong></div>
            <?php if ($rankUnavailable || !$ranks): ?>
                <div class="metric-tile"><span>Rank</span><strong><?= $rankUnavailable ? 'Unavailable' : 'Unranked' ?></strong></div>
            <?php else: ?>
                <?php foreach ($ranks as $rank): ?>
                    <div class="metric-tile">
                        <span><?= e($queueLabels[$rank['queueType']]) ?></span>
                        <strong><?= e($rank['tier']) ?> <?= e($rank['rank']) ?></strong>
                        <small><?= (int) $rank['leaguePoints'] ?> LP · <?= (int) $rank['wins'] ?>W <?= (int) $rank['losses'] ?>L</small>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</section>
<section class="panel no-print" aria-labelledby="recent-form-heading">
    <h2 id="recent-form-heading">Recent Form</h2>
    <?php if ($recentMatches): ?>
        <ul class="recent-form-list">
            <?php foreach ($recentMatches as $match): ?>
                <li>
                    <?php $result = $match['WinOrLoss']; ?>
                    <span class="riot-pill riot-<?= e(strtolower($result)) ?>"><?= e($result) ?></span>
                    <strong><?= e($match['Champion']) ?></strong>
                    <small><?= e(date('M j', strtotime($match['PlayedAt']))) ?></small>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php else: ?>
        <p><?= $recentMatchesError ? 'Could not load recent matches.' : 'No imported matches yet.' ?></p>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../src/partials/player_stats.php'; ?>
<p class="riot-legal">StatTrax isn't endorsed by Riot Games and doesn't reflect the views or opinions of Riot Games or anyone officially involved in producing or managing Riot Games properties. Riot Games, and all associated properties are trademarks or registered trademarks of Riot Games, Inc.</p>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
