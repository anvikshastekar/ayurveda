<?php
declare(strict_types=1);

/**
 * Database configuration and PDO connection provider.
 *
 * Credentials must be supplied via environment variables or an untracked
 * local configuration file at backend/config/.env.php returning an array:
 * ['host' => '127.0.0.1', 'port' => '3306', 'dbname' => 'ayurveda_marma_db', 'user' => '...', 'pass' => '...']
 */
function loadDatabaseConfig(): array
{
    $envFile = __DIR__ . '/.env.php';
    $fileConfig = [];

    if (is_file($envFile) && is_readable($envFile)) {
        $loaded = require $envFile;
        if (is_array($loaded)) {
            $fileConfig = $loaded;
        }
    }

    return [
        'host' => (string) (getenv('MARMA_DB_HOST') ?: ($fileConfig['host'] ?? '127.0.0.1')),
        'port' => (string) (getenv('MARMA_DB_PORT') ?: ($fileConfig['port'] ?? '3306')),
        'dbname' => (string) (getenv('MARMA_DB_NAME') ?: ($fileConfig['dbname'] ?? 'ayurveda_marma_db')),
        'user' => (string) (getenv('MARMA_DB_USER') ?: ($fileConfig['user'] ?? '')),
        'pass' => (string) (getenv('MARMA_DB_PASS') ?: ($fileConfig['pass'] ?? '')),
        'charset' => 'utf8mb4',
    ];
}

function isDemoMode(): bool
{
    $envVal = getenv('MARMA_DEMO_MODE');
    if ($envVal !== false && $envVal !== '') {
        return in_array(strtolower((string) $envVal), ['1', 'true', 'yes', 'on'], true);
    }
    $envFile = __DIR__ . '/.env.php';
    if (is_file($envFile) && is_readable($envFile)) {
        $loaded = require $envFile;
        if (is_array($loaded) && !empty($loaded['demo_mode'])) {
            return true;
        }
    }
    return false;
}

/**
 * Returns a shared PDO instance configured for utf8mb4 and prepared statements.
 */
function getDatabaseConnection(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $cfg = loadDatabaseConfig();
    if ($cfg['user'] === '') {
        error_log('Database user is not configured. Set MARMA_DB_USER or backend/config/.env.php.');
        throw new RuntimeException('Database configuration error.');
    }

    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );

    try {
        $pdo = new PDO($dsn, $cfg['user'], $cfg['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci");
    } catch (PDOException $e) {
        error_log('Database connection failed: ' . $e->getMessage());
        throw new RuntimeException('Unable to connect to database.');
    }

    return $pdo;
}
