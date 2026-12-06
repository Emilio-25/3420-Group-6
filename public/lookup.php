<?php
/**
 * Player Lookup: check any League player's rank and recent games live from
 * the Riot API. Nothing is saved to the database.
 * API calls per search: 1 (account) + 1 (rank) + 1 (match list) + up to RIOT_LOOKUP_COUNT.
 */
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot.php';
requireLogin(); // keeps anonymous visitors from using up the API rate limit
$pageTitle = 'Player Lookup';

$riotIdInput = trim((string)($_GET['riot_id'] ?? ''));
$platform = (string)($_GET['platform'] ?? 'na1');
if (!isset(RiotApiClient::PLATFORMS[$platform])) {
    $platform = 'na1';
}

$error = null;
$account = null;
$ranks = [];
$games = [];

if ($riotIdInput !== '') {
    $parsed = parseRiotId($riotIdInput);
    if ($parsed === null) {
        $error = 'Enter a Riot ID as GameName#TAG (for example Faker#KR1).';
    } else {
        try {
            $api = riotClient($platform);
            $account = $api->getAccountByRiotId($parsed[0], $parsed[1]);
            $ranks = $api->getRankedEntries($account['puuid']);

            foreach ($api->getMatchIds($account['puuid'], RIOT_LOOKUP_COUNT) as $matchId) {
                $match = $api->getMatch($matchId);
                $p = RiotSync::findParticipant($match['info']['participants'] ?? [], $account['puuid']);
                if ($p === null) {
                    continue;
                }
                $games[] = [
                    'result'   => RiotSync::outcome($p),
                    'champion' => $p['championName'] ?? 'Unknown',
                    'level'    => (int)($p['champLevel'] ?? 0),
                    'mode'     => RiotApiClient::queueName((int)($match['info']['queueId'] ?? 0)),
                    'k'        => (int)($p['kills'] ?? 0),
                    'd'        => (int)($p['deaths'] ?? 0),
                    'a'        => (int)($p['assists'] ?? 0),
                    'cs'       => (int)($p['totalMinionsKilled'] ?? 0) + (int)($p['neutralMinionsKilled'] ?? 0),
                    'damage'   => (int)($p['totalDamageDealtToChampions'] ?? 0),
                    'gold'     => (int)($p['goldEarned'] ?? 0),
                    'duration' => (int)($match['info']['gameDuration'] ?? 0),
                    'played'   => (int)(($match['info']['gameStartTimestamp'] ?? 0) / 1000),
                ];
            }
        } catch (RiotApiException $e) {
            $error = $e->getMessage();
        }
    }
}

$wins = count(array_filter($games, fn($g) => $g['result'] === 'Win'));
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Player Lookup</h1>
<p>Search any League of Legends player by Riot ID. Results come live from the Riot API and are not saved.</p>

<form method="get" class="panel">
    <div class="form-row">
        <label>Riot ID<input name="riot_id" value="<?= e($riotIdInput) ?>" placeholder="GameName#TAG" maxlength="40" required></label>
        <label>Server<select name="platform"><?= riotPlatformOptions($platform) ?></select></label>
    </div>
    <button type="submit">Search</button>
</form>

<?php if ($error): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>

<?php if ($account): ?>
<section class="report-block">
    <div class="report-heading">
        <div><span class="section-kicker">PLAYER</span><h2><?= e($account['gameName'] ?? '') ?>#<?= e($account['tagLine'] ?? '') ?></h2></div>
    </div>
    <div class="metric-grid">
        <div class="metric-tile"><span>Server</span><strong><?= e(riotPlatformLabel($platform)) ?></strong></div>
        <div class="metric-tile"><span>Last <?= count($games) ?> games</span><strong><?= $wins ?>W <?= count($games) - $wins ?>L</strong></div>
        <?php $shown = 0; foreach ($ranks as $r): if (!isset(riotQueueLabels()[$r['queueType']])) continue; $shown++; ?>
        <div class="metric-tile">
            <span><?= e(riotQueueLabels()[$r['queueType']]) ?></span>
            <strong><?= e($r['tier']) ?> <?= e($r['rank']) ?></strong>
            <small><?= (int)$r['leaguePoints'] ?> LP · <?= (int)$r['wins'] ?>W <?= (int)$r['losses'] ?>L</small>
        </div>
        <?php endforeach; if ($shown === 0): ?>
        <div class="metric-tile"><span>Rank</span><strong>Unranked</strong></div>
        <?php endif; ?>
    </div>
</section>

<section class="panel report-block">
    <div class="report-heading"><div><span class="section-kicker">LIVE FROM RIOT</span><h2>Recent Games</h2></div></div>
    <?php if (!$games): ?>
        <p>No recent games found.</p>
    <?php else: ?>
    <div class="table-wrap"><table>
        <thead><tr><th>Result</th><th>Champion</th><th>Mode</th><th>K/D/A</th><th>KDA</th><th>CS</th><th>Damage</th><th>Gold</th><th>Length</th><th>Played</th></tr></thead>
        <tbody>
        <?php foreach ($games as $g): ?>
            <tr>
                <td><span class="riot-pill riot-<?= e(strtolower($g['result'])) ?>"><?= e($g['result']) ?></span></td>
                <td><?= e($g['champion']) ?> (Lv <?= $g['level'] ?>)</td>
                <td><?= e($g['mode']) ?></td>
                <td><?= $g['k'] ?>/<?= $g['d'] ?>/<?= $g['a'] ?></td>
                <td><?= kdaRatio($g['k'], $g['d'], $g['a']) ?></td>
                <td><?= $g['cs'] ?></td>
                <td><?= number_format($g['damage']) ?></td>
                <td><?= number_format($g['gold']) ?></td>
                <td><?= formatDuration($g['duration']) ?></td>
                <td><?= e(date('M j, Y', $g['played'])) ?></td>
            </tr>
        <?php endforeach; ?>
        </tbody>
    </table></div>
    <?php endif; ?>
</section>
<?php endif; ?>
<p class="riot-legal">StatTrax isn't endorsed by Riot Games and doesn't reflect the views or opinions of Riot Games or anyone officially involved in producing or managing Riot Games properties. Riot Games, and all associated properties are trademarks or registered trademarks of Riot Games, Inc.</p>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
