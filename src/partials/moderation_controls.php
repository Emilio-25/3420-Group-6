<details class="moderation-controls">
    <summary>Moderate <?= e($moderationType) ?></summary>
    <form method="post" action="moderate_community.php<?= $moderationQuery ? '?' . e(http_build_query($moderationQuery)) : '' ?>"
          onsubmit="return this.elements.action.value !== 'delete' || confirm('Permanently delete this item? Deleting a post also deletes its replies.');">
        <?= formTokenField('community_moderation') ?>
        <input type="hidden" name="item_type" value="<?= e($moderationType) ?>">
        <input type="hidden" name="item_id" value="<?= e($moderationItemId) ?>">
        <input type="hidden" name="media_id" value="<?= e($moderationMediaId) ?>">
        <input type="hidden" name="report_id" value="<?= e($moderationReportId) ?>">
        <label>Action
            <select name="action" required>
                <?php if ($moderationHidden): ?>
                    <option value="restore">Restore <?= e($moderationType) ?></option>
                <?php else: ?>
                    <option value="hide">Hide <?= e($moderationType) ?></option>
                <?php endif; ?>
                <option value="delete">Delete <?= e($moderationType) ?></option>
            </select>
        </label>
        <label>Reason<textarea name="reason" rows="2" maxlength="500" required></textarea></label>
        <button type="submit">Apply</button>
    </form>
</details>
