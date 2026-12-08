<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['POST']);
startSecureSession();
requireValidCsrfToken();

$payload = getRequestPayload();
$fullName = cleanText($payload['full_name'] ?? '', 120);
$email = strtolower(cleanText($payload['email'] ?? '', 190));
$password = (string) ($payload['password'] ?? '');

if ($fullName === '' || mb_strlen($fullName, 'UTF-8') < 2) {
    jsonError('Full name must be at least 2 characters.', 400);
}

if ($email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    jsonError('Please enter a valid email address.', 400);
}

if (strlen($password) < 8 || strlen($password) > 128) {
    jsonError('Password must be between 8 and 128 characters.', 400);
}

try {
    $pdo = getDatabaseConnection();
    $checkStmt = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
    $checkStmt->execute([':email' => $email]);

    if ($checkStmt->fetch()) {
        jsonError('An account with this email already exists.', 409);
    }

    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    // Public registration strictly enforces the 'student' role.
    $insertStmt = $pdo->prepare(
        'INSERT INTO users (full_name, email, password_hash, role, is_active)
         VALUES (:full_name, :email, :password_hash, :role, 1)'
    );
    $insertStmt->execute([
        ':full_name' => $fullName,
        ':email' => $email,
        ':password_hash' => $passwordHash,
        ':role' => 'student',
    ]);
    $newUserId = (int) $pdo->lastInsertId();
    recordAuditLog($pdo, $newUserId, 'REGISTER_STUDENT', 'auth/register', ['email' => $email]);

    jsonResponse([
        'success' => true,
        'message' => 'Student account created successfully. You may now log in.',
    ], 201);
} catch (Throwable $e) {
    error_log('Registration error: ' . $e->getMessage());
    jsonError('Unable to complete registration at this time.', 500);
}
