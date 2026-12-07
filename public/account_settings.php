<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot.php';
requireRole('user');
$pageStyles = ['stats.css'];
$pageTitle = 'Account Settings';
$userId = currentUserId();

$user = oneRow('SELECT Username, Email, CreationDate FROM `User` WHERE UserID = ?', [$userId]);
if (!$user) {
    logoutUser();
    header('Location: login.php');
    exit;
}

$username = $user['Username'];
$email = $user['Email'];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    if (!validFormToken('account_settings', $_POST['csrf_token'] ?? null)) {
        $error = 'Your session expired. Refresh and try again.';
    } elseif ($username !== $user['Username'] && !preg_match('/\A[A-Za-z0-9_]{3,50}\z/', $username)) {
        $error = 'Use 3–50 letters, numbers, or underscores for your username.';
    } elseif ($email !== $user['Email'] && (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 120)) {
        $error = 'Enter a valid email address.';
    } else {
        try {
            $stmt = db()->prepare('UPDATE `User` SET Username = ?, Email = ? WHERE UserID = ?');
            $stmt->execute([$username, $email, $userId]);
            $_SESSION['auth']['display'] = $username;
            $_SESSION['auth']['email'] = $email;
            flashMessage('account_settings', 'status', 'Account settings saved.');
            header('Location: account_settings.php', true, 303);
            exit;
        } catch (PDOException $exception) {
            if ((int) ($exception->errorInfo[1] ?? 0) === 1062) {
                $error = 'That username or email is already registered.';
            } else {
                error_log('[StatTrax Account Settings] ' . $exception->getMessage());
                $error = 'Could not save your settings. Please try again.';
            }
        }
    }
}

$riotUser = null;
$riotError = null;
try {
    $riotUser = oneRow(
        'SELECT PUUID, RiotGameName, RiotTagLine, RiotPlatform FROM `User` WHERE UserID = ?',
        [$userId]
    );
} catch (PDOException $exception) {
    error_log('[StatTrax Account Settings] ' . $exception->getMessage());
    $riotError = 'Riot account settings are currently unavailable.';
}
$riotLinked = hasRealPuuid($riotUser['PUUID'] ?? null);

require __DIR__ . '/../src/partials/header.php';
?>
<h1>Account Settings</h1>
<?= renderFlashMessages('account_settings') ?>
<?php if (isset($error)): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>
<form method="post" class="panel">
    <h2>StatTrax Account</h2>
    <small>Member since <?= e(date('M j, Y', strtotime($user['CreationDate']))) ?></small>
    <?= formTokenField('account_settings') ?>
    <div class="form-row">
        <label>Username<input name="username" value="<?= e($username) ?>" maxlength="50" autocomplete="username" required></label>
        <label>Email<input type="email" name="email" value="<?= e($email) ?>" maxlength="120" autocomplete="email" required></label>
    </div>
    <div class="inline-actions"><button type="submit">Save Settings</button></div>
</form>

<section id="riot-account" class="panel riot-panel" aria-labelledby="riot-heading">
    <h2 id="riot-heading">Riot Account</h2>
    <?= renderFlashMessages('riot') ?>
    <?php if ($riotError): ?>
        <p class="notice error" role="alert"><?= e($riotError) ?></p>
    <?php elseif ($riotLinked): ?>
        <p>Linked as <strong><?= e($riotUser['RiotGameName']) ?>#<?= e($riotUser['RiotTagLine']) ?></strong>.</p>
        <div class="inline-actions">
            <form method="post" action="riot_actions.php">
                <?= formTokenField('riot') ?><button type="submit" name="action" value="sync">Sync Recent Matches</button>
            </form>
            <form method="post" action="riot_actions.php" onsubmit="return confirm('Unlink and permanently delete your imported Riot matches and stats? Riot match cards will also be removed from your Community posts.');">
                <?= formTokenField('riot') ?><button type="submit" class="danger" name="action" value="unlink">Unlink &amp; Delete Riot Data</button>
            </form>
        </div>
    <?php else: ?>
        <p>Link a Riot ID to import your League of Legends match history.</p>
        <form method="post" action="riot_actions.php">
            <?= formTokenField('riot') ?>
            <div class="form-row">
                <label>Riot ID
                    <input name="riot_id" placeholder="GameName#TAG" pattern="<?= e(RIOT_ID_INPUT_PATTERN) ?>" title="<?= e(RIOT_ID_FORMAT_MESSAGE) ?>" required>
                </label>
                <label>Server
                    <select name="platform"><?= riotPlatformOptions($riotUser['RiotPlatform'] ?? 'na1') ?></select>
                </label>
            </div>
            <button type="submit" name="action" value="link">Link &amp; Import Matches</button>
        </form>
    <?php endif; ?>
</section>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
