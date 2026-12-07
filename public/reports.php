<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/moderation.php';
require_once __DIR__ . '/../src/community_uploads.php';
requireRole('admin');

$pageTitle = 'Moderation Inbox';
$pageStyles = ['community.css', 'moderation.css'];
$viewHistory = ($_GET['view'] ?? '') === 'history';
$filter = $_GET['status'] ?? 'Pending';
$filter = in_array($filter, [...REPORT_STATUSES, 'All'], true) ? $filter : 'Pending';
$reportId = max(0, (int) ($_GET['report'] ?? 0));
$showReportLinks = $viewHistory && !$reportId;
$before = max(0, (int) ($_GET['before'] ?? 0));
$listParams = ['status' => $filter] + ($before ? ['before' => $before] : []);
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $status = $_POST['status'] ?? '';
    if (!validFormToken('moderation', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!in_array($status, REPORT_STATUSES, true)) {
        $error = 'Choose a valid report status.';
    } else {
        try {
            $report = moderationReport($reportId);
            if (!$report) {
                throw new DomainException('This report is no longer available.');
            }
            if ($status !== $report['Status']) {
                callProcedure('CALL UpdateReportStatus(?, ?, ?)', [$reportId, $status, currentAdminId()]);
                flashMessage('moderation', 'status', 'Report status updated.');
            }
            header('Location: reports.php?' . http_build_query($listParams + ['report' => $reportId]) . '#report-detail', true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (PDOException $exception) {
            error_log('[StatTrax Moderation] ' . $exception->getMessage());
            $error = 'Could not update the report. Please try again.';
        }
    }
}

$reports = [];
$report = null;
$history = [];
$reportedComments = [];
$nextBefore = null;
try {
    if ($viewHistory) {
        $history = moderationHistory($reportId, 50, (int) ($reportId ? (moderationReport($reportId)['MediaID'] ?? 0) : 0));
    } else {
        $reports = moderationReports($filter, $before);
        if (count($reports) > REPORT_PAGE_SIZE) {
            array_pop($reports);
            $nextBefore = $reports[array_key_last($reports)]['ReportID'];
        }
        if ($reportId) {
            $report = moderationReport($reportId);
            $history = moderationHistory($reportId, 50, (int) ($report['MediaID'] ?? 0));
            if ($report) {
                $reportedComments = moderationReportComments((int) $report['MediaID']);
            }
        }
    }
} catch (PDOException $exception) {
    error_log('[StatTrax Moderation] ' . $exception->getMessage());
    $error = 'Could not load moderation reports.';
}

require __DIR__ . '/../src/partials/header.php';
?>
<h1>Moderation Inbox</h1>
<div class="inline-actions moderation-tabs" aria-label="Moderation views">
    <a class="game-btn secondary" href="reports.php"<?= $viewHistory ? '' : ' aria-current="page"' ?>>Reports</a>
    <a class="game-btn secondary" href="reports.php?view=history"<?= $viewHistory ? ' aria-current="page"' : '' ?>>Report Activity</a>
</div>
<?= renderFlashMessages('moderation') ?>
<?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>

<?php if ($viewHistory): ?>
    <section class="panel">
        <h2><?= $reportId ? 'Activity for report #' . e($reportId) : 'Recent Report Activity' ?></h2>
        <?php require __DIR__ . '/../src/partials/report_history.php'; ?>
    </section>
<?php else: ?>
    <div class="moderation-layout">
        <section class="panel" aria-labelledby="report-list-heading">
            <h2 id="report-list-heading">Reports</h2>
            <form method="get" action="reports.php" class="moderation-filter">
                <label>Status
                    <select name="status">
                        <?php foreach (['All', ...REPORT_STATUSES] as $option): ?>
                            <option<?= $filter === $option ? ' selected' : '' ?>><?= e($option) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit">Filter</button>
            </form>
            <?php if (!$reports): ?>
                <p>No reports in this view.</p>
            <?php endif; ?>
            <?php require __DIR__ . '/../src/partials/moderation_list.php'; ?>
            <?php if ($nextBefore): ?>
                <a class="game-btn secondary" href="reports.php?<?= e(http_build_query(['status' => $filter, 'before' => $nextBefore])) ?>">Older Reports</a>
            <?php endif; ?>
        </section>

        <?php if ($reportId): ?>
            <div id="report-detail">
                <?php if ($report): ?>
                    <section class="panel">
                        <h2>Report #<?= e($report['ReportID']) ?></h2>
                        <dl class="report-facts">
                            <dt>Reporter</dt><dd><?= e($report['Reporter']) ?></dd>
                            <dt>Filed</dt><dd><?= e($report['CreationDate']) ?></dd>
                            <dt>Reason</dt><dd><?= e($report['Reason']) ?></dd>
                        </dl>
                        <form method="post" action="reports.php?<?= e(http_build_query($listParams + ['report' => $reportId])) ?>#report-detail" class="moderation-filter">
                            <?= formTokenField('moderation') ?>
                            <label>Report status
                                <select name="status" required>
                                    <?php foreach (REPORT_STATUSES as $option): ?>
                                        <option<?= $report['Status'] === $option ? ' selected' : '' ?>><?= e($option) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </label>
                            <button type="submit">Save Status</button>
                        </form>
                    </section>
                    <section class="panel moderation-post">
                        <h2>Reported Post</h2>
                        <strong><?= e($report['Username']) ?></strong>
                        <?php if ($report['DeletedByAdminID'] !== null): ?><small class="moderation-hidden">Hidden post</small><?php endif; ?>
                        <?php if ($report['Description'] !== null && $report['Description'] !== ''): ?>
                            <p class="community-caption"><?= e($report['Description']) ?></p>
                        <?php endif; ?>
                        <?php if ($report['Champion']): ?>
                            <?php $matchCard = $report; require __DIR__ . '/../src/partials/community_match.php'; ?>
                        <?php endif; ?>
                        <?php
                        $post = $report;
                        require __DIR__ . '/../src/partials/community_attachment.php';
                        $canModerate = true;
                        $moderationReportId = $reportId;
                        $moderationMediaId = (int) $report['MediaID'];
                        $moderationItemId = $moderationMediaId;
                        $moderationType = 'post';
                        $moderationHidden = $report['DeletedByAdminID'] !== null;
                        $moderationQuery = $listParams;
                        require __DIR__ . '/../src/partials/moderation_controls.php';
                        ?>
                        <a href="community.php?before=<?= e($moderationMediaId + 1) ?>&amp;post=<?= e($moderationMediaId) ?>#post-<?= e($moderationMediaId) ?>">Open thread in Community</a>
                        <h3>Recent replies</h3>
                        <?php if ($reportedComments): ?>
                            <ul class="moderation-comment-list">
                                <?php foreach ($reportedComments as $reply): ?>
                                    <?php require __DIR__ . '/../src/partials/community_reply.php'; ?>
                                <?php endforeach; ?>
                            </ul>
                        <?php else: ?>
                            <p>No comments on this post.</p>
                        <?php endif; ?>
                    </section>
                <?php else: ?>
                    <p class="notice">This report is no longer available. Its recorded activity is shown below.</p>
                <?php endif; ?>
                <section class="panel">
                    <h2>Report History</h2>
                    <?php require __DIR__ . '/../src/partials/report_history.php'; ?>
                </section>
            </div>
        <?php endif; ?>
    </div>
<?php endif; ?>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
