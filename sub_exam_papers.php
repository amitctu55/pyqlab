<?php
declare(strict_types=1);

$subExamId = (int) ($_GET['sub_exam_id'] ?? 0);
if ($subExamId <= 0) {
    header('Location: student.php');
    exit;
}

$pageTitle = 'Year-Wise Papers — PYQLAB';
$pageBreadcrumb = 'My Subscribed Papers / Year-Wise Papers';
$pageHeading = 'Year-Wise Papers';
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
               AND REPLACE(REPLACE(UPPER(c.exam_category), "_", " "), "/", " ") = REPLACE(REPLACE(UPPER(ec.exam_code), "_", " "), "/", " ")
               AND (REPLACE(REPLACE(UPPER(c.sub_course_name), "_", " "), "/", " ") = REPLACE(REPLACE(UPPER(se.sub_exam_code), "_", " "), "/", " ")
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
    header('Location: subscribed-papers.php');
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
$hasPaidSub = false;

if ($accessProfile['has_all_pass']) {
    $isAuthorized = true;
    $hasPaidSub = true;
    $validUntil = $accessProfile['active_pass']['valid_until'] ?? null;
} elseif (($subExam['access_type'] ?? 'paid') === 'free') {
    $isAuthorized = true;
} elseif ($courseId > 0 && !empty($accessProfile['unlocked_course_ids'][$courseId])) {
    $isAuthorized = true;
    $hasPaidSub = true;
} elseif (!empty($accessProfile['unlocked_exams'][$examCodeClean])) {
    $isAuthorized = true;
    $hasPaidSub = true;
}

// Resolve exact validity date from activeSubs if matched
foreach ($activeSubs as $sub) {
    $subType = strtolower((string) ($sub['item_type'] ?? ''));
    $rawId = trim((string) ($sub['item_id'] ?? ''));
    $nameUpper = str_replace(['_', '/'], ' ', strtoupper((string) ($sub['item_name'] ?? '')));
    $subCodeNorm = str_replace(['_', '/'], ' ', strtoupper($subCode));
    if (($subType === 'sub_exam' && ctype_digit($rawId) && (int) $rawId === $subExamId)
        || ($courseId > 0 && ctype_digit($rawId) && (int) $rawId === $courseId)
        || (str_contains($nameUpper, $examCodeClean) && str_contains($nameUpper, $subCodeNorm))) {
        $isAuthorized = true;
        $hasPaidSub = true;
        $validUntil = $sub['valid_until'] ?? $validUntil;
        break;
    }
}

if (!$isAuthorized) {
    $_SESSION['portal_error'] = "You do not have an active subscription for {$examCodeClean} {$subCode}. Please unlock it to access all papers.";
    header('Location: subscribed-papers.php');
    exit;
}

// 3. Map student's attempts for year_wise_papers
$ywpAttemptMap = [];
try {
    $attStmt = $pdo->prepare(
        'SELECT ta.id, ta.status, ta.score, t.slug, t.total_marks, ta.paper_id
         FROM test_attempts ta
         JOIN tests t ON t.id = ta.test_id
         WHERE ta.user_id = ?
         ORDER BY ta.id DESC'
    );
    $attStmt->execute([$userId]);
    foreach ($attStmt->fetchAll() as $ar) {
        $yId = 0;
        if (preg_match('/^ywp-(\d+)$/', (string) ($ar['slug'] ?? ''), $m)) {
            $yId = (int) $m[1];
        } elseif (!empty($ar['paper_id'])) {
            $yId = (int) $ar['paper_id'];
        }
        if ($yId > 0) {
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

// 4. Fetch ONLY actual DB year_wise_papers for this sub_exam_id
$paperCards = [];
$liveCount = 0;
$minYear = null;
$maxYear = null;
$hasHindiAny = false;

$pStmt = $pdo->prepare(
    'SELECT ywp.id, ywp.paper_title, ywp.paper_year, ywp.duration_mins, ywp.total_marks, ywp.negative_marks, ywp.is_live,
            (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS q_count,
            (SELECT SUM(CASE WHEN COALESCE(NULLIF(TRIM(pq.question_hi), ""), "") != "" THEN 1 ELSE 0 END)
             FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS hi_count
     FROM year_wise_papers ywp
     WHERE ywp.sub_exam_id = ? AND ywp.status = "published" AND ywp.is_live = 1
     ORDER BY ywp.paper_year DESC, ywp.id DESC'
);
$pStmt->execute([$subExamId]);
foreach ($pStmt->fetchAll() as $row) {
    $yr = (int) $row['paper_year'];
    $qCount = (int) $row['q_count'];
    $hiCount = (int) ($row['hi_count'] ?? 0);
    $isLivePaper = ($qCount > 0 && (int) $row['is_live'] === 1);
    if ($isLivePaper) {
        $liveCount++;
    }
    if ($hiCount > 0) {
        $hasHindiAny = true;
    }
    if ($yr > 0) {
        $minYear = ($minYear === null) ? $yr : min($minYear, $yr);
        $maxYear = ($maxYear === null) ? $yr : max($maxYear, $yr);
    }
    $paperCards[] = [
        'id'        => (int) $row['id'],
        'year'      => $yr,
        'title'     => (string) $row['paper_title'],
        'q_count'   => $qCount,
        'has_hindi' => ($hiCount > 0),
        'duration'  => (int) $row['duration_mins'],
        'marks'     => (float) $row['total_marks'],
        'neg'       => (float) $row['negative_marks'],
        'is_ready'  => $isLivePaper,
        'attempt'   => $ywpAttemptMap[(int) $row['id']] ?? null,
    ];
}

$yearRangeLabel = '';
if ($minYear !== null && $maxYear !== null) {
    $yearRangeLabel = ($minYear === $maxYear) ? (string) $minYear : "{$minYear}–{$maxYear}";
}
?>

<!-- Breadcrumb & Back Navigation -->
<div class="flex flex-wrap items-center justify-between gap-3">
  <a href="subscribed-papers.php"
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
          <?= $hasPaidSub ? '✓ Subscribed &amp; Active' : '✓ Free Access' ?>
        </span>
        <?php if ($hasHindiAny): ?>
          <span class="px-2 py-0.5 rounded-md bg-blue-50 text-[#2563EB] text-[10px] font-bold">EN / हिंदी</span>
        <?php elseif ($liveCount > 0): ?>
          <span class="px-2 py-0.5 rounded-md bg-blue-50 text-[#2563EB] text-[10px] font-bold">EN</span>
        <?php endif; ?>
      </div>
      <h2 class="text-xl sm:text-2xl font-extrabold text-[#0F172A]">
        <?= htmlspecialchars($examCodeClean . ' • ' . $subCode . ' — ' . $subExam['sub_exam_full_name'] . ($yearRangeLabel !== '' ? " ({$yearRangeLabel})" : ''), ENT_QUOTES, 'UTF-8') ?>
      </h2>
      <p class="text-xs text-slate-500 font-medium">
        <?= $liveCount ?> Live Paper<?= $liveCount === 1 ? '' : 's' ?> Ready &bull;
        <?= count($paperCards) ?> Total Paper<?= count($paperCards) === 1 ? '' : 's' ?> &bull;
        <?= !empty($validUntil) ? 'Valid till ' . date('d M Y', strtotime((string) $validUntil)) : ($hasPaidSub ? 'Lifetime Access' : 'Open Access') ?>
      </p>
    </div>

    <!-- Quick Year Filter & Search -->
    <div class="flex flex-wrap items-center gap-2.5 text-xs">
      <select id="yearStatusFilter" onchange="filterYearCards()"
              class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3 py-2 font-bold text-slate-700 outline-none focus:border-[#2563EB]">
        <option value="all">
          <?= $yearRangeLabel !== '' ? "All Years ({$yearRangeLabel})" : 'All Papers' ?> (<?= count($paperCards) ?>)
        </option>
        <option value="live">Live Papers Only (<?= $liveCount ?>)</option>
      </select>
      <input id="yearSearchInput" type="text" oninput="filterYearCards()" placeholder="Search year or title..."
             class="rounded-xl border border-slate-200 bg-[#F8FAFC] px-3.5 py-2 font-semibold text-slate-800 outline-none focus:border-[#2563EB] w-48">
    </div>
  </div>

  <?php if (empty($paperCards)): ?>
    <div class="rounded-2xl bg-slate-50 border border-dashed border-slate-200 p-10 text-center space-y-2">
      <div class="text-sm font-extrabold text-[#0F172A]">No papers added for this Sub-Exam yet</div>
      <p class="text-xs text-slate-500">Published year-wise papers will appear here automatically once added in Exam Studio.</p>
    </div>
  <?php else: ?>
    <!-- Dynamic DB Year-Wise Papers Grid -->
    <div id="yearPapersGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-4">
      <?php foreach ($paperCards as $pc):
        $isReady = $pc['is_ready'];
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
                <span>-<?= rtrim(rtrim(number_format($pc['neg'], 2, '.', ''), '0'), '.') ?: '0' ?> Neg</span>
                <span class="px-1.5 py-0.5 rounded bg-blue-50 text-[#2563EB] text-[10px] font-bold"><?= $pc['has_hindi'] ? 'EN / हिंदी' : 'EN' ?></span>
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
              <p class="text-[11px] text-slate-500">0 published questions uploaded yet for <?= $pc['year'] ?>.</p>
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
  <?php endif; ?>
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
