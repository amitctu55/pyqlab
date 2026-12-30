<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

$sessionUserId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

// Handle POST Actions (Discard single in-progress attempt OR Clear Everything)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $sessionUserId > 0) {
    if (!pyqlab_verify_csrf()) {
        $_SESSION['att_flash'] = 'Security token expired. Please refresh and try again.';
        header('Location: student_attempts.php');
        exit;
    }
    $postAction = (string) ($_POST['action'] ?? '');

    if ($postAction === 'discard_attempt') {
        $attId = (int) ($_POST['attempt_id'] ?? 0);
        if ($attId > 0) {
            $chk = $pdo->prepare('SELECT id FROM test_attempts WHERE id = ? AND user_id = ? AND status = "in_progress" LIMIT 1');
            $chk->execute([$attId, $sessionUserId]);
            if ($chk->fetch()) {
                $pdo->prepare('DELETE FROM student_answers WHERE attempt_id = ?')->execute([$attId]);
                $pdo->prepare('DELETE FROM test_attempts WHERE id = ? AND user_id = ?')->execute([$attId, $sessionUserId]);
                $_SESSION['att_flash'] = "Discarded in-progress attempt #{$attId}.";
            }
        }
        header('Location: student_attempts.php');
        exit;
    }

    if ($postAction === 'clear_everything') {
        try {
            $pdo->beginTransaction();
            $delAns = $pdo->prepare(
                'DELETE sa FROM student_answers sa
                 INNER JOIN test_attempts ta ON ta.id = sa.attempt_id
                 WHERE ta.user_id = ?'
            );
            $delAns->execute([$sessionUserId]);

            $delAtt = $pdo->prepare('DELETE FROM test_attempts WHERE user_id = ?');
            $delAtt->execute([$sessionUserId]);
            $deletedCount = $delAtt->rowCount();

            $pdo->commit();
            $_SESSION['att_flash'] = $deletedCount > 0
                ? "Cleared all {$deletedCount} test attempt(s) and answer history from your account."
                : 'Your attempt history is already empty.';
        } catch (Throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $_SESSION['att_flash'] = 'Could not clear attempt history. Please try again.';
        }
        header('Location: student_attempts.php');
        exit;
    }
}

$pageTitle = 'My Attempts & Analytics — PYQLAB';
$pageBreadcrumb = 'My Attempts & Analytics';
$pageHeading = 'My Test Attempts & AIR Analytics';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';

$attFlash = $_SESSION['att_flash'] ?? null;
unset($_SESSION['att_flash']);

// 1. Fetch all attempts for this student (with aggregated answer counts)
$attStmt = $pdo->prepare(
    'SELECT ta.*, t.title AS test_title, t.slug AS test_slug, t.total_marks, t.duration_minutes,
            e.code AS exam_code, e.name AS exam_name,
            COALESCE(ta.paper_id, (SELECT ep.id FROM exam_papers ep WHERE ep.test_id = t.id LIMIT 1)) AS resolved_paper_id,
            (SELECT COUNT(*) FROM test_questions tq WHERE tq.test_id = ta.test_id) AS total_qs,
            (SELECT COUNT(*) FROM student_answers sa WHERE sa.attempt_id = ta.id AND sa.selected_option IS NOT NULL) AS answered_qs,
            (SELECT COALESCE(SUM(sa.time_spent_seconds), 0) FROM student_answers sa WHERE sa.attempt_id = ta.id) AS total_time_sec
     FROM test_attempts ta
     JOIN tests t ON t.id = ta.test_id
     JOIN exams e ON e.id = t.exam_id
     WHERE ta.user_id = ?
     ORDER BY ta.id DESC'
);
$attStmt->execute([$userId]);
$attempts = $attStmt->fetchAll();

// 2. Consolidate attempts by Paper (test_id) so each paper appears once
$groupedPapers = [];
$completedTestIds = [];
$inProgressTestIds = [];

foreach ($attempts as $a) {
    $tId = (int) $a['test_id'];
    $isInProg = ($a['status'] === 'in_progress');
    if ($isInProg) {
        $inProgressTestIds[$tId] = (int) $a['id'];
    } else {
        $completedTestIds[$tId] = (int) ($completedTestIds[$tId] ?? $a['id']);
    }

    if (!isset($groupedPapers[$tId])) {
        $groupedPapers[$tId] = [
            'test_id' => $tId,
            'test_title' => (string) $a['test_title'],
            'test_slug' => (string) ($a['test_slug'] ?? ''),
            'exam_code' => strtoupper((string) $a['exam_code']),
            'exam_name' => (string) $a['exam_name'],
            'total_marks' => (float) $a['total_marks'],
            'duration_minutes' => (int) $a['duration_minutes'],
            'resolved_paper_id' => (int) ($a['resolved_paper_id'] ?? 0),
            'attempts' => [],
            'completed_count' => 0,
            'in_progress' => null,
            'best_score' => null,
            'latest_completed' => null,
        ];
    }

    $groupedPapers[$tId]['attempts'][] = $a;
    if ($isInProg && $groupedPapers[$tId]['in_progress'] === null) {
        $groupedPapers[$tId]['in_progress'] = $a;
    } elseif (!$isInProg) {
        $groupedPapers[$tId]['completed_count']++;
        $sc = (float) $a['score'];
        if ($groupedPapers[$tId]['best_score'] === null || $sc > $groupedPapers[$tId]['best_score']) {
            $groupedPapers[$tId]['best_score'] = $sc;
        }
        if ($groupedPapers[$tId]['latest_completed'] === null) {
            $groupedPapers[$tId]['latest_completed'] = $a;
        }
    }
}

// 3. Overall Summary KPIs
$totalPapersAttempted = count($groupedPapers);
$totalAttempts = count($attempts);
$completedAttempts = array_values(array_filter($attempts, static fn ($a) => $a['status'] !== 'in_progress'));
$completedCount = count($completedAttempts);

$avgScore = 0.0;
$bestScore = null;
$bestScoreTotal = 0.0;
$avgAcc = 0.0;
$bestRank = null;

if ($completedCount > 0) {
    $avgScore = array_sum(array_map(static fn ($a) => (float) $a['score'], $completedAttempts)) / $completedCount;
    $avgAcc = array_sum(array_map(static fn ($a) => (float) $a['accuracy_pct'], $completedAttempts)) / $completedCount;
    foreach ($completedAttempts as $ca) {
        $sc = (float) $ca['score'];
        if ($bestScore === null || $sc > $bestScore) {
            $bestScore = $sc;
            $bestScoreTotal = (float) $ca['total_marks'];
        }
    }
    $ranks = array_filter(array_map(static fn ($a) => $a['air_rank'] ? (int) $a['air_rank'] : null, $completedAttempts));
    $bestRank = !empty($ranks) ? min($ranks) : null;
}

// 4. Most Wrong Questions Query (fast GROUP BY with indexed joins)
$wrongQuestions = [];
$wrongExams = [];
$wrongSubjects = [];

try {
    $wqStmt = $pdo->prepare(
        'SELECT sa.question_id,
                COUNT(*) AS wrong_count,
                SUBSTRING_INDEX(GROUP_CONCAT(sa.selected_option ORDER BY sa.id DESC), ",", 1) AS last_selected_option,
                MAX(ta.id) AS last_attempt_id,
                COALESCE(ec.exam_code, e.code, "EXAM") AS exam_code,
                COALESCE(NULLIF(pq.subject_name, ""), sub.name, "General Studies") AS subject_name,
                COALESCE(top.name, "") AS topic_name,
                COALESCE(ywp.paper_title, t.title) AS paper_title,
                COALESCE(pq.question_en, q.question_en) AS question_en,
                COALESCE(pq.question_hi, q.question_hi) AS question_hi,
                pq.options_json AS pq_options_json,
                q.options_en AS q_options_en,
                COALESCE(pq.correct_option, q.correct_option) AS correct_option,
                COALESCE(pq.explanation_en, q.explanation_en) AS explanation_en,
                COALESCE(pq.explanation_hi, q.explanation_hi) AS explanation_hi
         FROM student_answers sa
         JOIN test_attempts ta ON ta.id = sa.attempt_id
         JOIN tests t ON t.id = ta.test_id
         LEFT JOIN exams e ON e.id = t.exam_id
         LEFT JOIN pyq_questions pq ON pq.id = sa.question_id
         LEFT JOIN year_wise_papers ywp ON ywp.id = pq.paper_id
         LEFT JOIN exam_categories ec ON ec.id = pq.exam_category_id
         LEFT JOIN questions q ON q.id = sa.question_id AND pq.id IS NULL
         LEFT JOIN subjects sub ON sub.id = q.subject_id
         LEFT JOIN topics top ON top.id = q.topic_id
         WHERE ta.user_id = ?
           AND sa.is_correct = 0
           AND sa.selected_option IS NOT NULL
         GROUP BY sa.question_id
         ORDER BY wrong_count DESC, last_attempt_id DESC
         LIMIT 60'
    );
    $wqStmt->execute([$userId]);
    foreach ($wqStmt->fetchAll() as $wq) {
        $qTextEn = trim(strip_tags((string) ($wq['question_en'] ?? '')));
        if ($qTextEn === '') {
            continue;
        }
        $opts = [];
        if (!empty($wq['pq_options_json'])) {
            $decoded = json_decode((string) $wq['pq_options_json'], true) ?: [];
            $opts = $decoded['en'] ?? $decoded;
        } elseif (!empty($wq['q_options_en'])) {
            $opts = json_decode((string) $wq['q_options_en'], true) ?: [];
        }

        $exCode = strtoupper(str_replace('_', ' ', (string) $wq['exam_code']));
        $subjName = trim((string) $wq['subject_name']) ?: 'General Studies';
        $topicName = trim((string) $wq['topic_name']);
        $wrongExams[$exCode] = ($wrongExams[$exCode] ?? 0) + 1;
        $wrongSubjects[$subjName] = ($wrongSubjects[$subjName] ?? 0) + 1;

        $wrongQuestions[] = [
            'question_id' => (int) $wq['question_id'],
            'wrong_count' => (int) $wq['wrong_count'],
            'last_selected' => strtoupper((string) $wq['last_selected_option']),
            'correct_option' => strtoupper((string) ($wq['correct_option'] ?? '')),
            'exam_code' => $exCode,
            'subject_name' => $subjName,
            'topic_name' => $topicName,
            'paper_title' => (string) $wq['paper_title'],
            'question_en' => (string) $wq['question_en'],
            'question_hi' => (string) ($wq['question_hi'] ?? ''),
            'options' => $opts,
            'explanation_en' => (string) ($wq['explanation_en'] ?? ''),
            'explanation_hi' => (string) ($wq['explanation_hi'] ?? ''),
        ];
    }
} catch (Throwable) {}
?>

<?php if ($attFlash): ?>
  <div class="p-4 rounded-2xl bg-emerald-50 border border-emerald-200 text-emerald-900 text-xs font-bold flex items-center justify-between">
    <span><?= htmlspecialchars((string) $attFlash, ENT_QUOTES, 'UTF-8') ?></span>
    <button type="button" onclick="this.parentElement.remove()" class="text-base leading-none">&times;</button>
  </div>
<?php endif; ?>

<!-- Top Action Header -->
<section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-wrap items-center justify-between gap-4">
  <div>
    <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#F97316]">One-Attempt-Per-Paper &amp; Analytics</div>
    <h2 class="text-xl font-extrabold text-[#0F3D2E]">My Attempts, Marks &amp; Weak-Area Review</h2>
  </div>
  <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
    <a href="student.php" class="px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-[#0F3D2E] hover:bg-emerald-100 transition">
      My Subscribed Papers
    </a>
    <a href="courses.php" class="px-3.5 py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white transition">
      + Browse Courses
    </a>
    <?php if ($totalAttempts > 0): ?>
      <button type="button" onclick="openClearModal()"
              class="px-3.5 py-2 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 transition">
        Clear Everything
      </button>
    <?php endif; ?>
  </div>
</section>

<!-- Summary KPI Cards -->
<section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Total Papers Attempted</div>
    <div class="text-2xl font-black text-[#0F3D2E] mt-1"><?= $totalPapersAttempted ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Total Attempts</div>
    <div class="text-2xl font-black text-[#1E3A8A] mt-1"><?= $totalAttempts ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Average Score</div>
    <div class="text-2xl font-black text-emerald-600 mt-1">
      <?= $completedCount > 0 ? number_format($avgScore, 1) : '—' ?>
      <?php if ($completedCount > 0): ?>
        <span class="text-xs font-bold text-slate-400 ml-1">(<?= number_format($avgAcc, 1) ?>% acc)</span>
      <?php endif; ?>
    </div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Best Score</div>
    <div class="text-2xl font-black text-[#F97316] mt-1">
      <?= $bestScore !== null ? number_format($bestScore, 1) . ($bestScoreTotal > 0 ? ' / ' . number_format($bestScoreTotal, 0) : '') : '—' ?>
      <?php if ($bestRank): ?>
        <span class="text-xs font-bold text-slate-500 ml-1">• AIR #<?= $bestRank ?></span>
      <?php endif; ?>
    </div>
  </div>
</section>

<!-- Primary View Switcher: Attempted Papers vs Most Wrong Questions -->
<div class="flex flex-wrap items-center gap-2 border-b border-slate-200 pb-3">
  <button type="button" id="tabBtnAttempts" onclick="switchMainTab('attempts')"
          class="px-4 py-2.5 rounded-xl bg-[#0F3D2E] text-white text-xs font-extrabold transition">
    Consolidated Attempted Papers (<?= $totalPapersAttempted ?>)
  </button>
  <button type="button" id="tabBtnWrong" onclick="switchMainTab('wrong')"
          class="px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-extrabold transition">
    Most Wrong Questions (<?= count($wrongQuestions) ?>)
  </button>
</div>

<!-- ==================== TAB 1: CONSOLIDATED ATTEMPTS ==================== -->
<div id="panelAttempts" class="space-y-6">

  <!-- Filter & Search Bar -->
  <section class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
    <div class="flex flex-wrap gap-2 text-xs">
      <button type="button" onclick="setAttStatusFilter('all')" data-st="all" class="att-tab px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold">All Papers (<?= $totalPapersAttempted ?>)</button>
      <button type="button" onclick="setAttStatusFilter('completed')" data-st="completed" class="att-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold">Completed</button>
      <button type="button" onclick="setAttStatusFilter('in_progress')" data-st="in_progress" class="att-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold">In Progress</button>
    </div>
    <div class="flex flex-wrap items-center gap-2 text-xs">
      <select id="attExamFilter" onchange="filterAttemptsList()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] font-semibold">
        <option value="">All Exams</option>
        <option value="UPSC">UPSC</option>
        <option value="UPPSC">UPPSC</option>
        <option value="BPSC">BPSC</option>
        <option value="UGC NET">UGC NET</option>
      </select>
      <input type="text" id="attSearch" oninput="filterAttemptsList()" placeholder="Search paper title..." class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] outline-none">
    </div>
  </section>

  <!-- Consolidated Paper Cards -->
  <section class="space-y-4" id="attemptsContainer">
    <?php if (empty($groupedPapers)): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-3">
        <div class="text-base font-extrabold text-[#0F3D2E]">No test attempts recorded yet</div>
        <p class="text-xs text-slate-500">Start your first timed PYQ paper from the Test Series page.</p>
        <a href="test-series.php" class="inline-block px-5 py-2.5 rounded-xl bg-[#F97316] text-white text-xs font-bold">Browse Test Series &rarr;</a>
      </div>
    <?php else: ?>
      <?php foreach ($groupedPapers as $gp):
        $inProg = $gp['in_progress'];
        $latestComp = $gp['latest_completed'];
        $hasCompleted = $gp['completed_count'] > 0;
        $totalAttForPaper = count($gp['attempts']);
        $cardStatus = $inProg ? 'in_progress' : 'completed';
        if (preg_match('/^ywp-(\d+)$/', (string) ($gp['test_slug'] ?? ''), $ywpMatch)) {
            $cbtUrl = 'exam-simulator.php?ywp_id=' . (int) $ywpMatch[1];
        } elseif ($gp['resolved_paper_id'] > 0) {
            $cbtUrl = 'exam-simulator.php?paper_id=' . $gp['resolved_paper_id'];
        } else {
            $cbtUrl = 'exam-simulator.php?test_id=' . $gp['test_id'];
        }
      ?>
        <div class="att-card bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-4"
             data-status="<?= $cardStatus ?>"
             data-exam="<?= htmlspecialchars($gp['exam_code'], ENT_QUOTES, 'UTF-8') ?>"
             data-search="<?= htmlspecialchars(strtolower($gp['test_title'] . ' ' . $gp['exam_code']), ENT_QUOTES, 'UTF-8') ?>">

          <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
            <div class="space-y-1.5 min-w-0">
              <div class="flex flex-wrap items-center gap-2 text-xs">
                <span class="px-2.5 py-0.5 rounded-lg bg-[#0F3D2E] text-white font-extrabold uppercase">
                  <?= htmlspecialchars($gp['exam_code'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <span class="px-2.5 py-0.5 rounded-full bg-blue-50 text-[#1E3A8A] border border-blue-200 font-extrabold">
                  Attempts: <?= $totalAttForPaper ?>
                </span>
                <?php if ($inProg): ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold">In Progress</span>
                <?php endif; ?>
                <?php if ($hasCompleted): ?>
                  <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">✓ Attempted</span>
                <?php endif; ?>
              </div>

              <h3 class="text-base font-extrabold text-[#0F3D2E] truncate">
                <?= htmlspecialchars($gp['test_title'], ENT_QUOTES, 'UTF-8') ?>
              </h3>

              <?php if ($latestComp): ?>
                <div class="flex flex-wrap gap-3 text-xs font-semibold">
                  <span class="text-[#0F3D2E]">
                    Best / Latest Score: <strong><?= number_format((float) $gp['best_score'], 2) ?> / <?= number_format($gp['total_marks'], 0) ?></strong>
                  </span>
                  <span class="text-emerald-700">Correct: <strong><?= (int) $latestComp['correct_count'] ?></strong></span>
                  <span class="text-rose-600">Incorrect: <strong><?= (int) $latestComp['incorrect_count'] ?></strong></span>
                  <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold">
                    AIR #<?= (int) ($latestComp['air_rank'] ?: 1) ?> • <?= number_format((float) $latestComp['accuracy_pct'], 1) ?>% Acc
                  </span>
                </div>
              <?php elseif ($inProg): ?>
                <?php
                  $remMin = floor(((int) $inProg['time_remaining_seconds']) / 60);
                  $remSec = ((int) $inProg['time_remaining_seconds']) % 60;
                ?>
                <div class="flex flex-wrap gap-4 text-xs text-slate-600 font-semibold">
                  <span>Progress: <strong class="text-[#0F3D2E]"><?= (int) $inProg['answered_qs'] ?> / <?= max(1, (int) $inProg['total_qs']) ?> Answered</strong></span>
                  <span>Time Remaining: <strong class="text-[#F97316] font-mono"><?= sprintf('%02d:%02d', $remMin, $remSec) ?></strong></span>
                </div>
              <?php endif; ?>
            </div>

            <!-- Action Buttons (One-Attempt-Per-Paper enforced) -->
            <div class="flex flex-wrap items-center gap-2 shrink-0 text-xs">
              <?php if ($inProg): ?>
                <a href="<?= htmlspecialchars($cbtUrl, ENT_QUOTES, 'UTF-8') ?>"
                   class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-bold shadow-xs transition">
                  Resume Test &rarr;
                </a>
                <form method="POST" onsubmit="return confirm('Discard this in-progress attempt? All saved answers for this attempt will be lost.');">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pyqlab_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="discard_attempt">
                  <input type="hidden" name="attempt_id" value="<?= (int) $inProg['id'] ?>">
                  <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 text-rose-700 font-bold transition">
                    Discard
                  </button>
                </form>
              <?php endif; ?>

              <?php if ($latestComp): ?>
                <a href="results.php?attempt_id=<?= (int) $latestComp['id'] ?>"
                   class="px-4 py-2.5 rounded-xl bg-[#0F3D2E] hover:bg-[#14533D] text-white font-bold transition">
                  View Detailed Solutions &rarr;
                </a>
                <?php if (!$inProg): ?>
                  <a href="<?= htmlspecialchars($cbtUrl, ENT_QUOTES, 'UTF-8') ?>"
                     class="px-3.5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-bold shadow-xs transition">
                    Re-Attempt Paper &rarr;
                  </a>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>

          <!-- Per-Attempt Marks Breakdown (Expandable) -->
          <details class="border-t border-slate-100 pt-3 group">
            <summary class="cursor-pointer text-xs font-bold text-[#1E3A8A] hover:underline select-none flex items-center justify-between">
              <span>Show Per-Attempt Marks &amp; History (<?= $totalAttForPaper ?>)</span>
              <span class="text-[11px] text-slate-400 font-normal">Click to expand</span>
            </summary>
            <div class="mt-3 space-y-2">
              <?php
                $chronological = array_reverse($gp['attempts']);
                foreach ($chronological as $idx => $attItem):
                  $attNum = $idx + 1;
                  $isAttInProg = ($attItem['status'] === 'in_progress');
                  $attDate = date('d M Y, h:i A', strtotime((string) ($attItem['submitted_at'] ?: $attItem['started_at'])));
              ?>
                <div class="rounded-xl bg-[#F8FAFC] border border-slate-200 px-3.5 py-2.5 flex flex-wrap items-center justify-between gap-2 text-xs">
                  <div class="flex flex-wrap items-center gap-2.5">
                    <span class="font-extrabold text-[#0F3D2E]">Attempt #<?= $attNum ?></span>
                    <?php if ($isAttInProg): ?>
                      <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[11px]">In Progress</span>
                    <?php else: ?>
                      <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-extrabold text-[11px]">
                        <?= number_format((float) $attItem['score'], 2) ?> / <?= number_format((float) $attItem['total_marks'], 0) ?>
                      </span>
                      <span class="text-slate-600 font-semibold"><?= number_format((float) $attItem['accuracy_pct'], 1) ?>% Acc</span>
                      <span class="text-slate-500">
                        (✓ <?= (int) $attItem['correct_count'] ?> &bull; ✗ <?= (int) $attItem['incorrect_count'] ?> &bull; – <?= (int) $attItem['unattempted_count'] ?>)
                      </span>
                    <?php endif; ?>
                    <span class="text-slate-400 text-[11px]"><?= $attDate ?></span>
                  </div>

                  <div>
                    <?php if ($isAttInProg): ?>
                      <a href="<?= htmlspecialchars($cbtUrl, ENT_QUOTES, 'UTF-8') ?>" class="font-bold text-[#F97316] hover:underline">Resume &rarr;</a>
                    <?php else: ?>
                      <a href="results.php?attempt_id=<?= (int) $attItem['id'] ?>" class="font-bold text-[#1E3A8A] hover:underline">Result &amp; Solutions &rarr;</a>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </details>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </section>

</div>

<!-- ==================== TAB 2: MOST WRONG QUESTIONS ==================== -->
<div id="panelWrong" class="hidden space-y-5">
  <?php if (empty($wrongQuestions)): ?>
    <section class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-3">
      <div class="text-base font-extrabold text-[#0F3D2E]">No wrong answers recorded yet</div>
      <p class="text-xs text-slate-500">Once you submit tests, any questions you miss will appear here segmented by Exam and Subject for targeted revision.</p>
    </section>
  <?php else: ?>
    <!-- Segmentation Filter Pills (Exam & Subject) -->
    <section class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="text-xs font-extrabold text-[#0F3D2E]">
          Filter by Exam / Subject
          <span class="text-slate-400 font-semibold ml-1">(Sorted by most frequently missed)</span>
        </div>
        <input type="text" id="wrongSearchInput" oninput="filterWrongQuestions()" placeholder="Search question or topic..."
               class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F8FAFC] text-xs outline-none w-full sm:w-64">
      </div>

      <div class="flex flex-wrap gap-1.5 text-xs" id="wrongSegmentPills">
        <button type="button" onclick="setWrongSegment('all', 'all')" data-seg-btn="all"
                class="px-3 py-1.5 rounded-xl bg-[#0F3D2E] text-white font-bold transition">
          All (<?= count($wrongQuestions) ?>)
        </button>
        <?php foreach ($wrongExams as $exName => $exCnt): ?>
          <button type="button" onclick="setWrongSegment('exam', <?= htmlspecialchars(json_encode($exName), ENT_QUOTES, 'UTF-8') ?>)"
                  data-seg-btn="exam:<?= htmlspecialchars($exName, ENT_QUOTES, 'UTF-8') ?>"
                  class="px-3 py-1.5 rounded-xl bg-[#F8FAFC] border border-slate-200 text-slate-700 font-bold hover:border-slate-400 transition">
            Exam: <?= htmlspecialchars($exName, ENT_QUOTES, 'UTF-8') ?> (<?= $exCnt ?>)
          </button>
        <?php endforeach; ?>
        <?php foreach ($wrongSubjects as $subName => $subCnt): ?>
          <button type="button" onclick="setWrongSegment('subject', <?= htmlspecialchars(json_encode($subName), ENT_QUOTES, 'UTF-8') ?>)"
                  data-seg-btn="subject:<?= htmlspecialchars($subName, ENT_QUOTES, 'UTF-8') ?>"
                  class="px-3 py-1.5 rounded-xl bg-blue-50 border border-blue-200 text-[#1E3A8A] font-bold hover:bg-blue-100 transition">
            <?= htmlspecialchars($subName, ENT_QUOTES, 'UTF-8') ?> (<?= $subCnt ?>)
          </button>
        <?php endforeach; ?>
      </div>
    </section>

    <!-- Wrong Questions Grid -->
    <div id="wrongQuestionsList" class="grid md:grid-cols-2 gap-4">
      <?php foreach ($wrongQuestions as $idx => $wq):
        $plainQ = trim(strip_tags($wq['question_en']));
        $shortQ = mb_strlen($plainQ) > 180 ? (mb_substr($plainQ, 0, 180) . '...') : $plainQ;
      ?>
        <div class="wq-card bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between space-y-4"
             data-exam="<?= htmlspecialchars($wq['exam_code'], ENT_QUOTES, 'UTF-8') ?>"
             data-subject="<?= htmlspecialchars($wq['subject_name'], ENT_QUOTES, 'UTF-8') ?>"
             data-search="<?= htmlspecialchars(strtolower($plainQ . ' ' . $wq['subject_name'] . ' ' . $wq['topic_name'] . ' ' . $wq['paper_title']), ENT_QUOTES, 'UTF-8') ?>">
          <div class="space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="px-2 py-0.5 rounded bg-[#0F3D2E] text-white font-extrabold"><?= htmlspecialchars($wq['exam_code'], ENT_QUOTES, 'UTF-8') ?></span>
                <span class="px-2 py-0.5 rounded bg-blue-50 text-[#1E3A8A] border border-blue-200 font-bold"><?= htmlspecialchars($wq['subject_name'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($wq['topic_name'] !== ''): ?>
                  <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-600 font-semibold"><?= htmlspecialchars($wq['topic_name'], ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              </div>
              <span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 font-extrabold">
                Missed <?= $wq['wrong_count'] ?> time<?= $wq['wrong_count'] === 1 ? '' : 's' ?>
              </span>
            </div>

            <div class="text-[11px] font-semibold text-slate-400 truncate">
              Paper: <?= htmlspecialchars($wq['paper_title'], ENT_QUOTES, 'UTF-8') ?>
            </div>

            <p class="text-sm font-semibold text-[#0F172A] leading-relaxed">
              <?= htmlspecialchars($shortQ, ENT_QUOTES, 'UTF-8') ?>
            </p>
          </div>

          <div class="pt-3 border-t border-slate-100 flex items-center justify-between gap-2 text-xs">
            <div class="flex items-center gap-2">
              <span class="px-2 py-0.5 rounded bg-rose-50 text-rose-700 font-bold">Your Answer: <?= htmlspecialchars($wq['last_selected'], ENT_QUOTES, 'UTF-8') ?></span>
              <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-700 font-bold">Correct: <?= htmlspecialchars($wq['correct_option'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
            <button type="button" onclick="openSolutionModal(<?= $idx ?>)"
                    class="px-3.5 py-2 rounded-xl bg-[#1E3A8A] hover:bg-blue-900 text-white font-bold transition shrink-0">
              Review Solution &rarr;
            </button>
          </div>
        </div>
      <?php endforeach; ?>
    </div>

    <div id="wrongEmptyState" class="hidden bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs font-semibold text-slate-500">
      No wrong questions match your current filter.
    </div>
  <?php endif; ?>
</div>

<!-- Clear Everything Confirmation Modal -->
<div id="clearHistoryModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl border border-slate-200 max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between">
      <h3 class="text-lg font-extrabold text-rose-700">Clear All Attempt History?</h3>
      <button type="button" onclick="closeClearModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
    </div>
    <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
      This will permanently delete all <strong><?= $totalAttempts ?></strong> test attempt(s) and your saved answer history from your account. Once cleared, papers will be unlocked to attempt again.
    </p>
    <div class="flex items-center justify-end gap-2 pt-2">
      <button type="button" onclick="closeClearModal()" class="px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-xs font-bold">
        Cancel
      </button>
      <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(pyqlab_csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
        <input type="hidden" name="action" value="clear_everything">
        <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 hover:bg-rose-700 text-white text-xs font-extrabold">
          Yes, Clear Everything
        </button>
      </form>
    </div>
  </div>
</div>

<!-- Wrong Question Solution Review Modal -->
<div id="solutionModal" class="hidden fixed inset-0 z-50 bg-slate-950/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl border border-slate-200 max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl space-y-4">
    <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3">
      <div>
        <div id="solModalMeta" class="text-[11px] font-extrabold uppercase tracking-wider text-[#1E3A8A]"></div>
        <h3 id="solModalPaper" class="text-sm font-extrabold text-[#0F3D2E] mt-0.5"></h3>
      </div>
      <button type="button" onclick="closeSolutionModal()" class="text-slate-400 hover:text-slate-700 text-xl leading-none">&times;</button>
    </div>

    <div id="solModalQuestion" class="text-sm font-semibold text-[#0F172A] leading-relaxed whitespace-pre-line"></div>
    <div id="solModalQuestionHi" class="hidden text-sm text-slate-600 leading-relaxed whitespace-pre-line border-l-2 border-slate-200 pl-3"></div>

    <div id="solModalOptions" class="space-y-2 text-xs"></div>

    <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-4 space-y-1.5">
      <div class="text-xs font-extrabold text-emerald-900 uppercase tracking-wider">Explanation</div>
      <div id="solModalExplanation" class="text-xs sm:text-sm text-emerald-950 leading-relaxed whitespace-pre-line"></div>
    </div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  const wrongQuestionsData = <?= json_encode($wrongQuestions, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  let attStatusFilter = 'all';
  let wrongSegType = 'all';
  let wrongSegVal = 'all';

  function switchMainTab(tab) {
    const isAttempts = tab === 'attempts';
    document.getElementById('panelAttempts').classList.toggle('hidden', !isAttempts);
    document.getElementById('panelWrong').classList.toggle('hidden', isAttempts);
    document.getElementById('tabBtnAttempts').className = isAttempts
      ? 'px-4 py-2.5 rounded-xl bg-[#0F3D2E] text-white text-xs font-extrabold transition'
      : 'px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-extrabold transition';
    document.getElementById('tabBtnWrong').className = !isAttempts
      ? 'px-4 py-2.5 rounded-xl bg-[#0F3D2E] text-white text-xs font-extrabold transition'
      : 'px-4 py-2.5 rounded-xl bg-white border border-slate-200 text-slate-700 hover:bg-slate-50 text-xs font-extrabold transition';
  }

  function setAttStatusFilter(st) {
    attStatusFilter = st;
    document.querySelectorAll('.att-tab').forEach(btn => {
      const active = btn.dataset.st === st;
      btn.className = active
        ? 'att-tab px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold'
        : 'att-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold';
    });
    filterAttemptsList();
  }

  function filterAttemptsList() {
    const ex = document.getElementById('attExamFilter').value.toUpperCase();
    const q = document.getElementById('attSearch').value.trim().toLowerCase();
    document.querySelectorAll('.att-card').forEach(card => {
      const stOk = attStatusFilter === 'all' || card.dataset.status === attStatusFilter;
      const exOk = !ex || card.dataset.exam === ex;
      const qOk = !q || (card.dataset.search || '').includes(q);
      card.classList.toggle('hidden', !(stOk && exOk && qOk));
    });
  }

  function setWrongSegment(type, val) {
    wrongSegType = type;
    wrongSegVal = val;
    const key = type === 'all' ? 'all' : (type + ':' + val);
    document.querySelectorAll('[data-seg-btn]').forEach(btn => {
      const isAct = btn.getAttribute('data-seg-btn') === key;
      btn.className = isAct
        ? 'px-3 py-1.5 rounded-xl bg-[#0F3D2E] text-white font-bold transition'
        : 'px-3 py-1.5 rounded-xl bg-[#F8FAFC] border border-slate-200 text-slate-700 font-bold hover:border-slate-400 transition';
    });
    filterWrongQuestions();
  }

  function filterWrongQuestions() {
    const inp = document.getElementById('wrongSearchInput');
    const q = inp ? inp.value.trim().toLowerCase() : '';
    let visible = 0;
    document.querySelectorAll('.wq-card').forEach(card => {
      let segOk = true;
      if (wrongSegType === 'exam') segOk = card.dataset.exam === wrongSegVal;
      else if (wrongSegType === 'subject') segOk = card.dataset.subject === wrongSegVal;
      const qOk = !q || (card.dataset.search || '').includes(q);
      const show = segOk && qOk;
      card.classList.toggle('hidden', !show);
      if (show) visible++;
    });
    const empty = document.getElementById('wrongEmptyState');
    if (empty) empty.classList.toggle('hidden', visible > 0);
  }

  function openClearModal() {
    document.getElementById('clearHistoryModal')?.classList.remove('hidden');
  }
  function closeClearModal() {
    document.getElementById('clearHistoryModal')?.classList.add('hidden');
  }

  function openSolutionModal(idx) {
    const item = wrongQuestionsData[idx];
    if (!item) return;

    document.getElementById('solModalMeta').textContent =
      item.exam_code + ' • ' + item.subject_name + (item.topic_name ? ' • ' + item.topic_name : '') + ' (Missed ' + item.wrong_count + 'x)';
    document.getElementById('solModalPaper').textContent = item.paper_title;
    document.getElementById('solModalQuestion').textContent = item.question_en.replace(/<[^>]+>/g, '');

    const hiEl = document.getElementById('solModalQuestionHi');
    if (item.question_hi && item.question_hi.trim() !== '') {
      hiEl.textContent = item.question_hi.replace(/<[^>]+>/g, '');
      hiEl.classList.remove('hidden');
    } else {
      hiEl.classList.add('hidden');
    }

    const optsEl = document.getElementById('solModalOptions');
    optsEl.innerHTML = '';
    const opts = item.options || {};
    ['A', 'B', 'C', 'D'].forEach(letter => {
      if (!opts[letter]) return;
      const isCorrect = item.correct_option === letter;
      const isSelected = item.last_selected === letter;
      let cls = 'rounded-xl border px-3.5 py-2.5 flex items-center justify-between gap-2 ';
      if (isCorrect) cls += 'bg-emerald-50 border-emerald-300 text-emerald-900 font-bold';
      else if (isSelected) cls += 'bg-rose-50 border-rose-300 text-rose-900 font-bold';
      else cls += 'bg-slate-50 border-slate-200 text-slate-700';

      const row = document.createElement('div');
      row.className = cls;

      const left = document.createElement('span');
      left.textContent = letter + ') ' + String(opts[letter]).replace(/<[^>]+>/g, '');
      row.appendChild(left);

      if (isCorrect || isSelected) {
        const tag = document.createElement('span');
        tag.className = 'text-[10px] uppercase font-extrabold shrink-0';
        tag.textContent = isCorrect ? '✓ Correct' : '✗ Your Choice';
        row.appendChild(tag);
      }
      optsEl.appendChild(row);
    });

    const exp = (item.explanation_en || item.explanation_hi || 'No detailed explanation available for this question.').replace(/<[^>]+>/g, '');
    document.getElementById('solModalExplanation').textContent = exp;
    document.getElementById('solutionModal').classList.remove('hidden');
  }

  function closeSolutionModal() {
    document.getElementById('solutionModal')?.classList.add('hidden');
  }
</script>
