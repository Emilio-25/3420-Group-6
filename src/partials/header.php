<?php
$pageTitle = $pageTitle ?? 'StatTrax';
$auth = currentUser();
$pageStyles = ['style.css', ...($pageStyles ?? [])];
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> - StatTrax</title>
    <?php foreach ($pageStyles as $stylesheet): ?>
        <link rel="stylesheet" href="assets/<?= e($stylesheet) ?>?v=<?= e(filemtime(__DIR__ . '/../../public/assets/' . $stylesheet)) ?>">
    <?php endforeach; ?>
</head>
<body class="<?= e($bodyClass ?? '') ?>">
<a class="skip-link" href="#main-content">Skip to main content</a>
<header class="site-header">
    <div class="wrap header-inner<?= $auth ? '' : ' guest-header-inner' ?>">
        <a class="brand" href="<?= e(homePath(currentRole())) ?>">StatTrax</a>
        <?php if ($auth): ?>
            <nav aria-label="Main navigation">
                <?php if ($auth['role'] === 'admin'): ?>
                    <a href="reports.php">Reports</a>
                <?php else: ?>
                    <a href="matches.php">Matches</a>
                    <a href="profile.php#stats">Stats</a>
                    <a href="lookup.php">Player Lookup</a>
                <?php endif; ?>
                <a href="community.php">Community</a>
            </nav>
        <?php endif; ?>
        <div class="account-zone">
            <?php if ($auth): ?>
                <span class="role-chip <?= e($auth['role']) ?>"><?= e(strtoupper($auth['role'])) ?></span>
                <a class="account-name account-name-link" href="<?= $auth['role'] === 'admin' ? 'admin_settings.php' : 'account_settings.php' ?>" aria-label="<?= e($auth['display'] . ' account settings') ?>"><?= e($auth['display']) ?></a>
                <a class="account-link" href="logout.php">Logout</a>
            <?php else: ?>
                <a class="account-link" href="login.php">Login</a>
            <?php endif; ?>
        </div>
    </div>
</header>
<main class="wrap" id="main-content" tabindex="-1">
