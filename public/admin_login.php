<?php
require_once __DIR__ . '/bootstrap.php';

if (isLoggedIn()) {
    header('Location: ' . homePath(currentRole()));
    exit;
}

$pageStyles = ['account-access.css'];
$pageTitle = 'Administrator Login';
$bodyClass = 'auth-page';
$identifier = trim((string) ($_POST['identifier'] ?? $_POST['email'] ?? ''));
$email = strcasecmp($identifier, 'admin') === 0 ? 'admin@stattrax.local' : $identifier;
$next = basename((string)($_GET['next'] ?? $_POST['next'] ?? homePath('admin')));

if (!preg_match('/^[A-Za-z0-9_-]+\.php$/', $next)) {
    $next = homePath('admin');
}

$error = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = (string)($_POST['password'] ?? '');

    if (!validFormToken('admin_login', $_POST['csrf_token'] ?? null)) {
        $error = 'Your login session expired. Refresh the page and try again.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
        $error = 'Enter your administrator username or email and password.';
    } else {
        try {
            $row = oneRow(
                'SELECT AdminID, Email, Password, AdminLevel FROM `Admin` WHERE Email = ? LIMIT 1',
                [$email]
            );

            if ($row && password_verify($password, $row['Password'])) {
                loginUser([
                    'role' => 'admin',
                    'id' => (int)$row['AdminID'],
                    'display' => $row['Email'],
                    'level' => $row['AdminLevel'],
                ]);

                unset($_SESSION['admin_login_csrf']);
                header('Location: ' . $next);
                exit;
            }

            $error = 'Invalid administrator credentials.';
        } catch (Throwable $e) {
            error_log('[StatTrax admin login] ' . $e->getMessage());
            $error = 'StatTrax could not reach the database. Please try again shortly.';
        }
    }
}

require __DIR__ . '/../src/partials/header.php';
?>
<section class="auth-shell" aria-labelledby="auth-heading">
    <form method="post" class="panel auth-panel admin-auth-panel" autocomplete="on">
        <input type="hidden" name="next" value="<?= e($next) ?>">
        <?= formTokenField('admin_login') ?>

        <h1 id="auth-heading">Admin Login</h1>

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

        <button type="submit" class="admin-login-button">Administrator Login</button>

        <div class="auth-form-links">
            <a href="login.php">Player login</a>
        </div>
    </form>
</section>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
