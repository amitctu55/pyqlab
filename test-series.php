<?php
declare(strict_types=1);

$pageTitle = 'Live Test Series & Mock Tests — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';
require_once __DIR__ . '/includes/student_access.php';

$examFilter = trim((string) ($_GET['exam'] ?? ''));
$subExamFilter = trim((string) ($_GET['sub_exam'] ?? ''));
$accessFilter = trim((string) ($_GET['access'] ?? ''));
$loggedUserId = (int) ($loggedUser['id'] ?? 0);

$exams = [];
$subExamPills = [];
$groupedSections = [];
$totalVisiblePapers = 0;

try {
    // Active Exam Categories that have active sub-exams
    $exams = $pdo->query(
        'SELECT ec.id, ec.exam_code AS code, ec.exam_name AS name
         FROM exam_categories ec
         WHERE ec.is_active = 1
           AND EXISTS (SELECT 1 FROM sub_exams se WHERE se.exam_category_id = ec.id AND se.is_active = 1)
         ORDER BY ec.id ASC'
    )->fetchAll();

    // Dynamic Sub-Exam pills (filtered by examFilter if selected)
    $seWhere = ['ec.is_active = 1', 'se.is_active = 1'];
    $seParams = [];
    if ($examFilter !== '') {
        $seWhere[] = 'REPLACE(UPPER(ec.exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")';
        $seParams[] = $examFilter;
    }
    $countCond = 'ywp.sub_exam_id = se.id AND ywp.status = "published"';
    if ($accessFilter === 'free') {
        $countCond .= ' AND (ywp.is_free_trial = 1 OR se.access_type = "free")';
    }
    $seStmt = $pdo->prepare(
        'SELECT se.id, ec.exam_code, ec.exam_name, se.sub_exam_code, se.sub_exam_full_name,
                se.access_type, se.selling_price,
                (' . 'SELECT COUNT(*) FROM year_wise_papers ywp WHERE ' . $countCond . ') AS paper_count
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE ' . implode(' AND ', $seWhere) . '
         ORDER BY ec.id ASC, se.id ASC'
    );
    $seStmt->execute($seParams);
    $subExamPills = $seStmt->fetchAll();

    // Live Published Year-Wise Papers (excludes orphan legacy test rows like UPSC01)
    $ywpWhere = ['ywp.status = "published"', 'ec.is_active = 1', 'se.is_active = 1'];
    $ywpParams = [];
    if ($examFilter !== '') {
        $ywpWhere[] = 'REPLACE(UPPER(ec.exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")';
        $ywpParams[] = $examFilter;
    }
    if ($subExamFilter !== '') {
        $ywpWhere[] = 'UPPER(se.sub_exam_code) = UPPER(?)';
        $ywpParams[] = $subExamFilter;
    }
    if ($accessFilter === 'free') {
        $ywpWhere[] = '(ywp.is_free_trial = 1 OR se.access_type = "free")';
    } elseif ($accessFilter === 'paid') {
        $ywpWhere[] = 'ywp.is_free_trial = 0 AND se.access_type = "paid"';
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
         ORDER BY ec.id ASC, se.id ASC, ywp.paper_year DESC, ywp.id DESC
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
            'paper_price' => $yr['paper_price'] !== null ? (float) $yr['paper_price'] : null,
            'course_id' => $courseId,
            'selling_price' => $subPrice,
        ];
        $totalVisiblePapers++;
    }
} catch (Throwable) {}

$buildFilterUrl = static function (array $overrides): string {
    $q = [];
    $exam = $overrides['exam'] ?? ($_GET['exam'] ?? '');
    $sub = $overrides['sub_exam'] ?? ($_GET['sub_exam'] ?? '');
    $acc = $overrides['access'] ?? ($_GET['access'] ?? '');
    if ($exam !== '') $q['exam'] = $exam;
    if ($sub !== '') $q['sub_exam'] = $sub;
    if ($acc !== '') $q['access'] = $acc;
    return 'test-series.php' . ($q ? ('?' . http_build_query($q)) : '');
};
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-8">

  <!-- Header & 2-Level Filter Bar -->
  <div class="space-y-4">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div>
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">MOCK TEST ENGINE &amp; SCHEDULES</div>
        <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Live Test Series &amp; Demo Tests</h1>
        <p class="text-sm sm:text-base text-[#475569] mt-1">Attempt timed bilingual tests with real negative marking, question palette, and All-India Rank.</p>
      </div>

      <!-- Level 1: All / Free Demo / Exam Categories -->
      <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
        <a href="test-series.php"
           class="px-3.5 py-2 rounded-xl border <?= $examFilter === '' && $subExamFilter === '' && $accessFilter === '' ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">
          All Tests
        </a>
        <a href="<?= htmlspecialchars($buildFilterUrl(['access' => ($accessFilter === 'free' ? '' : 'free')]), ENT_QUOTES, 'UTF-8') ?>"
           class="px-3.5 py-2 rounded-xl border <?= $accessFilter === 'free' ? 'bg-emerald-600 text-white border-transparent' : 'bg-white border-[#E2E8F0] text-emerald-700' ?>">
          Free Demo Tests
        </a>
        <?php foreach ($exams as $ex):
          $isExActive = strcasecmp(str_replace('_', ' ', $examFilter), str_replace('_', ' ', (string) $ex['code'])) === 0;
        ?>
          <a href="<?= htmlspecialchars($buildFilterUrl(['exam' => $ex['code'], 'sub_exam' => '']), ENT_QUOTES, 'UTF-8') ?>"
             class="px-3.5 py-2 rounded-xl border <?= $isExActive ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">
            <?= htmlspecialchars(str_replace('_', ' ', (string) $ex['code']), ENT_QUOTES, 'UTF-8') ?>
          </a>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- Level 2: Dynamic Sub-Exam Tabs / Pills -->
    <?php if (!empty($subExamPills)): ?>
    <div class="bg-white rounded-2xl border border-[#E2E8F0] px-4 py-3 flex flex-wrap items-center gap-2 text-xs">
      <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#64748B] mr-1">Sub-Exams:</span>
      <a href="<?= htmlspecialchars($buildFilterUrl(['sub_exam' => '']), ENT_QUOTES, 'UTF-8') ?>"
         class="px-3 py-1.5 rounded-xl font-bold transition <?= $subExamFilter === '' ? 'bg-[#081833] text-white' : 'bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
        All Sub-Exams
      </a>
      <?php foreach ($subExamPills as $sp):
        $isSubActive = strcasecmp($subExamFilter, (string) $sp['sub_exam_code']) === 0;
      ?>
        <a href="<?= htmlspecialchars($buildFilterUrl(['exam' => $sp['exam_code'], 'sub_exam' => $sp['sub_exam_code']]), ENT_QUOTES, 'UTF-8') ?>"
           class="px-3 py-1.5 rounded-xl font-bold transition <?= $isSubActive ? 'bg-[#081833] text-white' : 'bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
          <?= htmlspecialchars((string) $sp['sub_exam_code'], ENT_QUOTES, 'UTF-8') ?>
          <span class="ml-1 opacity-75">(<?= (int) $sp['paper_count'] ?>)</span>
        </a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>

  <!-- Grouped Sub-Exam Sections -->
  <?php if (empty($groupedSections)): ?>
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-10 text-center card-elevation">
      <div class="text-sm font-semibold text-[#64748B]">
        No published tests match your current filter.
        <a href="test-series.php" class="accent-text font-bold underline ml-1">View all tests</a>.
      </div>
    </section>
  <?php else: ?>
    <div class="space-y-8">
      <?php foreach ($groupedSections as $sec):
        $buyHref = $sec['course_id'] > 0
            ? ('checkout.php?type=course&id=' . (int) $sec['course_id'])
            : ('course_papers.php?sub_exam_id=' . (int) $sec['sub_exam_id']);
      ?>
      <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation space-y-5">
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

        <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-5">
          <?php foreach ($sec['papers'] as $t):
            $isReady = $t['question_count'] > 0;
            $launchHref = 'exam-simulator.php?ywp_id=' . (int) $t['id'];
            $paperBuyHref = $t['course_id'] > 0
                ? ('checkout.php?type=course&id=' . (int) $t['course_id'])
                : 'courses.php#passPlansSection';
          ?>
            <div class="rounded-2xl border p-5 flex flex-col justify-between transition <?= !$isReady ? 'bg-slate-50/70 border-slate-200 opacity-85' : 'bg-[#F8FAFC] border-[#E2E8F0] accent-border-hover' ?>">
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
                    Attempt Free Demo &rarr;
                  </a>
                <?php elseif ($t['allowed']): ?>
                  <a href="<?= htmlspecialchars($launchHref, ENT_QUOTES, 'UTF-8') ?>"
                     class="block w-full py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-center text-xs font-bold">
                    Attempt Test &rarr;
                  </a>
                <?php else: ?>
                  <a href="<?= htmlspecialchars($paperBuyHref, ENT_QUOTES, 'UTF-8') ?>"
                     class="block w-full py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-center text-xs font-bold">
                    🔒 Unlock <?= htmlspecialchars($t['sub_code'], ENT_QUOTES, 'UTF-8') ?> — ₹<?= number_format($t['selling_price'], 0) ?> &rarr;
                  </a>
                <?php endif; ?>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>

</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
