<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/admin_dashboard.php';
require_once __DIR__ . '/../src/community_uploads.php';
require_once __DIR__ . '/../src/moderation.php';
require_once __DIR__ . '/../src/riot/RiotKeyStore.php';
requireRole('admin');

$pageTitle = 'Admin Dashboard';
$pageStyles = ['moderation.css', 'admin-dashboard.css'];
$overview = null;
$reports = [];
$recentPosts = [];
$history = [];
$error = false;
$weekStart = (new DateTimeImmutable('today'))->modify('-6 days')->format('Y-m-d H:i:s');

try {
    $overview = adminDashboardOverview($weekStart);
    $reports = allRows(
        'SELECT ReportID, Reason, CreationDate, Status, Username FROM PendingReports ORDER BY ReportID ASC LIMIT 5'
    );
    $recentPosts = adminDashboardRecentPosts();
    $history = moderationHistory(0, 5);
} catch (PDOException $exception) {
    error_log('[StatTrax Admin Dashboard] ' . $exception->getMessage());
    $error = true;
}

$reviewCounts = [
    ['Pending', 'Pending reports', 'reports.php?status=Pending'],
    ['Reviewed', 'Reviewed reports', 'reports.php?status=Reviewed'],
    ['Resolved', 'Resolved reports', 'reports.php?status=Resolved'],
    ['HiddenPosts', 'Hidden posts', 'community.php?visibility=hidden-posts'],
    ['HiddenComments', 'Hidden comments', 'community.php?visibility=hidden-comments'],
];
$listParams = ['status' => 'Pending'];
$reportId = 0;
$showReportLinks = true;
$riotConfigured = riotApiKey() !== '';
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Admin Dashboard</h1>

<?php if ($error): ?>
    <p class="notice error" role="alert">Some dashboard data could not be loaded. Refresh and try again.</p>
<?php endif; ?>
<?php if ($overview): ?>
    <dl class="dashboard-metrics" aria-label="Moderation summary">
        <?php foreach ($reviewCounts as [$key, $label, $link]): ?>
            <div class="dashboard-metric<?= $key === 'Pending' ? ' dashboard-pending' : '' ?>">
                <dt><a href="<?= e($link) ?>"><?= e($label) ?></a></dt>
                <dd><?= e($overview[$key]) ?></dd>
            </div>
        <?php endforeach; ?>
    </dl>
<?php endif; ?>

<div class="admin-dashboard-panels">
    <section class="panel" aria-labelledby="recent-community-heading">
        <h2 id="recent-community-heading">Recent Community posts</h2>
        <?php if ($overview): ?>
            <p class="dashboard-context">Last 7 days · <?= e($overview['Posts']) ?> posts · <?= e($overview['Comments']) ?> comments</p>
        <?php endif; ?>
        <?php if ($recentPosts): ?>
            <ul class="dashboard-post-list">
                <?php foreach ($recentPosts as $post): ?>
                    <?php
                    $postId = (int) $post['MediaID'];
                    $attachmentType = communityUploadType($post['FilePath']);
                    $preview = $post['SharedMatchID'] !== null ? 'Shared match' : 'Post';
                    if ($attachmentType && str_starts_with($attachmentType, 'video/')) {
                        $preview = 'Clip';
                    }
                    ?>
                    <li>
                        <a class="dashboard-post" href="community.php?before=<?= e($postId + 1) ?>&amp;post=<?= e($postId) ?>#post-<?= e($postId) ?>">
                            <?php if ($attachmentType && str_starts_with($attachmentType, 'image/')): ?>
                                <img class="dashboard-thumbnail" src="community_media.php?id=<?= e($postId) ?>" alt="" loading="lazy" width="80" height="60">
                            <?php else: ?>
                                <span class="dashboard-thumbnail dashboard-thumbnail-label"><?= e($preview) ?></span>
                            <?php endif; ?>
                            <span class="dashboard-post-copy">
                                <strong><?= e($post['Username']) ?></strong>
                                <?php if ($post['Description']): ?><span class="dashboard-caption"><?= e($post['Description']) ?></span><?php endif; ?>
                                <small><?= e($post['CommentCount']) ?> <?= (int) $post['CommentCount'] === 1 ? 'comment' : 'comments' ?><?= $post['DeletedByAdminID'] !== null ? ' · Hidden post' : '' ?></small>
                            </span>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php elseif (!$error): ?>
            <p>No Community posts yet.</p>
        <?php endif; ?>
    </section>

    <div class="admin-dashboard-secondary">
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

        <section class="panel" aria-labelledby="dashboard-riot-heading">
            <h2 id="dashboard-riot-heading">Riot API</h2>
            <p><?= $riotConfigured ? 'Key configured.' : 'No key configured.' ?><?php if ($overview): ?> <?= e($overview['LinkedPlayers']) ?> linked <?= (int) $overview['LinkedPlayers'] === 1 ? 'player' : 'players' ?>.<?php endif; ?></p>
            <a href="admin_settings.php#riot-api">Riot connection settings</a>
        </section>
    </div>
</div>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
