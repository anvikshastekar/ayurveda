<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

requireHttpMethod(['GET']);
$user = requireAuth();

$quizKey = cleanText($_GET['quiz_key'] ?? $_GET['module_id'] ?? '', 60);
if ($quizKey === '') {
    jsonError('A valid quiz_key or module_id is required.', 400);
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

    if (!userCanAccessModule($pdo, $user, (string) $quiz['module_id'])) {
        jsonError('Forbidden: this topic is not currently assigned or allocated to your account.', 403);
    }

    // Never expose correct_index or rationale before submission.
    $qStmt = $pdo->prepare(
        'SELECT id, question_order, question_text, options_json
         FROM quiz_questions
         WHERE quiz_id = :qid
         ORDER BY question_order ASC, id ASC'
    );
    $qStmt->execute([':qid' => (int) $quiz['id']]);

    $questions = array_map(static function (array $row): array {
        return [
            'id' => (int) $row['id'],
            'order' => (int) $row['question_order'],
            'q' => $row['question_text'],
            'options' => json_decode((string) $row['options_json'], true) ?: [],
        ];
    }, $qStmt->fetchAll());

    jsonResponse([
        'success' => true,
        'quiz' => [
            'id' => (int) $quiz['id'],
            'module_id' => $quiz['module_id'],
            'quiz_key' => $quiz['quiz_key'],
            'title' => $quiz['title'],
            'passing_pct' => (float) $quiz['passing_pct'],
        ],
        'questions' => $questions,
    ]);
} catch (Throwable $e) {
    error_log('get-quiz error: ' . $e->getMessage());
    jsonError('Unable to load assessment questions.', 500);
}
