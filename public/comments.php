<?php
require_once __DIR__ . '/bootstrap.php';
requireRole('admin');
header('Location: community.php', true, 303);
exit;
