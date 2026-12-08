<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
requireRole(['admin']);

$limit = max(1, min(100, (int) ($_GET['limit'] ?? 30)));
$actionFilter = cleanText($_GET['action'] ?? '', 80);

try {
    $pdo = getDatabaseConnection();

    $whereSql = '';
    $params = [];
    if ($actionFilter !== '') {
        $whereSql = 'WHERE a.action = :action';
        $params[':action'] = $actionFilter;
    }

    $sql = "SELECT a.id, a.user_id, a.action, a.resource, a.ip_address, a.metadata_json, a.created_at,
                   u.full_name, u.email, u.role
            FROM audit_logs a
            LEFT JOIN users u ON u.id = a.user_id
            {$whereSql}
            ORDER BY a.created_at DESC, a.id DESC
            LIMIT {$limit}";

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $logs = array_map(static function (array $row): array {
        $row['metadata'] = !empty($row['metadata_json']) ? json_decode((string) $row['metadata_json'], true) : null;
        unset($row['metadata_json']);
        return $row;
    }, $stmt->fetchAll());

    jsonResponse([
        'success' => true,
        'logs' => $logs,
    ]);
} catch (Throwable $e) {
    error_log('audit-logs error: ' . $e->getMessage());
    jsonError('Unable to retrieve security audit logs.', 500);
}
