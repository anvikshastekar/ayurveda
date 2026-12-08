<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$user = requireAuth();

$includeSources = ($_GET['include_sources'] ?? '') === '1';
$includeUnpublished = ($_GET['include_unpublished'] ?? '') === '1' && in_array($user['role'], ['teacher', 'admin'], true);

try {
    $pdo = getDatabaseConnection();
    if (!userCanAccessModule($pdo, $user, 'topic-3')) {
        jsonError('Forbidden: Module 3 is not currently assigned or allocated to your account.', 403);
    }

    $joinCondition = $includeUnpublished ? 'm.region_id = r.id' : 'm.region_id = r.id AND m.is_published = 1';
    $sql = "SELECT r.id, r.slug, r.name_en, r.name_sa, r.description, r.meta_json, r.display_order,
                   COUNT(m.id) AS marma_count
            FROM regions r
            LEFT JOIN marmas m ON {$joinCondition}
            GROUP BY r.id, r.slug, r.name_en, r.name_sa, r.description, r.meta_json, r.display_order
            ORDER BY r.display_order ASC, r.name_en ASC";

    $regions = array_map(static function (array $row): array {
        $row['meta'] = !empty($row['meta_json']) ? (json_decode((string) $row['meta_json'], true) ?: null) : null;
        unset($row['meta_json']);
        return $row;
    }, $pdo->query($sql)->fetchAll());

    $response = [
        'success' => true,
        'regions' => $regions,
    ];

    if ($includeSources) {
        $sourcesSql = 'SELECT id, title, author_or_tradition, reference_code, notes, created_at
                       FROM content_sources
                       ORDER BY title ASC';
        $response['sources'] = $pdo->query($sourcesSql)->fetchAll();
    }

    jsonResponse($response);
} catch (Throwable $e) {
    error_log('get-regions error: ' . $e->getMessage());
    jsonError('Unable to load body regions.', 500);
}
