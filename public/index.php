<?php
require_once __DIR__ . '/bootstrap.php';

$home = homePath(currentRole());
if ($home !== 'index.php') {
    header('Location: ' . $home);
    exit;
}

$pageStyles = ['dashboard.css'];
$pageTitle = 'StatTrax';
$bodyClass = 'home-page';
require __DIR__ . '/../src/partials/header.php';
?>
<section class="game-hero">
    <div class="hero-grid-glow" aria-hidden="true"></div>
    <div class="hero-copy">
        <h1><span>STAT</span>TRAX</h1>
        <div class="hero-actions">
            <a class="game-btn primary" href="login.php">Player Login</a>
            <a class="game-btn secondary" href="register.php">Create Account</a>
            <a class="game-btn secondary" href="admin_login.php">Admin Login</a>
        </div>
    </div>
</section>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
