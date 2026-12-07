<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/stats_report.php';
requireLogin();

$userId = currentRole() === 'user' ? currentUserId() : (int)($_GET['user_id'] ?? 1);
try {
    $rows = statsChampionPerformance($userId, statsReportRange($_GET));
} catch (DomainException $error) {
    http_response_code(400);
    header('Content-Type: text/plain; charset=utf-8');
    echo $error->getMessage();
    exit;
}

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename="stattrax_champion_report.csv"');
$out = fopen('php://output', 'w');
fputcsv($out, ['Champion', 'Matches', 'AverageKills', 'AverageDeaths', 'AverageAssists', 'Wins', 'WinRate'], escape: '');
foreach ($rows as $row) {
    fputcsv($out, $row, escape: '');
}
fclose($out);
exit;
