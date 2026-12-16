<?php
declare(strict_types=1);

$subExamId = (int) ($_GET['sub_exam_id'] ?? 0);
if ($subExamId <= 0) {
    header('Location: student.php');
    exit;
}

$pageTitle = 'Year-Wise Papers — PYQLAB';
$pageBreadcrumb = 'My Subscribed Papers / Year-Wise Papers';
$pageHeading = 'Year-Wise Papers (2011–2026)';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';
require_once __DIR__ . '/check_access.php';

// 1. Fetch requested Sub-Exam & Exam Category metadata
$seStmt = $pdo->prepare(
    'SELECT se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name, se.access_type,
            ec.exam_code, ec.exam_name,
            (SELECT c.id FROM courses c
             WHERE c.is_active = 1
               AND REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ")
               AND (REPLACE(UPPER(c.sub_course_name), "_", " ") = REPLACE(UPPER(se.sub_exam_code), "_", " ")
                    OR UPPER(c.title) LIKE CONCAT("%", UPPER(se.sub_exam_code), "%"))
             ORDER BY c.id ASC LIMIT 1) AS course_id
     FROM sub_exams se
     JOIN exam_categories ec ON ec.id = se.exam_category_id
     WHERE se.id = ? AND se.is_active = 1 AND ec.is_active = 1
     LIMIT 1'
);
$seStmt->execute([$subExamId]);
$subExam = $seStmt->fetch();

if (!$subExam) {
    $_SESSION['portal_error'] = 'Selected Sub-Exam was not found.';
    header('Location: student.php');
    exit;
}

$examCodeClean = str_replace('_', ' ', strtoupper((string) $subExam['exam_code']));
$subCode = (string) $subExam['sub_exam_code'];
$courseId = (int) ($subExam['course_id'] ?? 0);

// 2. Verify active subscription for this Sub-Exam
$accessProfile = getUserAccessProfile($pdo, $userId);
$activeSubs = getStudentActiveSubscriptions($pdo, $userId);
$validUntil = null;
$isAuthorized = false;

if ($accessProfile['has_all_pass']) {
    $isAuthorized = true;
    $validUntil = $accessProfile['active_pass']['valid_until'] ?? null;
} elseif (($subExam['access_type'] ?? 'paid') === 'free') {
    $isAuthorized = true;
} elseif ($courseId > 0 && !empty($accessProfile['unlocked_course_ids'][$courseId])) {
    $isAuthorized = true;
} elseif (!empty($accessProfile['unlocked_exams'][$examCodeClean])) {
    $isAuthorized = true;
}

// Resolve validity date from activeSubs if matched
foreach ($activeSubs as $sub) {
    $rawId = trim((string) ($sub['item_id'] ?? ''));
    $nameUpper = strtoupper((string) ($sub['item_name'] ?? ''));
    if (($courseId > 0 && ctype_digit($rawId) && (int) $rawId === $courseId)
        || (str_contains($nameUpper, $examCodeClean) && str_contains($nameUpper, strtoupper($subCode)))) {
        $isAuthorized = true;
        $validUntil = $sub['valid_until'] ?? $validUntil;
        break;
    }
}

if (!$isAuthorized) {
    $_SESSION['portal_error'] = "You do not have an active subscription for {$examCodeClean} {$subCode}. Please unlock it to access all 2011–2026 papers.";
    header('Location: student.php');
    exit;
}

// 3. Map student's attempts for year_wise_papers
$ywpAttemptMap = [];
try {
    $attStmt = $pdo->prepare(
        'SELECT ta.id, ta.status, ta.score, t.slug, t.total_marks
         FROM test_attempts ta
         JOIN tests t ON t.id = ta.test_id
         WHERE ta.user_id = ?
         ORDER BY ta.id DESC'
    );
    $attStmt->execute([$userId]);
    foreach ($attStmt->fetchAll() as $ar) {
        if (preg_match('/^ywp-(\d+)$/', (string) ($ar['slug'] ?? ''), $m)) {
            $yId = (int) $m[1];
            $st = (string) $ar['status'];
            if (!isset($ywpAttemptMap[$yId]) || $st === 'in_progress') {
                $ywpAttemptMap[$yId] = [
                    'attempt_id'  => (int) $ar['id'],
                    'status'      => $st,
                    'score'       => (float) $ar['score'],
                    'total_marks' => (float) $ar['total_marks'],
                ];
            }
        }
    }
} catch (Throwable) {}

// 4. Fetch published year_wise_papers for this sub_exam_id (2026 down to 2011)
$papersByYear = [];
$liveCount = 0;
$pStmt = $pdo->prepare(
    'SELECT ywp.id, ywp.paper_title, ywp.paper_year, ywp.duration_mins, ywp.total_marks, ywp.negative_marks,
            (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS q_count
     FROM year_wise_papers ywp
     WHERE ywp.sub_exam_id = ? AND ywp.status = "published"
     ORDER BY ywp.paper_year DESC, ywp.id DESC'
);
$pStmt->execute([$subExamId]);
foreach ($pStmt->fetchAll() as $row) {
    $yr = (int) $row['paper_year'];
    $qCount = (int) $row['q_count'];
    if ($qCount > 0) {
        $liveCount++;
    }
    $papersByYear[$yr] = [
        'id'       => (int) $row['id'],
        'year'     => $yr,
        'title'    => (string) $row['paper_title'],
        'q_count'  => $qCount,
        'duration' => (int) $row['duration_mins'],
        'marks'    => (float) $row['total_marks'],
        'neg'      => (float) $row['negative_marks'],
        'attempt'  => $ywpAttemptMap[(int) $row['id']] ?? null,
    ];
}

// Build complete 2026 -> 2011 roadmap list
$yearCards = [];
for ($yr = 2026; $yr >= 2011; $yr--) {
    if (isset($papersByYear[$yr])) {
        $yearCards[] = $papersByYear[$yr];
    } else {
        $yearCards[] = [
            'id'       => 0,
            'year'     => $yr,
            'title'    => "{$examCodeClean} {$subCode} {$yr} Paper",
            'q_count'  => 0,
            'duration' => 120,
            'marks'    => 200,
            'neg'      => 0.66,
            'attempt'  => null,
        ];
    }
}
?>

<!-- Breadcrumb & Back Navigation -->
<div class="flex flex-wrap items-center justify-between gap-3">
  <a href="student.php"
     class="inline-flex items-center gap-2 px-4 py-2 rounded-xl bg-white border border-slate-200 hover:border-[#2563EB] text-xs font-extrabold text-[#0F172A] hover:text-[#2563EB] shadow-xs transition">
    &larr; Back to My Subscribed Papers
  </a>
  <div class="text-xs font-semibold text-slate-500">
    My Subscribed Papers &rsaquo; <span class="font-bold text-[#0F172A]"><?= htmlspecialchars($examCodeClean . ' ' . $subCode, ENT_QUOTES, 'UTF-8') ?></span>
  </div>
</div>

<!-- Sub-Exam Header Card -->
<section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 shadow-xs space-y-5">
  <div class="flex flex-wrap items-start justify-between gap-4 border-b border-slate-100 pb-5">
    <div class="space-y-2">
      <div class="flex flex-wrap items-center gap-2">
        <span class="px-2.5 py-1 rounded-lg bg-[#2563EB] text-white text-[11px] font-extrabold uppercase">
          <?= htmlspecialchars($examCodeClean . ' • ' . $subCode, ENT_QUOTES, 'UTF-8') ?>
        </span>
        <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#10B981] text-[10px] font-extrabold uppercase">
          ✓ Subscribed &amp; Active
        </span>
        <span class="px-2 py-0.5 rounded-md bg-blue-50 text-[#2563EB] text-[10px] font-bold">EN / हिंदी</span>
      </div>
      <h2 class="text-xl sm:text-2xl font-extrabold text-[#0F172A]">
        <?= htmlspecialchars($examCodeClean . ' • ' . $subCode . ' — ' . $subExam['sub_exam_full_name'] . ' (2011–2026)', ENT_QUOTES, 'UTF-8') ?>
      </h2>
      <p class="text-xs text-slate-500 font-medium">
        <?= $liveCount ?> Live Paper<?= $liveCount === 1 ? '' : 's' ?> Ready &bull;
        <?= !empty($validUntil) ? 'Valid till ' . date('d M Y', strtotime((string) $validUntil)) : 'Lifetime Access' ?>
      </p>
    </div>

    <!-- Quick Year Filter & Search -->
    <div class="flex flex-wrap items-center gap-2.5 text-xs">
      <select id="yearStatusFilter" onchange="filterYearCards()"
              class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-2 font-bold text-slate-700 outline-none focus:border-[#2563EB]">
        <option value="all">All Years (2011–2026)</option>
        <option value="live">Live Papers Only (<?= $liveCount ?>)</option>
      </select>
      <input id="yearSearchInput" type="text" oninput="filterYearCards()" placeholder="Search year (e.g. 2024)..."
             class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2 font-semibold text-slate-800 outline-none focus:border-[#2563EB] w-48">
    </div>
  </div>

  <!-- 2026 -> 2011 Year-Wise Papers Grid -->
  <div id="yearPapersGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
    <?php foreach ($yearCards as $pc):
      $isReady = ($pc['id'] > 0 && $pc['q_count'] > 0);
      $att = $pc['attempt'];
      $attStatus = $att['status'] ?? 'not_started';
      $launchUrl = 'exam-simulator.php?ywp_id=' . $pc['id'];
    ?>
      <div class="year-paper-card rounded-2xl border p-4 flex flex-col justify-between space-y-4 transition <?= $isReady ? 'border-slate-200 bg-white hover:border-[#2563EB] hover:shadow-md' : 'border-slate-200/80 bg-[#F8FAFC]' ?>"
           data-live="<?= $isReady ? '1' : '0' ?>"
           data-year="<?= $pc['year'] ?>"
           data-search="<?= htmlspecialchars(strtolower($pc['year'] . ' ' . $pc['title']), ENT_QUOTES, 'UTF-8') ?>">
        <div class="space-y-2.5">
          <div class="flex items-center justify-between gap-2">
            <span class="px-2.5 py-1 rounded-lg <?= $isReady ? 'bg-[#0F172A] text-white' : 'bg-slate-200 text-slate-600' ?> text-xs font-extrabold">
              <?= $pc['year'] ?>
            </span>
            <?php if ($isReady): ?>
              <span class="px-2.5 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-[#10B981] text-[10px] font-extrabold uppercase">
                ✓ Live Paper
              </span>
            <?php else: ?>
              <span class="px-2.5 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-extrabold uppercase">
                Coming Soon
              </span>
            <?php endif; ?>
          </div>

          <h3 class="font-extrabold text-sm text-[#0F172A] leading-snug">
            <?= htmlspecialchars($pc['title'], ENT_QUOTES, 'UTF-8') ?>
          </h3>

          <?php if ($isReady): ?>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] text-slate-500 font-semibold">
              <span><?= $pc['q_count'] ?> Qs</span>
              <span>&bull;</span>
              <span><?= $pc['duration'] ?> Mins</span>
              <span>&bull;</span>
              <span>-<?= $pc['neg'] ?> Neg</span>
              <span class="px-1.5 py-0.5 rounded bg-blue-50 text-[#2563EB] text-[10px] font-bold">EN / हिंदी</span>
            </div>

            <div class="pt-1 flex items-center justify-between text-[11px]">
              <?php if ($attStatus === 'in_progress'): ?>
                <span class="px-2 py-0.5 rounded-full bg-blue-100 text-[#2563EB] font-bold">In Progress</span>
              <?php elseif ($attStatus === 'submitted' || $attStatus === 'auto_submitted'): ?>
                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">
                  Completed &bull; <?= number_format((float) $att['score'], 1) ?>/<?= number_format((float) $att['total_marks'], 0) ?>
                </span>
                <a href="results.php?attempt_id=<?= (int) $att['attempt_id'] ?>" class="text-[#2563EB] font-bold hover:underline">Result &rarr;</a>
              <?php else: ?>
                <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 font-semibold">Not Started</span>
              <?php endif; ?>
            </div>
          <?php else: ?>
            <p class="text-[11px] text-slate-500">Questions for <?= $pc['year'] ?> are being digitized &amp; verified.</p>
          <?php endif; ?>
        </div>

        <?php if ($isReady): ?>
          <a href="<?= htmlspecialchars($launchUrl, ENT_QUOTES, 'UTF-8') ?>"
             class="block text-center py-2.5 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-extrabold transition">
            <?= $attStatus === 'in_progress' ? 'Resume Test &rarr;' : 'Start Test &rarr;' ?>
          </a>
        <?php else: ?>
          <button type="button" disabled
                  class="w-full py-2.5 rounded-xl bg-slate-200 text-slate-500 text-xs font-extrabold cursor-not-allowed">
            Coming Soon
          </button>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>

  <div id="noYearMatches" class="hidden py-10 text-center text-xs text-slate-500">
    No papers match your selected year or filter.
  </div>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  function filterYearCards() {
    const mode = document.getElementById('yearStatusFilter')?.value || 'all';
    const q = (document.getElementById('yearSearchInput')?.value || '').trim().toLowerCase();
    let visible = 0;
    document.querySelectorAll('.year-paper-card').forEach(card => {
      const liveMatch = (mode !== 'live') || card.dataset.live === '1';
      const textMatch = !q || (card.dataset.search || '').includes(q);
      const show = liveMatch && textMatch;
      card.classList.toggle('hidden', !show);
      if (show) visible++;
    });
    document.getElementById('noYearMatches')?.classList.toggle('hidden', visible > 0);
  }
</script>
