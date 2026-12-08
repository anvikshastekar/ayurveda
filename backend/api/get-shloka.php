<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$user = requireAuth();
$isEditor = in_array($user['role'], ['teacher', 'admin'], true);

$stream = ($_GET['stream'] ?? '') === '1';
$shlokaId = validatePositiveInt($_GET['id'] ?? null);
$marmaId = validatePositiveInt($_GET['marma_id'] ?? null);

try {
    $pdo = getDatabaseConnection();

    if ($stream) {
        if ($shlokaId === null) {
            jsonError('Valid shloka id is required for audio streaming.', 400);
        }

        $sql = 'SELECT s.id, s.audio_file_path, s.audio_original_name, m.is_published
                FROM shlokas s
                INNER JOIN marmas m ON m.id = s.marma_id
                WHERE s.id = :id
                LIMIT 1';
        $stmt = $pdo->prepare($sql);
        $stmt->execute([':id' => $shlokaId]);
        $row = $stmt->fetch();

        if (!$row || (!$isEditor && (int) $row['is_published'] !== 1) || empty($row['audio_file_path'])) {
            http_response_code(404);
            exit;
        }

        $filePath = resolveSafeAudioFile((string) $row['audio_file_path']);
        if ($filePath === null) {
            http_response_code(404);
            exit;
        }

        $fileSize = filesize($filePath);
        if ($fileSize === false || $fileSize <= 0) {
            http_response_code(404);
            exit;
        }

        $start = 0;
        $end = $fileSize - 1;
        $statusCode = 200;

        if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/bytes=(\d*)-(\d*)/i', (string) $_SERVER['HTTP_RANGE'], $matches)) {
            $rangeStart = $matches[1] !== '' ? (int) $matches[1] : 0;
            $rangeEnd = $matches[2] !== '' ? (int) $matches[2] : ($fileSize - 1);

            if ($rangeStart > $rangeEnd || $rangeStart >= $fileSize) {
                header("Content-Range: bytes */{$fileSize}");
                http_response_code(416);
                exit;
            }
            $start = max(0, $rangeStart);
            $end = min($fileSize - 1, $rangeEnd);
            $statusCode = 206;
        }

        $length = $end - $start + 1;
        sendApiSecurityHeaders(false);
        header('Content-Type: audio/mpeg');
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . $length);
        header('Cache-Control: private, max-age=3600');
        if ($statusCode === 206) {
            header("Content-Range: bytes {$start}-{$end}/{$fileSize}");
        }
        http_response_code($statusCode);

        $fh = fopen($filePath, 'rb');
        if ($fh === false) {
            exit;
        }
        fseek($fh, $start);
        $remaining = $length;
        $chunkSize = 8192;
        while ($remaining > 0 && !feof($fh)) {
            $readLen = min($chunkSize, $remaining);
            $buffer = fread($fh, $readLen);
            if ($buffer === false) {
                break;
            }
            echo $buffer;
            $remaining -= strlen($buffer);
            if (ob_get_level() > 0) {
                ob_flush();
            }
            flush();
        }
        fclose($fh);
        exit;
    }

    if ($shlokaId !== null) {
        $stmt = $pdo->prepare(
            'SELECT s.*, m.is_published, m.name_sa AS marma_name_sa, m.name_translit AS marma_name_translit
             FROM shlokas s
             INNER JOIN marmas m ON m.id = s.marma_id
             WHERE s.id = :id' . ($isEditor ? '' : ' AND m.is_published = 1') . '
             LIMIT 1'
        );
        $stmt->execute([':id' => $shlokaId]);
        $shloka = $stmt->fetch();
        if (!$shloka) {
            jsonError('Shloka not found.', 404);
        }
        $hasAudio = !empty($shloka['audio_file_path']);
        $shloka['has_audio'] = $hasAudio;
        $shloka['audio_stream_url'] = $hasAudio ? ('api/get-shloka.php?stream=1&id=' . (int) $shloka['id']) : null;
        unset($shloka['audio_file_path']);

        jsonResponse(['success' => true, 'shloka' => $shloka]);
    }

    if ($marmaId !== null) {
        $stmt = $pdo->prepare(
            'SELECT s.*
             FROM shlokas s
             INNER JOIN marmas m ON m.id = s.marma_id
             WHERE s.marma_id = :marma_id' . ($isEditor ? '' : ' AND m.is_published = 1') . '
             ORDER BY s.display_order ASC, s.id ASC'
        );
        $stmt->execute([':marma_id' => $marmaId]);
        $rows = array_map(static function (array $row): array {
            $hasAudio = !empty($row['audio_file_path']);
            $row['has_audio'] = $hasAudio;
            $row['audio_stream_url'] = $hasAudio ? ('api/get-shloka.php?stream=1&id=' . (int) $row['id']) : null;
            unset($row['audio_file_path']);
            return $row;
        }, $stmt->fetchAll());

        jsonResponse(['success' => true, 'shlokas' => $rows]);
    }

    // List all shlokas (for admin/teacher management view)
    if (!$isEditor) {
        jsonError('Please specify marma_id or id.', 400);
    }

    $stmt = $pdo->query(
        'SELECT s.id, s.marma_id, s.title, s.sanskrit_text, s.transliteration, s.meaning,
                s.verse_reference, s.audio_file_path, s.audio_original_name, s.verified_teacher_name,
                s.display_order, m.code AS marma_code, m.name_translit AS marma_name_translit
         FROM shlokas s
         INNER JOIN marmas m ON m.id = s.marma_id
         ORDER BY m.name_translit ASC, s.display_order ASC'
    );
    $rows = array_map(static function (array $row): array {
        $hasAudio = !empty($row['audio_file_path']);
        $row['has_audio'] = $hasAudio;
        $row['audio_stream_url'] = $hasAudio ? ('api/get-shloka.php?stream=1&id=' . (int) $row['id']) : null;
        unset($row['audio_file_path']);
        return $row;
    }, $stmt->fetchAll());

    jsonResponse(['success' => true, 'shlokas' => $rows]);
} catch (Throwable $e) {
    error_log('get-shloka error: ' . $e->getMessage());
    jsonError('Unable to retrieve shloka content.', 500);
}
