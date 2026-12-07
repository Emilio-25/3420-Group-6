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
<section class="landing-hero" aria-labelledby="landing-title">
    <div class="landing-intro">
        <h1 id="landing-title">Stat<span>Trax</span></h1>
        <p>Match tracking for League of Legends.</p>
    </div>

    <dl class="landing-features">
        <div>
            <dt>Match History</dt>
            <dd>Review imported Riot games and per-match stats.</dd>
        </div>
        <div>
            <dt>Performance Reports</dt>
            <dd>Filter your games by date and export champion stats.</dd>
        </div>
        <div>
            <dt>Community</dt>
            <dd>Share matches, screenshots, and clips with other players.</dd>
        </div>
    </dl>
</section>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
