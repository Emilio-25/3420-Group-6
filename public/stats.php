<?php
require_once __DIR__ . '/bootstrap.php';
requireLogin();

if (currentRole() === 'user') {
    $filters = array_intersect_key($_REQUEST, array_flip(['start_date', 'end_date']));
    $query = http_build_query(array_filter($filters, 'is_string'));
    header('Location: profile.php' . ($query === '' ? '' : '?' . $query) . '#stats', true, 303);
    exit;
}

$pageStyles = ['stats.css'];
$pageTitle = 'Player Statistics';
$userId = (int) ($_REQUEST['user_id'] ?? 1);
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Player Analytics</h1>
<?php require __DIR__ . '/../src/partials/player_stats.php'; ?>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
