<?php
declare(strict_types=1);

$pageTitle = 'Student PYQ Portal — PYQLAB';
$pageBreadcrumb = 'Available Test Series';
$pageHeading = 'PYQ Portal & Workspace';
$showTopSearch = true;
$showTargetSwitcher = true;

require_once __DIR__ . '/includes/student_header.php';
require_once __DIR__ . '/check_access.php';

// 1. Server-Side Access Profile (Active Pass + Course/Exam Subscriptions + Paid Orders)
$accessProfile = getUserAccessProfile($pdo, $userId);
$activePass = $accessProfile['active_pass'];
$hasAllPass = (bool) $accessProfile['has_all_pass'];
$unlockedExams = $accessProfile['unlocked_exams'];
$unlockedExamKeys = array_keys($unlockedExams);

$portalError = '';
if (!empty($_SESSION['portal_error'])) {
    $portalError = (string) $_SESSION['portal_error'];
    unset($_SESSION['portal_error']);
}

// 2. Unlocked Published PYQ Papers from `exam_papers` + standalone `tests`
$papers = [];
if ($hasAllPass || !empty($unlockedExamKeys)) {
    $examFilterSql = '';
    $examFilterParams = [];
    if (!$hasAllPass) {
        $placeholders = implode(',', array_fill(0, count($unlockedExamKeys), '?'));
        $examFilterSql = " AND REPLACE(UPPER(e.code), '_', ' ') IN ({$placeholders})";
        $examFilterParams = $unlockedExamKeys;
    }

    try {
        $epStmt = $pdo->prepare(
            "SELECT ep.id, ep.title, ep.exam_year, ep.duration_minutes, ep.marks_per_question, ep.negative_marks,
                    ep.total_questions, ep.access_type, ep.test_id, e.code AS exam_code
             FROM exam_papers ep
             JOIN exams e ON e.id = ep.exam_id
             WHERE ep.status = \"published\" AND ep.total_questions > 0{$examFilterSql}
             ORDER BY ep.exam_year DESC, ep.id DESC"
        );
        $epStmt->execute($examFilterParams);
        foreach ($epStmt->fetchAll() as $ep) {
            $negRatio = (float) $ep['marks_per_question'] > 0
                ? round((float) $ep['negative_marks'] / (float) $ep['marks_per_question'], 3)
                : 0.0;
            $papers[] = [
                'paper_id' => (int) $ep['id'],
                'test_id' => (int) ($ep['test_id'] ?? 0),
                'title' => (string) $ep['title'],
                'exam_code' => (string) $ep['exam_code'],
                'exam_year' => (int) $ep['exam_year'],
                'question_count' => (int) $ep['total_questions'],
                'duration_minutes' => (int) $ep['duration_minutes'],
                'total_marks' => round((float) $ep['total_questions'] * (float) $ep['marks_per_question'], 2),
                'negative_ratio' => $negRatio,
                'access_type' => (string) $ep['access_type'],
            ];
        }
    } catch (Throwable) {}

    try {
        $linkedTestIds = array_filter(array_column($papers, 'test_id'));
        $tStmt = $pdo->prepare(
            "SELECT t.id, t.title, t.exam_year, t.duration_minutes, t.total_marks, t.negative_marking_ratio, t.access_type,
                    e.code AS exam_code, COUNT(tq.id) AS question_count
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             JOIN test_questions tq ON tq.test_id = t.id
             WHERE t.status = \"published\"{$examFilterSql}
             GROUP BY t.id
             HAVING question_count > 0
             ORDER BY t.exam_year DESC, t.id DESC"
        );
        $tStmt->execute($examFilterParams);
        foreach ($tStmt->fetchAll() as $tr) {
            if (in_array((int) $tr['id'], $linkedTestIds, true)) {
                continue;
            }
            $papers[] = [
                'paper_id' => 0,
                'test_id' => (int) $tr['id'],
                'title' => (string) $tr['title'],
                'exam_code' => (string) $tr['exam_code'],
                'exam_year' => (int) ($tr['exam_year'] ?? date('Y')),
                'question_count' => (int) $tr['question_count'],
                'duration_minutes' => (int) $tr['duration_minutes'],
                'total_marks' => (float) $tr['total_marks'],
                'negative_ratio' => (float) $tr['negative_marking_ratio'],
                'access_type' => (string) $tr['access_type'],
            ];
        }
    } catch (Throwable) {}
}

// In-progress map for Resume Test button
$inProgressTests = [];
$ipStmt = $pdo->prepare('SELECT test_id FROM test_attempts WHERE user_id = ? AND status = "in_progress"');
$ipStmt->execute([$userId]);
foreach ($ipStmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
    $inProgressTests[(int) $tid] = true;
}
?>

<?php if ($portalError !== ''): ?>
  <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-semibold flex items-center justify-between gap-4">
    <span><?= htmlspecialchars($portalError, ENT_QUOTES, 'UTF-8') ?></span>
    <a href="test-series.php" class="shrink-0 px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-700 text-white text-xs font-bold transition">Browse Plans &rarr;</a>
  </div>
<?php endif; ?>

<!-- Active PYQLAB Pass Banner -->
<section class="bg-gradient-to-r from-[#0F3D2E] to-[#14533D] text-white rounded-3xl p-6 sm:p-7 shadow-md flex flex-wrap items-center justify-between gap-5">
  <div class="space-y-1">
    <div class="text-[11px] font-extrabold uppercase tracking-wider text-amber-300">
      <?php if ($activePass): ?>
        Active Subscription
      <?php elseif (!empty($unlockedExams)): ?>
        Course Access Active
      <?php else: ?>
        No Active Subscription
      <?php endif; ?>
    </div>
    <h2 class="text-xl sm:text-2xl font-extrabold">
      Welcome back, <?= htmlspecialchars((string) $student['full_name'], ENT_QUOTES, 'UTF-8') ?>
    </h2>
    <p class="text-xs sm:text-sm text-emerald-100/85">
      <?= htmlspecialchars((string) $student['email'], ENT_QUOTES, 'UTF-8') ?> • Bilingual 2011–2026 Previous Year Papers &amp; All-India Rank Simulator
    </p>
  </div>

  <?php if ($activePass): ?>
    <div class="bg-emerald-500/20 border border-emerald-300/30 rounded-2xl px-5 py-3.5 text-xs">
      <div class="font-extrabold text-amber-300 text-sm">
        ✓ <?= htmlspecialchars((string) $activePass['item_name'], ENT_QUOTES, 'UTF-8') ?> — All Courses Unlocked
      </div>
      <div class="text-emerald-100 mt-0.5">
        Valid until: <?= !empty($activePass['valid_until']) ? date('d M Y', strtotime((string) $activePass['valid_until'])) : 'Lifetime Access' ?>
      </div>
    </div>
  <?php else: ?>
    <div class="flex flex-wrap items-center gap-2.5">
      <span class="px-3 py-1.5 rounded-full bg-white/10 text-emerald-100 text-xs font-bold">
        <?= !empty($unlockedExams) ? 'Showing Purchased Courses' : 'Unlock Courses or Pass to Start' ?>
      </span>
      <a href="index.php#passPlansSection" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs sm:text-sm font-extrabold shadow transition">
        Unlock PYQLAB Pass (₹299+) &rarr;
      </a>
    </div>
  <?php endif; ?>
</section>

<!-- Quick Navigation Cards to Dedicated Analytics / Revision Pages -->
<section class="grid sm:grid-cols-3 gap-4">
  <a href="student_attempts.php" class="bg-white rounded-2xl border border-slate-200 hover:border-[#0F3D2E]/40 p-4 shadow-xs flex items-center justify-between transition">
    <div>
      <div class="text-[11px] font-bold uppercase text-slate-500">My Attempts &amp; AIR</div>
      <div class="text-2xl font-black text-[#0F3D2E] mt-0.5"><?= $sidebarAttemptsCount ?></div>
    </div>
    <span class="text-xs font-bold text-[#F97316]">Manage &rarr;</span>
  </a>
  <a href="student_bookmarks.php" class="bg-white rounded-2xl border border-slate-200 hover:border-[#0F3D2E]/40 p-4 shadow-xs flex items-center justify-between transition">
    <div>
      <div class="text-[11px] font-bold uppercase text-slate-500">Bookmarked Questions</div>
      <div class="text-2xl font-black text-[#0F3D2E] mt-0.5"><?= $sidebarBookmarksCount ?></div>
    </div>
    <span class="text-xs font-bold text-[#F97316]">Revise &rarr;</span>
  </a>
  <a href="student_radar.php" class="bg-white rounded-2xl border border-slate-200 hover:border-[#0F3D2E]/40 p-4 shadow-xs flex items-center justify-between transition">
    <div>
      <div class="text-[11px] font-bold uppercase text-slate-500">Subject Strength Radar</div>
      <div class="text-sm font-extrabold text-[#0F3D2E] mt-1">Weak-Area Diagnostics</div>
    </div>
    <span class="text-xs font-bold text-[#F97316]">Analyze &rarr;</span>
  </a>
</section>

<!-- Available PYQ Test Series Grid -->
<section id="testSeriesSection" class="space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3">
    <div>
      <h2 class="text-lg font-extrabold text-[#0F3D2E]">Available PYQ Test Series</h2>
      <p class="text-xs text-slate-500">Timed bilingual papers with instant subject-wise analytics</p>
    </div>
    <div class="md:hidden flex-1 min-w-[200px] flex items-center bg-white border border-slate-200 rounded-xl px-3 py-2">
      <input type="text" oninput="document.getElementById('globalTestSearch').value=this.value; filterPortalPapers()" placeholder="Search papers..." class="w-full bg-transparent text-xs outline-none">
    </div>
  </div>

  <?php if (empty($papers)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-4">
      <div class="w-12 h-12 rounded-2xl bg-amber-50 border border-amber-200 text-amber-600 flex items-center justify-center mx-auto text-xl font-black">
        🔒
      </div>
      <div class="space-y-1">
        <div class="text-base font-extrabold text-[#0F3D2E]">No unlocked test papers yet</div>
        <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
          Purchase a course test series or activate a PYQLAB Pass to unlock bilingual 2011–2026 PYQ papers and the exam simulator.
        </p>
      </div>
      <div class="flex flex-wrap items-center justify-center gap-3 pt-1">
        <a href="test-series.php" class="px-5 py-2.5 rounded-xl bg-[#0F3D2E] hover:bg-[#14533D] text-white text-xs sm:text-sm font-bold shadow-xs transition">
          Browse Test Series &rarr;
        </a>
        <a href="index.php#passPlansSection" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs sm:text-sm font-bold shadow-xs transition">
          Subscribe to PYQLAB Pass
        </a>
      </div>
    </div>
  <?php else: ?>
    <div id="testsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($papers as $p):
        $examUpper = normalizeExamCode($p['exam_code']);
        $isResume = $p['test_id'] > 0 && !empty($inProgressTests[$p['test_id']]);
        $hasNeg = $p['negative_ratio'] > 0;
        $cbtUrl = $p['paper_id'] > 0
            ? 'exam-simulator.php?paper_id=' . $p['paper_id']
            : 'exam-simulator.php?test_id=' . $p['test_id'];
      ?>
        <div class="paper-card bg-white rounded-2xl border border-slate-200 hover:border-[#0F3D2E]/40 p-5 shadow-xs flex flex-col justify-between transition"
             data-exam="<?= htmlspecialchars($examUpper, ENT_QUOTES, 'UTF-8') ?>"
             data-search="<?= htmlspecialchars(strtolower($p['title'] . ' ' . $p['exam_code'] . ' ' . $p['exam_year']), ENT_QUOTES, 'UTF-8') ?>">
          <div>
            <div class="flex items-center justify-between gap-2 mb-3">
              <span class="px-2.5 py-1 rounded-lg bg-[#0F3D2E] text-white text-[11px] font-extrabold uppercase tracking-wide">
                <?= htmlspecialchars($p['exam_code'], ENT_QUOTES, 'UTF-8') ?> • <?= (int) $p['exam_year'] ?>
              </span>
              <div class="flex items-center gap-1.5">
                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">Unlocked</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold <?= $hasNeg ? 'bg-amber-50 text-amber-800 border border-amber-200' : 'bg-emerald-50 text-emerald-800 border border-emerald-200' ?>">
                  <?= $hasNeg ? '-' . $p['negative_ratio'] . ' Neg' : 'No Negative' ?>
                </span>
              </div>
            </div>

            <h3 class="font-extrabold text-[#0F3D2E] text-base leading-snug"><?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?></h3>

            <div class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center gap-3 text-xs text-slate-600 font-semibold">
              <span><?= (int) $p['question_count'] ?> Questions</span> •
              <span><?= (int) $p['duration_minutes'] ?> Mins</span> •
              <span><?= number_format((float) $p['total_marks'], 0) ?> Marks</span>
            </div>
          </div>

          <a href="<?= htmlspecialchars($cbtUrl, ENT_QUOTES, 'UTF-8') ?>"
            class="mt-4 block text-center py-2.5 rounded-xl <?= $isResume ? 'bg-[#0F3D2E] hover:bg-[#14533D]' : 'bg-[#F97316] hover:bg-orange-600' ?> text-white text-xs sm:text-sm font-bold shadow-xs transition">
            <?= $isResume ? 'Resume Test →' : 'Start Test' ?>
          </a>
        </div>
      <?php endforeach; ?>
    </div>
    <div id="noFilterMatchMsg" class="hidden bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">
      No PYQ papers match your current search or target exam. <button type="button" onclick="switchTargetExam(''); document.getElementById('quickTargetExam').value='';" class="text-[#F97316] font-bold underline ml-1">Show All Exams</button>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  function filterPortalPapers() {
    const target = (document.getElementById('quickTargetExam')?.value || '').trim().toUpperCase();
    const q = (document.getElementById('globalTestSearch')?.value || '').trim().toLowerCase();
    const cards = document.querySelectorAll('.paper-card');
    let shown = 0;

    cards.forEach(card => {
      const examMatch = !target || card.dataset.exam === target;
      const textMatch = !q || (card.dataset.search || '').includes(q);
      const visible = examMatch && textMatch;
      card.classList.toggle('hidden', !visible);
      if (visible) shown++;
    });

    const emptyMsg = document.getElementById('noFilterMatchMsg');
    if (emptyMsg) emptyMsg.classList.toggle('hidden', shown > 0 || cards.length === 0);
  }

  function switchTargetExam(code) {
    const targetEl = document.getElementById('userTargetExam');
    if (targetEl) targetEl.textContent = `Target: ${code || 'All'}`;
    filterPortalPapers();
  }

  (function initFilter() {
    const target = (document.getElementById('quickTargetExam')?.value || '').trim().toUpperCase();
    if (target && document.querySelectorAll(`.paper-card[data-exam="${target}"]`).length > 0) {
      filterPortalPapers();
    }
  })();
</script>
