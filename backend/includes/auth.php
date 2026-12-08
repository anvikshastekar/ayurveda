<?php
declare(strict_types=1);

require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/csrf.php';

/**
 * Secure session lifecycle and server-side RBAC authorization.
 */

const SESSION_IDLE_TIMEOUT_SECONDS = 1800; // 30 minutes
const SESSION_MAX_LIFETIME_SECONDS = 28800; // 8 hours

function isHttpsRequest(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if (isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443) {
        return true;
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_PROTO']) && strtolower((string) $_SERVER['HTTP_X_FORWARDED_PROTO']) === 'https') {
        return true;
    }
    return false;
}

function startSecureSession(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        enforceSessionTimeouts();
        return;
    }

    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.cookie_httponly', '1');

    session_name('MARMA_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'domain' => '',
        'secure' => isHttpsRequest(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);

    session_start();
    enforceSessionTimeouts();
}

function enforceSessionTimeouts(): void
{
    $now = time();

    if (isset($_SESSION['last_activity']) && ($now - (int) $_SESSION['last_activity']) > SESSION_IDLE_TIMEOUT_SECONDS) {
        destroyCurrentSession();
        session_start();
        return;
    }

    if (isset($_SESSION['created_at']) && ($now - (int) $_SESSION['created_at']) > SESSION_MAX_LIFETIME_SECONDS) {
        destroyCurrentSession();
        session_start();
        return;
    }

    $_SESSION['last_activity'] = $now;
    if (!isset($_SESSION['created_at'])) {
        $_SESSION['created_at'] = $now;
    }
}

function destroyCurrentSession(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            [
                'expires' => time() - 42000,
                'path' => $params['path'] ?? '/',
                'domain' => $params['domain'] ?? '',
                'secure' => (bool) ($params['secure'] ?? false),
                'httponly' => true,
                'samesite' => $params['samesite'] ?? 'Lax',
            ]
        );
    }
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

function establishAuthenticatedSession(array $user): void
{
    startSecureSession();
    session_regenerate_id(true);

    $now = time();
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'full_name' => (string) $user['full_name'],
        'email' => (string) $user['email'],
        'role' => (string) $user['role'],
        'cohort' => (string) ($user['cohort'] ?? 'BAMS Year 1 - Section A'),
    ];
    $_SESSION['created_at'] = $now;
    $_SESSION['last_activity'] = $now;

    rotateCsrfToken();
}

function getAuthenticatedUser(): ?array
{
    startSecureSession();
    if (empty($_SESSION['user']) || !is_array($_SESSION['user'])) {
        return null;
    }
    return $_SESSION['user'];
}

function requireAuth(): array
{
    $user = getAuthenticatedUser();
    if ($user === null) {
        jsonError('Authentication required.', 401);
    }
    return $user;
}

function requireRole(array $allowedRoles): array
{
    $user = requireAuth();
    if (!in_array($user['role'], $allowedRoles, true)) {
        jsonError('Forbidden: insufficient permissions.', 403);
    }
    return $user;
}

function getSessionMeta(): array
{
    startSecureSession();
    return [
        'started_at' => (int) ($_SESSION['created_at'] ?? time()),
        'last_activity' => (int) ($_SESSION['last_activity'] ?? time()),
        'idle_timeout_seconds' => SESSION_IDLE_TIMEOUT_SECONDS,
        'max_lifetime_seconds' => SESSION_MAX_LIFETIME_SECONDS,
    ];
}

function userCanAccessModule(PDO $pdo, array $user, string $moduleId): bool
{
    $role = (string) ($user['role'] ?? '');
    if ($role === 'admin') {
        return true;
    }

    if ($role === 'teacher') {
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM teacher_topic_assignments
             WHERE teacher_id = :tid AND module_id = :mid AND is_active = 1
             LIMIT 1'
        );
        $stmt->execute([
            ':tid' => (int) $user['id'],
            ':mid' => $moduleId,
        ]);
        return (bool) $stmt->fetchColumn();
    }

    if ($role === 'student') {
        $stmt = $pdo->prepare(
            'SELECT 1
             FROM teacher_topic_assignments tta
             INNER JOIN users u ON u.id = tta.teacher_id
             WHERE tta.module_id = :mid
               AND tta.is_active = 1
               AND tta.allocated_to_students = 1
               AND u.is_active = 1
             LIMIT 1'
        );
        $stmt->execute([':mid' => $moduleId]);
        return (bool) $stmt->fetchColumn();
    }

    return false;
}
