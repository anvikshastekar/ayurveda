<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$user = requireAuth();

try {
    $pdo = getDatabaseConnection();

    $progStmt = $pdo->prepare(
        'SELECT module_id, best_score, last_score, is_completed, updated_at
         FROM user_progress
         WHERE user_id = :uid'
    );
    $progStmt->execute([':uid' => (int) $user['id']]);
    $progressMap = [];
    foreach ($progStmt->fetchAll() as $row) {
        $progressMap[$row['module_id']] = [
            'best_score' => (int) $row['best_score'],
            'last_score' => (int) $row['last_score'],
            'is_completed' => ((int) $row['is_completed']) === 1,
            'updated_at' => $row['updated_at'],
        ];
    }

    $attStmt = $pdo->prepare(
        'SELECT qa.id, qz.quiz_key, qz.module_id, qz.title, qa.score, qa.total, qa.percentage, qa.passed, qa.attempted_at
         FROM quiz_attempts qa
         INNER JOIN quizzes qz ON qz.id = qa.quiz_id
         WHERE qa.user_id = :uid
         ORDER BY qa.attempted_at DESC
         LIMIT 20'
    );
    $attStmt->execute([':uid' => (int) $user['id']]);

    jsonResponse([
        'success' => true,
        'progress' => $progressMap,
        'recent_attempts' => $attStmt->fetchAll(),
    ]);
} catch (Throwable $e) {
    error_log('get-progress error: ' . $e->getMessage());
    jsonError('Unable to load learning progress.', 500);
}
