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
try {
    $homePlans = $pdo->query('SELECT * FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 3')->fetchAll();
} catch (Throwable) {}
try {
    $homeAchievers = $pdo->query('SELECT * FROM achievers WHERE is_featured = 1 ORDER BY sort_order ASC, id DESC LIMIT 3')->fetchAll();
} catch (Throwable) {}
try {
    $homeCourses = $pdo->query('SELECT id, exam_category, sub_course_name, title, price_inr, mrp_inr FROM courses WHERE is_active = 1 ORDER BY FIELD(exam_category, "UPSC", "UPPSC", "BPSC", "UGC NET"), id ASC LIMIT 4')->fetchAll();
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
?>

  <?php if ($cmsEnabled('show_hero_section')): ?>
  <!-- HERO SECTION -->
  <section class="hero-wash border-b border-[#E2E8F0]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-20">
      <div class="max-w-3xl space-y-6">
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
            <a href="<?= htmlspecialchars($cms['hero_cta_link'] ?? 'courses.php', ENT_QUOTES, 'UTF-8') ?>"
              class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl accent-bg accent-cta-shadow text-white text-sm font-bold">
              <?= htmlspecialchars($cms['hero_cta_text'] ?? 'Start ₹1 Trial Test', ENT_QUOTES, 'UTF-8') ?>
            </a>
          </div>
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

    <?php if ($cmsEnabled('show_courses_section') && !empty($homeCourses)): ?>
    <!-- Featured Courses & Sub-Courses -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">EXAM PROGRAMS</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">PYQs Courses</h2>
        </div>
        <a href="courses.php" class="text-xs font-bold accent-text hover:underline">Explore All Courses &rarr;</a>
      </div>
      <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <?php foreach ($homeCourses as $hc): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover">
          <div>
            <span class="inline-block px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-bold uppercase"><?= htmlspecialchars((string) $hc['exam_category'], ENT_QUOTES, 'UTF-8') ?></span>
            <h3 class="text-sm font-extrabold text-[#0F172A] mt-2"><?= htmlspecialchars((string) $hc['title'], ENT_QUOTES, 'UTF-8') ?></h3>
            <div class="flex items-baseline gap-2 my-2">
              <span class="text-xl font-extrabold text-[#0F172A]">₹<?= number_format((float) $hc['price_inr'], 0) ?></span>
              <span class="text-xs text-[#94A3B8] line-through">₹<?= number_format((float) $hc['mrp_inr'], 0) ?></span>
            </div>
          </div>
          <a href="courses.php?exam=<?= urlencode((string) $hc['exam_category']) ?>" class="mt-3 block py-2 rounded-xl accent-bg text-white text-center text-xs font-bold">View Course &rarr;</a>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

    <?php if ($cmsEnabled('show_pass_plans_section') && !empty($homePlans)): ?>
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
        <a href="techniques.php#mentorsSection" class="text-xs font-bold accent-text hover:underline">Book a Session &rarr;</a>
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
        <a href="techniques.php#faqSection" class="text-xs font-bold accent-text hover:underline">All FAQs &rarr;</a>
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
