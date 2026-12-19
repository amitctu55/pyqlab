<?php
declare(strict_types=1);

$pageTitle = 'Live Test Series & Mock Tests — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';
require_once __DIR__ . '/includes/student_access.php';

$examIdParam = isset($_GET['exam_id']) ? (int) $_GET['exam_id'] : 0;
$examCodeParam = trim((string) ($_GET['exam'] ?? ''));
$subExamFilter = trim((string) ($_GET['sub_exam'] ?? ''));
$accessFilter = trim((string) ($_GET['access'] ?? ''));
$loggedUserId = (int) ($loggedUser['id'] ?? 0);

$exams = [];
$selectedExam = null;
$subExamPills = [];
$groupedSections = [];
$totalVisiblePapers = 0;
$userAttemptMap = []; // paper_id => ['id' => ..., 'status' => 'in_progress'|'submitted']

$examMetaMap = [
    'UPSC' => ['icon' => '🏛️', 'tag' => 'Union Public Service', 'desc' => 'Prelims GS, CSAT & CAPF bilingual PYQs with official keys and explanations.'],
    'UPPSC' => ['icon' => '📜', 'tag' => 'Uttar Pradesh PCS', 'desc' => 'UPPSC Prelims GS, CSAT & RO/ARO past papers with statement fact-checks.'],
    'BPSC' => ['icon' => '📘', 'tag' => 'Bihar Public Service', 'desc' => 'BPSC Combined Prelims & Bihar Special PYQs mapped to recent trends.'],
    'UGC NET' => ['icon' => '🎓', 'tag' => 'NTA UGC NET / JRF', 'desc' => 'Paper 1 & subject-wise previous year papers for JRF mastery.'],
    'CSAT' => ['icon' => '🧮', 'tag' => 'Aptitude & Comprehension', 'desc' => 'Timed CSAT reasoning, comprehension & numeracy practice sets.'],
    'CAPF' => ['icon' => '🛡️', 'tag' => 'Central Armed Police Forces', 'desc' => 'CAPF Assistant Commandant Paper 1 objective PYQs & mock tests.'],
    'NDA' => ['icon' => '⭐', 'tag' => 'National Defence Academy', 'desc' => 'NDA Mathematics & GAT timed test series with detailed solutions.'],
    'CDS' => ['icon' => '🎖️', 'tag' => 'Combined Defence Services', 'desc' => 'CDS English, GK & Elementary Maths previous year test papers.'],
];

try {
    // 1. Fetch all active exams that have at least 1 LIVE & published test series
    $exams = $pdo->query(
        'SELECT ec.id, ec.exam_code AS code, ec.exam_name AS name, ec.badge_icon, ec.logo,
                COUNT(DISTINCT se.id) AS sub_exam_count,
                COUNT(DISTINCT ywp.id) AS paper_count,
                COUNT(DISTINCT CASE WHEN (ywp.is_free_trial = 1 OR se.access_type = "free") THEN ywp.id END) AS free_count
         FROM exam_categories ec
         JOIN sub_exams se ON se.exam_category_id = ec.id AND se.is_active = 1
         JOIN year_wise_papers ywp ON ywp.sub_exam_id = se.id AND ywp.status = "published" AND ywp.is_live = 1
         WHERE ec.is_active = 1
         GROUP BY ec.id, ec.exam_code, ec.exam_name, ec.badge_icon, ec.logo
         HAVING paper_count > 0
         ORDER BY ec.id ASC'
    )->fetchAll();

    // Resolve selected exam from ?exam_id= or legacy ?exam=
    foreach ($exams as $ex) {
        if ($examIdParam > 0 && (int) $ex['id'] === $examIdParam) {
            $selectedExam = $ex;
            break;
        }
        if ($examIdParam === 0 && $examCodeParam !== '' && strcasecmp(str_replace('_', ' ', $examCodeParam), str_replace('_', ' ', (string) $ex['code'])) === 0) {
            $selectedExam = $ex;
            break;
        }
    }

    // 2. If an exam is selected, load its sub-exams, papers, access & student attempts
    if ($selectedExam !== null) {
        $selectedExamId = (int) $selectedExam['id'];

        if ($loggedUserId > 0) {
            $attStmt = $pdo->prepare(
                'SELECT id, paper_id, status
                 FROM test_attempts
                 WHERE user_id = ? AND paper_id IS NOT NULL
                 ORDER BY id DESC'
            );
            $attStmt->execute([$loggedUserId]);
            foreach ($attStmt->fetchAll() as $ar) {
                $pid = (int) $ar['paper_id'];
                if ($pid > 0 && !isset($userAttemptMap[$pid])) {
                    $userAttemptMap[$pid] = [
                        'id' => (int) $ar['id'],
                        'status' => (string) $ar['status'],
                    ];
                }
            }
        }

        // Dynamic Sub-Exam pills for selected exam (only live papers)
        $seStmt = $pdo->prepare(
            'SELECT se.id, ec.exam_code, ec.exam_name, se.sub_exam_code, se.sub_exam_full_name,
                    se.access_type, se.selling_price,
                    (SELECT COUNT(*) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id AND ywp.status = "published" AND ywp.is_live = 1) AS paper_count
             FROM sub_exams se
             JOIN exam_categories ec ON ec.id = se.exam_category_id
             WHERE ec.is_active = 1 AND se.is_active = 1 AND ec.id = ?
             ORDER BY se.id ASC'
        );
        $seStmt->execute([$selectedExamId]);
        $subExamPills = $seStmt->fetchAll();

        // Published & LIVE Year-Wise Papers for selected exam
        $ywpWhere = ['ywp.status = "published"', 'ywp.is_live = 1', 'ec.is_active = 1', 'se.is_active = 1', 'ec.id = ?'];
        $ywpParams = [$selectedExamId];
        if ($subExamFilter !== '') {
            $ywpWhere[] = 'UPPER(se.sub_exam_code) = UPPER(?)';
            $ywpParams[] = $subExamFilter;
        }

        $ywpStmt = $pdo->prepare(
            'SELECT ywp.id, ywp.paper_title AS title, ywp.paper_year, ywp.duration_mins AS duration_minutes,
                    ywp.total_marks, ywp.negative_marks AS negative_marking_ratio, ywp.is_free_trial, ywp.paper_price,
                    ec.id AS exam_cat_id, ec.exam_code, ec.exam_name,
                    se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name,
                    se.access_type AS sub_access_type, se.selling_price,
                    c.id AS course_id,
                    (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS question_count
             FROM year_wise_papers ywp
             JOIN exam_categories ec ON ec.id = ywp.exam_category_id
             JOIN sub_exams se ON se.id = ywp.sub_exam_id
             LEFT JOIN courses c ON REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ")
                                AND UPPER(c.sub_course_name) = UPPER(se.sub_exam_code)
             WHERE ' . implode(' AND ', $ywpWhere) . '
             ORDER BY se.id ASC, ywp.paper_year DESC, ywp.id DESC
             LIMIT 200'
        );
        $ywpStmt->execute($ywpParams);

        foreach ($ywpStmt->fetchAll() as $yr) {
            $ywpId = (int) $yr['id'];
            $examCode = str_replace('_', ' ', strtoupper((string) $yr['exam_code']));
            $subCode = (string) $yr['sub_exam_code'];
            $gKey = $examCode . '::' . $subCode;

            $acc = hasStudentTestAccess($pdo, $loggedUserId, 0, $ywpId, 0);
            $isFree = ((int) $yr['is_free_trial'] === 1) || ($yr['sub_access_type'] === 'free');
            $courseId = (int) ($yr['course_id'] ?: ($acc['sub_exam']['course_id'] ?? 0));
            $subPrice = ($yr['sub_access_type'] === 'free') ? 0.0 : (float) ($yr['selling_price'] ?? 499);
            $attemptInfo = $userAttemptMap[$ywpId] ?? null;

            if (!isset($groupedSections[$gKey])) {
                $groupedSections[$gKey] = [
                    'exam_code' => $examCode,
                    'exam_name' => (string) $yr['exam_name'],
                    'sub_exam_id' => (int) $yr['sub_exam_id'],
                    'sub_code' => $subCode,
                    'sub_full_name' => (string) $yr['sub_exam_full_name'],
                    'sub_access_type' => (string) $yr['sub_access_type'],
                    'selling_price' => $subPrice,
                    'course_id' => $courseId,
                    'papers' => [],
                ];
            }

            $groupedSections[$gKey]['papers'][] = [
                'id' => $ywpId,
                'title' => (string) $yr['title'],
                'year' => (int) $yr['paper_year'],
                'exam_code' => $examCode,
                'sub_code' => $subCode,
                'question_count' => (int) $yr['question_count'],
                'duration_minutes' => (int) $yr['duration_minutes'],
                'negative_marking_ratio' => (float) $yr['negative_marking_ratio'],
                'is_free' => $isFree,
                'allowed' => (bool) $acc['allowed'],
                'attempted' => $attemptInfo !== null,
                'attempt_status' => $attemptInfo['status'] ?? '',
                'attempt_id' => $attemptInfo['id'] ?? 0,
                'paper_price' => $yr['paper_price'] !== null ? (float) $yr['paper_price'] : null,
                'course_id' => $courseId,
                'selling_price' => $subPrice,
            ];
            $totalVisiblePapers++;
        }
    }
} catch (Throwable) {}

$buildExamUrl = static function (int $examId, array $overrides = []): string {
    $q = ['exam_id' => $examId];
    $sub = $overrides['sub_exam'] ?? ($_GET['sub_exam'] ?? '');
    $acc = $overrides['access'] ?? ($_GET['access'] ?? '');
    if ($sub !== '') $q['sub_exam'] = $sub;
    if ($acc !== '') $q['access'] = $acc;
    return 'test-series.php?' . http_build_query($q);
};
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-8">

<?php if ($selectedExam === null): ?>
  <!-- ==================== STEP 1: ALL EXAMS GRID ==================== -->
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">STEP 1 &bull; SELECT YOUR EXAM</div>
      <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Live Test Series &amp; Mock Tests</h1>
      <p class="text-sm sm:text-base text-[#475569] mt-1">Choose an exam below to explore its sub-exams, free demo tests, and full-length bilingual test series.</p>
    </div>

    <div class="w-full sm:w-72">
      <label for="examSearchInput" class="sr-only">Search exams</label>
      <input id="examSearchInput" type="search" placeholder="Search exams (e.g. UPSC, UPPSC...)"
             class="w-full px-4 py-2.5 rounded-xl bg-white border border-[#E2E8F0] text-sm text-[#0F172A] placeholder:text-[#94A3B8] focus:outline-none focus:border-[var(--accent-primary)]">
    </div>
  </div>

  <?php if (empty($exams)): ?>
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-10 text-center card-elevation">
      <div class="text-sm font-semibold text-[#64748B]">No active exams are available right now. Please check back soon.</div>
    </section>
  <?php else: ?>
    <div id="examsGrid" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 xl:grid-cols-4 gap-5">
      <?php foreach ($exams as $ex):
        $exId = (int) $ex['id'];
        $exCode = str_replace('_', ' ', strtoupper((string) $ex['code']));
        $exName = (string) $ex['name'];
        $meta = $examMetaMap[$exCode] ?? [
            'icon' => '📝',
            'tag' => 'Competitive Exam',
            'desc' => 'Timed bilingual PYQs & mock tests with negative marking and AIR analytics.',
        ];
        $badgeIcon = trim((string) ($ex['badge_icon'] ?? ''));
        $iconDisplay = $badgeIcon !== '' ? $badgeIcon : $meta['icon'];
        $exLogo = trim((string) ($ex['logo'] ?? ''));
        $paperCount = (int) $ex['paper_count'];
        $subCount = (int) $ex['sub_exam_count'];
        $freeCount = (int) $ex['free_count'];
      ?>
        <a href="test-series.php?exam_id=<?= $exId ?>"
           data-exam-card
           data-exam-search="<?= htmlspecialchars(strtolower($exCode . ' ' . $exName . ' ' . $meta['tag']), ENT_QUOTES, 'UTF-8') ?>"
           class="group bg-white rounded-3xl border border-[#E2E8F0] p-6 card-elevation accent-border-hover flex flex-col justify-between">
          <div>
            <div class="flex items-start justify-between gap-3 mb-4">
              <?php if ($exLogo !== ''): ?>
                <div class="w-12 h-12 rounded-2xl bg-white border border-[#E2E8F0] p-1.5 flex items-center justify-center shrink-0 overflow-hidden">
                  <img src="<?= htmlspecialchars($exLogo, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($exName, ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-contain">
                </div>
              <?php else: ?>
                <div class="w-12 h-12 rounded-2xl accent-soft-bg accent-text flex items-center justify-center text-2xl font-extrabold shrink-0">
                  <?= htmlspecialchars($iconDisplay, ENT_QUOTES, 'UTF-8') ?>
                </div>
              <?php endif; ?>
              <div class="flex flex-wrap items-center justify-end gap-1.5">
                <span class="px-2.5 py-0.5 rounded-md bg-[#081833] text-white text-[10px] font-extrabold uppercase">
                  <?= htmlspecialchars($exCode, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if ($freeCount > 0): ?>
                  <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">
                    Free Demo
                  </span>
                <?php endif; ?>
              </div>
            </div>

            <div class="text-[11px] font-bold uppercase tracking-wider accent-text"><?= htmlspecialchars($meta['tag'], ENT_QUOTES, 'UTF-8') ?></div>
            <h2 class="text-lg font-extrabold text-[#0F172A] mt-0.5 group-hover:text-[var(--accent-primary)] transition">
              <?= htmlspecialchars($exName, ENT_QUOTES, 'UTF-8') ?>
            </h2>
            <p class="text-xs text-[#64748B] mt-2 leading-relaxed">
              <?= htmlspecialchars($meta['desc'], ENT_QUOTES, 'UTF-8') ?>
            </p>
          </div>

          <div class="mt-5 pt-4 border-t border-[#E2E8F0] space-y-3">
            <div class="flex items-center justify-between text-xs font-semibold text-[#475569]">
              <span><?= $paperCount ?> Test<?= $paperCount === 1 ? '' : 's' ?> Available</span>
              <span><?= $subCount ?> Sub-Exam<?= $subCount === 1 ? '' : 's' ?></span>
            </div>
            <div class="w-full py-2.5 px-4 rounded-xl accent-bg text-white text-center text-xs font-bold">
              View Test Series &rarr;
            </div>
          </div>
        </a>
      <?php endforeach; ?>
    </div>

    <div id="examsEmptyState" class="hidden bg-white rounded-3xl border border-[#E2E8F0] p-10 text-center card-elevation">
      <div class="text-sm font-semibold text-[#64748B]">No exams match your search.</div>
    </div>
  <?php endif; ?>

<?php else:
  // ==================== STEP 2: SELECTED EXAM TEST SERIES ====================
  $selId = (int) $selectedExam['id'];
  $selCode = str_replace('_', ' ', strtoupper((string) $selectedExam['code']));
  $selName = (string) $selectedExam['name'];
  $selMeta = $examMetaMap[$selCode] ?? [
      'icon' => '📝',
      'tag' => 'Competitive Exam',
      'desc' => 'Attempt timed bilingual tests with real negative marking, question palette, and All-India Rank.',
  ];
  $selBadge = trim((string) ($selectedExam['badge_icon'] ?? ''));
  $selIcon = $selBadge !== '' ? $selBadge : $selMeta['icon'];
  $selLogo = trim((string) ($selectedExam['logo'] ?? ''));
?>

  <!-- Top Back Link & Quick-Switch Exam Tabs -->
  <div class="space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <a href="test-series.php"
         class="inline-flex items-center gap-2 px-3.5 py-2 rounded-xl bg-white border border-[#E2E8F0] hover:border-[#94A3B8] text-xs font-bold text-[#0F172A] transition">
        &larr; All Exams
      </a>

      <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold">
        <span class="text-[11px] uppercase tracking-wider text-[#64748B] mr-1 hidden sm:inline">Switch Exam:</span>
        <?php foreach ($exams as $ex):
          $eId = (int) $ex['id'];
          $eCode = str_replace('_', ' ', strtoupper((string) $ex['code']));
          $isCurrent = $eId === $selId;
        ?>
          <a href="test-series.php?exam_id=<?= $eId ?>"
             class="px-3 py-1.5 rounded-xl border transition <?= $isCurrent ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
            <?= htmlspecialchars($eCode, ENT_QUOTES, 'UTF-8') ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Selected Exam Banner -->
    <div class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-7 card-elevation flex flex-wrap items-center justify-between gap-4">
      <div class="flex items-center gap-4">
        <?php if ($selLogo !== ''): ?>
          <div class="w-14 h-14 rounded-2xl bg-white border border-[#E2E8F0] p-1.5 flex items-center justify-center shrink-0 overflow-hidden">
            <img src="<?= htmlspecialchars($selLogo, ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($selName, ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-contain">
          </div>
        <?php else: ?>
          <div class="w-14 h-14 rounded-2xl accent-soft-bg accent-text flex items-center justify-center text-3xl font-extrabold shrink-0">
            <?= htmlspecialchars($selIcon, ENT_QUOTES, 'UTF-8') ?>
          </div>
        <?php endif; ?>
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text"><?= htmlspecialchars($selCode . ' • ' . $selMeta['tag'], ENT_QUOTES, 'UTF-8') ?></div>
          <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0F172A] mt-0.5"><?= htmlspecialchars($selName, ENT_QUOTES, 'UTF-8') ?></h1>
          <p class="text-xs sm:text-sm text-[#475569] mt-1"><?= htmlspecialchars($selMeta['desc'], ENT_QUOTES, 'UTF-8') ?></p>
        </div>
      </div>

      <div class="flex items-center gap-2 text-xs font-bold">
        <span class="px-3 py-1.5 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A]">
          <?= count($subExamPills) ?> Sub-Exam<?= count($subExamPills) === 1 ? '' : 's' ?>
        </span>
        <span class="px-3 py-1.5 rounded-xl accent-soft-bg accent-text">
          <?= $totalVisiblePapers ?> Test<?= $totalVisiblePapers === 1 ? '' : 's' ?>
        </span>
      </div>
    </div>

    <!-- Sub-Exam Pills + Search & Status Filters -->
    <div class="bg-white rounded-2xl border border-[#E2E8F0] p-4 space-y-3">
      <?php if (!empty($subExamPills)): ?>
      <div class="flex flex-wrap items-center gap-2 text-xs">
        <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#64748B] mr-1">Sub-Exams:</span>
        <a href="<?= htmlspecialchars($buildExamUrl($selId, ['sub_exam' => '']), ENT_QUOTES, 'UTF-8') ?>"
           class="px-3 py-1.5 rounded-xl font-bold transition <?= $subExamFilter === '' ? 'bg-[#081833] text-white' : 'bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
          All Sub-Exams
        </a>
        <?php foreach ($subExamPills as $sp):
          $isSubActive = strcasecmp($subExamFilter, (string) $sp['sub_exam_code']) === 0;
        ?>
          <a href="<?= htmlspecialchars($buildExamUrl($selId, ['sub_exam' => $sp['sub_exam_code']]), ENT_QUOTES, 'UTF-8') ?>"
             class="px-3 py-1.5 rounded-xl font-bold transition <?= $isSubActive ? 'bg-[#081833] text-white' : 'bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
            <?= htmlspecialchars((string) $sp['sub_exam_code'], ENT_QUOTES, 'UTF-8') ?>
            <span class="ml-1 opacity-75">(<?= (int) $sp['paper_count'] ?>)</span>
          </a>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-[#E2E8F0]">
        <div class="w-full sm:w-72">
          <label for="testSearchInput" class="sr-only">Search tests</label>
          <input id="testSearchInput" type="search" placeholder="Search test by name or year..."
                 class="w-full px-3.5 py-2 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-xs font-medium text-[#0F172A] placeholder:text-[#94A3B8] focus:outline-none focus:border-[var(--accent-primary)]">
        </div>

        <div class="flex flex-wrap items-center gap-1.5 text-xs font-bold" id="statusFilterGroup">
          <?php
            $initAccess = in_array($accessFilter, ['free', 'locked', 'attempted'], true) ? $accessFilter : 'all';
            $filterBtns = [
                'all' => 'All',
                'free' => 'Free Demo',
                'locked' => 'Unlock / Paid',
                'attempted' => 'Attempted',
            ];
            foreach ($filterBtns as $fKey => $fLabel):
              $isAct = $initAccess === $fKey;
          ?>
            <button type="button" data-status-filter="<?= $fKey ?>"
                    class="px-3 py-1.5 rounded-xl border transition <?= $isAct ? 'accent-bg text-white border-transparent' : 'bg-[#F8FAFC] border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
              <?= htmlspecialchars($fLabel, ENT_QUOTES, 'UTF-8') ?>
            </button>
          <?php endforeach; ?>
        </div>
      </div>
    </div>
  </div>

  <!-- Grouped Sub-Exam Sections -->
  <?php if (empty($groupedSections)): ?>
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-10 text-center card-elevation">
      <div class="text-sm font-semibold text-[#64748B]">
        No published tests are available for <?= htmlspecialchars($selName, ENT_QUOTES, 'UTF-8') ?> yet.
        <a href="test-series.php" class="accent-text font-bold underline ml-1">Browse all exams</a>.
      </div>
    </section>
  <?php else: ?>
    <div id="sectionsContainer" class="space-y-8">
      <?php foreach ($groupedSections as $sec):
        $buyHref = $sec['course_id'] > 0
            ? ('checkout.php?type=course&id=' . (int) $sec['course_id'])
            : ('course_papers.php?sub_exam_id=' . (int) $sec['sub_exam_id']);
      ?>
      <section data-sub-section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#E2E8F0] pb-4">
          <div>
            <div class="flex flex-wrap items-center gap-2">
              <span class="px-2.5 py-0.5 rounded-md bg-[#081833] text-white text-[10px] font-extrabold uppercase">
                <?= htmlspecialchars($sec['exam_code'], ENT_QUOTES, 'UTF-8') ?>
              </span>
              <h2 class="text-lg sm:text-xl font-extrabold text-[#0F172A]">
                <?= htmlspecialchars($sec['exam_code'] . ' — ' . $sec['sub_code'] . ' (' . $sec['sub_full_name'] . ')', ENT_QUOTES, 'UTF-8') ?>
              </h2>
            </div>
            <p class="text-xs text-[#64748B] mt-1"><?= count($sec['papers']) ?> Paper(s) &bull; Sorted newest to oldest (2026 &rarr; 2011)</p>
          </div>

          <div class="flex items-center gap-2 text-xs">
            <?php if ($sec['sub_access_type'] === 'free'): ?>
              <span class="px-3 py-1.5 rounded-xl bg-emerald-100 text-emerald-800 font-extrabold">FREE COURSE</span>
            <?php else: ?>
              <span class="px-3 py-1.5 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] font-extrabold text-[#0F172A]">
                ₹<?= number_format($sec['selling_price'], 0) ?>
              </span>
              <a href="<?= htmlspecialchars($buyHref, ENT_QUOTES, 'UTF-8') ?>"
                 class="px-3.5 py-1.5 rounded-xl accent-bg text-white font-bold">
                Unlock Full <?= htmlspecialchars($sec['sub_code'], ENT_QUOTES, 'UTF-8') ?> &rarr;
              </a>
            <?php endif; ?>
          </div>
        </div>

        <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
          <?php foreach ($sec['papers'] as $t):
            $isReady = $t['question_count'] > 0;
            $launchHref = 'exam-simulator.php?ywp_id=' . (int) $t['id'];
            $paperBuyHref = $t['course_id'] > 0
                ? ('checkout.php?type=course&id=' . (int) $t['course_id'])
                : ('course_papers.php?sub_exam_id=' . (int) $sec['sub_exam_id']);
            $isLocked = $isReady && !$t['is_free'] && !$t['allowed'];
          ?>
            <div data-test-card
                 data-search="<?= htmlspecialchars(strtolower($t['title'] . ' ' . $t['year'] . ' ' . $t['sub_code']), ENT_QUOTES, 'UTF-8') ?>"
                 data-free="<?= $t['is_free'] ? '1' : '0' ?>"
                 data-locked="<?= $isLocked ? '1' : '0' ?>"
                 data-attempted="<?= $t['attempted'] ? '1' : '0' ?>"
                 class="rounded-2xl border p-5 flex flex-col justify-between transition <?= !$isReady ? 'bg-slate-50/70 border-slate-200 opacity-85' : 'bg-[#F8FAFC] border-[#E2E8F0] accent-border-hover' ?>">
              <div>
                <div class="flex items-center justify-between gap-2 mb-2.5">
                  <div class="flex items-center gap-1.5">
                    <span class="px-2.5 py-0.5 rounded-md bg-[#081833] text-white text-[10px] font-extrabold uppercase">
                      <?= htmlspecialchars($t['exam_code'] . ' • ' . $t['sub_code'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <span class="px-2 py-0.5 rounded-md bg-slate-200 text-slate-800 text-[10px] font-extrabold">
                      <?= (int) $t['year'] ?>
                    </span>
                  </div>

                  <?php if (!$isReady): ?>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-slate-200 text-slate-600">
                      Coming Soon
                    </span>
                  <?php elseif ($t['is_free']): ?>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-emerald-100 text-emerald-800">
                      FREE DEMO
                    </span>
                  <?php elseif ($t['allowed']): ?>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-emerald-100 text-emerald-800">
                      ✓ UNLOCKED
                    </span>
                  <?php else: ?>
                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-amber-100 text-amber-800">
                      🔒 UNLOCK
                    </span>
                  <?php endif; ?>
                </div>

                <h3 class="text-base font-extrabold text-[#0F172A] leading-snug"><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?></h3>

                <div class="mt-3 flex flex-wrap gap-2 text-[11px] font-semibold text-[#475569]">
                  <span class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0]"><?= (int) $t['question_count'] ?> Qs</span>
                  <span class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0]"><?= (int) $t['duration_minutes'] ?> Mins</span>
                  <span class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0]">-<?= (float) $t['negative_marking_ratio'] ?> Neg</span>
                  <?php if ($t['attempted']): ?>
                    <span class="px-2 py-0.5 rounded bg-sky-50 border border-sky-200 text-sky-700 font-bold">
                      <?= $t['attempt_status'] === 'in_progress' ? 'In Progress' : 'Attempted' ?>
                    </span>
                  <?php endif; ?>
                </div>
              </div>

              <div class="mt-5 pt-3 border-t border-[#E2E8F0]">
                <?php if (!$isReady): ?>
                  <button type="button" disabled
                          class="w-full py-2.5 rounded-xl bg-slate-200 text-slate-500 text-center text-xs font-bold cursor-not-allowed">
                    Coming Soon
                  </button>
                <?php elseif ($t['is_free']): ?>
                  <a href="<?= htmlspecialchars($launchHref, ENT_QUOTES, 'UTF-8') ?>"
                     class="block w-full py-2.5 rounded-xl accent-bg text-white text-center text-xs font-bold">
                    <?= $t['attempt_status'] === 'in_progress' ? 'Resume Free Demo' : 'Attempt Free Demo' ?> &rarr;
                  </a>
                <?php elseif ($t['allowed']): ?>
                  <a href="<?= htmlspecialchars($launchHref, ENT_QUOTES, 'UTF-8') ?>"
                     class="block w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-center text-xs font-bold">
                    <?= $t['attempt_status'] === 'in_progress' ? 'Resume Test' : 'Attempt Test' ?> &rarr;
                  </a>
                <?php else: ?>
                  <a href="<?= htmlspecialchars($paperBuyHref, ENT_QUOTES, 'UTF-8') ?>"
                     class="block w-full py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-center text-xs font-bold">
                    🔒 Buy / Unlock <?= htmlspecialchars($t['sub_code'], ENT_QUOTES, 'UTF-8') ?> — ₹<?= number_format($t['selling_price'], 0) ?> &rarr;
                  </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endforeach; ?>
    </div>

    <div id="testsEmptyState" class="hidden bg-white rounded-3xl border border-[#E2E8F0] p-10 text-center card-elevation">
      <div class="text-sm font-semibold text-[#64748B]">No tests match your current search or filter.</div>
    </div>
  <?php endif; ?>

<?php endif; ?>

</main>

<script>
(function () {
  // Step 1: Exam grid search
  const examSearch = document.getElementById('examSearchInput');
  const examsGrid = document.getElementById('examsGrid');
  const examsEmpty = document.getElementById('examsEmptyState');
  if (examSearch && examsGrid) {
    examSearch.addEventListener('input', function () {
      const q = this.value.trim().toLowerCase();
      let visible = 0;
      examsGrid.querySelectorAll('[data-exam-card]').forEach(function (card) {
        const hay = card.getAttribute('data-exam-search') || '';
        const match = !q || hay.indexOf(q) !== -1;
        card.classList.toggle('hidden', !match);
        if (match) visible++;
      });
      if (examsEmpty) examsEmpty.classList.toggle('hidden', visible > 0);
    });
  }

  // Step 2: Test search + status filter within selected exam
  const testSearch = document.getElementById('testSearchInput');
  const filterGroup = document.getElementById('statusFilterGroup');
  const sectionsContainer = document.getElementById('sectionsContainer');
  const testsEmpty = document.getElementById('testsEmptyState');
  if (sectionsContainer) {
    let activeStatus = <?= json_encode($initAccess ?? 'all') ?>;

    const applyTestFilters = function () {
      const q = testSearch ? testSearch.value.trim().toLowerCase() : '';
      let totalVisible = 0;

      sectionsContainer.querySelectorAll('[data-sub-section]').forEach(function (sec) {
        let secVisible = 0;
        sec.querySelectorAll('[data-test-card]').forEach(function (card) {
          const hay = card.getAttribute('data-search') || '';
          const isFree = card.getAttribute('data-free') === '1';
          const isLocked = card.getAttribute('data-locked') === '1';
          const isAttempted = card.getAttribute('data-attempted') === '1';

          let statusMatch = true;
          if (activeStatus === 'free') statusMatch = isFree;
          else if (activeStatus === 'locked') statusMatch = isLocked;
          else if (activeStatus === 'attempted') statusMatch = isAttempted;

          const textMatch = !q || hay.indexOf(q) !== -1;
          const show = statusMatch && textMatch;
          card.classList.toggle('hidden', !show);
          if (show) {
            secVisible++;
            totalVisible++;
          }
        });
        sec.classList.toggle('hidden', secVisible === 0);
      });

      if (testsEmpty) testsEmpty.classList.toggle('hidden', totalVisible > 0);
    };

    if (testSearch) {
      testSearch.addEventListener('input', applyTestFilters);
    }

    if (filterGroup) {
      filterGroup.querySelectorAll('[data-status-filter]').forEach(function (btn) {
        btn.addEventListener('click', function () {
          activeStatus = this.getAttribute('data-status-filter') || 'all';
          filterGroup.querySelectorAll('[data-status-filter]').forEach(function (b) {
            const isActive = b === btn;
            b.className = 'px-3 py-1.5 rounded-xl border transition ' + (isActive
              ? 'accent-bg text-white border-transparent'
              : 'bg-[#F8FAFC] border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]');
          });
          applyTestFilters();
        });
      });
    }

    if (activeStatus !== 'all') {
      applyTestFilters();
    }
  }
})();
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
