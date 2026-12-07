<?php
require_once __DIR__ . '/bootstrap.php';
requireRole('admin');
header('Location: reports.php?view=history', true, 303);
exit;
