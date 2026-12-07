<?php
require_once __DIR__ . '/community.php';
require_once __DIR__ . '/community_uploads.php';

function handleCommunityPost(int $userId, array $feedQuery): never
{
    $flash = null;
    $mediaId = (int) ($_POST['media_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    try {
        if (!validFormToken('community', $_POST['csrf_token'] ?? null)) {
            $uploadRequest = str_starts_with($_SERVER['CONTENT_TYPE'] ?? '', 'multipart/form-data');
            throw new DomainException($uploadRequest && $_POST === []
                ? 'The upload exceeds the server limit. Choose a smaller file.'
                : 'Your session expired. Refresh the page and try again.');
        }

        switch ($action) {
            case 'create':
                $caption = communityText('description', false);
                $matchId = (int) ($_POST['match_id'] ?? 0);
                $upload = communitySaveUpload($_FILES['attachment'] ?? null);
                if ($caption === '' && $upload === '' && !$matchId) {
                    throw new DomainException('Write a caption, attach a file, or share a match.');
                }
                try {
                    if ($matchId) {
                        $mediaId = createCommunityMatchPost($userId, $matchId, $upload, $caption);
                    } else {
                        callProcedure('CALL CreateMediaPost(?, ?, ?)', [$userId, $upload, $caption]);
                    }
                } catch (Throwable $error) {
                    communityDeleteUpload($upload);
                    throw $error;
                }
                $flash = ['status', 'Post shared.'];
                break;

            case 'edit':
                updateCommunityCaption($userId, $mediaId, communityText('description', false));
                $flash = ['status', 'Caption updated.'];
                break;

            case 'delete_media':
                $post = oneRow('SELECT FilePath FROM Media WHERE MediaID = ? AND UserID = ? AND DeletedByAdminID IS NULL', [$mediaId, $userId]);
                if (!$post) {
                    throw new DomainException('You can only delete your own posts.');
                }
                $stmt = db()->prepare('DELETE FROM Media WHERE MediaID = ? AND UserID = ? AND DeletedByAdminID IS NULL');
                $stmt->execute([$mediaId, $userId]);
                if (!$stmt->rowCount()) {
                    throw new DomainException('This post is no longer available.');
                }
                communityDeleteUpload($post['FilePath']);
                $mediaId = 0;
                $flash = ['status', 'Post deleted.'];
                break;

            case 'like':
                $stmt = db()->prepare('INSERT INTO `Like` (UserID, MediaID)
                                      SELECT ?, MediaID FROM Media WHERE MediaID = ? AND DeletedByAdminID IS NULL
                                      ON DUPLICATE KEY UPDATE LikeID = LikeID');
                $stmt->execute([$userId, $mediaId]);
                break;

            case 'unlike':
                $stmt = db()->prepare('DELETE l FROM `Like` l JOIN Media p ON p.MediaID = l.MediaID
                                      WHERE l.UserID = ? AND l.MediaID = ? AND p.DeletedByAdminID IS NULL');
                $stmt->execute([$userId, $mediaId]);
                break;

            case 'comment':
                $stmt = db()->prepare('INSERT INTO `Comment` (CommentText, UserID, MediaID)
                                      SELECT ?, ?, MediaID FROM Media WHERE MediaID = ? AND DeletedByAdminID IS NULL');
                $stmt->execute([communityText('comment'), $userId, $mediaId]);
                if (!$stmt->rowCount()) {
                    throw new DomainException('This post is no longer available.');
                }
                break;

            case 'report':
                $stmt = db()->prepare("INSERT INTO Report (Reason, Status, UserID, MediaID)
                                      SELECT ?, 'Pending', ?, MediaID FROM Media WHERE MediaID = ? AND DeletedByAdminID IS NULL");
                $stmt->execute([communityText('reason'), $userId, $mediaId]);
                if (!$stmt->rowCount()) {
                    throw new DomainException('This post is no longer available.');
                }
                $flash = ['status', 'Report sent to the moderation queue.'];
                break;

            default:
                throw new DomainException('Unknown community action.');
        }
    } catch (DomainException $error) {
        $flash = ['error', $error->getMessage()];
    } catch (Throwable $error) {
        error_log('[StatTrax Community] ' . $error->getMessage());
        $flash = ['error', 'Could not complete that action. Please try again.'];
    }
    if ($flash) {
        flashMessage('community', $flash[0], $flash[1]);
    }
    $query = $feedQuery;
    if ($action === 'create') {
        unset($query['before']);
        if (($flash[0] ?? '') === 'error') {
            $query['compose'] = 1;
            if (!empty($matchId)) {
                $query['match'] = $matchId;
            }
        } else {
            // Show the new post even if it does not match the active content filter.
            unset($query['type']);
        }
    }
    if ($action === 'comment' && $mediaId) {
        $query['post'] = $mediaId;
    }
    if ($action === 'edit' && $mediaId && ($flash[0] ?? '') === 'error') {
        $query['edit'] = $mediaId;
    }
    $location = communityUrl($query);
    $anchor = $mediaId && in_array($action, ['like', 'unlike', 'comment', 'edit'], true) ? '#post-' . $mediaId : '';
    header('Location: ' . $location . $anchor, true, 303);
    exit;
}

function communityText(string $field, bool $required = true): string
{
    $value = $_POST[$field] ?? '';
    if (!is_string($value)) {
        throw new DomainException('Enter text between 1 and 500 characters.');
    }
    $text = trim($value);
    if (($required && $text === '') || preg_match('/\A.{0,500}\z/us', $text) !== 1) {
        throw new DomainException('Enter text between 1 and 500 characters.');
    }
    return $text;
}
