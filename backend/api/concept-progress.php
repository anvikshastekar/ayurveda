<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$user = requireAuth();

try {
    $pdo = getDatabaseConnection();

    if ($method === 'POST') {
        requireValidCsrfToken();
        $payload = getRequestPayload();
        $moduleId = cleanText($payload['module_id'] ?? '', 50);
        $conceptKey = cleanText($payload['concept_key'] ?? '', 80);

        if ($moduleId === '' || $conceptKey === '') {
            jsonError('Valid module_id and concept_key are required.', 400);
        }

        if (!userCanAccessModule($pdo, $user, $moduleId)) {
            jsonError('Forbidden: you do not have access to this topic.', 403);
        }

        $catalog = getModuleClickableConcepts()[$moduleId] ?? [];
        $validKeys = array_map(static fn(array $c): string => $c['key'], $catalog);
        if (!in_array($conceptKey, $validKeys, true)) {
            jsonError('Invalid clickable concept key for this module.', 400);
        }

        $ins = $pdo->prepare(
            'INSERT INTO student_concept_progress (user_id, module_id, concept_key)
             VALUES (:uid, :mid, :ckey)
             ON DUPLICATE KEY UPDATE studied_at = CURRENT_TIMESTAMP'
        );
        $ins->execute([
            ':uid' => (int) $user['id'],
            ':mid' => $moduleId,
            ':ckey' => $conceptKey,
        ]);
    }

    $stmt = $pdo->prepare(
        'SELECT module_id, concept_key, studied_at
         FROM student_concept_progress
         WHERE user_id = :uid
         ORDER BY studied_at ASC'
    );
    $stmt->execute([':uid' => (int) $user['id']]);

    $studiedByModule = [];
    foreach ($stmt->fetchAll() as $row) {
        $studiedByModule[$row['module_id']][] = $row['concept_key'];
    }

    jsonResponse([
        'success' => true,
        'studied_by_module' => $studiedByModule,
    ]);
} catch (Throwable $e) {
    error_log('concept-progress error: ' . $e->getMessage());
    jsonError('Unable to process concept progress.', 500);
}
