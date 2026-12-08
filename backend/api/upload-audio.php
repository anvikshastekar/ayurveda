<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

const MAX_AUDIO_SIZE_BYTES = 10485760; // 10 MB

requireHttpMethod(['POST']);
requireRole(['teacher', 'admin']);
requireValidCsrfToken();

if (!isset($_FILES['audio']) || !is_array($_FILES['audio'])) {
    jsonError('No MP3 audio file uploaded.', 400);
}

$file = $_FILES['audio'];
if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
    jsonError('Audio upload failed. Please check file size and try again.', 400);
}

$size = (int) ($file['size'] ?? 0);
if ($size <= 0 || $size > MAX_AUDIO_SIZE_BYTES) {
    jsonError('Audio file must be between 1 byte and 10 MB.', 400);
}

$originalName = cleanText($file['name'] ?? 'shloka.mp3', 200);
$ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));
if ($ext !== 'mp3') {
    jsonError('Only .mp3 audio files are permitted.', 400);
}

$tmpPath = (string) ($file['tmp_name'] ?? '');
if (!is_uploaded_file($tmpPath)) {
    jsonError('Invalid upload source.', 400);
}

$detectedMime = '';
if (!isValidMp3Upload($tmpPath, $detectedMime)) {
    jsonError('Uploaded file failed MP3 format and MIME verification.', 400);
}

$dirs = getStorageDirectories();
$uploadDir = $dirs['uploads_shlokas'];
if (!is_dir($uploadDir) && !mkdir($uploadDir, 0750, true)) {
    error_log('Failed to create audio upload directory: ' . $uploadDir);
    jsonError('Server storage error.', 500);
}

$randomName = bin2hex(random_bytes(16)) . '.mp3';
$destPath = $uploadDir . DIRECTORY_SEPARATOR . $randomName;
$relativeStoragePath = 'uploads/shlokas/' . $randomName;

if (!move_uploaded_file($tmpPath, $destPath)) {
    error_log('Failed to move uploaded audio file.');
    jsonError('Unable to store uploaded audio file.', 500);
}
@chmod($destPath, 0640);

$shlokaId = validatePositiveInt($_POST['shloka_id'] ?? null);
$verifiedTeacherName = cleanText($_POST['verified_teacher_name'] ?? '', 150);

if ($shlokaId !== null) {
    try {
        $pdo = getDatabaseConnection();
        $pdo->beginTransaction();

        $oldStmt = $pdo->prepare('SELECT audio_file_path FROM shlokas WHERE id = :id FOR UPDATE');
        $oldStmt->execute([':id' => $shlokaId]);
        $existing = $oldStmt->fetch();

        if (!$existing) {
            $pdo->rollBack();
            @unlink($destPath);
            jsonError('Target shloka record not found.', 404);
        }

        $updateStmt = $pdo->prepare(
            "UPDATE shlokas
             SET audio_file_path = :path,
                 audio_original_name = :orig,
                 audio_mime_type = :mime,
                 audio_size_bytes = :size,
                 verified_teacher_name = COALESCE(NULLIF(:teacher, ''), verified_teacher_name)
             WHERE id = :id"
        );
        $updateStmt->execute([
            ':path' => $relativeStoragePath,
            ':orig' => basename($originalName),
            ':mime' => $detectedMime,
            ':size' => $size,
            ':teacher' => $verifiedTeacherName,
            ':id' => $shlokaId,
        ]);

        $pdo->commit();

        // Remove old uploaded file if it lived in backend/uploads/shlokas/
        if (!empty($existing['audio_file_path']) && str_starts_with((string) $existing['audio_file_path'], 'uploads/shlokas/')) {
            $oldFull = resolveSafeAudioFile((string) $existing['audio_file_path']);
            if ($oldFull !== null && $oldFull !== realpath($destPath)) {
                @unlink($oldFull);
            }
        }
    } catch (Throwable $e) {
        if (isset($pdo) && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        @unlink($destPath);
        error_log('upload-audio DB error: ' . $e->getMessage());
        jsonError('Unable to attach audio to shloka.', 500);
    }
}

jsonResponse([
    'success' => true,
    'message' => 'Approved MP3 audio uploaded successfully.',
    'audio' => [
        'audio_file_path' => $relativeStoragePath,
        'audio_original_name' => basename($originalName),
        'audio_mime_type' => $detectedMime,
        'audio_size_bytes' => $size,
        'shloka_id' => $shlokaId,
        'audio_stream_url' => $shlokaId !== null ? ('api/get-shloka.php?stream=1&id=' . $shlokaId) : null,
    ],
], 201);
