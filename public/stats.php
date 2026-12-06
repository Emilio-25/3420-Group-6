<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot.php';
requireLogin();
$pageTitle = 'Player Statistics';

$userId = currentRole() === 'user' ? currentUserId() : (int)($_REQUEST['user_id'] ?? 1);
// End defaults to "now" so matches synced from the Riot API show up alongside the demo data.
$start = $_REQUEST['start_date'] ?? '2026-10-01 00:00:00';
$end = $_REQUEST['end_date'] ?? date('Y-m-d H:i:s');
$summary = [];
$grouped = [];

// ---- Riot account (player role only) ----
$riotUser = null;
$riotLinked = false;
$ranks = [];
$rankError = null;

if (currentRole() === 'user') {
    try {
        $riotUser = oneRow(
            'SELECT PUUID, RiotGameName, RiotTagLine, RiotPlatform, RiotLastSyncedAt FROM `User` WHERE UserID = ?',
            [$userId]
        );
        $riotLinked = hasRealPuuid($riotUser['PUUID'] ?? null);
    } catch (Throwable $e) {
        $rankError = 'Riot columns missing. Run database/05_riot_upgrade.sql.';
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
                $rankError = $e->getMessage();
            }
        }
    }
}

try {
    $summary = callProcedure('CALL GetPlayerStatistics(?, ?, ?)', [$userId, $start, $end]);
    $grouped = allRows(
        'SELECT ps.Champion,
                COUNT(*) AS Matches,
                ROUND(AVG(ps.Kills),2) AS AverageKills,
                ROUND(AVG(ps.Deaths),2) AS AverageDeaths,
                ROUND(AVG(ps.Assists),2) AS AverageAssists,
                SUM(CASE WHEN ps.WinOrLoss = \'Win\' THEN 1 ELSE 0 END) AS Wins,
                ROUND(100 * SUM(CASE WHEN ps.WinOrLoss = \'Win\' THEN 1 ELSE 0 END) / COUNT(*),2) AS WinRate
         FROM PlayerStat ps
         JOIN `Match` m ON m.MatchID = ps.MatchID
         WHERE ps.UserID = ? AND m.PlayedAt BETWEEN ? AND ?
         GROUP BY ps.Champion
         ORDER BY Matches DESC, AverageKills DESC',
        [$userId, $start, $end]
    );
} catch (Throwable $e) {
    $error = $e->getMessage();
}

$exportQuery = http_build_query(['user_id' => $userId, 'start_date' => $start, 'end_date' => $end]);
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Player Analytics</h1>

<?php if (currentRole() === 'user'): ?>
<?= riotRenderFlashes() ?>
<section class="panel no-print riot-panel">
    <div class="report-heading">
        <div><span class="section-kicker">RIOT API</span><h2>League of Legends Account</h2></div>
        <?php if ($riotLinked): ?>
        <div class="inline-actions">
            <form method="post" action="riot_actions.php">
                <?= riotCsrfField() ?><input type="hidden" name="action" value="sync">
                <button type="submit">Sync Recent Matches</button>
            </form>
            <form method="post" action="riot_actions.php" onsubmit="return confirm('Unlink this Riot account? Saved matches are kept.');">
                <?= riotCsrfField() ?><input type="hidden" name="action" value="unlink">
                <button type="submit" class="danger">Unlink</button>
            </form>
        </div>
        <?php endif; ?>
    </div>

    <?php if (!$riotLinked): ?>
        <p>Link your Riot ID to import your real match history into StatTrax.</p>
        <form method="post" action="riot_actions.php">
            <?= riotCsrfField() ?>
            <input type="hidden" name="action" value="link">
            <div class="form-row">
                <label>Riot ID
                    <input name="riot_id" placeholder="GameName#TAG" maxlength="40" required
                           value="<?= e(!empty($riotUser['RiotGameName']) ? $riotUser['RiotGameName'] . '#' . ($riotUser['RiotTagLine'] ?? '') : '') ?>">
                </label>
                <label>Server
                    <select name="platform"><?= riotPlatformOptions($riotUser['RiotPlatform'] ?? 'na1') ?></select>
                </label>
            </div>
            <button type="submit">Link &amp; Import Matches</button>
        </form>
        <?php if ($rankError): ?><div class="notice error"><?= e($rankError) ?></div><?php endif; ?>
    <?php else: ?>
        <div class="metric-grid">
            <div class="metric-tile"><span>Riot ID</span><strong><?= e($riotUser['RiotGameName']) ?>#<?= e($riotUser['RiotTagLine']) ?></strong></div>
            <div class="metric-tile"><span>Server</span><strong><?= e(riotPlatformLabel($riotUser['RiotPlatform'])) ?></strong></div>
            <?php if ($rankError): ?>
                <div class="metric-tile"><span>Rank</span><strong>Unavailable</strong></div>
            <?php else:
                $shown = 0;
                foreach ($ranks as $r):
                    if (!isset(riotQueueLabels()[$r['queueType']])) continue;
                    $shown++; ?>
                <div class="metric-tile">
                    <span><?= e(riotQueueLabels()[$r['queueType']]) ?></span>
                    <strong><?= e($r['tier']) ?> <?= e($r['rank']) ?></strong>
                    <small><?= (int)$r['leaguePoints'] ?> LP · <?= (int)$r['wins'] ?>W <?= (int)$r['losses'] ?>L</small>
                </div>
            <?php endforeach; if ($shown === 0): ?>
                <div class="metric-tile"><span>Rank</span><strong>Unranked</strong></div>
            <?php endif; endif; ?>
            <div class="metric-tile"><span>Last Sync</span><strong><?= $riotUser['RiotLastSyncedAt'] ? e(date('M j, g:i A', strtotime($riotUser['RiotLastSyncedAt']))) : 'Never' ?></strong></div>
        </div>
        <?php if ($rankError): ?><div class="notice error"><?= e($rankError) ?></div><?php endif; ?>
    <?php endif; ?>
</section>
<?php endif; ?>

<form method="get" class="panel no-print">
    <div class="form-row">
        <?php if (currentRole() === 'admin'): ?>
        <label>User ID<input type="number" min="1" name="user_id" value="<?= e($userId) ?>"></label>
        <?php endif; ?>
        <label>Start datetime<input name="start_date" value="<?= e($start) ?>"></label>
        <label>End datetime<input name="end_date" value="<?= e($end) ?>"></label>
    </div>
    <button type="submit">Generate Report</button>
</form>
<?php if (isset($error)): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

<?php if ($summary): ?>
<section class="report-block">
    <div class="report-heading">
        <div><span class="section-kicker">AGGREGATE SUMMARY</span><h2>Performance Overview</h2></div>
        <div class="inline-actions no-print">
            <a class="game-btn secondary" href="stats_export.php?<?= e($exportQuery) ?>">Export CSV</a>
            <button type="button" onclick="window.print()">Print / Save PDF</button>
        </div>
    </div>
    <div class="metric-grid">
        <?php foreach ($summary[0] as $label => $value): ?>
        <div class="metric-tile"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
        <?php endforeach; ?>
    </div>
</section>
<?php endif; ?>

<section class="panel report-block">
    <div class="report-heading"><div><span class="section-kicker">GROUPED REPORT</span><h2>Champion Performance</h2></div></div>
    <div class="table-wrap"><table>
        <thead><tr><th>Champion</th><th>Matches</th><th>Avg Kills</th><th>Avg Deaths</th><th>Avg Assists</th><th>Wins</th><th>Win Rate</th></tr></thead>
        <tbody>
        <?php foreach ($grouped as $r): ?>
            <tr><td><?= e($r['Champion']) ?></td><td><?= e($r['Matches']) ?></td><td><?= e($r['AverageKills']) ?></td><td><?= e($r['AverageDeaths']) ?></td><td><?= e($r['AverageAssists']) ?></td><td><?= e($r['Wins']) ?></td><td><?= e($r['WinRate']) ?>%</td></tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
</section>
<p class="riot-legal">StatTrax isn't endorsed by Riot Games and doesn't reflect the views or opinions of Riot Games or anyone officially involved in producing or managing Riot Games properties. Riot Games, and all associated properties are trademarks or registered trademarks of Riot Games, Inc.</p>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
