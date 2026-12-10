<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../api/helpers.php';

$sessionUser = requireAdminAuth();
if (!hasAdminPerm($sessionUser, 'questions.create')) {
    http_response_code(403);
    exit('Permission denied.');
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: pyq-question-bank.php');
    exit;
}

$isAjax = (($_POST['ajax'] ?? '') === '1') || str_contains($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json');
$respondError = static function (string $msg, int $code = 422) use ($isAjax): void {
    if ($isAjax) {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['success' => false, 'error' => $msg]);
        exit;
    }
    $_SESSION['qb_flash_error'] = $msg;
    header('Location: pyq-question-bank.php');
    exit;
};

$csrf = (string) ($_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    $respondError('Invalid or expired CSRF token.', 403);
}

$paperId = (int) ($_POST['paper_id'] ?? 0);
$rawExam = trim((string) ($_POST['exam_id'] ?? $_POST['exam_category'] ?? ''));
$examYear = (int) ($_POST['exam_year'] ?? date('Y'));
$paperTitle = trim((string) ($_POST['paper_title'] ?? ''));
$paperStatus = trim((string) ($_POST['paper_status'] ?? 'draft'));
$saveMode = trim((string) ($_POST['save_mode'] ?? 'complete'));
$questions = $_POST['questions'] ?? [];

if (!in_array($paperStatus, ['draft', 'pending_review', 'published'], true)) {
    $paperStatus = 'draft';
}
if ($paperStatus === 'published' && !hasAdminPerm($sessionUser, 'questions.publish')) {
    $paperStatus = 'pending_review';
}

// Resolve exam_id from numeric ID or exam code (UPSC, UPPSC, BPSC, UGC NET)
$examId = 0;
if (ctype_digit($rawExam)) {
    $eStmt = $pdo->prepare('SELECT id FROM exams WHERE id = ? LIMIT 1');
    $eStmt->execute([(int) $rawExam]);
    $examId = (int) ($eStmt->fetchColumn() ?: 0);
} elseif ($rawExam !== '') {
    $normalizedCode = str_replace('_', ' ', strtoupper($rawExam));
    $eStmt = $pdo->prepare('SELECT id FROM exams WHERE UPPER(code) = ? LIMIT 1');
    $eStmt->execute([$normalizedCode]);
    $examId = (int) ($eStmt->fetchColumn() ?: 0);
}

if ($examId <= 0 || $paperTitle === '') {
    $respondError('Exam Category and Paper Title are required.');
}
if (!is_array($questions) || empty($questions)) {
    $respondError('Add at least one question to save.');
}

try {
    $pdo->beginTransaction();

    // Reuse existing paper if paper_id was provided, or create a new parent paper record
    if ($paperId > 0) {
        $checkPaper = $pdo->prepare('SELECT id FROM exam_papers WHERE id = ? LIMIT 1');
        $checkPaper->execute([$paperId]);
        if (!$checkPaper->fetchColumn()) {
            $paperId = 0;
        }
    }

    if ($paperId > 0) {
        $upPaper = $pdo->prepare('UPDATE exam_papers SET exam_id = ?, exam_year = ?, title = ?, status = ? WHERE id = ?');
        $upPaper->execute([$examId, $examYear, $paperTitle, $paperStatus, $paperId]);
    } else {
        $slugBase = preg_replace('/[^a-z0-9]+/i', '-', strtolower($paperTitle));
        $slug = trim((string) $slugBase, '-') . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(2));
        $insPaper = $pdo->prepare(
            'INSERT INTO exam_papers (exam_id, sub_course, exam_year, title, slug, duration_minutes, marks_per_question, negative_marks, total_questions, access_type, status, created_by)
             VALUES (?, ?, ?, ?, ?, 120, 2.00, 0.66, 0, ?, ?, ?)'
        );
        $insPaper->execute([$examId, 'General', $examYear, $paperTitle, $slug, 'paid', $paperStatus, (int) $sessionUser['id']]);
        $paperId = (int) $pdo->lastInsertId();
    }

    $maxOrderStmt = $pdo->prepare('SELECT COALESCE(MAX(question_order), 0) FROM questions WHERE paper_id = ?');
    $maxOrderStmt->execute([$paperId]);
    $nextOrder = ((int) $maxOrderStmt->fetchColumn()) + 1;

    $insQ = $pdo->prepare(
        'INSERT INTO questions
         (exam_id, subject_id, topic_id, paper_id, question_order, exam_year, question_type,
          question_en, question_hi, options_en, options_hi, correct_option,
          explanation_en, explanation_hi, difficulty, marks, negative_marks, status, created_by)
         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 2.00, 0.66, ?, ?)'
    );

    $inserted = 0;
    foreach ($questions as $q) {
        if (!is_array($q)) {
            continue;
        }
        $qEn = trim((string) ($q['question_en'] ?? ''));
        if ($qEn === '') {
            continue;
        }
        $qHi = trim((string) ($q['question_hi'] ?? ''));
        $qType = strtolower(trim((string) ($q['question_type'] ?? 'mcq')));
        if (!in_array($qType, ['mcq', 'assertion_reason', 'match_following'], true)) {
            $qType = 'mcq';
        }
        $difficulty = strtolower(trim((string) ($q['difficulty'] ?? 'medium')));
        if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $difficulty = 'medium';
        }
        $correct = strtoupper(trim((string) ($q['correct_option'] ?? 'A')));
        if (!in_array($correct, ['A', 'B', 'C', 'D'], true)) {
            $correct = 'A';
        }

        $optsEn = [
            'A' => trim((string) ($q['option_a_en'] ?? '')),
            'B' => trim((string) ($q['option_b_en'] ?? '')),
            'C' => trim((string) ($q['option_c_en'] ?? '')),
            'D' => trim((string) ($q['option_d_en'] ?? '')),
        ];
        $hasHi = trim((string) ($q['option_a_hi'] ?? '')) !== ''
            || trim((string) ($q['option_b_hi'] ?? '')) !== ''
            || trim((string) ($q['option_c_hi'] ?? '')) !== ''
            || trim((string) ($q['option_d_hi'] ?? '')) !== '';
        $optsHi = $hasHi ? [
            'A' => trim((string) ($q['option_a_hi'] ?? '')),
            'B' => trim((string) ($q['option_b_hi'] ?? '')),
            'C' => trim((string) ($q['option_c_hi'] ?? '')),
            'D' => trim((string) ($q['option_d_hi'] ?? '')),
        ] : null;

        $expEn = trim((string) ($q['explanation_en'] ?? ''));
        $expHi = trim((string) ($q['explanation_hi'] ?? ''));
        $subjectId = !empty($q['subject_id']) ? (int) $q['subject_id'] : null;
        if (!$subjectId) {
            $autoCls = classifyQuestionSubject($qEn, $qHi);
            $subjectId = resolveCoreSubjectId($pdo, $autoCls['subject']);
        }

        $insQ->execute([
            $examId,
            $subjectId,
            $paperId,
            $nextOrder++,
            $examYear,
            $qType,
            $qEn,
            $qHi !== '' ? $qHi : null,
            json_encode($optsEn, JSON_UNESCAPED_UNICODE),
            $optsHi ? json_encode($optsHi, JSON_UNESCAPED_UNICODE) : null,
            $correct,
            $expEn !== '' ? $expEn : null,
            $expHi !== '' ? $expHi : null,
            $difficulty,
            $paperStatus,
            (int) $sessionUser['id'],
        ]);
        $inserted++;
    }

    if ($inserted === 0) {
        $pdo->rollBack();
        $respondError('Please enter at least one question with Question Stem (EN).');
    }

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM questions WHERE paper_id = ?');
    $cntStmt->execute([$paperId]);
    $totalInPaper = (int) $cntStmt->fetchColumn();
    $pdo->prepare('UPDATE exam_papers SET total_questions = ? WHERE id = ?')->execute([$totalInPaper, $paperId]);

    $pdo->commit();

    if ($isAjax) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode([
            'success' => true,
            'paper_id' => $paperId,
            'paper_title' => $paperTitle,
            'inserted' => $inserted,
            'total_in_paper' => $totalInPaper,
            'next_question_number' => $totalInPaper + 1,
            'save_mode' => $saveMode,
        ]);
        exit;
    }

    $_SESSION['qb_flash_success'] = "Saved {$inserted} question(s) to {$paperTitle} (Total: {$totalInPaper}).";
    header('Location: pyq-question-bank.php?paper_id=' . $paperId);
    exit;
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $respondError('Failed to save paper questions: ' . $e->getMessage(), 500);
}
