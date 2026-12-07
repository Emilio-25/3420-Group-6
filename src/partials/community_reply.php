<li>
    <strong><?= e($reply['Username']) ?></strong>
    <?php if ($canModerate && $reply['HiddenByAdminID'] !== null): ?><small class="moderation-hidden">Hidden comment</small><?php endif; ?>
    <p><?= e($reply['CommentText']) ?></p>
    <?php if ($canModerate): ?>
        <?php
        $moderationType = 'comment';
        $moderationItemId = (int) $reply['CommentID'];
        $moderationHidden = $reply['HiddenByAdminID'] !== null;
        require __DIR__ . '/moderation_controls.php';
        ?>
    <?php endif; ?>
</li>
