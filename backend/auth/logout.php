<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['POST']);
startSecureSession();
requireValidCsrfToken();

$user = getAuthenticatedUser();
if ($user !== null) {
    try {
        $pdo = getDatabaseConnection();
        recordAuditLog($pdo, (int) $user['id'], 'LOGOUT', 'auth/logout');
    } catch (Throwable $e) {
        // Non-fatal
    }
}

destroyCurrentSession();

jsonResponse([
    'success' => true,
    'message' => 'Logged out successfully.',
]);
