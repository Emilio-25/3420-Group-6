<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/community.php';
require_once __DIR__ . '/../src/community_uploads.php';
require_once __DIR__ . '/../src/player_matches.php';
requireLogin();
$pageStyles = ['community.css'];
$pageTitle = 'Community';

$userId = currentUserId();
$canModerate = currentRole() === 'admin';
$visibility = communityVisibility($_GET['visibility'] ?? null, $canModerate);
$before = max(0, (int) ($_GET['before'] ?? 0));
$selectedPost = max(0, (int) ($_GET['post'] ?? 0));
$editPost = max(0, (int) ($_GET['edit'] ?? 0));
$myPosts = $userId !== null && ($_GET['view'] ?? '') === 'mine';
$filter = $_GET['type'] ?? 'all';
$filter = is_string($filter) && isset(COMMUNITY_FILTER_LABELS[$filter]) ? $filter : 'all';
$scopeQuery = $myPosts ? ['view' => 'mine'] : [];
$filterQuery = $filter === 'all' ? [] : ['type' => $filter];
$visibilityQuery = $visibility === 'all' ? [] : ['visibility' => $visibility];
$browseQuery = $scopeQuery + $filterQuery + $visibilityQuery;
$feedQuery = $browseQuery + ($before ? ['before' => $before] : []);
$flash = takeFlashMessages('community')[0] ?? null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    requireRole('user');
    require_once __DIR__ . '/../src/community_actions.php';
    handleCommunityPost($userId, $feedQuery);
}

$posts = [];
$comments = [];
$nextBefore = null;
$sharedMatch = null;
$shareOptions = [];
$hasOlderMatches = false;
try {
    $sharedMatch = $userId && isset($_GET['match']) ? communityMatch((int) $_GET['match'], $userId) : null;
    if ($userId) {
        $recentMatches = recentRiotMatches($userId, 21);
        $hasOlderMatches = count($recentMatches) > 20;
        $shareOptions = array_column(array_slice($recentMatches, 0, 20), null, 'MatchID');
        if ($sharedMatch && !isset($shareOptions[$sharedMatch['MatchID']])) {
            $shareOptions = [$sharedMatch['MatchID'] => $sharedMatch] + $shareOptions;
        }
    }
    ['posts' => $posts, 'comments' => $comments, 'nextBefore' => $nextBefore] =
        communityFeedPage($userId, $before, $selectedPost, $myPosts, $filter, $canModerate, $visibility);
} catch (Throwable $error) {
    error_log('[StatTrax Community] ' . $error->getMessage());
    $flash = ['type' => 'error', 'message' => 'Could not load the community feed.'];
}

require __DIR__ . '/../src/partials/header.php';
?>
<div class="community-feed">
    <h1>Community</h1>
    <?php if ($flash): ?>
        <p class="notice<?= $flash['type'] === 'error' ? ' error' : '' ?>" role="<?= $flash['type'] === 'error' ? 'alert' : 'status' ?>"><?= e($flash['message']) ?></p>
    <?php endif; ?>

    <div class="community-browse">
        <?php if ($userId): ?>
            <nav class="community-views" aria-label="Community feeds">
                <a href="<?= e(communityUrl($filterQuery)) ?>"<?= !$myPosts ? ' aria-current="page"' : '' ?>>Latest</a>
                <a href="<?= e(communityUrl(['view' => 'mine'] + $filterQuery)) ?>"<?= $myPosts ? ' aria-current="page"' : '' ?>>My Posts</a>
            </nav>
        <?php endif; ?>
        <nav class="community-filters" aria-label="Filter posts by content">
            <?php foreach (COMMUNITY_FILTER_LABELS as $type => $label): ?>
                <a href="<?= e(communityUrl($scopeQuery + $visibilityQuery + ($type === 'all' ? [] : ['type' => $type]))) ?>"<?= $type === $filter ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if ($canModerate): ?>
            <nav class="community-filters" aria-label="Moderation visibility">
                <?php foreach (COMMUNITY_VISIBILITY_LABELS as $mode => $label): ?>
                    <a href="<?= e(communityUrl($filterQuery + ($mode === 'all' ? [] : ['visibility' => $mode]))) ?>"<?= $mode === $visibility ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
                <?php endforeach; ?>
            </nav>
        <?php endif; ?>
    </div>

    <?php if ($userId): ?>
        <details class="panel community-composer-panel"<?= $sharedMatch || isset($_GET['compose']) || (!$posts && !$before && $filter === 'all') ? ' open' : '' ?>>
            <summary>Create a post</summary>
            <form method="post" action="<?= e(communityUrl($browseQuery)) ?>" enctype="multipart/form-data" class="community-composer">
                <?= formTokenField('community') ?>
                <input type="hidden" name="action" value="create">
                <label>Caption<textarea name="description" maxlength="500" rows="3" placeholder="What happened in your last game?"></textarea></label>
                <?php if ($shareOptions): ?>
                    <label>Share a recent match
                        <select name="match_id">
                            <option value="">No match attached</option>
                            <?php foreach ($shareOptions as $option): ?>
                                <option value="<?= e($option['MatchID']) ?>"<?= $sharedMatch && $sharedMatch['MatchID'] === $option['MatchID'] ? ' selected' : '' ?>><?= e(
                                    date('M j', strtotime($option['PlayedAt'])) . ' · '
                                    . $option['Champion'] . ' · ' . $option['WinOrLoss'] . ' · '
                                    . $option['Kills'] . '/' . $option['Deaths'] . '/' . $option['Assists']
                                ) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <?php if ($sharedMatch): ?>
                        <div id="selected-match-preview"><?php $matchCard = $sharedMatch; require __DIR__ . '/../src/partials/community_match.php'; ?></div>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($hasOlderMatches): ?><a href="matches.php">Browse older matches</a><?php endif; ?>
                <label>Screenshot or clip
                    <input type="file" name="attachment" accept="image/jpeg,image/png,image/webp,image/gif,video/mp4,video/webm" aria-describedby="attachment-help">
                    <small id="attachment-help">JPEG, PNG, WebP, GIF, MP4, or WebM. Up to <?= e(min(COMMUNITY_UPLOAD_LIMIT, ini_parse_quantity(ini_get('upload_max_filesize'))) / 1024 ** 2) ?> MB on this server.</small>
                </label>
                <button type="submit">Post</button>
            </form>
        </details>
    <?php endif; ?>

    <section aria-label="<?= $myPosts ? 'My Posts' : 'Latest posts' ?>">
        <?php if ($before): ?><p><a href="<?= e(communityUrl($browseQuery)) ?>">Back to newest posts</a></p><?php endif; ?>
        <?php if (!$posts && ($flash['type'] ?? '') !== 'error'): ?>
            <div class="panel">
                <p><?= e(match (true) {
                    $filter !== 'all' => 'No posts match this filter.',
                    $visibility === 'hidden-posts' => 'No hidden posts.',
                    $visibility === 'hidden-comments' => 'No hidden comments.',
                    $before > 0 => 'No older posts.',
                    $myPosts => 'You haven’t posted yet.',
                    default => 'No posts yet.',
                }) ?></p>
            </div>
        <?php endif; ?>
        <div id="community-posts">
            <?php foreach ($posts as $post): ?>
                <?php require __DIR__ . '/../src/partials/community_post.php'; ?>
            <?php endforeach; ?>
        </div>
        <?php if ($nextBefore): ?>
            <a class="game-btn secondary" id="community-more" href="<?= e(communityUrl($browseQuery + ['before' => $nextBefore])) ?>">Load more posts</a>
        <?php endif; ?>
    </section>
</div>
<script src="assets/community.js?v=<?= e(filemtime(__DIR__ . '/assets/community.js')) ?>" defer></script>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
