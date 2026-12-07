<?php
require_once __DIR__ . '/bootstrap.php';
requireRole('admin');
$pageTitle = 'Comment Moderation';

$before = max(0, (int) ($_GET['before'] ?? 0));
$pageUrl = 'comments.php' . ($before ? '?before=' . $before : '');
$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $commentId = filter_var($_POST['comment_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    if (!validFormToken('moderate_comment', $_POST['csrf_token'] ?? null)) {
        http_response_code(403);
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif (!$commentId) {
        $error = 'Choose a comment to delete.';
    } else {
        try {
            $result = callProcedure('CALL DeleteComment(?)', [$commentId]);
            $deleted = (int) ($result[0]['RowsDeleted'] ?? 0);
            flashMessage('moderate_comment', 'status', $deleted ? 'Comment deleted.' : 'This comment was already removed.');
            header('Location: ' . $pageUrl, true, 303);
            exit;
        } catch (PDOException $exception) {
            error_log('[StatTrax Comment Moderation] ' . $exception->getMessage());
            $error = 'Could not delete the comment. Please try again.';
        }
    }
}

$rows = [];
$nextBefore = null;
try {
    $rows = allRows(
        'SELECT c.CommentID, c.CommentText, c.CreationDate, u.Username, c.MediaID
         FROM `Comment` c JOIN `User` u ON c.UserID = u.UserID'
            . ($before ? ' WHERE c.CommentID < ?' : '') . ' ORDER BY c.CommentID DESC LIMIT 26',
        $before ? [$before] : []
    );
    if (count($rows) > 25) {
        array_pop($rows);
        $nextBefore = $rows[array_key_last($rows)]['CommentID'];
    }
} catch (PDOException $exception) {
    error_log('[StatTrax Comment Moderation] ' . $exception->getMessage());
    $error = 'Could not load comments.';
}

require __DIR__ . '/../src/partials/header.php';
?>
<h1>Comments</h1>
<?= renderFlashMessages('moderate_comment') ?>
<?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<?php if ($before): ?><p><a href="comments.php">Back to newest comments</a></p><?php endif; ?>

<?php if ($rows): ?>
    <div class="table-wrap" tabindex="0" role="region" aria-label="Comments">
        <table>
            <thead><tr><th scope="col">Comment</th><th scope="col">Author</th><th scope="col">Post</th><th scope="col">Created</th><th scope="col">Action</th></tr></thead>
            <tbody>
                <?php foreach ($rows as $row): ?>
                    <tr>
                        <td><?= e($row['CommentText']) ?></td>
                        <td><?= e($row['Username']) ?></td>
                        <td><a href="community.php?before=<?= e((int) $row['MediaID'] + 1) ?>&amp;post=<?= e($row['MediaID']) ?>#post-<?= e($row['MediaID']) ?>">#<?= e($row['MediaID']) ?></a></td>
                        <td><?= e($row['CreationDate']) ?></td>
                        <td>
                            <form method="post" action="<?= e($pageUrl) ?>" onsubmit="return confirm('Permanently delete this comment?');">
                                <?= formTokenField('moderate_comment') ?>
                                <input type="hidden" name="comment_id" value="<?= e($row['CommentID']) ?>">
                                <button type="submit" class="danger" aria-label="<?= e('Delete comment by ' . $row['Username']) ?>">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?php if ($nextBefore): ?>
        <p><a href="comments.php?before=<?= e($nextBefore) ?>">Older Comments</a></p>
    <?php endif; ?>
<?php elseif (!$error): ?>
    <p class="notice">No comments to review.</p>
<?php endif; ?>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
