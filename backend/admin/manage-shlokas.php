<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$currentUser = requireRole(['admin', 'teacher']);

try {
    $pdo = getDatabaseConnection();

    if ($method === 'GET') {
        $stmt = $pdo->query(
            'SELECT ms.id, ms.module_id, m.code AS module_code, m.title AS module_title,
                    ms.sloka_uid, ms.ref, ms.acharya, ms.topic,
                    ms.lines_json, ms.spoken_lines_json, ms.phonetic_lines_json,
                    ms.connected_meaning, ms.recall_cue, ms.display_order
             FROM module_shlokas ms
             INNER JOIN modules m ON m.id = ms.module_id
             ORDER BY m.display_order ASC, ms.display_order ASC, ms.id ASC'
        );
        $shlokas = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'module_id' => $row['module_id'],
                'module_code' => $row['module_code'],
                'module_title' => $row['module_title'],
                'sloka_uid' => $row['sloka_uid'],
                'ref' => $row['ref'],
                'acharya' => $row['acharya'],
                'topic' => $row['topic'],
                'lines' => json_decode((string) ($row['lines_json'] ?? '[]'), true) ?: [],
                'spoken_lines' => json_decode((string) ($row['spoken_lines_json'] ?? '[]'), true) ?: [],
                'phonetic_lines' => json_decode((string) ($row['phonetic_lines_json'] ?? '[]'), true) ?: [],
                'connected_meaning' => $row['connected_meaning'] ?? '',
                'recall_cue' => $row['recall_cue'] ?? '',
            ];
        }, $stmt->fetchAll());

        jsonResponse([
            'success' => true,
            'shlokas' => $shlokas,
        ]);
    }

    requireValidCsrfToken();
    $payload = getRequestPayload();
    $id = validatePositiveInt($payload['id'] ?? null);
    if ($id === null) {
        jsonError('Valid shloka id is required.', 400);
    }

    $topic = cleanText($payload['topic'] ?? '', 200);
    $ref = cleanText($payload['ref'] ?? '', 200);
    $acharya = cleanText($payload['acharya'] ?? '', 120);
    $connectedMeaning = cleanText($payload['connected_meaning'] ?? '', 2000);
    $recallCue = cleanText($payload['recall_cue'] ?? '', 500);

    $linesRaw = $payload['lines'] ?? [];
    if (is_string($linesRaw)) {
        $linesRaw = preg_split('/\r\n|\r|\n/', $linesRaw) ?: [];
    }
    $lines = array_values(array_filter(array_map(static fn($l) => cleanText((string) $l, 500), (array) $linesRaw), static fn($l) => $l !== ''));

    $phoneticRaw = $payload['phonetic_lines'] ?? [];
    if (is_string($phoneticRaw)) {
        $phoneticRaw = preg_split('/\r\n|\r|\n/', $phoneticRaw) ?: [];
    }
    $phoneticLines = array_values(array_filter(array_map(static fn($l) => cleanText((string) $l, 500), (array) $phoneticRaw), static fn($l) => $l !== ''));

    if ($topic === '' || $ref === '' || $lines === []) {
        jsonError('Topic, reference, and at least one shloka line are required.', 400);
    }

    $stmt = $pdo->prepare(
        'UPDATE module_shlokas
         SET topic = :topic,
             ref = :ref,
             acharya = :acharya,
             lines_json = :lines,
             phonetic_lines_json = :phonetic,
             connected_meaning = :meaning,
             recall_cue = :cue
         WHERE id = :id'
    );
    $stmt->execute([
        ':topic' => $topic,
        ':ref' => $ref,
        ':acharya' => $acharya,
        ':lines' => json_encode($lines, JSON_UNESCAPED_UNICODE),
        ':phonetic' => json_encode($phoneticLines, JSON_UNESCAPED_UNICODE),
        ':meaning' => $connectedMeaning,
        ':cue' => $recallCue,
        ':id' => $id,
    ]);

    recordAuditLog($pdo, (int) $currentUser['id'], 'SHLOKA_UPDATE', 'module_shlokas/' . $id, ['topic' => $topic]);
    jsonResponse(['success' => true, 'message' => 'Shloka updated in database.']);
} catch (Throwable $e) {
    error_log('manage-shlokas error: ' . $e->getMessage());
    jsonError('Unable to process shloka request.', 500);
}
