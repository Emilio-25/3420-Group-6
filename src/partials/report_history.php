<?php if ($history): ?>
    <ol class="report-history">
        <?php foreach ($history as $event): ?>
            <li>
                <?php
                $target = $event['CommentID'] !== null ? 'Comment' : 'Post';
                $actionLabel = $event['AuditEvent'] ? $target . ' ' . match ($event['ActionType']) {
                    'HIDE' => 'hidden',
                    'RESTORE' => 'restored',
                    'DELETE' => 'deleted',
                } : match ($event['ActionType']) {
                    'INSERT' => 'Report filed',
                    'UPDATE' => 'Status updated',
                    'DELETE' => 'Report deleted',
                    default => $event['ActionType'],
                };
                ?>
                <strong><?= e($actionLabel) ?></strong>
                <?php if ($showReportLinks && $event['ReportID'] !== null): ?>
                    <a href="reports.php?report=<?= e($event['ReportID']) ?>#report-detail">Report #<?= e($event['ReportID']) ?></a>
                <?php endif; ?>
                <?php if ($event['AuditEvent']): ?>
                    <span><?= e($target) ?> #<?= e($event['CommentID'] ?? $event['MediaID']) ?> · <?= e($event['AdminEmail']) ?></span>
                    <span><?= e($event['Reason']) ?></span>
                <?php endif; ?>
                <?php if ($event['OldStatus'] && $event['NewStatus']): ?>
                    <span><?= e($event['OldStatus']) ?> → <?= e($event['NewStatus']) ?></span>
                <?php elseif ($event['NewStatus'] || $event['OldStatus']): ?>
                    <span><?= e($event['NewStatus'] ?? $event['OldStatus']) ?></span>
                <?php endif; ?>
                <time datetime="<?= e(str_replace(' ', 'T', $event['ChangedAt'])) ?>"><?= e($event['ChangedAt']) ?></time>
            </li>
        <?php endforeach; ?>
    </ol>
<?php else: ?>
    <p>No activity recorded.</p>
<?php endif; ?>
