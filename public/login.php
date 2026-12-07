<?php
require_once __DIR__ . '/bootstrap.php';

if (isLoggedIn()) {
    header('Location: ' . homePath(currentRole()));
    exit;
}

$pageStyles = ['account-access.css'];
$pageTitle = 'Player Login';
$bodyClass = 'auth-page';
$identifier = trim((string)($_POST['identifier'] ?? ''));
$next = basename((string)($_GET['next'] ?? $_POST['next'] ?? homePath('user')));

if (!preg_match('/^[A-Za-z0-9_-]+\.php$/', $next)) {
    $next = homePath('user');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');

    if (!validFormToken('player_login', $_POST['csrf_token'] ?? null)) {
        $error = 'Your login session expired. Refresh the page and try again.';
    } elseif ($identifier === '' || $password === '') {
        $error = 'Enter your username or email and password.';
    } else {
        try {
            $row = oneRow(
                'SELECT UserID, Username, Email, Password FROM `User` WHERE Username = ? OR Email = ? LIMIT 1',
                [$identifier, $identifier]
            );

            if ($row && password_verify($password, $row['Password'])) {
                loginUser([
                    'role' => 'user',
                    'id' => (int)$row['UserID'],
                    'display' => $row['Username'],
                    'email' => $row['Email'],
                ]);

                unset($_SESSION['player_login_csrf']);
                header('Location: ' . $next);
                exit;
            }

            $error = 'Invalid username/email or password.';
        } catch (Throwable $e) {
            error_log('[StatTrax player login] ' . $e->getMessage());
            $error = 'StatTrax could not reach the database. Please try again shortly.';
        }
    }
}

require __DIR__ . '/../src/partials/header.php';
?>
<section class="auth-shell" aria-labelledby="auth-heading">
    <form method="post" class="panel auth-panel" autocomplete="on">
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <?= formTokenField('player_login') ?>

        <h1 id="auth-heading">Player Login</h1>

        <label for="identifier">Username or email
            <input
                id="identifier"
                name="identifier"
                value="<?= e($identifier) ?>"
                autocomplete="username"
                autocapitalize="none"
                spellcheck="false"
                required
            >
        </label>

        <label for="password">Password
            <input
                id="password"
                type="password"
                name="password"
                autocomplete="current-password"
                required
            >
        </label>

        <?php if ($error): ?>
            <div class="notice error" role="alert"><?= e($error) ?></div>
        <?php endif; ?>

        <button type="submit">Login</button>

        <div class="auth-form-links">
            <a href="register.php">Create account</a>
            <a href="admin_login.php">Admin login</a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
