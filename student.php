<?php
declare(strict_types=1);

$pageTitle = 'Student Dashboard & Progress Report — PYQLAB';
$pageBreadcrumb = 'Student Dashboard';
$pageHeading = 'Student Dashboard';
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

// 1. Fetch active subscriptions & student attempt summary
$activeSubs = getStudentActiveSubscriptions($pdo, $userId);

$papersAttemptedCount = 0;
$avgAccuracy = 0.0;
$avgScore = 0.0;
$latestPercentile = null;
$completedAttemptsCount = 0;
$attemptedYwpIds = [];
$completedYwpScores = [];
$inProgressYwpIds = [];
$scoreTrendData = [];
$subjectAccuracyMap = [
    'History' => 0.0,
    'Polity' => 0.0,
    'Geography' => 0.0,
    'Economy' => 0.0,
    'Science and Technology' => 0.0,
    'Environment' => 0.0,
    'Current Affairs' => 0.0,
];
$attemptedQuestionsCount = 0;
$bookmarkedQuestionsCount = 0;

try {
    $kpiStmt = $pdo->prepare(
        'SELECT COUNT(DISTINCT ta.test_id) AS distinct_papers,
                SUM(CASE WHEN ta.status != "in_progress" THEN 1 ELSE 0 END) AS completed_cnt,
                AVG(CASE WHEN ta.status != "in_progress" THEN ta.accuracy_pct ELSE NULL END) AS avg_acc,
                AVG(CASE WHEN ta.status != "in_progress" THEN ta.score ELSE NULL END) AS avg_score
         FROM test_attempts ta
         WHERE ta.user_id = ?'
    );
    $kpiStmt->execute([$userId]);
    $kpi = $kpiStmt->fetch();
    if ($kpi) {
        $papersAttemptedCount = (int) ($kpi['distinct_papers'] ?? 0);
        $completedAttemptsCount = (int) ($kpi['completed_cnt'] ?? 0);
        $avgAccuracy = (float) ($kpi['avg_acc'] ?? 0.0);
        $avgScore = (float) ($kpi['avg_score'] ?? 0.0);
    }

    // Track completed & in-progress year_wise_papers + score trend
    $yAttStmt = $pdo->prepare(
        'SELECT ta.id AS attempt_id, ta.status, ta.score, ta.accuracy_pct, ta.percentile,
                t.slug, t.title AS test_title, t.total_marks, ta.paper_id, ywp.paper_year, ywp.paper_title
         FROM test_attempts ta
         JOIN tests t ON t.id = ta.test_id
         LEFT JOIN year_wise_papers ywp ON t.slug = CONCAT("ywp-", ywp.id)
         WHERE ta.user_id = ?
         ORDER BY COALESCE(ywp.paper_year, 9999) ASC, ta.id ASC'
    );
    $yAttStmt->execute([$userId]);
    foreach ($yAttStmt->fetchAll() as $ar) {
        $yId = 0;
        if (preg_match('/^ywp-(\d+)$/', (string) ($ar['slug'] ?? ''), $m)) {
            $yId = (int) $m[1];
        } elseif (!empty($ar['paper_id'])) {
            $yId = (int) $ar['paper_id'];
        }
        if ($ar['status'] === 'in_progress') {
            if ($yId > 0 && !isset($inProgressYwpIds[$yId])) {
                $inProgressYwpIds[$yId] = [
                    'attempt_id' => (int) $ar['attempt_id'],
                    'title' => (string) ($ar['paper_title'] ?: $ar['test_title']),
                ];
            }
        } else {
            if ($yId > 0 && !isset($attemptedYwpIds[$yId])) {
                $attemptedYwpIds[$yId] = (int) $ar['attempt_id'];
                $completedYwpScores[$yId] = [
                    'attempt_id' => (int) $ar['attempt_id'],
                    'score' => round((float) ($ar['score'] ?? 0), 1),
                    'total_marks' => (int) ($ar['total_marks'] ?? 200),
                ];
            }
            if ($ar['percentile'] !== null) {
                $latestPercentile = (float) $ar['percentile'];
            }
            $lbl = !empty($ar['paper_year']) ? (string) $ar['paper_year'] : mb_substr((string) $ar['test_title'], 0, 14);
            $scoreTrendData[] = [
                'label' => $lbl,
                'score' => round((float) ($ar['score'] ?? 0), 1),
                'accuracy' => round((float) ($ar['accuracy_pct'] ?? 0), 1),
            ];
        }
    }

    // Subject Strength Radar (across attempted questions)
    $subAccStmt = $pdo->prepare(
        'SELECT pq.subject_name,
                COUNT(*) AS total_q,
                SUM(CASE WHEN sa.is_correct = 1 THEN 1 ELSE 0 END) AS correct_q
         FROM student_answers sa
         JOIN test_attempts ta ON ta.id = sa.attempt_id
         JOIN pyq_questions pq ON pq.id = sa.question_id
         WHERE ta.user_id = ? AND ta.status != "in_progress"
           AND sa.selected_option IS NOT NULL AND sa.selected_option != ""
         GROUP BY pq.subject_name'
    );
    $subAccStmt->execute([$userId]);
    foreach ($subAccStmt->fetchAll() as $sr) {
        $sName = trim((string) ($sr['subject_name'] ?? ''));
        $totQ = (int) ($sr['total_q'] ?? 0);
        $corQ = (int) ($sr['correct_q'] ?? 0);
        if ($sName !== '' && $totQ > 0) {
            foreach ($subjectAccuracyMap as $k => $_) {
                if (strcasecmp($k, $sName) === 0 || str_contains(strtolower($sName), strtolower(explode(' ', $k)[0]))) {
                    $subjectAccuracyMap[$k] = round(($corQ / $totQ) * 100, 1);
                    break;
                }
            }
        }
    }

    // Attempted & Bookmarked Question counts for Completion Donut
    $aqStmt = $pdo->prepare(
        'SELECT COUNT(DISTINCT sa.question_id)
         FROM student_answers sa
         JOIN test_attempts ta ON ta.id = sa.attempt_id
         WHERE ta.user_id = ? AND sa.selected_option IS NOT NULL AND sa.selected_option != ""'
    );
    $aqStmt->execute([$userId]);
    $attemptedQuestionsCount = (int) ($aqStmt->fetchColumn() ?: 0);

    $bmStmt = $pdo->prepare('SELECT COUNT(DISTINCT question_id) FROM student_bookmarks WHERE user_id = ?');
    $bmStmt->execute([$userId]);
    $bookmarkedQuestionsCount = (int) ($bmStmt->fetchColumn() ?: 0);
} catch (Throwable) {}

// 2. Load active sub-exams + live papers (with question counts) + exam logos + matching course IDs
$subExamsById = [];
$subExamByCourseId = [];
try {
    $seStmt = $pdo->query(
        'SELECT se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name,
                ec.exam_code, ec.exam_name, ec.logo AS exam_logo,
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
        $row['live_ywp_ids'] = [];
        $row['live_papers'] = [];
        $row['total_live_qs'] = 0;
        $subExamsById[$seId] = $row;
        if (!empty($row['course_id'])) {
            $subExamByCourseId[(int) $row['course_id']] = $seId;
        }
    }

    // Fetch live published year-wise papers with question counts (newest year first)
    $ywpRows = $pdo->query(
        'SELECT ywp.id, ywp.sub_exam_id, ywp.paper_year, ywp.paper_title, ywp.total_marks,
                (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS q_count
         FROM year_wise_papers ywp
         WHERE ywp.status = "published" AND ywp.is_live = 1
         HAVING q_count > 0
         ORDER BY ywp.paper_year DESC, ywp.id DESC'
    )->fetchAll();
    foreach ($ywpRows as $yr) {
        $seId = (int) $yr['sub_exam_id'];
        if (isset($subExamsById[$seId])) {
            $subExamsById[$seId]['live_ywp_ids'][] = (int) $yr['id'];
            $subExamsById[$seId]['total_live_qs'] += (int) $yr['q_count'];
            $subExamsById[$seId]['live_papers'][] = [
                'id' => (int) $yr['id'],
                'year' => (int) $yr['paper_year'],
                'title' => (string) $yr['paper_title'],
                'total_marks' => (int) ($yr['total_marks'] ?: 200),
                'q_count' => (int) $yr['q_count'],
            ];
        }
    }
} catch (Throwable) {}

// 3. Build deduplicated list of subscribed Sub-Exam cards (with Quick-Access Papers)
$subscribedCards = [];
$seenSubExamIds = [];
$activePassRow = (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS) ? getActiveUserPass($pdo, $userId) : null;
$totalSubscribedLivePapers = 0;
$totalSubscribedQuestions = 0;
$earliestValidUntil = null;

$buildSubCard = static function (array $se, ?string $validUntil) use ($attemptedYwpIds, $completedYwpScores, $inProgressYwpIds): array {
    $seId = (int) $se['sub_exam_id'];
    $liveIds = $se['live_ywp_ids'] ?? [];
    $liveCount = count($liveIds);
    $attCount = 0;
    $lastAttId = 0;
    foreach ($liveIds as $lid) {
        if (isset($attemptedYwpIds[$lid])) {
            $attCount++;
            if ($lastAttId === 0) {
                $lastAttId = $attemptedYwpIds[$lid];
            }
        }
    }
    $quickPapers = [];
    foreach (array_slice($se['live_papers'] ?? [], 0, 6) as $lp) {
        $pid = $lp['id'];
        if (isset($completedYwpScores[$pid])) {
            $st = 'completed';
            $url = 'results.php?attempt_id=' . $completedYwpScores[$pid]['attempt_id'];
            $scoreLbl = $completedYwpScores[$pid]['score'] . '/' . $completedYwpScores[$pid]['total_marks'];
        } elseif (isset($inProgressYwpIds[$pid])) {
            $st = 'in_progress';
            $url = 'exam-simulator.php?ywp_id=' . $pid;
            $scoreLbl = 'In Progress';
        } else {
            $st = 'not_started';
            $url = 'exam-simulator.php?ywp_id=' . $pid;
            $scoreLbl = $lp['q_count'] . ' Qs';
        }
        $quickPapers[] = [
            'id' => $pid,
            'year' => $lp['year'],
            'title' => $lp['title'],
            'status' => $st,
            'url' => $url,
            'badge_text' => $scoreLbl,
        ];
    }

    $allAttempted = $liveCount > 0 && $attCount >= $liveCount;
    return [
        'sub_exam_id'   => $seId,
        'exam_code'     => $se['exam_code_clean'],
        'exam_badge'    => $se['exam_code_clean'] . ' • ' . $se['sub_exam_code'],
        'exam_logo'     => trim((string) ($se['exam_logo'] ?? '')),
        'title'         => $se['exam_code_clean'] . ' ' . $se['sub_exam_code'] . ' (2011–2026)',
        'subtitle'      => (string) $se['sub_exam_full_name'],
        'valid_until'   => $validUntil,
        'live_count'    => $liveCount,
        'total_live_qs' => (int) ($se['total_live_qs'] ?? 0),
        'att_count'     => $attCount,
        'all_done'      => $allAttempted,
        'quick_papers'  => $quickPapers,
        'url'           => 'sub_exam_papers.php?sub_exam_id=' . $seId,
    ];
};

if (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS && $activePassRow !== null) {
    foreach ($subExamsById as $seId => $se) {
        $seenSubExamIds[$seId] = true;
        $card = $buildSubCard($se, $activePassRow['valid_until'] ?? null);
        $subscribedCards[] = $card;
        $totalSubscribedLivePapers += $card['live_count'];
        $totalSubscribedQuestions += $card['total_live_qs'];
    }
} else {
    foreach ($activeSubs as $sub) {
        $type = strtolower((string) ($sub['item_type'] ?? ''));
        if (in_array($type, ['pass_plan', 'pass'], true) && (!defined('ENABLE_PASS_PLANS') || !ENABLE_PASS_PLANS)) {
            continue;
        }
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
            $card = $buildSubCard($subExamsById[$matchedSeId], $sub['valid_until'] ?? null);
            $subscribedCards[] = $card;
            $totalSubscribedLivePapers += $card['live_count'];
            $totalSubscribedQuestions += $card['total_live_qs'];
            if (!empty($card['valid_until']) && ($earliestValidUntil === null || strtotime((string) $card['valid_until']) < strtotime($earliestValidUntil))) {
                $earliestValidUntil = (string) $card['valid_until'];
            }
        }
    }
}

// 4. Determine Direct "Resume / Start Next Test" CTA
$nextTestCta = [
    'label' => 'Browse Exam Test Series',
    'paper_name' => 'No active test series unlocked yet',
    'url' => 'test-series.php',
    'is_resume' => false,
];
if (!empty($inProgressYwpIds)) {
    $firstYwpId = (int) array_key_first($inProgressYwpIds);
    $nextTestCta = [
        'label' => 'Resume Test',
        'paper_name' => $inProgressYwpIds[$firstYwpId]['title'],
        'url' => 'exam-simulator.php?ywp_id=' . $firstYwpId,
        'is_resume' => true,
    ];
} else {
    foreach ($subscribedCards as $sc) {
        foreach ($sc['quick_papers'] as $qp) {
            if ($qp['status'] === 'not_started') {
                $nextTestCta = [
                    'label' => 'Start Next Test',
                    'paper_name' => $qp['title'],
                    'url' => $qp['url'],
                    'is_resume' => false,
                ];
                break 2;
            }
        }
    }
}

$studentFirstName = explode(' ', trim((string) ($student['full_name'] ?? 'Aspirant')))[0];
$overallPct = $totalSubscribedLivePapers > 0 ? min(100, (int) round(($papersAttemptedCount / $totalSubscribedLivePapers) * 100)) : 0;
$remainingQuestionsCount = max(0, $totalSubscribedQuestions - $attemptedQuestionsCount);
?>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<?php if ($paymentSuccess): ?>
  <div class="bg-emerald-50 border border-emerald-300 text-emerald-900 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-bold flex items-center justify-between gap-4">
    <span>✓ Payment verified! Your subscribed papers are unlocked and ready below.</span>
    <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none">&times;</button>
  </div>
<?php endif; ?>

<?php if ($portalError !== ''): ?>
  <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-semibold flex items-center justify-between gap-4">
    <span><?= htmlspecialchars($portalError, ENT_QUOTES, 'UTF-8') ?></span>
    <a href="test-series.php" class="shrink-0 px-3 py-1.5 rounded-lg bg-[#2563EB] text-white text-xs font-bold">Explore Exams &rarr;</a>
  </div>
<?php endif; ?>

<!-- 1. Compact Hero Banner & Direct "Resume / Start Next Test" Bar -->
<section class="rounded-2xl bg-gradient-to-r from-[#0F172A] via-[#1E3A8A] to-[#0A3D2E] text-white px-5 py-4 sm:px-6 sm:py-5 shadow-md flex flex-wrap items-center justify-between gap-4">
  <div class="space-y-1 min-w-0">
    <div class="flex flex-wrap items-center gap-2">
      <h1 class="text-lg sm:text-xl font-extrabold tracking-tight">
        Welcome back, <?= htmlspecialchars($studentFirstName, ENT_QUOTES, 'UTF-8') ?>!
      </h1>
      <?php if (!empty($subscribedCards)): ?>
        <span class="px-2.5 py-0.5 rounded-full bg-emerald-400/20 border border-emerald-300/30 text-emerald-200 text-[10px] font-extrabold uppercase">
          <?= htmlspecialchars($subscribedCards[0]['exam_badge'], ENT_QUOTES, 'UTF-8') ?>
        </span>
      <?php endif; ?>
    </div>
    <p class="text-xs text-blue-100/90 truncate">
      Next up: <strong class="text-white"><?= htmlspecialchars($nextTestCta['paper_name'], ENT_QUOTES, 'UTF-8') ?></strong>
    </p>
  </div>

  <div class="flex flex-wrap items-center gap-2.5 text-xs font-extrabold shrink-0">
    <a href="<?= htmlspecialchars($nextTestCta['url'], ENT_QUOTES, 'UTF-8') ?>"
       class="px-4 py-2.5 rounded-xl <?= $nextTestCta['is_resume'] ? 'bg-amber-500 hover:bg-amber-600' : 'bg-[#F97316] hover:bg-orange-600' ?> text-white shadow-sm transition">
      <?= htmlspecialchars($nextTestCta['label'], ENT_QUOTES, 'UTF-8') ?> &rarr;
    </a>
    <a href="student_attempts.php"
       class="px-4 py-2.5 rounded-xl bg-white/15 hover:bg-white/25 border border-white/20 text-white transition">
      View All Scorecards
    </a>
  </div>
</section>

<!-- 2. Upgraded KPI Stats Strip (5 Cards) -->
<?php
  require_once __DIR__ . '/includes/ReferralService.php';
  $stuRefBal = ReferralService::getUserBalance($pdo, $userId);
  $stuRefCfg = ReferralService::getSettings($pdo);
  $stuRefVal = round($stuRefBal * max(0.01, (float) ($stuRefCfg['point_value_inr'] ?? 1.00)), 2);
?>
<section class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-5 gap-4">
  <!-- Active Subscriptions -->
  <div class="stu-card p-5 flex flex-col justify-between space-y-2">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Active Subscriptions</span>
      <span class="w-8 h-8 rounded-lg bg-blue-50 text-[#2563EB] flex items-center justify-center text-sm">📚</span>
    </div>
    <div class="text-2xl font-black text-[#1E3A8A]"><?= count($subscribedCards) ?> Active</div>
    <div class="text-[11px] font-semibold text-slate-500">
      <?= $earliestValidUntil ? 'Valid till ' . date('d M Y', strtotime($earliestValidUntil)) : (!empty($subscribedCards) ? 'Lifetime Access' : 'No active plan yet') ?>
    </div>
  </div>

  <!-- Papers Attempted + Mini Progress Bar -->
  <div class="stu-card p-5 flex flex-col justify-between space-y-2">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Papers Attempted</span>
      <span class="w-8 h-8 rounded-lg bg-emerald-50 text-emerald-700 flex items-center justify-center text-sm">📝</span>
    </div>
    <div class="flex items-baseline justify-between">
      <span class="text-2xl font-black text-[#0F3D2E]"><?= $papersAttemptedCount ?> <span class="text-sm font-bold text-slate-400">/ <?= $totalSubscribedLivePapers ?></span></span>
      <span class="text-xs font-extrabold text-emerald-700"><?= $overallPct ?>%</span>
    </div>
    <div class="w-full h-1.5 rounded-full bg-slate-100 overflow-hidden">
      <div class="h-full rounded-full bg-emerald-600" style="width: <?= $overallPct ?>%"></div>
    </div>
  </div>

  <!-- Average Score / Accuracy -->
  <div class="stu-card p-5 flex flex-col justify-between space-y-2">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Avg Score / Accuracy</span>
      <span class="w-8 h-8 rounded-lg bg-amber-50 text-[#F97316] flex items-center justify-center text-sm">🎯</span>
    </div>
    <div class="text-2xl font-black text-[#F97316]">
      <?= $completedAttemptsCount > 0 ? (number_format($avgScore, 1) . ' • ' . number_format($avgAccuracy, 1) . '%') : '—' ?>
    </div>
    <div class="text-[11px] font-semibold text-slate-500">
      <?= $completedAttemptsCount > 0 ? "Across {$completedAttemptsCount} completed test(s)" : 'Attempt a paper to see accuracy' ?>
    </div>
  </div>

  <!-- Estimated Rank / Streak -->
  <div class="stu-card p-5 flex flex-col justify-between space-y-2">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Percentile / Streak</span>
      <span class="w-8 h-8 rounded-lg bg-indigo-50 text-indigo-700 flex items-center justify-center text-sm">⚡</span>
    </div>
    <div class="text-2xl font-black text-indigo-900">
      <?= $latestPercentile !== null ? (number_format($latestPercentile, 1) . '%ile') : 'Day 1 Streak' ?>
    </div>
    <div class="text-[11px] font-semibold text-slate-500">
      <?= $latestPercentile !== null ? 'Latest test percentile' : 'Start today to build your streak' ?>
    </div>
  </div>

  <!-- Referral Points -->
  <a href="student_referrals.php" class="stu-card p-5 flex flex-col justify-between space-y-2 hover:border-[#0F766E]/40 transition">
    <div class="flex items-center justify-between">
      <span class="text-[11px] font-bold uppercase tracking-wider text-slate-500">Referral Points</span>
      <span class="w-8 h-8 rounded-lg bg-teal-50 text-[#0F766E] flex items-center justify-center text-sm">🎁</span>
    </div>
    <div class="text-2xl font-black text-[#0F766E]"><?= number_format($stuRefBal) ?> <span class="text-xs font-bold text-slate-400">pts</span></div>
    <div class="text-[11px] font-semibold text-slate-500">Worth ₹<?= number_format($stuRefVal, 2) ?> &bull; Refer &amp; Earn &rarr;</div>
  </a>
</section>

<!-- 3. Visual Progress Report Section (Chart.js Diagrams) -->
<section class="grid grid-cols-1 lg:grid-cols-12 gap-5">
  <!-- Card A: Score & Accuracy Trend -->
  <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs lg:col-span-5 flex flex-col justify-between space-y-3">
    <div class="flex items-center justify-between">
      <div>
        <h2 class="text-sm sm:text-base font-extrabold text-[#0F172A]">Score &amp; Accuracy Trend</h2>
        <p class="text-[11px] text-slate-500">Performance across attempted year-wise papers</p>
      </div>
      <?php if (empty($scoreTrendData)): ?>
        <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold">Preview</span>
      <?php endif; ?>
    </div>
    <div class="h-52 relative">
      <canvas id="stuTrendCanvas"></canvas>
      <?php if (empty($scoreTrendData)): ?>
        <div class="absolute inset-0 flex items-center justify-center pointer-events-none">
          <div class="px-3.5 py-2 rounded-xl bg-white/90 border border-slate-200 shadow-xs text-[11px] font-bold text-slate-600">
            Attempt your first paper to unlock score trends
          </div>
        </div>
      <?php endif; ?>
    </div>
  </div>

  <!-- Card B: Subject Strength Radar -->
  <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs lg:col-span-4 flex flex-col justify-between space-y-3">
    <div>
      <h2 class="text-sm sm:text-base font-extrabold text-[#0F172A]">Subject Strength Radar</h2>
      <p class="text-[11px] text-slate-500">Accuracy % across 7 core UPSC/PSC subjects</p>
    </div>
    <div class="h-52 relative">
      <canvas id="stuRadarCanvas"></canvas>
    </div>
  </div>

  <!-- Card C: Overall Completion Donut -->
  <div class="bg-white border border-slate-200 rounded-2xl p-5 shadow-xs lg:col-span-3 flex flex-col justify-between space-y-3">
    <div>
      <h2 class="text-sm sm:text-base font-extrabold text-[#0F172A]">Question Coverage</h2>
      <p class="text-[11px] text-slate-500">Attempted vs. Remaining vs. Bookmarked</p>
    </div>
    <div class="h-36 relative">
      <canvas id="stuDonutCanvas"></canvas>
    </div>
    <div class="grid grid-cols-3 gap-1.5 text-center text-[10px] font-bold pt-1 border-t border-slate-100">
      <div class="rounded-lg bg-emerald-50 text-emerald-800 py-1">Attempted<br><span class="text-xs font-black"><?= $attemptedQuestionsCount ?></span></div>
      <div class="rounded-lg bg-slate-100 text-slate-700 py-1">Remaining<br><span class="text-xs font-black"><?= $remainingQuestionsCount ?></span></div>
      <div class="rounded-lg bg-amber-50 text-amber-800 py-1">Saved<br><span class="text-xs font-black"><?= $bookmarkedQuestionsCount ?></span></div>
    </div>
  </div>
</section>

<!-- 4. My Subscriptions with Direct Test Launcher (#subscribed-papers) -->
<section id="subscribed-papers" class="bg-white border border-slate-200 rounded-2xl p-5 sm:p-7 shadow-xs space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
    <div>
      <h2 class="text-xl font-extrabold text-[#0F172A]">My Subscriptions &amp; Quick Test Launcher</h2>
      <p class="text-xs sm:text-sm text-slate-500 mt-0.5">Launch or resume your unlocked year-wise papers directly from your dashboard.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <a href="subscribed-papers.php" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-[#0F172A] text-xs font-extrabold transition">
        View All Subscribed Papers &rarr;
      </a>
      <a href="courses.php" class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs font-extrabold shadow-xs transition">
        + Browse Courses &rarr;
      </a>
    </div>
  </div>

  <?php if (empty($subscribedCards)): ?>
    <div class="rounded-2xl bg-[#F8FAFC] border border-dashed border-slate-300 p-8 sm:p-10 flex flex-wrap items-center justify-between gap-5">
      <div class="space-y-1.5">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#2563EB]">No Active Subscriptions</div>
        <h3 class="text-base sm:text-lg font-extrabold text-[#0F172A]">You haven't subscribed to any exam papers yet</h3>
        <p class="text-xs sm:text-sm text-slate-600 max-w-xl">
          Subscribe to an individual exam course or test series (UPSC CSE, CSAT, CAPF, NDA, CDS, UPPSC, BPSC, UGC NET) to unlock full bilingual papers.
        </p>
      </div>
      <a href="test-series.php" class="px-5 py-3 rounded-xl bg-[#2563EB] hover:bg-[#1D4ED8] text-white text-xs sm:text-sm font-extrabold shadow-xs transition">
        Browse Exam Test Series &rarr;
      </a>
    </div>
  <?php else: ?>
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
      <?php foreach ($subscribedCards as $card):
        $pct = $card['live_count'] > 0 ? min(100, (int) round(($card['att_count'] / $card['live_count']) * 100)) : 0;
      ?>
        <div class="rounded-2xl border border-slate-200 bg-white p-5 sm:p-6 flex flex-col justify-between space-y-4 shadow-xs">
          <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#10B981] text-[10px] font-extrabold uppercase tracking-wide">
                ✓ Active &amp; Purchased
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
                <span class="inline-block px-2 py-0.5 rounded-md bg-slate-100 text-slate-700 text-[10px] font-extrabold uppercase mb-1">
                  <?= htmlspecialchars($card['exam_badge'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <h3 class="text-base font-extrabold text-[#0F172A] truncate">
                  <?= htmlspecialchars($card['title'], ENT_QUOTES, 'UTF-8') ?>
                </h3>
                <p class="text-xs text-slate-500 mt-0.5 line-clamp-1">
                  <?= htmlspecialchars($card['subtitle'], ENT_QUOTES, 'UTF-8') ?>
                </p>
              </div>
            </div>

            <!-- Progress Indicator -->
            <div class="space-y-1.5 pt-1">
              <div class="flex items-center justify-between text-[11px] font-bold text-slate-600">
                <span><?= $card['att_count'] ?> / <?= $card['live_count'] ?> Papers Attempted</span>
                <span><?= $pct ?>%</span>
              </div>
              <div class="w-full h-2 rounded-full bg-slate-100 overflow-hidden">
                <div class="h-full rounded-full <?= $card['all_done'] ? 'bg-[#10B981]' : 'bg-[#2563EB]' ?>" style="width: <?= $pct ?>%"></div>
              </div>
            </div>

            <!-- Direct Quick-Access Year-Wise Test Grid -->
            <?php if (!empty($card['quick_papers'])): ?>
              <div class="pt-2 space-y-2">
                <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Quick-Launch Papers</div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                  <?php foreach ($card['quick_papers'] as $qp):
                    if ($qp['status'] === 'completed') {
                        $pillCls = 'border-emerald-200 bg-emerald-50/50';
                        $btnCls = 'bg-emerald-600 hover:bg-emerald-700 text-white';
                        $btnTxt = 'Review';
                    } elseif ($qp['status'] === 'in_progress') {
                        $pillCls = 'border-amber-200 bg-amber-50/60';
                        $btnCls = 'bg-amber-500 hover:bg-amber-600 text-white';
                        $btnTxt = 'Resume →';
                    } else {
                        $pillCls = 'border-slate-200 bg-slate-50/70 hover:border-[#2563EB]';
                        $btnCls = 'bg-[#2563EB] hover:bg-[#1D4ED8] text-white';
                        $btnTxt = 'Start →';
                    }
                  ?>
                    <a href="<?= htmlspecialchars($qp['url'], ENT_QUOTES, 'UTF-8') ?>"
                       class="rounded-xl border <?= $pillCls ?> px-3 py-2 flex items-center justify-between gap-2 text-xs transition">
                      <div class="min-w-0">
                        <div class="font-extrabold text-[#0F172A] truncate"><?= (int) $qp['year'] ?> Paper</div>
                        <div class="text-[10px] font-semibold text-slate-500 truncate"><?= htmlspecialchars($qp['badge_text'], ENT_QUOTES, 'UTF-8') ?></div>
                      </div>
                      <span class="px-2.5 py-1 rounded-lg <?= $btnCls ?> text-[10px] font-extrabold shrink-0">
                        <?= $btnTxt ?>
                      </span>
                    </a>
                  <?php endforeach; ?>
                </div>
              </div>
            <?php endif; ?>
          </div>

          <div class="pt-3 border-t border-slate-100 flex items-center justify-between">
            <a href="<?= htmlspecialchars($card['url'], ENT_QUOTES, 'UTF-8') ?>"
               class="text-xs font-extrabold text-[#2563EB] hover:underline">
              View All <?= $card['live_count'] ?> Papers &rarr;
            </a>
            <a href="student_attempts.php" class="text-[11px] font-bold text-slate-500 hover:text-[#0F172A]">
              Scorecards &amp; Mistakes
            </a>
          </div>
        </div>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</section>

<script>
  document.addEventListener('DOMContentLoaded', () => {
    const trendData = <?= json_encode($scoreTrendData, JSON_UNESCAPED_UNICODE) ?>;
    const subjMap = <?= json_encode($subjectAccuracyMap, JSON_UNESCAPED_UNICODE) ?>;
    const covCounts = [<?= $attemptedQuestionsCount ?>, <?= $remainingQuestionsCount ?>, <?= $bookmarkedQuestionsCount ?>];

    // Card A: Score & Accuracy Trend
    const hasTrend = trendData.length > 0;
    new Chart(document.getElementById('stuTrendCanvas'), {
      type: 'line',
      data: {
        labels: hasTrend ? trendData.map(x => x.label) : ['2022', '2023', '2024', '2025', '2026'],
        datasets: [
          {
            label: 'Score',
            data: hasTrend ? trendData.map(x => x.score) : [0, 0, 0, 0, 0],
            borderColor: '#2563EB',
            backgroundColor: 'rgba(37,99,235,0.12)',
            fill: true,
            tension: 0.35
          },
          {
            label: 'Accuracy %',
            data: hasTrend ? trendData.map(x => x.accuracy) : [0, 0, 0, 0, 0],
            borderColor: '#10B981',
            borderDash: [4, 4],
            tension: 0.35
          }
        ]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { labels: { boxWidth: 10, font: { size: 10, weight: 'bold' } } } },
        scales: { y: { beginAtZero: true } }
      }
    });

    // Card B: Subject Strength Radar
    new Chart(document.getElementById('stuRadarCanvas'), {
      type: 'radar',
      data: {
        labels: Object.keys(subjMap).map(s => s.replace('Science and Technology', 'Sci & Tech')),
        datasets: [{
          label: 'Accuracy %',
          data: Object.values(subjMap),
          borderColor: '#F97316',
          backgroundColor: 'rgba(249,115,22,0.18)',
          borderWidth: 2,
          pointBackgroundColor: '#F97316'
        }]
      },
      options: {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { display: false } },
        scales: { r: { min: 0, max: 100, ticks: { stepSize: 25, font: { size: 9 } }, pointLabels: { font: { size: 10, weight: 'bold' } } } }
      }
    });

    // Card C: Completion Donut
    const hasAnyCov = covCounts.some(v => v > 0);
    new Chart(document.getElementById('stuDonutCanvas'), {
      type: 'doughnut',
      data: {
        labels: ['Attempted', 'Remaining', 'Saved'],
        datasets: [{
          data: hasAnyCov ? covCounts : [0, 1, 0],
          backgroundColor: ['#10B981', '#E2E8F0', '#F59E0B'],
          borderWidth: 0
        }]
      },
      options: { responsive: true, maintainAspectRatio: false, cutout: '70%', plugins: { legend: { display: false } } }
    });
  });
</script>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
