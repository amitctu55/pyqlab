<?php
declare(strict_types=1);

$pageTitle = 'Courses & Pass Plans — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';

$selectedExamFilter = trim((string) ($_GET['exam'] ?? ''));

$coursesByExam = [];
try {
    $cRows = $pdo->query(
        'SELECT id, exam_category, sub_course_name, title, price_inr, mrp_inr, first_test_free
         FROM courses WHERE is_active = 1
         ORDER BY FIELD(exam_category, "UPSC", "UPPSC", "BPSC", "UGC NET"), id ASC'
    )->fetchAll();
    foreach ($cRows as $r) {
        $coursesByExam[$r['exam_category']][] = [
            'id' => (int) $r['id'],
            'exam' => (string) $r['exam_category'],
            'sub' => (string) $r['sub_course_name'],
            'title' => (string) $r['title'],
            'price' => (float) $r['price_inr'],
            'mrp' => (float) $r['mrp_inr'],
            'first_test_free' => (int) $r['first_test_free'],
        ];
    }
} catch (Throwable) {
    $coursesByExam = [];
}

$examMeta = [
    'UPSC' => ['eyebrow' => 'BUNDLE 01 • UNION PUBLIC SERVICE', 'desc' => 'Authentic Prelims & CSAT PYQ archives with official keys and bilingual solutions.'],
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
      <p class="text-sm sm:text-base text-[#475569] mt-1">Unlock individual sub-course archives or get unlimited access across all exams with one pass.</p>
    </div>
    <div class="flex flex-wrap gap-2 text-xs font-bold">
      <a href="courses.php" class="px-3.5 py-2 rounded-xl border <?= $selectedExamFilter === '' ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">All Exams</a>
      <?php foreach (array_keys($examMeta) as $ex): ?>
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
      <p class="text-sm text-[#475569] mt-1">Choose a sub-course to try its 1st paper free or unlock the complete 16-year bilingual archive.</p>
    </div>

    <div class="grid md:grid-cols-2 gap-5" id="coursesGrid">
      <?php foreach ($examMeta as $examKey => $meta):
          if ($selectedExamFilter !== '' && strcasecmp($selectedExamFilter, $examKey) !== 0) continue;
          $subCourses = $coursesByExam[$examKey] ?? [];
          if (empty($subCourses)) continue;
          $first = $subCourses[0];
      ?>
      <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-6 flex flex-col justify-between gap-4 accent-border-hover" data-exam-card="<?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?>">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text"><?= htmlspecialchars($meta['eyebrow'], ENT_QUOTES, 'UTF-8') ?></div>
          <h3 class="text-xl font-extrabold text-[#0F172A] mt-1"><?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?> Archive</h3>
          <p class="text-xs text-[#475569] mt-1 leading-relaxed"><?= htmlspecialchars($meta['desc'], ENT_QUOTES, 'UTF-8') ?></p>

          <label class="block text-[11px] font-bold uppercase tracking-wider text-[#475569] mt-4 mb-1.5">Select Sub-Course</label>
          <select class="course-sub-select w-full px-3 py-2.5 rounded-xl border border-[#CBD5E1] bg-white text-xs font-bold text-[#0F172A] outline-none">
            <?php foreach ($subCourses as $sc): ?>
              <option value="<?= (int) $sc['id'] ?>"
                      data-sub="<?= htmlspecialchars($sc['sub'], ENT_QUOTES, 'UTF-8') ?>"
                      data-price="<?= number_format((float) $sc['price'], 0, '.', '') ?>">
                <?= htmlspecialchars($sc['sub'], ENT_QUOTES, 'UTF-8') ?> — ₹<?= number_format((float) $sc['price'], 0) ?>
              </option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="pt-3.5 border-t border-[#E2E8F0] flex flex-wrap items-center justify-between gap-2">
          <div class="flex items-center gap-2">
            <span class="course-sub-badge text-xs font-bold text-[#0F172A]"><?= htmlspecialchars($first['sub'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="course-price-badge px-2.5 py-1 rounded-lg bg-white border border-[#E2E8F0] text-sm font-extrabold text-[#0F172A]">₹<?= number_format((float) $first['price'], 0) ?></span>
          </div>
          <div class="flex flex-wrap items-center gap-1.5">
            <a href="course_papers.php?course_id=<?= (int) $first['id'] ?>&free=1"
               class="course-free-link px-3 py-1.5 rounded-lg bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-xs font-semibold smooth-200">
              Try Free Test
            </a>
            <button type="button" onclick="handleCourseCartClick(this)"
              class="px-3 py-1.5 rounded-lg bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-xs font-semibold smooth-200">
              Add to Cart
            </button>
            <form action="cart_action.php" method="POST" class="inline">
              <input type="hidden" name="item_type" value="course">
              <input type="hidden" name="item_id" class="course-buy-id" value="<?= (int) $first['id'] ?>">
              <input type="hidden" name="action_mode" value="buy_now">
              <button type="submit" class="px-3.5 py-1.5 rounded-lg accent-bg text-white text-xs font-bold">
                Buy Now
              </button>
            </form>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($cmsEnabled('show_pass_plans_section')): ?>
  <!-- PYQLAB PASS PLANS -->
  <section id="passPlansSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 lg:p-10 card-elevation">
    <div class="max-w-2xl mb-7">
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">ALL-ACCESS PASSES</div>
      <h2 class="text-[28px] sm:text-[32px] font-extrabold text-[#0F172A] leading-[1.2] mt-1">PYQLAB Pass Plans</h2>
      <p class="text-[#475569] text-[15px] mt-1.5">Unlock every UPSC, UPPSC, BPSC &amp; UGC NET PYQ paper and CBT mock test with one pass.</p>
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
    card.querySelector('.course-sub-badge').textContent = opt.dataset.sub || '';
    card.querySelector('.course-price-badge').textContent = `₹${opt.dataset.price || '499'}`;
    card.querySelector('.course-free-link').href = `course_papers.php?course_id=${encodeURIComponent(courseId)}&free=1`;
    card.querySelector('.course-buy-id').value = courseId;
  });

  function handleCourseCartClick(btn) {
    const card = btn.closest('[data-exam-card]');
    addToCartAjax('course', card.querySelector('.course-sub-select').value);
  }
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
