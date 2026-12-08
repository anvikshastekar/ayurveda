<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$user = requireAuth();

try {
    $pdo = getDatabaseConnection();

    if ($method === 'GET') {
        $moduleId = cleanText($_GET['module_id'] ?? '', 50);
        if ($moduleId !== '') {
            $stmt = $pdo->prepare(
                'SELECT module_id, context_key, items_json, canvas_height, updated_at
                 FROM practice_notes
                 WHERE user_id = :uid AND module_id = :mid'
            );
            $stmt->execute([
                ':uid' => (int) $user['id'],
                ':mid' => $moduleId,
            ]);
        } else {
            $stmt = $pdo->prepare(
                'SELECT module_id, context_key, items_json, canvas_height, updated_at
                 FROM practice_notes
                 WHERE user_id = :uid'
            );
            $stmt->execute([':uid' => (int) $user['id']]);
        }

        $notes = [];
        foreach ($stmt->fetchAll() as $row) {
            $notes[] = [
                'module_id' => $row['module_id'],
                'context_key' => $row['context_key'],
                'items' => json_decode((string) $row['items_json'], true) ?: [],
                'canvas_height' => (int) $row['canvas_height'],
                'updated_at' => $row['updated_at'],
            ];
        }

        jsonResponse([
            'success' => true,
            'notes' => $notes,
        ]);
    }

    requireValidCsrfToken();
    $payload = getRequestPayload();

    $moduleId = cleanText($payload['module_id'] ?? '', 50);
    $contextKey = cleanText($payload['context_key'] ?? '', 120);
    $canvasHeight = max(120, min(1200, (int) ($payload['canvas_height'] ?? 240)));
    $items = $payload['items'] ?? null;

    if (!in_array($moduleId, ['topic-1', 'topic-2', 'topic-3'], true)) {
        jsonError('Invalid module_id.', 400);
    }
    if ($contextKey === '' || !preg_match('/^[A-Za-z0-9_.:\/-]{1,120}$/', $contextKey)) {
        jsonError('Invalid canvas context_key.', 400);
    }
    if (!is_array($items)) {
        jsonError('items must be an array.', 400);
    }

    $encoded = json_encode($items, JSON_UNESCAPED_UNICODE);
    if ($encoded === false || strlen($encoded) > 524288) {
        jsonError('Canvas payload exceeds maximum allowed size (512 KB).', 400);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO practice_notes (user_id, module_id, context_key, items_json, canvas_height)
         VALUES (:uid, :mid, :ctx, :items, :h)
         ON DUPLICATE KEY UPDATE
           items_json = VALUES(items_json),
           canvas_height = VALUES(canvas_height)'
    );
    $stmt->execute([
        ':uid' => (int) $user['id'],
        ':mid' => $moduleId,
        ':ctx' => $contextKey,
        ':items' => $encoded,
        ':h' => $canvasHeight,
    ]);

    jsonResponse([
        'success' => true,
        'message' => 'Practice canvas saved.',
    ]);
} catch (Throwable $e) {
    error_log('practice-notes error: ' . $e->getMessage());
    jsonError('Unable to save or load practice notes.', 500);
}
