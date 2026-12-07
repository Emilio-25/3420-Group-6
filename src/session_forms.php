<?php

function formToken(string $scope): string
{
    return $_SESSION[$scope . '_csrf'] ??= bin2hex(random_bytes(32));
}

function validFormToken(string $scope, mixed $submitted): bool
{
    return is_string($submitted) && hash_equals(formToken($scope), $submitted);
}

function formTokenField(string $scope): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(formToken($scope)) . '">';
}

function flashMessage(string $scope, string $type, string $message): void
{
    $_SESSION[$scope . '_flash'][] = ['type' => $type, 'message' => $message];
}

function takeFlashMessages(string $scope): array
{
    $messages = $_SESSION[$scope . '_flash'] ?? [];
    unset($_SESSION[$scope . '_flash']);
    return $messages;
}

function renderFlashMessages(string $scope): string
{
    $html = '';
    foreach (takeFlashMessages($scope) as $message) {
        $error = $message['type'] === 'error';
        $html .= '<p class="notice' . ($error ? ' error' : '') . '" role="' . ($error ? 'alert' : 'status') . '">'
            . e($message['message']) . '</p>';
    }
    return $html;
}
