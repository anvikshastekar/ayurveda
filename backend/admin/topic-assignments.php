<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$currentUser = requireRole(['admin', 'teacher']);

try {
    $pdo = getDatabaseConnection();

    if ($method === 'GET') {
        $isAdmin = $currentUser['role'] === 'admin';

        $teachersStmt = $pdo->query(
            "SELECT id, full_name, email, is_active
             FROM users
             WHERE role = 'teacher'
             ORDER BY full_name ASC, id ASC"
        );
        $teachers = $teachersStmt->fetchAll();

        $modulesStmt = $pdo->query(
            'SELECT id, code, title
             FROM modules
             ORDER BY display_order ASC'
        );
        $modules = $modulesStmt->fetchAll();

        if ($isAdmin) {
            $assignStmt = $pdo->query(
                'SELECT tta.id, tta.teacher_id, u.full_name AS teacher_name, u.email AS teacher_email,
                        tta.module_id, m.code AS module_code, m.title AS module_title,
                        tta.allocated_to_students, tta.is_active, tta.assigned_at, tta.updated_at
                 FROM teacher_topic_assignments tta
                 INNER JOIN users u ON u.id = tta.teacher_id
                 INNER JOIN modules m ON m.id = tta.module_id
                 WHERE tta.is_active = 1
                 ORDER BY m.display_order ASC, u.full_name ASC'
            );
            $assignments = $assignStmt->fetchAll();

            $logStmt = $pdo->query(
                "SELECT a.id, a.action, a.resource, a.metadata_json, a.created_at,
                        actor.full_name AS actor_name
                 FROM audit_logs a
                 LEFT JOIN users actor ON actor.id = a.user_id
                 WHERE a.action IN ('TOPIC_ASSIGN', 'TOPIC_DEALLOCATE', 'TOPIC_ALLOCATE_STUDENTS', 'TOPIC_UNALLOCATE_STUDENTS')
                 ORDER BY a.created_at DESC, a.id DESC
                 LIMIT 50"
            );
            $actionLogs = array_map(static function (array $row): array {
                $meta = !empty($row['metadata_json']) ? (json_decode((string) $row['metadata_json'], true) ?: []) : [];
                return [
                    'id' => (int) $row['id'],
                    'date' => $row['created_at'],
                    'teacher_name' => $meta['teacher_name'] ?? '-',
                    'module_id' => $meta['module_id'] ?? '',
                    'topic_label' => $meta['topic_label'] ?? ($meta['module_id'] ?? '-'),
                    'action' => $row['action'],
                    'action_label' => $meta['action_label'] ?? $row['action'],
                    'actor_name' => $row['actor_name'] ?? 'System',
                ];
            }, $logStmt->fetchAll());
        } else {
            $assignStmt = $pdo->prepare(
                'SELECT tta.id, tta.teacher_id, u.full_name AS teacher_name, u.email AS teacher_email,
                        tta.module_id, m.code AS module_code, m.title AS module_title,
                        tta.allocated_to_students, tta.is_active, tta.assigned_at, tta.updated_at
                 FROM teacher_topic_assignments tta
                 INNER JOIN users u ON u.id = tta.teacher_id
                 INNER JOIN modules m ON m.id = tta.module_id
                 WHERE tta.teacher_id = :tid AND tta.is_active = 1
                 ORDER BY m.display_order ASC'
            );
            $assignStmt->execute([':tid' => (int) $currentUser['id']]);
            $assignments = $assignStmt->fetchAll();
            $actionLogs = [];
        }

        jsonResponse([
            'success' => true,
            'teachers' => $isAdmin ? $teachers : [],
            'modules' => $modules,
            'assignments' => $assignments,
            'action_logs' => $actionLogs,
        ]);
    }

    requireValidCsrfToken();
    $payload = getRequestPayload();
    $action = cleanText($payload['action'] ?? '', 30);
    $moduleId = cleanText($payload['module_id'] ?? '', 50);

    if ($moduleId === '') {
        jsonError('Valid module_id is required.', 400);
    }

    $modStmt = $pdo->prepare('SELECT id, code, title FROM modules WHERE id = :mid LIMIT 1');
    $modStmt->execute([':mid' => $moduleId]);
    $module = $modStmt->fetch();
    if (!$module) {
        jsonError('Topic/Module not found.', 404);
    }
    $topicLabel = $module['code'] . ' (' . $module['title'] . ')';

    $isAdmin = $currentUser['role'] === 'admin';

    switch ($action) {
        case 'assign':
            if (!$isAdmin) {
                jsonError('Forbidden: only administrators can assign topics to teachers.', 403);
            }
            $teacherId = validatePositiveInt($payload['teacher_id'] ?? null);
            if ($teacherId === null) {
                jsonError('Valid teacher_id is required.', 400);
            }
            $tStmt = $pdo->prepare("SELECT id, full_name, role, is_active FROM users WHERE id = :tid AND role = 'teacher' LIMIT 1");
            $tStmt->execute([':tid' => $teacherId]);
            $teacher = $tStmt->fetch();
            if (!$teacher) {
                jsonError('Teacher account not found.', 404);
            }

            $allocStudents = !empty($payload['allocated_to_students']) ? 1 : 0;
            $upStmt = $pdo->prepare(
                'INSERT INTO teacher_topic_assignments (teacher_id, module_id, assigned_by, allocated_to_students, is_active)
                 VALUES (:tid, :mid, :by, :alloc, 1)
                 ON DUPLICATE KEY UPDATE
                   assigned_by = VALUES(assigned_by),
                   allocated_to_students = VALUES(allocated_to_students),
                   is_active = 1'
            );
            $upStmt->execute([
                ':tid' => $teacherId,
                ':mid' => $moduleId,
                ':by' => (int) $currentUser['id'],
                ':alloc' => $allocStudents,
            ]);

            recordAuditLog($pdo, (int) $currentUser['id'], 'TOPIC_ASSIGN', 'modules/' . $moduleId, [
                'teacher_id' => $teacherId,
                'teacher_name' => $teacher['full_name'],
                'module_id' => $moduleId,
                'topic_label' => $topicLabel,
                'action_label' => $allocStudents ? 'Assign & Allocated to all students' : 'Assign to teacher',
            ]);
            jsonResponse(['success' => true, 'message' => 'Topic assigned to ' . $teacher['full_name'] . '.']);

        case 'deassign':
        case 'deallocate':
            if (!$isAdmin) {
                jsonError('Forbidden: only administrators can deallocate teacher topics.', 403);
            }
            $teacherId = validatePositiveInt($payload['teacher_id'] ?? null);
            if ($teacherId === null) {
                jsonError('Valid teacher_id is required.', 400);
            }
            $tStmt = $pdo->prepare("SELECT id, full_name FROM users WHERE id = :tid AND role = 'teacher' LIMIT 1");
            $tStmt->execute([':tid' => $teacherId]);
            $teacher = $tStmt->fetch();
            $teacherName = $teacher ? $teacher['full_name'] : ('Teacher #' . $teacherId);

            $delStmt = $pdo->prepare(
                'UPDATE teacher_topic_assignments
                 SET is_active = 0, allocated_to_students = 0
                 WHERE teacher_id = :tid AND module_id = :mid'
            );
            $delStmt->execute([':tid' => $teacherId, ':mid' => $moduleId]);

            recordAuditLog($pdo, (int) $currentUser['id'], 'TOPIC_DEALLOCATE', 'modules/' . $moduleId, [
                'teacher_id' => $teacherId,
                'teacher_name' => $teacherName,
                'module_id' => $moduleId,
                'topic_label' => $topicLabel,
                'action_label' => 'Deallocate',
            ]);
            jsonResponse(['success' => true, 'message' => 'Topic deallocated from ' . $teacherName . '.']);

        case 'allocate_students':
        case 'unallocate_students':
            $targetTeacherId = $isAdmin
                ? (validatePositiveInt($payload['teacher_id'] ?? null) ?? 0)
                : (int) $currentUser['id'];
            if ($targetTeacherId <= 0) {
                jsonError('Valid teacher_id is required.', 400);
            }

            $chkStmt = $pdo->prepare(
                'SELECT tta.id, u.full_name AS teacher_name
                 FROM teacher_topic_assignments tta
                 INNER JOIN users u ON u.id = tta.teacher_id
                 WHERE tta.teacher_id = :tid AND tta.module_id = :mid AND tta.is_active = 1
                 LIMIT 1'
            );
            $chkStmt->execute([':tid' => $targetTeacherId, ':mid' => $moduleId]);
            $assignment = $chkStmt->fetch();
            if (!$assignment) {
                jsonError('This topic is not assigned to the selected teacher.', 403);
            }

            $allocFlag = ($action === 'allocate_students') ? 1 : 0;
            $upd = $pdo->prepare(
                'UPDATE teacher_topic_assignments
                 SET allocated_to_students = :alloc
                 WHERE id = :id'
            );
            $upd->execute([':alloc' => $allocFlag, ':id' => (int) $assignment['id']]);

            $auditAction = $allocFlag ? 'TOPIC_ALLOCATE_STUDENTS' : 'TOPIC_UNALLOCATE_STUDENTS';
            $actionLabel = $allocFlag ? 'Allocated to all students' : 'Hidden from students';
            recordAuditLog($pdo, (int) $currentUser['id'], $auditAction, 'modules/' . $moduleId, [
                'teacher_id' => $targetTeacherId,
                'teacher_name' => $assignment['teacher_name'],
                'module_id' => $moduleId,
                'topic_label' => $topicLabel,
                'action_label' => $actionLabel,
            ]);
            jsonResponse(['success' => true, 'message' => $actionLabel . '.']);

        default:
            jsonError('Invalid action specified.', 400);
    }
} catch (Throwable $e) {
    error_log('topic-assignments error: ' . $e->getMessage());
    jsonError('Unable to process topic assignment.', 500);
}
