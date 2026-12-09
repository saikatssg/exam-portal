<?php
declare(strict_types=1);

require_once __DIR__ . '/../auth/middleware.php';

function start_secure_session(): void
{
    startSecureSession();
}

function current_user(): ?array
{
    return currentUser();
}

function attempt_login(string $username, string $plainPassword): array
{
    return attemptLogin($username, $plainPassword);
}

function logout_user(): void
{
    logoutUser();
}

function require_auth(bool $isAjax = false): array
{
    return requireAuth($isAjax);
}
