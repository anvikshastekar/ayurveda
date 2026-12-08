<?php
declare(strict_types=1);

/**
 * Shared utility, validation, and JSON response helpers.
 */

function sendApiSecurityHeaders(bool $noStore = true): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    if ($noStore) {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        header('Pragma: no-cache');
    }
}

function jsonResponse(array $data, int $statusCode = 200): void
{
    if (!headers_sent()) {
        sendApiSecurityHeaders();
        header('Content-Type: application/json; charset=utf-8');
        http_response_code($statusCode);
    }

    echo json_encode(
        $data,
        JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT
    );
    exit;
}

function jsonError(string $message, int $statusCode = 400, array $extra = []): void
{
    $payload = array_merge([
        'success' => false,
        'error' => $message,
    ], $extra);

    jsonResponse($payload, $statusCode);
}

function requireHttpMethod(array $allowedMethods): string
{
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($method, $allowedMethods, true)) {
        header('Allow: ' . implode(', ', $allowedMethods));
        jsonError('Method not allowed.', 405);
    }
    return $method;
}

function getRequestPayload(): array
{
    static $cached = null;
    if (is_array($cached)) {
        return $cached;
    }

    $contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
    if (str_contains($contentType, 'application/json')) {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            $cached = [];
            return $cached;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            jsonError('Invalid JSON request body.', 400);
        }
        $cached = $decoded;
        return $cached;
    }

    $cached = $_POST;
    return $cached;
}

function cleanText($value, int $maxLength = 5000): string
{
    if (!is_string($value) && !is_numeric($value)) {
        return '';
    }
    $text = trim((string) $value);
    // Strip ASCII control characters except newline/tab
    $text = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
    if (mb_strlen($text, 'UTF-8') > $maxLength) {
        $text = mb_substr($text, 0, $maxLength, 'UTF-8');
    }
    return $text;
}

function validatePositiveInt($value): ?int
{
    if ($value === null || $value === '') {
        return null;
    }
    if (is_int($value)) {
        return $value > 0 ? $value : null;
    }
    if (is_string($value) && ctype_digit($value)) {
        $intVal = (int) $value;
        return $intVal > 0 ? $intVal : null;
    }
    return null;
}

function slugifyText(string $input): string
{
    $slug = strtolower(trim($input));
    $slug = preg_replace('/[^a-z0-9]+/', '-', $slug) ?? '';
    return trim($slug, '-');
}

/**
 * Validates SVG hotspot geometry JSON strictly to prevent invalid or unsafe SVG attributes.
 */
function validateHotspotCoordinates(string $shapeType, $rawCoordinates): ?string
{
    $coords = $rawCoordinates;
    if (is_string($rawCoordinates)) {
        $coords = json_decode($rawCoordinates, true);
    }
    if (!is_array($coords)) {
        return null;
    }

    $normalized = [];

    switch ($shapeType) {
        case 'circle':
            if (!isset($coords['cx'], $coords['cy'], $coords['r'])) {
                return null;
            }
            if (!is_numeric($coords['cx']) || !is_numeric($coords['cy']) || !is_numeric($coords['r'])) {
                return null;
            }
            $r = (float) $coords['r'];
            if ($r <= 0 || $r > 500) {
                return null;
            }
            $normalized = [
                'cx' => (float) $coords['cx'],
                'cy' => (float) $coords['cy'],
                'r' => $r,
            ];
            break;

        case 'ellipse':
            if (!isset($coords['cx'], $coords['cy'], $coords['rx'], $coords['ry'])) {
                return null;
            }
            if (!is_numeric($coords['cx']) || !is_numeric($coords['cy']) || !is_numeric($coords['rx']) || !is_numeric($coords['ry'])) {
                return null;
            }
            $rx = (float) $coords['rx'];
            $ry = (float) $coords['ry'];
            if ($rx <= 0 || $ry <= 0 || $rx > 500 || $ry > 500) {
                return null;
            }
            $normalized = [
                'cx' => (float) $coords['cx'],
                'cy' => (float) $coords['cy'],
                'rx' => $rx,
                'ry' => $ry,
            ];
            break;

        case 'polygon':
            $points = cleanText($coords['points'] ?? '', 2000);
            if ($points === '' || !preg_match('/^[0-9.,\s-]+$/', $points)) {
                return null;
            }
            $normalized = ['points' => $points];
            break;

        case 'path':
            $d = cleanText($coords['d'] ?? '', 4000);
            if ($d === '' || !preg_match('/^[MmLlHhVvCcSsQqTtAaZz0-9.,\s-]+$/', $d)) {
                return null;
            }
            $normalized = ['d' => $d];
            break;

        default:
            return null;
    }

    $encoded = json_encode($normalized, JSON_UNESCAPED_UNICODE);
    return $encoded === false ? null : $encoded;
}

function getStorageDirectories(): array
{
    $backendRoot = dirname(__DIR__);
    $projectRoot = dirname($backendRoot);

    return [
        'project_root' => $projectRoot,
        'backend_root' => $backendRoot,
        'uploads_shlokas' => $backendRoot . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'shlokas',
        'frontend_audio_shlokas' => $projectRoot . DIRECTORY_SEPARATOR . 'frontend' . DIRECTORY_SEPARATOR . 'assets' . DIRECTORY_SEPARATOR . 'audio' . DIRECTORY_SEPARATOR . 'shlokas',
    ];
}

/**
 * Verifies MP3 magic bytes (ID3v2 tag or MPEG audio frame sync) in addition to finfo MIME.
 */
function isValidMp3Upload(string $tmpPath, string &$detectedMime): bool
{
    if (!is_file($tmpPath) || !is_readable($tmpPath)) {
        return false;
    }

    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $detectedMime = (string) $finfo->file($tmpPath);
    $allowedMimes = ['audio/mpeg', 'audio/mp3', 'application/octet-stream'];
    if (!in_array($detectedMime, $allowedMimes, true)) {
        return false;
    }

    $fh = fopen($tmpPath, 'rb');
    if ($fh === false) {
        return false;
    }
    $header = fread($fh, 16);
    fclose($fh);

    if ($header === false || strlen($header) < 3) {
        return false;
    }

    // Check ID3v2 header ("ID3")
    if (substr($header, 0, 3) === 'ID3') {
        if ($detectedMime === 'application/octet-stream') {
            $detectedMime = 'audio/mpeg';
        }
        return true;
    }

    // Check MPEG-1/2 Layer III frame sync (11 set bits: 0xFF followed by 0xE0 mask)
    $b0 = ord($header[0]);
    $b1 = ord($header[1]);
    if ($b0 === 0xFF && ($b1 & 0xE0) === 0xE0) {
        if ($detectedMime === 'application/octet-stream') {
            $detectedMime = 'audio/mpeg';
        }
        return true;
    }

    return false;
}

/**
 * Resolves a stored audio path strictly within approved audio directories.
 */
function resolveSafeAudioFile(string $storedPath): ?string
{
    $normalized = str_replace('\\', '/', ltrim(trim($storedPath), '/'));
    if ($normalized === '' || str_contains($normalized, '..')) {
        return null;
    }

    $dirs = getStorageDirectories();
    $candidate = null;
    $allowedBase = null;

    if (str_starts_with($normalized, 'uploads/shlokas/')) {
        $relative = substr($normalized, strlen('uploads/shlokas/'));
        $allowedBase = realpath($dirs['uploads_shlokas']);
        if ($allowedBase !== false) {
            $candidate = realpath($allowedBase . DIRECTORY_SEPARATOR . $relative);
        }
    } elseif (str_starts_with($normalized, 'assets/audio/shlokas/')) {
        $relative = substr($normalized, strlen('assets/audio/shlokas/'));
        $allowedBase = realpath($dirs['frontend_audio_shlokas']);
        if ($allowedBase !== false) {
            $candidate = realpath($allowedBase . DIRECTORY_SEPARATOR . $relative);
        }
    }

    if ($candidate === false || $candidate === null || $allowedBase === false) {
        return null;
    }

    $prefix = rtrim($allowedBase, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
    if (!str_starts_with($candidate, $prefix) || !is_file($candidate) || strtolower(pathinfo($candidate, PATHINFO_EXTENSION)) !== 'mp3') {
        return null;
    }

    return $candidate;
}

/**
 * Shared input extraction and validation for Marma create/update operations.
 */
function extractValidatedMarmaInput(array $payload): array
{
    $regionId = validatePositiveInt($payload['region_id'] ?? null);
    $contentSourceId = validatePositiveInt($payload['content_source_id'] ?? null);
    $code = cleanText($payload['code'] ?? '', 80);
    $nameSa = cleanText($payload['name_sa'] ?? '', 180);
    $nameTranslit = cleanText($payload['name_translit'] ?? '', 180);
    $nameEn = cleanText($payload['name_en'] ?? '', 180);
    $slugInput = cleanText($payload['slug'] ?? '', 120);
    $slug = $slugInput !== '' ? slugifyText($slugInput) : slugifyText($nameTranslit !== '' ? $nameTranslit : $code);
    $classificationType = cleanText($payload['classification_type'] ?? '', 120);
    $prognosisType = cleanText($payload['prognosis_type'] ?? '', 120);
    $pramana = cleanText($payload['pramana'] ?? '', 120);
    $anatomicalLocation = cleanText($payload['anatomical_location'] ?? '', 5000);
    $clinicalSignificance = cleanText($payload['clinical_significance'] ?? '', 5000);
    $injuryEffects = cleanText($payload['injury_effects'] ?? '', 5000);
    $isPublished = isset($payload['is_published']) ? ((int) (bool) $payload['is_published']) : 1;

    if ($regionId === null) {
        jsonError('A valid body region is required.', 400);
    }
    if ($code === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $code)) {
        jsonError('Marma code is required and may only contain letters, numbers, hyphens, and underscores.', 400);
    }
    if ($slug === '') {
        jsonError('A valid slug or transliterated name is required.', 400);
    }
    if ($nameSa === '' || $nameTranslit === '') {
        jsonError('Both Sanskrit name and transliteration are required.', 400);
    }
    if ($anatomicalLocation === '') {
        jsonError('Anatomical location description is required.', 400);
    }

    return [
        'region_id' => $regionId,
        'content_source_id' => $contentSourceId,
        'code' => $code,
        'slug' => $slug,
        'name_sa' => $nameSa,
        'name_translit' => $nameTranslit,
        'name_en' => $nameEn !== '' ? $nameEn : null,
        'classification_type' => $classificationType !== '' ? $classificationType : null,
        'prognosis_type' => $prognosisType !== '' ? $prognosisType : null,
        'pramana' => $pramana !== '' ? $pramana : null,
        'anatomical_location' => $anatomicalLocation,
        'clinical_significance' => $clinicalSignificance !== '' ? $clinicalSignificance : null,
        'injury_effects' => $injuryEffects !== '' ? $injuryEffects : null,
        'is_published' => $isPublished,
    ];
}

/**
 * Validates SVG hotspot geometry JSON strictly to prevent invalid or unsafe SVG attributes.
 * Accepts circle ({cx, cy, r} or {x, y}), ellipse, polygon, path.
 */
function recordAuditLog(?PDO $pdo, ?int $userId, string $action, string $resource, array $metadata = []): void
{
    if (!($pdo instanceof PDO)) {
        return;
    }

    try {
        $ip = cleanText($_SERVER['REMOTE_ADDR'] ?? '', 45);
        $ua = cleanText($_SERVER['HTTP_USER_AGENT'] ?? '', 255);
        $metaJson = $metadata !== []
            ? json_encode($metadata, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT)
            : null;

        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, resource, ip_address, user_agent, metadata_json)
             VALUES (:uid, :action, :resource, :ip, :ua, :meta)'
        );
        $stmt->execute([
            ':uid' => $userId,
            ':action' => cleanText($action, 80),
            ':resource' => cleanText($resource, 150),
            ':ip' => $ip !== '' ? $ip : null,
            ':ua' => $ua !== '' ? $ua : null,
            ':meta' => $metaJson,
        ]);
    } catch (Throwable $e) {
        error_log('Audit log write skipped: ' . $e->getMessage());
    }
}

/**
 * Returns the total number of non-MCQ study topics inside each module.
 */
function getModuleStudyTotals(PDO $pdo): array
{
    $totals = [
        'topic-1' => 5,
        'topic-2' => 7,
        'topic-3' => 5,
    ];
    try {
        $t1 = (int) $pdo->query("SELECT COUNT(*) FROM module_shlokas WHERE module_id = 'topic-1' AND is_published = 1")->fetchColumn();
        if ($t1 > 0) $totals['topic-1'] = $t1;

        $t2 = (int) $pdo->query("SELECT COUNT(*) FROM asthi_acharyas WHERE module_id = 'topic-2'")->fetchColumn();
        if ($t2 > 0) $totals['topic-2'] = $t2;

        $t3 = (int) $pdo->query("SELECT COUNT(*) FROM regions")->fetchColumn();
        if ($t3 > 0) $totals['topic-3'] = $t3;
    } catch (Throwable $e) {
        error_log('getModuleStudyTotals fallback: ' . $e->getMessage());
    }
    return $totals;
}
