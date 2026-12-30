<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/check_access.php';
require_once __DIR__ . '/includes/student_access.php';

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

// Inline AJAX auto-save progress endpoint (?ajax_save=1)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax_save'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if ($userId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Session expired.']);
        exit;
    }
    $body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $csrfSent = (string) ($body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $csrfSess = (string) ($_SESSION['exam_csrf'] ?? '');
    if ($csrfSess === '' || $csrfSent === '' || !hash_equals($csrfSess, $csrfSent)) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
        exit;
    }
    $attId = (int) ($body['attempt_id'] ?? 0);
    $remSec = max(0, (int) ($body['time_remaining_seconds'] ?? 0));
    $answers = is_array($body['answers'] ?? null) ? $body['answers'] : [];

    if ($attId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid attempt_id.']);
        exit;
    }

    try {
        $chk = $pdo->prepare('SELECT id, status FROM test_attempts WHERE id = ? AND user_id = ? LIMIT 1');
        $chk->execute([$attId, $userId]);
        $att = $chk->fetch();
        if (!$att || $att['status'] !== 'in_progress') {
            echo json_encode(['success' => false, 'error' => 'Attempt already closed.']);
            exit;
        }

        $pdo->prepare('UPDATE test_attempts SET time_remaining_seconds = ?, last_tick_at = NOW() WHERE id = ?')
            ->execute([$remSec, $attId]);

        $selStmt = $pdo->prepare('SELECT id FROM student_answers WHERE attempt_id = ? AND question_id = ? LIMIT 1');
        $insStmt = $pdo->prepare('INSERT INTO student_answers (attempt_id, question_id, selected_option, palette_state) VALUES (?, ?, ?, ?)');
        $updStmt = $pdo->prepare('UPDATE student_answers SET selected_option = ?, palette_state = ? WHERE id = ?');

        foreach ($answers as $qIdRaw => $optRaw) {
            $qId = (int) $qIdRaw;
            if ($qId <= 0) {
                continue;
            }
            $opt = strtoupper(trim((string) $optRaw));
            $optVal = in_array($opt, ['A', 'B', 'C', 'D'], true) ? $opt : null;
            $palState = $optVal !== null ? 'answered' : 'not_answered';

            $selStmt->execute([$attId, $qId]);
            $existingId = $selStmt->fetchColumn();
            if ($existingId) {
                $updStmt->execute([$optVal, $palState, (int) $existingId]);
            } else {
                $insStmt->execute([$attId, $qId, $optVal, $palState]);
            }
        }

        echo json_encode(['success' => true]);
    } catch (Throwable $e) {
        error_log('exam-simulator ajax_save error: ' . $e->getMessage());
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save progress.']);
    }
    exit;
}

if ($userId <= 0) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'student.php';
    header('Location: login.php');
    exit;
}

$uStmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.preferred_lang, COALESCE(r.slug, "student") AS role_slug
     FROM users u
     LEFT JOIN roles r ON r.id = u.role_id
     WHERE u.id = ? LIMIT 1'
);
$uStmt->execute([$userId]);
$authUser = $uStmt->fetch();
if (!$authUser) {
    header('Location: login.php');
    exit;
}
$roleSlug = (string) ($authUser['role_slug'] ?? 'student');
$isStaff = $roleSlug !== 'student';

$ywpId = !empty($_GET['ywp_id']) ? (int) $_GET['ywp_id'] : 0;
$paperId = !empty($_GET['paper_id']) ? (int) $_GET['paper_id'] : 0;
$testId = ($ywpId > 0 || $paperId > 0)
    ? (!empty($_GET['test_id']) ? (int) $_GET['test_id'] : 0)
    : (!empty($_GET['test_id']) ? (int) $_GET['test_id'] : 1);

// Fetch paper / test metadata
$ywp = null;
$paper = null;
$test = null;
$examId = 0;
$examCode = 'EXAM';
$paperTitle = 'PYQLAB Exam Paper';
$durationMinutes = 120;
$defaultMarks = 2.00;
$defaultNegMarks = 0.66;
$isFreeTrial = false;

if ($ywpId > 0) {
    $yStmt = $pdo->prepare(
        'SELECT ywp.*, ec.exam_code, ec.exam_name, se.sub_exam_code, se.access_type AS sub_access_type
         FROM year_wise_papers ywp
         JOIN exam_categories ec ON ec.id = ywp.exam_category_id
         JOIN sub_exams se ON se.id = ywp.sub_exam_id
         WHERE ywp.id = ? LIMIT 1'
    );
    $yStmt->execute([$ywpId]);
    $ywp = $yStmt->fetch();
    if (!$ywp || (!$isStaff && ($ywp['status'] !== 'published' || (int) ($ywp['is_live'] ?? 0) !== 1))) {
        $_SESSION['portal_error'] = 'Test paper not found or not live yet.';
        header('Location: student.php');
        exit;
    }
    $examCode = (string) $ywp['exam_code'];
    $paperTitle = (string) $ywp['paper_title'];
    $durationMinutes = max(1, (int) $ywp['duration_mins']);
    $defaultNegMarks = (float) $ywp['negative_marks'];
    $isFreeTrial = ((int) $ywp['is_free_trial'] === 1) || ($ywp['sub_access_type'] === 'free');

    // Resolve legacy exam_id & tests row for attempt tracking
    $exStmt = $pdo->prepare('SELECT id FROM exams WHERE REPLACE(UPPER(code), "_", " ") = REPLACE(UPPER(?), "_", " ") LIMIT 1');
    $exStmt->execute([$examCode]);
    $examId = (int) ($exStmt->fetchColumn() ?: 0);
    if ($examId <= 0) {
        $exFallback = $pdo->query('SELECT id FROM exams ORDER BY id ASC LIMIT 1')->fetchColumn();
        if ($exFallback) {
            $examId = (int) $exFallback;
        } else {
            $pdo->prepare('INSERT INTO exams (name, code) VALUES (?, ?)')
                ->execute([(string) ($ywp['exam_name'] ?: $examCode), $examCode]);
            $examId = (int) $pdo->lastInsertId();
        }
    }

    $ywpSlug = 'ywp-' . $ywpId;
    $tLook = $pdo->prepare('SELECT id FROM tests WHERE slug = ? LIMIT 1');
    $tLook->execute([$ywpSlug]);
    $testId = (int) ($tLook->fetchColumn() ?: 0);
    if ($testId <= 0) {
        $pdo->prepare(
            'INSERT INTO tests (title, slug, test_type, exam_id, exam_year, duration_minutes, total_marks, negative_marking_ratio, access_type, status, created_by)
             VALUES (?, ?, "year_wise", ?, ?, ?, ?, 0.333, ?, "published", ?)'
        )->execute([
            $paperTitle, $ywpSlug, $examId, (int) $ywp['paper_year'], $durationMinutes,
            (float) $ywp['total_marks'], $isFreeTrial ? 'free' : 'paid', $userId
        ]);
        $testId = (int) $pdo->lastInsertId();
    }
} elseif ($paperId > 0) {
    $pStmt = $pdo->prepare(
        'SELECT ep.*, e.code AS exam_code, e.name AS exam_name
         FROM exam_papers ep
         JOIN exams e ON e.id = ep.exam_id
         WHERE ep.id = ? LIMIT 1'
    );
    $pStmt->execute([$paperId]);
    $paper = $pStmt->fetch();
    if (!$paper || (!$isStaff && $paper['status'] !== 'published')) {
        $_SESSION['portal_error'] = 'Test paper not found or not published.';
        header('Location: student.php');
        exit;
    }
    $examId = (int) $paper['exam_id'];
    $examCode = (string) $paper['exam_code'];
    $paperTitle = (string) $paper['title'];
    $durationMinutes = max(1, (int) $paper['duration_minutes']);
    $defaultMarks = (float) $paper['marks_per_question'];
    $defaultNegMarks = (float) $paper['negative_marks'];
    $isFreeTrial = ($paper['access_type'] ?? '') === 'free';
    $testId = (int) ($paper['test_id'] ?? 0);
} else {
    $statusClause = $isStaff ? '' : ' AND t.status = "published"';
    $tStmt = $pdo->prepare(
        "SELECT t.*, e.code AS exam_code, e.name AS exam_name
         FROM tests t
         JOIN exams e ON e.id = t.exam_id
         WHERE t.id = ?{$statusClause} LIMIT 1"
    );
    $tStmt->execute([$testId]);
    $test = $tStmt->fetch();
    if (!$test) {
        $_SESSION['portal_error'] = 'Test not found or not published.';
        header('Location: student.php');
        exit;
    }
    $examId = (int) $test['exam_id'];
    $examCode = (string) $test['exam_code'];
    $paperTitle = (string) $test['title'];
    $durationMinutes = max(1, (int) $test['duration_minutes']);
    $isFreeTrial = ($test['access_type'] ?? '') === 'free';
}

// 1. Access Control Guard via includes/student_access.php
if (!$isStaff && !$isFreeTrial) {
    $access = hasStudentTestAccess($pdo, $userId, $testId, $ywpId, $paperId);
    if (!$access['allowed']) {
        $subExam = $access['sub_exam'] ?? null;
        if (!isset($_SESSION['cart']) || !is_array($_SESSION['cart'])) {
            $_SESSION['cart'] = [];
        }
        if ($subExam && !empty($subExam['course_id'])) {
            $cId = (int) $subExam['course_id'];
            $cartKey = 'course:' . $cId;
            if (!isset($_SESSION['cart'][$cartKey])) {
                $_SESSION['cart'][$cartKey] = [
                    'item_type' => 'course',
                    'item_id' => $cId,
                    'item_title' => (string) ($subExam['title'] ?? ($examCode . ' PYQ Course')),
                    'unit_price' => (float) ($subExam['selling_price'] ?? 499.00),
                ];
                $sessId = session_id();
                if ($sessId !== '') {
                    try {
                        $pdo->prepare('INSERT IGNORE INTO cart (session_id, item_type, item_id, item_title, unit_price) VALUES (?, "course", ?, ?, ?)')
                            ->execute([$sessId, $cId, $_SESSION['cart'][$cartKey]['item_title'], $_SESSION['cart'][$cartKey]['unit_price']]);
                    } catch (Throwable) {}
                }
            }
        }
        $fromParam = $ywpId > 0 ? ('from_ywp=' . $ywpId) : ($paperId > 0 ? ('from_paper=' . $paperId) : ('from_test=' . $testId));
        header('Location: cart.php?added=1&' . $fromParam);
        exit;
    }
}

// Ensure a linked `tests` row exists so `test_attempts` & `results.php` always work cleanly
if ($paperId > 0 && $testId <= 0) {
    $slug = 'paper-' . $paperId . '-' . preg_replace('/[^a-z0-9]+/i', '-', strtolower($paperTitle));
    $slug = trim((string) $slug, '-');
    $negRatio = $defaultMarks > 0 ? round($defaultNegMarks / $defaultMarks, 3) : 0.333;
    $totalMarks = (float) ($paper['total_questions'] ?? 0) * $defaultMarks;

    $insTest = $pdo->prepare(
        'INSERT INTO tests (title, slug, test_type, exam_id, exam_year, duration_minutes, total_marks, negative_marking_ratio, access_type, status, created_by)
         VALUES (?, ?, "year_wise", ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $insTest->execute([
        $paperTitle,
        substr($slug, 0, 150) . '-' . bin2hex(random_bytes(2)),
        $examId,
        (int) $paper['exam_year'],
        $durationMinutes,
        $totalMarks,
        $negRatio,
        $isFreeTrial ? 'free' : 'paid',
        $paper['status'] === 'published' ? 'published' : 'draft',
        $userId,
    ]);
    $testId = (int) $pdo->lastInsertId();
    $pdo->prepare('UPDATE exam_papers SET test_id = ? WHERE id = ?')->execute([$testId, $paperId]);
}

if ($paperId > 0 && $testId > 0) {
    $pdo->prepare(
        'INSERT IGNORE INTO test_questions (test_id, question_id, sort_order)
         SELECT ?, q.id, COALESCE(q.question_order, q.id)
         FROM questions q
         WHERE q.paper_id = ?
         ORDER BY q.question_order ASC, q.id ASC'
    )->execute([$testId, $paperId]);
}

// Fetch all questions ordered by question_number / question_order ASC
if ($ywpId > 0) {
    $pqCols = [];
    try {
        foreach ($pdo->query('SHOW COLUMNS FROM pyq_questions')->fetchAll(PDO::FETCH_COLUMN) as $colName) {
            $pqCols[(string) $colName] = true;
        }
    } catch (Throwable) {}

    $selQImg = isset($pqCols['question_image'])
        ? 'COALESCE(NULLIF(pq.question_image, ""), pq.image_path) AS question_image'
        : 'pq.image_path AS question_image';
    if (isset($pqCols['image_hi']) && isset($pqCols['question_image_hi'])) {
        $selImgHi = 'COALESCE(NULLIF(pq.image_hi, ""), pq.question_image_hi) AS image_hi';
    } elseif (isset($pqCols['image_hi'])) {
        $selImgHi = 'pq.image_hi';
    } elseif (isset($pqCols['question_image_hi'])) {
        $selImgHi = 'pq.question_image_hi AS image_hi';
    } else {
        $selImgHi = 'NULL AS image_hi';
    }
    $selOptImgs = isset($pqCols['option_a_image'], $pqCols['option_b_image'], $pqCols['option_c_image'], $pqCols['option_d_image'], $pqCols['has_image_options'])
        ? 'pq.option_a_image, pq.option_b_image, pq.option_c_image, pq.option_d_image, pq.has_image_options'
        : 'NULL AS option_a_image, NULL AS option_b_image, NULL AS option_c_image, NULL AS option_d_image, 0 AS has_image_options';

    $qStmt = $pdo->prepare(
        "SELECT pq.id, pq.question_number AS question_order, ? AS exam_year, pq.question_type,
                pq.passage_id, pq.passage_en, pq.passage_hi,
                {$selQImg},
                pq.image_path, {$selImgHi}, pq.image_alt,
                {$selOptImgs},
                pq.question_en, pq.question_hi, pq.options_json,
                COALESCE(pq.marks, ?) AS marks, COALESCE(pq.negative_marks, ?) AS negative_marks, pq.subject_name
         FROM pyq_questions pq
         WHERE pq.paper_id = ? AND pq.status = \"published\"
         ORDER BY CAST(pq.question_number AS UNSIGNED) ASC, pq.id ASC"
    );
    $qStmt->execute([(int) $ywp['paper_year'], $defaultMarks, $defaultNegMarks, $ywpId]);
    $questions = $qStmt->fetchAll();
    foreach ($questions as &$qRow) {
        $opts = json_decode((string) ($qRow['options_json'] ?? '{}'), true) ?: [];
        $qRow['options_en'] = json_encode($opts['en'] ?? $opts, JSON_UNESCAPED_UNICODE);
        $qRow['options_hi'] = !empty($opts['hi']) ? json_encode($opts['hi'], JSON_UNESCAPED_UNICODE) : null;
    }
    unset($qRow);
} elseif ($paperId > 0) {
    $qStmt = $pdo->prepare(
        'SELECT q.id, q.question_order, q.exam_year, q.question_type, q.question_en, q.question_hi,
                q.options_en, q.options_hi, q.marks, q.negative_marks,
                COALESCE(s.name, "General") AS subject_name
         FROM questions q
         LEFT JOIN subjects s ON s.id = q.subject_id
         WHERE q.paper_id = ?
         ORDER BY COALESCE(q.question_order, q.id) ASC, q.id ASC'
    );
    $qStmt->execute([$paperId]);
    $questions = $qStmt->fetchAll();
} else {
    $qStmt = $pdo->prepare(
        'SELECT q.id, tq.sort_order AS question_order, q.exam_year, q.question_type, q.question_en, q.question_hi,
                q.options_en, q.options_hi, q.marks, q.negative_marks,
                COALESCE(s.name, "General") AS subject_name
         FROM test_questions tq
         JOIN questions q ON q.id = tq.question_id
         LEFT JOIN subjects s ON s.id = q.subject_id
         WHERE tq.test_id = ?
         ORDER BY tq.sort_order ASC, q.id ASC'
    );
    $qStmt->execute([$testId]);
    $questions = $qStmt->fetchAll();
}

if (empty($questions)) {
    $_SESSION['portal_error'] = 'This paper has not been uploaded yet.';
    $backUrl = !empty($ywp['sub_exam_id'])
        ? ('course_papers.php?sub_exam_id=' . (int) $ywp['sub_exam_id'])
        : 'course_papers.php';
    header('Location: ' . $backUrl);
    exit;
}

// Fetch or create in-progress attempt
$aStmt = $pdo->prepare(
    'SELECT *, TIMESTAMPDIFF(SECOND, last_tick_at, NOW()) AS elapsed_since_tick
     FROM test_attempts
     WHERE test_id = ? AND user_id = ? AND status = "in_progress"
     ORDER BY id DESC LIMIT 1'
);
$aStmt->execute([$testId, $userId]);
$attempt = $aStmt->fetch();

if (!$attempt) {
    // Allow students to start a fresh re-attempt while preserving prior submitted attempts in history
    $durationSec = $durationMinutes * 60;
    $insAtt = $pdo->prepare(
        'INSERT INTO test_attempts (test_id, paper_id, user_id, status, language, time_remaining_seconds, timer_status, last_tick_at)
         VALUES (?, ?, ?, "in_progress", ?, ?, "running", NOW())'
    );
    $insAtt->execute([
        $testId,
        $paperId > 0 ? $paperId : null,
        $userId,
        ($authUser['preferred_lang'] ?? 'en') === 'hi' ? 'hi' : 'en',
        $durationSec,
    ]);
    $attemptId = (int) $pdo->lastInsertId();
    $remainingSeconds = $durationSec;
} else {
    $attemptId = (int) $attempt['id'];
    $elapsed = ($attempt['last_tick_at'] !== null && $attempt['elapsed_since_tick'] !== null)
        ? max(0, (int) $attempt['elapsed_since_tick'])
        : 0;
    $remainingSeconds = max(60, (int) $attempt['time_remaining_seconds'] - $elapsed);
    $pdo->prepare('UPDATE test_attempts SET time_remaining_seconds = ?, last_tick_at = NOW() WHERE id = ?')
        ->execute([$remainingSeconds, $attemptId]);
}

// Load saved answers for this attempt
$savedAnswers = [];
$saStmt = $pdo->prepare('SELECT question_id, selected_option FROM student_answers WHERE attempt_id = ?');
$saStmt->execute([$attemptId]);
foreach ($saStmt->fetchAll() as $sa) {
    if (!empty($sa['selected_option'])) {
        $savedAnswers[(int) $sa['question_id']] = strtoupper((string) $sa['selected_option']);
    }
}

// Load bookmarked question IDs
$bookmarkedIds = [];
try {
    $bmStmt = $pdo->prepare('SELECT question_id FROM student_bookmarks WHERE user_id = ?');
    $bmStmt->execute([$userId]);
    foreach ($bmStmt->fetchAll(PDO::FETCH_COLUMN) as $bQid) {
        $bookmarkedIds[(int) $bQid] = true;
    }
} catch (Throwable) {}

if (empty($_SESSION['exam_csrf'])) {
    $_SESSION['exam_csrf'] = bin2hex(random_bytes(16));
}
$examCsrf = $_SESSION['exam_csrf'];
$totalQuestions = count($questions);
$initialAnswered = count($savedAnswers);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($paperTitle, ENT_QUOTES, 'UTF-8') ?> — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    .question-card { scroll-margin-top: 5.5rem; }
    .qimg-wrap { border: 1px solid #E2E8F0; border-radius: 12px; background: #F8FAFC; padding: 10px 12px; }
    .qimg-toolbar { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 8px; margin-bottom: 8px; }
    .qimg-controls { display: inline-flex; align-items: center; gap: 4px; background: #FFFFFF; border: 1px solid #CBD5E1; border-radius: 10px; padding: 3px; }
    .qimg-btn { min-width: 32px; height: 30px; padding: 0 8px; border-radius: 7px; font-size: 11px; font-weight: 800; color: #0F3D2E; background: #F1F5F9; transition: background 150ms ease, color 150ms ease; cursor: pointer; }
    .qimg-btn:hover:not(:disabled) { background: #0F3D2E; color: #FFFFFF; }
    .qimg-btn:disabled { opacity: 0.4; cursor: not-allowed; }
    .qimg-pct { min-width: 44px; text-align: center; font-size: 11px; font-weight: 800; color: #334155; font-variant-numeric: tabular-nums; }
    .qimg-scroll { overflow: auto; max-width: 100%; max-height: 26rem; border-radius: 8px; background: #FFFFFF; border: 1px solid #E2E8F0; padding: 8px; text-align: center; -webkit-overflow-scrolling: touch; }
    .qimg-img { display: inline-block; max-width: 100%; max-height: 20rem; width: auto; height: auto; object-fit: contain; border-radius: 6px; cursor: zoom-in; transition: width 120ms ease; }
    .qimg-bilingual-grid { display: grid; grid-template-columns: 1fr; gap: 12px; }
    .qimg-bilingual-grid.is-both-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); }
    @media (max-width: 640px) {
      .qimg-bilingual-grid.is-both-grid { grid-template-columns: 1fr; }
    }
    .opt-img-thumb { max-width: 100%; height: auto; max-height: 11rem; object-fit: contain; border-radius: 8px; border: 1px solid #E2E8F0; background: #FFFFFF; cursor: zoom-in; }
    .img-fallback-box { display: inline-flex; align-items: center; gap: 6px; padding: 8px 12px; border-radius: 8px; border: 1px dashed #CBD5E1; background: #F8FAFC; color: #64748B; font-size: 11px; font-weight: 600; }
    .lb-stage { position: relative; overflow: hidden; width: 100%; height: 74vh; background: #0F172A; border-radius: 12px; display: flex; align-items: center; justify-content: center; touch-action: none; }
    .lb-stage.is-pannable { cursor: grab; }
    .lb-stage.is-panning { cursor: grabbing; }
    .lb-img { max-width: 95%; max-height: 95%; object-fit: contain; transform-origin: center center; user-select: none; -webkit-user-drag: none; transition: transform 80ms ease-out; }
    .lb-stage.is-panning .lb-img { transition: none; }
  </style>
</head>
<body class="bg-slate-50 text-slate-900 antialiased min-h-screen flex flex-col">

  <!-- Sticky Top Exam Header (Always Visible While Scrolling) -->
  <header class="bg-[#0F3D2E] text-white sticky top-0 z-40 shadow-md border-b border-emerald-900">
    <div class="max-w-7xl mx-auto px-3 sm:px-6 h-16 flex items-center justify-between gap-3">
      <!-- Left: Save & Exit + Exam Badge + Title -->
      <div class="flex items-center gap-2.5 sm:gap-3 min-w-0">
        <a href="student.php" onclick="saveProgressNow()"
           class="shrink-0 px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-xs font-bold transition">
          &larr; Save &amp; Exit
        </a>
        <span class="hidden sm:inline-block shrink-0 px-2 py-0.5 rounded bg-[#F97316] text-white text-[11px] font-extrabold uppercase">
          <?= htmlspecialchars($examCode, ENT_QUOTES, 'UTF-8') ?>
        </span>
        <h1 class="font-bold text-xs sm:text-sm truncate max-w-[160px] sm:max-w-xs lg:max-w-md" title="<?= htmlspecialchars($paperTitle, ENT_QUOTES, 'UTF-8') ?>">
          <?= htmlspecialchars($paperTitle, ENT_QUOTES, 'UTF-8') ?>
        </h1>
      </div>

      <!-- Center: Live Countdown Timer + Pause/Resume + Progress Pill -->
      <div class="flex items-center gap-2 shrink-0">
        <div id="liveTimer" class="bg-slate-950/70 border border-emerald-700/60 px-3 py-1.5 rounded-xl font-mono text-xs sm:text-sm font-extrabold text-amber-300">
          --:--
        </div>
        <button type="button" id="pauseTimerBtn" onclick="togglePauseTimer()"
                class="px-3 py-1.5 rounded-xl bg-white/15 hover:bg-white/25 border border-white/20 text-xs font-extrabold text-white transition">
          ⏸ Pause
        </button>
        <div class="hidden md:flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-white/10 text-xs font-bold">
          <span>Answered:</span>
          <span id="hdrAnsweredCount" class="text-emerald-300 font-extrabold"><?= $initialAnswered ?></span>
          <span>/ <?= $totalQuestions ?></span>
        </div>
      </div>

      <!-- Right: Bilingual Language Switcher -->
      <div class="flex items-center bg-slate-900/60 rounded-xl p-0.5 border border-emerald-800 text-[11px] font-bold shrink-0">
        <button type="button" onclick="setPaperLang('en')" id="langBtnEn" class="px-2.5 py-1 rounded-lg bg-[#F97316] text-white transition">English</button>
        <button type="button" onclick="setPaperLang('hi')" id="langBtnHi" class="px-2.5 py-1 rounded-lg text-emerald-100 hover:text-white transition">हिंदी</button>
        <button type="button" onclick="setPaperLang('both')" id="langBtnBoth" class="hidden sm:inline-block px-2.5 py-1 rounded-lg text-emerald-100 hover:text-white transition">Both</button>
      </div>
    </div>
  </header>

  <!-- Progress Sub-Header Bar -->
  <div class="bg-white border-b border-slate-200 px-4 py-2.5 sticky top-16 z-20">
    <div class="max-w-5xl mx-auto flex items-center justify-between">
      <span class="text-xs font-bold text-slate-700">
        Progress: <span id="mobAnsweredCount" class="text-[#0F3D2E] font-extrabold"><?= $initialAnswered ?></span> / <?= $totalQuestions ?> Answered
      </span>
      <span class="text-[11px] font-semibold text-slate-500">Scrollable Bilingual Exam Mode</span>
    </div>
  </div>

  <!-- Main Scrollable Paper -->
  <div class="max-w-5xl w-full mx-auto px-3 sm:px-6 py-6 flex-1">

    <!-- Continuous Scrollable Question Paper Form -->
    <main class="space-y-5">
      <div id="draftNotice" class="hidden bg-emerald-50 border border-emerald-200 text-emerald-800 rounded-2xl px-4 py-2.5 text-xs font-semibold flex items-center justify-between">
        <span>Draft progress auto-saved.</span>
        <span id="draftTime" class="text-[11px] text-emerald-600"></span>
      </div>

      <form id="examForm" method="POST" action="submit_exam.php" class="space-y-5">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($examCsrf, ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="attempt_id" value="<?= $attemptId ?>">
        <input type="hidden" name="ywp_id" value="<?= $ywpId ?>">
        <input type="hidden" name="paper_id" value="<?= $paperId ?>">
        <input type="hidden" name="test_id" value="<?= $testId ?>">
        <input type="hidden" name="auto_submitted" id="autoSubmittedInput" value="0">
        <input type="hidden" name="time_remaining_seconds" id="timeRemainingInput" value="<?= $remainingSeconds ?>">

        <?php
          $isLabelOnlyOpt = static function (string $txt, string $key): bool {
              $t = strtolower(trim($txt));
              $k = strtolower($key);
              return $t === '' || $t === $k || $t === "({$k})" || $t === "{$k}." || $t === "option {$k}";
          };
          foreach ($questions as $idx => $q):
          $qNum = $idx + 1;
          $qId = (int) $q['id'];
          $qMarks = (float) ($q['marks'] ?? $defaultMarks);
          $qNeg = (float) ($q['negative_marks'] ?? $defaultNegMarks);
          $optsEn = json_decode((string) ($q['options_en'] ?? '{}'), true) ?: [];
          $optsHi = json_decode((string) ($q['options_hi'] ?? '{}'), true) ?: [];
          $savedOpt = $savedAnswers[$qId] ?? '';
          $isBookmarked = !empty($bookmarkedIds[$qId]);
          $qImage = trim((string) ($q['question_image'] ?? $q['image_path'] ?? ''));
          $qImageHi = trim((string) ($q['image_hi'] ?? ''));
          $optImages = [
              'A' => trim((string) ($q['option_a_image'] ?? '')),
              'B' => trim((string) ($q['option_b_image'] ?? '')),
              'C' => trim((string) ($q['option_c_image'] ?? '')),
              'D' => trim((string) ($q['option_d_image'] ?? '')),
          ];
          $hasAnyOptImg = ($optImages['A'] !== '' || $optImages['B'] !== '' || $optImages['C'] !== '' || $optImages['D'] !== '');
          $hasImgOptsFlag = !empty($q['has_image_options']) || $hasAnyOptImg;
          $allTextEmptyOrLabel = true;
          foreach (['A', 'B', 'C', 'D'] as $ok) {
              if (!$isLabelOnlyOpt((string) ($optsEn[$ok] ?? ''), $ok) || !$isLabelOnlyOpt((string) ($optsHi[$ok] ?? ''), $ok)) {
                  $allTextEmptyOrLabel = false;
                  break;
              }
          }
          $isImageOnlyOptions = $hasImgOptsFlag && $hasAnyOptImg && $allTextEmptyOrLabel;
        ?>
          <article id="q-card-<?= $qNum ?>" data-qnum="<?= $qNum ?>" data-qid="<?= $qId ?>"
                   class="question-card bg-white rounded-2xl border border-slate-200 shadow-xs p-5 sm:p-6 space-y-4">
            <!-- Question Meta Bar -->
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-slate-100">
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-1 rounded-lg bg-[#0F3D2E] text-white text-xs font-extrabold">Q<?= $qNum ?></span>
                <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 text-[11px] font-bold">
                  <?= htmlspecialchars((string) $q['subject_name'], ENT_QUOTES, 'UTF-8') ?> • <?= (int) $q['exam_year'] ?>
                </span>
                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 border border-emerald-200 text-[11px] font-bold">
                  +<?= number_format($qMarks, 2) ?> / -<?= number_format($qNeg, 2) ?>
                </span>
              </div>
              <div class="flex items-center gap-3">
                <button type="button" onclick="clearQuestion(<?= $qId ?>, <?= $qNum ?>)"
                        class="text-xs font-semibold text-slate-500 hover:text-red-600 underline transition">
                  Clear Selection
                </button>
                <button type="button" onclick="toggleBookmark(<?= $qId ?>, this)"
                        title="Bookmark Question"
                        class="px-2.5 py-1 rounded-lg border text-xs font-bold transition <?= $isBookmarked ? 'bg-amber-50 border-amber-300 text-amber-700' : 'bg-slate-50 border-slate-200 text-slate-500 hover:text-amber-600' ?>">
                  <?= $isBookmarked ? '★ Saved' : '☆ Save' ?>
                </button>
              </div>
            </div>

            <?php if (!empty($q['passage_en']) || !empty($q['passage_hi'])): ?>
              <div class="rounded-xl border border-emerald-200 bg-emerald-50/40 p-4 space-y-2">
                <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#0F3D2E]">
                  Comprehension Passage <?= !empty($q['passage_id']) ? '(' . htmlspecialchars((string) $q['passage_id'], ENT_QUOTES, 'UTF-8') . ')' : '' ?>
                </div>
                <?php if (!empty($q['passage_en'])): ?>
                  <div class="q-en text-xs sm:text-sm leading-relaxed text-slate-800 whitespace-pre-line">
                    <?= htmlspecialchars((string) $q['passage_en'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($q['passage_hi'])): ?>
                  <div class="q-hi hidden text-xs sm:text-sm leading-relaxed text-slate-800 whitespace-pre-line">
                    <?= htmlspecialchars((string) $q['passage_hi'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Bilingual Question Stem -->
            <div class="space-y-2">
              <div class="q-en text-sm sm:text-[15.5px] leading-relaxed font-semibold text-slate-900 whitespace-pre-line">
                <?= htmlspecialchars((string) $q['question_en'], ENT_QUOTES, 'UTF-8') ?>
              </div>
              <div class="q-hi hidden text-sm sm:text-[15.5px] leading-relaxed font-semibold text-slate-800 whitespace-pre-line bg-amber-50/40 rounded-xl p-3 border border-amber-100">
                <?= !empty($q['question_hi'])
                    ? htmlspecialchars((string) $q['question_hi'], ENT_QUOTES, 'UTF-8')
                    : '<span class="text-xs text-slate-400 italic">Hindi translation not available for this question.</span>' ?>
              </div>
            </div>

            <?php if ($qImage !== '' || $qImageHi !== ''):
              $hasBothImgs = ($qImage !== '' && $qImageHi !== '');
              $imgAltText = !empty($q['image_alt']) ? (string) $q['image_alt'] : 'Question Figure / Diagram';
              $lbOptsJson = htmlspecialchars(json_encode([
                  'enSrc' => $qImage,
                  'hiSrc' => $qImageHi,
                  'alt' => $imgAltText,
              ], JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
            ?>
              <div class="qimg-bilingual-grid" data-has-both="<?= $hasBothImgs ? '1' : '0' ?>">
                <?php if ($qImage !== ''): ?>
                  <div class="qimg-wrap <?= $qImageHi !== '' ? 'q-en' : '' ?>" data-qimg-id="<?= $qId ?>" data-zoom="100">
                    <div class="qimg-toolbar">
                      <div class="flex items-center gap-1.5 min-w-0 max-w-full sm:max-w-[55%]">
                        <span class="shrink-0 px-1.5 py-0.5 rounded bg-emerald-100 text-[#0F3D2E] text-[10px] font-extrabold">EN</span>
                        <span class="text-[11px] font-semibold text-slate-600 truncate">
                          <?= htmlspecialchars($imgAltText, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </div>
                      <div class="qimg-controls">
                        <button type="button" class="qimg-btn qimg-zout" onclick="stepInlineZoom(<?= $qId ?>, -25)" title="Zoom Out (Z-)">Z-</button>
                        <span class="qimg-pct" id="qimg-pct-<?= $qId ?>">100%</span>
                        <button type="button" class="qimg-btn qimg-zin" onclick="stepInlineZoom(<?= $qId ?>, 25)" title="Zoom In (Z+)">Z+</button>
                        <button type="button" class="qimg-btn" onclick="resetInlineZoom(<?= $qId ?>)" title="Reset to 100%">Reset</button>
                        <button type="button" class="qimg-btn" onclick="openImageLightbox('<?= htmlspecialchars($qImage, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($imgAltText, ENT_QUOTES, 'UTF-8') ?>', Object.assign(<?= $lbOptsJson ?>, { lang: 'en' }))" title="Full-Screen Lightbox">&#x2922;</button>
                      </div>
                    </div>
                    <div class="qimg-scroll">
                      <img id="qimg-el-<?= $qId ?>"
                           src="<?= htmlspecialchars($qImage, ENT_QUOTES, 'UTF-8') ?>"
                           alt="<?= htmlspecialchars($imgAltText, ENT_QUOTES, 'UTF-8') ?>"
                           loading="lazy"
                           onerror="handleBrokenQuestionImg(this, 'English question diagram could not be loaded.')"
                           onclick="openImageLightbox(this.src, this.alt, Object.assign(<?= $lbOptsJson ?>, { lang: 'en' }))"
                           class="qimg-img">
                    </div>
                  </div>
                <?php endif; ?>
                <?php if ($qImageHi !== ''): ?>
                  <div class="qimg-wrap <?= $qImage !== '' ? 'q-hi hidden' : '' ?>" data-qimg-id="<?= $qId ?>-hi" data-zoom="100">
                    <div class="qimg-toolbar">
                      <div class="flex items-center gap-1.5 min-w-0 max-w-full sm:max-w-[55%]">
                        <span class="shrink-0 px-1.5 py-0.5 rounded bg-amber-100 text-amber-900 text-[10px] font-extrabold">HI</span>
                        <span class="text-[11px] font-semibold text-slate-600 truncate">
                          <?= htmlspecialchars($imgAltText, ENT_QUOTES, 'UTF-8') ?>
                        </span>
                      </div>
                      <div class="qimg-controls">
                        <button type="button" class="qimg-btn qimg-zout" onclick="stepInlineZoom('<?= $qId ?>-hi', -25)" title="Zoom Out (Z-)">Z-</button>
                        <span class="qimg-pct" id="qimg-pct-<?= $qId ?>-hi">100%</span>
                        <button type="button" class="qimg-btn qimg-zin" onclick="stepInlineZoom('<?= $qId ?>-hi', 25)" title="Zoom In (Z+)">Z+</button>
                        <button type="button" class="qimg-btn" onclick="resetInlineZoom('<?= $qId ?>-hi')" title="Reset to 100%">Reset</button>
                        <button type="button" class="qimg-btn" onclick="openImageLightbox('<?= htmlspecialchars($qImageHi, ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars($imgAltText, ENT_QUOTES, 'UTF-8') ?>', Object.assign(<?= $lbOptsJson ?>, { lang: 'hi' }))" title="Full-Screen Lightbox">&#x2922;</button>
                      </div>
                    </div>
                    <div class="qimg-scroll">
                      <img id="qimg-el-<?= $qId ?>-hi"
                           src="<?= htmlspecialchars($qImageHi, ENT_QUOTES, 'UTF-8') ?>"
                           alt="<?= htmlspecialchars($imgAltText, ENT_QUOTES, 'UTF-8') ?>"
                           loading="lazy"
                           onerror="handleBrokenQuestionImg(this, 'Hindi question diagram could not be loaded.')"
                           onclick="openImageLightbox(this.src, this.alt, Object.assign(<?= $lbOptsJson ?>, { lang: 'hi' }))"
                           class="qimg-img">
                    </div>
                  </div>
                <?php endif; ?>
              </div>
            <?php endif; ?>

            <!-- Clickable Option Cards (A, B, C, D) -->
            <?php if ($isImageOnlyOptions): ?>
              <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <?php foreach (['A', 'B', 'C', 'D'] as $optKey):
                  $optImg = $optImages[$optKey];
                  $isChecked = ($savedOpt === $optKey);
                ?>
                  <label class="option-label flex flex-col gap-2.5 p-3.5 rounded-xl border cursor-pointer transition <?= $isChecked ? 'border-[#0F3D2E] bg-emerald-50/70' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50' ?>">
                    <div class="flex items-center justify-between gap-2">
                      <div class="flex items-center gap-2">
                        <input type="radio"
                               name="answers[<?= $qId ?>]"
                               value="<?= $optKey ?>"
                               <?= $isChecked ? 'checked' : '' ?>
                               onchange="onOptionChange(<?= $qId ?>, <?= $qNum ?>)"
                               class="h-4 w-4 text-[#0F3D2E] focus:ring-[#0F3D2E] shrink-0">
                        <span class="font-extrabold text-xs sm:text-sm text-[#0F3D2E]">Option <?= $optKey ?></span>
                      </div>
                      <?php if ($optImg !== ''): ?>
                        <button type="button"
                                onclick="event.preventDefault(); event.stopPropagation(); openImageLightbox('<?= htmlspecialchars($optImg, ENT_QUOTES, 'UTF-8') ?>', 'Q<?= $qNum ?> — Option <?= $optKey ?>')"
                                class="px-2 py-0.5 rounded-md bg-slate-100 hover:bg-[#0F3D2E] hover:text-white text-[10px] font-bold text-slate-600 transition"
                                title="Zoom Option <?= $optKey ?>">
                          &#x2922; Zoom
                        </button>
                      <?php endif; ?>
                    </div>
                    <?php if ($optImg !== ''): ?>
                      <div class="flex items-center justify-center bg-white rounded-lg p-2 border border-slate-100 min-h-[5rem]">
                        <img src="<?= htmlspecialchars($optImg, ENT_QUOTES, 'UTF-8') ?>"
                             alt="Option <?= $optKey ?>"
                             loading="lazy"
                             onerror="handleBrokenQuestionImg(this, 'Option <?= $optKey ?> image unavailable.')"
                             onclick="event.preventDefault(); event.stopPropagation(); openImageLightbox(this.src, this.alt)"
                             class="opt-img-thumb">
                      </div>
                    <?php else: ?>
                      <div class="img-fallback-box">Option <?= $optKey ?> image missing</div>
                    <?php endif; ?>
                  </label>
                <?php endforeach; ?>
              </div>
            <?php else: ?>
              <div class="space-y-2.5 pt-1">
                <?php foreach (['A', 'B', 'C', 'D'] as $optKey):
                  $enOpt = (string) ($optsEn[$optKey] ?? '');
                  $hiOpt = (string) ($optsHi[$optKey] ?? '');
                  $optImg = $optImages[$optKey];
                  $isChecked = ($savedOpt === $optKey);
                ?>
                  <label class="option-label flex items-start gap-3 p-3.5 rounded-xl border cursor-pointer transition <?= $isChecked ? 'border-[#0F3D2E] bg-emerald-50/70' : 'border-slate-200 hover:border-slate-300 hover:bg-slate-50' ?>">
                    <input type="radio"
                           name="answers[<?= $qId ?>]"
                           value="<?= $optKey ?>"
                           <?= $isChecked ? 'checked' : '' ?>
                           onchange="onOptionChange(<?= $qId ?>, <?= $qNum ?>)"
                           class="mt-0.5 h-4 w-4 text-[#0F3D2E] focus:ring-[#0F3D2E] shrink-0">
                    <div class="text-xs sm:text-sm leading-snug flex-1 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                      <div class="flex-1 min-w-0">
                        <span class="font-extrabold text-[#0F3D2E] mr-1.5"><?= $optKey ?>.</span>
                        <span class="q-en text-slate-800 font-medium"><?= htmlspecialchars($enOpt, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php if ($hiOpt !== ''): ?>
                          <span class="q-hi hidden block mt-1 text-slate-700 font-medium"><?= htmlspecialchars($hiOpt, ENT_QUOTES, 'UTF-8') ?></span>
                        <?php endif; ?>
                      </div>
                      <?php if ($optImg !== ''): ?>
                        <div class="shrink-0 flex items-center gap-2">
                          <img src="<?= htmlspecialchars($optImg, ENT_QUOTES, 'UTF-8') ?>"
                               alt="Q<?= $qNum ?> Option <?= $optKey ?>"
                               loading="lazy"
                               onerror="handleBrokenQuestionImg(this, 'Option <?= $optKey ?> image unavailable.')"
                               onclick="event.preventDefault(); event.stopPropagation(); openImageLightbox(this.src, this.alt)"
                               class="opt-img-thumb max-h-24">
                        </div>
                      <?php endif; ?>
                    </div>
                  </label>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </article>
        <?php endforeach; ?>

        <!-- End of Paper Summary & Final Submit Box (Strictly After Last Question) -->
        <section class="bg-white rounded-3xl border-2 border-[#0F3D2E] shadow-md p-6 sm:p-8 space-y-5">
          <div class="flex flex-wrap items-center justify-between gap-4 border-b border-slate-100 pb-4">
            <div>
              <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#F97316]">End of Question Paper</div>
              <h2 class="text-xl font-extrabold text-[#0F3D2E] mt-0.5">Ready to Submit Your Complete Paper?</h2>
            </div>
            <div class="flex flex-wrap items-center gap-3 text-xs font-bold">
              <span class="px-3 py-1.5 rounded-xl bg-slate-100 text-slate-700">Total Questions: <?= $totalQuestions ?></span>
              <span class="px-3 py-1.5 rounded-xl bg-emerald-100 text-emerald-800">Attempted: <span id="sumAttempted"><?= $initialAnswered ?></span></span>
              <span class="px-3 py-1.5 rounded-xl bg-amber-100 text-amber-800">Unattempted: <span id="sumUnattempted"><?= $totalQuestions - $initialAnswered ?></span></span>
            </div>
          </div>

          <label class="flex items-center gap-2.5 text-xs sm:text-sm font-semibold text-slate-700 cursor-pointer">
            <input type="checkbox" id="confirmSubmitCheck" class="h-4 w-4 rounded text-[#0F3D2E] focus:ring-[#0F3D2E]" required>
            <span>I have reviewed my answers and confirm I want to submit the complete paper for evaluation.</span>
          </label>

          <button type="submit" id="finalSubmitBtn"
                  class="w-full py-4 rounded-2xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm sm:text-base shadow-md transition">
            Submit Complete Paper &amp; View Result Analysis &rarr;
          </button>
        </section>
      </form>
    </main>
  </div>

  <!-- Full-Screen Image Zoom Lightbox Modal -->
  <div id="imgLightbox" onclick="closeImageLightbox()" class="hidden fixed inset-0 z-50 bg-slate-950/90 backdrop-blur-xs flex items-center justify-center p-2 sm:p-4">
    <div onclick="event.stopPropagation()" class="w-full max-w-5xl bg-white rounded-2xl p-3 sm:p-4 shadow-2xl space-y-2.5">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-2.5">
        <p id="imgLightboxCap" class="text-xs font-bold text-slate-700 truncate max-w-full sm:max-w-[50%]"></p>
        <div class="flex items-center gap-1.5">
          <div id="lbLangSwitch" class="hidden inline-flex items-center rounded-lg bg-slate-100 p-0.5 border border-slate-200 text-[11px] font-extrabold">
            <button type="button" id="lbLangBtnEn" onclick="switchLightboxLang('en')" class="px-2 py-0.5 rounded-md bg-[#0F3D2E] text-white transition">EN</button>
            <button type="button" id="lbLangBtnHi" onclick="switchLightboxLang('hi')" class="px-2 py-0.5 rounded-md text-slate-600 hover:text-slate-900 transition">HI</button>
          </div>
          <div class="qimg-controls">
            <button type="button" id="lbZoutBtn" class="qimg-btn" onclick="stepLightboxZoom(-25)" title="Zoom Out (-)">Z-</button>
            <span id="lbZoomPct" class="qimg-pct">100%</span>
            <button type="button" id="lbZinBtn" class="qimg-btn" onclick="stepLightboxZoom(25)" title="Zoom In (+)">Z+</button>
            <button type="button" class="qimg-btn" onclick="resetLightboxZoom()" title="Reset (0)">Reset</button>
          </div>
          <button type="button" onclick="closeImageLightbox()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-rose-100 hover:text-rose-700 text-slate-700 font-black text-base" title="Close (Esc)">&times;</button>
        </div>
      </div>
      <div id="lbStage" class="lb-stage">
        <img id="imgLightboxImg" src="" alt="" class="lb-img">
      </div>
      <div class="text-[11px] text-slate-400 text-center">
        Mouse wheel or <code>+</code>/<code>-</code>/<code>0</code> to zoom &bull; Drag to pan when zoomed &bull; <code>Esc</code> to close
      </div>
    </div>
  </div>

  <!-- Test Paused Overlay (blurs/hides questions while timer is stopped) -->
  <div id="pausedOverlay" class="hidden fixed inset-0 top-16 z-30 bg-slate-950/75 backdrop-blur-md flex items-center justify-center p-4">
    <div class="bg-white rounded-3xl border border-slate-200 max-w-md w-full p-7 text-center shadow-2xl space-y-4">
      <div class="w-12 h-12 mx-auto rounded-2xl bg-amber-100 text-[#F97316] flex items-center justify-center text-2xl font-extrabold">
        ⏸
      </div>
      <div>
        <h2 class="text-xl font-extrabold text-[#0F3D2E]">Test Paused</h2>
        <p class="text-xs sm:text-sm text-slate-600 mt-1">
          Your countdown timer is frozen at <strong id="pausedTimeDisplay" class="font-mono text-[#0F3D2E]">--:--</strong> and your progress has been saved.
        </p>
      </div>
      <div class="flex flex-col sm:flex-row items-center justify-center gap-2.5 pt-2">
        <button type="button" onclick="togglePauseTimer()"
                class="w-full sm:w-auto px-6 py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow-sm transition">
          ▶ Resume Test
        </button>
        <a href="student.php"
           class="w-full sm:w-auto px-5 py-3 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold transition">
          &larr; Save &amp; Exit
        </a>
      </div>
    </div>
  </div>

  <script>
    const attemptId = <?= $attemptId ?>;
    const paperId = <?= $paperId ?>;
    const totalQuestions = <?= $totalQuestions ?>;
    const draftKey = `pyqlab_draft_${attemptId}`;
    let remainingSeconds = <?= $remainingSeconds ?>;
    let isSubmitting = false;
    let isPaused = false;
    let timerInterval = null;

    // 1. Per-Image Inline Zoom & Full-Screen Lightbox (Zoom, Wheel, Pan/Drag, Keyboard)
    const QIMG_MIN = 50;
    const QIMG_MAX = 300;
    const QIMG_STEP = 25;

    function applyInlineZoom(qId, pct) {
      const wrap = document.querySelector(`.qimg-wrap[data-qimg-id="${qId}"]`);
      const img = document.getElementById(`qimg-el-${qId}`);
      const pctEl = document.getElementById(`qimg-pct-${qId}`);
      if (!wrap || !img || !pctEl) return;

      const clamped = Math.min(QIMG_MAX, Math.max(QIMG_MIN, pct));
      if (!img.dataset.baseW) {
        const w = img.clientWidth || img.naturalWidth || 480;
        img.dataset.baseW = String(w);
      }
      const baseW = Number(img.dataset.baseW || 480);

      wrap.dataset.zoom = String(clamped);
      pctEl.textContent = `${clamped}%`;

      if (clamped === 100) {
        img.style.width = '';
        img.style.maxWidth = '';
        img.style.maxHeight = '';
      } else {
        img.style.width = `${Math.round(baseW * (clamped / 100))}px`;
        img.style.maxWidth = 'none';
        img.style.maxHeight = 'none';
      }

      const zOutBtn = wrap.querySelector('.qimg-zout');
      const zInBtn = wrap.querySelector('.qimg-zin');
      if (zOutBtn) zOutBtn.disabled = clamped <= QIMG_MIN;
      if (zInBtn) zInBtn.disabled = clamped >= QIMG_MAX;
    }

    function stepInlineZoom(qId, delta) {
      const wrap = document.querySelector(`.qimg-wrap[data-qimg-id="${qId}"]`);
      const cur = Number(wrap?.dataset.zoom || 100);
      applyInlineZoom(qId, cur + delta);
    }

    function resetInlineZoom(qId) {
      applyInlineZoom(qId, 100);
    }

    const lbState = { zoom: 100, tx: 0, ty: 0, dragging: false, startX: 0, startY: 0 };

    function renderLightboxTransform() {
      const img = document.getElementById('imgLightboxImg');
      const stage = document.getElementById('lbStage');
      const pctEl = document.getElementById('lbZoomPct');
      const zOut = document.getElementById('lbZoutBtn');
      const zIn = document.getElementById('lbZinBtn');
      if (!img || !stage) return;

      if (lbState.zoom <= 100) {
        lbState.tx = 0;
        lbState.ty = 0;
      }
      const scale = lbState.zoom / 100;
      img.style.transform = `translate(${lbState.tx}px, ${lbState.ty}px) scale(${scale})`;
      if (pctEl) pctEl.textContent = `${lbState.zoom}%`;
      if (zOut) zOut.disabled = lbState.zoom <= QIMG_MIN;
      if (zIn) zIn.disabled = lbState.zoom >= QIMG_MAX;
      stage.classList.toggle('is-pannable', lbState.zoom > 100);
    }

    function stepLightboxZoom(delta) {
      lbState.zoom = Math.min(QIMG_MAX, Math.max(QIMG_MIN, lbState.zoom + delta));
      renderLightboxTransform();
    }

    function resetLightboxZoom() {
      lbState.zoom = 100;
      lbState.tx = 0;
      lbState.ty = 0;
      renderLightboxTransform();
    }

    function handleBrokenQuestionImg(imgEl, fallbackMsg) {
      if (!imgEl || imgEl.dataset.errored === '1') return;
      imgEl.dataset.errored = '1';
      imgEl.style.display = 'none';
      const box = document.createElement('div');
      box.className = 'img-fallback-box';
      box.textContent = fallbackMsg || 'Image could not be loaded.';
      imgEl.insertAdjacentElement('afterend', box);
    }

    const lbMedia = { enSrc: '', hiSrc: '', alt: '', lang: '' };

    function renderLightboxLangSwitch() {
      const wrap = document.getElementById('lbLangSwitch');
      const btnEn = document.getElementById('lbLangBtnEn');
      const btnHi = document.getElementById('lbLangBtnHi');
      const hasBoth = Boolean(lbMedia.enSrc && lbMedia.hiSrc);
      if (wrap) wrap.classList.toggle('hidden', !hasBoth);
      if (hasBoth && btnEn && btnHi) {
        btnEn.className = lbMedia.lang === 'en'
          ? 'px-2 py-0.5 rounded-md bg-[#0F3D2E] text-white transition'
          : 'px-2 py-0.5 rounded-md text-slate-600 hover:text-slate-900 transition';
        btnHi.className = lbMedia.lang === 'hi'
          ? 'px-2 py-0.5 rounded-md bg-[#F97316] text-white transition'
          : 'px-2 py-0.5 rounded-md text-slate-600 hover:text-slate-900 transition';
      }
    }

    function switchLightboxLang(lang) {
      const targetSrc = lang === 'hi' ? lbMedia.hiSrc : lbMedia.enSrc;
      if (!targetSrc) return;
      lbMedia.lang = lang;
      document.getElementById('imgLightboxImg').src = targetSrc;
      document.getElementById('imgLightboxCap').textContent = `${lang.toUpperCase()} — ${lbMedia.alt || 'Question Figure'}`;
      renderLightboxLangSwitch();
      resetLightboxZoom();
    }

    function openImageLightbox(src, alt, opts = null) {
      const lb = document.getElementById('imgLightbox');
      if (!lb) return;
      lbMedia.enSrc = opts?.enSrc || '';
      lbMedia.hiSrc = opts?.hiSrc || '';
      lbMedia.alt = opts?.alt || alt || '';
      lbMedia.lang = opts?.lang || '';
      const prefix = lbMedia.lang ? `${lbMedia.lang.toUpperCase()} — ` : '';
      document.getElementById('imgLightboxImg').src = src;
      document.getElementById('imgLightboxCap').textContent = prefix + (alt || '');
      renderLightboxLangSwitch();
      resetLightboxZoom();
      lb.classList.remove('hidden');
    }

    function closeImageLightbox() {
      document.getElementById('imgLightbox')?.classList.add('hidden');
    }

    // Lightbox mouse-wheel zoom & pointer drag/pan
    (function initLightboxInteractions() {
      const stage = document.getElementById('lbStage');
      if (!stage) return;

      stage.addEventListener('wheel', (e) => {
        e.preventDefault();
        stepLightboxZoom(e.deltaY < 0 ? QIMG_STEP : -QIMG_STEP);
      }, { passive: false });

      stage.addEventListener('pointerdown', (e) => {
        if (lbState.zoom <= 100) return;
        lbState.dragging = true;
        lbState.startX = e.clientX - lbState.tx;
        lbState.startY = e.clientY - lbState.ty;
        stage.classList.add('is-panning');
        stage.setPointerCapture?.(e.pointerId);
      });

      stage.addEventListener('pointermove', (e) => {
        if (!lbState.dragging) return;
        lbState.tx = e.clientX - lbState.startX;
        lbState.ty = e.clientY - lbState.startY;
        renderLightboxTransform();
      });

      const stopDrag = (e) => {
        if (!lbState.dragging) return;
        lbState.dragging = false;
        stage.classList.remove('is-panning');
        try { stage.releasePointerCapture?.(e.pointerId); } catch (_) {}
      };
      stage.addEventListener('pointerup', stopDrag);
      stage.addEventListener('pointercancel', stopDrag);

      document.addEventListener('keydown', (e) => {
        const lb = document.getElementById('imgLightbox');
        if (!lb || lb.classList.contains('hidden')) return;
        if (e.key === 'Escape') { closeImageLightbox(); }
        else if (e.key === '+' || e.key === '=') { e.preventDefault(); stepLightboxZoom(QIMG_STEP); }
        else if (e.key === '-' || e.key === '_') { e.preventDefault(); stepLightboxZoom(-QIMG_STEP); }
        else if (e.key === '0') { e.preventDefault(); resetLightboxZoom(); }
      });
    })();

    // Initialize inline zoom button states on load
    document.querySelectorAll('.qimg-wrap').forEach(w => applyInlineZoom(w.dataset.qimgId, 100));
    function formatTimer(sec) {
      const m = Math.floor(sec / 60);
      const s = sec % 60;
      return `${String(m).padStart(2, '0')}:${String(s).padStart(2, '0')}`;
    }

    function renderTimerDisplay() {
      const el = document.getElementById('liveTimer');
      if (el) el.textContent = formatTimer(remainingSeconds);
      const hid = document.getElementById('timeRemainingInput');
      if (hid) hid.value = String(remainingSeconds);
    }

    function tickTimer() {
      if (isPaused || isSubmitting) return;
      renderTimerDisplay();

      if (remainingSeconds <= 0 && !isSubmitting) {
        isSubmitting = true;
        document.getElementById('autoSubmittedInput').value = '1';
        const chk = document.getElementById('confirmSubmitCheck');
        if (chk) chk.required = false;
        localStorage.removeItem(draftKey);
        document.getElementById('examForm').submit();
        return;
      }
      remainingSeconds = Math.max(0, remainingSeconds - 1);
    }

    function startTimer() {
      if (timerInterval) clearInterval(timerInterval);
      timerInterval = setInterval(tickTimer, 1000);
    }

    function togglePauseTimer() {
      if (isSubmitting) return;
      const btn = document.getElementById('pauseTimerBtn');
      const overlay = document.getElementById('pausedOverlay');
      const pausedTime = document.getElementById('pausedTimeDisplay');

      if (!isPaused) {
        isPaused = true;
        if (timerInterval) {
          clearInterval(timerInterval);
          timerInterval = null;
        }
        renderTimerDisplay();
        saveProgressNow();
        if (pausedTime) pausedTime.textContent = formatTimer(remainingSeconds);
        if (overlay) overlay.classList.remove('hidden');
        if (btn) {
          btn.textContent = '▶ Resume';
          btn.className = 'px-3 py-1.5 rounded-xl bg-[#F97316] hover:bg-orange-600 border border-orange-400 text-xs font-extrabold text-white transition';
        }
      } else {
        isPaused = false;
        if (overlay) overlay.classList.add('hidden');
        if (btn) {
          btn.textContent = '⏸ Pause';
          btn.className = 'px-3 py-1.5 rounded-xl bg-white/15 hover:bg-white/25 border border-white/20 text-xs font-extrabold text-white transition';
        }
        startTimer();
      }
    }

    renderTimerDisplay();
    startTimer();

    // 2. Bilingual Switcher (English | हिंदी | Both) without losing selections
    function setPaperLang(mode) {
      const showEn = mode === 'en' || mode === 'both';
      const showHi = mode === 'hi' || mode === 'both';
      document.querySelectorAll('.q-en').forEach(el => el.classList.toggle('hidden', !showEn));
      document.querySelectorAll('.q-hi').forEach(el => el.classList.toggle('hidden', !showHi));
      document.querySelectorAll('.qimg-bilingual-grid[data-has-both="1"]').forEach(grid => {
        grid.classList.toggle('is-both-grid', mode === 'both');
      });

      const btns = { en: 'langBtnEn', hi: 'langBtnHi', both: 'langBtnBoth' };
      Object.entries(btns).forEach(([k, id]) => {
        const b = document.getElementById(id);
        if (!b) return;
        const active = k === mode;
        b.className = (k === 'both' ? 'hidden sm:inline-block ' : '') +
          'px-2.5 py-1 rounded-lg transition ' +
          (active ? 'bg-[#F97316] text-white' : 'text-emerald-100 hover:text-white');
      });
    }

    // 3. Collect Answers, Update Counts & Navigator Pills
    function collectAnswers() {
      const map = {};
      document.querySelectorAll('#examForm input[type="radio"]:checked').forEach(r => {
        const m = r.name.match(/^answers\[(\d+)\]$/);
        if (m) map[m[1]] = r.value;
      });
      return map;
    }

    function refreshStats() {
      const ans = collectAnswers();
      const count = Object.keys(ans).length;
      ['hdrAnsweredCount', 'mobAnsweredCount', 'sumAttempted'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.textContent = String(count);
      });
      const unEl = document.getElementById('sumUnattempted');
      if (unEl) unEl.textContent = String(Math.max(0, totalQuestions - count));
      return ans;
    }

    function styleOptionCard(qId) {
      document.querySelectorAll(`input[name="answers[${qId}]"]`).forEach(radio => {
        const lbl = radio.closest('.option-label');
        if (!lbl) return;
        if (radio.checked) {
          lbl.classList.remove('border-slate-200', 'hover:bg-slate-50');
          lbl.classList.add('border-[#0F3D2E]', 'bg-emerald-50/70');
        } else {
          lbl.classList.remove('border-[#0F3D2E]', 'bg-emerald-50/70');
          lbl.classList.add('border-slate-200', 'hover:bg-slate-50');
        }
      });
    }

    function onOptionChange(qId, qNum) {
      styleOptionCard(qId);
      const ans = refreshStats();
      localStorage.setItem(draftKey, JSON.stringify(ans));
    }

    function clearQuestion(qId, qNum) {
      document.querySelectorAll(`input[name="answers[${qId}]"]`).forEach(r => { r.checked = false; });
      styleOptionCard(qId);
      const ans = refreshStats();
      localStorage.setItem(draftKey, JSON.stringify(ans));
    }

    // 4. Restore LocalStorage Draft on Load (without overwriting server-saved answers if empty)
    (function restoreLocalDraft() {
      try {
        const raw = localStorage.getItem(draftKey);
        if (!raw) return;
        const draft = JSON.parse(raw);
        if (!draft || typeof draft !== 'object') return;
        Object.entries(draft).forEach(([qId, val]) => {
          const existing = document.querySelector(`input[name="answers[${qId}]"]:checked`);
          if (!existing && val) {
            const target = document.querySelector(`input[name="answers[${qId}]"][value="${val}"]`);
            if (target) {
              target.checked = true;
              styleOptionCard(qId);
            }
          }
        });
        refreshStats();
      } catch {}
    })();

    // 5. Periodic Background Auto-Save to MySQL (every 20s)
    async function saveProgressNow() {
      if (isSubmitting) return;
      try {
        const answers = collectAnswers();
        localStorage.setItem(draftKey, JSON.stringify(answers));
        const res = await fetch('exam-simulator.php?ajax_save=1', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': examCsrfToken },
          body: JSON.stringify({ attempt_id: attemptId, time_remaining_seconds: remainingSeconds, answers, csrf_token: examCsrfToken })
        });
        if (res.ok) {
          const notice = document.getElementById('draftNotice');
          const timeEl = document.getElementById('draftTime');
          if (notice && timeEl) {
            timeEl.textContent = 'Saved at ' + new Date().toLocaleTimeString();
            notice.classList.remove('hidden');
          }
        }
      } catch {}
    }
    setInterval(saveProgressNow, 20000);

    // 6. Bookmark Star Toggle via api/bookmark-question.php
    function showBookmarkToast(msg, isError = false) {
      let toast = document.getElementById('bmToast');
      if (!toast) {
        toast = document.createElement('div');
        toast.id = 'bmToast';
        toast.className = 'fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl text-xs font-bold shadow-lg transition-opacity duration-200';
        document.body.appendChild(toast);
      }
      toast.textContent = msg;
      toast.className = 'fixed bottom-5 right-5 z-50 px-4 py-2.5 rounded-xl text-xs font-bold shadow-lg transition-opacity duration-200 ' +
        (isError ? 'bg-rose-600 text-white' : 'bg-[#0F3D2E] text-white');
      toast.style.opacity = '1';
      clearTimeout(toast._timer);
      toast._timer = setTimeout(() => { toast.style.opacity = '0'; }, 2400);
    }

    async function toggleBookmark(qId, btn) {
      if (btn.dataset.busy === '1') return;
      btn.dataset.busy = '1';
      const csrfInput = document.querySelector('#examForm input[name="csrf_token"]');
      const ywpInput = document.querySelector('#examForm input[name="ywp_id"]');
      try {
        const res = await fetch('api/bookmark-question.php', {
          method: 'POST',
          credentials: 'same-origin',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({
            question_id: qId,
            paper_id: paperId || null,
            ywp_id: ywpInput ? Number(ywpInput.value || 0) : null,
            csrf_token: csrfInput ? csrfInput.value : ''
          })
        });
        const d = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
        if (!res.ok || !d.success) {
          showBookmarkToast(d.error || 'Could not save bookmark.', true);
          return;
        }
        if (d.bookmarked) {
          btn.textContent = '★ Saved';
          btn.className = 'px-2.5 py-1 rounded-lg border text-xs font-bold transition bg-amber-50 border-amber-300 text-amber-700';
          showBookmarkToast('Question saved to Bookmarks.');
        } else {
          btn.textContent = '☆ Save';
          btn.className = 'px-2.5 py-1 rounded-lg border text-xs font-bold transition bg-slate-50 border-slate-200 text-slate-500 hover:text-amber-600';
          showBookmarkToast('Removed from Bookmarks.');
        }
      } catch (err) {
        showBookmarkToast('Network error while saving bookmark.', true);
      } finally {
        btn.dataset.busy = '0';
      }
    }

    // Clear draft on manual submit
    document.getElementById('examForm')?.addEventListener('submit', () => {
      isSubmitting = true;
      localStorage.removeItem(draftKey);
    });
  </script>
</body>
</html>
