<ul class="moderation-list">
    <?php foreach ($reports as $item): ?>
        <li>
            <a href="reports.php?<?= e(http_build_query($listParams + ['report' => $item['ReportID']])) ?>#report-detail"<?= $reportId === (int) $item['ReportID'] ? ' aria-current="true"' : '' ?>>
                <strong>#<?= e($item['ReportID']) ?> · <?= e($item['Status']) ?></strong>
                <span><?= e(mb_strimwidth($item['Reason'], 0, 100, '…')) ?></span>
                <small><?= e($item['Username']) ?> · <?= e(date('M j', strtotime($item['CreationDate']))) ?></small>
            </a>
        </li>
    <?php endforeach; ?>
</ul>
