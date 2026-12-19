<?php
declare(strict_types=1);

$pageTitle = 'My Subscribed Papers — PYQLAB';
$pageBreadcrumb = 'My Subscribed Papers';
$pageHeading = 'My Subscribed Papers';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';
require_once __DIR__ . '/check_access.php';

$paymentSuccess = ($_GET['payment'] ?? '') === 'success';
$portalError = '';
if (!empty($_SESSION['portal_error'])) {
    $portalError = (string) $_SESSION['portal_error'];
    unset($_SESSION['portal_error']);
}

// 1. Fetch active subscriptions & student's attempt map
$activeSubs = getStudentActiveSubscriptions($pdo, $userId);
$ywpAttemptMap = [];

try {
    $attStmt = $pdo->prepare(
        'SELECT ta.id AS attempt_id, ta.status, ta.score, t.slug, t.total_marks, ta.paper_id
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
                    'attempt_id'  => (int) $ar['attempt_id'],
                    'status'      => $st,
                    'score'       => (float) $ar['score'],
                    'total_marks' => (float) $ar['total_marks'],
                ];
            }
        }
    }
} catch (Throwable) {}

// 2. Load active sub-exams + exam metadata + matching course IDs
$subExamsById = [];
$subExamByCourseId = [];
$subExamsByExamCode = [];
$coursesById = [];
try {
    foreach ($pdo->query('SELECT id, title, exam_category, sub_course_name FROM courses WHERE is_active = 1')->fetchAll() as $cr) {
        $coursesById[(int) $cr['id']] = $cr;
    }
} catch (Throwable) {}

try {
    $seStmt = $pdo->query(
        'SELECT se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name,
                ec.id AS exam_cat_id, ec.exam_code, ec.exam_name, ec.logo AS exam_logo,
                (SELECT c.id FROM courses c
                 WHERE c.is_active = 1
                   AND REPLACE(REPLACE(UPPER(c.exam_category), "_", " "), "/", " ") = REPLACE(REPLACE(UPPER(ec.exam_code), "_", " "), "/", " ")
                   AND (REPLACE(REPLACE(UPPER(c.sub_course_name), "_", " "), "/", " ") = REPLACE(REPLACE(UPPER(se.sub_exam_code), "_", " "), "/", " ")
                        OR UPPER(c.title) LIKE CONCAT("%", UPPER(se.sub_exam_code), "%"))
                 ORDER BY c.id ASC LIMIT 1) AS course_id
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE ec.is_active = 1 AND se.is_active = 1
         ORDER BY ec.id ASC, se.id ASC'
    );
    foreach ($seStmt->fetchAll() as $row) {
        $seId = (int) $row['sub_exam_id'];
        $row['exam_code_clean'] = str_replace('_', ' ', strtoupper((string) $row['exam_code']));
        $subExamsById[$seId] = $row;
        $subExamsByExamCode[$row['exam_code_clean']][] = $row;
        if (!empty($row['course_id'])) {
            $subExamByCourseId[(int) $row['course_id']] = $seId;
        }
    }
} catch (Throwable) {}

// Also map any remaining courses to a matching sub-exam via normalized code / GS alias
foreach ($coursesById as $cid => $cr) {
    if (isset($subExamByCourseId[$cid])) {
        continue;
    }
    $cExam = str_replace(['_', '/'], ' ', strtoupper(trim((string) ($cr['exam_category'] ?? ''))));
    $cSub = str_replace(['_', '/'], ' ', strtoupper(trim((string) ($cr['sub_course_name'] ?? ''))));
    if (!empty($subExamsByExamCode[$cExam])) {
        foreach ($subExamsByExamCode[$cExam] as $seRow) {
            $seCodeNorm = str_replace(['_', '/'], ' ', strtoupper(trim((string) $seRow['sub_exam_code'])));
            if ($seCodeNorm === $cSub
                || ($cSub === 'GS' && in_array($seCodeNorm, ['PRELIMS', 'PCS', 'CSE'], true))
                || ($cSub === 'GS 1' && in_array($seCodeNorm, ['PCS', 'PRELIMS', 'CSE'], true))
            ) {
                $subExamByCourseId[$cid] = (int) $seRow['sub_exam_id'];
                break;
            }
        }
    }
}

// 3. Resolve which Sub-Exams (and fallback Courses) are unlocked for this student
$unlockedSubExamMeta = []; // sub_exam_id => ['valid_until' => ...]
$fallbackCourseCards = []; // course_id => card data when no sub_exam_id matched
$activePassRow = (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS) ? getActiveUserPass($pdo, $userId) : null;

if (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS && $activePassRow !== null) {
    foreach ($subExamsById as $seId => $se) {
        $unlockedSubExamMeta[$seId] = ['valid_until' => $activePassRow['valid_until'] ?? null];
    }
} else {
    foreach ($activeSubs as $sub) {
        $type = strtolower((string) ($sub['item_type'] ?? ''));
        if (in_array($type, ['pass_plan', 'pass'], true) && (!defined('ENABLE_PASS_PLANS') || !ENABLE_PASS_PLANS)) {
            continue;
        }
        $rawId = trim((string) ($sub['item_id'] ?? ''));
        $matchedSeId = 0;
        if ($type === 'sub_exam' && ctype_digit($rawId) && isset($subExamsById[(int) $rawId])) {
            $matchedSeId = (int) $rawId;
        } elseif (ctype_digit($rawId) && isset($subExamByCourseId[(int) $rawId])) {
            $matchedSeId = $subExamByCourseId[(int) $rawId];
        } else {
            $nameUpper = str_replace(['_', '/'], ' ', strtoupper((string) ($sub['item_name'] ?? '')));
            foreach ($subExamsById as $seId => $se) {
                $seCodeClean = str_replace(['_', '/'], ' ', strtoupper((string) $se['sub_exam_code']));
                if (str_contains($nameUpper, $se['exam_code_clean']) && str_contains($nameUpper, $seCodeClean)) {
                    $matchedSeId = $seId;
                    break;
                }
            }
        }
        if ($matchedSeId > 0) {
            if (!isset($unlockedSubExamMeta[$matchedSeId])) {
                $unlockedSubExamMeta[$matchedSeId] = ['valid_until' => $sub['valid_until'] ?? null];
            }
        } elseif (ctype_digit($rawId) && isset($coursesById[(int) $rawId])) {
            $cid = (int) $rawId;
            if (!isset($fallbackCourseCards[$cid])) {
                $cr = $coursesById[$cid];
                $exCode = strtoupper(trim((string) ($cr['exam_category'] ?: 'COURSE')));
                $subName = trim((string) ($cr['sub_course_name'] ?: ''));
                $fallbackCourseCards[$cid] = [
                    'sub_exam_id' => 0,
                    'exam_code'   => $exCode,
                    'exam_badge'  => $subName !== '' ? ($exCode . ' • ' . $subName) : $exCode,
                    'exam_logo'   => '',
                    'title'       => (string) ($cr['title'] ?: ($sub['item_name'] ?? 'Subscribed Course')),
                    'subtitle'    => 'Active Course Subscription',
                    'valid_until' => $sub['valid_until'] ?? null,
                    'live_count'  => 0,
                    'att_count'   => 0,
                    'url'         => 'course_papers.php?course_id=' . $cid,
                ];
            }
        }
    }
}

// 3b. Fetch pending / under-review orders for this student
$pendingOrders = [];
try {
    $pendStmt = $pdo->prepare(
        'SELECT o.id, COALESCE(o.order_number, o.order_uid) AS order_ref,
                COALESCE(o.final_amount, o.total_amount) AS amount,
                o.status, o.payment_status, o.payment_method, o.utr_number, o.created_at,
                GROUP_CONCAT(oi.item_title SEPARATOR ", ") AS items_title
         FROM orders o
         LEFT JOIN order_items oi ON oi.order_id = o.id
         WHERE o.user_id = ?
           AND (
             o.status IN ("pending_verification", "pending", "under_review")
             OR o.payment_status IN ("pending_verification", "pending", "under_review")
           )
           AND o.status NOT IN ("paid", "completed", "approved", "success", "rejected", "failed", "refunded")
           AND o.payment_status NOT IN ("paid", "completed", "approved", "success", "rejected", "failed", "refunded")
         GROUP BY o.id
         ORDER BY o.id DESC
         LIMIT 10'
    );
    $pendStmt->execute([$userId]);
    $pendingOrders = $pendStmt->fetchAll();
} catch (Throwable) {}

// 4. Fetch unlocked published & live year-wise papers grouped by Exam -> Sub-Exam
$subscribedCards = [];
$groupedPapers = [];
$unlockedExamCodes = [];
$totalUnlockedPapers = 0;

if (!empty($unlockedSubExamMeta)) {
    $seIds = array_keys($unlockedSubExamMeta);
    $placeholders = implode(',', array_fill(0, count($seIds), '?'));
    $pStmt = $pdo->prepare(
        "SELECT ywp.id, ywp.sub_exam_id, ywp.paper_title, ywp.paper_year, ywp.duration_mins,
                ywp.total_marks, ywp.negative_marks,
                (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = 'published') AS question_count
         FROM year_wise_papers ywp
         WHERE ywp.sub_exam_id IN ($placeholders)
           AND ywp.status = 'published'
           AND ywp.is_live = 1
         ORDER BY ywp.paper_year DESC, ywp.id DESC"
    );
    $pStmt->execute($seIds);

    $papersBySubExam = [];
    foreach ($pStmt->fetchAll() as $pr) {
        $seId = (int) $pr['sub_exam_id'];
        $ywpId = (int) $pr['id'];
        $qCnt = (int) $pr['question_count'];
        $att = $ywpAttemptMap[$ywpId] ?? null;
        $statusKey = 'not_started';
        if ($att !== null) {
            $statusKey = $att['status'] === 'in_progress' ? 'in_progress' : 'completed';
        }
        $pr['question_count'] = $qCnt;
        $pr['attempt'] = $att;
        $pr['att_status'] = $statusKey;
        $papersBySubExam[$seId][] = $pr;
        $totalUnlockedPapers++;
    }

    foreach ($unlockedSubExamMeta as $seId => $metaInfo) {
        if (!isset($subExamsById[$seId])) {
            continue;
        }
        $se = $subExamsById[$seId];
        $exCode = $se['exam_code_clean'];
        $unlockedExamCodes[$exCode] = true;
        $sePapers = $papersBySubExam[$seId] ?? [];

        $liveUploadedCnt = 0;
        $attemptedUploadedCnt = 0;
        foreach ($sePapers as $sp) {
            if ($sp['question_count'] > 0) {
                $liveUploadedCnt++;
                if ($sp['att_status'] === 'completed') {
                    $attemptedUploadedCnt++;
                }
            }
        }

        $subscribedCards[] = [
            'sub_exam_id'  => $seId,
            'exam_code'    => $exCode,
            'exam_badge'   => $exCode . ' • ' . $se['sub_exam_code'],
            'exam_logo'    => trim((string) ($se['exam_logo'] ?? '')),
            'title'        => $exCode . ' ' . $se['sub_exam_code'] . ' (2011–2026)',
            'subtitle'     => (string) $se['sub_exam_full_name'],
            'valid_until'  => $metaInfo['valid_until'],
            'live_count'   => $liveUploadedCnt,
            'att_count'    => $attemptedUploadedCnt,
            'url'          => 'sub_exam_papers.php?sub_exam_id=' . $seId,
        ];

        if (!empty($sePapers)) {
            $groupedPapers[] = [
                'sub_exam_id' => $seId,
                'exam_code'   => $exCode,
                'sub_code'    => (string) $se['sub_exam_code'],
                'sub_name'    => (string) $se['sub_exam_full_name'],
                'papers'      => $sePapers,
            ];
        }
    }
}

foreach ($fallbackCourseCards as $fc) {
    $subscribedCards[] = $fc;
}
?>

<?php if ($paymentSuccess): ?>
  <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-bold flex items-center justify-between gap-4">
    <span>✓ Payment verified! Your subscribed courses and papers are unlocked below.</span>
    <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none">&times;</button>
  </div>
<?php endif; ?>

<?php if ($portalError !== ''): ?>
  <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-semibold flex items-center justify-between gap-4">
    <span><?= htmlspecialchars($portalError, ENT_QUOTES, 'UTF-8') ?></span>
    <a href="courses.php" class="shrink-0 px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold">Browse Courses &rarr;</a>
  </div>
<?php endif; ?>

<?php if (!empty($pendingOrders)): ?>
  <!-- Pending Verification Orders -->
  <section class="bg-amber-50/80 border border-amber-200 rounded-2xl p-5 sm:p-6 shadow-xs space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-amber-200/70 pb-3">
      <div>
        <h2 class="text-base sm:text-lg font-extrabold text-amber-950">Pending Verification (<?= count($pendingOrders) ?>)</h2>
        <p class="text-xs text-amber-800">We received your order. Once payment is verified, your papers will unlock automatically below.</p>
      </div>
      <span class="px-3 py-1 rounded-full bg-amber-100 border border-amber-300 text-amber-900 text-[11px] font-extrabold uppercase tracking-wide">
        Awaiting Approval
      </span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
      <?php foreach ($pendingOrders as $po):
        $stRaw = strtolower((string) ($po['payment_status'] ?: $po['status']));
        $stLabel = in_array($stRaw, ['pending_verification', 'under_review'], true) ? 'Under Verification' : 'Payment Pending';
      ?>
        <div class="bg-white border border-amber-200 rounded-xl p-4 flex flex-col justify-between gap-3">
          <div class="flex items-start justify-between gap-3">
            <div class="min-w-0">
              <div class="text-[11px] font-bold text-slate-400">Order #<?= htmlspecialchars((string) $po['order_ref'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-sm font-extrabold text-[#0F172A] mt-0.5"><?= htmlspecialchars((string) ($po['items_title'] ?: 'Course Subscription'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <span class="shrink-0 px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold uppercase">
              <?= htmlspecialchars($stLabel, ENT_QUOTES, 'UTF-8') ?>
            </span>
          </div>
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs text-slate-600 pt-2 border-t border-slate-100">
            <span>Amount: <strong class="text-[#0F172A]">₹<?= number_format((float) $po['amount'], 2) ?></strong></span>
            <?php if (!empty($po['utr_number'])): ?>
              <span>UTR: <strong class="text-[#0F172A]"><?= htmlspecialchars((string) $po['utr_number'], ENT_QUOTES, 'UTF-8') ?></strong></span>
            <?php else: ?>
              <span>Method: <strong><?= htmlspecialchars((string) ($po['payment_method'] ?: 'UPI / QR'), ENT_QUOTES, 'UTF-8') ?></strong></span>
            <?php endif; ?>
            <span><?= date('d M Y, h:i A', strtotime((string) $po['created_at'])) ?></span>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>

<?php if (empty($subscribedCards) && empty($pendingOrders)): ?>
  <!-- Empty State -->
  <section class="bg-white border border-slate-200 rounded-2xl p-10 text-center space-y-4 shadow-xs">
    <div class="w-14 h-14 mx-auto rounded-2xl bg-blue-50 text-[#2563EB] flex items-center justify-center text-2xl font-extrabold">📚</div>
    <div class="space-y-1">
      <h2 class="text-lg font-extrabold text-[#0F172A]">You have no subscribed papers yet</h2>
      <p class="text-xs sm:text-sm text-slate-500 max-w-md mx-auto">
        Unlock individual exam courses (UPSC CSE, CSAT, CAPF, UPPSC, BPSC, UGC NET) using the catalog in the top bar to practice all 2011–2026 bilingual papers.
      </p>
    </div>
  </section>
<?php elseif (!empty($subscribedCards)): ?>

  <!-- Section 1: Subscribed Courses Summary -->
  <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 shadow-xs space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
      <div>
        <h2 class="text-lg font-extrabold text-[#0F172A]">Subscribed Courses Summary (<?= count($subscribedCards) ?>)</h2>
        <p class="text-xs text-slate-500">Click any course pack to open its full year-wise roadmap or launch papers below.</p>
      </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
      <?php foreach ($subscribedCards as $card):
        $pct = $card['live_count'] > 0 ? min(100, (int) round(($card['att_count'] / $card['live_count']) * 100)) : 0;
      ?>
        <a href="<?= htmlspecialchars($card['url'], ENT_QUOTES, 'UTF-8') ?>"
           class="group rounded-2xl border border-slate-200 bg-[#F8FAFC] hover:bg-white hover:border-[#2563EB] hover:shadow-md p-5 flex flex-col justify-between space-y-4 transition">
          <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#10B981] text-[10px] font-extrabold uppercase tracking-wide">
                ✓ ACTIVE &amp; PURCHASED
              </span>
              <span class="text-[11px] font-semibold text-slate-500">
                <?= !empty($card['valid_until']) ? 'Valid till ' . date('d M Y', strtotime((string) $card['valid_until'])) : 'Lifetime Access' ?>
              </span>
            </div>

            <div class="flex items-start gap-3">
              <?php if ($card['exam_logo'] !== ''): ?>
                <div class="w-11 h-11 rounded-xl bg-white border border-slate-200 p-1 flex items-center justify-center shrink-0 overflow-hidden">
                  <img src="<?= htmlspecialchars($card['exam_logo'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars($card['exam_code'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-full object-contain">
                </div>
              <?php else: ?>
                <div class="w-11 h-11 rounded-xl bg-blue-50 text-[#1E3A8A] border border-blue-100 flex items-center justify-center text-xs font-extrabold shrink-0">
                  <?= htmlspecialchars(substr($card['exam_code'], 0, 4), ENT_QUOTES, 'UTF-8') ?>
                </div>
              <?php endif; ?>
              <div class="min-w-0">
                <span class="inline-block px-2 py-0.5 rounded-md bg-slate-200/70 text-slate-700 text-[10px] font-extrabold uppercase mb-1">
                  <?= htmlspecialchars($card['exam_badge'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <h3 class="text-base font-extrabold text-[#0F172A] group-hover:text-[#2563EB] transition truncate">
                  <?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5 line-clamp-1"><?= htmlspecialchars($card['subtitle'], ENT_QUOTES, 'UTF-8') ?></p>
              </div>
            </div>

            <div class="space-y-1.5 pt-1">
              <div class="flex items-center justify-between text-[11px] font-bold text-slate-600">
                <span><?= $card['att_count'] ?> / <?= $card['live_count'] ?> Papers Attempted</span>
                <span><?= $pct ?>%</span>
              </div>
              <div class="w-full h-2 rounded-full bg-slate-200 overflow-hidden">
                <div class="h-full rounded-full bg-[#2563EB]" style="width: <?= $pct ?>%"></div>
              </div>
            </div>
          </div>

          <div class="pt-3 border-t border-slate-200/70">
            <span class="block w-full text-center py-2.5 rounded-xl bg-[#2563EB] group-hover:bg-[#1D4ED8] text-white text-xs font-extrabold transition">
              View Papers &rarr;
            </span>
          </div>
        </a>
      <?php endforeach; ?>
    </div>
  </section>

  <!-- Section 2: Unlocked Year-Wise Papers List -->
  <section class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-6 shadow-xs space-y-5">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
      <div>
        <h2 class="text-lg font-extrabold text-[#0F172A]">Unlocked Year-Wise Papers (<?= $totalUnlockedPapers ?>)</h2>
        <p class="text-xs text-slate-500">Filter by Exam or attempt status. Only papers with uploaded questions can be started.</p>
      </div>

      <div class="flex flex-wrap items-center gap-2 text-xs">
        <select id="spExamFilter" onchange="filterUnlockedPapers()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F8FAFC] font-bold text-[#0F172A]">
          <option value="">All Exams</option>
          <?php foreach (array_keys($unlockedExamCodes) as $exC): ?>
            <option value="<?= htmlspecialchars($exC, ENT_QUOTES, 'UTF-8') ?>"><?= htmlspecialchars($exC, ENT_QUOTES, 'UTF-8') ?></option>
          <?php endforeach; ?>
        </select>
        <input type="search" id="spSearchInput" oninput="filterUnlockedPapers()" placeholder="Search paper or year..."
               class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F8FAFC] outline-none w-48">
      </div>
    </div>

    <div class="flex flex-wrap gap-2 text-xs font-bold" id="spStatusTabs">
      <button type="button" onclick="setSpStatus('all')" data-spst="all" class="sp-st-btn px-3.5 py-1.5 rounded-xl bg-[#0F3D2E] text-white">All</button>
      <button type="button" onclick="setSpStatus('not_started')" data-spst="not_started" class="sp-st-btn px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700">Not Started</button>
      <button type="button" onclick="setSpStatus('in_progress')" data-spst="in_progress" class="sp-st-btn px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700">In Progress</button>
      <button type="button" onclick="setSpStatus('completed')" data-spst="completed" class="sp-st-btn px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700">Completed</button>
    </div>

    <?php if (empty($groupedPapers)): ?>
      <div class="rounded-2xl bg-slate-50 border border-dashed border-slate-200 p-8 text-center text-xs text-slate-500">
        No published year-wise papers found for your subscribed courses yet.
      </div>
    <?php else: ?>
      <div id="spGroupsContainer" class="space-y-6">
        <?php foreach ($groupedPapers as $grp): ?>
          <div data-sp-group class="space-y-3">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
              <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded bg-[#0F3D2E] text-white text-[10px] font-extrabold uppercase">
                  <?= htmlspecialchars($grp['exam_code'] . ' • ' . $grp['sub_code'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <h3 class="text-sm font-extrabold text-[#0F172A]"><?= htmlspecialchars($grp['sub_name'], ENT_QUOTES, 'UTF-8') ?></h3>
              </div>
              <span class="text-[11px] font-bold text-slate-400"><?= count($grp['papers']) ?> Paper(s)</span>
            </div>

            <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
              <?php foreach ($grp['papers'] as $p):
                $qCnt = (int) $p['question_count'];
                $isUploaded = $qCnt > 0;
                $st = $p['att_status'];
                $att = $p['attempt'];
                $launchHref = 'exam-simulator.php?ywp_id=' . (int) $p['id'];
              ?>
                <div data-sp-card
                     data-exam="<?= htmlspecialchars($grp['exam_code'], ENT_QUOTES, 'UTF-8') ?>"
                     data-status="<?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?>"
                     data-search="<?= htmlspecialchars(strtolower($p['paper_title'] . ' ' . $p['paper_year'] . ' ' . $grp['sub_code']), ENT_QUOTES, 'UTF-8') ?>"
                     class="rounded-xl border p-4 flex flex-col justify-between space-y-3 <?= !$isUploaded ? 'bg-slate-50/70 border-slate-200 opacity-80' : 'bg-[#F8FAFC] border-slate-200 hover:border-[#2563EB]' ?>">
                  <div class="space-y-1.5">
                    <div class="flex items-center justify-between gap-2">
                      <span class="text-base font-black <?= $isUploaded ? 'text-[#0F3D2E]' : 'text-slate-500' ?>"><?= (int) $p['paper_year'] ?></span>
                      <?php if (!$isUploaded): ?>
                        <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-bold">Not Uploaded</span>
                      <?php elseif ($st === 'completed'): ?>
                        <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">✓ Completed</span>
                      <?php elseif ($st === 'in_progress'): ?>
                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-extrabold">In Progress</span>
                      <?php else: ?>
                        <span class="px-2 py-0.5 rounded-full bg-blue-50 text-[#2563EB] text-[10px] font-extrabold">Ready</span>
                      <?php endif; ?>
                    </div>

                    <div class="text-xs font-extrabold text-[#0F172A] line-clamp-2"><?= htmlspecialchars((string) $p['paper_title'], ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-[11px] font-semibold text-slate-500">
                      <?= $qCnt ?> Qs &bull; <?= (int) $p['duration_mins'] ?> Mins &bull; EN / हिंदी
                    </div>
                  </div>

                  <div class="pt-2 border-t border-slate-200/70">
                    <?php if (!$isUploaded): ?>
                      <button type="button" disabled style="pointer-events: none;"
                              class="w-full py-2 rounded-lg bg-slate-200 text-slate-500 text-xs font-bold cursor-not-allowed">
                        Coming Soon
                      </button>
                    <?php elseif ($st === 'completed' && $att): ?>
                      <a href="results.php?attempt_id=<?= (int) $att['attempt_id'] ?>"
                         class="block w-full text-center py-2 rounded-lg bg-[#0F3D2E] hover:bg-[#14533D] text-white text-xs font-extrabold transition">
                        View Result &rarr;
                      </a>
                    <?php elseif ($st === 'in_progress'): ?>
                      <a href="<?= htmlspecialchars($launchHref, ENT_QUOTES, 'UTF-8') ?>"
                         class="block w-full text-center py-2 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold transition">
                        Resume Test &rarr;
                      </a>
                    <?php else: ?>
                      <a href="<?= htmlspecialchars($launchHref, ENT_QUOTES, 'UTF-8') ?>"
                         class="block w-full text-center py-2 rounded-lg bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-extrabold transition">
                        Start Test &rarr;
                      </a>
                    <?php endif; ?>
                  </div>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>

      <div id="spEmptyFilter" class="hidden py-8 text-center text-xs font-semibold text-slate-500">
        No unlocked papers match your current filter.
      </div>
    <?php endif; ?>
  </section>

<?php endif; ?>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  let spStatusFilter = 'all';

  function setSpStatus(st) {
    spStatusFilter = st;
    document.querySelectorAll('#spStatusTabs .sp-st-btn').forEach(btn => {
      const act = btn.getAttribute('data-spst') === st;
      btn.className = act
        ? 'sp-st-btn px-3.5 py-1.5 rounded-xl bg-[#0F3D2E] text-white'
        : 'sp-st-btn px-3.5 py-1.5 rounded-xl bg-slate-100 text-slate-700';
    });
    filterUnlockedPapers();
  }

  function filterUnlockedPapers() {
    const ex = (document.getElementById('spExamFilter')?.value || '').toUpperCase();
    const q = (document.getElementById('spSearchInput')?.value || '').trim().toLowerCase();
    let totalVis = 0;

    document.querySelectorAll('#spGroupsContainer [data-sp-group]').forEach(grp => {
      let grpVis = 0;
      grp.querySelectorAll('[data-sp-card]').forEach(card => {
        const stOk = spStatusFilter === 'all' || card.dataset.status === spStatusFilter;
        const exOk = !ex || card.dataset.exam === ex;
        const qOk = !q || (card.dataset.search || '').includes(q);
        const show = stOk && exOk && qOk;
        card.classList.toggle('hidden', !show);
        if (show) {
          grpVis++;
          totalVis++;
        }
      });
      grp.classList.toggle('hidden', grpVis === 0);
    });

    const emptyEl = document.getElementById('spEmptyFilter');
    if (emptyEl) emptyEl.classList.toggle('hidden', totalVis > 0);
  }
</script>
