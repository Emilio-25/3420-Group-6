<?php if ($error): ?>
    <p id="auth-error" class="notice error" role="alert" tabindex="-1"><?= e($error) ?></p>
<?php endif; ?>
<script src="assets/account-access.js?v=<?= e(filemtime(__DIR__ . '/../../public/assets/account-access.js')) ?>" defer></script>
