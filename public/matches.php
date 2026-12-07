<?php
require_once __DIR__ . '/bootstrap.php';
requireLogin();
$pageTitle = 'Player Match Summary';

$viewerId = currentUserId();
$username = trim((string) ($_GET['username'] ?? ''));
$columns = 'summary.Username, summary.MatchID, summary.GameMode, summary.PlayedAt, summary.Champion,
            summary.Kills, summary.Deaths, summary.Assists, summary.DamageDealt, summary.GoldEarned, summary.WinOrLoss';

try {
    if ($viewerId !== null) {
        $rows = allRows(
            'SELECT ' . $columns . ', m.RiotMatchID FROM PlayerMatchSummary summary
             JOIN `Match` m ON m.MatchID = summary.MatchID
             WHERE summary.UserID = ? ORDER BY summary.PlayedAt DESC',
            [$viewerId]
        );
    } else {
        $rows = allRows(
            'SELECT ' . $columns . ' FROM PlayerMatchSummary summary'
                . ($username === '' ? '' : ' WHERE summary.Username = ?') . ' ORDER BY summary.PlayedAt DESC',
            $username === '' ? [] : [$username]
        );
    }
} catch (Throwable $e) {
    $error = $e->getMessage();
    $rows = [];
}
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Match History</h1>
<?php if (currentRole() === 'admin'): ?>
<form method="get" class="panel">
    <label>Filter by username
        <input name="username" value="<?= e($username) ?>" placeholder="Joshua">
    </label>
    <button type="submit">Run View Query</button>
</form>
<?php else: ?>
<div class="notice">Showing matches for <?= e(currentUser()['display']) ?>.</div>
<?php endif; ?>
<?php if (isset($error)): ?><div class="notice error"><?= e($error) ?></div><?php endif; ?>
<div class="table-wrap" tabindex="0" role="region" aria-label="Match history">
<table>
    <thead><tr><th>User</th><th>Match</th><th>Mode</th><th>Played</th><th>Champion</th><th>K/D/A</th><th>Damage</th><th>Gold</th><th>Result</th><?php if (currentRole() === 'user'): ?><th>Share</th><?php endif; ?></tr></thead>
    <tbody>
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
            <?php if (currentRole() === 'user'): ?>
                <td><?php if ($r['RiotMatchID']): ?>
                    <a href="community.php?match=<?= e($r['MatchID']) ?>">Share to Community</a>
                <?php endif; ?></td>
            <?php endif; ?>
        </tr>
    <?php endforeach; ?>
    </tbody>
</table>
</div>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
