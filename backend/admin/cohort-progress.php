<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$currentUser = requireRole(['teacher', 'admin']);

try {
    $pdo = getDatabaseConnection();
    $isAdmin = $currentUser['role'] === 'admin';
    $teacherId = (int) $currentUser['id'];
    $studyTotals = getModuleStudyTotals($pdo);

    $utcByUserMod = [];
    $utcAggStmt = $pdo->query(
        "SELECT utc.user_id, utc.module_id, COUNT(DISTINCT utc.item_key) AS done_items, MAX(utc.completed_at) AS last_study_at
         FROM user_topic_completions utc
         INNER JOIN users u ON u.id = utc.user_id AND u.role = 'student' AND u.is_active = 1
         GROUP BY utc.user_id, utc.module_id"
    );
    foreach ($utcAggStmt->fetchAll() as $uRow) {
        $utcByUserMod[((int) $uRow['user_id']) . '|' . $uRow['module_id']] = [
            'done_items' => (int) $uRow['done_items'],
            'last_study_at' => $uRow['last_study_at'],
        ];
    }

    $studentsTotal = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'student' AND is_active = 1")->fetchColumn();
    $avgScore = (float) ($pdo->query('SELECT COALESCE(AVG(percentage), 0) FROM quiz_attempts')->fetchColumn() ?: 0);
    $totalAttempts = (int) $pdo->query('SELECT COUNT(*) FROM quiz_attempts')->fetchColumn();

    $modStmt = $pdo->query(
        "SELECT m.id, m.code, m.title,
                COUNT(DISTINCT CASE WHEN up.is_completed = 1 THEN up.user_id END) AS completed_students,
                COALESCE(ROUND(AVG(up.best_score), 1), 0) AS avg_best_score
         FROM modules m
         LEFT JOIN user_progress up ON up.module_id = m.id
         GROUP BY m.id, m.code, m.title, m.display_order
         ORDER BY m.display_order ASC"
    );
    $moduleStats = [];
    foreach ($modStmt->fetchAll() as $row) {
        $completed = (int) $row['completed_students'];
        $pct = $studentsTotal > 0 ? round(($completed / $studentsTotal) * 100, 1) : 0;
        $moduleStats[] = [
            'id' => $row['id'],
            'code' => $row['code'],
            'title' => $row['title'],
            'completed_students' => $completed,
            'completion_pct' => $pct,
            'avg_best_score' => (float) $row['avg_best_score'],
        ];
    }

    $stuStmt = $pdo->query(
        "SELECT u.id, u.full_name, u.email, u.cohort, u.last_login_at,
                COALESCE(MAX(CASE WHEN up.module_id = 'topic-1' THEN up.best_score END), 0) AS topic_1_score,
                COALESCE(MAX(CASE WHEN up.module_id = 'topic-2' THEN up.best_score END), 0) AS topic_2_score,
                COALESCE(MAX(CASE WHEN up.module_id = 'topic-3' THEN up.best_score END), 0) AS topic_3_score,
                SUM(CASE WHEN up.is_completed = 1 THEN 1 ELSE 0 END) AS completed_count
         FROM users u
         LEFT JOIN user_progress up ON up.user_id = u.id
         WHERE u.role = 'student'
         GROUP BY u.id, u.full_name, u.email, u.cohort, u.last_login_at
         ORDER BY u.full_name ASC
         LIMIT 50"
    );

    // 1. Faculty / Teacher Teaching Progress per assigned topic
    $tpWhere = $isAdmin ? 'tta.is_active = 1' : 'tta.is_active = 1 AND tta.teacher_id = :tid';
    $tpSql = "SELECT tta.teacher_id, t.full_name AS teacher_name, t.email AS teacher_email,
                     tta.module_id, m.code AS module_code, m.title AS module_title,
                     tta.allocated_to_students, tta.assigned_at, tta.updated_at,
                     (SELECT COUNT(DISTINCT u.id)
                      FROM users u
                      LEFT JOIN user_progress up ON up.user_id = u.id AND up.module_id = m.id
                      LEFT JOIN quiz_attempts qa ON qa.user_id = u.id
                        AND qa.quiz_id IN (SELECT q.id FROM quizzes q WHERE q.module_id = m.id)
                      LEFT JOIN practice_notes pn ON pn.user_id = u.id AND pn.module_id = m.id
                      WHERE u.role = 'student' AND u.is_active = 1
                        AND (up.id IS NOT NULL OR qa.id IS NOT NULL OR pn.id IS NOT NULL)
                     ) AS students_started,
                     (SELECT COUNT(DISTINCT up2.user_id)
                      FROM user_progress up2
                      INNER JOIN users u2 ON u2.id = up2.user_id AND u2.role = 'student' AND u2.is_active = 1
                      WHERE up2.module_id = m.id AND up2.is_completed = 1
                     ) AS students_completed,
                     (SELECT COALESCE(ROUND(AVG(up3.best_score), 1), 0)
                      FROM user_progress up3
                      INNER JOIN users u3 ON u3.id = up3.user_id AND u3.role = 'student' AND u3.is_active = 1
                      WHERE up3.module_id = m.id
                     ) AS avg_best_score,
                     (SELECT COALESCE(ROUND(AVG(up4.last_score), 1), 0)
                      FROM user_progress up4
                      INNER JOIN users u4 ON u4.id = up4.user_id AND u4.role = 'student' AND u4.is_active = 1
                      WHERE up4.module_id = m.id
                     ) AS avg_last_score,
                     (SELECT COUNT(*)
                      FROM quiz_attempts qa2
                      INNER JOIN quizzes q2 ON q2.id = qa2.quiz_id
                      INNER JOIN users u5 ON u5.id = qa2.user_id AND u5.role = 'student' AND u5.is_active = 1
                      WHERE q2.module_id = m.id
                     ) AS total_attempts,
                     (SELECT COUNT(*)
                      FROM practice_notes pn2
                      INNER JOIN users u6 ON u6.id = pn2.user_id AND u6.role = 'student' AND u6.is_active = 1
                      WHERE pn2.module_id = m.id
                     ) AS notes_saved
              FROM teacher_topic_assignments tta
              INNER JOIN users t ON t.id = tta.teacher_id
              INNER JOIN modules m ON m.id = tta.module_id
              WHERE {$tpWhere}
              ORDER BY m.display_order ASC, t.full_name ASC";
    $tpStmt = $pdo->prepare($tpSql);
    $tpStmt->execute($isAdmin ? [] : [':tid' => $teacherId]);

    $teachingProgress = [];
    $taughtByModule = [];
    $allowedModuleIds = [];
    foreach ($tpStmt->fetchAll() as $row) {
        $started = (int) $row['students_started'];
        $completed = (int) $row['students_completed'];
        $pct = $studentsTotal > 0 ? round(($completed / $studentsTotal) * 100, 1) : 0;
        $mid = $row['module_id'];
        $allowedModuleIds[$mid] = true;
        if ((int) $row['allocated_to_students'] === 1) {
            $taughtByModule[$mid][] = $row['teacher_name'];
        }
        $teachingProgress[] = [
            'teacher_id' => (int) $row['teacher_id'],
            'teacher_name' => $row['teacher_name'],
            'teacher_email' => $row['teacher_email'],
            'module_id' => $mid,
            'module_code' => $row['module_code'],
            'module_title' => $row['module_title'],
            'allocated_to_students' => ((int) $row['allocated_to_students']) === 1,
            'assigned_at' => $row['assigned_at'],
            'updated_at' => $row['updated_at'],
            'total_students' => $studentsTotal,
            'students_started' => $started,
            'students_completed' => $completed,
            'completion_pct' => $pct,
            'avg_best_score' => (float) $row['avg_best_score'],
            'avg_last_score' => (float) $row['avg_last_score'],
            'total_attempts' => (int) $row['total_attempts'],
            'notes_saved' => (int) $row['notes_saved'],
        ];
    }

    // 2. Per-Student Per-Topic Study Progress (for topics taught by the teacher, or all modules for admin)
    $stpWhere = $isAdmin
        ? "u.role = 'student' AND u.is_active = 1"
        : "u.role = 'student' AND u.is_active = 1 AND EXISTS (SELECT 1 FROM teacher_topic_assignments tta2 WHERE tta2.teacher_id = :tid AND tta2.module_id = m.id AND tta2.is_active = 1)";

    $stpSql = "SELECT u.id AS student_id, u.full_name AS student_name, u.email AS student_email, u.cohort, u.last_login_at,
                      m.id AS module_id, m.code AS module_code, m.title AS module_title,
                      COALESCE(up.best_score, 0) AS best_score,
                      COALESCE(up.last_score, 0) AS last_score,
                      COALESCE(up.is_completed, 0) AS is_completed,
                      (SELECT COUNT(*)
                       FROM quiz_attempts qa3
                       INNER JOIN quizzes q3 ON q3.id = qa3.quiz_id
                       WHERE qa3.user_id = u.id AND q3.module_id = m.id
                      ) AS attempts_count,
                      (SELECT COUNT(*)
                       FROM practice_notes pn3
                       WHERE pn3.user_id = u.id AND pn3.module_id = m.id
                      ) AS notes_count,
                      GREATEST(
                        COALESCE(up.updated_at, '1970-01-01 00:00:00'),
                        COALESCE((SELECT MAX(qa4.attempted_at) FROM quiz_attempts qa4 INNER JOIN quizzes q4 ON q4.id = qa4.quiz_id WHERE qa4.user_id = u.id AND q4.module_id = m.id), '1970-01-01 00:00:00'),
                        COALESCE((SELECT MAX(pn4.updated_at) FROM practice_notes pn4 WHERE pn4.user_id = u.id AND pn4.module_id = m.id), '1970-01-01 00:00:00')
                      ) AS last_activity_at
               FROM users u
               CROSS JOIN modules m
               LEFT JOIN user_progress up ON up.user_id = u.id AND up.module_id = m.id
               WHERE {$stpWhere}
               ORDER BY m.display_order ASC, u.full_name ASC
               LIMIT 200";
    $stpStmt = $pdo->prepare($stpSql);
    $stpStmt->execute($isAdmin ? [] : [':tid' => $teacherId]);

    $studentTopicProgress = [];
    foreach ($stpStmt->fetchAll() as $row) {
        $attempts = (int) $row['attempts_count'];
        $notes = (int) $row['notes_count'];
        $best = (int) $row['best_score'];
        $isDone = ((int) $row['is_completed']) === 1;
        $status = $isDone ? 'Completed' : (($attempts > 0 || $best > 0 || $notes > 0) ? 'In Progress' : 'Not Started');
        $mid = $row['module_id'];
        $lastAct = ($row['last_activity_at'] && $row['last_activity_at'] !== '1970-01-01 00:00:00') ? $row['last_activity_at'] : null;

        $studentTopicProgress[] = [
            'student_id' => (int) $row['student_id'],
            'student_name' => $row['student_name'],
            'student_email' => $row['student_email'],
            'cohort' => $row['cohort'] ?: '-',
            'module_id' => $mid,
            'module_code' => $row['module_code'],
            'module_title' => $row['module_title'],
            'taught_by' => array_values(array_unique($taughtByModule[$mid] ?? [])),
            'status' => $status,
            'best_score' => $best,
            'last_score' => (int) $row['last_score'],
            'attempts_count' => $attempts,
            'notes_count' => $notes,
            'last_activity_at' => $lastAct,
        ];
    }

    // 3. Teacher Details Summary (for Admin "View Teachers Details")
    $teacherDetails = [];
    if ($isAdmin) {
        $tRows = $pdo->query(
            "SELECT id, full_name, email, last_login_at, is_active
             FROM users
             WHERE role = 'teacher'
             ORDER BY full_name ASC"
        )->fetchAll();

        $assignByTeacher = [];
        foreach ($teachingProgress as $tp) {
            $assignByTeacher[$tp['teacher_id']][] = $tp;
        }

        foreach ($tRows as $tRow) {
            $tid = (int) $tRow['id'];
            $tTopics = $assignByTeacher[$tid] ?? [];
            $taughtCount = 0;
            $sumPct = 0.0;
            $topicLabels = [];
            foreach ($tTopics as $tp) {
                if (!empty($tp['allocated_to_students'])) $taughtCount++;
                $sumPct += (float) ($tp['avg_study_pct'] ?? 0);
                $topicLabels[] = ($tp['module_code'] ?? '') . ': ' . ($tp['module_title'] ?? '') . ($tp['allocated_to_students'] ? ' (Teaching)' : ' (Assigned)');
            }
            $avgPct = count($tTopics) ? round($sumPct / count($tTopics), 1) : 0;
            $teacherDetails[] = [
                'id' => $tid,
                'full_name' => $tRow['full_name'],
                'email' => $tRow['email'],
                'is_active' => ((int) $tRow['is_active']) === 1,
                'last_login_at' => $tRow['last_login_at'],
                'assigned_topics_count' => count($tTopics),
                'teaching_topics_count' => $taughtCount,
                'topics_summary' => $topicLabels,
                'avg_student_study_pct' => $avgPct,
            ];
        }
    }

    // 4. Student Details Summary (for Admin "View Student Details" — login duration + overall study progress)
    $studentDetails = [];
    $allStudents = $pdo->query(
        "SELECT id, full_name, email, cohort, last_login_at, created_at
         FROM users
         WHERE role = 'student' AND is_active = 1
         ORDER BY full_name ASC"
    )->fetchAll();
    $totalCurriculumItems = max(1, array_sum($studyTotals));
    $nowTs = time();
    foreach ($allStudents as $stRow) {
        $sid = (int) $stRow['id'];
        $doneSum = 0;
        $lastAct = null;
        foreach (array_keys($studyTotals) as $mid) {
            $uInfo = $utcByUserMod[$sid . '|' . $mid] ?? null;
            if ($uInfo) {
                $doneSum += (int) $uInfo['done_items'];
                if (!empty($uInfo['last_study_at']) && ($lastAct === null || $uInfo['last_study_at'] > $lastAct)) {
                    $lastAct = $uInfo['last_study_at'];
                }
            }
        }
        $loginAt = $stRow['last_login_at'] ?: null;
        $loginDurationLabel = 'Never logged in';
        if ($loginAt) {
            $loginTs = strtotime($loginAt . ' UTC');
            $endTs = $lastAct ? max($loginTs, strtotime($lastAct . ' UTC')) : $nowTs;
            $diffSec = max(0, $endTs - $loginTs);
            if ($diffSec < 60) {
                $loginDurationLabel = $diffSec . 's';
            } elseif ($diffSec < 3600) {
                $loginDurationLabel = floor($diffSec / 60) . 'm ' . ($diffSec % 60) . 's';
            } else {
                $hrs = floor($diffSec / 3600);
                $mins = floor(($diffSec % 3600) / 60);
                $loginDurationLabel = $hrs . 'h ' . $mins . 'm';
            }
        }
        $studentDetails[] = [
            'id' => $sid,
            'full_name' => $stRow['full_name'],
            'email' => $stRow['email'],
            'cohort' => $stRow['cohort'] ?: '-',
            'last_login_at' => $loginAt,
            'logged_in_duration' => $loginDurationLabel,
            'last_activity_at' => $lastAct,
            'done_items' => $doneSum,
            'total_items' => $totalCurriculumItems,
            'overall_study_pct' => min(100, (int) round(($doneSum / $totalCurriculumItems) * 100)),
        ];
    }

    jsonResponse([
        'success' => true,
        'summary' => [
            'enrolled_students' => $studentsTotal,
            'average_quiz_score' => round($avgScore, 1),
            'total_attempts' => $totalAttempts,
        ],
        'modules' => $moduleStats,
        'students' => $stuStmt->fetchAll(),
        'teaching_progress' => $teachingProgress,
        'student_topic_progress' => $studentTopicProgress,
        'teacher_details' => $teacherDetails,
        'student_details' => $studentDetails,
    ]);
} catch (Throwable $e) {
    error_log('cohort-progress error: ' . $e->getMessage());
    jsonError('Unable to load cohort progress.', 500);
}
