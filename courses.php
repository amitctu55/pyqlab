<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
$pageTitle = (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS) ? 'Courses & Pass Plans — PYQLAB' : 'Courses & Exam Test Papers — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';
require_once __DIR__ . '/includes/student_access.php';

$selectedExamFilter = trim((string) ($_GET['exam'] ?? ''));
$loggedUserId = (int) ($loggedUser['id'] ?? 0);
$activeSubs = $loggedUserId > 0 ? getStudentActiveSubscriptions($pdo, $loggedUserId) : [];

$examCategories = [];
$coursesByExam = [];
try {
    $cRows = $pdo->query(
        'SELECT se.id AS sub_exam_id, ec.exam_code, ec.exam_name, se.sub_exam_code, se.sub_exam_full_name,
                se.access_type, se.selling_price, se.mrp_price, se.validity_days, se.first_paper_free,
                c.id AS course_id,
                COUNT(DISTINCT ywp.id) AS paper_count,
                MIN(ywp.paper_year) AS min_year,
                MAX(ywp.paper_year) AS max_year,
                (SELECT COUNT(*) FROM pyq_questions pq JOIN year_wise_papers yp ON yp.id = pq.paper_id WHERE pq.sub_exam_id = se.id AND yp.status = "published" AND yp.is_live = 1 AND pq.status = "published") AS question_count
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         LEFT JOIN year_wise_papers ywp ON ywp.sub_exam_id = se.id AND ywp.status = "published" AND ywp.is_live = 1
         LEFT JOIN courses c ON REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ") AND UPPER(c.sub_course_name) = UPPER(se.sub_exam_code)
         WHERE ec.is_active = 1 AND se.is_active = 1 AND se.is_purchasable = 1
         GROUP BY se.id
         ORDER BY ec.id ASC, se.id ASC'
    )->fetchAll();
    foreach ($cRows as $r) {
        $examKey = str_replace('_', ' ', strtoupper((string) $r['exam_code']));
        if (!isset($examCategories[$examKey])) {
            $examCategories[$examKey] = (string) $r['exam_name'];
        }
        $pCount = (int) $r['paper_count'];
        $minYr = !empty($r['min_year']) ? (int) $r['min_year'] : null;
        $maxYr = !empty($r['max_year']) ? (int) $r['max_year'] : null;
        $subExamId = (int) $r['sub_exam_id'];
        $courseId = (int) ($r['course_id'] ?: $subExamId);
        $isPurchased = $loggedUserId > 0
            ? isStudentCoursePurchased($pdo, $loggedUserId, $courseId, $subExamId, $examKey, (string) $r['sub_exam_code'], $activeSubs)
            : false;

        $coursesByExam[$examKey][] = [
            'id' => $courseId,
            'sub_exam_id' => $subExamId,
            'exam' => $examKey,
            'sub' => (string) $r['sub_exam_code'],
            'full_name' => (string) $r['sub_exam_full_name'],
            'price' => ($r['access_type'] === 'free') ? 0.0 : (float) $r['selling_price'],
            'mrp' => (float) $r['mrp_price'],
            'is_free' => $r['access_type'] === 'free',
            'is_purchased' => $isPurchased,
            'validity_days' => (int) ($r['validity_days'] ?? 365),
            'first_test_free' => (int) $r['first_paper_free'],
            'paper_count' => $pCount,
            'min_year' => $minYr,
            'max_year' => $maxYr,
            'year_range' => ($minYr && $maxYr) ? ($minYr . '–' . $maxYr) : '2011–2026',
            'question_count' => (int) $r['question_count'],
            'papers_url' => 'course_papers.php?sub_exam_id=' . $subExamId . '&course_id=' . $courseId,
        ];
    }
} catch (Throwable) {
    $coursesByExam = [];
}

$examMeta = [
    'UPSC' => ['label' => 'Select UPSC Exam', 'desc' => 'Authentic bilingual Prelims & CSAT PYQ papers with official keys and explanations.'],
    'UPPSC' => ['label' => 'Select UPPSC Paper', 'desc' => 'Topic-tagged GS 1, CSAT & RO/ARO past papers with statement fact-checks.'],
    'BPSC' => ['label' => 'Select BPSC Exam', 'desc' => 'BPSC Combined Prelims & Bihar Special PYQs mapped to recent exam trends.'],
    'UGC NET' => ['label' => 'Select UGC NET Subject', 'desc' => 'Paper 1 & Humanities subject-wise previous papers for JRF mastery.'],
];

$portalNotice = $_SESSION['portal_error'] ?? null;
unset($_SESSION['portal_error']);

$passPlans = [];
if (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS) {
    try {
        $passPlans = $pdo->query('SELECT * FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    } catch (Throwable) {}
    if (empty($passPlans)) {
        try {
            $passPlans = $pdo->query('SELECT * FROM plans WHERE is_active = 1 ORDER BY price_inr ASC')->fetchAll();
        } catch (Throwable) {}
    }
}
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-8">

  <?php if ($portalNotice): ?>
    <div class="p-4 rounded-2xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm font-bold flex items-center justify-between">
      <span><?= htmlspecialchars((string) $portalNotice, ENT_QUOTES, 'UTF-8') ?></span>
      <button type="button" onclick="this.parentElement.remove()" class="text-base leading-none">&times;</button>
    </div>
  <?php endif; ?>

  <?php if ($cmsEnabled('show_courses_section')): ?>
  <!-- Section Header & Pill Filter Bar -->
  <section id="courses" class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div class="max-w-2xl">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">EXAM PROGRAMS • 2011–2026</div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0F172A] mt-1">Courses &amp; Modules Available for Purchase</h1>
        <p class="text-sm text-[#475569] mt-1.5">
          Choose a complete UPSC module, State PSC bundle (UPPSC / BPSC), or an individual UGC NET subject course.
        </p>
      </div>

      <div class="flex flex-wrap items-center gap-2 text-xs font-bold" id="examFilterPills">
        <button type="button" onclick="filterCourseCards('all')" data-exam-filter="all"
                class="exam-pill px-4 py-2 rounded-full border transition <?= $selectedExamFilter === '' ? 'bg-[#0284C7] text-white border-transparent shadow-xs' : 'bg-white border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
          All
        </button>
        <?php foreach (array_keys($coursesByExam) as $ex):
          $isAct = $selectedExamFilter !== '' && strcasecmp($selectedExamFilter, $ex) === 0;
        ?>
          <button type="button" onclick="filterCourseCards(<?= htmlspecialchars(json_encode($ex), ENT_QUOTES, 'UTF-8') ?>)"
                  data-exam-filter="<?= htmlspecialchars($ex, ENT_QUOTES, 'UTF-8') ?>"
                  class="exam-pill px-4 py-2 rounded-full border transition <?= $isAct ? 'bg-[#0284C7] text-white border-transparent shadow-xs' : 'bg-white border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]' ?>">
            <?= htmlspecialchars($ex, ENT_QUOTES, 'UTF-8') ?>
          </button>
        <?php endforeach; ?>
      </div>
    </div>

    <!-- 2-Column Exam Category Cards -->
    <div id="coursesGrid" class="grid grid-cols-1 md:grid-cols-2 gap-6">
      <?php
        $courseIdx = 0;
        foreach ($coursesByExam as $examKey => $subCourses):
          if (empty($subCourses)) continue;
          $courseIdx++;
          $courseBadge = 'COURSE ' . str_pad((string) $courseIdx, 2, '0', STR_PAD_LEFT);
          $meta = $examMeta[$examKey] ?? [
              'label' => 'Select ' . $examKey . ' Exam',
              'desc' => 'Authentic bilingual PYQ papers with official keys and explanations.',
          ];

          // Default to first sub-exam that has uploaded papers, else index 0
          $defaultIdx = 0;
          foreach ($subCourses as $i => $scItem) {
              if ($scItem['paper_count'] > 0) {
                  $defaultIdx = $i;
                  break;
              }
          }
          $activeSub = $subCourses[$defaultIdx];
          $hasPapers = $activeSub['paper_count'] >= 1;
          $isFree = $activeSub['is_free'] || $activeSub['price'] <= 0.0;
          $isPurchased = !empty($activeSub['is_purchased']);
          $isHidden = $selectedExamFilter !== '' && strcasecmp($selectedExamFilter, $examKey) !== 0;
      ?>
        <article data-exam-card="<?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?>"
                 data-subexams="<?= htmlspecialchars(json_encode($subCourses, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8') ?>"
                 class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-7 card-elevation flex flex-col justify-between space-y-5 accent-border-hover <?= $isHidden ? 'hidden' : '' ?>">

          <div class="space-y-4">
            <!-- Top Row: COURSE 01 + Right Pill Badge -->
            <div class="flex items-center justify-between gap-2">
              <span class="px-3 py-1 rounded-full bg-sky-50 text-[#0284C7] border border-sky-100 text-[11px] font-extrabold uppercase tracking-wider">
                <?= $courseBadge ?>
              </span>
              <span data-role="status-badge"
                    class="px-3 py-1 rounded-full text-[11px] font-bold <?= $isPurchased ? 'bg-emerald-100 text-emerald-800 border border-emerald-200' : (!$hasPapers ? 'bg-slate-100 text-slate-600' : 'bg-emerald-50 text-emerald-700 border border-emerald-100') ?>">
                <?php if ($isPurchased): ?>
                  ✓ Purchased
                <?php elseif (!$hasPapers): ?>
                  Coming Soon
                <?php elseif ($activeSub['first_test_free']): ?>
                  1st Paper Free
                <?php else: ?>
                  Includes Mentorship
                <?php endif; ?>
              </span>
            </div>

            <!-- Card Title -->
            <div>
              <h2 class="text-2xl font-extrabold text-[#0F172A]"><?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?></h2>
            </div>

            <!-- Sub-Exam Dropdown -->
            <div>
              <label class="block text-[11px] font-bold uppercase tracking-wider text-[#64748B] mb-1.5">
                <?= htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8') ?>
              </label>
              <select class="course-sub-select w-full rounded-xl border border-[#CBD5E1] bg-[#F8FAFC] px-3.5 py-2.5 text-sm font-bold text-[#0F172A] focus:outline-none focus:border-[#0284C7] transition">
                <?php foreach ($subCourses as $i => $sc): ?>
                  <option value="<?= $i ?>" <?= $i === $defaultIdx ? 'selected' : '' ?>>
                    <?= htmlspecialchars($sc['sub'] . ' — ' . $sc['full_name'], ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>

            <!-- Dynamic Description & Stats -->
            <div class="space-y-2">
              <p data-role="desc" class="text-xs sm:text-sm text-[#475569] leading-relaxed line-clamp-2">
                <?= htmlspecialchars($activeSub['full_name'] . ' — ' . $meta['desc'], ENT_QUOTES, 'UTF-8') ?>
              </p>
              <div data-role="stats" class="flex flex-wrap items-center gap-2 text-[11px] font-semibold text-[#64748B]">
                <span class="px-2.5 py-0.5 rounded-md bg-[#F8FAFC] border border-[#E2E8F0]">
                  <?= (int) $activeSub['paper_count'] ?> Paper(s)
                </span>
                <span class="px-2.5 py-0.5 rounded-md bg-[#F8FAFC] border border-[#E2E8F0]">
                  <?= (int) $activeSub['question_count'] ?> Qs
                </span>
                <span class="px-2.5 py-0.5 rounded-md bg-[#F8FAFC] border border-[#E2E8F0]">
                  <?= htmlspecialchars($activeSub['year_range'], ENT_QUOTES, 'UTF-8') ?>
                </span>
              </div>
            </div>
          </div>

          <!-- Bottom Action Row -->
          <div class="pt-4 border-t border-[#E2E8F0] flex flex-wrap items-center justify-between gap-3">
            <!-- Left: Selling Price + MRP -->
            <div data-role="price-wrap" class="flex items-baseline gap-2">
              <?php if ($isFree): ?>
                <span class="text-2xl font-extrabold text-emerald-700">FREE</span>
              <?php else: ?>
                <span class="text-2xl font-extrabold text-[#0F172A]">₹<?= number_format($activeSub['price'], 0) ?></span>
                <?php if ($activeSub['mrp'] > $activeSub['price']): ?>
                  <span class="text-xs text-[#94A3B8] line-through">₹<?= number_format($activeSub['mrp'], 0) ?></span>
                <?php endif; ?>
              <?php endif; ?>
            </div>

            <!-- Right: Tests Button + Buy Course / Coming Soon -->
            <div class="flex flex-wrap items-center gap-2 text-xs">
              <a data-role="tests-link" href="<?= htmlspecialchars($activeSub['papers_url'], ENT_QUOTES, 'UTF-8') ?>"
                 class="px-3.5 py-2.5 rounded-xl bg-white border border-[#0284C7] text-[#0284C7] hover:bg-sky-50 font-bold transition">
                Tests (<?= htmlspecialchars($activeSub['year_range'], ENT_QUOTES, 'UTF-8') ?>)
              </a>

              <button type="button" data-role="purchased-btn" disabled
                      class="<?= $isPurchased ? '' : 'hidden' ?> px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-700 font-extrabold cursor-not-allowed">
                ✓ Already Purchased
              </button>

              <form data-role="buy-form" action="cart_action.php" method="POST" class="<?= !$isPurchased && $hasPapers && !$isFree ? '' : 'hidden' ?>">
                <input type="hidden" name="item_type" value="course">
                <input type="hidden" name="item_id" value="<?= (int) $activeSub['id'] ?>" data-role="buy-id">
                <input type="hidden" name="action_mode" value="buy_now">
                <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#0284C7] hover:bg-[#0369A1] text-white font-extrabold shadow-xs transition">
                  Buy Course
                </button>
              </form>

              <a data-role="free-btn" href="<?= htmlspecialchars($activeSub['papers_url'] . '&free=1', ENT_QUOTES, 'UTF-8') ?>"
                 class="<?= !$isPurchased && $hasPapers && $isFree ? '' : 'hidden' ?> px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-extrabold transition">
                Attempt Free
              </a>

              <button type="button" data-role="coming-soon-btn" disabled
                      class="<?= !$isPurchased && !$hasPapers ? '' : 'hidden' ?> px-4 py-2.5 rounded-xl bg-slate-100 border border-slate-200 text-slate-500 font-bold cursor-not-allowed">
                Coming Soon
              </button>
            </div>
          </div>

        </article>
      <?php endforeach; ?>
    </div>

    <?php if (empty($coursesByExam)): ?>
      <div class="rounded-2xl bg-white border border-dashed border-[#CBD5E1] p-10 text-center text-sm text-[#64748B]">
        No published courses are available right now.
      </div>
    <?php endif; ?>
  </section>
  <?php endif; ?>

  <?php if (ENABLE_PASS_PLANS && $cmsEnabled('show_pass_plans_section')): ?>
  <!-- PYQLAB PASS PLANS -->
  <section id="passPlansSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 lg:p-10 card-elevation">
    <div class="max-w-2xl mb-7">
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">ALL-ACCESS PASSES</div>
      <h2 class="text-[28px] sm:text-[32px] font-extrabold text-[#0F172A] leading-[1.2] mt-1">PYQLAB Pass Plans</h2>
      <p class="text-[#475569] text-[15px] mt-1.5">Unlock every UPSC, UPPSC, BPSC &amp; UGC NET PYQ paper and mock test with one pass.</p>
    </div>

    <div class="grid md:grid-cols-3 gap-5" id="passPlansGrid">
      <?php foreach ($passPlans as $idx => $pp):
        $price = (float) ($pp['price_inr'] ?? 299);
        $mrp = (float) ($pp['mrp_inr'] ?? 599);
        $off = $mrp > $price ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
        $days = (int) ($pp['duration_days'] ?? 30);
        $validity = $days >= 3650 ? 'Lifetime Access' : $days . ' Days';
        $features = json_decode((string) ($pp['features_json'] ?? '[]'), true) ?: [];
      ?>
      <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-6 flex flex-col justify-between accent-border-hover">
        <div>
          <div class="flex items-center justify-between gap-2 mb-3">
            <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[11px] font-bold uppercase tracking-[0.06em]">
              <span class="w-1.5 h-1.5 rounded-full accent-dot-bg"></span>
              <?= htmlspecialchars((string) ($pp['badge'] ?: 'Bundle 0' . ($idx + 1)), ENT_QUOTES, 'UTF-8') ?>
            </span>
            <span class="text-xs font-semibold text-[#475569]"><?= htmlspecialchars($validity, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <h3 class="text-lg font-extrabold text-[#0F172A]"><?= htmlspecialchars((string) $pp['name'], ENT_QUOTES, 'UTF-8') ?></h3>
          <div class="flex items-baseline gap-2 my-3">
            <span class="text-3xl font-extrabold text-[#0F172A]">₹<?= number_format($price, 0) ?></span>
            <span class="text-xs text-[#94A3B8] line-through">₹<?= number_format($mrp, 0) ?></span>
            <?php if ($off > 0): ?>
              <span class="text-[11px] font-bold accent-text accent-soft-bg px-2 py-0.5 rounded"><?= $off ?>% OFF</span>
            <?php endif; ?>
          </div>
          <ul class="space-y-2 text-xs text-[#475569] mb-5">
            <?php foreach ($features as $feat): ?>
              <li class="flex items-start gap-2"><span class="accent-text font-bold">✓</span><span><?= htmlspecialchars((string) $feat, ENT_QUOTES, 'UTF-8') ?></span></li>
            <?php endforeach; ?>
          </ul>
        </div>
        <div class="grid grid-cols-2 gap-2.5 pt-4 border-t border-[#E2E8F0] text-xs">
          <button type="button" onclick="addToCartAjax('pass', <?= (int) $pp['id'] ?>)"
            class="py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] font-semibold smooth-200">
            Add to Cart
          </button>
          <form action="cart_action.php" method="POST">
            <input type="hidden" name="item_type" value="pass">
            <input type="hidden" name="item_id" value="<?= (int) $pp['id'] ?>">
            <input type="hidden" name="action_mode" value="buy_now">
            <button type="submit" class="w-full py-2.5 rounded-xl accent-bg text-white font-bold">
              Buy Now
            </button>
          </form>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>
</main>

<script>
(function () {
  const EXAM_DESCS = <?= json_encode(array_map(static fn ($m) => $m['desc'], $examMeta), JSON_UNESCAPED_UNICODE) ?>;

  window.filterCourseCards = function (examKey) {
    document.querySelectorAll('#examFilterPills .exam-pill').forEach(function (btn) {
      const active = btn.getAttribute('data-exam-filter') === examKey;
      btn.className = 'exam-pill px-4 py-2 rounded-full border transition ' + (active
        ? 'bg-[#0284C7] text-white border-transparent shadow-xs'
        : 'bg-white border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8]');
    });
    document.querySelectorAll('#coursesGrid [data-exam-card]').forEach(function (card) {
      const show = examKey === 'all' || card.getAttribute('data-exam-card').toUpperCase() === examKey.toUpperCase();
      card.classList.toggle('hidden', !show);
    });
  };

  document.getElementById('coursesGrid')?.addEventListener('change', function (e) {
    const sel = e.target.closest('.course-sub-select');
    if (!sel) return;
    const card = sel.closest('[data-exam-card]');
    if (!card) return;

    let subs = [];
    try { subs = JSON.parse(card.getAttribute('data-subexams') || '[]'); } catch { return; }
    const sc = subs[Number(sel.value)];
    if (!sc) return;

    const examKey = card.getAttribute('data-exam-card') || '';
    const hasPapers = Number(sc.paper_count || 0) >= 1;
    const isFree = Boolean(sc.is_free) || Number(sc.price || 0) <= 0;
    const isPurchased = Boolean(sc.is_purchased);
    const baseDesc = EXAM_DESCS[examKey] || 'Authentic bilingual PYQ papers with official keys and explanations.';

    // 1. Status badge
    const badgeEl = card.querySelector('[data-role="status-badge"]');
    if (badgeEl) {
      if (isPurchased) {
        badgeEl.textContent = '✓ Purchased';
        badgeEl.className = 'px-3 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200';
      } else if (!hasPapers) {
        badgeEl.textContent = 'Coming Soon';
        badgeEl.className = 'px-3 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-600';
      } else if (Number(sc.first_test_free || 0) === 1) {
        badgeEl.textContent = '1st Paper Free';
        badgeEl.className = 'px-3 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-100';
      } else {
        badgeEl.textContent = 'Includes Mentorship';
        badgeEl.className = 'px-3 py-1 rounded-full text-[11px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-100';
      }
    }

    // 2. Description & Stats
    const descEl = card.querySelector('[data-role="desc"]');
    if (descEl) descEl.textContent = `${sc.full_name} — ${baseDesc}`;

    const statsEl = card.querySelector('[data-role="stats"]');
    if (statsEl) {
      statsEl.innerHTML =
        `<span class="px-2.5 py-0.5 rounded-md bg-[#F8FAFC] border border-[#E2E8F0]">${Number(sc.paper_count || 0)} Paper(s)</span>` +
        `<span class="px-2.5 py-0.5 rounded-md bg-[#F8FAFC] border border-[#E2E8F0]">${Number(sc.question_count || 0)} Qs</span>` +
        `<span class="px-2.5 py-0.5 rounded-md bg-[#F8FAFC] border border-[#E2E8F0]">${sc.year_range || '2011–2026'}</span>`;
    }

    // 3. Price & MRP
    const priceWrap = card.querySelector('[data-role="price-wrap"]');
    if (priceWrap) {
      if (isFree) {
        priceWrap.innerHTML = '<span class="text-2xl font-extrabold text-emerald-700">FREE</span>';
      } else {
        const p = Math.round(Number(sc.price || 0)).toLocaleString('en-IN');
        const m = Math.round(Number(sc.mrp || 0)).toLocaleString('en-IN');
        priceWrap.innerHTML = `<span class="text-2xl font-extrabold text-[#0F172A]">₹${p}</span>` +
          (Number(sc.mrp || 0) > Number(sc.price || 0) ? `<span class="text-xs text-[#94A3B8] line-through">₹${m}</span>` : '');
      }
    }

    // 4. Tests Link & Buy / Coming Soon buttons
    const testsLink = card.querySelector('[data-role="tests-link"]');
    if (testsLink) {
      testsLink.href = sc.papers_url;
      testsLink.textContent = `Tests (${sc.year_range || '2011–2026'})`;
    }

    const purchasedBtn = card.querySelector('[data-role="purchased-btn"]');
    const buyForm = card.querySelector('[data-role="buy-form"]');
    const buyId = card.querySelector('[data-role="buy-id"]');
    const freeBtn = card.querySelector('[data-role="free-btn"]');
    const csBtn = card.querySelector('[data-role="coming-soon-btn"]');

    if (buyId) buyId.value = String(sc.id);
    if (freeBtn) freeBtn.href = `${sc.papers_url}&free=1`;

    if (purchasedBtn) purchasedBtn.classList.toggle('hidden', !isPurchased);
    if (buyForm) buyForm.classList.toggle('hidden', !(!isPurchased && hasPapers && !isFree));
    if (freeBtn) freeBtn.classList.toggle('hidden', !(!isPurchased && hasPapers && isFree));
    if (csBtn) csBtn.classList.toggle('hidden', !(!isPurchased && !hasPapers));
  });
})();
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
