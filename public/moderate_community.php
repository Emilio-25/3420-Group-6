<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/community.php';
require_once __DIR__ . '/../src/community_moderation.php';
require_once __DIR__ . '/../src/moderation.php';
requireRole('admin');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    header('Allow: POST');
    exit;
}

$reportId = max(0, (int) ($_POST['report_id'] ?? 0));
$mediaId = max(0, (int) ($_POST['media_id'] ?? 0));
$before = max(0, (int) ($_GET['before'] ?? 0));
$query = $before ? ['before' => $before] : [];
$page = 'community';
$feedback = 'community';
$anchor = $mediaId ? '#post-' . $mediaId : '';

if ($reportId) {
    $page = 'reports';
    $feedback = 'moderation';
    $anchor = '#report-detail';
    $status = $_GET['status'] ?? 'Pending';
    $query += ['report' => $reportId, 'status' => in_array($status, [...REPORT_STATUSES, 'All'], true) ? $status : 'Pending'];
} else {
    $filter = $_GET['type'] ?? 'all';
    if (is_string($filter) && isset(COMMUNITY_FILTER_LABELS[$filter]) && $filter !== 'all') {
        $query['type'] = $filter;
    }
    $visibility = communityVisibility($_GET['visibility'] ?? null, true);
    if ($visibility !== 'all') {
        $query['visibility'] = $visibility;
    }
    if (!empty($_GET['post'])) {
        $query['post'] = max(0, (int) $_GET['post']);
    }
}

try {
    if (!validFormToken('community_moderation', $_POST['csrf_token'] ?? null)) {
        throw new DomainException('Your session expired. Refresh the page and try again.');
    }
    $type = $_POST['item_type'] ?? '';
    $action = $_POST['action'] ?? '';
    $reason = $_POST['reason'] ?? '';
    if (!is_string($type) || !is_string($action) || !is_string($reason)) {
        throw new DomainException('Choose a valid moderation action.');
    }
    if (!$reportId && $mediaId && $type === 'comment') {
        $query['post'] = $mediaId;
    }
    // Verify that actions from a report target content belonging to that report.
    moderateCommunityItem($type, (int) ($_POST['item_id'] ?? 0), $action, trim($reason), $reportId);
    $verb = match ($action) { 'hide' => 'hidden', 'restore' => 'restored', 'delete' => 'deleted' };
    flashMessage($feedback, 'status', ucfirst($type) . ' ' . $verb . '.');
    if (!$reportId && $type === 'post' && $action === 'delete') {
        $anchor = '';
        unset($query['post']);
    }
} catch (DomainException $error) {
    flashMessage($feedback, 'error', $error->getMessage());
} catch (Throwable $error) {
    error_log('[StatTrax Community Moderation] ' . $error->getMessage());
    flashMessage($feedback, 'error', 'Could not complete the moderation action. Please try again.');
}

header('Location: ' . $page . '.php' . ($query ? '?' . http_build_query($query) : '') . $anchor, true, 303);
exit;
