<?php
declare(strict_types=1);

/**
 * Reusable End-to-End HTTP, Asset, Auth, and RBAC Regression Suite.
 * Usage: php tests/e2e_regression_test.php [base_url]
 * Defaults to http://127.0.0.1:8080 if a server is running, otherwise starts an ephemeral server on 18089.
 */

$root = dirname(__DIR__);
$base = $argv[1] ?? 'http://127.0.0.1:8080';
$ephemeralProc = null;

function httpReq(string $url, string $method = 'GET', ?array $body = null, string $cookieFile = '', string $csrf = ''): array
{
    $ch = curl_init($url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_PROXY, '');
    curl_setopt($ch, CURLOPT_NOPROXY, '127.0.0.1,localhost');
    curl_setopt($ch, CURLOPT_TIMEOUT, 5);
    if ($cookieFile !== '') {
        curl_setopt($ch, CURLOPT_COOKIEJAR, $cookieFile);
        curl_setopt($ch, CURLOPT_COOKIEFILE, $cookieFile);
    }
    $headers = ['Accept: application/json'];
    if ($method === 'POST') {
        curl_setopt($ch, CURLOPT_POST, true);
        if ($csrf !== '') {
            $headers[] = 'X-CSRF-Token: ' . $csrf;
        }
        $headers[] = 'Content-Type: application/json';
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($body ?? []));
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    $resp = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ['code' => $code, 'body' => $resp, 'json' => json_decode((string) $resp, true)];
}

// Check if target server is already reachable; if not, start a temporary PHP built-in server on 18089
$probe = httpReq($base . '/frontend/index.html');
if ($probe['code'] === 0) {
    $port = 18089;
    $base = "http://127.0.0.1:{$port}";
    $phpBin = PHP_BINARY;
    $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
    $ephemeralProc = proc_open("\"{$phpBin}\" -S 127.0.0.1:{$port} -t \"{$root}\"", $descriptors, $pipes);
    usleep(800000);
}

$cookie = sys_get_temp_dir() . '/ayur_e2e_cookie_' . getmypid() . '.txt';
@unlink($cookie);

$checks = [];
$pass = function (string $label, bool $ok) use (&$checks): void {
    $checks[] = ($ok ? '[PASS] ' : '[FAIL] ') . $label;
    if (!$ok) {
        fwrite(STDERR, "FAILED: {$label}\n");
    }
};

// 1. Static HTML, CSS, JS, and SVG assets return HTTP 200
foreach ([
    '/frontend/index.html',
    '/frontend/marma_explorer.html',
    '/frontend/assets/css/design-system.css',
    '/frontend/assets/css/layout.css',
    '/frontend/assets/css/modules.css',
    '/frontend/assets/css/mindmap.css',
    '/frontend/assets/css/responsive.css',
    '/frontend/assets/js/api.js',
    '/frontend/assets/js/ui.js',
    '/frontend/assets/js/auth.js',
    '/frontend/assets/js/student-dashboard.js',
    '/frontend/assets/js/learning-navigation.js',
    '/frontend/assets/js/modules/garbha.js',
    '/frontend/assets/js/modules/asthi.js',
    '/frontend/assets/js/modules/marma.js',
    '/frontend/assets/js/modules/generic.js',
    '/frontend/assets/js/router.js',
    '/frontend/assets/svg/favicon.svg',
    '/frontend/assets/svg/topic-neutral.svg',
] as $asset) {
    $r = httpReq($base . $asset);
    $pass("Asset HTTP 200: {$asset}", $r['code'] === 200);
}

// 2. Unauthenticated blocked on protected APIs
$unauth = httpReq($base . '/backend/api/get-modules.php');
$pass('Unauthenticated get-modules.php returns 401', $unauth['code'] === 401);

// 3. GET login.php returns csrf_token & demo_mode=false
$g = httpReq($base . '/backend/auth/login.php', 'GET', null, $cookie);
$csrf = $g['json']['csrf_token'] ?? '';
$pass('GET login.php returns 200, CSRF token, demo_mode=false', $g['code'] === 200 && $csrf !== '' && ($g['json']['demo_mode'] ?? true) === false);

// 4. Student login + RBAC + Progress + Notes checks
$stuLogin = httpReq($base . '/backend/auth/login.php', 'POST', ['email' => 'demo@client.com', 'password' => 'ayurveda123'], $cookie, $csrf);
$pass('Student login succeeds (200)', $stuLogin['code'] === 200 && ($stuLogin['json']['user']['role'] ?? '') === 'student');
$stuCsrf = $stuLogin['json']['csrf_token'] ?? '';
$stuMods = httpReq($base . '/backend/api/get-modules.php', 'GET', null, $cookie);
$pass('Student get-modules.php returns 200', $stuMods['code'] === 200);
$stuProg = httpReq($base . '/backend/api/get-progress.php', 'GET', null, $cookie);
$pass('Student get-progress.php returns 200', $stuProg['code'] === 200);
$stuNotes = httpReq($base . '/backend/api/practice-notes.php', 'GET', null, $cookie);
$pass('Student practice-notes.php returns 200', $stuNotes['code'] === 200);
$stuAdmin = httpReq($base . '/backend/admin/manage-users.php', 'GET', null, $cookie);
$pass('Student blocked from manage-users.php (403)', $stuAdmin['code'] === 403);
$stuCohort = httpReq($base . '/backend/admin/cohort-progress.php', 'GET', null, $cookie);
$pass('Student blocked from cohort-progress.php (403)', $stuCohort['code'] === 403);
$stuLogout = httpReq($base . '/backend/auth/logout.php', 'POST', [], $cookie, $stuCsrf);
$pass('Student logout succeeds (200)', $stuLogout['code'] === 200);

// 5. Teacher login + RBAC checks
$g2 = httpReq($base . '/backend/auth/login.php', 'GET', null, $cookie);
$tLogin = httpReq($base . '/backend/auth/login.php', 'POST', ['email' => 'teacher@ayurlearn.edu', 'password' => 'teacher123'], $cookie, $g2['json']['csrf_token'] ?? '');
$pass('Teacher login succeeds (200)', $tLogin['code'] === 200 && ($tLogin['json']['user']['role'] ?? '') === 'teacher');
$tCsrf = $tLogin['json']['csrf_token'] ?? '';
$tCohort = httpReq($base . '/backend/admin/cohort-progress.php', 'GET', null, $cookie);
$pass('Teacher cohort-progress.php returns 200', $tCohort['code'] === 200);
$tAdmin = httpReq($base . '/backend/admin/manage-users.php', 'GET', null, $cookie);
$pass('Teacher blocked from manage-users.php (403)', $tAdmin['code'] === 403);
httpReq($base . '/backend/auth/logout.php', 'POST', [], $cookie, $tCsrf);

// 6. Admin login + RBAC checks
$g3 = httpReq($base . '/backend/auth/login.php', 'GET', null, $cookie);
$aLogin = httpReq($base . '/backend/auth/login.php', 'POST', ['email' => 'admin@ayurlearn.edu', 'password' => 'admin123'], $cookie, $g3['json']['csrf_token'] ?? '');
$pass('Admin login succeeds (200)', $aLogin['code'] === 200 && ($aLogin['json']['user']['role'] ?? '') === 'admin');
$aCsrf = $aLogin['json']['csrf_token'] ?? '';
$aUsers = httpReq($base . '/backend/admin/manage-users.php', 'GET', null, $cookie);
$pass('Admin manage-users.php returns 200', $aUsers['code'] === 200);
$aAssign = httpReq($base . '/backend/admin/topic-assignments.php', 'GET', null, $cookie);
$pass('Admin topic-assignments.php returns 200', $aAssign['code'] === 200);
httpReq($base . '/backend/auth/logout.php', 'POST', [], $cookie, $aCsrf);

@unlink($cookie);
if (is_resource($ephemeralProc)) {
    proc_terminate($ephemeralProc);
    proc_close($ephemeralProc);
}

echo implode("\n", $checks) . "\n";
$fails = count(array_filter($checks, static fn(string $c): bool => str_starts_with($c, '[FAIL]')));
echo "E2E Result: " . count($checks) . " checks, {$fails} failure(s).\n";
exit($fails > 0 ? 1 : 0);
