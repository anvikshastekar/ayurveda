<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$user = requireAuth();

$isEditor = in_array($user['role'], ['teacher', 'admin'], true);
$includeUnpublished = $isEditor && (($_GET['include_unpublished'] ?? '') === '1');

$marmaId = validatePositiveInt($_GET['id'] ?? null);
$slug = cleanText($_GET['slug'] ?? '', 120);
$code = cleanText($_GET['code'] ?? '', 80);
$hotspotUid = cleanText($_GET['hotspot_uid'] ?? '', 100);

try {
    $pdo = getDatabaseConnection();
    if (!userCanAccessModule($pdo, $user, 'topic-3')) {
        jsonError('Forbidden: Module 3 is not currently assigned or allocated to your account.', 403);
    }

    // Single Marma detail lookup
    if ($marmaId !== null || $slug !== '' || $code !== '' || $hotspotUid !== '') {
        $whereParts = [];
        $params = [];

        if ($marmaId !== null) {
            $whereParts[] = 'm.id = :id';
            $params[':id'] = $marmaId;
        } elseif ($slug !== '') {
            $whereParts[] = 'm.slug = :slug';
            $params[':slug'] = $slug;
        } elseif ($code !== '') {
            $whereParts[] = 'm.code = :code';
            $params[':code'] = $code;
        } elseif ($hotspotUid !== '') {
            $whereParts[] = 'm.id = (SELECT h.marma_id FROM hotspots h WHERE h.hotspot_uid = :hotspot_uid LIMIT 1)';
            $params[':hotspot_uid'] = $hotspotUid;
        }

        if (!$includeUnpublished) {
            $whereParts[] = 'm.is_published = 1';
        }

        $sql = 'SELECT m.*, r.name_en AS region_name_en, r.name_sa AS region_name_sa, r.slug AS region_slug,
                       cs.title AS source_title, cs.author_or_tradition AS source_author, cs.reference_code AS source_reference
                FROM marmas m
                INNER JOIN regions r ON r.id = m.region_id
                LEFT JOIN content_sources cs ON cs.id = m.content_source_id
                WHERE ' . implode(' AND ', $whereParts) . '
                LIMIT 1';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $marma = $stmt->fetch();

        if (!$marma) {
            jsonError('Marma record not found.', 404);
        }

        $hotspotStmt = $pdo->prepare(
            'SELECT id, marma_id, hotspot_uid, view_type, svg_element_id, shape_type,
                    coordinates_json, label_offset_x, label_offset_y, is_active
             FROM hotspots
             WHERE marma_id = :marma_id' . ($isEditor ? '' : ' AND is_active = 1') . '
             ORDER BY view_type ASC, id ASC'
        );
        $hotspotStmt->execute([':marma_id' => (int) $marma['id']]);
        $hotspots = array_map(static function (array $row): array {
            $row['coordinates'] = json_decode((string) $row['coordinates_json'], true) ?: [];
            unset($row['coordinates_json']);
            return $row;
        }, $hotspotStmt->fetchAll());

        $shlokaStmt = $pdo->prepare(
            'SELECT s.id, s.marma_id, s.content_source_id, s.title, s.sanskrit_text, s.transliteration,
                    s.meaning, s.verse_reference, s.audio_file_path, s.audio_original_name,
                    s.verified_teacher_name, s.display_order,
                    cs.title AS source_title, cs.reference_code AS source_reference
             FROM shlokas s
             LEFT JOIN content_sources cs ON cs.id = s.content_source_id
             WHERE s.marma_id = :marma_id
             ORDER BY s.display_order ASC, s.id ASC'
        );
        $shlokaStmt->execute([':marma_id' => (int) $marma['id']]);
        $shlokas = array_map(static function (array $row): array {
            $hasAudio = !empty($row['audio_file_path']);
            $row['has_audio'] = $hasAudio;
            $row['audio_stream_url'] = $hasAudio ? ('api/get-shloka.php?stream=1&id=' . (int) $row['id']) : null;
            unset($row['audio_file_path']);
            return $row;
        }, $shlokaStmt->fetchAll());

        jsonResponse([
            'success' => true,
            'marma' => $marma,
            'hotspots' => $hotspots,
            'shlokas' => $shlokas,
        ]);
    }

    // List / search / filter Marmas
    $search = cleanText($_GET['search'] ?? '', 120);
    $regionId = validatePositiveInt($_GET['region_id'] ?? null);
    $viewType = cleanText($_GET['view_type'] ?? '', 20);
    if ($viewType !== '' && !in_array($viewType, ['front', 'back', 'hand', 'b', 'h', 'l', 'k'], true)) {
        jsonError('Invalid view_type filter.', 400);
    }

    $where = [];
    $params = [];

    if (!$includeUnpublished) {
        $where[] = 'm.is_published = 1';
    }
    if ($regionId !== null) {
        $where[] = 'm.region_id = :region_id';
        $params[':region_id'] = $regionId;
    }
    if ($search !== '') {
        $where[] = '(m.name_sa LIKE :q1 OR m.name_translit LIKE :q2 OR m.name_en LIKE :q3 OR m.code LIKE :q4 OR m.anatomical_location LIKE :q5)';
        $like = '%' . $search . '%';
        $params[':q1'] = $like;
        $params[':q2'] = $like;
        $params[':q3'] = $like;
        $params[':q4'] = $like;
        $params[':q5'] = $like;
    }
    if ($viewType !== '') {
        $where[] = 'EXISTS (SELECT 1 FROM hotspots h2 WHERE h2.marma_id = m.id AND h2.view_type = :view_type' . ($isEditor ? '' : ' AND h2.is_active = 1') . ')';
        $params[':view_type'] = $viewType;
    }

    $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

    $listSql = "SELECT m.id, m.region_id, m.code, m.slug, m.name_sa, m.name_translit, m.name_en,
                       m.instance_count_label, m.color_var,
                       m.classification_type, m.prognosis_type, m.pramana, m.anatomical_location,
                       m.clinical_significance, m.injury_effects, m.is_published, m.content_source_id,
                       r.slug AS region_slug, r.name_en AS region_name_en, r.name_sa AS region_name_sa,
                       (SELECT COUNT(*) FROM shlokas s WHERE s.marma_id = m.id) AS shloka_count,
                       (SELECT COUNT(*) FROM shlokas s WHERE s.marma_id = m.id AND s.audio_file_path IS NOT NULL AND s.audio_file_path <> '') AS audio_count
                FROM marmas m
                INNER JOIN regions r ON r.id = m.region_id
                {$whereSql}
                ORDER BY r.display_order ASC, m.id ASC";

    $stmt = $pdo->prepare($listSql);
    $stmt->execute($params);
    $marmas = $stmt->fetchAll();

    // Fetch matching hotspots for SVG binding
    $marmaIds = array_map(static fn(array $r): int => (int) $r['id'], $marmas);
    $hotspots = [];
    if ($marmaIds !== []) {
        $placeholders = implode(',', array_fill(0, count($marmaIds), '?'));
        $hSql = "SELECT h.id, h.marma_id, h.hotspot_uid, h.view_type, h.svg_element_id, h.shape_type,
                        h.coordinates_json, h.label_offset_x, h.label_offset_y, h.is_active,
                        m.code AS marma_code, m.slug AS marma_slug, m.name_sa, m.name_translit, m.name_en,
                        r.name_en AS region_name_en
                 FROM hotspots h
                 INNER JOIN marmas m ON m.id = h.marma_id
                 INNER JOIN regions r ON r.id = m.region_id
                 WHERE h.marma_id IN ({$placeholders})"
                 . ($isEditor ? '' : ' AND h.is_active = 1')
                 . ($viewType !== '' ? ' AND h.view_type = ?' : '')
                 . ' ORDER BY h.id ASC';

        $hParams = $marmaIds;
        if ($viewType !== '') {
            $hParams[] = $viewType;
        }
        $hStmt = $pdo->prepare($hSql);
        $hStmt->execute($hParams);
        $hotspots = array_map(static function (array $row): array {
            $row['coordinates'] = json_decode((string) $row['coordinates_json'], true) ?: [];
            unset($row['coordinates_json']);
            return $row;
        }, $hStmt->fetchAll());
    }

    jsonResponse([
        'success' => true,
        'count' => count($marmas),
        'marmas' => $marmas,
        'hotspots' => $hotspots,
    ]);
} catch (Throwable $e) {
    error_log('get-marma error: ' . $e->getMessage());
    jsonError('Unable to retrieve Marma data.', 500);
}
