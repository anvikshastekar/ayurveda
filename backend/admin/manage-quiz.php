<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

$method = requireHttpMethod(['GET', 'POST']);
$user = requireRole(['teacher', 'admin']);

try {
    $pdo = getDatabaseConnection();

    if ($method === 'GET') {
        $quizKey = cleanText($_GET['quiz_key'] ?? 'topic-1', 60);
        $quizStmt = $pdo->prepare('SELECT id, module_id, quiz_key, title, passing_pct FROM quizzes WHERE quiz_key = :key LIMIT 1');
        $quizStmt->execute([':key' => $quizKey]);
        $quiz = $quizStmt->fetch();
        if (!$quiz) {
            jsonError('Quiz not found.', 404);
        }

        $qStmt = $pdo->prepare(
            'SELECT id, question_order, question_text, options_json, correct_index, rationale, created_at
             FROM quiz_questions
             WHERE quiz_id = :qid
             ORDER BY question_order ASC, id ASC'
        );
        $qStmt->execute([':qid' => (int) $quiz['id']]);
        $questions = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'question_order' => (int) $row['question_order'],
                'question_text' => $row['question_text'],
                'options' => json_decode((string) $row['options_json'], true) ?: [],
                'correct_index' => (int) $row['correct_index'],
                'rationale' => $row['rationale'] ?? '',
            ];
        }, $qStmt->fetchAll());

        jsonResponse([
            'success' => true,
            'quiz' => $quiz,
            'questions' => $questions,
        ]);
    }

    requireValidCsrfToken();
    $payload = getRequestPayload();
    $action = cleanText($payload['action'] ?? 'create', 20);

    if ($action === 'delete') {
        if ($user['role'] !== 'admin') {
            jsonError('Forbidden: Administrator role required to delete questions.', 403);
        }
        $questionId = validatePositiveInt($payload['id'] ?? null);
        if ($questionId === null) {
            jsonError('Valid question id is required.', 400);
        }
        $del = $pdo->prepare('DELETE FROM quiz_questions WHERE id = :id');
        $del->execute([':id' => $questionId]);
        if ($del->rowCount() === 0) {
            jsonError('Question not found.', 404);
        }
        recordAuditLog($pdo, (int) $user['id'], 'QUIZ_QUESTION_DELETE', 'quiz_questions/' . $questionId);
        jsonResponse(['success' => true, 'message' => 'Quiz question deleted.']);
    }

    $quizKey = cleanText($payload['quiz_key'] ?? '', 60);
    $questionText = cleanText($payload['question_text'] ?? '', 2000);
    $options = $payload['options'] ?? null;
    $correctIndex = isset($payload['correct_index']) && is_numeric($payload['correct_index']) ? (int) $payload['correct_index'] : -1;
    $rationale = cleanText($payload['rationale'] ?? '', 3000);

    if ($quizKey === '' || $questionText === '' || !is_array($options) || count($options) < 2 || count($options) > 6) {
        jsonError('Valid quiz_key, question_text, and 2-6 options are required.', 400);
    }

    $cleanedOptions = [];
    foreach ($options as $opt) {
        $optClean = cleanText($opt, 500);
        if ($optClean === '') {
            jsonError('Quiz options cannot be empty.', 400);
        }
        $cleanedOptions[] = $optClean;
    }

    if ($correctIndex < 0 || $correctIndex >= count($cleanedOptions)) {
        jsonError('correct_index is out of bounds for the supplied options.', 400);
    }

    $quizStmt = $pdo->prepare('SELECT id FROM quizzes WHERE quiz_key = :key LIMIT 1');
    $quizStmt->execute([':key' => $quizKey]);
    $quiz = $quizStmt->fetch();
    if (!$quiz) {
        jsonError('Target quiz not found.', 404);
    }
    $quizId = (int) $quiz['id'];

    if ($action === 'create') {
        $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(question_order), 0) + 1 FROM quiz_questions WHERE quiz_id = :qid');
        $maxStmt->execute([':qid' => $quizId]);
        $nextOrder = (int) $maxStmt->fetchColumn();

        $ins = $pdo->prepare(
            'INSERT INTO quiz_questions (quiz_id, question_order, question_text, options_json, correct_index, rationale, created_by)
             VALUES (:qid, :ord, :txt, :opts, :ans, :rat, :uid)'
        );
        $ins->execute([
            ':qid' => $quizId,
            ':ord' => $nextOrder,
            ':txt' => $questionText,
            ':opts' => json_encode($cleanedOptions, JSON_UNESCAPED_UNICODE),
            ':ans' => $correctIndex,
            ':rat' => $rationale !== '' ? $rationale : null,
            ':uid' => (int) $user['id'],
        ]);
        $newId = (int) $pdo->lastInsertId();
        recordAuditLog($pdo, (int) $user['id'], 'QUIZ_QUESTION_CREATE', 'quiz/' . $quizKey, ['question_id' => $newId]);
        jsonResponse(['success' => true, 'id' => $newId, 'message' => 'Assessment question saved.'], 201);
    }

    if ($action === 'update') {
        $questionId = validatePositiveInt($payload['id'] ?? null);
        if ($questionId === null) {
            jsonError('Valid question id is required.', 400);
        }
        $upd = $pdo->prepare(
            'UPDATE quiz_questions
             SET question_text = :txt, options_json = :opts, correct_index = :ans, rationale = :rat
             WHERE id = :id AND quiz_id = :qid'
        );
        $upd->execute([
            ':txt' => $questionText,
            ':opts' => json_encode($cleanedOptions, JSON_UNESCAPED_UNICODE),
            ':ans' => $correctIndex,
            ':rat' => $rationale !== '' ? $rationale : null,
            ':id' => $questionId,
            ':qid' => $quizId,
        ]);
        recordAuditLog($pdo, (int) $user['id'], 'QUIZ_QUESTION_UPDATE', 'quiz/' . $quizKey, ['question_id' => $questionId]);
        jsonResponse(['success' => true, 'message' => 'Assessment question updated.']);
    }

    jsonError('Unsupported action.', 400);
} catch (Throwable $e) {
    error_log('manage-quiz error: ' . $e->getMessage());
    jsonError('Unable to manage assessment questions.', 500);
}
