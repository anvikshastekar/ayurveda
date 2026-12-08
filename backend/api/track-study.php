<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$user = requireAuth();

try {
    $pdo = getDatabaseConnection();
    $totals = getModuleStudyTotals($pdo);
    $uid = (int) $user['id'];

    if ($method === 'GET') {
        $stmt = $pdo->prepare(
            'SELECT module_id, item_key, item_label, completed_at
             FROM user_topic_completions
             WHERE user_id = :uid
             ORDER BY completed_at ASC'
        );
        $stmt->execute([':uid' => $uid]);

        $byModule = [];
        foreach ($totals as $mid => $totalCount) {
            $byModule[$mid] = [
                'completed_items' => [],
                'completed_count' => 0,
                'total_items' => $totalCount,
                'study_pct' => 0,
                'is_completed' => false,
            ];
        }

        foreach ($stmt->fetchAll() as $row) {
            $mid = $row['module_id'];
            if (!isset($byModule[$mid])) {
                $byModule[$mid] = [
                    'completed_items' => [],
                    'completed_count' => 0,
                    'total_items' => $totals[$mid] ?? 1,
                    'study_pct' => 0,
                    'is_completed' => false,
                ];
            }
            $byModule[$mid]['completed_items'][] = $row['item_key'];
        }

        foreach ($byModule as $mid => &$info) {
            $cnt = count($info['completed_items']);
            $tot = max(1, (int) $info['total_items']);
            $info['completed_count'] = $cnt;
            $info['study_pct'] = min(100, (int) round(($cnt / $tot) * 100));
            $info['is_completed'] = $cnt >= $tot;
        }
        unset($info);

        jsonResponse([
            'success' => true,
            'study_progress' => $byModule,
        ]);
    }

    requireValidCsrfToken();
    $payload = getRequestPayload();
    $moduleId = cleanText($payload['module_id'] ?? '', 50);
    $itemKey = cleanText($payload['item_key'] ?? '', 100);
    $itemLabel = cleanText($payload['item_label'] ?? '', 160);
    $completed = !array_key_exists('completed', $payload) || (bool) $payload['completed'];

    if ($moduleId === '' || $itemKey === '' || !preg_match('/^[a-zA-Z0-9._:-]+$/', $itemKey)) {
        jsonError('Valid module_id and item_key are required.', 400);
    }
    if (!userCanAccessModule($pdo, $user, $moduleId)) {
        jsonError('Forbidden: you do not have access to this module.', 403);
    }

    if ($completed) {
        $ins = $pdo->prepare(
            'INSERT INTO user_topic_completions (user_id, module_id, item_key, item_label)
             VALUES (:uid, :mid, :key, :lbl)
             ON DUPLICATE KEY UPDATE item_label = COALESCE(VALUES(item_label), item_label)'
        );
        $ins->execute([
            ':uid' => $uid,
            ':mid' => $moduleId,
            ':key' => $itemKey,
            ':lbl' => $itemLabel !== '' ? $itemLabel : null,
        ]);
    } else {
        $del = $pdo->prepare(
            'DELETE FROM user_topic_completions WHERE user_id = :uid AND module_id = :mid AND item_key = :key'
        );
        $del->execute([
            ':uid' => $uid,
            ':mid' => $moduleId,
            ':key' => $itemKey,
        ]);
    }

    $cntStmt = $pdo->prepare(
        'SELECT item_key FROM user_topic_completions WHERE user_id = :uid AND module_id = :mid ORDER BY completed_at ASC'
    );
    $cntStmt->execute([':uid' => $uid, ':mid' => $moduleId]);
    $items = $cntStmt->fetchAll(PDO::FETCH_COLUMN);

    $completedCount = count($items);
    $totalItems = max(1, (int) ($totals[$moduleId] ?? 1));
    $studyPct = min(100, (int) round(($completedCount / $totalItems) * 100));
    $isDone = $completedCount >= $totalItems ? 1 : 0;

    $upStmt = $pdo->prepare(
        'INSERT INTO user_progress (user_id, module_id, best_score, last_score, is_completed)
         VALUES (:uid, :mid, 0, 0, :done)
         ON DUPLICATE KEY UPDATE is_completed = VALUES(is_completed)'
    );
    $upStmt->execute([
        ':uid' => $uid,
        ':mid' => $moduleId,
        ':done' => $isDone,
    ]);

    jsonResponse([
        'success' => true,
        'module_id' => $moduleId,
        'completed_items' => $items,
        'completed_count' => $completedCount,
        'total_items' => $totalItems,
        'study_pct' => $studyPct,
        'is_completed' => $isDone === 1,
    ]);
} catch (Throwable $e) {
    error_log('track-study error: ' . $e->getMessage());
    jsonError('Unable to update study progress.', 500);
}

