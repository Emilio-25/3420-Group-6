<?php
require_once __DIR__ . '/community_uploads.php';

function moderateCommunityItem(string $type, int $itemId, string $action, string $reason, int $reportId): void
{
    if (!in_array($type, ['post', 'comment'], true) || !in_array($action, ['hide', 'restore', 'delete'], true) || $itemId < 1) {
        throw new DomainException('Choose a valid moderation action.');
    }
    if (preg_match('/\A.{1,500}\z/us', $reason) !== 1) {
        throw new DomainException('Enter a moderation reason between 1 and 500 characters.');
    }

    $adminId = currentAdminId();
    $adminEmail = currentUser()['display'];
    $db = db();
    $file = '';
    $db->beginTransaction();
    try {
        $mediaId = $type === 'post' ? $itemId : (int) (oneRow(
            'SELECT MediaID FROM `Comment` WHERE CommentID = ?',
            [$itemId]
        )['MediaID'] ?? 0);
        $post = oneRow('SELECT FilePath, DeletedByAdminID FROM Media WHERE MediaID = ? FOR UPDATE', [$mediaId]);
        if (!$post) {
            throw new DomainException('This post is no longer available.');
        }
        if ($reportId && !oneRow('SELECT ReportID FROM Report WHERE ReportID = ? AND MediaID = ?', [$reportId, $mediaId])) {
            throw new DomainException('This item does not belong to the selected report.');
        }

        if ($type === 'comment') {
            $comment = oneRow(
                'SELECT HiddenByAdminID FROM `Comment` WHERE CommentID = ? AND MediaID = ? FOR UPDATE',
                [$itemId, $mediaId]
            );
            if (!$comment) {
                throw new DomainException('This comment is no longer available.');
            }
            $hidden = $comment['HiddenByAdminID'] !== null;
        } else {
            $hidden = $post['DeletedByAdminID'] !== null;
        }

        if (($action === 'hide' && $hidden) || ($action === 'restore' && !$hidden)) {
            throw new DomainException($hidden ? 'This item is already hidden.' : 'This item is already visible.');
        }

        if ($action === 'delete') {
            if ($type === 'comment') {
                callProcedure('CALL DeleteComment(?)', [$itemId]);
            } else {
                $db->prepare('DELETE FROM Media WHERE MediaID = ?')->execute([$mediaId]);
                $file = $post['FilePath'];
            }
        } else {
            $hiddenBy = $action === 'hide' ? $adminId : null;
            $sql = $type === 'post'
                ? 'UPDATE Media SET DeletedByAdminID = ? WHERE MediaID = ?'
                : 'UPDATE `Comment` SET HiddenByAdminID = ? WHERE CommentID = ?';
            $db->prepare($sql)->execute([$hiddenBy, $itemId]);
        }

        $db->prepare(
            'INSERT INTO ModerationAudit (MediaID, CommentID, ReportID, AdminEmail, ActionType, Reason)
             VALUES (?, ?, ?, ?, ?, ?)'
        )->execute([$mediaId, $type === 'comment' ? $itemId : null, $reportId ?: null, $adminEmail, strtoupper($action), $reason]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }

    communityDeleteUpload($file);
}
