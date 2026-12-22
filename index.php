<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/public_header.php';

$homePlans = [];
$homeAchievers = [];
$homeCourses = [];
$homeMentors = [];
$homeAchievements = [];
$homeGallery = [];
$homeFaqs = [];
$homeTestimonials = [];
try {
    $homePlans = $pdo->query('SELECT * FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 3')->fetchAll();
} catch (Throwable) {}
try {
    $homeAchievers = $pdo->query('SELECT * FROM achievers WHERE is_featured = 1 ORDER BY sort_order ASC, id DESC LIMIT 3')->fetchAll();
} catch (Throwable) {}
try {
    $homeCourses = $pdo->query(
        'SELECT se.id AS sub_exam_id, ec.exam_code, ec.exam_name, se.sub_exam_code, se.sub_exam_full_name,
                se.access_type, se.selling_price, se.mrp_price, se.first_paper_free,
                c.id AS course_id,
                COUNT(DISTINCT ywp.id) AS paper_count,
                MIN(ywp.paper_year) AS min_year,
                MAX(ywp.paper_year) AS max_year,
                (SELECT COUNT(*) FROM pyq_questions pq JOIN year_wise_papers yp ON yp.id = pq.paper_id WHERE pq.sub_exam_id = se.id AND yp.status = "published" AND pq.status = "published") AS question_count
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         JOIN year_wise_papers ywp ON ywp.sub_exam_id = se.id AND ywp.status = "published"
         LEFT JOIN courses c ON REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ") AND UPPER(c.sub_course_name) = UPPER(se.sub_exam_code)
         WHERE ec.is_active = 1 AND se.is_active = 1 AND se.is_purchasable = 1
         GROUP BY se.id
         ORDER BY ec.id ASC, se.id ASC
         LIMIT 4'
    )->fetchAll();
} catch (Throwable) {}
try {
    $homeMentors = $pdo->query('SELECT id, full_name, title_bio, exams_csv, experience_years, rating, slot_status FROM mentors WHERE is_active = 1 ORDER BY id ASC LIMIT 3')->fetchAll();
} catch (Throwable) {}
try {
    $homeAchievements = $pdo->query('SELECT stat_number, title_en, description FROM achievements WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC LIMIT 4')->fetchAll();
} catch (Throwable) {}
try {
    $homeGallery = $pdo->query('SELECT title_en, category, image_url FROM gallery_items WHERE is_visible = 1 ORDER BY sort_order ASC, id DESC LIMIT 4')->fetchAll();
} catch (Throwable) {}
try {
    $homeFaqs = $pdo->query('SELECT question_en, answer_en FROM faqs WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC LIMIT 5')->fetchAll();
} catch (Throwable) {}
try {
    $homeTestimonials = $pdo->query('SELECT id, name, category, designation_or_exam, photo, quote, rating FROM testimonials WHERE is_active = 1 ORDER BY display_order ASC, id DESC')->fetchAll();
} catch (Throwable) {}
?>

  <?php if ($cmsEnabled('show_hero_section')): ?>
  <!-- HERO SECTION -->
  <section class="hero-wash border-b border-[#E2E8F0]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-20">
      <div class="max-w-3xl space-y-6">
          <span class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-[#F0FDFA] border border-teal-200 text-[#0F766E] text-[11px] font-extrabold uppercase tracking-wider">
            <span class="w-1.5 h-1.5 rounded-full bg-[#0F766E]"></span>
            16 Years of Verified PYQs (2011–2026)
          </span>
          <h1 class="text-[34px] sm:text-[46px] lg:text-[52px] font-extrabold text-[#0F172A] leading-[1.12] tracking-[-0.02em]">
            <?= !empty($cms['hero_title_en'])
                ? htmlspecialchars($cms['hero_title_en'], ENT_QUOTES, 'UTF-8')
                : 'One Destination for Complete Exam Preparation' ?>
          </h1>

          <p class="text-[16px] sm:text-[18px] leading-[1.65] text-[#475569] max-w-[580px]">
            <?= !empty($cms['hero_subtitle'])
                ? htmlspecialchars($cms['hero_subtitle'], ENT_QUOTES, 'UTF-8')
                : 'Crack <strong class="text-[#0F172A] font-semibold">UPSC, UPPSC, BPSC &amp; UGC NET</strong> with precision—practice <strong class="text-[#0F172A] font-semibold">16 years of bilingual PYQs (2011–2026)</strong>, benchmark your score with live All-India Rank analytics, and accelerate with 1:1 mentor guidance.' ?>
          </p>

          <div class="flex flex-wrap items-center gap-3.5 pt-1">
            <?php
              $heroCtaLink = trim((string) ($cms['hero_cta_link'] ?? '')) ?: 'courses.php';
              $heroCtaText = trim((string) ($cms['hero_cta_text'] ?? '')) ?: 'Start ₹1 Trial Test';
            ?>
            <a href="<?= htmlspecialchars($heroCtaLink, ENT_QUOTES, 'UTF-8') ?>"
              class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl accent-bg accent-cta-shadow text-white text-sm font-bold">
              <?= htmlspecialchars($heroCtaText, ENT_QUOTES, 'UTF-8') ?>
            </a>
            <a href="test-series.php"
              class="inline-flex items-center justify-center px-5 py-3.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#0F766E] text-[#0F172A] text-sm font-bold smooth-200">
              Explore Test Series &rarr;
            </a>
          </div>
      </div>
    </div>
  </section>
  <?php endif; ?>

  <!-- MAIN PAGE CONTENT -->
  <main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 space-y-12">

    <?php if ($cmsEnabled('show_about_section')): ?>
    <!-- About & 4-Step Workflow Showcase -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-10 lg:p-12 card-elevation">
      <div class="grid lg:grid-cols-12 gap-10 lg:gap-12 items-center">
        <div class="lg:col-span-6 space-y-5">
          <span class="inline-block px-3 py-1 rounded-full accent-soft-bg accent-text text-[11px] font-bold uppercase tracking-[0.06em]">
            ABOUT PYQLAB
          </span>
          <h2 class="text-[28px] sm:text-[34px] font-extrabold text-[#0F172A] leading-[1.2] tracking-tight">
            Master Exams Through Real Previous Year Questions &amp; Mentorship
          </h2>
          <p class="text-[15px] sm:text-[16px] leading-[1.65] text-[#475569]">
            Stop guessing what examiners ask. Train directly on verified <strong class="text-[#0F172A] font-semibold">2011–2026 Previous Year Papers</strong>, uncover weak topics with <strong class="text-[#0F172A] font-semibold">subject-wise analytics</strong>, and refine your attempt strategy through <strong class="text-[#0F172A] font-semibold">personal mentor guidance</strong>.
          </p>
          <div class="flex flex-wrap items-center gap-3 pt-2">
            <a href="courses.php" class="px-5 py-3 rounded-xl accent-bg accent-cta-shadow text-white text-sm font-bold">
              Explore Courses
            </a>
            <a href="techniques.php" class="px-5 py-3 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-sm font-semibold smooth-200">
              View Mentor Techniques
            </a>
          </div>
        </div>

        <div class="lg:col-span-6 grid sm:grid-cols-2 gap-4">
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 1</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Pick Exam</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Choose UPSC, UPPSC, BPSC, or UGC NET previous year papers.</p>
          </div>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 2</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Attempt Test</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Solve timed bilingual papers with real exam rules.</p>
          </div>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 3</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Check AIR</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Compare score, percentile, and topic accuracy.</p>
          </div>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 4</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Mentor Aptitude</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Personal mentor tricks and elimination guidance.</p>
          </div>
        </div>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_courses_section')): ?>
    <!-- Featured Courses & Sub-Courses -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">EXAM PROGRAMS</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">PYQs Courses</h2>
        </div>
        <a href="courses.php" class="text-xs font-bold accent-text hover:underline">Explore All Courses &rarr;</a>
      </div>
      <?php if (empty($homeCourses)): ?>
        <div class="rounded-2xl bg-[#F8FAFC] border border-[#E2E8F0] p-8 text-center text-xs text-[#475569]">
          No published courses are available yet. Publish a year-wise paper in Admin to list courses here.
        </div>
      <?php else: ?>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php foreach ($homeCourses as $hc):
          $isFree = ($hc['access_type'] ?? 'paid') === 'free';
          $price = $isFree ? 0.0 : (float) ($hc['selling_price'] ?? 499);
          $mrp = (float) ($hc['mrp_price'] ?? 999);
          $yrSpan = (!empty($hc['min_year']) && !empty($hc['max_year'])) ? ($hc['min_year'] . '–' . $hc['max_year']) : '2011–2026';
          $courseHref = 'course_papers.php?sub_exam_id=' . (int) $hc['sub_exam_id'] . (!empty($hc['course_id']) ? '&course_id=' . (int) $hc['course_id'] : '');
        ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover">
          <div>
            <div class="flex items-center justify-between gap-1.5">
              <span class="inline-block px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-bold uppercase"><?= htmlspecialchars((string) $hc['exam_code'], ENT_QUOTES, 'UTF-8') ?></span>
              <?php if ($isFree): ?>
                <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-bold">Free</span>
              <?php elseif (!empty($hc['first_paper_free'])): ?>
                <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">1st Paper Free</span>
              <?php endif; ?>
            </div>
            <h3 class="text-sm font-extrabold text-[#0F172A] mt-2"><?= htmlspecialchars((string) $hc['exam_code'] . ' ' . (string) $hc['sub_exam_code'], ENT_QUOTES, 'UTF-8') ?> <span class="font-semibold text-[#475569]">(<?= htmlspecialchars($yrSpan, ENT_QUOTES, 'UTF-8') ?>)</span></h3>
            <p class="text-[11px] text-[#475569] mt-0.5 line-clamp-1"><?= htmlspecialchars((string) $hc['sub_exam_full_name'], ENT_QUOTES, 'UTF-8') ?></p>
            <div class="text-[11px] font-semibold text-[#64748B] mt-2"><?= (int) $hc['paper_count'] ?> Paper(s) &bull; <?= (int) $hc['question_count'] ?> Qs</div>
            <div class="flex items-baseline gap-2 my-2">
              <?php if ($isFree): ?>
                <span class="text-xl font-extrabold text-emerald-700">FREE</span>
              <?php else: ?>
                <span class="text-xl font-extrabold text-[#0F172A]">₹<?= number_format($price, 0) ?></span>
                <?php if ($mrp > $price): ?>
                  <span class="text-xs text-[#94A3B8] line-through">₹<?= number_format($mrp, 0) ?></span>
                <?php endif; ?>
              <?php endif; ?>
            </div>
          </div>
          <a href="<?= htmlspecialchars($courseHref, ENT_QUOTES, 'UTF-8') ?>" class="mt-3 block py-2 rounded-xl accent-bg text-white text-center text-xs font-bold">View Course &rarr;</a>
        </div>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (ENABLE_PASS_PLANS && $cmsEnabled('show_pass_plans_section') && !empty($homePlans)): ?>
    <!-- Featured Pass Plans Preview -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">ALL-ACCESS PASSES</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Featured PYQLAB Pass Plans</h2>
        </div>
        <a href="courses.php#passPlansSection" class="text-xs font-bold accent-text hover:underline">View All Plans &rarr;</a>
      </div>
      <div class="grid md:grid-cols-3 gap-5">
        <?php foreach ($homePlans as $pp):
          $price = (float) ($pp['price_inr'] ?? 299);
          $mrp = (float) ($pp['mrp_inr'] ?? 599);
        ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover">
          <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-bold uppercase"><?= htmlspecialchars((string) ($pp['badge'] ?: 'Popular'), ENT_QUOTES, 'UTF-8') ?></span>
            <h3 class="text-base font-extrabold text-[#0F172A] mt-2"><?= htmlspecialchars((string) $pp['name'], ENT_QUOTES, 'UTF-8') ?></h3>
            <div class="flex items-baseline gap-2 my-2">
              <span class="text-2xl font-extrabold text-[#0F172A]">₹<?= number_format($price, 0) ?></span>
              <span class="text-xs text-[#94A3B8] line-through">₹<?= number_format($mrp, 0) ?></span>
            </div>
          </div>
          <div class="grid grid-cols-2 gap-2 pt-3 border-t border-[#E2E8F0] text-xs">
            <button type="button" onclick="addToCartAjax('pass', <?= (int) $pp['id'] ?>)" class="py-2 rounded-xl bg-white border border-[#CBD5E1] font-semibold text-[#0F172A]">Add to Cart</button>
            <a href="courses.php#passPlansSection" class="py-2 rounded-xl accent-bg text-white text-center font-bold">Details</a>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_mentors_section') && !empty($homeMentors)): ?>
    <!-- Mentor Guidance Preview -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">1:1 MENTORSHIP</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Mentor Guidance</h2>
        </div>
        <a href="techniques.php#mentors" class="text-xs font-bold accent-text hover:underline">Book a Session &rarr;</a>
      </div>
      <div class="grid md:grid-cols-3 gap-5">
        <?php foreach ($homeMentors as $hm): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 space-y-2">
          <div class="flex items-center justify-between">
            <span class="px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-bold uppercase"><?= htmlspecialchars((string) $hm['exams_csv'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-[11px] font-bold text-emerald-700"><?= htmlspecialchars((string) $hm['slot_status'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <h3 class="font-extrabold text-[#0F172A] text-sm"><?= htmlspecialchars((string) $hm['full_name'], ENT_QUOTES, 'UTF-8') ?></h3>
          <p class="text-xs text-[#475569]"><?= htmlspecialchars((string) $hm['title_bio'], ENT_QUOTES, 'UTF-8') ?></p>
          <div class="text-[11px] font-semibold text-[#64748B] pt-1"><?= (int) $hm['experience_years'] ?>+ yrs exp &bull; ★ <?= number_format((float) $hm['rating'], 1) ?></div>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_achievements_section') && !empty($homeAchievements)): ?>
    <!-- Achievements / Milestones -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">MILESTONES</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Achievements &amp; Impact</h2>
        </div>
      </div>
      <div class="grid sm:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($homeAchievements as $ach): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 space-y-1.5">
          <div class="text-2xl font-black accent-text"><?= htmlspecialchars((string) $ach['stat_number'], ENT_QUOTES, 'UTF-8') ?></div>
          <h3 class="font-extrabold text-[#0F172A] text-sm"><?= htmlspecialchars((string) $ach['title_en'], ENT_QUOTES, 'UTF-8') ?></h3>
          <p class="text-xs text-[#475569] leading-relaxed"><?= htmlspecialchars((string) ($ach['description'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_achievers_section') && !empty($homeAchievers)): ?>
    <!-- Our Achievers / Toppers -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">TOPPERS SHOWCASE</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Our Top Achievers</h2>
        </div>
        <a href="our-stories.php" class="text-xs font-bold accent-text hover:underline">View All Stories &rarr;</a>
      </div>
      <div class="grid md:grid-cols-3 gap-5">
        <?php foreach ($homeAchievers as $top): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 space-y-2">
          <div class="text-[11px] font-extrabold uppercase accent-text">
            <?= htmlspecialchars((string) ($top['rank_badge'] ?? ''), ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) ($top['exam_year'] ?? ''), ENT_QUOTES, 'UTF-8') ?>
          </div>
          <h3 class="font-extrabold text-[#0F172A] text-sm"><?= htmlspecialchars((string) $top['full_name'], ENT_QUOTES, 'UTF-8') ?></h3>
          <p class="text-xs text-[#475569] italic leading-relaxed">&ldquo;<?= htmlspecialchars((string) ($top['quote_en'] ?? ''), ENT_QUOTES, 'UTF-8') ?>&rdquo;</p>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_testimonials_section') && !empty($homeTestimonials)): ?>
    <!-- Testimonials Section (Selected Officers & Students) -->
    <section id="testimonialsSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">REVIEWS &amp; SUCCESS STORIES</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Trusted by Selected Officers &amp; Aspirants</h2>
        </div>

        <div class="flex flex-wrap items-center gap-2 text-xs font-bold" id="testimonialFilterTabs">
          <button type="button" onclick="filterTestimonials('all')" data-tcat="all"
                  class="t-filter-btn px-3.5 py-2 rounded-xl accent-bg text-white transition">
            All (<?= count($homeTestimonials) ?>)
          </button>
          <button type="button" onclick="filterTestimonials('officer')" data-tcat="officer"
                  class="t-filter-btn px-3.5 py-2 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8] transition">
            Selected Officers
          </button>
          <button type="button" onclick="filterTestimonials('student')" data-tcat="student"
                  class="t-filter-btn px-3.5 py-2 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8] transition">
            Students / Aspirants
          </button>
        </div>
      </div>

      <div id="testimonialsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($homeTestimonials as $tm):
          $isOfficer = ($tm['category'] === 'officer');
          $tName = (string) $tm['name'];
          $tParts = preg_split('/\s+/', trim($tName)) ?: ['PY'];
          $tInitials = strtoupper(substr($tParts[0], 0, 1) . (isset($tParts[1]) ? substr($tParts[1], 0, 1) : ''));
          $tPhoto = trim((string) ($tm['photo'] ?? ''));
          $tRating = max(1, min(5, (int) ($tm['rating'] ?? 5)));
        ?>
        <article data-testimonial-card data-tcategory="<?= $isOfficer ? 'officer' : 'student' ?>"
                 class="rounded-2xl border p-5 flex flex-col justify-between space-y-4 accent-border-hover <?= $isOfficer ? 'bg-gradient-to-br from-[#F0FDFA] to-[#F8FAFC] border-teal-200' : 'bg-[#F8FAFC] border-[#E2E8F0]' ?>">
          <div class="space-y-3">
            <div class="flex items-center justify-between gap-2">
              <?php if ($isOfficer): ?>
                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full bg-[#0F172A] text-white text-[10px] font-extrabold uppercase tracking-wider">
                  ★ Selected Officer
                </span>
              <?php else: ?>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-extrabold uppercase tracking-wider">
                  Aspirant Review
                </span>
              <?php endif; ?>

              <span class="text-amber-500 text-xs font-bold tracking-tight" aria-label="<?= $tRating ?> out of 5 stars">
                <?= str_repeat('★', $tRating) . str_repeat('☆', 5 - $tRating) ?>
              </span>
            </div>

            <p class="text-xs sm:text-[13px] text-[#334155] leading-relaxed italic">
              &ldquo;<?= htmlspecialchars((string) $tm['quote'], ENT_QUOTES, 'UTF-8') ?>&rdquo;
            </p>
          </div>

          <div class="pt-3 border-t border-[#E2E8F0] flex items-center gap-3">
            <?php if ($tPhoto !== ''): ?>
              <img src="<?= htmlspecialchars($tPhoto, ENT_QUOTES, 'UTF-8') ?>"
                   alt="<?= htmlspecialchars($tName, ENT_QUOTES, 'UTF-8') ?>"
                   class="w-10 h-10 rounded-full object-cover border border-[#CBD5E1] shrink-0">
            <?php else: ?>
              <div class="w-10 h-10 rounded-full flex items-center justify-center text-xs font-extrabold shrink-0 <?= $isOfficer ? 'bg-[#0F172A] text-white' : 'accent-soft-bg accent-text' ?>">
                <?= htmlspecialchars($tInitials, ENT_QUOTES, 'UTF-8') ?>
              </div>
            <?php endif; ?>
            <div class="min-w-0">
              <div class="text-sm font-extrabold text-[#0F172A] truncate"><?= htmlspecialchars($tName, ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-[11px] font-semibold truncate <?= $isOfficer ? 'accent-text' : 'text-[#64748B]' ?>">
                <?= htmlspecialchars((string) $tm['designation_or_exam'], ENT_QUOTES, 'UTF-8') ?>
              </div>
            </div>
          </div>
        </article>
        <?php endforeach; ?>
      </div>
    </section>

    <script>
      function filterTestimonials(cat) {
        document.querySelectorAll('#testimonialFilterTabs .t-filter-btn').forEach(function (btn) {
          const active = btn.getAttribute('data-tcat') === cat;
          btn.className = active
            ? 't-filter-btn px-3.5 py-2 rounded-xl accent-bg text-white transition'
            : 't-filter-btn px-3.5 py-2 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] hover:border-[#94A3B8] transition';
        });
        document.querySelectorAll('#testimonialsGrid [data-testimonial-card]').forEach(function (card) {
          const match = cat === 'all' || card.getAttribute('data-tcategory') === cat;
          card.classList.toggle('hidden', !match);
        });
      }
    </script>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_gallery_section') && !empty($homeGallery)): ?>
    <!-- Photo Gallery Preview -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">EVENTS &amp; SEMINARS</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Photo Gallery</h2>
        </div>
        <a href="our-stories.php#gallerySection" class="text-xs font-bold accent-text hover:underline">View Full Gallery &rarr;</a>
      </div>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php foreach ($homeGallery as $gal): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] overflow-hidden">
          <img src="<?= htmlspecialchars((string) $gal['image_url'], ENT_QUOTES, 'UTF-8') ?>" alt="<?= htmlspecialchars((string) $gal['title_en'], ENT_QUOTES, 'UTF-8') ?>" class="w-full h-36 object-cover">
          <div class="p-3">
            <div class="text-[10px] font-bold uppercase accent-text"><?= htmlspecialchars((string) $gal['category'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="text-xs font-extrabold text-[#0F172A] mt-0.5 truncate"><?= htmlspecialchars((string) $gal['title_en'], ENT_QUOTES, 'UTF-8') ?></div>
          </div>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_faqs_section') && !empty($homeFaqs)): ?>
    <!-- FAQs Section -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">HELP &amp; SUPPORT</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Frequently Asked Questions</h2>
        </div>
        <a href="techniques.php#faqsSection" class="text-xs font-bold accent-text hover:underline">All FAQs &rarr;</a>
      </div>
      <div class="space-y-3">
        <?php foreach ($homeFaqs as $fq): ?>
        <details class="group rounded-2xl border border-[#E2E8F0] bg-[#F8FAFC] p-4">
          <summary class="cursor-pointer font-extrabold text-sm text-[#0F172A] flex items-center justify-between">
            <span><?= htmlspecialchars((string) $fq['question_en'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="text-xs accent-text ml-3">+</span>
          </summary>
          <p class="text-xs text-[#475569] mt-2 leading-relaxed"><?= htmlspecialchars((string) $fq['answer_en'], ENT_QUOTES, 'UTF-8') ?></p>
        </details>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

  </main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
