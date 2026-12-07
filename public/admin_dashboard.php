<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/moderation.php';
requireRole('admin');

$pageTitle = 'Admin Dashboard';
$pageStyles = ['moderation.css', 'admin-dashboard.css'];
$overview = null;
$reports = [];
$history = [];
$error = false;
$weekStart = (new DateTimeImmutable('today'))->modify('-6 days')->format('Y-m-d H:i:s');

try {
    $overview = oneRow(
        'SELECT (SELECT COUNT(*) FROM PendingReports) AS Pending,
                (SELECT COUNT(*) FROM Media WHERE CreationDate >= ?) AS Posts,
                (SELECT COUNT(*) FROM `Comment` WHERE CreationDate >= ?) AS Comments,
                (SELECT COUNT(*) FROM `User` WHERE CHAR_LENGTH(PUUID) = 78) AS LinkedPlayers',
        [$weekStart, $weekStart]
    );
    $reports = allRows(
        'SELECT ReportID, Reason, CreationDate, Status, Username FROM PendingReports ORDER BY ReportID ASC LIMIT 5'
    );
    $history = moderationHistory(0, 5);
} catch (PDOException $exception) {
    error_log('[StatTrax Admin Dashboard] ' . $exception->getMessage());
    $error = true;
}

$listParams = ['status' => 'Pending'];
$reportId = 0;
$showReportLinks = true;
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Admin Dashboard</h1>

<?php if ($error): ?>
    <p class="notice error" role="alert">Some dashboard data could not be loaded. Refresh and try again.</p>
<?php endif; ?>
<?php if ($overview): ?>
    <dl class="dashboard-metrics" aria-label="Site overview">
        <div class="dashboard-metric dashboard-pending">
            <dt><a href="reports.php?status=Pending">Pending reports</a></dt>
            <dd><?= e($overview['Pending']) ?></dd>
        </div>
        <div class="dashboard-metric">
            <dt>Community posts <small>Last 7 days</small></dt>
            <dd><?= e($overview['Posts']) ?></dd>
        </div>
        <div class="dashboard-metric">
            <dt>Comments <small>Last 7 days</small></dt>
            <dd><?= e($overview['Comments']) ?></dd>
        </div>
        <div class="dashboard-metric">
            <dt>Riot-linked players</dt>
            <dd><?= e($overview['LinkedPlayers']) ?></dd>
        </div>
    </dl>
<?php endif; ?>

<div class="admin-dashboard-panels">
    <section class="panel" aria-labelledby="pending-report-heading">
        <h2 id="pending-report-heading">Oldest pending reports</h2>
        <?php if ($reports): ?>
            <?php require __DIR__ . '/../src/partials/moderation_list.php'; ?>
        <?php elseif (!$error): ?>
            <p>No reports are waiting for review.</p>
        <?php endif; ?>
    </section>

    <section class="panel" aria-labelledby="recent-activity-heading">
        <h2 id="recent-activity-heading">Recent moderation activity</h2>
        <?php require __DIR__ . '/../src/partials/report_history.php'; ?>
    </section>
</div>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
