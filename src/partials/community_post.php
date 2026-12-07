<?php
$postId = (int) $post['MediaID'];
$postUrl = communityUrl($feedQuery);
$replies = $comments[$postId] ?? [];
$isOwner = (int) $post['UserID'] === $userId;
$moderationMediaId = $postId;
$moderationReportId = 0;
$moderationQuery = $feedQuery;
preg_match('/\A./us', $post['Username'], $initial);
?>
<article class="panel community-post" id="post-<?= e($postId) ?>" tabindex="-1">
    <div class="community-post-header">
        <div class="community-author">
            <span class="community-avatar" aria-hidden="true"><?= e(strtoupper($initial[0] ?? '')) ?></span>
            <div>
                <h3><?= e($post['Username']) ?></h3>
                <time datetime="<?= e(str_replace(' ', 'T', $post['CreationDate'])) ?>"><?= e(date('M j, Y · g:i a', strtotime($post['CreationDate']))) ?></time>
            </div>
        </div>
        <?php if ($userId): ?>
            <details class="community-menu">
                <summary aria-label="Post options">⋯</summary>
                <div class="community-menu-actions">
                    <?php if ($isOwner): ?>
                        <a class="game-btn secondary" href="<?= e(communityUrl($feedQuery + ['edit' => $postId]) . '#post-' . $postId) ?>">Edit post</a>
                    <?php endif; ?>
                    <form method="post" action="<?= e($postUrl) ?>">
                        <?= formTokenField('community') ?>
                        <input type="hidden" name="media_id" value="<?= e($postId) ?>">
                        <?php if ($isOwner): ?>
                            <button type="submit" class="danger" name="action" value="delete_media">Delete post</button>
                        <?php else: ?>
                            <label>Report reason<input name="reason" maxlength="500" required></label>
                            <button type="submit" name="action" value="report">Report post</button>
                        <?php endif; ?>
                    </form>
                </div>
            </details>
        <?php endif; ?>
    </div>

    <?php if ($canModerate && $post['DeletedByAdminID'] !== null): ?><small class="moderation-hidden">Hidden post</small><?php endif; ?>
    <?php if ($isOwner && $editPost === $postId): ?>
        <form method="post" action="<?= e($postUrl) ?>">
            <?= formTokenField('community') ?>
            <input type="hidden" name="media_id" value="<?= e($postId) ?>">
            <label>Edit caption
                <textarea name="description" maxlength="500" rows="3"<?= $post['FilePath'] === '' && $post['SharedMatchID'] === null ? ' required' : '' ?>><?= e($post['Description']) ?></textarea>
            </label>
            <div class="inline-actions">
                <button type="submit" name="action" value="edit">Save caption</button>
                <a href="<?= e($postUrl . '#post-' . $postId) ?>">Cancel</a>
            </div>
        </form>
    <?php elseif ($post['Description'] !== null && $post['Description'] !== ''): ?>
        <p class="community-caption"><?= e($post['Description']) ?></p>
    <?php endif; ?>
    <?php if ($post['Champion']): ?>
        <?php $matchCard = $post; require __DIR__ . '/community_match.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/community_attachment.php'; ?>
    <?php if ($canModerate): ?>
        <?php
        $moderationType = 'post';
        $moderationItemId = $postId;
        $moderationHidden = $post['DeletedByAdminID'] !== null;
        require __DIR__ . '/moderation_controls.php';
        ?>
    <?php endif; ?>

    <div class="community-reactions">
        <?php if ($userId): ?>
            <form method="post" action="<?= e($postUrl) ?>">
                <?= formTokenField('community') ?>
                <input type="hidden" name="media_id" value="<?= e($postId) ?>">
                <button type="submit" name="action" value="<?= $post['Liked'] ? 'unlike' : 'like' ?>" aria-pressed="<?= $post['Liked'] ? 'true' : 'false' ?>"><?= $post['Liked'] ? 'Unlike' : 'Like' ?> · <?= e($post['LikeCount']) ?></button>
            </form>
        <?php else: ?>
            <span><?= e($post['LikeCount']) ?> likes</span>
        <?php endif; ?>
        <details class="community-replies"<?= $selectedPost === $postId || $visibility === 'hidden-comments' ? ' open' : '' ?>>
            <summary><?= $visibility === 'hidden-comments' ? 'Hidden comments' : 'Comments' ?> · <?= e($post['CommentCount']) ?></summary>
            <?php if ((int) $post['CommentCount'] > count($replies)): ?>
                <a href="<?= e(communityUrl($feedQuery + ['post' => $postId]) . '#post-' . $postId) ?>">Show all comments</a>
            <?php endif; ?>
            <?php if ($replies): ?>
                <ul>
                    <?php foreach ($replies as $reply): ?>
                        <?php require __DIR__ . '/community_reply.php'; ?>
                    <?php endforeach; ?>
                </ul>
            <?php elseif (!$userId): ?>
                <p>No comments yet.</p>
            <?php endif; ?>
            <?php if ($userId): ?>
                <form method="post" action="<?= e($postUrl) ?>">
                    <?= formTokenField('community') ?>
                    <input type="hidden" name="media_id" value="<?= e($postId) ?>">
                    <label>Add a comment<input name="comment" maxlength="500" required></label>
                    <button type="submit" name="action" value="comment">Reply</button>
                </form>
            <?php endif; ?>
        </details>
    </div>
</article>
