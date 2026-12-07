<?php
require_once __DIR__ . '/bootstrap.php';
require_once __DIR__ . '/../src/riot/RiotKeyStore.php';
requireRole('admin');

$pageStyles = ['admin-settings.css'];
$pageTitle = 'Admin Settings';
header('Cache-Control: no-store');

$error = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? 'save';
    $validToken = validFormToken('riot_key_settings', $_POST['csrf_token'] ?? null);

    if ($action === 'reveal') {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        if (!$validToken) {
            http_response_code(403);
            echo json_encode(['error' => 'Your session expired. Refresh the page and try again.']);
            exit;
        }
        $key = riotApiKey();
        if ($key === '') {
            http_response_code(404);
            echo json_encode(['error' => 'No Riot API key is configured.']);
            exit;
        }
        echo json_encode(['key' => $key], JSON_INVALID_UTF8_SUBSTITUTE);
        exit;
    }

    if (!$validToken) {
        http_response_code(403);
        $error = 'Your session expired. Refresh the page and try again.';
    } elseif ($action === 'save') {
        try {
            $key = $_POST['riot_api_key'] ?? '';
            saveRiotApiKey(is_string($key) ? $key : '');
            flashMessage('riot_key_settings', 'status', 'Riot API key saved. New Riot requests will use it.');
            header('Location: admin_settings.php#riot-api', true, 303);
            exit;
        } catch (DomainException $exception) {
            $error = $exception->getMessage();
        } catch (RuntimeException $exception) {
            error_log('[StatTrax Admin Settings] ' . $exception->getMessage());
            $error = 'Could not save the key. Check that PHP can write to the private key directory.';
        }
    }
}

$configured = riotApiKey() !== '';
require __DIR__ . '/../src/partials/header.php';
?>
<h1>Admin Settings</h1>
<section class="panel" aria-labelledby="admin-account-heading">
    <h2 id="admin-account-heading">Admin Account</h2>
    <p><?= e(currentUser()['email'] ?? currentUser()['display']) ?></p>
</section>
<section id="riot-api" class="panel" aria-labelledby="riot-api-heading">
    <h2 id="riot-api-heading">Riot API</h2>
    <?= renderFlashMessages('riot_key_settings') ?>
    <?php if ($error): ?><p class="notice error" role="alert"><?= e($error) ?></p><?php endif; ?>

    <?php if ($configured): ?>
        <div class="riot-key-display">
            <label for="current-riot-key">Current API key
                <input id="current-riot-key" type="password" value="••••••••••••" readonly autocomplete="off" spellcheck="false">
            </label>
            <button id="toggle-riot-key" type="button" aria-controls="current-riot-key" hidden>Reveal</button>
            <p id="riot-key-error" class="notice error" role="alert" hidden></p>
        </div>
    <?php else: ?>
        <p>No Riot API key is configured.</p>
    <?php endif; ?>

    <form id="riot-key-form" method="post" action="admin_settings.php#riot-api" autocomplete="off">
        <?= formTokenField('riot_key_settings') ?>
        <label><?= $configured ? 'Replacement API key' : 'New API key' ?>
            <input type="password" name="riot_api_key" maxlength="120" autocomplete="new-password" spellcheck="false" required>
        </label>
        <div class="inline-actions">
            <button type="submit" name="action" value="save">Save API Key</button>
        </div>
    </form>
</section>
<?php if ($configured): ?>
    <script src="assets/admin-settings.js?v=<?= e(filemtime(__DIR__ . '/assets/admin-settings.js')) ?>" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/../src/partials/footer.php'; ?>
