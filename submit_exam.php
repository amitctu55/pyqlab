<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: student.php');
    exit;
}

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    header('Location: login.php');
    exit;
}

$csrfPost = (string) ($_POST['csrf_token'] ?? '');
$csrfSession = (string) ($_SESSION['exam_csrf'] ?? '');
if ($csrfPost === '' || $csrfSession === '' || !hash_equals($csrfSession, $csrfPost)) {
    $_SESSION['portal_error'] = 'Invalid or expired exam submission token.';
    header('Location: student.php');
    exit;
}

$attemptId = (int) ($_POST['attempt_id'] ?? 0);
$ywpId = (int) ($_POST['ywp_id'] ?? 0);
$submittedAnswers = is_array($_POST['answers'] ?? null) ? $_POST['answers'] : [];
$autoSubmitted = ($_POST['auto_submitted'] ?? '0') === '1';
$timeRemaining = max(0, (int) ($_POST['time_remaining_seconds'] ?? 0));

if ($attemptId <= 0) {
    $_SESSION['portal_error'] = 'Invalid attempt ID.';
    header('Location: student.php');
    exit;
}

$attStmt = $pdo->prepare('SELECT * FROM test_attempts WHERE id = ? AND user_id = ? LIMIT 1');
$attStmt->execute([$attemptId, $userId]);
$attempt = $attStmt->fetch();

if (!$attempt) {
    $_SESSION['portal_error'] = 'Exam attempt not found.';
    header('Location: student.php');
    exit;
}

// Idempotent guard: if already submitted, go straight to results
if ($attempt['status'] !== 'in_progress') {
    header('Location: results.php?attempt_id=' . $attemptId);
    exit;
}

$testId = (int) $attempt['test_id'];
$paperId = (int) ($attempt['paper_id'] ?? 0);

// Derive ywp_id strictly from the attempt's test slug (prevent cross-paper grading tampering)
$tSlugStmt = $pdo->prepare('SELECT slug FROM tests WHERE id = ? LIMIT 1');
$tSlugStmt->execute([$testId]);
$tSlug = (string) ($tSlugStmt->fetchColumn() ?: '');
$ywpId = 0;
if (preg_match('/^ywp-(\d+)$/', $tSlug, $slugMatch)) {
    $ywpId = (int) $slugMatch[1];
}

// Fetch default marking scheme from paper or test
$defaultMarks = 2.0;
$defaultNeg = 0.66;
if ($paperId > 0) {
    $pm = $pdo->prepare('SELECT marks_per_question, negative_marks FROM exam_papers WHERE id = ? LIMIT 1');
    $pm->execute([$paperId]);
    $pRow = $pm->fetch();
    if ($pRow) {
        $defaultMarks = (float) $pRow['marks_per_question'];
        $defaultNeg = (float) $pRow['negative_marks'];
    }
}

// Fetch all questions for this paper / test
if ($ywpId > 0) {
    $yMeta = $pdo->prepare('SELECT negative_marks FROM year_wise_papers WHERE id = ? LIMIT 1');
    $yMeta->execute([$ywpId]);
    $yNeg = $yMeta->fetchColumn();
    if ($yNeg !== false) {
        $defaultNeg = (float) $yNeg;
    }
    $qStmt = $pdo->prepare(
        'SELECT id, correct_option, ? AS marks, ? AS negative_marks
         FROM pyq_questions
         WHERE paper_id = ? AND status = "published"
         ORDER BY id ASC'
    );
    $qStmt->execute([$defaultMarks, $defaultNeg, $ywpId]);
} elseif ($paperId > 0) {
    $qStmt = $pdo->prepare(
        'SELECT id, correct_option, marks, negative_marks
         FROM questions
         WHERE paper_id = ?
         ORDER BY COALESCE(question_order, id) ASC, id ASC'
    );
    $qStmt->execute([$paperId]);
} else {
    $qStmt = $pdo->prepare(
        'SELECT q.id, q.correct_option, q.marks, q.negative_marks
         FROM test_questions tq
         JOIN questions q ON q.id = tq.question_id
         WHERE tq.test_id = ?
         ORDER BY tq.sort_order ASC, q.id ASC'
    );
    $qStmt->execute([$testId]);
}
$questions = $qStmt->fetchAll();

$correctCount = 0;
$incorrectCount = 0;
$unattemptedCount = 0;
$totalScore = 0.0;

$pdo->beginTransaction();
try {
    $selStmt = $pdo->prepare('SELECT id FROM student_answers WHERE attempt_id = ? AND question_id = ? LIMIT 1');
    $insStmt = $pdo->prepare(
        'INSERT INTO student_answers (attempt_id, question_id, selected_option, palette_state, is_correct, marks_awarded)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $updStmt = $pdo->prepare(
        'UPDATE student_answers
         SET selected_option = ?, palette_state = ?, is_correct = ?, marks_awarded = ?
         WHERE id = ?'
    );

    foreach ($questions as $q) {
        $qId = (int) $q['id'];
        $correctOpt = strtoupper(trim((string) $q['correct_option']));
        $qMarks = $q['marks'] !== null ? (float) $q['marks'] : $defaultMarks;
        $qNeg = $q['negative_marks'] !== null ? (float) $q['negative_marks'] : $defaultNeg;

        $rawSel = isset($submittedAnswers[$qId]) ? strtoupper(trim((string) $submittedAnswers[$qId])) : '';
        $selectedOpt = in_array($rawSel, ['A', 'B', 'C', 'D'], true) ? $rawSel : null;

        if ($selectedOpt === null) {
            $unattemptedCount++;
            $isCorrect = null;
            $marksAwarded = 0.0;
            $paletteState = 'not_answered';
        } elseif ($selectedOpt === $correctOpt) {
            $correctCount++;
            $isCorrect = 1;
            $marksAwarded = $qMarks;
            $totalScore += $qMarks;
            $paletteState = 'answered';
        } else {
            $incorrectCount++;
            $isCorrect = 0;
            $marksAwarded = -$qNeg;
            $totalScore -= $qNeg;
            $paletteState = 'answered';
        }

        $selStmt->execute([$attemptId, $qId]);
        $existingId = $selStmt->fetchColumn();
        if ($existingId) {
            $updStmt->execute([$selectedOpt, $paletteState, $isCorrect, round($marksAwarded, 2), (int) $existingId]);
        } else {
            $insStmt->execute([$attemptId, $qId, $selectedOpt, $paletteState, $isCorrect, round($marksAwarded, 2)]);
        }
    }

    $totalScore = round($totalScore, 2);
    $attempted = $correctCount + $incorrectCount;
    $accuracyPct = $attempted > 0 ? round(($correctCount / $attempted) * 100, 2) : 0.0;

    // Compute All-India Rank & Percentile among submitted attempts for this test
    $rankStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM test_attempts
         WHERE test_id = ? AND id <> ? AND status IN ("submitted", "auto_submitted") AND score > ?'
    );
    $rankStmt->execute([$testId, $attemptId, $totalScore]);
    $higherCount = (int) $rankStmt->fetchColumn();
    $airRank = $higherCount + 1;

    $totStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM test_attempts WHERE test_id = ? AND id <> ? AND status IN ("submitted", "auto_submitted")'
    );
    $totStmt->execute([$testId, $attemptId]);
    $otherTotal = (int) $totStmt->fetchColumn();
    $totalParticipants = $otherTotal + 1;
    $percentile = $totalParticipants > 1
        ? round((($totalParticipants - $airRank) / ($totalParticipants - 1)) * 100, 2)
        : 100.0;

    $finalStatus = $autoSubmitted ? 'auto_submitted' : 'submitted';
    $updAtt = $pdo->prepare(
        'UPDATE test_attempts
         SET status = ?, submitted_at = NOW(), timer_status = "submitted",
             time_remaining_seconds = ?, score = ?, correct_count = ?,
             incorrect_count = ?, unattempted_count = ?, accuracy_pct = ?,
             percentile = ?, air_rank = ?
         WHERE id = ?'
    );
    $updAtt->execute([
        $finalStatus,
        $timeRemaining,
        $totalScore,
        $correctCount,
        $incorrectCount,
        $unattemptedCount,
        $accuracyPct,
        $percentile,
        $airRank,
        $attemptId,
    ]);

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $_SESSION['portal_error'] = 'Failed to submit exam: ' . $e->getMessage();
    header('Location: student.php');
    exit;
}

unset($_SESSION['exam_csrf']);
header('Location: results.php?attempt_id=' . $attemptId);
exit;
