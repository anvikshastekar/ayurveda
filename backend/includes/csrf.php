<?php
declare(strict_types=1);

/**
 * CSRF token generation and constant-time validation helpers.
 */

function getCsrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session must be started before accessing CSRF token.');
    }

    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function rotateCsrfToken(): string
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        throw new RuntimeException('Session must be started before rotating CSRF token.');
    }

    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}

function requireValidCsrfToken(?string $explicitToken = null): void
{
    if (session_status() !== PHP_SESSION_ACTIVE) {
        jsonError('Session required for CSRF verification.', 403);
    }

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if (!is_string($sessionToken) || $sessionToken === '') {
        jsonError('Invalid or missing CSRF session token.', 403);
    }

    $candidate = $explicitToken;
    if ($candidate === null || $candidate === '') {
        $candidate = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    }
    if ($candidate === '') {
        $payload = getRequestPayload();
        if (isset($payload['csrf_token']) && is_string($payload['csrf_token'])) {
            $candidate = $payload['csrf_token'];
        }
    }

    if (!is_string($candidate) || $candidate === '' || !hash_equals($sessionToken, $candidate)) {
        jsonError('CSRF validation failed. Please refresh and try again.', 403);
    }
}
