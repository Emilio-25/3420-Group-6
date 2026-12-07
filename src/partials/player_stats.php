<?php
require_once __DIR__ . '/../stats_report.php';

$start = is_string($_REQUEST['start_date'] ?? null) ? substr($_REQUEST['start_date'], 0, 10) : '2026-10-01';
$end = is_string($_REQUEST['end_date'] ?? null) ? substr($_REQUEST['end_date'], 0, 10) : date('Y-m-d');
$summary = [];
$grouped = [];
$reportError = null;

try {
    $range = statsReportRange($_REQUEST);
    $summary = statsPerformanceSummary($userId, $range);
    $grouped = statsChampionPerformance($userId, $range);
    $exportQuery = http_build_query(['user_id' => $userId] + $range);
} catch (DomainException $error) {
    $reportError = $error->getMessage();
} catch (PDOException $error) {
    error_log('[StatTrax Stats] ' . $error->getMessage());
    $reportError = 'Could not load stats for the selected date range.';
}
?>
<section id="stats" class="profile-stats" aria-labelledby="stats-heading">
    <h2 id="stats-heading">Stats</h2>
    <form method="get" action="<?= currentRole() === 'admin' ? 'stats.php' : 'profile.php#stats' ?>" class="panel no-print stats-date-range">
        <div class="form-row">
            <?php if (currentRole() === 'admin'): ?>
            <label>User ID<input type="number" min="1" name="user_id" value="<?= e($userId) ?>"></label>
            <?php endif; ?>
            <label>Start date<input type="date" name="start_date" value="<?= e($start) ?>" required></label>
            <label>End date<input type="date" name="end_date" value="<?= e($end) ?>" required></label>
        </div>
        <div class="inline-actions">
            <button type="submit">Generate Report</button>
            <?php if (currentRole() === 'user'): ?>
                <?php $today = new DateTimeImmutable('today'); ?>
                <?php foreach ([7, 30] as $days): ?>
                    <?php $preset = [
                        'start_date' => $today->modify('-' . ($days - 1) . ' days')->format('Y-m-d'),
                        'end_date' => $today->format('Y-m-d'),
                    ]; ?>
                    <a class="game-btn secondary" href="profile.php?<?= e(http_build_query($preset)) ?>#stats">Last <?= e($days) ?> days</a>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </form>
    <?php if ($reportError): ?><div class="notice error" role="alert"><?= e($reportError) ?></div><?php endif; ?>

    <?php if (!$reportError && $summary): ?>
    <section class="report-block">
        <div class="report-heading">
            <div><h3>Performance Overview</h3></div>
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

    <?php if (!$reportError): ?>
    <section class="panel report-block">
        <div class="report-heading"><div><h3>Champion Performance</h3></div></div>
        <div class="table-wrap" tabindex="0" role="region" aria-label="Champion performance"><table>
            <thead><tr><th>Champion</th><th>Matches</th><th>Avg Kills</th><th>Avg Deaths</th><th>Avg Assists</th><th>Wins</th><th>Win Rate</th></tr></thead>
            <tbody>
            <?php if (!$grouped): ?><tr><td colspan="7">No matches in this date range.</td></tr><?php endif; ?>
            <?php foreach ($grouped as $r): ?>
                <tr><td><?= e($r['Champion']) ?></td><td><?= e($r['Matches']) ?></td><td><?= e($r['AverageKills']) ?></td><td><?= e($r['AverageDeaths']) ?></td><td><?= e($r['AverageAssists']) ?></td><td><?= e($r['Wins']) ?></td><td><?= e($r['WinRate']) ?>%</td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </section>
    <?php endif; ?>
</section>
