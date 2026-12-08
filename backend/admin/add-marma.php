<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['POST']);
$user = requireRole(['teacher', 'admin']);
requireValidCsrfToken();

$payload = getRequestPayload();
$resource = cleanText($payload['resource'] ?? 'marma', 30);

try {
    $pdo = getDatabaseConnection();
    $pdo->beginTransaction();

    switch ($resource) {
        case 'region':
            $nameEn = cleanText($payload['name_en'] ?? '', 150);
            $nameSa = cleanText($payload['name_sa'] ?? '', 150);
            $slugInput = cleanText($payload['slug'] ?? '', 100);
            $slug = $slugInput !== '' ? slugifyText($slugInput) : slugifyText($nameEn);
            $description = cleanText($payload['description'] ?? '', 3000);
            $displayOrder = max(0, (int) ($payload['display_order'] ?? 0));

            if ($nameEn === '' || $slug === '') {
                $pdo->rollBack();
                jsonError('Region English name and valid slug are required.', 400);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO regions (slug, name_en, name_sa, description, display_order)
                 VALUES (:slug, :name_en, :name_sa, :description, :display_order)'
            );
            $stmt->execute([
                ':slug' => $slug,
                ':name_en' => $nameEn,
                ':name_sa' => $nameSa !== '' ? $nameSa : null,
                ':description' => $description !== '' ? $description : null,
                ':display_order' => $displayOrder,
            ]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            jsonResponse(['success' => true, 'id' => $id, 'message' => 'Body region added.'], 201);

        case 'source':
            $title = cleanText($payload['title'] ?? '', 255);
            $author = cleanText($payload['author_or_tradition'] ?? '', 180);
            $refCode = cleanText($payload['reference_code'] ?? '', 100);
            $notes = cleanText($payload['notes'] ?? '', 3000);

            if ($title === '') {
                $pdo->rollBack();
                jsonError('Source title is required.', 400);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO content_sources (title, author_or_tradition, reference_code, verified_by_user_id, notes)
                 VALUES (:title, :author, :ref, :uid, :notes)'
            );
            $stmt->execute([
                ':title' => $title,
                ':author' => $author !== '' ? $author : null,
                ':ref' => $refCode !== '' ? $refCode : null,
                ':uid' => (int) $user['id'],
                ':notes' => $notes !== '' ? $notes : null,
            ]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            jsonResponse(['success' => true, 'id' => $id, 'message' => 'Content source added.'], 201);

        case 'hotspot':
            $marmaId = validatePositiveInt($payload['marma_id'] ?? null);
            $hotspotUid = cleanText($payload['hotspot_uid'] ?? '', 100);
            $viewType = cleanText($payload['view_type'] ?? '', 20);
            $svgElementId = cleanText($payload['svg_element_id'] ?? '', 120);
            $shapeType = cleanText($payload['shape_type'] ?? 'circle', 20);
            $coordsJson = validateHotspotCoordinates($shapeType, $payload['coordinates'] ?? $payload['coordinates_json'] ?? null);
            $labelOffsetX = (int) ($payload['label_offset_x'] ?? 0);
            $labelOffsetY = (int) ($payload['label_offset_y'] ?? 0);
            $isActive = isset($payload['is_active']) ? (int) (bool) $payload['is_active'] : 1;

            if ($marmaId === null || $hotspotUid === '' || !preg_match('/^[A-Za-z0-9_-]+$/', $hotspotUid)) {
                $pdo->rollBack();
                jsonError('Valid marma_id and alphanumeric hotspot_uid are required.', 400);
            }
            if (!in_array($viewType, ['front', 'back', 'hand', 'b', 'h', 'l', 'k'], true)) {
                $pdo->rollBack();
                jsonError('view_type must be front, back, hand, b, h, l, or k.', 400);
            }
            if ($coordsJson === null) {
                $pdo->rollBack();
                jsonError('Invalid hotspot coordinates for shape type.', 400);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO hotspots (marma_id, hotspot_uid, view_type, svg_element_id, shape_type, coordinates_json, label_offset_x, label_offset_y, is_active)
                 VALUES (:marma_id, :uid, :view_type, :svg_id, :shape, :coords, :ox, :oy, :active)'
            );
            $stmt->execute([
                ':marma_id' => $marmaId,
                ':uid' => $hotspotUid,
                ':view_type' => $viewType,
                ':svg_id' => $svgElementId !== '' ? $svgElementId : null,
                ':shape' => $shapeType,
                ':coords' => $coordsJson,
                ':ox' => $labelOffsetX,
                ':oy' => $labelOffsetY,
                ':active' => $isActive,
            ]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            jsonResponse(['success' => true, 'id' => $id, 'message' => 'Hotspot mapping added.'], 201);

        case 'shloka':
            $marmaId = validatePositiveInt($payload['marma_id'] ?? null);
            $sourceId = validatePositiveInt($payload['content_source_id'] ?? null);
            $title = cleanText($payload['title'] ?? '', 180);
            $sanskrit = cleanText($payload['sanskrit_text'] ?? '', 8000);
            $translit = cleanText($payload['transliteration'] ?? '', 8000);
            $meaning = cleanText($payload['meaning'] ?? '', 8000);
            $verseRef = cleanText($payload['verse_reference'] ?? '', 150);
            $teacherName = cleanText($payload['verified_teacher_name'] ?? '', 150);
            $displayOrder = max(0, (int) ($payload['display_order'] ?? 0));

            if ($marmaId === null || $sanskrit === '' || $translit === '' || $meaning === '') {
                $pdo->rollBack();
                jsonError('marma_id, sanskrit_text, transliteration, and meaning are required.', 400);
            }

            $stmt = $pdo->prepare(
                'INSERT INTO shlokas (marma_id, content_source_id, title, sanskrit_text, transliteration, meaning, verse_reference, verified_teacher_name, display_order)
                 VALUES (:marma_id, :source_id, :title, :sanskrit, :translit, :meaning, :verse_ref, :teacher, :display_order)'
            );
            $stmt->execute([
                ':marma_id' => $marmaId,
                ':source_id' => $sourceId,
                ':title' => $title !== '' ? $title : null,
                ':sanskrit' => $sanskrit,
                ':translit' => $translit,
                ':meaning' => $meaning,
                ':verse_ref' => $verseRef !== '' ? $verseRef : null,
                ':teacher' => $teacherName !== '' ? $teacherName : null,
                ':display_order' => $displayOrder,
            ]);
            $id = (int) $pdo->lastInsertId();
            $pdo->commit();
            jsonResponse(['success' => true, 'id' => $id, 'message' => 'Shloka content added.'], 201);

        case 'marma':
            $data = extractValidatedMarmaInput($payload);
            $stmt = $pdo->prepare(
                'INSERT INTO marmas (
                    region_id, content_source_id, code, slug, name_sa, name_translit, name_en,
                    classification_type, prognosis_type, pramana, anatomical_location,
                    clinical_significance, injury_effects, is_published, created_by, updated_by
                 ) VALUES (
                    :region_id, :content_source_id, :code, :slug, :name_sa, :name_translit, :name_en,
                    :classification_type, :prognosis_type, :pramana, :anatomical_location,
                    :clinical_significance, :injury_effects, :is_published, :created_by, :updated_by
                 )'
            );
            $stmt->execute([
                ':region_id' => $data['region_id'],
                ':content_source_id' => $data['content_source_id'],
                ':code' => $data['code'],
                ':slug' => $data['slug'],
                ':name_sa' => $data['name_sa'],
                ':name_translit' => $data['name_translit'],
                ':name_en' => $data['name_en'],
                ':classification_type' => $data['classification_type'],
                ':prognosis_type' => $data['prognosis_type'],
                ':pramana' => $data['pramana'],
                ':anatomical_location' => $data['anatomical_location'],
                ':clinical_significance' => $data['clinical_significance'],
                ':injury_effects' => $data['injury_effects'],
                ':is_published' => $data['is_published'],
                ':created_by' => (int) $user['id'],
                ':updated_by' => (int) $user['id'],
            ]);

            $marmaId = (int) $pdo->lastInsertId();
            $pdo->commit();
            jsonResponse(['success' => true, 'id' => $marmaId, 'message' => 'Marma created successfully.'], 201);

        default:
            $pdo->rollBack();
            jsonError('Unsupported resource type.', 400);
    }
} catch (PDOException $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    if ((string) $e->getCode() === '23000') {
        jsonError('Duplicate or invalid reference value.', 409);
    }
    error_log('add-marma error: ' . $e->getMessage());
    jsonError('Unable to save record.', 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('add-marma unexpected error: ' . $e->getMessage());
    jsonError('Unable to save record.', 500);
}
