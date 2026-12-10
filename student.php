<?php
declare(strict_types=1);

$pageTitle = 'Student PYQ Portal — PYQLAB';
$pageBreadcrumb = 'Dashboard Overview';
$pageHeading = 'Student Learning Dashboard';
$showTopSearch = true;
$showTargetSwitcher = true;

require_once __DIR__ . '/includes/student_header.php';
require_once __DIR__ . '/check_access.php';

$portalError = '';
if (!empty($_SESSION['portal_error'])) {
    $portalError = (string) $_SESSION['portal_error'];
    unset($_SESSION['portal_error']);
}
$paymentSuccess = ($_GET['payment'] ?? '') === 'success';

// 1. Active Subscriptions ("Your Bucket List")
$activeSubs = getStudentActiveSubscriptions($pdo, $userId);
$bucketCount = count($activeSubs);

// 2. KPI Metrics: Tests Attempted, Overall Accuracy, Questions Practiced
$kpiStmt = $pdo->prepare(
    'SELECT COUNT(*) AS total_attempts,
            SUM(CASE WHEN status IN ("submitted","auto_submitted") THEN 1 ELSE 0 END) AS completed_attempts,
            COALESCE(AVG(CASE WHEN status IN ("submitted","auto_submitted") THEN accuracy_pct END), 0) AS avg_accuracy
     FROM test_attempts
     WHERE user_id = ?'
);
$kpiStmt->execute([$userId]);
$kpiRow = $kpiStmt->fetch() ?: [];
$completedTestsCount = (int) ($kpiRow['completed_attempts'] ?? 0);
$overallAccuracy = round((float) ($kpiRow['avg_accuracy'] ?? 0), 1);

$qpStmt = $pdo->prepare(
    'SELECT COUNT(*) FROM student_answers sa
     JOIN test_attempts ta ON ta.id = sa.attempt_id
     WHERE ta.user_id = ? AND sa.selected_option IS NOT NULL'
);
$qpStmt->execute([$userId]);
$questionsPracticed = (int) $qpStmt->fetchColumn();

// In-progress tests map for Resume button
$inProgressTests = [];
$ipStmt = $pdo->prepare('SELECT test_id FROM test_attempts WHERE user_id = ? AND status = "in_progress"');
$ipStmt->execute([$userId]);
foreach ($ipStmt->fetchAll(PDO::FETCH_COLUMN) as $tid) {
    $inProgressTests[(int) $tid] = true;
}

// 3. Recommended & Unlocked Test Papers (from year_wise_papers + exam_papers)
$papers = [];
try {
    $ywpRows = $pdo->query(
        'SELECT ywp.id, ywp.paper_title, ywp.paper_year, ywp.duration_mins, ywp.total_marks,
                ywp.negative_marks, ywp.is_free_trial, ec.exam_code, se.sub_exam_code,
                (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS q_count
         FROM year_wise_papers ywp
         JOIN exam_categories ec ON ec.id = ywp.exam_category_id
         JOIN sub_exams se ON se.id = ywp.sub_exam_id
         WHERE ywp.status = "published" AND ec.is_active = 1 AND se.is_active = 1
         ORDER BY ywp.is_free_trial DESC, ywp.paper_year ASC, ywp.id ASC
         LIMIT 24'
    )->fetchAll();
    foreach ($ywpRows as $yr) {
        $acc = hasStudentTestAccess($pdo, $userId, 0, (int) $yr['id'], 0);
        $papers[] = [
            'kind' => 'ywp',
            'id' => (int) $yr['id'],
            'title' => (string) $yr['paper_title'],
            'exam_code' => str_replace('_', ' ', strtoupper((string) $yr['exam_code'])),
            'sub_code' => (string) $yr['sub_exam_code'],
            'year' => (int) $yr['paper_year'],
            'q_count' => (int) $yr['q_count'],
            'duration' => (int) $yr['duration_mins'],
            'marks' => (float) $yr['total_marks'],
            'neg' => (float) $yr['negative_marks'],
            'is_free' => ((int) $yr['is_free_trial'] === 1),
            'allowed' => $acc['allowed'],
            'sub_exam' => $acc['sub_exam'] ?? null,
            'url' => 'exam-simulator.php?ywp_id=' . (int) $yr['id'],
            'is_resume' => false,
        ];
    }
} catch (Throwable) {}

// 4. Recent Attempts Scorecards
$recentStmt = $pdo->prepare(
    'SELECT ta.id, ta.score, ta.accuracy_pct, ta.submitted_at, ta.started_at, t.title AS test_title, t.total_marks
     FROM test_attempts ta
     JOIN tests t ON t.id = ta.test_id
     WHERE ta.user_id = ? AND ta.status IN ("submitted","auto_submitted")
     ORDER BY ta.id DESC
     LIMIT 6'
);
$recentStmt->execute([$userId]);
$recentAttempts = $recentStmt->fetchAll();

// 5. 7-Subject Mastery Breakdown
$coreSubjects = ['History', 'Polity', 'Geography', 'Economy', 'Science and Technology', 'Environment', 'Current Affairs'];
$subjectMastery = array_fill_keys($coreSubjects, ['attempted' => 0, 'correct' => 0, 'pct' => 0]);
try {
    $smStmt = $pdo->prepare(
        'SELECT COALESCE(s.name, "Current Affairs") AS subject_name,
                COUNT(sa.id) AS attempted,
                SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS correct
         FROM student_answers sa
         JOIN test_attempts ta ON ta.id = sa.attempt_id
         LEFT JOIN questions q ON q.id = sa.question_id
         LEFT JOIN subjects s ON s.id = q.subject_id
         WHERE ta.user_id = ? AND ta.status IN ("submitted","auto_submitted") AND sa.selected_option IS NOT NULL
         GROUP BY subject_name'
    );
    $smStmt->execute([$userId]);
    foreach ($smStmt->fetchAll() as $sm) {
        $name = (string) $sm['subject_name'];
        if (isset($subjectMastery[$name])) {
            $att = (int) $sm['attempted'];
            $cor = (int) $sm['correct'];
            $subjectMastery[$name] = [
                'attempted' => $att,
                'correct' => $cor,
                'pct' => $att > 0 ? round(($cor / $att) * 100) : 0,
            ];
        }
    }
} catch (Throwable) {}
?>

<?php if ($paymentSuccess): ?>
  <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-bold flex items-center justify-between gap-4">
    <span>✓ Payment verified! Your courses and papers are now unlocked below.</span>
    <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none">&times;</button>
  </div>
<?php endif; ?>

<?php if ($portalError !== ''): ?>
  <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-semibold flex items-center justify-between gap-4">
    <span><?= htmlspecialchars($portalError, ENT_QUOTES, 'UTF-8') ?></span>
    <a href="courses.php" class="shrink-0 px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold">Browse Plans &rarr;</a>
  </div>
<?php endif; ?>

<!-- Section A: Top Welcome Header & Active Status Banner -->
<section class="bg-gradient-to-r from-[#0F172A] via-[#1E3A8A] to-[#065F46] text-white rounded-2xl p-6 sm:p-7 shadow-md flex flex-wrap items-center justify-between gap-5">
  <div class="space-y-1.5">
    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 text-[#BAE6FD] text-[11px] font-extrabold uppercase tracking-wider">
      <span><?= $hasProPass ? '✓ PRO PASS ACTIVE' : ($bucketCount > 0 ? '✓ COURSE ACCESS ACTIVE' : 'FREE TIER • 1ST PAPER FREE') ?></span>
    </div>
    <h2 class="text-xl sm:text-2xl font-extrabold tracking-tight">
      Welcome back, <?= htmlspecialchars((string) $student['full_name'], ENT_QUOTES, 'UTF-8') ?>! Ready to master 2011–2026 PYQs?
    </h2>
    <p class="text-xs sm:text-sm text-sky-100/85">
      Bilingual (EN / हिंदी) Previous Year Papers • Real-time All-India Rank Analytics
    </p>
  </div>
  <div class="flex flex-wrap items-center gap-2.5 text-xs font-extrabold">
    <a href="courses.php" class="px-4 py-2.5 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white shadow-sm transition">
      + Browse Courses
    </a>
    <a href="#papers-section" class="px-4 py-2.5 rounded-xl bg-[#10B981] hover:bg-[#059669] text-white shadow-sm transition">
      Start Practicing &rarr;
    </a>
  </div>
</section>

<!-- Section B: 4-Card Learning KPI Strip (Blue & Green Accents) -->
<section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
  <div class="stu-card p-4 sm:p-5 flex items-center justify-between gap-3">
    <div>
      <div class="text-[11px] font-bold uppercase text-slate-500">Active Bucket Courses</div>
      <div class="text-2xl font-black text-[#0F172A] mt-1"><?= $bucketCount ?></div>
    </div>
    <span class="w-10 h-10 rounded-xl bg-emerald-100 text-[#059669] flex items-center justify-center font-extrabold text-sm">📚</span>
  </div>

  <div class="stu-card p-4 sm:p-5 flex items-center justify-between gap-3">
    <div>
      <div class="text-[11px] font-bold uppercase text-slate-500">Tests Attempted</div>
      <div class="text-2xl font-black text-[#0F172A] mt-1"><?= $completedTestsCount ?></div>
    </div>
    <span class="w-10 h-10 rounded-xl bg-blue-100 text-[#2563EB] flex items-center justify-center font-extrabold text-sm">📝</span>
  </div>

  <div class="stu-card p-4 sm:p-5 space-y-2">
    <div class="flex items-center justify-between">
      <div class="text-[11px] font-bold uppercase text-slate-500">Overall Accuracy</div>
      <span class="text-sm font-black text-[#059669]"><?= $overallAccuracy ?>%</span>
    </div>
    <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
      <div class="h-full rounded-full bg-gradient-to-r from-[#2563EB] to-[#10B981]" style="width: <?= min(100, max(0, $overallAccuracy)) ?>%"></div>
    </div>
  </div>

  <div class="stu-card p-4 sm:p-5 flex items-center justify-between gap-3">
    <div>
      <div class="text-[11px] font-bold uppercase text-slate-500">Questions Practiced</div>
      <div class="text-2xl font-black text-[#0F172A] mt-1"><?= $questionsPracticed ?></div>
    </div>
    <span class="w-10 h-10 rounded-xl bg-gradient-to-br from-blue-100 to-emerald-100 text-[#1E3A8A] flex items-center justify-center font-extrabold text-xs">EN/HI</span>
  </div>
</section>

<!-- Section C: "Your Bucket List" (Purchased Courses & Active Pass Plans) -->
<section id="bucket-list" class="stu-card p-5 sm:p-6 space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
    <div>
      <h2 class="text-lg font-extrabold text-[#0F172A]">Your Bucket List</h2>
      <p class="text-xs text-slate-500">Your purchased Sub-Exams &amp; active PYQLAB Pass Plans</p>
    </div>
    <a href="courses.php" class="text-xs font-bold text-[#2563EB] hover:underline">Explore All Courses &rarr;</a>
  </div>

  <?php if (empty($activeSubs)): ?>
    <div class="rounded-2xl bg-gradient-to-r from-blue-50 to-emerald-50 border border-blue-200 p-6 sm:p-8 flex flex-wrap items-center justify-between gap-4">
      <div class="space-y-1">
        <div class="text-xs font-extrabold uppercase tracking-wider text-[#1E3A8A]">Unlock Full 2011–2026 Access</div>
        <h3 class="text-base sm:text-lg font-extrabold text-[#0F172A]">Explore CSE, CSAT, CAPF, NDA, CDS &amp; All-Access Passes</h3>
        <p class="text-xs text-slate-600">Try the 1st paper free on any course or unlock every year-wise paper with one pass.</p>
      </div>
      <a href="courses.php" class="px-5 py-2.5 rounded-xl bg-[#059669] hover:bg-[#047857] text-white text-xs sm:text-sm font-extrabold shadow-xs transition">
        Explore Courses &amp; Plans &rarr;
      </a>
    </div>
  <?php else: ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($activeSubs as $sub): ?>
        <div class="rounded-2xl border border-emerald-200 bg-emerald-50/30 p-4 flex flex-col justify-between space-y-3">
          <div class="space-y-2">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">✓ Unlocked &amp; Active</span>
              <span class="text-[11px] font-semibold text-slate-500">
                <?= !empty($sub['valid_until']) ? 'Valid till ' . date('d M Y', strtotime((string) $sub['valid_until'])) : 'Lifetime' ?>
              </span>
            </div>
            <h3 class="font-extrabold text-sm text-[#0F172A]"><?= htmlspecialchars((string) $sub['item_name'], ENT_QUOTES, 'UTF-8') ?></h3>
            <div class="w-full h-1.5 rounded-full bg-slate-200 overflow-hidden">
              <div class="h-full rounded-full bg-gradient-to-r from-[#2563EB] to-[#10B981]" style="width: 35%"></div>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-2 text-xs">
            <a href="#papers-section" class="text-center py-2 rounded-xl bg-[#059669] hover:bg-[#047857] text-white font-bold transition">
              Practice Papers &rarr;
            </a>
            <a href="test-series.php" class="text-center py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white font-bold transition">
              Start Mock Test
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Section D: Recommended & Unlocked Test Papers -->
<section id="papers-section" class="stu-card p-5 sm:p-6 space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
    <div>
      <h2 class="text-lg font-extrabold text-[#0F172A]">Recommended &amp; Unlocked Test Papers</h2>
      <p class="text-xs text-slate-500">Bilingual 2011–2026 papers sorted ascending from 1st paper</p>
    </div>
    <div class="flex items-center gap-2 text-xs">
      <select id="stuExamFilter" onchange="filterPortalPapers()" class="rounded-xl border border-[#DBEAFE] bg-[#F0F7FF] px-3 py-1.5 font-bold text-[#1E3A8A]">
        <option value="">All Exams</option>
        <option value="UPSC">UPSC</option>
        <option value="UPPSC">UPPSC</option>
        <option value="BPSC">BPSC</option>
        <option value="UGC NET">UGC NET</option>
      </select>
    </div>
  </div>

  <?php if (empty($papers)): ?>
    <div class="p-8 text-center text-xs text-slate-500">No published papers available yet.</div>
  <?php else: ?>
    <div id="testsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($papers as $p):
        $cId = (int) ($p['sub_exam']['course_id'] ?? 1);
        $cPrice = (float) ($p['sub_exam']['selling_price'] ?? 499);
      ?>
        <div class="paper-card rounded-2xl border border-[#DBEAFE] bg-[#F8FAFC] hover:border-[#2563EB] p-4 flex flex-col justify-between space-y-3 transition"
             data-exam="<?= htmlspecialchars($p['exam_code'], ENT_QUOTES, 'UTF-8') ?>"
             data-search="<?= htmlspecialchars(strtolower($p['title'] . ' ' . $p['exam_code'] . ' ' . $p['year']), ENT_QUOTES, 'UTF-8') ?>">
          <div>
            <div class="flex items-center justify-between gap-2 mb-2">
              <span class="px-2 py-0.5 rounded-lg bg-[#1E3A8A] text-white text-[10px] font-extrabold uppercase">
                <?= htmlspecialchars($p['exam_code'] . ' • ' . $p['sub_code'], ENT_QUOTES, 'UTF-8') ?>
              </span>
              <?php if ($p['is_free']): ?>
                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">1st Paper Free</span>
              <?php elseif ($p['allowed']): ?>
                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">✓ Unlocked</span>
              <?php else: ?>
                <span class="px-2 py-0.5 rounded-full bg-blue-50 text-[#2563EB] text-[10px] font-bold">🔒 Course</span>
              <?php endif; ?>
            </div>
            <h3 class="font-extrabold text-sm text-[#0F172A] leading-snug"><?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?></h3>
            <div class="text-[11px] text-slate-500 font-semibold mt-2">
              <?= $p['q_count'] ?> Qs • <?= $p['duration'] ?> Mins • -<?= $p['neg'] ?> Neg
            </div>
          </div>

          <?php if ($p['allowed']): ?>
            <a href="<?= htmlspecialchars($p['url'], ENT_QUOTES, 'UTF-8') ?>"
               class="block text-center py-2.5 rounded-xl bg-[#059669] hover:bg-[#047857] text-white text-xs font-extrabold transition">
              Start Test &rarr;
            </a>
          <?php else: ?>
            <a href="<?= htmlspecialchars($p['url'], ENT_QUOTES, 'UTF-8') ?>"
               class="block text-center py-2.5 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-extrabold transition">
              Unlock Course (₹<?= number_format($cPrice, 0) ?>) &rarr;
            </a>
          <?php endif; ?>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Section E: Recent Attempt Scorecards & 7-Subject Mastery Bars -->
<section class="grid lg:grid-cols-12 gap-6 items-start">
  <!-- Left: Recent Attempts Table -->
  <div class="lg:col-span-7 stu-card p-5 sm:p-6 space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h2 class="text-base font-extrabold text-[#0F172A]">Recent Attempt Scorecards</h2>
      <a href="student_attempts.php" class="text-xs font-bold text-[#2563EB] hover:underline">All Attempts &rarr;</a>
    </div>
    <?php if (empty($recentAttempts)): ?>
      <div class="py-8 text-center text-xs text-slate-400">Complete your first test to see scorecards and solutions here.</div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-xs text-left">
          <thead class="text-[10px] uppercase text-slate-400 border-b border-slate-100">
            <tr>
              <th class="py-2 pr-3">Test Title</th>
              <th class="py-2 pr-3">Score</th>
              <th class="py-2 pr-3">Accuracy</th>
              <th class="py-2 text-right">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($recentAttempts as $ra): ?>
              <tr>
                <td class="py-2.5 pr-3">
                  <div class="font-bold text-[#0F172A] truncate max-w-[200px]"><?= htmlspecialchars((string) $ra['test_title'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[10px] text-slate-400"><?= date('d M Y', strtotime((string) ($ra['submitted_at'] ?: $ra['started_at']))) ?></div>
                </td>
                <td class="py-2.5 pr-3 font-extrabold text-[#1E3A8A]"><?= number_format((float) $ra['score'], 1) ?> / <?= number_format((float) $ra['total_marks'], 0) ?></td>
                <td class="py-2.5 pr-3 font-bold text-[#059669]"><?= number_format((float) $ra['accuracy_pct'], 0) ?>%</td>
                <td class="py-2.5 text-right">
                  <a href="results.php?attempt_id=<?= (int) $ra['id'] ?>" class="px-2.5 py-1 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white font-bold">
                    View Solutions
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

  <!-- Right: 7-Subject Mastery Bars -->
  <div class="lg:col-span-5 stu-card p-5 sm:p-6 space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h2 class="text-base font-extrabold text-[#0F172A]">7-Subject Mastery</h2>
      <a href="student_radar.php" class="text-xs font-bold text-[#2563EB] hover:underline">Full Radar &rarr;</a>
    </div>
    <div class="space-y-3 text-xs">
      <?php foreach ($subjectMastery as $sName => $sm): ?>
        <div>
          <div class="flex justify-between font-bold mb-1">
            <span class="text-[#0F172A]"><?= htmlspecialchars($sName, ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-[#059669]"><?= $sm['pct'] ?>% <span class="text-slate-400 font-normal">(<?= $sm['correct'] ?>/<?= $sm['attempted'] ?>)</span></span>
          </div>
          <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
            <div class="h-full rounded-full bg-gradient-to-r from-[#2563EB] to-[#10B981]" style="width: <?= $sm['pct'] ?>%"></div>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  function filterPortalPapers() {
    const target = (document.getElementById('stuExamFilter')?.value || '').trim().toUpperCase();
    const q = (document.getElementById('globalTestSearch')?.value || '').trim().toLowerCase();
    document.querySelectorAll('.paper-card').forEach(card => {
      const examMatch = !target || card.dataset.exam === target;
      const textMatch = !q || (card.dataset.search || '').includes(q);
      card.classList.toggle('hidden', !(examMatch && textMatch));
    });
  }

  let portalLang = 'en';
  function togglePortalLang() {
    portalLang = portalLang === 'en' ? 'hi' : 'en';
    const btn = document.getElementById('portalLangBtn');
    if (btn) btn.textContent = portalLang === 'en' ? 'EN / हिंदी' : 'हिंदी / EN';
  }
</script>
