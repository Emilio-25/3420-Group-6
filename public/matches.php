<?php
require_once __DIR__ . '/bootstrap.php';
requireRole('user');
$pageTitle = 'Player Match Summary';

$viewerId = currentUserId();
$columns = 'summary.Username, summary.MatchID, summary.GameMode, summary.PlayedAt, summary.Champion,
            summary.Kills, summary.Deaths, summary.Assists, summary.DamageDealt, summary.GoldEarned, summary.WinOrLoss';

try {
    $rows = allRows(
        'SELECT ' . $columns . ', m.RiotMatchID FROM PlayerMatchSummary summary
         JOIN `Match` m ON m.MatchID = summary.MatchID
         WHERE summary.UserID = ? AND m.RiotMatchID IS NOT NULL ORDER BY summary.PlayedAt DESC',
        [$viewerId]
    );
} catch (Throwable $e) {
    $error = $e->getMessage();
    $rows = [];
}
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Match History</h1>
<?php if (isset($error)): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Match history">
<table>
    <thead><tr><th>User</th><th>Match</th><th>Mode</th><th>Played</th><th>Champion</th><th>K/D/A</th><th>Damage</th><th>Gold</th><th>Result</th><th>Share</th></tr></thead>
    <tbody>
    <?php if (!isset($error) && !$rows): ?><tr><td colspan="10">No Riot matches imported yet.</td></tr><?php endif; ?>
    <?php foreach ($rows as $r): ?>
        <tr>
            <td><?= e($r['Username']) ?></td>
            <td><?= e($r['MatchID']) ?></td>
            <td><?= e($r['GameMode']) ?></td>
            <td><?= e($r['PlayedAt']) ?></td>
            <td><?= e($r['Champion']) ?></td>
            <td><?= e($r['Kills']) ?>/<?= e($r['Deaths']) ?>/<?= e($r['Assists']) ?></td>
            <td><?= e($r['DamageDealt']) ?></td>
            <td><?= e($r['GoldEarned']) ?></td>
            <td><?= e($r['WinOrLoss']) ?></td>
            <td><?php if ($r['RiotMatchID']): ?>
                <a href="community.php?match=<?= e($r['MatchID']) ?>">Share to Community</a>
            <?php endif; ?></td>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
