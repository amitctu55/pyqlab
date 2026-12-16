<?php
declare(strict_types=1);

$pageTitle = 'My Subscribed Papers — PYQLAB';
$pageBreadcrumb = 'My Subscribed Papers';
$pageHeading = 'Your Subscribed Papers';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';
require_once __DIR__ . '/check_access.php';

$portalError = '';
if (!empty($_SESSION['portal_error'])) {
    $portalError = (string) $_SESSION['portal_error'];
    unset($_SESSION['portal_error']);
}
$paymentSuccess = ($_GET['payment'] ?? '') === 'success';

// 1. Fetch active subscriptions for the logged-in student
$activeSubs = getStudentActiveSubscriptions($pdo, $userId);

// 2. Load active sub-exams + live paper counts + matching course IDs
$subExamsById = [];
$subExamByCourseId = [];
try {
    $seStmt = $pdo->query(
        'SELECT se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name,
                ec.exam_code, ec.exam_name,
                (SELECT COUNT(*)
                 FROM year_wise_papers ywp
                 WHERE ywp.sub_exam_id = se.id
                   AND ywp.status = "published"
                   AND (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") > 0
                ) AS live_papers_count,
                (SELECT c.id FROM courses c
                 WHERE c.is_active = 1
                   AND REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ")
                   AND (REPLACE(UPPER(c.sub_course_name), "_", " ") = REPLACE(UPPER(se.sub_exam_code), "_", " ")
                        OR UPPER(c.title) LIKE CONCAT("%", UPPER(se.sub_exam_code), "%"))
                 ORDER BY c.id ASC LIMIT 1) AS course_id
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE ec.is_active = 1 AND se.is_active = 1
         ORDER BY ec.id ASC, se.id ASC'
    );
    foreach ($seStmt->fetchAll() as $row) {
        $seId = (int) $row['sub_exam_id'];
        $examCode = str_replace('_', ' ', strtoupper((string) $row['exam_code']));
        $row['exam_code_clean'] = $examCode;
        $subExamsById[$seId] = $row;
        if (!empty($row['course_id'])) {
            $subExamByCourseId[(int) $row['course_id']] = $seId;
        }
    }
} catch (Throwable) {}

// 3. Build deduplicated list of subscribed Sub-Exam cards
$subscribedCards = [];
$seenSubExamIds = [];
$activePassRow = getActiveUserPass($pdo, $userId);

if ($activePassRow !== null) {
    // Active PYQLAB Pass unlocks all active sub-exams
    foreach ($subExamsById as $seId => $se) {
        $seenSubExamIds[$seId] = true;
        $subscribedCards[] = [
            'sub_exam_id' => $seId,
            'exam_badge'  => $se['exam_code_clean'] . ' • ' . $se['sub_exam_code'],
            'title'       => $se['exam_code_clean'] . ' ' . $se['sub_exam_code'] . ' (2011–2026)',
            'subtitle'    => (string) $se['sub_exam_full_name'],
            'valid_until' => $activePassRow['valid_until'] ?? null,
            'live_count'  => (int) $se['live_papers_count'],
            'url'         => 'sub_exam_papers.php?sub_exam_id=' . $seId,
        ];
    }
} else {
    foreach ($activeSubs as $sub) {
        $rawId = trim((string) ($sub['item_id'] ?? ''));
        $matchedSeId = 0;

        if (ctype_digit($rawId) && isset($subExamByCourseId[(int) $rawId])) {
            $matchedSeId = $subExamByCourseId[(int) $rawId];
        } else {
            $nameUpper = strtoupper((string) ($sub['item_name'] ?? ''));
            foreach ($subExamsById as $seId => $se) {
                if (str_contains($nameUpper, $se['exam_code_clean']) && str_contains($nameUpper, strtoupper((string) $se['sub_exam_code']))) {
                    $matchedSeId = $seId;
                    break;
                }
            }
        }

        if ($matchedSeId > 0 && !isset($seenSubExamIds[$matchedSeId])) {
            $seenSubExamIds[$matchedSeId] = true;
            $se = $subExamsById[$matchedSeId];
            $subscribedCards[] = [
                'sub_exam_id' => $matchedSeId,
                'exam_badge'  => $se['exam_code_clean'] . ' • ' . $se['sub_exam_code'],
                'title'       => $se['exam_code_clean'] . ' ' . $se['sub_exam_code'] . ' (2011–2026)',
                'subtitle'    => (string) $se['sub_exam_full_name'],
                'valid_until' => $sub['valid_until'] ?? null,
                'live_count'  => (int) $se['live_papers_count'],
                'url'         => 'sub_exam_papers.php?sub_exam_id=' . $matchedSeId,
            ];
        }
    }
}
?>

<?php if ($paymentSuccess): ?>
  <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-bold flex items-center justify-between gap-4">
    <span>✓ Payment verified! Your subscribed papers are unlocked and ready below.</span>
    <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none">&times;</button>
  </div>
<?php endif; ?>

<?php if ($portalError !== ''): ?>
  <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-semibold flex items-center justify-between gap-4">
    <span><?= htmlspecialchars($portalError, ENT_QUOTES, 'UTF-8') ?></span>
    <a href="courses.php" class="shrink-0 px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold">Browse Plans &rarr;</a>
  </div>
<?php endif; ?>

<!-- Primary Dashboard Grid: Your Subscribed Papers -->
<section id="subscribed-papers" class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-7 shadow-xs space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
    <div>
      <h2 class="text-xl font-extrabold text-[#0F172A]">Your Subscribed Papers</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Select any subscribed Sub-Exam pack below to open its 2011–2026 year-wise papers.</p>
    </div>
    <a href="courses.php" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-extrabold shadow-xs transition">
      + Browse More Courses &rarr;
    </a>
  </div>

  <?php if (empty($subscribedCards)): ?>
    <div class="rounded-2xl bg-[#F8FAFC] border border-slate-200 p-8 sm:p-10 flex flex-wrap items-center justify-between gap-5">
      <div class="space-y-1.5">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#2563EB]">No Active Subscriptions</div>
        <h3 class="text-base sm:text-lg font-extrabold text-[#0F172A]">You have no subscribed papers yet</h3>
        <p class="text-xs sm:text-sm text-slate-600 max-w-xl">
          Subscribe to an individual Sub-Exam course (UPSC CSE, CSAT, CAPF, NDA, CDS, UPPSC, BPSC, UGC NET) or unlock everything with a PYQLAB Pass.
        </p>
      </div>
      <a href="courses.php" class="px-5 py-3 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs sm:text-sm font-extrabold shadow-xs transition">
        + Browse Courses &rarr;
      </a>
    </div>
  <?php else: ?>
    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
      <?php foreach ($subscribedCards as $card): ?>
        <a href="<?= htmlspecialchars($card['url'], ENT_QUOTES, 'UTF-8') ?>"
           class="group rounded-2xl border border-slate-200 bg-white hover:border-[#2563EB] hover:shadow-md p-5 flex flex-col justify-between space-y-4 transition">
          <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#10B981] text-[10px] font-extrabold uppercase tracking-wide">
                ✓ UNLOCKED &amp; ACTIVE
              </span>
              <span class="text-[11px] font-semibold text-slate-500">
                <?= !empty($card['valid_until']) ? 'Valid till ' . date('d M Y', strtotime((string) $card['valid_until'])) : 'Lifetime' ?>
              </span>
            </div>

            <div>
              <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-extrabold uppercase mb-1.5">
                <?= htmlspecialchars($card['exam_badge'], ENT_QUOTES, 'UTF-8') ?>
              </span>
              <h3 class="text-base font-extrabold text-[#0F172A] group-hover:text-[#2563EB] transition">
                <?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?>
              </h3>
              <p class="text-xs text-slate-500 mt-0.5 line-clamp-1">
                <?= htmlspecialchars($card['subtitle'], ENT_QUOTES, 'UTF-8') ?>
              </p>
            </div>

            <div class="flex items-center justify-between pt-1">
              <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-[#F8FAFC] border border-slate-200 text-xs font-bold text-slate-700">
                <span class="w-2 h-2 rounded-full <?= $card['live_count'] > 0 ? 'bg-[#10B981]' : 'bg-slate-400' ?>"></span>
                <?= $card['live_count'] ?> Live Paper<?= $card['live_count'] === 1 ? '' : 's' ?> Ready
              </span>
              <span class="text-[11px] font-bold text-slate-400">EN / हिंदी</span>
            </div>
          </div>

          <div class="pt-3 border-t border-slate-100">
            <span class="block w-full text-center py-2.5 rounded-xl bg-[#2563EB] group-hover:bg-[#1D4ED8] text-white text-xs font-extrabold transition">
              Open Year-Wise Papers &rarr;
            </span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
