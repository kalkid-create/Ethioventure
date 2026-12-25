
<?php

function password_hash_value(string $password): string
{
    return password_hash($password, PASSWORD_DEFAULT);
}

function password_verify_value(string $password, string $hash): bool
{
    return password_verify($password, $hash);
}

function csrf_token(): string
{
    AuthMiddleware::startSession();

    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf_token(?string $token): bool
{
    AuthMiddleware::startSession();

    if (
        empty($_SESSION['csrf_token']) ||
        !is_string($token)
    ) {
        return false;
    }
    return hash_equals($_SESSION['csrf_token'], $token);
}