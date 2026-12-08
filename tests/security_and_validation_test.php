<?php
declare(strict_types=1);

/**
 * Unit and structural security tests for backend validation, coordinate
 * sanitization, path traversal protection, RBAC/CSRF wiring, and seed integrity.
 *
 * Run via CLI: php tests/security_and_validation_test.php
 */

require_once __DIR__ . '/../backend/includes/functions.php';

$failures = 0;

function assertTrue(bool $condition, string $label): void
{
    global $failures;
    if ($condition) {
        echo "[PASS] {$label}\n";
    } else {
        $failures++;
        echo "[FAIL] {$label}\n";
    }
}

// 1. Hotspot coordinate validation
$validCircle = validateHotspotCoordinates('circle', ['cx' => 120, 'cy' => 240, 'r' => 10]);
assertTrue($validCircle !== null, 'Valid circle coordinates accepted');

$invalidRadius = validateHotspotCoordinates('circle', ['cx' => 120, 'cy' => 240, 'r' => -5]);
assertTrue($invalidRadius === null, 'Negative circle radius rejected');

$unsafePath = validateHotspotCoordinates('path', ['d' => 'M10 10" onclick="alert(1)']);
assertTrue($unsafePath === null, 'Unsafe SVG path injection rejected');

$validPath = validateHotspotCoordinates('path', ['d' => 'M 10 10 L 40 40 Z']);
assertTrue($validPath !== null, 'Valid SVG path accepted');

// 2. Path traversal guard for audio streaming
assertTrue(resolveSafeAudioFile('../../backend/config/database.php') === null, 'Path traversal blocked');
assertTrue(resolveSafeAudioFile('uploads/shlokas/nonexistent.mp3') === null, 'Missing MP3 rejected');

// 3. Slugify and Devanagari preservation
$sa = cleanText("  हृदय मर्म\x07  ", 100);
assertTrue($sa === 'हृदय मर्म', 'Devanagari preserved while ASCII control chars stripped');
assertTrue(slugifyText('Hridaya Marma 01') === 'hridaya-marma-01', 'Slugify normalizes ASCII safely');

// 4. Verify backend endpoints enforce auth, roles, and CSRF
$root = dirname(__DIR__);
$authRequiredFiles = [
    $root . '/backend/api/get-modules.php',
    $root . '/backend/api/get-quiz.php',
    $root . '/backend/api/submit-quiz.php',
    $root . '/backend/api/get-progress.php',
    $root . '/backend/api/practice-notes.php',
    $root . '/backend/api/get-marma.php',
    $root . '/backend/api/get-regions.php',
    $root . '/backend/api/get-shloka.php',
];
foreach ($authRequiredFiles as $file) {
    $src = file_get_contents($file) ?: '';
    assertTrue(str_contains($src, 'requireAuth()'), basename($file) . ' enforces requireAuth()');
}

$csrfPostFiles = [
    $root . '/backend/auth/login.php',
    $root . '/backend/auth/logout.php',
    $root . '/backend/auth/register.php',
    $root . '/backend/api/submit-quiz.php',
    $root . '/backend/api/practice-notes.php',
    $root . '/backend/api/upload-audio.php',
    $root . '/backend/admin/add-marma.php',
    $root . '/backend/admin/edit-marma.php',
    $root . '/backend/admin/delete-marma.php',
    $root . '/backend/admin/manage-users.php',
    $root . '/backend/admin/manage-quiz.php',
];
foreach ($csrfPostFiles as $file) {
    $src = file_get_contents($file) ?: '';
    assertTrue(str_contains($src, 'requireValidCsrfToken()'), basename($file) . ' enforces requireValidCsrfToken()');
}

$roleFiles = [
    $root . '/backend/admin/cohort-progress.php' => 'requireRole',
    $root . '/backend/admin/audit-logs.php' => 'requireRole',
    $root . '/backend/admin/manage-quiz.php' => 'requireRole',
    $root . '/backend/admin/add-marma.php' => 'requireRole',
    $root . '/backend/admin/edit-marma.php' => 'requireRole',
    $root . '/backend/admin/delete-marma.php' => 'requireRole',
    $root . '/backend/admin/manage-users.php' => 'requireRole',
    $root . '/backend/admin/topic-assignments.php' => 'requireRole',
];
foreach ($roleFiles as $file => $needle) {
    $src = file_get_contents($file) ?: '';
    assertTrue(str_contains($src, $needle), basename($file) . ' enforces ' . $needle . '()');
}

$topicAssignSrc = file_get_contents($root . '/backend/admin/topic-assignments.php') ?: '';
assertTrue(str_contains($topicAssignSrc, 'requireValidCsrfToken()'), 'topic-assignments.php enforces requireValidCsrfToken()');

$getModulesSrc = file_get_contents($root . '/backend/api/get-modules.php') ?: '';
assertTrue(str_contains($getModulesSrc, 'teacher_topic_assignments'), 'get-modules.php filters by teacher_topic_assignments');

$getQuizSrc = file_get_contents($root . '/backend/api/get-quiz.php') ?: '';
assertTrue(str_contains($getQuizSrc, 'userCanAccessModule'), 'get-quiz.php enforces userCanAccessModule()');

// 5. Verify seed.sql contains client-approved curriculum & bcrypt hashes (no hardcoded frontend quiz answers)
$seedSql = file_get_contents($root . '/database/seed.sql') ?: '';
assertTrue(str_contains($seedSql, "'topic-1'") && str_contains($seedSql, "'topic-2'") && str_contains($seedSql, "'topic-3'"), 'seed.sql contains all 3 modules');
assertTrue(substr_count($seedSql, 'INSERT INTO marmas ') === 50, 'seed.sql contains all 50 canonical Marma definitions');
assertTrue(substr_count($seedSql, 'INSERT INTO hotspots ') === 131, 'seed.sql contains all 131 diagram hotspots');
assertTrue(substr_count($seedSql, 'INSERT INTO quiz_questions ') === 40, 'seed.sql contains all 40 MCQs across 4 quizzes');
assertTrue(str_contains($seedSql, '$2y$10$'), 'seed.sql stores bcrypt password hashes');

// 6. Verify frontend uses backend APIs instead of hardcoded quiz answers / localStorage auth
$indexHtml = file_get_contents($root . '/frontend/index.html') ?: '';
$marmaHtml = file_get_contents($root . '/frontend/marma_explorer.html') ?: '';
assertTrue(str_contains($indexHtml, 'var TOPICS_DATA = [];') && !str_contains($indexHtml, '"connectedMeaning"'), 'frontend/index.html loads TOPICS_DATA from backend API');
assertTrue(!str_contains($indexHtml, "localStorage.setItem('ayur_user'"), 'frontend/index.html does not use localStorage fake auth');
assertTrue(str_contains($indexHtml, 'api/get-modules.php') && str_contains($indexHtml, 'api/submit-quiz.php'), 'frontend/index.html wired to backend module and quiz APIs');
assertTrue(str_contains($marmaHtml, 'api/get-marma.php') && str_contains($marmaHtml, 'api/submit-quiz.php'), 'frontend/marma_explorer.html wired to backend Marma and quiz APIs');

echo "\nCompleted with {$failures} failure(s).\n";
exit($failures > 0 ? 1 : 0);
