<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['POST']);
$user = requireRole(['teacher', 'admin']);
requireValidCsrfToken();

$payload = getRequestPayload();
$resource = cleanText($payload['resource'] ?? 'marma', 30);
$id = validatePositiveInt($payload['id'] ?? null);

if ($id === null) {
    jsonError('Valid record id is required.', 400);
}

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
                'UPDATE regions
                 SET slug = :slug, name_en = :name_en, name_sa = :name_sa,
                     description = :description, display_order = :display_order
                 WHERE id = :id'
            );
            $stmt->execute([
                ':slug' => $slug,
                ':name_en' => $nameEn,
                ':name_sa' => $nameSa !== '' ? $nameSa : null,
                ':description' => $description !== '' ? $description : null,
                ':display_order' => $displayOrder,
                ':id' => $id,
            ]);
            $pdo->commit();
            jsonResponse(['success' => true, 'message' => 'Body region updated.']);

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
            if (!in_array($viewType, ['front', 'back', 'hand', 'b', 'h', 'l', 'k'], true) || $coordsJson === null) {
                $pdo->rollBack();
                jsonError('Invalid view_type or hotspot coordinates.', 400);
            }

            $stmt = $pdo->prepare(
                'UPDATE hotspots
                 SET marma_id = :marma_id, hotspot_uid = :uid, view_type = :view_type,
                     svg_element_id = :svg_id, shape_type = :shape, coordinates_json = :coords,
                     label_offset_x = :ox, label_offset_y = :oy, is_active = :active
                 WHERE id = :id'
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
                ':id' => $id,
            ]);
            $pdo->commit();
            jsonResponse(['success' => true, 'message' => 'Hotspot updated.']);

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
                'UPDATE shlokas
                 SET marma_id = :marma_id, content_source_id = :source_id, title = :title,
                     sanskrit_text = :sanskrit, transliteration = :translit, meaning = :meaning,
                     verse_reference = :verse_ref, verified_teacher_name = :teacher, display_order = :display_order
                 WHERE id = :id'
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
                ':id' => $id,
            ]);
            $pdo->commit();
            jsonResponse(['success' => true, 'message' => 'Shloka updated.']);

        case 'marma':
            $data = extractValidatedMarmaInput($payload);
            $stmt = $pdo->prepare(
                'UPDATE marmas
                 SET region_id = :region_id,
                     content_source_id = :content_source_id,
                     code = :code,
                     slug = :slug,
                     name_sa = :name_sa,
                     name_translit = :name_translit,
                     name_en = :name_en,
                     classification_type = :classification_type,
                     prognosis_type = :prognosis_type,
                     pramana = :pramana,
                     anatomical_location = :anatomical_location,
                     clinical_significance = :clinical_significance,
                     injury_effects = :injury_effects,
                     is_published = :is_published,
                     updated_by = :updated_by
                 WHERE id = :id'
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
                ':updated_by' => (int) $user['id'],
                ':id' => $id,
            ]);
            $pdo->commit();
            jsonResponse(['success' => true, 'message' => 'Marma updated successfully.']);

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
    error_log('edit-marma error: ' . $e->getMessage());
    jsonError('Unable to update record.', 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('edit-marma unexpected error: ' . $e->getMessage());
    jsonError('Unable to update record.', 500);
}
