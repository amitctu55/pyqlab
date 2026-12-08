<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/public_header.php';

$homePlans = [];
$homeAchievers = [];
try {
    $homePlans = $pdo->query('SELECT * FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC LIMIT 3')->fetchAll();
} catch (Throwable) {}
try {
    $homeAchievers = $pdo->query('SELECT * FROM achievers WHERE is_featured = 1 ORDER BY sort_order ASC, id DESC LIMIT 3')->fetchAll();
} catch (Throwable) {}
?>

  <?php if ($cmsEnabled('show_hero_section')): ?>
  <!-- HERO SECTION -->
  <section class="hero-wash border-b border-[#E2E8F0]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 lg:py-20">
      <div class="grid lg:grid-cols-12 gap-10 lg:gap-12 items-center">

        <!-- Left Column -->
        <div class="lg:col-span-7 space-y-6">
          <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-full accent-soft-bg accent-text text-xs font-bold tracking-wide">
            <span class="w-2 h-2 rounded-full accent-dot-bg"></span>
            <span>Bilingual EN / HI • Official Answer Keys</span>
          </div>

          <h1 class="text-[34px] sm:text-[46px] lg:text-[52px] font-extrabold text-[#0F172A] leading-[1.12] tracking-[-0.02em]">
            <?= !empty($cms['hero_title_en'])
                ? htmlspecialchars($cms['hero_title_en'], ENT_QUOTES, 'UTF-8')
                : 'One Destination for Complete Exam Preparation' ?>
          </h1>

          <p class="text-[16px] sm:text-[18px] leading-[1.65] text-[#475569] max-w-[580px]">
            <?= !empty($cms['hero_subtitle'])
                ? htmlspecialchars($cms['hero_subtitle'], ENT_QUOTES, 'UTF-8')
                : 'Master <strong class="text-[#0F172A] font-semibold">UPSC, UPPSC, BPSC, and UGC NET</strong> through authentic <strong class="text-[#0F172A] font-semibold">2011–2026 Previous Year Questions</strong>, real CBT exam simulation, All-India Rank analytics, and 1:1 mentor guidance.' ?>
          </p>

          <div class="flex flex-wrap items-center gap-3.5 pt-1">
            <a href="<?= htmlspecialchars($cms['hero_cta_link'] ?? 'courses.php', ENT_QUOTES, 'UTF-8') ?>"
              class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl accent-bg accent-cta-shadow text-white text-sm font-bold">
              <?= htmlspecialchars($cms['hero_cta_text'] ?? 'Start ₹1 Trial Test', ENT_QUOTES, 'UTF-8') ?>
            </a>
            <a href="pyqs.php"
              class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-sm font-bold smooth-200">
              Explore Bilingual PYQs
            </a>
          </div>
        </div>

        <!-- Right Column: Platform Readiness Card -->
        <div class="lg:col-span-5">
          <div class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-7 card-elevation space-y-5">
            <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-4">
              <div>
                <div class="text-[11px] font-bold uppercase tracking-[0.06em] text-[#94A3B8]">LIVE EXAM LAB</div>
                <div class="text-base font-extrabold text-[#0F172A] mt-0.5">CBT Simulator &amp; AIR Engine</div>
              </div>
              <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold">2011–2026</span>
            </div>

            <div class="grid grid-cols-2 gap-3">
              <div class="rounded-2xl bg-[#F8FAFC] border border-[#E2E8F0] p-4">
                <div class="text-[11px] font-bold uppercase text-[#94A3B8]">Total PYQs</div>
                <div class="text-2xl font-extrabold text-[#0F172A] mt-1"><?= htmlspecialchars($cms['stat_total_pyqs'] ?? '25,000+', ENT_QUOTES, 'UTF-8') ?></div>
              </div>
              <div class="rounded-2xl bg-[#F8FAFC] border border-[#E2E8F0] p-4">
                <div class="text-[11px] font-bold uppercase text-[#94A3B8]">Aspirants</div>
                <div class="text-2xl font-extrabold accent-text mt-1"><?= htmlspecialchars($cms['stat_active_aspirants'] ?? '1,20,000+', ENT_QUOTES, 'UTF-8') ?></div>
              </div>
              <div class="rounded-2xl bg-[#F8FAFC] border border-[#E2E8F0] p-4">
                <div class="text-[11px] font-bold uppercase text-[#94A3B8]">Mock Tests</div>
                <div class="text-2xl font-extrabold text-[#0F172A] mt-1"><?= htmlspecialchars($cms['stat_mock_tests'] ?? '450+', ENT_QUOTES, 'UTF-8') ?></div>
              </div>
              <div class="rounded-2xl bg-[#F8FAFC] border border-[#E2E8F0] p-4">
                <div class="text-[11px] font-bold uppercase text-[#94A3B8]">Selections</div>
                <div class="text-2xl font-extrabold text-emerald-600 mt-1"><?= htmlspecialchars($cms['stat_success_stories'] ?? '850+', ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>

            <a href="test-series.php" class="block w-full py-3 rounded-xl bg-[#081833] hover:bg-[#0F172A] text-white text-center text-xs font-bold smooth-200">
              Launch Live Mock Test &rarr;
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
            <p class="text-sm text-[#475569] leading-relaxed">Choose UPSC, UPPSC, BPSC, or UGC NET archives.</p>
          </div>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 2</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Attempt CBT</h3>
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

    <!-- Quick Portal Directory (Dedicated Pages) -->
    <section class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4">
      <a href="courses.php" class="bg-white rounded-2xl border border-[#E2E8F0] p-5 card-elevation accent-border-hover block">
        <div class="text-[11px] font-bold uppercase tracking-wider accent-text">01 • COURSES</div>
        <h3 class="text-base font-extrabold text-[#0F172A] mt-1">Exam Programs &amp; Passes</h3>
        <p class="text-xs text-[#475569] mt-1.5">2011–2026 sub-courses &amp; all-access PYQLAB passes.</p>
      </a>
      <a href="test-series.php" class="bg-white rounded-2xl border border-[#E2E8F0] p-5 card-elevation accent-border-hover block">
        <div class="text-[11px] font-bold uppercase tracking-wider accent-text">02 • TEST SERIES</div>
        <h3 class="text-base font-extrabold text-[#0F172A] mt-1">Live Mock Tests</h3>
        <p class="text-xs text-[#475569] mt-1.5">Full-length CBT tests &amp; free trial assessments.</p>
      </a>
      <a href="pyqs.php" class="bg-white rounded-2xl border border-[#E2E8F0] p-5 card-elevation accent-border-hover block">
        <div class="text-[11px] font-bold uppercase tracking-wider accent-text">03 • PYQS</div>
        <h3 class="text-base font-extrabold text-[#0F172A] mt-1">Bilingual PYQ Explorer</h3>
        <p class="text-xs text-[#475569] mt-1.5">Search &amp; practice EN/HI PYQs with solutions.</p>
      </a>
      <a href="our-stories.php" class="bg-white rounded-2xl border border-[#E2E8F0] p-5 card-elevation accent-border-hover block">
        <div class="text-[11px] font-bold uppercase tracking-wider accent-text">04 • OUR STORIES</div>
        <h3 class="text-base font-extrabold text-[#0F172A] mt-1">Toppers &amp; Gallery</h3>
        <p class="text-xs text-[#475569] mt-1.5">Achievers showcase, milestones &amp; event gallery.</p>
      </a>
      <a href="techniques.php" class="bg-white rounded-2xl border border-[#E2E8F0] p-5 card-elevation accent-border-hover block">
        <div class="text-[11px] font-bold uppercase tracking-wider accent-text">05 • TECHNIQUES</div>
        <h3 class="text-base font-extrabold text-[#0F172A] mt-1">Mentor Strategies</h3>
        <p class="text-xs text-[#475569] mt-1.5">Elimination frameworks, 1:1 mentoring &amp; FAQs.</p>
      </a>
    </section>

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

    <?php if ($cmsEnabled('show_achievers_section') && !empty($homeAchievers)): ?>
    <!-- Top 3 Achievers Preview -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
      <div class="flex flex-wrap items-end justify-between gap-3 mb-6">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">TOPPERS SHOWCASE</div>
          <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Our Top Achievers</h2>
        </div>
        <a href="our-stories.php" class="text-xs font-bold accent-text hover:underline">View All Stories &rarr;</a>
      </div>
      <div class="grid md:grid-cols-3 gap-5">
        <?php foreach ($homeAchievers as $ac): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
          <div class="flex items-center gap-3 mb-2">
            <img src="<?= htmlspecialchars($ac['photo_url'] ?: 'assets/images/favicon.png', ENT_QUOTES, 'UTF-8') ?>" class="w-11 h-11 rounded-full object-cover border border-[#E2E8F0]">
            <div>
              <div class="font-extrabold text-[#0F172A] text-sm"><?= htmlspecialchars((string) $ac['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-xs font-bold accent-text"><?= htmlspecialchars((string) $ac['rank_badge'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $ac['exam_year'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>
          <?php if (!empty($ac['quote_en'])): ?>
            <p class="text-xs text-[#475569] italic">"<?= htmlspecialchars((string) $ac['quote_en'], ENT_QUOTES, 'UTF-8') ?>"</p>
          <?php endif; ?>
        </div>
        <?php endforeach; ?>
      </div>
    </section>
    <?php endif; ?>

  </main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
