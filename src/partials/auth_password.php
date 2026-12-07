<?php
$passwordId = $passwordField['id'];
$passwordHint = $passwordField['hint'] ?? '';
?>
<div class="auth-password">
    <label for="<?= e($passwordId) ?>"><?= e($passwordField['label']) ?></label>
    <div class="auth-password-controls">
        <input
            id="<?= e($passwordId) ?>"
            type="password"
            name="<?= e($passwordId) ?>"
            autocomplete="<?= e($passwordField['autocomplete']) ?>"
            enterkeyhint="<?= $passwordHint ? 'go' : 'next' ?>"
            <?php if (isset($passwordField['minimum'])): ?>minlength="<?= e($passwordField['minimum']) ?>"<?php endif; ?>
            <?php if ($passwordHint): ?>aria-describedby="<?= e($passwordId) ?>-hint"<?php endif; ?>
            required
        >
        <button type="button" class="auth-password-toggle" aria-controls="<?= e($passwordId) ?>" hidden>Show <?= e(strtolower($passwordField['label'])) ?></button>
    </div>
    <?php if ($passwordHint): ?><small class="auth-keyboard-hint" id="<?= e($passwordId) ?>-hint"><?= e($passwordHint) ?></small><?php endif; ?>
</div>
