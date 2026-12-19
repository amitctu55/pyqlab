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

$failRedirect = static function (string $msg): void {
    $_SESSION['qb_flash_error'] = $msg;
    header('Location: pyq-question-bank.php');
    exit;
};

$csrf = (string) ($_POST['csrf_token'] ?? '');
if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
    $failRedirect('Invalid or expired CSRF token.');
}

$examId = (int) ($_POST['exam_id'] ?? 0);
$examYear = (int) ($_POST['exam_year'] ?? date('Y'));
$paperTitle = trim((string) ($_POST['paper_title'] ?? ''));
$durationMinutes = max(10, (int) ($_POST['duration_minutes'] ?? 120));
$positiveMarks = (float) ($_POST['positive_marks'] ?? 2.00);
$negativeMarks = max(0.0, (float) ($_POST['negative_marks'] ?? 0.66));
$isFreeTrial = !empty($_POST['is_free_trial']) ? 1 : 0;
$accessType = $isFreeTrial ? 'free' : 'paid';
$paperStatus = trim((string) ($_POST['paper_status'] ?? 'draft'));

if (!in_array($paperStatus, ['draft', 'pending_review', 'published'], true)) {
    $paperStatus = 'draft';
}
if ($paperStatus === 'published' && !hasAdminPerm($sessionUser, 'questions.publish')) {
    $paperStatus = 'pending_review';
}

if ($examId <= 0 || $paperTitle === '') {
    $failRedirect('Exam Category and Paper Title are required.');
}

if (empty($_FILES['csv_file']) || $_FILES['csv_file']['error'] !== UPLOAD_ERR_OK) {
    $failRedirect('Please upload a valid .csv file.');
}
if ((int) ($_FILES['csv_file']['size'] ?? 0) > 10 * 1024 * 1024) {
    $failRedirect('CSV file must be 10 MB or smaller.');
}

$tmpPath = $_FILES['csv_file']['tmp_name'];
$ext = strtolower(pathinfo((string) ($_FILES['csv_file']['name'] ?? ''), PATHINFO_EXTENSION));
if ($ext !== 'csv') {
    $failRedirect('Only .csv files are supported.');
}
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime = (string) $finfo->file($tmpPath);
if (!in_array($mime, ['text/plain', 'text/csv', 'application/csv', 'application/vnd.ms-excel', 'text/x-comma-separated-values'], true)) {
    $failRedirect('Invalid CSV file format.');
}

// Read file and normalize encoding to UTF-8 so Hindi Devanagari text never corrupts
$rawContent = file_get_contents($tmpPath);
if ($rawContent === false || trim($rawContent) === '') {
    $failRedirect('Uploaded CSV file is empty.');
}
$rawContent = preg_replace('/^\xEF\xBB\xBF/', '', $rawContent) ?? $rawContent;
if (!mb_check_encoding($rawContent, 'UTF-8')) {
    $rawContent = mb_convert_encoding($rawContent, 'UTF-8', 'Windows-1252,ISO-8859-1,UTF-8');
}

$stream = fopen('php://temp', 'r+');
if ($stream === false) {
    $failRedirect('Unable to initialize CSV stream.');
}
fwrite($stream, $rawContent);
rewind($stream);

$headerRow = fgetcsv($stream);
if (!$headerRow || count($headerRow) < 5) {
    fclose($stream);
    $failRedirect('CSV header row is missing or malformed.');
}

$headers = array_map(static fn ($h): string => strtolower(trim((string) $h)), $headerRow);
$expectedCols = [
    'q_no', 'question_type', 'difficulty', 'question_en', 'question_hi',
    'option_a_en', 'option_b_en', 'option_c_en', 'option_d_en',
    'option_a_hi', 'option_b_hi', 'option_c_hi', 'option_d_hi',
    'correct_option', 'explanation_en', 'explanation_hi'
];

$missingHeaders = array_diff(['question_en', 'option_a_en', 'option_b_en', 'option_c_en', 'option_d_en', 'correct_option'], $headers);
if (!empty($missingHeaders)) {
    fclose($stream);
    $failRedirect('CSV is missing required column(s): ' . implode(', ', $missingHeaders));
}

try {
    $pdo->beginTransaction();

    // Step A: Insert ONE parent paper into exam_papers
    $slugBase = preg_replace('/[^a-z0-9]+/i', '-', strtolower($paperTitle));
    $slug = trim((string) $slugBase, '-') . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(2));

    $insPaper = $pdo->prepare(
        'INSERT INTO exam_papers
         (exam_id, sub_course, exam_year, title, slug, duration_minutes, marks_per_question, negative_marks, total_questions, access_type, status, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, ?)'
    );
    $insPaper->execute([
        $examId,
        'General',
        $examYear,
        $paperTitle,
        $slug,
        $durationMinutes,
        $positiveMarks,
        $negativeMarks,
        $accessType,
        $paperStatus,
        (int) $sessionUser['id'],
    ]);
    $paperId = (int) $pdo->lastInsertId();

    $subjectOverrides = [];
    if (!empty($_POST['subject_overrides'])) {
        $decodedOv = json_decode((string) $_POST['subject_overrides'], true);
        if (is_array($decodedOv)) {
            $subjectOverrides = $decodedOv;
        }
    }

    // Preload active 7-subject map
    $subjectIdByName = [];
    foreach ($pdo->query('SELECT id, name FROM subjects WHERE is_active = 1')->fetchAll() as $sr) {
        $subjectIdByName[strtolower(trim((string) $sr['name']))] = (int) $sr['id'];
    }

    // Step B: Insert all bilingual questions linked to paper_id with auto-classified subject_id
    $insQ = $pdo->prepare(
        'INSERT INTO questions
         (exam_id, subject_id, topic_id, paper_id, question_order, exam_year, question_type,
          question_en, question_hi, options_en, options_hi, correct_option,
          explanation_en, explanation_hi, difficulty, marks, negative_marks, status, created_by)
         VALUES (?, ?, NULL, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );

    $lineNumber = 1; // Header is line 1
    $importedCount = 0;

    while (($cols = fgetcsv($stream)) !== false) {
        $lineNumber++;
        if (count($cols) === 1 && trim((string) $cols[0]) === '') {
            continue; // Skip blank trailing lines
        }

        $row = [];
        foreach ($headers as $idx => $colName) {
            if ($colName !== '') {
                $row[$colName] = trim((string) ($cols[$idx] ?? ''));
            }
        }

        $questionEn = $row['question_en'] ?? '';
        $optA = $row['option_a_en'] ?? '';
        $optB = $row['option_b_en'] ?? '';
        $optC = $row['option_c_en'] ?? '';
        $optD = $row['option_d_en'] ?? '';
        $correctOpt = strtoupper($row['correct_option'] ?? '');

        if ($questionEn === '' || $optA === '' || $optB === '' || $optC === '' || $optD === '') {
            throw new RuntimeException("Line {$lineNumber}: Missing required question_en or option_a_en..option_d_en.");
        }
        if (!in_array($correctOpt, ['A', 'B', 'C', 'D'], true)) {
            throw new RuntimeException("Line {$lineNumber}: Invalid correct_option '{$correctOpt}'. Must be A, B, C, or D.");
        }

        $qOrder = !empty($row['q_no']) && ctype_digit($row['q_no']) ? (int) $row['q_no'] : ($importedCount + 1);
        $qType = strtolower($row['question_type'] ?? 'mcq');
        if (!in_array($qType, ['mcq', 'assertion_reason', 'match_following'], true)) {
            $qType = 'mcq';
        }
        $difficulty = strtolower($row['difficulty'] ?? 'medium');
        if (!in_array($difficulty, ['easy', 'medium', 'hard'], true)) {
            $difficulty = 'medium';
        }

        $optsEn = ['A' => $optA, 'B' => $optB, 'C' => $optC, 'D' => $optD];
        $hasHiOpts = ($row['option_a_hi'] ?? '') !== '' || ($row['option_b_hi'] ?? '') !== ''
            || ($row['option_c_hi'] ?? '') !== '' || ($row['option_d_hi'] ?? '') !== '';
        $optsHi = $hasHiOpts ? [
            'A' => $row['option_a_hi'] ?? '',
            'B' => $row['option_b_hi'] ?? '',
            'C' => $row['option_c_hi'] ?? '',
            'D' => $row['option_d_hi'] ?? '',
        ] : null;

        $questionHi = ($row['question_hi'] ?? '') !== '' ? $row['question_hi'] : null;

        // Resolve subject_id: 1) Admin preview override -> 2) CSV subject column -> 3) Auto-classify
        $rowIndexKey = (string) $importedCount;
        $rawSubj = trim((string) ($subjectOverrides[$rowIndexKey] ?? ($row['subject'] ?? '')));
        $normSubj = $rawSubj !== '' ? normalizeCoreSubjectName($rawSubj) : null;
        if ($normSubj === null) {
            $classified = classifyQuestionSubject($questionEn, (string) ($questionHi ?? ''));
            $normSubj = $classified['subject'];
        }
        $subjectId = $subjectIdByName[strtolower($normSubj)] ?? null;

        $insQ->execute([
            $examId,
            $subjectId,
            $paperId,
            $qOrder,
            $examYear,
            $qType,
            $questionEn,
            $questionHi,
            json_encode($optsEn, JSON_UNESCAPED_UNICODE),
            $optsHi ? json_encode($optsHi, JSON_UNESCAPED_UNICODE) : null,
            $correctOpt,
            ($row['explanation_en'] ?? '') !== '' ? $row['explanation_en'] : null,
            ($row['explanation_hi'] ?? '') !== '' ? $row['explanation_hi'] : null,
            $difficulty,
            $positiveMarks,
            $negativeMarks,
            $paperStatus,
            (int) $sessionUser['id'],
        ]);
        $importedCount++;
    }

    fclose($stream);

    if ($importedCount === 0) {
        throw new RuntimeException('CSV contained 0 valid question rows.');
    }

    $pdo->prepare('UPDATE exam_papers SET total_questions = ? WHERE id = ?')->execute([$importedCount, $paperId]);
    $pdo->commit();

    header("Location: test-builder.php?paper_id={$paperId}&imported=1");
    exit;
} catch (Throwable $e) {
    if (is_resource($stream)) {
        fclose($stream);
    }
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $failRedirect('CSV Import Rolled Back — ' . $e->getMessage());
}
