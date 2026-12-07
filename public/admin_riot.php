<?php
header('Location: admin_settings.php#riot-api', true, $_SERVER['REQUEST_METHOD'] === 'POST' ? 307 : 302);
exit;
