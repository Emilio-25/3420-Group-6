<?php
require_once __DIR__ . '/bootstrap.php';
requireRole('user');

$filters = array_intersect_key($_REQUEST, array_flip(['start_date', 'end_date']));
$query = http_build_query(array_filter($filters, 'is_string'));
header('Location: profile.php' . ($query === '' ? '' : '?' . $query) . '#stats', true, 303);
exit;
