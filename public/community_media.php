<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/community_uploads.php';
requireLogin();
$canModerate = currentRole() === 'admin';
session_write_close();

$row = oneRow(
    'SELECT FilePath FROM Media WHERE MediaID = ?' . ($canModerate ? '' : ' AND DeletedByAdminID IS NULL'),
    [(int) ($_GET['id'] ?? 0)]
);
$name = $row['FilePath'] ?? '';
$type = communityUploadType($name);
$path = communityUploadDirectory() . '/' . $name;
$file = $type === null ? false : @fopen($path, 'rb');
if ($file === false) {
    http_response_code(404);
    exit;
}
$size = fstat($file)['size'];
$start = 0;
$end = $size - 1;
$range = $_SERVER['HTTP_RANGE'] ?? '';
header('Accept-Ranges: bytes');
if ($range !== '') {
    if (!preg_match('/\Abytes=(\d*)-(\d*)\z/', $range, $parts) || ($parts[1] === '' && $parts[2] === '')) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    if ($parts[1] === '') {
        $start = max(0, $size - (int) $parts[2]);
    } else {
        $start = (int) $parts[1];
        if ($parts[2] !== '') {
            $end = min($end, (int) $parts[2]);
        }
    }
    if ($start > $end) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$remaining = $end - $start + 1;
header('Content-Type: ' . $type);
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, no-store');
header('Content-Length: ' . $remaining);
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') {
    exit;
}
fseek($file, $start);
while ($remaining > 0 && !feof($file)) {
    $chunk = fread($file, min($remaining, 65536));
    if ($chunk === false || $chunk === '') {
        break;
    }
    echo $chunk;
    $remaining -= strlen($chunk);
}
fclose($file);
