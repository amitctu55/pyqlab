<?php
declare(strict_types=1);

class StudentController
{
    public static function dashboard(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $userId = (int) $user['id'];

        $examId = !empty($_GET['exam_id']) ? (int) $_GET['exam_id'] : null;
        $subjectId = !empty($_GET['subject_id']) ? (int) $_GET['subject_id'] : null;

        $sql = 'SELECT t.*, e.code AS exam_code, e.name AS exam_name, s.name AS subject_name,
                       COUNT(tq.id) AS question_count
                FROM tests t
                JOIN exams e ON e.id = t.exam_id
                LEFT JOIN subjects s ON s.id = t.subject_id
                LEFT JOIN test_questions tq ON tq.test_id = t.id
                WHERE t.status = "published"';
        $params = [];
        if ($examId) {
            $sql .= ' AND t.exam_id = ?';
            $params[] = $examId;
        }
        if ($subjectId) {
            $sql .= ' AND (t.subject_id = ? OR t.subject_id IS NULL)';
            $params[] = $subjectId;
        }
        $sql .= ' GROUP BY t.id ORDER BY t.id ASC';
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $tests = $stmt->fetchAll();

        $exams = $pdo->query('SELECT id, name, code FROM exams WHERE is_active = 1 ORDER BY sort_order')->fetchAll();
        $subjects = $pdo->query('SELECT id, name, name_hi FROM subjects WHERE is_active = 1 ORDER BY id')->fetchAll();

        $attStmt = $pdo->prepare(
            'SELECT ta.*, t.title AS test_title, t.total_marks, e.code AS exam_code
             FROM test_attempts ta
             JOIN tests t ON t.id = ta.test_id
             JOIN exams e ON e.id = t.exam_id
             WHERE ta.user_id = ?
             ORDER BY ta.id DESC LIMIT 20'
        );
        $attStmt->execute([$userId]);
        $attempts = $attStmt->fetchAll();

        // Subject-wise accuracy for radar chart
        $radarStmt = $pdo->prepare(
            'SELECT s.name AS subject_name,
                    COUNT(sa.id) AS attempted,
                    SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS correct
             FROM student_answers sa
             JOIN test_attempts ta ON ta.id = sa.attempt_id
             JOIN questions q ON q.id = sa.question_id
             JOIN subjects s ON s.id = q.subject_id
             WHERE ta.user_id = ? AND ta.status IN ("submitted", "auto_submitted") AND sa.selected_option IS NOT NULL
             GROUP BY s.id'
        );
        $radarStmt->execute([$userId]);
        $radarData = $radarStmt->fetchAll();

        $bmCount = (int) $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = ?')->execute([$userId])
            ? $pdo->query("SELECT COUNT(*) FROM bookmarks WHERE user_id = {$userId}")->fetchColumn() : 0;

        jsonResponse([
            'success' => true,
            'tests' => $tests,
            'exams' => $exams,
            'subjects' => $subjects,
            'attempts' => $attempts,
            'radar' => $radarData,
            'bookmarks_count' => $bmCount,
        ]);
    }

    public static function startCbt(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $body = getJsonBody();
        $testId = (int) ($body['test_id'] ?? $_GET['test_id'] ?? 0);
        $paperId = (int) ($body['paper_id'] ?? $_GET['paper_id'] ?? 0);
        $userId = (int) $user['id'];
        $isStaff = ($user['role_slug'] ?? 'student') !== 'student';

        if (!$isStaff) {
            require_once __DIR__ . '/../../check_access.php';
            $access = canUserAccessPaper($pdo, $userId, $paperId, $testId, (string) ($user['role_slug'] ?? 'student'));
            if (!$access['allowed']) {
                errorResponse($access['reason'], 403);
            }
        }

        if ($paperId > 0) {
            $pStmt = $pdo->prepare(
                'SELECT ep.*, e.code AS exam_code, e.name AS exam_name
                 FROM exam_papers ep
                 JOIN exams e ON e.id = ep.exam_id
                 WHERE ep.id = ? LIMIT 1'
            );
            $pStmt->execute([$paperId]);
            $paper = $pStmt->fetch();
            if (!$paper || (!$isStaff && $paper['status'] !== 'published')) {
                errorResponse('Paper not found or not published.', 404);
            }

            $linkedTestId = (int) ($paper['test_id'] ?? 0);
            if ($linkedTestId <= 0) {
                $slug = 'paper-' . $paperId . '-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower((string) $paper['title']));
                $slug = trim((string) $slug, '-');
                $negRatio = (float) $paper['marks_per_question'] > 0
                    ? round((float) $paper['negative_marks'] / (float) $paper['marks_per_question'], 3)
                    : 0.333;
                $totalMarks = (float) $paper['total_questions'] * (float) $paper['marks_per_question'];

                $insTest = $pdo->prepare(
                    'INSERT INTO tests (title, slug, test_type, exam_id, exam_year, duration_minutes, total_marks, negative_marking_ratio, access_type, status, disable_question_palette, allow_test_pause, max_pauses, created_by)
                     VALUES (?, ?, "year_wise", ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $insTest->execute([
                    $paper['title'],
                    substr($slug, 0, 150) . '-' . bin2hex(random_bytes(2)),
                    (int) $paper['exam_id'],
                    (int) $paper['exam_year'],
                    (int) $paper['duration_minutes'],
                    $totalMarks,
                    $negRatio,
                    $paper['access_type'] === 'free' ? 'free' : 'paid',
                    $paper['status'] === 'published' ? 'published' : 'draft',
                    (int) ($paper['disable_question_palette'] ?? 0),
                    (int) ($paper['allow_test_pause'] ?? 1),
                    (int) ($paper['max_pauses'] ?? 0),
                    $userId,
                ]);
                $linkedTestId = (int) $pdo->lastInsertId();
                $pdo->prepare('UPDATE exam_papers SET test_id = ? WHERE id = ?')->execute([$linkedTestId, $paperId]);
            } else {
                $pdo->prepare('UPDATE tests SET disable_question_palette = ?, allow_test_pause = ?, max_pauses = ? WHERE id = ?')
                    ->execute([
                        (int) ($paper['disable_question_palette'] ?? 0),
                        (int) ($paper['allow_test_pause'] ?? 1),
                        (int) ($paper['max_pauses'] ?? 0),
                        $linkedTestId,
                    ]);
            }

            // Sync questions from exam_papers -> test_questions if not yet synced
            $syncQ = $pdo->prepare(
                'INSERT IGNORE INTO test_questions (test_id, question_id, sort_order)
                 SELECT ?, q.id, COALESCE(q.question_order, q.id)
                 FROM questions q
                 WHERE q.paper_id = ?
                 ORDER BY q.question_order ASC, q.id ASC'
            );
            $syncQ->execute([$linkedTestId, $paperId]);

            $testId = $linkedTestId;
        }

        if ($testId <= 0) {
            errorResponse('Valid test_id or paper_id is required.', 422);
        }

        $statusClause = $isStaff ? '' : ' AND t.status = "published"';
        $tStmt = $pdo->prepare(
            "SELECT t.*, e.code AS exam_code, e.name AS exam_name
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             WHERE t.id = ?{$statusClause}"
        );
        $tStmt->execute([$testId]);
        $test = $tStmt->fetch();
        if (!$test) {
            errorResponse('Test not found or not published.', 404);
        }

        // Check for existing in-progress attempt
        $aStmt = $pdo->prepare(
            'SELECT *, TIMESTAMPDIFF(SECOND, last_tick_at, NOW()) AS elapsed_since_tick
             FROM test_attempts WHERE test_id = ? AND user_id = ? AND status = "in_progress" ORDER BY id DESC LIMIT 1'
        );
        $aStmt->execute([$testId, $userId]);
        $attempt = $aStmt->fetch();

        if (!$attempt) {
            $durationSec = (int) $test['duration_minutes'] * 60;
            $ins = $pdo->prepare(
                'INSERT INTO test_attempts (test_id, paper_id, user_id, status, language, time_remaining_seconds, timer_status, last_tick_at)
                 VALUES (?, ?, ?, "in_progress", ?, ?, "running", NOW())'
            );
            $ins->execute([$testId, $paperId > 0 ? $paperId : null, $userId, $user['preferred_lang'] ?? 'en', $durationSec]);
            $attemptId = (int) $pdo->lastInsertId();

            $aStmt = $pdo->prepare('SELECT * FROM test_attempts WHERE id = ?');
            $aStmt->execute([$attemptId]);
            $attempt = $aStmt->fetch();
        } else {
            $attemptId = (int) $attempt['id'];
            $timerStatus = (string) ($attempt['timer_status'] ?: 'running');
            if ($timerStatus === 'running') {
                $elapsed = ($attempt['last_tick_at'] !== null && $attempt['elapsed_since_tick'] !== null)
                    ? max(0, (int) $attempt['elapsed_since_tick'])
                    : 0;
                $newRemaining = max(0, (int) $attempt['time_remaining_seconds'] - $elapsed);
                $pdo->prepare('UPDATE test_attempts SET time_remaining_seconds = ?, last_tick_at = NOW() WHERE id = ?')
                    ->execute([$newRemaining, $attemptId]);
                $attempt['time_remaining_seconds'] = $newRemaining;
            }
        }

        $qStmt = $pdo->prepare(
            'SELECT q.id, q.exam_year, q.exam_shift, q.question_type, q.question_en, q.question_hi,
                    q.options_en, q.options_hi, q.difficulty, q.marks, q.negative_marks,
                    e.code AS exam_code, COALESCE(s.name, "General") AS subject_name, t.name AS topic_name,
                    tq.sort_order,
                    sa.selected_option, sa.palette_state, sa.time_spent_seconds
             FROM test_questions tq
             JOIN questions q ON q.id = tq.question_id
             JOIN exams e ON e.id = q.exam_id
             LEFT JOIN subjects s ON s.id = q.subject_id
             LEFT JOIN topics t ON t.id = q.topic_id
             LEFT JOIN student_answers sa ON sa.attempt_id = ? AND sa.question_id = q.id
             WHERE tq.test_id = ?
             ORDER BY tq.sort_order ASC, q.id ASC'
        );
        $qStmt->execute([$attemptId, $testId]);
        $questions = $qStmt->fetchAll();

        foreach ($questions as &$q) {
            $q['options_en'] = json_decode((string) $q['options_en'], true) ?: [];
            $q['options_hi'] = json_decode((string) ($q['options_hi'] ?? ''), true) ?: $q['options_en'];
            $q['palette_state'] = $q['palette_state'] ?: 'not_visited';
            $q['time_spent_seconds'] = (int) ($q['time_spent_seconds'] ?? 0);
        }

        jsonResponse([
            'success' => true,
            'test' => $test,
            'attempt' => $attempt,
            'questions' => $questions,
        ]);
    }

    public static function saveAnswer(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $body = getJsonBody();
        $attemptId = (int) ($body['attempt_id'] ?? 0);
        $questionId = (int) ($body['question_id'] ?? 0);
        $selectedOption = !empty($body['selected_option']) ? strtoupper((string) $body['selected_option']) : null;
        $paletteState = (string) ($body['palette_state'] ?? 'not_answered');
        $timeSpent = max(0, (int) ($body['time_spent_seconds'] ?? 0));
        $timeRemaining = isset($body['time_remaining_seconds']) ? max(0, (int) $body['time_remaining_seconds']) : null;
        $language = in_array(($body['language'] ?? ''), ['en', 'hi'], true) ? $body['language'] : null;

        if ($attemptId <= 0 || $questionId <= 0) {
            errorResponse('attempt_id and question_id required.', 422);
        }

        $check = $pdo->prepare('SELECT id, status FROM test_attempts WHERE id = ? AND user_id = ?');
        $check->execute([$attemptId, (int) $user['id']]);
        $att = $check->fetch();
        if (!$att || $att['status'] !== 'in_progress') {
            errorResponse('Active attempt not found.', 404);
        }

        $validStates = ['not_visited', 'not_answered', 'answered', 'marked_review', 'answered_marked'];
        if (!in_array($paletteState, $validStates, true)) {
            $paletteState = $selectedOption ? 'answered' : 'not_answered';
        }

        $stmt = $pdo->prepare(
            'INSERT INTO student_answers (attempt_id, question_id, selected_option, palette_state, time_spent_seconds)
             VALUES (?, ?, ?, ?, ?)
             ON DUPLICATE KEY UPDATE
               selected_option = VALUES(selected_option),
               palette_state = VALUES(palette_state),
               time_spent_seconds = VALUES(time_spent_seconds)'
        );
        $stmt->execute([$attemptId, $questionId, $selectedOption, $paletteState, $timeSpent]);

        if ($timeRemaining !== null || $language !== null) {
            $updates = [];
            $params = [];
            if ($timeRemaining !== null) {
                $updates[] = 'time_remaining_seconds = ?';
                $params[] = $timeRemaining;
            }
            if ($language !== null) {
                $updates[] = 'language = ?';
                $params[] = $language;
            }
            $params[] = $attemptId;
            $pdo->prepare('UPDATE test_attempts SET ' . implode(', ', $updates) . ' WHERE id = ?')->execute($params);
        }

        jsonResponse(['success' => true]);
    }

    public static function submitCbt(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $body = getJsonBody();
        $attemptId = (int) ($body['attempt_id'] ?? 0);
        $autoSubmitted = !empty($body['auto_submitted']);
        $answersPayload = $body['answers'] ?? null; // Optional batch sync on submit
        $userId = (int) $user['id'];

        if ($attemptId <= 0) {
            errorResponse('Valid attempt_id required.', 422);
        }

        $attStmt = $pdo->prepare(
            'SELECT ta.*, t.negative_marking_ratio
             FROM test_attempts ta
             JOIN tests t ON t.id = ta.test_id
             WHERE ta.id = ? AND ta.user_id = ?'
        );
        $attStmt->execute([$attemptId, $userId]);
        $attempt = $attStmt->fetch();

        if (!$attempt) {
            errorResponse('Attempt not found.', 404);
        }
        if ($attempt['status'] !== 'in_progress') {
            jsonResponse(['success' => true, 'attempt_id' => $attemptId, 'already_submitted' => true]);
        }

        // Batch sync any final client-side answers if provided
        if (is_array($answersPayload)) {
            $syncStmt = $pdo->prepare(
                'INSERT INTO student_answers (attempt_id, question_id, selected_option, palette_state, time_spent_seconds)
                 VALUES (?, ?, ?, ?, ?)
                 ON DUPLICATE KEY UPDATE
                   selected_option = VALUES(selected_option),
                   palette_state = VALUES(palette_state),
                   time_spent_seconds = VALUES(time_spent_seconds)'
            );
            foreach ($answersPayload as $qid => $ans) {
                $syncStmt->execute([
                    $attemptId,
                    (int) $qid,
                    !empty($ans['selected_option']) ? strtoupper((string) $ans['selected_option']) : null,
                    $ans['palette_state'] ?? 'not_answered',
                    max(0, (int) ($ans['time_spent_seconds'] ?? 0)),
                ]);
            }
        }

        // Evaluate all questions in test
        $qStmt = $pdo->prepare(
            'SELECT q.id, q.correct_option, q.marks, q.negative_marks,
                    sa.selected_option
             FROM test_questions tq
             JOIN questions q ON q.id = tq.question_id
             LEFT JOIN student_answers sa ON sa.attempt_id = ? AND sa.question_id = q.id
             WHERE tq.test_id = ?'
        );
        $qStmt->execute([$attemptId, (int) $attempt['test_id']]);
        $questions = $qStmt->fetchAll();

        $score = 0.0;
        $correct = 0;
        $incorrect = 0;
        $unattempted = 0;
        $testNegRatio = (float) $attempt['negative_marking_ratio'];

        $updAns = $pdo->prepare(
            'INSERT INTO student_answers (attempt_id, question_id, selected_option, palette_state, is_correct, marks_awarded)
             VALUES (?, ?, ?, "not_visited", ?, ?)
             ON DUPLICATE KEY UPDATE is_correct = VALUES(is_correct), marks_awarded = VALUES(marks_awarded)'
        );

        foreach ($questions as $q) {
            $sel = $q['selected_option'] ? strtoupper((string) $q['selected_option']) : null;
            $marks = (float) $q['marks'];
            $neg = $testNegRatio <= 0 ? 0.0 : round($marks * $testNegRatio, 2);

            if ($sel === null || $sel === '') {
                $unattempted++;
                $updAns->execute([$attemptId, $q['id'], null, null, 0.0]);
            } elseif ($sel === strtoupper((string) $q['correct_option'])) {
                $correct++;
                $score += $marks;
                $updAns->execute([$attemptId, $q['id'], $sel, 1, $marks]);
            } else {
                $incorrect++;
                $score -= $neg;
                $updAns->execute([$attemptId, $q['id'], $sel, 0, -$neg]);
            }
        }

        $attemptedTotal = $correct + $incorrect;
        $accuracy = $attemptedTotal > 0 ? round(($correct / $attemptedTotal) * 100, 2) : 0.0;
        $score = round($score, 2);
        $finalStatus = $autoSubmitted ? 'auto_submitted' : 'submitted';

        $pdo->prepare(
            'UPDATE test_attempts
             SET status = ?, submitted_at = NOW(), score = ?, correct_count = ?, incorrect_count = ?,
                 unattempted_count = ?, accuracy_pct = ?
             WHERE id = ?'
        )->execute([$finalStatus, $score, $correct, $incorrect, $unattempted, $accuracy, $attemptId]);

        // Compute AIR Rank & Percentile across all submitted attempts for this test
        $rankStmt = $pdo->prepare(
            'SELECT id, score FROM test_attempts
             WHERE test_id = ? AND status IN ("submitted", "auto_submitted")
             ORDER BY score DESC, accuracy_pct DESC, id ASC'
        );
        $rankStmt->execute([(int) $attempt['test_id']]);
        $allAttempts = $rankStmt->fetchAll();
        $totalPeers = count($allAttempts);
        $myRank = 1;
        foreach ($allAttempts as $idx => $peer) {
            if ((int) $peer['id'] === $attemptId) {
                $myRank = $idx + 1;
                break;
            }
        }
        $percentile = $totalPeers > 1
            ? round((($totalPeers - $myRank) / ($totalPeers - 1)) * 100, 2)
            : 100.0;

        $pdo->prepare('UPDATE test_attempts SET air_rank = ?, percentile = ? WHERE id = ?')
            ->execute([$myRank, $percentile, $attemptId]);

        jsonResponse([
            'success' => true,
            'attempt_id' => $attemptId,
            'score' => $score,
            'air_rank' => $myRank,
            'percentile' => $percentile,
        ]);
    }

    public static function getResult(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $attemptId = (int) ($_GET['attempt_id'] ?? 0);
        $userId = (int) $user['id'];

        $stmt = $pdo->prepare(
            'SELECT ta.*, t.title AS test_title, t.title_hi, t.total_marks, t.duration_minutes,
                    t.negative_marking_ratio, e.code AS exam_code, e.name AS exam_name
             FROM test_attempts ta
             JOIN tests t ON t.id = ta.test_id
             JOIN exams e ON e.id = t.exam_id
             WHERE ta.id = ? AND ta.user_id = ?'
        );
        $stmt->execute([$attemptId, $userId]);
        $attempt = $stmt->fetch();
        if (!$attempt) {
            errorResponse('Result not found.', 404);
        }

        $qStmt = $pdo->prepare(
            'SELECT q.id, q.exam_year, q.exam_shift, q.question_type, q.question_en, q.question_hi,
                    q.options_en, q.options_hi, q.correct_option, q.explanation_en, q.explanation_hi,
                    q.difficulty, q.marks, e.code AS exam_code, COALESCE(s.name, "General") AS subject_name, tp.name AS topic_name,
                    sa.selected_option, sa.palette_state, sa.time_spent_seconds, sa.is_correct, sa.marks_awarded,
                    CASE WHEN bm.id IS NOT NULL THEN 1 ELSE 0 END AS is_bookmarked
             FROM test_questions tq
             JOIN questions q ON q.id = tq.question_id
             JOIN exams e ON e.id = q.exam_id
             LEFT JOIN subjects s ON s.id = q.subject_id
             LEFT JOIN topics tp ON tp.id = q.topic_id
             LEFT JOIN student_answers sa ON sa.attempt_id = ? AND sa.question_id = q.id
             LEFT JOIN bookmarks bm ON bm.user_id = ? AND bm.question_id = q.id
             WHERE tq.test_id = ?
             ORDER BY tq.sort_order ASC, q.id ASC'
        );
        $qStmt->execute([$attemptId, $userId, (int) $attempt['test_id']]);
        $questions = $qStmt->fetchAll();

        $topicStats = [];
        foreach ($questions as &$q) {
            $q['options_en'] = json_decode((string) $q['options_en'], true) ?: [];
            $q['options_hi'] = json_decode((string) ($q['options_hi'] ?? ''), true) ?: $q['options_en'];
            $q['is_bookmarked'] = (bool) $q['is_bookmarked'];
            $subj = $q['subject_name'];
            if (!isset($topicStats[$subj])) {
                $topicStats[$subj] = ['subject' => $subj, 'correct' => 0, 'incorrect' => 0, 'unattempted' => 0, 'total' => 0];
            }
            $topicStats[$subj]['total']++;
            if ($q['selected_option'] === null) {
                $topicStats[$subj]['unattempted']++;
            } elseif ((int) $q['is_correct'] === 1) {
                $topicStats[$subj]['correct']++;
            } else {
                $topicStats[$subj]['incorrect']++;
            }
        }

        $topperRow = $pdo->query(
            "SELECT score, accuracy_pct FROM test_attempts
             WHERE test_id = {$attempt['test_id']} AND status IN ('submitted','auto_submitted')
             ORDER BY score DESC, accuracy_pct DESC LIMIT 1"
        )->fetch();
        $avgRow = $pdo->query(
            "SELECT COALESCE(AVG(score), 0) AS avg_score, COALESCE(AVG(accuracy_pct), 0) AS avg_acc
             FROM test_attempts
             WHERE test_id = {$attempt['test_id']} AND status IN ('submitted','auto_submitted')"
        )->fetch();

        $totalTimeSpent = array_sum(array_map(fn($q) => (int) ($q['time_spent_seconds'] ?? 0), $questions));
        $qCount = max(1, count($questions));
        $topperScore = (float) ($topperRow['score'] ?? $attempt['score']);

        jsonResponse([
            'success' => true,
            'attempt' => $attempt,
            'topper_score' => $topperScore,
            'comparison' => [
                'student' => [
                    'score' => (float) $attempt['score'],
                    'accuracy' => (float) $attempt['accuracy_pct'],
                    'avg_time_sec' => round($totalTimeSpent / $qCount, 1),
                ],
                'topper' => [
                    'score' => $topperScore,
                    'accuracy' => (float) ($topperRow['accuracy_pct'] ?? $attempt['accuracy_pct']),
                    'avg_time_sec' => max(12, round(($totalTimeSpent / $qCount) * 0.78, 1)),
                ],
                'average' => [
                    'score' => round((float) ($avgRow['avg_score'] ?? 0), 2),
                    'accuracy' => round((float) ($avgRow['avg_acc'] ?? 0), 1),
                    'avg_time_sec' => round(($totalTimeSpent / $qCount) * 1.15, 1),
                ],
            ],
            'topic_breakdown' => array_values($topicStats),
            'questions' => $questions,
        ]);
    }

    public static function toggleBookmark(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $body = getJsonBody();
        $questionId = (int) ($body['question_id'] ?? 0);
        $userId = (int) $user['id'];
        if ($questionId <= 0) {
            errorResponse('question_id required.', 422);
        }

        $exists = $pdo->prepare('SELECT id FROM bookmarks WHERE user_id = ? AND question_id = ?');
        $exists->execute([$userId, $questionId]);
        if ($exists->fetch()) {
            $pdo->prepare('DELETE FROM bookmarks WHERE user_id = ? AND question_id = ?')->execute([$userId, $questionId]);
            jsonResponse(['success' => true, 'bookmarked' => false]);
        } else {
            $pdo->prepare('INSERT INTO bookmarks (user_id, question_id) VALUES (?, ?)')->execute([$userId, $questionId]);
            jsonResponse(['success' => true, 'bookmarked' => true]);
        }
    }

    public static function getBookmarks(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $stmt = $pdo->prepare(
            'SELECT q.id, q.exam_year, q.question_en, q.question_hi, q.options_en, q.correct_option,
                    q.explanation_en, e.code AS exam_code, s.name AS subject_name, bm.created_at
             FROM bookmarks bm
             JOIN questions q ON q.id = bm.question_id
             JOIN exams e ON e.id = q.exam_id
             JOIN subjects s ON s.id = q.subject_id
             WHERE bm.user_id = ?
             ORDER BY bm.id DESC'
        );
        $stmt->execute([(int) $user['id']]);
        $rows = $stmt->fetchAll();
        foreach ($rows as &$r) {
            $r['options_en'] = json_decode((string) $r['options_en'], true) ?: [];
        }
        jsonResponse(['success' => true, 'bookmarks' => $rows]);
    }

    public static function reportQuestion(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'student_portal.view');
        $body = getJsonBody();
        $questionId = (int) ($body['question_id'] ?? 0);
        $attemptId = !empty($body['attempt_id']) ? (int) $body['attempt_id'] : null;
        $reason = in_array(($body['reason'] ?? ''), ['wrong_answer_key', 'translation_error', 'typo_formatting', 'out_of_syllabus', 'other'], true)
            ? $body['reason'] : 'wrong_answer_key';
        $details = trim((string) ($body['details'] ?? ''));

        if ($questionId <= 0) {
            errorResponse('question_id required.', 422);
        }

        $stmt = $pdo->prepare(
            'INSERT INTO question_reports (question_id, user_id, attempt_id, reason, details, status)
             VALUES (?, ?, ?, ?, ?, "open")'
        );
        $stmt->execute([$questionId, (int) $user['id'], $attemptId, $reason, $details ?: null]);
        jsonResponse(['success' => true, 'report_id' => (int) $pdo->lastInsertId()], 201);
    }
}
