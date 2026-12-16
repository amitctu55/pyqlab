<?php
declare(strict_types=1);

$pageTitle = 'Courses & Pass Plans — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';

$selectedExamFilter = trim((string) ($_GET['exam'] ?? ''));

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
                (SELECT COUNT(*) FROM pyq_questions pq JOIN year_wise_papers yp ON yp.id = pq.paper_id WHERE pq.sub_exam_id = se.id AND yp.status = "published" AND pq.status = "published") AS question_count
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         LEFT JOIN year_wise_papers ywp ON ywp.sub_exam_id = se.id AND ywp.status = "published"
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
        $coursesByExam[$examKey][] = [
            'id' => (int) ($r['course_id'] ?: $r['sub_exam_id']),
            'sub_exam_id' => (int) $r['sub_exam_id'],
            'exam' => $examKey,
            'sub' => (string) $r['sub_exam_code'],
            'full_name' => (string) $r['sub_exam_full_name'],
            'price' => ($r['access_type'] === 'free') ? 0.0 : (float) $r['selling_price'],
            'mrp' => (float) $r['mrp_price'],
            'validity_days' => (int) ($r['validity_days'] ?? 365),
            'first_test_free' => (int) $r['first_paper_free'],
            'paper_count' => (int) $r['paper_count'],
            'min_year' => !empty($r['min_year']) ? (int) $r['min_year'] : null,
            'max_year' => !empty($r['max_year']) ? (int) $r['max_year'] : null,
            'question_count' => (int) $r['question_count'],
        ];
    }
} catch (Throwable) {
    $coursesByExam = [];
}

$examMeta = [
    'UPSC' => ['eyebrow' => 'BUNDLE 01 • UNION PUBLIC SERVICE', 'desc' => 'Authentic Prelims & CSAT PYQ papers with official keys and bilingual solutions.'],
    'UPPSC' => ['eyebrow' => 'BUNDLE 02 • UTTAR PRADESH PCS', 'desc' => 'Topic-tagged GS 1, CSAT & RO/ARO past papers with statement fact-checks.'],
    'BPSC' => ['eyebrow' => 'BUNDLE 03 • BIHAR PUBLIC SERVICE', 'desc' => 'BPSC Combined Prelims & Bihar Special PYQs mapped to recent exam trends.'],
    'UGC NET' => ['eyebrow' => 'BUNDLE 04 • NTA UGC NET / JRF', 'desc' => 'Paper 1 & Humanities subject-wise previous papers for JRF mastery.'],
];

$passPlans = [];
try {
    $passPlans = $pdo->query('SELECT * FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
} catch (Throwable) {}
if (empty($passPlans)) {
    try {
        $passPlans = $pdo->query('SELECT * FROM plans WHERE is_active = 1 ORDER BY price_inr ASC')->fetchAll();
    } catch (Throwable) {}
}
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-10">

  <!-- Page Header -->
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">EXAM PROGRAMS • 2011–2026</div>
      <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Courses &amp; PYQLAB Pass Plans</h1>
      <p class="text-sm sm:text-base text-[#475569] mt-1">Unlock individual sub-courses or get unlimited access across all exams with one pass.</p>
    </div>
    <div class="flex flex-wrap gap-2 text-xs font-bold">
      <a href="courses.php" class="px-3.5 py-2 rounded-xl border <?= $selectedExamFilter === '' ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">All Exams</a>
      <?php foreach (array_keys($coursesByExam) as $ex): ?>
        <a href="courses.php?exam=<?= urlencode($ex) ?>" class="px-3.5 py-2 rounded-xl border <?= strcasecmp($selectedExamFilter, $ex) === 0 ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">
          <?= htmlspecialchars($ex, ENT_QUOTES, 'UTF-8') ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($cmsEnabled('show_courses_section')): ?>
  <!-- Exam Programs Grid -->
  <section id="courses" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 lg:p-10 card-elevation">
    <div class="mb-6">
      <h2 class="text-2xl font-extrabold text-[#0F172A]">Explore Courses &amp; Year-Wise Papers</h2>
      <p class="text-sm text-[#475569] mt-1">Choose a sub-course to try its 1st paper free or unlock the complete 16-year bilingual PYQ bank.</p>
    </div>

    <div class="space-y-8" id="coursesGrid">
      <?php
        $renderedAnyCourse = false;
        foreach ($coursesByExam as $examKey => $subCourses):
          if ($selectedExamFilter !== '' && strcasecmp($selectedExamFilter, $examKey) !== 0) continue;
          if (empty($subCourses)) continue;
          $renderedAnyCourse = true;
          $meta = $examMeta[$examKey] ?? ['eyebrow' => 'EXAM PROGRAM', 'desc' => 'Authentic bilingual PYQ papers with official keys and explanations.'];
      ?>
      <div class="rounded-3xl border border-[#E2E8F0] bg-[#F8FAFC] p-5 sm:p-6 space-y-5" data-exam-card="<?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?>">
        <div class="flex flex-wrap items-end justify-between gap-3 border-b border-[#E2E8F0] pb-4">
          <div>
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text"><?= htmlspecialchars($meta['eyebrow'], ENT_QUOTES, 'UTF-8') ?></div>
            <h3 class="text-xl font-extrabold text-[#0F172A] mt-0.5"><?= htmlspecialchars($examCategories[$examKey] ?? ($examKey . ' PYQs'), ENT_QUOTES, 'UTF-8') ?></h3>
            <p class="text-xs text-[#475569] mt-1"><?= htmlspecialchars($meta['desc'], ENT_QUOTES, 'UTF-8') ?></p>
          </div>
          <span class="px-3 py-1 rounded-full bg-white border border-[#E2E8F0] text-xs font-extrabold text-[#0F172A]">
            <?= count($subCourses) ?> Sub-Exam<?= count($subCourses) === 1 ? '' : 's' ?>
          </span>
        </div>

        <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-4">
          <?php foreach ($subCourses as $sc):
            $isFree = ((float) $sc['price']) <= 0.0;
            $mrp = (float) $sc['mrp'];
            $price = (float) $sc['price'];
            $offPct = (!$isFree && $mrp > $price) ? (int) round((($mrp - $price) / $mrp) * 100) : 0;
            $yrRange = ($sc['min_year'] && $sc['max_year']) ? ($sc['min_year'] . '–' . $sc['max_year']) : '2011–2026';
            $paperUrl = 'course_papers.php?sub_exam_id=' . (int) $sc['sub_exam_id'] . '&course_id=' . (int) $sc['id'];
          ?>
          <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between gap-4 accent-border-hover">
            <div>
              <div class="flex items-center justify-between gap-2 mb-2">
                <span class="px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-extrabold uppercase">
                  <?= htmlspecialchars($sc['exam'] . ' • ' . $sc['sub'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if ($isFree): ?>
                  <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">FREE</span>
                <?php elseif ($sc['first_test_free']): ?>
                  <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">1st Paper Free</span>
                <?php endif; ?>
              </div>

              <a href="<?= htmlspecialchars($paperUrl, ENT_QUOTES, 'UTF-8') ?>" class="block group">
                <h4 class="text-base font-extrabold text-[#0F172A] group-hover:underline"><?= htmlspecialchars($sc['sub'], ENT_QUOTES, 'UTF-8') ?></h4>
                <p class="text-xs text-[#475569] mt-0.5 line-clamp-1"><?= htmlspecialchars($sc['full_name'], ENT_QUOTES, 'UTF-8') ?></p>
              </a>

              <div class="mt-3 flex flex-wrap gap-1.5 text-[11px] font-semibold text-[#64748B]">
                <span class="px-2 py-0.5 rounded bg-[#F8FAFC] border border-[#E2E8F0]"><?= htmlspecialchars($yrRange, ENT_QUOTES, 'UTF-8') ?></span>
                <span class="px-2 py-0.5 rounded bg-[#F8FAFC] border border-[#E2E8F0]"><?= (int) $sc['paper_count'] ?> Paper(s)</span>
                <span class="px-2 py-0.5 rounded bg-[#F8FAFC] border border-[#E2E8F0]"><?= (int) $sc['question_count'] ?> Qs</span>
              </div>

              <div class="flex items-baseline gap-2 mt-3">
                <?php if ($isFree): ?>
                  <span class="text-2xl font-extrabold text-emerald-700">FREE</span>
                <?php else: ?>
                  <span class="text-2xl font-extrabold text-[#0F172A]">₹<?= number_format($price, 0) ?></span>
                  <?php if ($mrp > $price): ?>
                    <span class="text-xs text-[#94A3B8] line-through">₹<?= number_format($mrp, 0) ?></span>
                  <?php endif; ?>
                  <?php if ($offPct > 0): ?>
                    <span class="text-[10px] font-bold accent-text accent-soft-bg px-2 py-0.5 rounded"><?= $offPct ?>% OFF</span>
                  <?php endif; ?>
                <?php endif; ?>
              </div>
            </div>

            <div class="pt-3 border-t border-[#E2E8F0] space-y-2">
              <a href="<?= htmlspecialchars($paperUrl, ENT_QUOTES, 'UTF-8') ?>"
                 class="block w-full py-2 rounded-xl bg-[#F8FAFC] hover:bg-slate-100 border border-[#CBD5E1] text-[#0F172A] text-center text-xs font-bold transition">
                View Year-Wise Papers &rarr;
              </a>
              <?php if (!$isFree): ?>
              <div class="grid grid-cols-2 gap-2 text-xs">
                <button type="button" onclick="addToCartAjax('course', <?= (int) $sc['id'] ?>)"
                  class="py-2 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] font-semibold smooth-200">
                  Add to Cart
                </button>
                <form action="cart_action.php" method="POST">
                  <input type="hidden" name="item_type" value="course">
                  <input type="hidden" name="item_id" value="<?= (int) $sc['id'] ?>">
                  <input type="hidden" name="action_mode" value="buy_now">
                  <button type="submit" class="w-full py-2 rounded-xl accent-bg text-white font-bold">
                    Buy Now
                  </button>
                </form>
              </div>
              <?php endif; ?>
            </div>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endforeach; ?>
      <?php if (!$renderedAnyCourse): ?>
        <div class="rounded-2xl bg-[#F8FAFC] border border-dashed border-[#CBD5E1] p-10 text-center text-sm text-[#64748B]">
          No published courses are available for this exam category yet.
        </div>
      <?php endif; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($cmsEnabled('show_pass_plans_section')): ?>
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
  document.getElementById('coursesGrid')?.addEventListener('change', (e) => {
    const sel = e.target.closest('.course-sub-select');
    if (!sel) return;
    const opt = sel.options[sel.selectedIndex];
    const card = sel.closest('[data-exam-card]');
    const courseId = sel.value;
    const subExamId = opt.dataset.subExamId || '';
    card.querySelector('.course-sub-badge').textContent = opt.dataset.sub || '';
    card.querySelector('.course-price-badge').textContent = `₹${opt.dataset.price || '499'}`;
    card.querySelector('.course-free-link').href = `course_papers.php?sub_exam_id=${encodeURIComponent(subExamId)}&course_id=${encodeURIComponent(courseId)}&free=1`;
    card.querySelector('.course-buy-id').value = courseId;
  });

  function handleCourseCartClick(btn) {
    const card = btn.closest('[data-exam-card]');
    addToCartAjax('course', card.querySelector('.course-sub-select').value);
  }
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
