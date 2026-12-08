<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$currentAdmin = requireRole(['admin']);

try {
    $pdo = getDatabaseConnection();

    if ($method === 'GET') {
        $roleFilter = cleanText($_GET['role'] ?? '', 20);
        $search = cleanText($_GET['search'] ?? '', 120);

        $where = [];
        $params = [];

        if ($roleFilter !== '' && in_array($roleFilter, ['student', 'teacher', 'admin'], true)) {
            $where[] = 'role = :role';
            $params[':role'] = $roleFilter;
        }
        if ($search !== '') {
            $where[] = '(full_name LIKE :q1 OR email LIKE :q2)';
            $like = '%' . $search . '%';
            $params[':q1'] = $like;
            $params[':q2'] = $like;
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';
        $sql = "SELECT id, full_name, email, role, is_active, last_login_at, created_at
                FROM users
                {$whereSql}
                ORDER BY created_at DESC, id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        jsonResponse([
            'success' => true,
            'users' => $stmt->fetchAll(),
        ]);
    }

    requireValidCsrfToken();
    $payload = getRequestPayload();
    $action = cleanText($payload['action'] ?? '', 20);

    switch ($action) {
        case 'create':
            $fullName = cleanText($payload['full_name'] ?? '', 120);
            $email = strtolower(cleanText($payload['email'] ?? '', 190));
            $password = (string) ($payload['password'] ?? '');
            $role = cleanText($payload['role'] ?? 'student', 20);
            $isActive = isset($payload['is_active']) ? (int) (bool) $payload['is_active'] : 1;

            if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                jsonError('Valid full name and email are required.', 400);
            }
            if (!in_array($role, ['student', 'teacher', 'admin'], true)) {
                jsonError('Invalid role specified.', 400);
            }
            if (strlen($password) < 8 || strlen($password) > 128) {
                jsonError('Password must be between 8 and 128 characters.', 400);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO users (full_name, email, password_hash, role, is_active)
                 VALUES (:full_name, :email, :hash, :role, :active)'
            );
            $stmt->execute([
                ':full_name' => $fullName,
                ':email' => $email,
                ':hash' => password_hash($password, PASSWORD_DEFAULT),
                ':role' => $role,
                ':active' => $isActive,
            ]);
            $newId = (int) $pdo->lastInsertId();
            recordAuditLog($pdo, (int) $currentAdmin['id'], 'USER_CREATE', 'users/' . $newId, ['email' => $email, 'role' => $role]);
            jsonResponse(['success' => true, 'id' => $newId, 'message' => 'User account created.'], 201);

        case 'update':
            $userId = validatePositiveInt($payload['id'] ?? null);
            $fullName = cleanText($payload['full_name'] ?? '', 120);
            $role = cleanText($payload['role'] ?? '', 20);
            $isActive = isset($payload['is_active']) ? (int) (bool) $payload['is_active'] : 1;
            $newPassword = (string) ($payload['password'] ?? '');

            if ($userId === null || $fullName === '' || !in_array($role, ['student', 'teacher', 'admin'], true)) {
                jsonError('Valid user id, full name, and role are required.', 400);
            }

            if ($userId === (int) $currentAdmin['id'] && ($role !== 'admin' || $isActive !== 1)) {
                jsonError('You cannot remove your own admin role or deactivate your active account.', 400);
            }

            if ($newPassword !== '') {
                if (strlen($newPassword) < 8 || strlen($newPassword) > 128) {
                    jsonError('New password must be between 8 and 128 characters.', 400);
                }
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name = :name, role = :role, is_active = :active, password_hash = :hash WHERE id = :id'
                );
                $stmt->execute([
                    ':name' => $fullName,
                    ':role' => $role,
                    ':active' => $isActive,
                    ':hash' => password_hash($newPassword, PASSWORD_DEFAULT),
                    ':id' => $userId,
                ]);
            } else {
                $stmt = $pdo->prepare(
                    'UPDATE users SET full_name = :name, role = :role, is_active = :active WHERE id = :id'
                );
                $stmt->execute([
                    ':name' => $fullName,
                    ':role' => $role,
                    ':active' => $isActive,
                    ':id' => $userId,
                ]);
            }

            recordAuditLog($pdo, (int) $currentAdmin['id'], 'USER_UPDATE', 'users/' . $userId, ['role' => $role, 'is_active' => $isActive]);
            jsonResponse(['success' => true, 'message' => 'User account updated.']);

        case 'delete':
            $userId = validatePositiveInt($payload['id'] ?? null);
            if ($userId === null) {
                jsonError('Valid user id is required.', 400);
            }
            if ($userId === (int) $currentAdmin['id']) {
                jsonError('You cannot delete your own account.', 400);
            }

            $targetStmt = $pdo->prepare('SELECT role, is_active FROM users WHERE id = :id LIMIT 1');
            $targetStmt->execute([':id' => $userId]);
            $targetUser = $targetStmt->fetch();
            if (!$targetUser) {
                jsonError('User not found.', 404);
            }
            if ($targetUser['role'] === 'admin' && (int) $targetUser['is_active'] === 1) {
                $adminCount = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'admin' AND is_active = 1")->fetchColumn();
                if ($adminCount <= 1) {
                    jsonError('Cannot delete the last active administrator account.', 400);
                }
            }

            $stmt = $pdo->prepare('DELETE FROM users WHERE id = :id');
            $stmt->execute([':id' => $userId]);
            if ($stmt->rowCount() === 0) {
                jsonError('User not found.', 404);
            }
            recordAuditLog($pdo, (int) $currentAdmin['id'], 'USER_DELETE', 'users/' . $userId);
            jsonResponse(['success' => true, 'message' => 'User account deleted.']);

        default:
            jsonError('Invalid action.', 400);
    }
} catch (PDOException $e) {
    if ((string) $e->getCode() === '23000') {
        jsonError('An account with this email already exists.', 409);
    }
    error_log('manage-users error: ' . $e->getMessage());
    jsonError('Unable to process user request.', 500);
} catch (Throwable $e) {
    error_log('manage-users unexpected error: ' . $e->getMessage());
    jsonError('Unable to process user request.', 500);
}
