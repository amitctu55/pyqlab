<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

$sessionUserId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

// Handle Discard In-Progress Attempt POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'discard_attempt' && $sessionUserId > 0) {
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

$pageTitle = 'My Attempts & Analytics — PYQLAB';
$pageBreadcrumb = 'My Attempts & Analytics';
$pageHeading = 'My Test Attempts & AIR Analytics';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';
require_once __DIR__ . '/includes/student_access.php';

$activeSubs = getStudentActiveSubscriptions($pdo, $userId);
$cartItemsCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

// Fetch available published Year-Wise Papers + Tests with access status
$availableTests = [];
try {
    $ywpRows = $pdo->query(
        'SELECT ywp.id, ywp.paper_title AS title, ywp.paper_year, ywp.duration_mins, ec.exam_code, se.sub_exam_code
         FROM year_wise_papers ywp
         JOIN exam_categories ec ON ec.id = ywp.exam_category_id
         JOIN sub_exams se ON se.id = ywp.sub_exam_id
         WHERE ywp.status = "published" AND ec.is_active = 1 AND se.is_active = 1
         ORDER BY ywp.is_free_trial DESC, ywp.paper_year ASC, ywp.id ASC
         LIMIT 24'
    )->fetchAll();
    foreach ($ywpRows as $yr) {
        $acc = hasStudentTestAccess($pdo, $userId, 0, (int) $yr['id'], 0);
        $availableTests[] = [
            'title' => (string) $yr['title'],
            'exam_code' => (string) $yr['exam_code'] . ' • ' . (string) $yr['sub_exam_code'],
            'year' => (int) $yr['paper_year'],
            'duration' => (int) $yr['duration_mins'],
            'url' => 'exam-simulator.php?ywp_id=' . (int) $yr['id'],
            'allowed' => $acc['allowed'],
            'sub_exam' => $acc['sub_exam'] ?? null,
        ];
    }
} catch (Throwable) {}

$attFlash = $_SESSION['att_flash'] ?? null;
unset($_SESSION['att_flash']);

$attStmt = $pdo->prepare(
    'SELECT ta.*, t.title AS test_title, t.total_marks, t.duration_minutes,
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

$totalAttempts = count($attempts);
$completedAttempts = array_values(array_filter($attempts, static fn ($a) => $a['status'] !== 'in_progress'));
$completedCount = count($completedAttempts);

$avgAcc = 0.0;
$bestRank = null;
$avgTimePerQ = 0.0;
if ($completedCount > 0) {
    $avgAcc = array_sum(array_map(static fn ($a) => (float) $a['accuracy_pct'], $completedAttempts)) / $completedCount;
    $ranks = array_filter(array_map(static fn ($a) => $a['air_rank'] ? (int) $a['air_rank'] : null, $completedAttempts));
    $bestRank = !empty($ranks) ? min($ranks) : null;
    $sumTime = array_sum(array_map(static fn ($a) => (int) $a['total_time_sec'], $completedAttempts));
    $sumAns = array_sum(array_map(static fn ($a) => (int) $a['answered_qs'], $completedAttempts));
    $avgTimePerQ = $sumAns > 0 ? round($sumTime / $sumAns, 1) : 0.0;
}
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
    <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#F97316]">Student Learning Hub</div>
    <h2 class="text-xl font-extrabold text-[#0F3D2E]">My Learning &amp; Attempt History</h2>
  </div>
  <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
    <a href="#bucketListSection" class="px-3.5 py-2 rounded-xl bg-emerald-50 border border-emerald-200 text-[#0F3D2E] hover:bg-emerald-100 transition">
      My Bucket List (<?= count($activeSubs) ?>)
    </a>
    <a href="courses.php" class="px-3.5 py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white transition">
      + Browse Courses
    </a>
    <a href="cart.php" class="px-3.5 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-[#0F3D2E] transition">
      Cart (<?= $cartItemsCount ?>)
    </a>
  </div>
</section>

<!-- Section B: Your Bucket List (Purchased Courses & Active Passes) -->
<section id="bucketListSection" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
    <div>
      <h3 class="text-base font-extrabold text-[#0F3D2E]">Your Bucket List (My Purchased Courses &amp; Active Passes)</h3>
      <p class="text-xs text-slate-500">Active subscriptions and unlocked sub-courses on your account</p>
    </div>
    <a href="courses.php" class="text-xs font-bold text-[#F97316] hover:underline">Browse More Courses &rarr;</a>
  </div>

  <?php if (empty($activeSubs)): ?>
    <div class="rounded-2xl bg-[#F4F8F6] border border-dashed border-slate-300 p-6 text-center space-y-3">
      <p class="text-xs sm:text-sm text-slate-600 font-semibold">
        Your Bucket List is currently empty. Unlock 2011–2026 PYQ papers and mock tests to start practicing.
      </p>
      <a href="courses.php" class="inline-block px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold transition">
        Browse Courses &rarr;
      </a>
    </div>
  <?php else: ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
      <?php foreach ($activeSubs as $sub): ?>
        <div class="rounded-2xl bg-[#F4F8F6] border border-emerald-200 p-4 flex flex-col justify-between space-y-3">
          <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">
              ✓ Purchased &amp; Active
            </span>
            <h4 class="font-extrabold text-sm text-[#0F3D2E] mt-2"><?= htmlspecialchars((string) $sub['item_name'], ENT_QUOTES, 'UTF-8') ?></h4>
            <div class="text-[11px] text-slate-600 mt-1">
              Valid till: <strong><?= !empty($sub['valid_until']) ? date('d M Y', strtotime((string) $sub['valid_until'])) : 'Lifetime Access' ?></strong>
            </div>
          </div>
          <a href="student.php" class="block text-center py-2 rounded-xl bg-[#0F3D2E] hover:bg-[#14533D] text-white text-xs font-bold transition">
            Practice Papers Now &rarr;
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<!-- Available Papers / Test Launcher -->
<?php if (!empty($availableTests)): ?>
<section class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-4">
  <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
    <h3 class="text-base font-extrabold text-[#0F3D2E]">Available Papers &amp; Test Launcher</h3>
    <span class="text-xs text-slate-500"><?= count($availableTests) ?> Published Paper(s)</span>
  </div>
  <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
    <?php foreach ($availableTests as $at):
      $cId = (int) ($at['sub_exam']['course_id'] ?? 1);
      $cPrice = (float) ($at['sub_exam']['selling_price'] ?? 499);
    ?>
      <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-3.5 flex flex-col justify-between space-y-3">
        <div>
          <div class="flex items-center justify-between gap-1">
            <span class="px-2 py-0.5 rounded bg-[#0F3D2E] text-white text-[10px] font-extrabold"><?= htmlspecialchars($at['exam_code'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-[11px] font-bold text-slate-500"><?= $at['duration'] ?>m</span>
          </div>
          <div class="font-extrabold text-[#0F3D2E] mt-2 line-clamp-2"><?= htmlspecialchars($at['title'], ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <?php if ($at['allowed']): ?>
          <a href="<?= htmlspecialchars($at['url'], ENT_QUOTES, 'UTF-8') ?>" class="block text-center py-2 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition">
            Start / Re-Attempt Test &rarr;
          </a>
        <?php else: ?>
          <a href="checkout.php?type=course&id=<?= $cId ?>" class="block text-center py-2 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">
            Buy Course (₹<?= number_format($cPrice, 0) ?>) &rarr;
          </a>
        <?php endif; ?>
      </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<!-- Summary KPI Cards -->
<section class="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-4">
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Total Attempts</div>
    <div class="text-2xl font-black text-[#0F3D2E] mt-1"><?= $totalAttempts ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Completed Tests</div>
    <div class="text-2xl font-black text-emerald-600 mt-1"><?= $completedCount ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Average Accuracy</div>
    <div class="text-2xl font-black text-[#0F3D2E] mt-1"><?= number_format($avgAcc, 1) ?>%</div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase text-slate-500">Best All-India Rank</div>
    <div class="text-2xl font-black text-[#F97316] mt-1"><?= $bestRank ? '#' . $bestRank : '—' ?></div>
  </div>
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs col-span-2 sm:col-span-1">
    <div class="text-[11px] font-bold uppercase text-slate-500">Avg Time / Question</div>
    <div class="text-2xl font-black text-[#0F3D2E] mt-1"><?= $avgTimePerQ ?>s</div>
  </div>
</section>

<!-- Filter & Search Bar -->
<section class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3">
  <div class="flex flex-wrap gap-2 text-xs">
    <button type="button" onclick="setAttStatusFilter('all')" data-st="all" class="att-tab px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold">All (<?= $totalAttempts ?>)</button>
    <button type="button" onclick="setAttStatusFilter('completed')" data-st="completed" class="att-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold">Completed (<?= $completedCount ?>)</button>
    <button type="button" onclick="setAttStatusFilter('in_progress')" data-st="in_progress" class="att-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold">In Progress (<?= $totalAttempts - $completedCount ?>)</button>
  </div>
  <div class="flex flex-wrap items-center gap-2 text-xs">
    <select id="attExamFilter" onchange="filterAttemptsList()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] font-semibold">
      <option value="">All Exams</option>
      <option value="UPSC">UPSC</option>
      <option value="UPPSC">UPPSC</option>
      <option value="BPSC">BPSC</option>
      <option value="UGC NET">UGC NET</option>
    </select>
    <input type="text" id="attSearch" oninput="filterAttemptsList()" placeholder="Search test title..." class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] outline-none">
  </div>
</section>

<!-- Attempts Management List -->
<section class="space-y-4" id="attemptsContainer">
  <?php if (empty($attempts)): ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-3">
      <div class="text-base font-extrabold text-[#0F3D2E]">No test attempts recorded yet</div>
      <p class="text-xs text-slate-500">Start your first timed PYQ paper from the Test Series dashboard.</p>
      <a href="student.php" class="inline-block px-5 py-2.5 rounded-xl bg-[#F97316] text-white text-xs font-bold">Browse Test Series &rarr;</a>
    </div>
  <?php else: ?>
    <?php foreach ($attempts as $a):
      $isInProg = ($a['status'] === 'in_progress');
      $remMin = floor(((int) $a['time_remaining_seconds']) / 60);
      $remSec = ((int) $a['time_remaining_seconds']) % 60;
      $cbtUrl = !empty($a['resolved_paper_id'])
          ? 'exam-simulator.php?paper_id=' . (int) $a['resolved_paper_id']
          : 'exam-simulator.php?test_id=' . (int) $a['test_id'];
    ?>
      <div class="att-card bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-4"
           data-status="<?= $isInProg ? 'in_progress' : 'completed' ?>"
           data-exam="<?= htmlspecialchars(strtoupper((string) $a['exam_code']), ENT_QUOTES, 'UTF-8') ?>"
           data-search="<?= htmlspecialchars(strtolower((string) $a['test_title'] . ' ' . $a['exam_code']), ENT_QUOTES, 'UTF-8') ?>">
        <div class="space-y-1.5 min-w-0">
          <div class="flex flex-wrap items-center gap-2 text-xs">
            <span class="px-2.5 py-0.5 rounded-lg bg-[#0F3D2E] text-white font-extrabold uppercase"><?= htmlspecialchars((string) $a['exam_code'], ENT_QUOTES, 'UTF-8') ?></span>
            <?php if ($isInProg): ?>
              <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 font-bold">In Progress</span>
            <?php else: ?>
              <span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 font-bold">Completed</span>
            <?php endif; ?>
            <span class="text-slate-400">Attempt #<?= (int) $a['id'] ?> • <?= date('d M Y, h:i A', strtotime((string) ($a['submitted_at'] ?: $a['started_at']))) ?></span>
          </div>
          <h3 class="text-base font-extrabold text-[#0F3D2E] truncate"><?= htmlspecialchars((string) $a['test_title'], ENT_QUOTES, 'UTF-8') ?></h3>

          <?php if ($isInProg): ?>
            <div class="flex flex-wrap gap-4 text-xs text-slate-600 font-semibold">
              <span>Progress: <strong class="text-[#0F3D2E]"><?= (int) $a['answered_qs'] ?> / <?= max(1, (int) $a['total_qs']) ?> Answered</strong></span>
              <span>Time Remaining: <strong class="text-[#F97316] font-mono"><?= sprintf('%02d:%02d', $remMin, $remSec) ?></strong></span>
            </div>
          <?php else: ?>
            <div class="flex flex-wrap gap-3 text-xs font-semibold">
              <span class="text-[#0F3D2E]">Score: <strong><?= number_format((float) $a['score'], 2) ?> / <?= number_format((float) $a['total_marks'], 0) ?></strong></span>
              <span class="text-emerald-700">Correct: <strong><?= (int) $a['correct_count'] ?></strong></span>
              <span class="text-red-600">Incorrect: <strong><?= (int) $a['incorrect_count'] ?></strong></span>
              <span class="text-slate-500">Unattempted: <strong><?= (int) $a['unattempted_count'] ?></strong></span>
              <span class="px-2 py-0.5 rounded bg-emerald-50 text-emerald-800 font-bold">AIR #<?= (int) ($a['air_rank'] ?: 1) ?> • <?= number_format((float) $a['percentile'], 1) ?>%ile • <?= number_format((float) $a['accuracy_pct'], 1) ?>% Acc</span>
            </div>
          <?php endif; ?>
        </div>

        <div class="flex flex-wrap items-center gap-2 shrink-0 text-xs">
          <?php if ($isInProg): ?>
            <a href="<?= htmlspecialchars($cbtUrl, ENT_QUOTES, 'UTF-8') ?>" class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-bold shadow-xs transition">
              Resume Test &rarr;
            </a>
            <form method="POST" onsubmit="return confirm('Discard this in-progress attempt? All saved answers for this attempt will be lost.');">
              <input type="hidden" name="action" value="discard_attempt">
              <input type="hidden" name="attempt_id" value="<?= (int) $a['id'] ?>">
              <button type="submit" class="px-3.5 py-2.5 rounded-xl bg-red-50 hover:bg-red-100 border border-red-200 text-red-700 font-bold transition">
                Discard
              </button>
            </form>
          <?php else: ?>
            <a href="results.php?attempt_id=<?= (int) $a['id'] ?>" class="px-4 py-2.5 rounded-xl bg-[#0F3D2E] hover:bg-[#14533D] text-white font-bold transition">
              View Detailed Solutions &rarr;
            </a>
            <a href="<?= htmlspecialchars($cbtUrl, ENT_QUOTES, 'UTF-8') ?>" class="px-3.5 py-2.5 rounded-xl bg-white border border-slate-300 hover:bg-slate-50 text-[#0F3D2E] font-bold transition">
              Re-Attempt Paper
            </a>
          <?php endif; ?>
        </div>
      </div>
    <?php endforeach; ?>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  let attStatusFilter = 'all';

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
</script>
