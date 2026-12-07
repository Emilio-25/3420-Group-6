<ul class="moderation-list">
    <?php foreach ($reports as $item): ?>
        <?php
        $reason = $item['Reason'];
        if (preg_match('/\A(.{99}).{2}/us', $reason, $excerpt)) {
            $reason = $excerpt[1] . '…';
        }
        ?>
        <li>
            <a href="reports.php?<?= e(http_build_query($listParams + ['report' => $item['ReportID']])) ?>#report-detail"<?= $reportId === (int) $item['ReportID'] ? ' aria-current="true"' : '' ?>>
                <strong>#<?= e($item['ReportID']) ?> · <?= e($item['Status']) ?></strong>
                <span><?= e($reason) ?></span>
                <small><?= e($item['Username']) ?> · <?= e(date('M j', strtotime($item['CreationDate']))) ?></small>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
