<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['POST']);
$currentAdmin = requireRole(['admin']);
requireValidCsrfToken();

$payload = getRequestPayload();
$resource = cleanText($payload['resource'] ?? 'marma', 30);
$id = validatePositiveInt($payload['id'] ?? null);

if ($id === null) {
    jsonError('Valid record id is required.', 400);
}

$audioPathsToDelete = [];

try {
    $pdo = getDatabaseConnection();
    $pdo->beginTransaction();

    switch ($resource) {
        case 'region':
            $check = $pdo->prepare('SELECT COUNT(*) FROM marmas WHERE region_id = :id');
            $check->execute([':id' => $id]);
            if ((int) $check->fetchColumn() > 0) {
                $pdo->rollBack();
                jsonError('Cannot delete a body region that still contains Marma records.', 409);
            }
            $stmt = $pdo->prepare('DELETE FROM regions WHERE id = :id');
            $stmt->execute([':id' => $id]);
            break;

        case 'hotspot':
            $stmt = $pdo->prepare('DELETE FROM hotspots WHERE id = :id');
            $stmt->execute([':id' => $id]);
            break;

        case 'shloka':
            $aStmt = $pdo->prepare('SELECT audio_file_path FROM shlokas WHERE id = :id');
            $aStmt->execute([':id' => $id]);
            $row = $aStmt->fetch();
            if ($row && !empty($row['audio_file_path'])) {
                $audioPathsToDelete[] = (string) $row['audio_file_path'];
            }
            $stmt = $pdo->prepare('DELETE FROM shlokas WHERE id = :id');
            $stmt->execute([':id' => $id]);
            break;

        case 'source':
            $stmt = $pdo->prepare('DELETE FROM content_sources WHERE id = :id');
            $stmt->execute([':id' => $id]);
            break;

        case 'marma':
            $aStmt = $pdo->prepare('SELECT audio_file_path FROM shlokas WHERE marma_id = :id AND audio_file_path IS NOT NULL');
            $aStmt->execute([':id' => $id]);
            foreach ($aStmt->fetchAll() as $row) {
                if (!empty($row['audio_file_path'])) {
                    $audioPathsToDelete[] = (string) $row['audio_file_path'];
                }
            }
            $stmt = $pdo->prepare('DELETE FROM marmas WHERE id = :id');
            $stmt->execute([':id' => $id]);
            break;

        default:
            $pdo->rollBack();
            jsonError('Unsupported resource type.', 400);
    }

    if ($stmt->rowCount() === 0) {
        $pdo->rollBack();
        jsonError('Record not found.', 404);
    }

    $pdo->commit();
    recordAuditLog($pdo, (int) $currentAdmin['id'], 'CONTENT_DELETE', $resource . '/' . $id);

    foreach ($audioPathsToDelete as $storedPath) {
        if (str_starts_with($storedPath, 'uploads/shlokas/')) {
            $safePath = resolveSafeAudioFile($storedPath);
            if ($safePath !== null) {
                @unlink($safePath);
            }
        }
    }

    jsonResponse(['success' => true, 'message' => 'Record deleted successfully.']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('delete-marma error: ' . $e->getMessage());
    jsonError('Unable to delete record.', 500);
}
