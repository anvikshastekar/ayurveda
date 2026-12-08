<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$user = requireAuth();
$isEditor = in_array($user['role'], ['teacher', 'admin'], true);

$moduleIdFilter = cleanText($_GET['id'] ?? '', 50);

try {
    $pdo = getDatabaseConnection();

    $where = $isEditor ? [] : ['m.is_published = 1'];
    $params = [];
    if ($moduleIdFilter !== '') {
        $where[] = 'm.id = :id';
        $params[':id'] = $moduleIdFilter;
    }

    if ($user['role'] === 'teacher') {
        $where[] = 'EXISTS (SELECT 1 FROM teacher_topic_assignments tta WHERE tta.module_id = m.id AND tta.teacher_id = :teacher_uid AND tta.is_active = 1)';
        $params[':teacher_uid'] = (int) $user['id'];
    } elseif ($user['role'] === 'student') {
        $where[] = 'EXISTS (SELECT 1 FROM teacher_topic_assignments tta INNER JOIN users tu ON tu.id = tta.teacher_id WHERE tta.module_id = m.id AND tta.is_active = 1 AND tta.allocated_to_students = 1 AND tu.is_active = 1)';
    }

    $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';
    $stmt = $pdo->prepare(
        "SELECT m.id, m.code, m.title, m.subtitle, m.category, m.badge, m.icon, m.description,
                m.learning_objectives_json, m.metadata_json, m.display_order, m.is_published,
                (SELECT COUNT(*) FROM quizzes qz INNER JOIN quiz_questions qq ON qq.quiz_id = qz.id WHERE qz.module_id = m.id AND qz.quiz_key = m.id) AS quiz_count
         FROM modules m
         {$whereSql}
         ORDER BY m.display_order ASC"
    );
    $stmt->execute($params);
    $moduleRows = $stmt->fetchAll();

    // Load active teaching assignments per module (for teacher & student metadata)
    $assignMap = [];
    $teacherAllocMap = [];
    $aStmt = $pdo->query(
        'SELECT tta.module_id, tta.teacher_id, tta.allocated_to_students, u.full_name AS teacher_name
         FROM teacher_topic_assignments tta
         INNER JOIN users u ON u.id = tta.teacher_id
         WHERE tta.is_active = 1 AND u.is_active = 1'
    );
    foreach ($aStmt->fetchAll() as $aRow) {
        $mId = $aRow['module_id'];
        if ((int) $aRow['allocated_to_students'] === 1) {
            $assignMap[$mId][] = $aRow['teacher_name'];
        }
        if ((int) $aRow['teacher_id'] === (int) $user['id']) {
            $teacherAllocMap[$mId] = ((int) $aRow['allocated_to_students']) === 1;
        }
    }

    // Load user progress keyed by module_id
    $progStmt = $pdo->prepare(
        'SELECT module_id, best_score, last_score, is_completed, updated_at
         FROM user_progress
         WHERE user_id = :uid'
    );
    $progStmt->execute([':uid' => (int) $user['id']]);
    $progressMap = [];
    foreach ($progStmt->fetchAll() as $pRow) {
        $progressMap[$pRow['module_id']] = [
            'best_score' => (int) $pRow['best_score'],
            'last_score' => (int) $pRow['last_score'],
            'is_completed' => ((int) $pRow['is_completed']) === 1,
            'updated_at' => $pRow['updated_at'],
        ];
    }

    // Load module shlokas
    $shlokaStmt = $pdo->query(
        'SELECT id, module_id, sloka_uid, ref, acharya, topic, lines_json, spoken_lines_json,
                phonetic_lines_json, connected_meaning, recall_cue, words_json, terminology_json,
                exam_points_json, mind_map_json, audio_file_path, display_order
         FROM module_shlokas
         WHERE is_published = 1
         ORDER BY display_order ASC, id ASC'
    );
    $shlokasByModule = [];
    foreach ($shlokaStmt->fetchAll() as $sRow) {
        $modId = $sRow['module_id'];
        $shlokasByModule[$modId][] = [
            'db_id' => (int) $sRow['id'],
            'id' => $sRow['sloka_uid'],
            'ref' => $sRow['ref'],
            'acharya' => $sRow['acharya'],
            'topic' => $sRow['topic'],
            'lines' => json_decode((string) $sRow['lines_json'], true) ?: [],
            'spokenLines' => json_decode((string) ($sRow['spoken_lines_json'] ?? '[]'), true) ?: [],
            'phoneticLines' => json_decode((string) ($sRow['phonetic_lines_json'] ?? '[]'), true) ?: [],
            'connectedMeaning' => $sRow['connected_meaning'],
            'recallCue' => $sRow['recall_cue'] ?? '',
            'words' => json_decode((string) ($sRow['words_json'] ?? '[]'), true) ?: [],
            'terminology' => json_decode((string) ($sRow['terminology_json'] ?? '[]'), true) ?: [],
            'examPoints' => json_decode((string) ($sRow['exam_points_json'] ?? '[]'), true) ?: [],
            'mindMap' => !empty($sRow['mind_map_json']) ? json_decode((string) $sRow['mind_map_json'], true) : null,
        ];
    }

    // Load Asthi Acharyas for topic-2
    $asthiStmt = $pdo->query(
        'SELECT id, module_id, acharya, title, bone_count, ref, tradition,
                shloka_lines_json, spoken_lines_json, phonetic, recall_cue,
                connected_meaning, regional_divisions_json, words_json, sushruta_sections_json
         FROM asthi_acharyas
         ORDER BY display_order ASC'
    );
    $acharyasDetail = [];
    $sushrutaSections = null;
    foreach ($asthiStmt->fetchAll() as $aRow) {
        $achId = $aRow['id'];
        $acharyasDetail[$achId] = [
            'id' => $achId,
            'acharya' => $aRow['acharya'],
            'name' => $aRow['acharya'],
            'title' => $aRow['title'],
            'count' => (int) $aRow['bone_count'],
            'ref' => $aRow['ref'],
            'tradition' => $aRow['tradition'] ?? '',
            'shlokaLines' => json_decode((string) ($aRow['shloka_lines_json'] ?? '[]'), true) ?: [],
            'spokenLines' => json_decode((string) ($aRow['spoken_lines_json'] ?? '[]'), true) ?: [],
            'phonetic' => $aRow['phonetic'] ?? '',
            'recallCue' => $aRow['recall_cue'] ?? '',
            'connectedMeaning' => $aRow['connected_meaning'] ?? '',
            'meaning' => $aRow['connected_meaning'] ?? '',
            'regionalDivisions' => !empty($aRow['regional_divisions_json']) ? json_decode((string) $aRow['regional_divisions_json'], true) : null,
            'words' => json_decode((string) ($aRow['words_json'] ?? '[]'), true) ?: [],
        ];
        if (!empty($aRow['sushruta_sections_json'])) {
            $sushrutaSections = json_decode((string) $aRow['sushruta_sections_json'], true);
        }
    }

    $modules = [];
    foreach ($moduleRows as $row) {
        $mid = $row['id'];
        $meta = !empty($row['metadata_json']) ? (json_decode((string) $row['metadata_json'], true) ?: []) : [];
        $item = [
            'id' => $mid,
            'code' => $row['code'],
            'title' => $row['title'],
            'subtitle' => $row['subtitle'],
            'category' => $row['category'],
            'badge' => $row['badge'],
            'icon' => $row['icon'],
            'description' => $row['description'],
            'learningObjectives' => json_decode((string) ($row['learning_objectives_json'] ?? '[]'), true) ?: [],
            'quizCount' => (int) $row['quiz_count'],
            'taughtBy' => array_values(array_unique($assignMap[$mid] ?? [])),
            'allocatedToStudents' => $teacherAllocMap[$mid] ?? (!empty($assignMap[$mid])),
            'progress' => $progressMap[$mid] ?? [
                'best_score' => 0,
                'last_score' => 0,
                'is_completed' => false,
                'updated_at' => null,
            ],
        ];

        foreach ($meta as $k => $v) {
            $item[$k] = $v;
        }

        if ($mid === 'topic-1') {
            $item['slokas'] = $shlokasByModule['topic-1'] ?? [];
        } elseif ($mid === 'topic-2') {
            $item['acharyasDetail'] = $acharyasDetail;
            if ($sushrutaSections !== null) {
                $item['sushrutaDocSections'] = $sushrutaSections;
            }
        } elseif ($mid === 'topic-3') {
            if (!isset($item['shloka']) && !empty($shlokasByModule['topic-3'][0])) {
                $item['shloka'] = $shlokasByModule['topic-3'][0];
            }
        }

        $modules[] = $item;
    }

    jsonResponse([
        'success' => true,
        'modules' => $modules,
        'progress' => $progressMap,
    ]);
} catch (Throwable $e) {
    error_log('get-modules error: ' . $e->getMessage());
    jsonError('Unable to load educational modules.', 500);
}
