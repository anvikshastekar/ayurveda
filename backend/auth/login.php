<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
startSecureSession();

if ($method === 'GET') {
    $demoMode = isDemoMode();
    $user = getAuthenticatedUser();

    jsonResponse([
        'success' => true,
        'authenticated' => $user !== null,
        'demo_mode' => $demoMode,
        'user' => $user,
        'session_meta' => $user !== null ? getSessionMeta() : null,
        'csrf_token' => getCsrfToken(),
    ]);
}

requireValidCsrfToken();

$payload = getRequestPayload();
$email = strtolower(cleanText($payload['email'] ?? '', 190));
$password = (string) ($payload['password'] ?? '');

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    jsonError('Please provide a valid email and password.', 400);
}

try {
    $pdo = getDatabaseConnection();
    $stmt = $pdo->prepare(
        'SELECT id, full_name, email, password_hash, role, cohort, is_active
         FROM users
         WHERE email = :email
         LIMIT 1'
    );
    $stmt->execute([':email' => $email]);
    $user = $stmt->fetch();

    if (!$user || (int) $user['is_active'] !== 1 || !password_verify($password, (string) $user['password_hash'])) {
        recordAuditLog($pdo, $user ? (int) $user['id'] : null, 'LOGIN_FAILED', 'auth/login', ['email' => $email]);
        jsonError('Invalid email or password.', 401);
    }

    if (password_needs_rehash((string) $user['password_hash'], PASSWORD_DEFAULT)) {
        $newHash = password_hash($password, PASSWORD_DEFAULT);
        $rehashStmt = $pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $rehashStmt->execute([
            ':hash' => $newHash,
            ':id' => (int) $user['id'],
        ]);
    }

    $updateLogin = $pdo->prepare('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = :id');
    $updateLogin->execute([':id' => (int) $user['id']]);

    establishAuthenticatedSession($user);
    recordAuditLog($pdo, (int) $user['id'], 'LOGIN', 'auth/login', ['role' => (string) $user['role']]);

    jsonResponse([
        'success' => true,
        'user' => getAuthenticatedUser(),
        'session_meta' => getSessionMeta(),
        'csrf_token' => getCsrfToken(),
    ]);
} catch (Throwable $e) {
    error_log('Login error: ' . $e->getMessage());
    jsonError('Unable to process login at this time.', 500);
}
