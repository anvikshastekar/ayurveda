<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['POST']);
$user = requireAuth();
requireValidCsrfToken();

$payload = getRequestPayload();
$action = cleanText($payload['action'] ?? 'submit_attempt', 30);
$quizKey = cleanText($payload['quiz_key'] ?? $payload['module_id'] ?? '', 60);

if ($quizKey === '') {
    jsonError('quiz_key or module_id is required.', 400);
}

try {
    $pdo = getDatabaseConnection();

    $quizStmt = $pdo->prepare(
        'SELECT id, module_id, quiz_key, title, passing_pct
         FROM quizzes
         WHERE quiz_key = :key OR module_id = :mod
         ORDER BY (quiz_key = :key2) DESC, id ASC
         LIMIT 1'
    );
    $quizStmt->execute([
        ':key' => $quizKey,
        ':mod' => $quizKey,
        ':key2' => $quizKey,
    ]);
    $quiz = $quizStmt->fetch();

    if (!$quiz) {
        jsonError('Quiz not found.', 404);
    }

    if ($action === 'check_answer') {
        $questionId = validatePositiveInt($payload['question_id'] ?? null);
        $selectedIndex = isset($payload['selected_index']) && is_numeric($payload['selected_index'])
            ? (int) $payload['selected_index']
            : -1;

        if ($questionId === null || $selectedIndex < 0 || $selectedIndex > 10) {
            jsonError('Valid question_id and selected_index are required.', 400);
        }

        $qStmt = $pdo->prepare(
            'SELECT id, options_json, correct_index, rationale
             FROM quiz_questions
             WHERE id = :qid_row AND quiz_id = :qid
             LIMIT 1'
        );
        $qStmt->execute([
            ':qid_row' => $questionId,
            ':qid' => (int) $quiz['id'],
        ]);
        $qRow = $qStmt->fetch();
        if (!$qRow) {
            jsonError('Question not found for this quiz.', 404);
        }

        $correctIdx = (int) $qRow['correct_index'];
        $options = json_decode((string) $qRow['options_json'], true) ?: [];

        jsonResponse([
            'success' => true,
            'question_id' => $questionId,
            'selected_index' => $selectedIndex,
            'correct_index' => $correctIdx,
            'correct_option' => $options[$correctIdx] ?? '',
            'is_correct' => ($selectedIndex === $correctIdx),
            'rationale' => $qRow['rationale'] ?? '',
        ]);
    }

    if ($action !== 'submit_attempt') {
        jsonError('Unsupported quiz action.', 400);
    }

    $answersInput = $payload['answers'] ?? null;
    if (!is_array($answersInput)) {
        jsonError('answers array or object is required.', 400);
    }

    $qStmt = $pdo->prepare(
        'SELECT id, question_order, question_text, options_json, correct_index, rationale
         FROM quiz_questions
         WHERE quiz_id = :qid
         ORDER BY question_order ASC, id ASC'
    );
    $qStmt->execute([':qid' => (int) $quiz['id']]);
    $questions = $qStmt->fetchAll();

    if ($questions === []) {
        jsonError('No questions configured for this quiz.', 404);
    }

    $total = count($questions);
    $correctCount = 0;
    $results = [];
    $normalizedAnswers = [];

    foreach ($questions as $idx => $qRow) {
        $qidStr = (string) $qRow['id'];
        $userAns = null;
        if (array_key_exists($qidStr, $answersInput) && is_numeric($answersInput[$qidStr])) {
            $userAns = (int) $answersInput[$qidStr];
        } elseif (array_key_exists((int) $qRow['id'], $answersInput) && is_numeric($answersInput[(int) $qRow['id']])) {
            $userAns = (int) $answersInput[(int) $qRow['id']];
        } elseif (array_key_exists($idx, $answersInput) && is_numeric($answersInput[$idx])) {
            $userAns = (int) $answersInput[$idx];
        }

        $correctIdx = (int) $qRow['correct_index'];
        $isRight = ($userAns !== null && $userAns === $correctIdx);
        if ($isRight) {
            $correctCount++;
        }

        $normalizedAnswers[$qidStr] = $userAns;
        $options = json_decode((string) $qRow['options_json'], true) ?: [];

        $results[] = [
            'question_id' => (int) $qRow['id'],
            'question_index' => $idx,
            'question' => $qRow['question_text'],
            'options' => $options,
            'user_answer' => $userAns,
            'correct_answer' => $correctIdx,
            'is_correct' => $isRight,
            'rationale' => $qRow['rationale'] ?? '',
        ];
    }

    $percentage = round(($correctCount / $total) * 100, 2);
    $scoreInt = (int) round($percentage);
    $passed = $percentage >= (float) $quiz['passing_pct'];

    $pdo->beginTransaction();

    $insAttempt = $pdo->prepare(
        'INSERT INTO quiz_attempts (user_id, quiz_id, score, total, percentage, passed, answers_json)
         VALUES (:uid, :qid, :score, :total, :pct, :passed, :answers)'
    );
    $insAttempt->execute([
        ':uid' => (int) $user['id'],
        ':qid' => (int) $quiz['id'],
        ':score' => $correctCount,
        ':total' => $total,
        ':pct' => $percentage,
        ':passed' => $passed ? 1 : 0,
        ':answers' => json_encode($normalizedAnswers, JSON_UNESCAPED_UNICODE),
    ]);

    $upsertProg = $pdo->prepare(
        'INSERT INTO user_progress (user_id, module_id, best_score, last_score, is_completed)
         VALUES (:uid, :mid, :best, :last, :done)
         ON DUPLICATE KEY UPDATE
           best_score = GREATEST(best_score, VALUES(best_score)),
           last_score = VALUES(last_score),
           is_completed = IF(is_completed = 1 OR VALUES(is_completed) = 1, 1, 0)'
    );
    $upsertProg->execute([
        ':uid' => (int) $user['id'],
        ':mid' => $quiz['module_id'],
        ':best' => $scoreInt,
        ':last' => $scoreInt,
        ':done' => $passed ? 1 : 0,
    ]);

    recordAuditLog($pdo, (int) $user['id'], 'QUIZ_ATTEMPT', 'quiz/' . $quiz['quiz_key'], [
        'score' => $correctCount,
        'total' => $total,
        'percentage' => $percentage,
        'passed' => $passed,
    ]);

    $pdo->commit();

    // Fetch updated progress map
    $progStmt = $pdo->prepare('SELECT module_id, best_score, last_score, is_completed FROM user_progress WHERE user_id = :uid');
    $progStmt->execute([':uid' => (int) $user['id']]);
    $progressMap = [];
    foreach ($progStmt->fetchAll() as $pRow) {
        $progressMap[$pRow['module_id']] = [
            'best_score' => (int) $pRow['best_score'],
            'last_score' => (int) $pRow['last_score'],
            'is_completed' => ((int) $pRow['is_completed']) === 1,
        ];
    }

    jsonResponse([
        'success' => true,
        'correct_count' => $correctCount,
        'total' => $total,
        'score_pct' => $scoreInt,
        'percentage' => $percentage,
        'passed' => $passed,
        'results' => $results,
        'progress' => $progressMap,
    ]);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log('submit-quiz error: ' . $e->getMessage());
    jsonError('Unable to evaluate quiz submission.', 500);
}
