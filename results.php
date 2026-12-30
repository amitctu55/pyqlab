<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

$sessionUserId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$attemptId = (int) ($_GET['attempt_id'] ?? 0);

// Handle inline AJAX Bookmark toggle for `student_bookmarks` (and legacy `bookmarks`)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax_bookmark'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if ($sessionUserId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Session expired.']);
        exit;
    }
    $body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $qId = (int) ($body['question_id'] ?? 0);
    $pId = !empty($body['paper_id']) ? (int) $body['paper_id'] : null;
    if ($qId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid question_id.']);
        exit;
    }
    try {
        $chk = $pdo->prepare('SELECT id FROM student_bookmarks WHERE user_id = ? AND question_id = ? LIMIT 1');
        $chk->execute([$sessionUserId, $qId]);
        if ($chk->fetch()) {
            $pdo->prepare('DELETE FROM student_bookmarks WHERE user_id = ? AND question_id = ?')->execute([$sessionUserId, $qId]);
            $pdo->prepare('DELETE FROM bookmarks WHERE user_id = ? AND question_id = ?')->execute([$sessionUserId, $qId]);
            echo json_encode(['success' => true, 'bookmarked' => false]);
        } else {
            $pdo->prepare('INSERT INTO student_bookmarks (user_id, question_id, paper_id, revision_status) VALUES (?, ?, ?, "to_revise")')
                ->execute([$sessionUserId, $qId, $pId]);
            $pdo->prepare('INSERT IGNORE INTO bookmarks (user_id, question_id) VALUES (?, ?)')->execute([$sessionUserId, $qId]);
            echo json_encode(['success' => true, 'bookmarked' => true]);
        }
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

// Handle inline AJAX Smart Re-Attempt Mode toggle (persisted to DB + session)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax_reattempt'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
    if ($sessionUserId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Session expired.']);
        exit;
    }
    if ($attemptId <= 0) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid attempt_id.']);
        exit;
    }
    $body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $rawVal = $body['reattempt_mode'] ?? $body['enabled'] ?? $body['allow_reattempt'] ?? null;
    if ($rawVal === null) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Missing reattempt_mode value.']);
        exit;
    }
    $enabled = filter_var($rawVal, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
    $enabledInt = ($enabled === true || (string) $rawVal === '1') ? 1 : 0;

    try {
        $ownChk = $pdo->prepare('SELECT id FROM test_attempts WHERE id = ? AND user_id = ? LIMIT 1');
        $ownChk->execute([$attemptId, $sessionUserId]);
        if (!$ownChk->fetchColumn()) {
            http_response_code(404);
            echo json_encode(['success' => false, 'error' => 'Attempt not found.']);
            exit;
        }

        $persistedDb = false;
        $colChk = $pdo->query("SHOW COLUMNS FROM test_attempts LIKE 'reattempt_mode'")->fetch();
        if ($colChk) {
            $upd = $pdo->prepare('UPDATE test_attempts SET reattempt_mode = ? WHERE id = ? AND user_id = ?');
            $upd->execute([$enabledInt, $attemptId, $sessionUserId]);
            $persistedDb = true;
        }

        if (!isset($_SESSION['reattempt_mode']) || !is_array($_SESSION['reattempt_mode'])) {
            $_SESSION['reattempt_mode'] = [];
        }
        $_SESSION['reattempt_mode'][$attemptId] = ($enabledInt === 1);

        echo json_encode([
            'success' => true,
            'reattempt_mode' => ($enabledInt === 1),
            'persisted_db' => $persistedDb,
        ]);
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save reattempt mode.']);
    }
    exit;
}

if (!headers_sent()) {
    header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
}

$pageTitle = 'Attempt #' . $attemptId . ' Result & Solutions — PYQLAB';
$pageBreadcrumb = 'My Attempts & Analytics / Attempt #' . $attemptId . ' Result';
$pageHeading = 'Test Scorecard & Detailed Solutions';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';

if ($attemptId <= 0) {
    echo '<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
            <div class="text-base font-extrabold text-[#0F3D2E]">Invalid attempt ID</div>
            <a href="student_attempts.php" class="inline-block px-4 py-2 rounded-xl bg-[#0F3D2E] text-white text-xs font-bold">&larr; Back to Attempts</a>
          </div>';
    require_once __DIR__ . '/includes/student_footer.php';
    exit;
}

$attStmt = $pdo->prepare(
    'SELECT ta.*, t.title AS test_title, t.slug AS test_slug, t.total_marks, t.duration_minutes, t.negative_marking_ratio,
            e.code AS exam_code, e.name AS exam_name,
            COALESCE(ta.paper_id, (SELECT ep.id FROM exam_papers ep WHERE ep.test_id = t.id LIMIT 1)) AS resolved_paper_id
     FROM test_attempts ta
     JOIN tests t ON t.id = ta.test_id
     JOIN exams e ON e.id = t.exam_id
     WHERE ta.id = ? AND ta.user_id = ?
     LIMIT 1'
);
$attStmt->execute([$attemptId, $userId]);
$attempt = $attStmt->fetch();

if (!$attempt) {
    echo '<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center space-y-3">
            <div class="text-base font-extrabold text-[#0F3D2E]">Attempt not found</div>
            <p class="text-xs text-slate-500">This attempt does not exist or belongs to another account.</p>
            <a href="student_attempts.php" class="inline-block px-4 py-2 rounded-xl bg-[#0F3D2E] text-white text-xs font-bold">&larr; Back to Attempts</a>
          </div>';
    require_once __DIR__ . '/includes/student_footer.php';
    exit;
}

$resolvedPaperId = (int) ($attempt['resolved_paper_id'] ?? 0);
$testId = (int) $attempt['test_id'];
$reattemptMode = array_key_exists('reattempt_mode', $attempt)
    ? ((int) ($attempt['reattempt_mode'] ?? 0) === 1)
    : !empty($_SESSION['reattempt_mode'][$attemptId]);
if (!isset($_SESSION['reattempt_mode']) || !is_array($_SESSION['reattempt_mode'])) {
    $_SESSION['reattempt_mode'] = [];
}
$_SESSION['reattempt_mode'][$attemptId] = $reattemptMode;
$testSlug = (string) ($attempt['test_slug'] ?? '');
$ywpId = 0;
if (preg_match('/^ywp-(\d+)$/', $testSlug, $slugMatch)) {
    $ywpId = (int) $slugMatch[1];
}

// Fetch ALL questions for this paper/test with LEFT JOIN on student_answers & student_bookmarks
if ($ywpId > 0) {
    $qStmt = $pdo->prepare(
        'SELECT pq.id, pq.paper_id, NULL AS question_order, pq.question_number, NULL AS exam_year,
                pq.question_type, pq.question_en, pq.question_hi, pq.options_json,
                NULL AS options_en, NULL AS options_hi, pq.correct_option,
                pq.explanation_en, pq.explanation_hi, "medium" AS difficulty,
                2.0 AS marks, 0.66 AS negative_marks,
                sa.selected_option AS user_answer, sa.time_spent_seconds, sa.is_correct, sa.marks_awarded,
                CASE WHEN sb.id IS NOT NULL THEN 1 ELSE 0 END AS is_bookmarked
         FROM pyq_questions pq
         LEFT JOIN student_answers sa ON sa.question_id = pq.id AND sa.attempt_id = ?
         LEFT JOIN student_bookmarks sb ON sb.question_id = pq.id AND sb.user_id = ?
         WHERE pq.paper_id = ? AND pq.status = "published"
         ORDER BY pq.id ASC'
    );
    $qStmt->execute([$attemptId, $userId, $ywpId]);
} elseif ($resolvedPaperId > 0) {
    $qStmt = $pdo->prepare(
        'SELECT q.id, q.paper_id, q.question_order, q.exam_year, q.question_type, q.question_en, q.question_hi,
                q.options_en, q.options_hi, q.correct_option, q.explanation_en, q.explanation_hi,
                q.difficulty, q.marks, q.negative_marks,
                sa.selected_option AS user_answer, sa.time_spent_seconds, sa.is_correct, sa.marks_awarded,
                CASE WHEN sb.id IS NOT NULL THEN 1 ELSE 0 END AS is_bookmarked
         FROM questions q
         LEFT JOIN student_answers sa ON sa.question_id = q.id AND sa.attempt_id = ?
         LEFT JOIN student_bookmarks sb ON sb.question_id = q.id AND sb.user_id = ?
         WHERE q.paper_id = ?
         ORDER BY COALESCE(q.question_order, q.id) ASC, q.id ASC'
    );
    $qStmt->execute([$attemptId, $userId, $resolvedPaperId]);
} else {
    $qStmt = $pdo->prepare(
        'SELECT q.id, q.paper_id, COALESCE(q.question_order, tq.sort_order) AS question_order, q.exam_year, q.question_type,
                q.question_en, q.question_hi, q.options_en, q.options_hi, q.correct_option,
                q.explanation_en, q.explanation_hi, q.difficulty, q.marks, q.negative_marks,
                sa.selected_option AS user_answer, sa.time_spent_seconds, sa.is_correct, sa.marks_awarded,
                CASE WHEN sb.id IS NOT NULL THEN 1 ELSE 0 END AS is_bookmarked
         FROM test_questions tq
         JOIN questions q ON q.id = tq.question_id
         LEFT JOIN student_answers sa ON sa.question_id = q.id AND sa.attempt_id = ?
         LEFT JOIN student_bookmarks sb ON sb.question_id = q.id AND sb.user_id = ?
         WHERE tq.test_id = ?
         ORDER BY tq.sort_order ASC, q.id ASC'
    );
    $qStmt->execute([$attemptId, $userId, $testId]);
}
$rawQuestions = $qStmt->fetchAll();

$questionsList = [];
$correctCount = 0;
$incorrectCount = 0;
$unattemptedCount = 0;
$bookmarkedCount = 0;
$totalTimeSec = 0;
$diffStats = [
    'easy' => ['total' => 0, 'attempted' => 0, 'correct' => 0],
    'medium' => ['total' => 0, 'attempted' => 0, 'correct' => 0],
    'hard' => ['total' => 0, 'attempted' => 0, 'correct' => 0],
];

foreach ($rawQuestions as $idx => $q) {
    $userAns = $q['user_answer'] !== null && $q['user_answer'] !== '' ? strtoupper((string) $q['user_answer']) : null;
    $correctOpt = strtoupper((string) $q['correct_option']);
    $status = 'unattempted';
    if ($userAns !== null) {
        if ($userAns === $correctOpt) {
            $status = 'correct';
            $correctCount++;
        } else {
            $status = 'incorrect';
            $incorrectCount++;
        }
    } else {
        $unattemptedCount++;
    }
    if ((int) $q['is_bookmarked'] === 1) {
        $bookmarkedCount++;
    }
    $timeSpent = (int) ($q['time_spent_seconds'] ?? 0);
    $totalTimeSec += $timeSpent;

    $diff = strtolower((string) ($q['difficulty'] ?? 'medium'));
    if (!isset($diffStats[$diff])) {
        $diff = 'medium';
    }
    $diffStats[$diff]['total']++;
    if ($userAns !== null) {
        $diffStats[$diff]['attempted']++;
        if ($status === 'correct') {
            $diffStats[$diff]['correct']++;
        }
    }

    if (!empty($q['options_json'])) {
        $optsDecoded = json_decode((string) $q['options_json'], true) ?: [];
        $optsEn = is_array($optsDecoded['en'] ?? null) ? $optsDecoded['en'] : $optsDecoded;
        $optsHi = is_array($optsDecoded['hi'] ?? null) ? $optsDecoded['hi'] : [];
    } else {
        $optsEn = json_decode((string) $q['options_en'], true) ?: [];
        $optsHi = json_decode((string) ($q['options_hi'] ?? ''), true) ?: [];
    }

    $questionsList[] = [
        'id' => (int) $q['id'],
        'paper_id' => (int) ($q['paper_id'] ?? ($ywpId ?: $resolvedPaperId)),
        'q_no' => (int) ($q['question_order'] ?: ($idx + 1)),
        'question_type' => (string) $q['question_type'],
        'difficulty' => $diff,
        'question_en' => (string) $q['question_en'],
        'question_hi' => (string) ($q['question_hi'] ?? ''),
        'options_en' => $optsEn,
        'options_hi' => $optsHi,
        'correct_option' => $correctOpt,
        'explanation_en' => (string) ($q['explanation_en'] ?? ''),
        'explanation_hi' => (string) ($q['explanation_hi'] ?? ''),
        'user_answer' => $userAns,
        'status' => $status,
        'is_bookmarked' => (int) $q['is_bookmarked'] === 1,
        'time_spent_seconds' => $timeSpent,
    ];
}

// Topper & Average Aspirant Comparison
$cmpStmt = $pdo->prepare(
    'SELECT MAX(score) AS topper_score,
            AVG(score) AS avg_score,
            MAX(accuracy_pct) AS topper_acc,
            AVG(accuracy_pct) AS avg_acc
     FROM test_attempts
     WHERE test_id = ? AND status IN ("submitted", "auto_submitted")'
);
$cmpStmt->execute([$testId]);
$cmpRow = $cmpStmt->fetch() ?: [];
$topperScore = (float) ($cmpRow['topper_score'] ?? $attempt['score']);
$avgScore = (float) ($cmpRow['avg_score'] ?? $attempt['score']);
$topperAcc = (float) ($cmpRow['topper_acc'] ?? $attempt['accuracy_pct']);
$avgAcc = (float) ($cmpRow['avg_acc'] ?? $attempt['accuracy_pct']);
// Fallback to saved attempt summary counts if per-question rows were unavailable
if (count($questionsList) === 0) {
    $correctCount = (int) ($attempt['correct_count'] ?? 0);
    $incorrectCount = (int) ($attempt['incorrect_count'] ?? 0);
    $unattemptedCount = (int) ($attempt['unattempted_count'] ?? 0);
}

$totalQuestionsCount = count($questionsList) > 0
    ? count($questionsList)
    : ($correctCount + $incorrectCount + $unattemptedCount);

$attemptedTotal = $correctCount + $incorrectCount;
$displayAccuracy = $attemptedTotal > 0
    ? round(($correctCount / $attemptedTotal) * 100, 1)
    : (float) ($attempt['accuracy_pct'] ?? 0);

// Fall back to elapsed duration when per-question time_spent_seconds is 0
if ($totalTimeSec === 0 && (int) ($attempt['duration_minutes'] ?? 0) > 0 && $attempt['time_remaining_seconds'] !== null) {
    $totalTimeSec = max(0, ((int) $attempt['duration_minutes'] * 60) - (int) $attempt['time_remaining_seconds']);
}
$avgTimePerQ = $attemptedTotal > 0 ? round($totalTimeSec / $attemptedTotal, 1) : 0.0;
?>

<!-- Header Banner -->
<section class="bg-gradient-to-r from-[#0F3D2E] to-[#14533D] text-white rounded-3xl p-6 shadow-md flex flex-wrap items-center justify-between gap-4">
  <div class="space-y-1.5">
    <div class="flex flex-wrap items-center gap-2 text-xs">
      <a href="student_attempts.php" class="px-2.5 py-1 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold transition">&larr; Back to Attempts</a>
      <span class="px-2.5 py-1 rounded-full bg-amber-400/20 text-amber-300 font-extrabold uppercase"><?= htmlspecialchars((string) $attempt['exam_code'], ENT_QUOTES, 'UTF-8') ?></span>
      <span class="text-emerald-100/80">Submitted: <?= date('d M Y, h:i A', strtotime((string) ($attempt['submitted_at'] ?: $attempt['started_at']))) ?></span>
    </div>
    <h2 class="text-xl sm:text-2xl font-extrabold"><?= htmlspecialchars((string) $attempt['test_title'], ENT_QUOTES, 'UTF-8') ?></h2>
  </div>

  <div class="flex flex-wrap items-center gap-2.5">
    <button type="button" onclick="toggleSolLang()" id="solLangBtn"
      class="px-3.5 py-2 rounded-xl bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-bold transition">
      Switch to हिंदी
    </button>
    <button type="button" onclick="toggleReattemptMode()" id="reattemptBtn"
      class="px-3.5 py-2 rounded-xl <?= $reattemptMode ? 'bg-emerald-500 hover:bg-emerald-600' : 'bg-[#F97316] hover:bg-orange-600' ?> text-white text-xs font-bold shadow transition">
      <?= $reattemptMode ? 'Smart Re-Attempt Mode: ON' : 'Smart Re-Attempt Mode: OFF' ?>
    </button>
  </div>
</section>

<!-- 6-Card KPI Row -->
<section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-6 gap-4">
  <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Total Score</div>
    <div class="text-xl sm:text-2xl font-black text-[#0F3D2E] mt-1"><?= number_format((float) $attempt['score'], 2) ?> <span class="text-xs font-bold text-slate-400">/ <?= number_format((float) $attempt['total_marks'], 0) ?></span></div>
    <div class="text-[11px] text-slate-400 mt-0.5">Topper: <?= number_format($topperScore, 2) ?></div>
  </div>
  <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">All-India Rank</div>
    <div class="text-2xl font-black text-[#F97316] mt-1">#<?= (int) ($attempt['air_rank'] ?: 1) ?></div>
    <div class="text-[11px] text-slate-400 mt-0.5">Percentile: <?= number_format((float) $attempt['percentile'], 1) ?>%</div>
  </div>
  <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Accuracy</div>
    <div class="text-2xl font-black text-emerald-600 mt-1"><?= number_format($displayAccuracy, 1) ?>%</div>
    <div class="text-[11px] text-slate-400 mt-0.5"><?= $attemptedTotal ?> Attempted</div>
  </div>
  <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-emerald-600">Correct</div>
    <div class="text-2xl font-black text-emerald-600 mt-1"><?= $correctCount ?></div>
    <div class="text-[11px] text-slate-400 mt-0.5">of <?= $totalQuestionsCount ?> Qs</div>
  </div>
  <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-red-600">Incorrect</div>
    <div class="text-2xl font-black text-red-600 mt-1"><?= $incorrectCount ?></div>
    <div class="text-[11px] text-slate-400 mt-0.5">Negative applied</div>
  </div>
  <div class="bg-white p-4 rounded-2xl border border-slate-200 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Unattempted</div>
    <div class="text-2xl font-black text-slate-700 mt-1"><?= $unattemptedCount ?></div>
    <div class="text-[11px] text-slate-400 mt-0.5">Avg <?= $avgTimePerQ ?>s / Q</div>
  </div>
</section>

<!-- 2-Column Analytics Grid (Proportional Chart + Topper & Difficulty Breakdown) -->
<section class="grid lg:grid-cols-12 gap-6 items-start">
  <!-- Left Card: Compact Doughnut Chart -->
  <div class="lg:col-span-5 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs">
    <div class="flex items-center justify-between mb-3">
      <h3 class="font-extrabold text-[#0F3D2E] text-base">Attempt Summary</h3>
      <span class="text-xs font-semibold text-slate-400"><?= $totalQuestionsCount ?> Total Qs</span>
    </div>
    <div class="h-56 flex items-center justify-center">
      <canvas id="summaryChart" class="max-h-56"></canvas>
    </div>
  </div>

  <!-- Right Card: Compare with Topper & Difficulty Breakdown -->
  <div class="lg:col-span-7 bg-white p-5 rounded-2xl border border-slate-200 shadow-xs space-y-5">
    <div>
      <h3 class="font-extrabold text-[#0F3D2E] text-base mb-3">Compare with Topper</h3>
      <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="bg-[#F4F8F6] text-slate-500 uppercase">
            <tr>
              <th class="p-2.5 rounded-l-lg">Metric</th>
              <th class="p-2.5 text-[#0F3D2E] font-extrabold">You</th>
              <th class="p-2.5">Test Topper</th>
              <th class="p-2.5 rounded-r-lg">Avg Aspirant</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <tr>
              <td class="p-2.5 font-semibold text-slate-700">Score</td>
              <td class="p-2.5 font-extrabold text-[#0F3D2E]"><?= number_format((float) $attempt['score'], 2) ?></td>
              <td class="p-2.5 font-bold text-emerald-700"><?= number_format($topperScore, 2) ?></td>
              <td class="p-2.5 text-slate-600"><?= number_format($avgScore, 2) ?></td>
            </tr>
            <tr>
              <td class="p-2.5 font-semibold text-slate-700">Accuracy %</td>
              <td class="p-2.5 font-extrabold text-[#0F3D2E]"><?= number_format((float) $attempt['accuracy_pct'], 1) ?>%</td>
              <td class="p-2.5 font-bold text-emerald-700"><?= number_format($topperAcc, 1) ?>%</td>
              <td class="p-2.5 text-slate-600"><?= number_format($avgAcc, 1) ?>%</td>
            </tr>
            <tr>
              <td class="p-2.5 font-semibold text-slate-700">Avg Time / Q</td>
              <td class="p-2.5 font-extrabold text-[#0F3D2E]"><?= $avgTimePerQ ?>s</td>
              <td class="p-2.5 text-slate-500">—</td>
              <td class="p-2.5 text-slate-500">—</td>
            </tr>
          </tbody>
        </table>
      </div>
    </div>

    <div>
      <h4 class="text-xs font-extrabold uppercase tracking-wider text-slate-500 mb-2.5">Difficulty Breakdown</h4>
      <div class="grid grid-cols-3 gap-3 text-xs">
        <?php foreach (['easy' => 'bg-emerald-50 border-emerald-200 text-emerald-800', 'medium' => 'bg-amber-50 border-amber-200 text-amber-800', 'hard' => 'bg-rose-50 border-rose-200 text-rose-800'] as $dKey => $dCls):
          $ds = $diffStats[$dKey];
          $dAcc = $ds['attempted'] > 0 ? round(($ds['correct'] / $ds['attempted']) * 100) : 0;
        ?>
          <div class="p-3 rounded-xl border <?= $dCls ?>">
            <div class="font-extrabold uppercase text-[10px]"><?= $dKey ?> (<?= $ds['total'] ?> Qs)</div>
            <div class="text-base font-black mt-0.5"><?= $dAcc ?>% Acc</div>
            <div class="text-[11px] opacity-80"><?= $ds['correct'] ?>/<?= $ds['attempted'] ?> correct</div>
          </div>
        <?php endforeach; ?>
      </div>
    </div>
  </div>
</section>

<!-- Detailed PYQ Solutions -->
<section class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <h2 class="text-lg font-extrabold text-[#0F3D2E]">Detailed PYQ Solutions</h2>
    <div class="flex flex-wrap gap-2 text-xs" id="solFilterTabs">
      <button type="button" onclick="setSolFilter('all')" data-f="all" class="sol-filter px-3.5 py-1.5 rounded-xl bg-[#0F3D2E] text-white font-bold">
        All (<?= count($questionsList) ?>)
      </button>
      <button type="button" onclick="setSolFilter('correct')" data-f="correct" class="sol-filter px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold">
        Correct (<?= $correctCount ?>)
      </button>
      <button type="button" onclick="setSolFilter('incorrect')" data-f="incorrect" class="sol-filter px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold">
        Incorrect (<?= $incorrectCount ?>)
      </button>
      <button type="button" onclick="setSolFilter('unattempted')" data-f="unattempted" class="sol-filter px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold">
        Unattempted (<?= $unattemptedCount ?>)
      </button>
      <button type="button" onclick="setSolFilter('bookmarked')" data-f="bookmarked" class="sol-filter px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold">
        Bookmarked (<span id="solBmTabCount"><?= $bookmarkedCount ?></span>)
      </button>
    </div>
  </div>

  <div id="solutionsList" class="space-y-4"></div>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  const attemptId = <?= (int) $attemptId ?>;
  const questionsData = <?= json_encode($questionsList, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  const reattemptChoicesKey = `pyqlab_reattempt_choices_${attemptId}`;
  let solFilter = 'all';
  let solLang = 'en';
  let reattemptMode = <?= $reattemptMode ? 'true' : 'false' ?>;
  let reattemptChoices = {};
  if (reattemptMode) {
    try {
      const savedChoices = JSON.parse(localStorage.getItem(reattemptChoicesKey) || '{}');
      if (savedChoices && typeof savedChoices === 'object') reattemptChoices = savedChoices;
    } catch {}
  }

  // Attempt Summary Doughnut Chart
  new Chart(document.getElementById('summaryChart'), {
    type: 'doughnut',
    data: {
      labels: ['Correct', 'Incorrect', 'Unattempted'],
      datasets: [{
        data: [<?= $correctCount ?>, <?= $incorrectCount ?>, <?= $unattemptedCount ?>],
        backgroundColor: ['#10B981', '#EF4444', '#CBD5E1'],
        borderWidth: 0,
      }]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      cutout: '66%',
      plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, font: { size: 11, weight: 'bold' } } } }
    }
  });

  function toggleSolLang() {
    solLang = solLang === 'en' ? 'hi' : 'en';
    document.getElementById('solLangBtn').textContent = solLang === 'en' ? 'Switch to हिंदी' : 'Switch to English';
    renderSolutions();
  }

  function applyReattemptBtnUI() {
    const btn = document.getElementById('reattemptBtn');
    if (!btn) return;
    btn.textContent = reattemptMode ? 'Smart Re-Attempt Mode: ON' : 'Smart Re-Attempt Mode: OFF';
    btn.className = reattemptMode
      ? 'px-3.5 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-600 text-white text-xs font-bold shadow transition'
      : 'px-3.5 py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold shadow transition';
  }

  async function toggleReattemptMode() {
    const prevMode = reattemptMode;
    const nextMode = !prevMode;
    reattemptMode = nextMode;
    reattemptChoices = {};
    if (!nextMode) {
      localStorage.removeItem(reattemptChoicesKey);
    }
    applyReattemptBtnUI();
    renderSolutions();

    try {
      const res = await fetch(`results.php?attempt_id=${attemptId}&ajax_reattempt=1`, {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ reattempt_mode: nextMode ? 1 : 0 })
      });
      const data = await res.json().catch(() => ({ success: false }));
      if (!res.ok || !data.success) {
        throw new Error(data.error || 'Failed to save Smart Re-Attempt Mode');
      }
      reattemptMode = !!data.reattempt_mode;
      applyReattemptBtnUI();
    } catch (err) {
      reattemptMode = prevMode;
      applyReattemptBtnUI();
      renderSolutions();
      showToast(err.message || 'Could not persist Re-Attempt Mode', 'error');
    }
  }

  function setSolFilter(f) {
    solFilter = f;
    document.querySelectorAll('.sol-filter').forEach(btn => {
      const active = btn.dataset.f === f;
      btn.className = active
        ? 'sol-filter px-3.5 py-1.5 rounded-xl bg-[#0F3D2E] text-white font-bold'
        : 'sol-filter px-3.5 py-1.5 rounded-xl bg-white border border-slate-200 text-slate-700 font-bold hover:border-[#0F3D2E]';
    });
    renderSolutions();
  }

  function pickReattempt(qId, optKey) {
    reattemptChoices[qId] = optKey;
    try {
      localStorage.setItem(reattemptChoicesKey, JSON.stringify(reattemptChoices));
    } catch {}
    renderSolutions();
  }

  async function toggleBookmarkStar(qId, paperId) {
    try {
      const res = await fetch(`results.php?attempt_id=${attemptId}&ajax_bookmark=1`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ question_id: qId, paper_id: paperId })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Bookmark failed');
      const item = questionsData.find(x => x.id === qId);
      if (item) item.is_bookmarked = !!data.bookmarked;
      const bmTotal = questionsData.filter(x => x.is_bookmarked).length;
      document.getElementById('solBmTabCount').textContent = String(bmTotal);
      const sidebarBm = document.getElementById('bmCount');
      if (sidebarBm) sidebarBm.textContent = String(bmTotal);
      renderSolutions();
      showToast(data.bookmarked ? 'Question bookmarked!' : 'Bookmark removed');
    } catch (err) {
      showToast(err.message || 'Could not update bookmark', 'error');
    }
  }

  function renderSolutions() {
    const filtered = questionsData.filter(q => {
      if (solFilter === 'correct') return q.status === 'correct';
      if (solFilter === 'incorrect') return q.status === 'incorrect';
      if (solFilter === 'unattempted') return q.status === 'unattempted';
      if (solFilter === 'bookmarked') return q.is_bookmarked;
      return true;
    });

    const container = document.getElementById('solutionsList');
    if (!filtered.length) {
      container.innerHTML = '<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No questions in this filter.</div>';
      return;
    }

    container.innerHTML = filtered.map(q => {
      const qText = (solLang === 'hi' && q.question_hi) ? q.question_hi : q.question_en;
      const opts = (solLang === 'hi' && q.options_hi && Object.keys(q.options_hi).length) ? q.options_hi : q.options_en;
      const expText = (solLang === 'hi' && q.explanation_hi) ? q.explanation_hi : q.explanation_en;

      const statusBadge = q.status === 'correct'
        ? '<span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold">Correct</span>'
        : q.status === 'incorrect'
        ? '<span class="px-2.5 py-0.5 rounded-full bg-red-100 text-red-700 text-[11px] font-bold">Incorrect</span>'
        : '<span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold">Unattempted</span>';

      const revealAnswer = !reattemptMode || Boolean(reattemptChoices[q.id]);
      const chosenOpt = reattemptMode ? (reattemptChoices[q.id] || null) : q.user_answer;

      return `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-2">
              <span class="px-2.5 py-0.5 rounded-lg bg-[#0F3D2E] text-white text-xs font-extrabold">Q${q.q_no}</span>
              ${statusBadge}
              <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 text-[10px] font-bold uppercase">${escapeHtml(q.difficulty)}</span>
              ${q.time_spent_seconds ? `<span class="text-[11px] text-slate-400">${q.time_spent_seconds}s</span>` : ''}
            </div>
            <button type="button" onclick="toggleBookmarkStar(${q.id}, ${q.paper_id})"
              class="px-3 py-1 rounded-lg border text-xs font-bold transition ${q.is_bookmarked ? 'bg-amber-50 border-amber-300 text-amber-700' : 'bg-white border-slate-200 text-slate-500 hover:border-amber-300'}">
              ${q.is_bookmarked ? '★ Bookmarked' : '☆ Bookmark'}
            </button>
          </div>

          <div class="text-sm sm:text-[15px] font-semibold text-slate-900 whitespace-pre-line leading-relaxed">${escapeHtml(qText)}</div>

          <div class="grid sm:grid-cols-2 gap-2.5 text-xs sm:text-sm">
            ${['A', 'B', 'C', 'D'].map(k => {
              let cls = 'bg-slate-50 border-slate-200 text-slate-800';
              if (revealAnswer) {
                if (k === q.correct_option) cls = 'bg-emerald-50 border-emerald-400 text-emerald-900 font-bold';
                else if (chosenOpt === k && k !== q.correct_option) cls = 'bg-red-50 border-red-300 text-red-800 font-semibold';
              } else if (chosenOpt === k) {
                cls = 'bg-amber-50 border-amber-400 text-amber-900 font-bold';
              }
              const clickAttr = reattemptMode ? `onclick="pickReattempt(${q.id}, '${k}')"` : '';
              return `
                <div ${clickAttr} class="p-3 rounded-xl border ${cls} ${reattemptMode ? 'cursor-pointer hover:border-[#F97316]' : ''} flex items-start gap-2">
                  <span class="font-extrabold">(${k})</span>
                  <span>${escapeHtml(opts?.[k] || '')}</span>
                </div>
              `;
            }).join('')}
          </div>

          ${revealAnswer ? `
            <details class="bg-[#F4F8F6] rounded-xl border border-slate-200 p-3.5 text-xs" open>
              <summary class="font-extrabold text-[#0F3D2E] cursor-pointer">
                Official Explanation • Correct Answer: (${escapeHtml(q.correct_option)})${q.user_answer ? ` • Your Answer: (${escapeHtml(q.user_answer)})` : ''}
              </summary>
              <p class="mt-2 text-slate-700 leading-relaxed whitespace-pre-line">${escapeHtml(expText || 'Official explanation will be updated soon.')}</p>
            </details>
          ` : `
            <div class="text-xs font-semibold text-amber-700 bg-amber-50 border border-amber-200 rounded-xl px-3.5 py-2">
              Smart Re-Attempt Mode active — select an option above to reveal the official answer &amp; explanation.
            </div>
          `}
        </div>
      `;
    }).join('');
  }

  renderSolutions();
</script>
