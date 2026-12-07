<?php

const COMMUNITY_FILTER_LABELS = [
    'all' => 'All posts',
    'matches' => 'Match shares',
    'attachments' => 'Attachments',
];

const COMMUNITY_VISIBILITY_LABELS = [
    'all' => 'Visible & hidden',
    'hidden-posts' => 'Hidden posts',
    'hidden-comments' => 'Hidden comments',
];

function communityVisibility(mixed $value, bool $canModerate): string
{
    return $canModerate && is_string($value) && isset(COMMUNITY_VISIBILITY_LABELS[$value]) ? $value : 'all';
}

function communityUrl(array $query = []): string
{
    return 'community.php' . ($query ? '?' . http_build_query($query) : '');
}

function communityMatch(int $matchId, int $userId): ?array
{
    return oneRow(
        'SELECT m.MatchID, m.GameMode, m.PlayedAt, ps.Champion, ps.WinOrLoss, ps.Kills, ps.Deaths, ps.Assists
         FROM `Match` m JOIN PlayerStat ps ON ps.MatchID = m.MatchID
         WHERE m.MatchID = ? AND ps.UserID = ? AND m.RiotMatchID IS NOT NULL',
        [$matchId, $userId]
    );
}

function createCommunityMatchPost(int $userId, int $matchId, string $upload, string $caption): int
{
    $db = db();
    $db->beginTransaction();
    try {
        // Serialize match sharing with Riot unlinking before checking ownership.
        $lock = $db->prepare('SELECT UserID FROM `User` WHERE UserID = ? FOR UPDATE');
        $lock->execute([$userId]);
        if ($lock->fetchColumn() === false || !communityMatch($matchId, $userId)) {
            throw new DomainException('Choose an imported match from your own history.');
        }

        $stmt = $db->prepare('INSERT INTO Media (FilePath, Description, UserID, SharedMatchID) VALUES (?, ?, ?, ?)');
        $stmt->execute([$upload, $caption, $userId, $matchId]);
        $postId = (int) $db->lastInsertId();
        $db->commit();
        return $postId;
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function updateCommunityCaption(int $userId, int $postId, string $caption): void
{
    $db = db();
    $db->beginTransaction();
    try {
        $post = oneRow(
            'SELECT FilePath, SharedMatchID FROM Media WHERE MediaID = ? AND UserID = ? AND DeletedByAdminID IS NULL FOR UPDATE',
            [$postId, $userId]
        );
        if (!$post) {
            throw new DomainException('You can only edit your own posts.');
        }
        if ($caption === '' && $post['FilePath'] === '' && $post['SharedMatchID'] === null) {
            throw new DomainException('A post without an attachment or shared match needs a caption.');
        }
        $db->prepare('UPDATE Media SET Description = ? WHERE MediaID = ? AND UserID = ?')
            ->execute([$caption, $postId, $userId]);
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }
}

function communityFeedPage(?int $userId, int $before, int $selectedPost, bool $myPosts, string $filter, bool $includeHidden, string $visibility = 'all'): array
{
    $comments = [];
    $nextBefore = null;
    $filters = $includeHidden ? [] : ['p.DeletedByAdminID IS NULL'];
    $visibility = communityVisibility($visibility, $includeHidden);
    if ($visibility === 'hidden-posts') {
        $filters[] = 'p.DeletedByAdminID IS NOT NULL';
    } elseif ($visibility === 'hidden-comments') {
        $filters[] = 'EXISTS (SELECT 1 FROM `Comment` c WHERE c.MediaID = p.MediaID AND c.HiddenByAdminID IS NOT NULL)';
    }
    $params = [$userId];
    if ($myPosts) {
        $filters[] = 'p.UserID = ?';
        $params[] = $userId;
    }
    if ($before) {
        $filters[] = 'p.MediaID < ?';
        $params[] = $before;
    }
    if ($filter === 'matches') {
        $filters[] = 'p.SharedMatchID IS NOT NULL';
    } elseif ($filter === 'attachments') {
        $filters[] = "p.FilePath <> ''";
    }
    $where = $filters ? ' WHERE ' . implode(' AND ', $filters) : '';
    $posts = allRows(
        'SELECT p.*, u.Username, m.GameMode, ps.Champion, ps.WinOrLoss, ps.Kills, ps.Deaths, ps.Assists,
                EXISTS (SELECT 1 FROM `Like` l WHERE l.MediaID = p.MediaID AND l.UserID = ?) AS Liked
         FROM Media p JOIN `User` u ON u.UserID = p.UserID
         LEFT JOIN `Match` m ON m.MatchID = p.SharedMatchID
         LEFT JOIN PlayerStat ps ON ps.MatchID = m.MatchID AND ps.UserID = p.UserID
         ' . $where . ' ORDER BY p.MediaID DESC LIMIT 11',
        $params
    );
    if (count($posts) > 10) {
        array_pop($posts);
        $nextBefore = (int) $posts[array_key_last($posts)]['MediaID'];
    }
    if ($posts) {
        $placeholders = implode(', ', array_fill(0, count($posts), '?'));
        $engagement = array_column(allRows(
            "SELECT MediaID, LikeCount, CommentCount FROM MediaEngagement WHERE MediaID IN ($placeholders)",
            array_column($posts, 'MediaID')
        ), null, 'MediaID');
        foreach ($posts as &$post) {
            $post['LikeCount'] = $engagement[$post['MediaID']]['LikeCount'] ?? 0;
            $post['CommentCount'] = $engagement[$post['MediaID']]['CommentCount'] ?? 0;
        }
        unset($post);
        $visibleReplies = match (true) {
            $visibility === 'hidden-comments' => ' AND c.HiddenByAdminID IS NOT NULL',
            !$includeHidden => ' AND c.HiddenByAdminID IS NULL',
            default => '',
        };
        $replies = allRows(
            "SELECT * FROM (
                 SELECT c.MediaID, c.CommentID, c.CommentText, c.CreationDate, c.HiddenByAdminID, u.Username,
                        COUNT(*) OVER (PARTITION BY c.MediaID) AS total_replies,
                        ROW_NUMBER() OVER (PARTITION BY c.MediaID ORDER BY c.CommentID DESC) AS reply_number
                 FROM `Comment` c JOIN `User` u ON u.UserID = c.UserID WHERE c.MediaID IN ($placeholders)$visibleReplies
             ) replies WHERE reply_number <= 20 OR MediaID = ? ORDER BY CommentID",
            [...array_column($posts, 'MediaID'), $selectedPost]
        );
        foreach ($replies as $reply) {
            $comments[$reply['MediaID']][] = $reply;
        }
        if ($includeHidden) {
            foreach ($posts as &$post) {
                $post['CommentCount'] = $comments[$post['MediaID']][0]['total_replies'] ?? 0;
            }
            unset($post);
        }
    }
    return ['posts' => $posts, 'comments' => $comments, 'nextBefore' => $nextBefore];
}
