<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

// Compute dynamic cart count from session (synced with cart table)
$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;
if ($cartCount === 0 && session_id() !== '') {
    try {
        $cStmt = $pdo->prepare('SELECT item_type, item_id, item_title, unit_price FROM cart WHERE session_id = ?');
        $cStmt->execute([session_id()]);
        $dbCart = $cStmt->fetchAll();
        if ($dbCart) {
            $_SESSION['cart'] = [];
            foreach ($dbCart as $dc) {
                $k = $dc['item_type'] . ':' . $dc['item_id'];
                $_SESSION['cart'][$k] = [
                    'item_type' => $dc['item_type'],
                    'item_id' => (int) $dc['item_id'],
                    'item_title' => $dc['item_title'],
                    'unit_price' => (float) $dc['unit_price'],
                ];
            }
            $cartCount = count($_SESSION['cart']);
        }
    } catch (Throwable) {
        // Keep 0 if cart table unavailable
    }
}

$loggedUser = $_SESSION['student'] ?? null;

// Fetch Courses from `courses` table with safe static fallback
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

if (empty($coursesByExam)) {
    $coursesByExam = [
        'UPSC' => [
            ['id' => 1, 'exam' => 'UPSC', 'sub' => 'CSE', 'title' => 'UPSC CSE (2011–2026)', 'price' => 790, 'mrp' => 1499, 'first_test_free' => 1],
            ['id' => 2, 'exam' => 'UPSC', 'sub' => 'CSAT', 'title' => 'UPSC CSAT (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 3, 'exam' => 'UPSC', 'sub' => 'CAPF', 'title' => 'UPSC CAPF (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 4, 'exam' => 'UPSC', 'sub' => 'NDA', 'title' => 'UPSC NDA (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 5, 'exam' => 'UPSC', 'sub' => 'CDS', 'title' => 'UPSC CDS (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
        ],
        'UPPSC' => [
            ['id' => 6, 'exam' => 'UPPSC', 'sub' => 'GS 1', 'title' => 'UPPSC GS 1 (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 7, 'exam' => 'UPPSC', 'sub' => 'CSAT', 'title' => 'UPPSC CSAT (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 8, 'exam' => 'UPPSC', 'sub' => 'RO/ARO', 'title' => 'UPPSC RO/ARO (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 9, 'exam' => 'UPPSC', 'sub' => 'Other', 'title' => 'UPPSC Other (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
        ],
        'BPSC' => [
            ['id' => 10, 'exam' => 'BPSC', 'sub' => 'GS', 'title' => 'BPSC GS (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 11, 'exam' => 'BPSC', 'sub' => 'Other', 'title' => 'BPSC Other (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
        ],
        'UGC NET' => [
            ['id' => 12, 'exam' => 'UGC NET', 'sub' => 'History', 'title' => 'UGC NET History (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 13, 'exam' => 'UGC NET', 'sub' => 'Pol Science', 'title' => 'UGC NET Pol Science (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 14, 'exam' => 'UGC NET', 'sub' => 'Sociology', 'title' => 'UGC NET Sociology (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 15, 'exam' => 'UGC NET', 'sub' => 'Geography', 'title' => 'UGC NET Geography (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 16, 'exam' => 'UGC NET', 'sub' => 'Hindi', 'title' => 'UGC NET Hindi (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
            ['id' => 17, 'exam' => 'UGC NET', 'sub' => 'Paper 1', 'title' => 'UGC NET Paper 1 (2011–2026)', 'price' => 499, 'mrp' => 999, 'first_test_free' => 1],
        ],
    ];
}

// Fetch Pass Plans from `plans` (fallback `pass_plans` -> static array)
$passPlans = [];
try {
    $passPlans = $pdo->query('SELECT id, name, slug, duration_days, price_inr, mrp_inr, badge, features_json FROM plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    if (empty($passPlans)) {
        $passPlans = $pdo->query('SELECT id, name, slug, duration_days, price_inr, mrp_inr, badge, features_json FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    }
} catch (Throwable) {
    $passPlans = [];
}

if (empty($passPlans)) {
    $passPlans = [
        ['id' => 1, 'name' => 'Starter Monthly Pass', 'duration_days' => 30, 'price_inr' => 299, 'mrp_inr' => 599, 'badge' => 'Starter', 'features_json' => json_encode(['All 2011–2026 PYQ Papers', 'Bilingual EN + HI Solutions', 'All-India Rank Analytics'])],
        ['id' => 2, 'name' => 'Yearly Pass Pro', 'duration_days' => 365, 'price_inr' => 999, 'mrp_inr' => 1999, 'badge' => 'Most Popular', 'features_json' => json_encode(['Unlimited UPSC, UPPSC, BPSC & UGC NET', 'Full CBT Mock Simulator', '1-Year Complete Updates'])],
        ['id' => 3, 'name' => 'Lifetime Humanities Pass', 'duration_days' => 3650, 'price_inr' => 1999, 'mrp_inr' => 4999, 'badge' => 'Best Value', 'features_json' => json_encode(['Lifetime Unlimited Access', 'All Future Exam Releases Included', 'Priority Mentor Q&A Support'])],
    ];
}

// Fetch CMS settings
$cms = [];
try {
    foreach ($pdo->query('SELECT setting_key, setting_value FROM cms_settings')->fetchAll() as $row) {
        $cms[$row['setting_key']] = $row['setting_value'];
    }
} catch (Throwable) {}

$examMeta = [
    'UPSC' => ['eyebrow' => 'BUNDLE 01 • UNION PUBLIC SERVICE', 'desc' => 'Authentic Prelims & CSAT PYQ archives with official keys and bilingual solutions.'],
    'UPPSC' => ['eyebrow' => 'BUNDLE 02 • UTTAR PRADESH PCS', 'desc' => 'Topic-tagged GS 1, CSAT & RO/ARO past papers with statement fact-checks.'],
    'BPSC' => ['eyebrow' => 'BUNDLE 03 • BIHAR PUBLIC SERVICE', 'desc' => 'BPSC Combined Prelims & Bihar Special PYQs mapped to recent exam trends.'],
    'UGC NET' => ['eyebrow' => 'BUNDLE 04 • NTA UGC NET / JRF', 'desc' => 'Paper 1 & Humanities subject-wise previous papers for JRF mastery.'],
];
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth" data-theme="sky">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($cms['site_name'] ?? 'PYQLAB', ENT_QUOTES, 'UTF-8') ?> — One Destination for Complete Exam Preparation</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            navyframe: '#081833',
            headingnavy: '#0F172A',
            bodyslate: '#475569',
            coolgray: '#94A3B8',
            pagebg: '#F4F7FA',
            hairline: '#E2E8F0',
          },
          fontFamily: {
            sans: ['Plus Jakarta Sans', 'system-ui', 'sans-serif'],
            wordmark: ['Syne', 'Plus Jakarta Sans', 'sans-serif'],
          }
        }
      }
    }
  </script>
  <style>
    :root,
    [data-theme="sky"] {
      --accent-primary: #0095E8;
      --accent-hover: #0284C7;
      --accent-soft: #E0F2FE;
      --accent-shadow: rgba(0, 149, 232, 0.24);
    }
    [data-theme="indigo"] {
      --accent-primary: #6366F1;
      --accent-hover: #4F46E5;
      --accent-soft: #EEF2FF;
      --accent-shadow: rgba(99, 102, 241, 0.24);
    }
    [data-theme="rose"] {
      --accent-primary: #EC4899;
      --accent-hover: #DB2777;
      --accent-soft: #FCE7F3;
      --accent-shadow: rgba(236, 72, 153, 0.24);
    }
    [data-theme="emerald"] {
      --accent-primary: #10B981;
      --accent-hover: #059669;
      --accent-soft: #D1FAE5;
      --accent-shadow: rgba(16, 185, 129, 0.24);
    }

    body {
      font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
      background-color: #F4F7FA;
      color: #475569;
    }

    .hero-wash {
      background: linear-gradient(135deg, #F0F9FF 0%, #F7FEFF 55%, #EFFCF9 100%);
    }

    .card-elevation {
      box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04);
    }

    .accent-text {
      color: var(--accent-primary);
      transition: color 200ms ease;
    }

    .accent-bg {
      background-color: var(--accent-primary);
      transition: background-color 200ms ease, box-shadow 200ms ease, transform 200ms ease;
    }
    .accent-bg:hover {
      background-color: var(--accent-hover);
    }

    .accent-soft-bg {
      background-color: var(--accent-soft);
      transition: background-color 200ms ease, color 200ms ease;
    }

    .accent-dot-bg {
      background-color: var(--accent-primary);
      transition: background-color 200ms ease;
    }

    .accent-cta-shadow {
      box-shadow: 0 8px 20px -4px var(--accent-shadow);
    }

    .accent-border-hover {
      transition: border-color 200ms ease, transform 200ms ease, box-shadow 200ms ease;
    }
    .accent-border-hover:hover {
      border-color: var(--accent-primary);
      transform: translateY(-2px);
      box-shadow: 0 10px 24px -8px rgba(15, 23, 42, 0.08);
    }

    .theme-swatch {
      transition: transform 200ms ease, box-shadow 200ms ease;
    }
    .theme-swatch.is-active {
      box-shadow: 0 0 0 2px #FFFFFF, 0 0 0 3.5px #0F172A;
      transform: scale(1.08);
    }

    .smooth-200 {
      transition: all 200ms ease;
    }
  </style>
</head>
<body class="bg-[#F4F7FA] text-[#475569] antialiased min-h-screen flex flex-col">

  <!-- 1. Top Announcement Bar (Dismissible) -->
  <div id="announcementBar" class="bg-[#081833] text-white min-h-[40px] px-4 py-2 relative flex items-center justify-center">
    <div class="max-w-7xl w-full mx-auto flex flex-wrap items-center justify-center gap-2.5 text-xs pr-7">
      <span class="px-2.5 py-0.5 rounded-full bg-[#1EC8F5] text-[#081833] font-extrabold text-[10px] tracking-wider uppercase shrink-0">
        PYQ TRIAL
      </span>
      <p class="text-slate-200 text-center">
        Unlock your first timed test for just ₹1 across
        <strong class="text-white font-bold">UPSC, UPPSC, BPSC &amp; UGC NET</strong>
      </p>
      <a href="#courses" class="text-[#1EC8F5] underline underline-offset-2 font-bold hover:text-white smooth-200 shrink-0">
        Explore Courses
      </a>
    </div>
    <button type="button" onclick="document.getElementById('announcementBar').remove()" aria-label="Dismiss announcement"
      class="absolute right-3 top-1/2 -translate-y-1/2 w-6 h-6 rounded-md text-[#94A3B8] hover:text-white hover:bg-white/10 flex items-center justify-center text-base leading-none smooth-200">
      &times;
    </button>
  </div>

  <!-- 2. Sticky Navigation Bar (height: 72px) -->
  <header class="sticky top-0 z-50 bg-white border-b border-[#E2E8F0]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 h-[72px] flex items-center justify-between gap-4">

      <!-- Left: Gradient PQ Badge + Wide Two-Tone Wordmark -->
      <div class="flex items-center gap-6 xl:gap-8">
        <a href="index.php" class="flex items-center gap-2.5 shrink-0 focus:outline-none" aria-label="PYQLAB Home">
          <span class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#081833] via-[#0284C7] to-[#1EC8F5] text-white font-extrabold text-sm flex items-center justify-center shadow-sm tracking-tight">
            PQ
          </span>
          <span class="font-wordmark text-xl font-extrabold tracking-wider uppercase">
            <span class="text-[#0F172A]">PYQ</span><span class="accent-text">LAB</span>
          </span>
        </a>

        <!-- Center-Left: Nav Links + Compact Search -->
        <nav class="hidden lg:flex items-center gap-6 text-[14px] font-semibold text-[#475569]" aria-label="Primary Navigation">
          <a href="index.php" class="accent-text font-bold py-1.5" aria-current="page">Home</a>
          <a href="#courses" class="hover:text-[#0F172A] py-1.5 smooth-200">Courses</a>
          <a href="#passPlansSection" class="hover:text-[#0F172A] py-1.5 smooth-200">Test Series</a>
          <a href="#bundles" class="hover:text-[#0F172A] py-1.5 smooth-200">PYQs</a>
        </nav>

        <div class="hidden xl:block relative w-52">
          <div class="flex items-center bg-[#F1F5F9] border border-transparent focus-within:border-[#CBD5E1] focus-within:bg-white rounded-lg px-3 py-1.5 smooth-200">
            <svg class="w-4 h-4 text-[#94A3B8] mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text" id="globalSearchInput" autocomplete="off" aria-label="Search" placeholder="Search..."
              class="w-full bg-transparent text-xs outline-none text-[#0F172A] placeholder:text-[#94A3B8]">
          </div>
          <div id="searchDropdown" class="hidden absolute left-0 right-0 top-full mt-1.5 bg-white border border-[#E2E8F0] rounded-xl shadow-lg z-50 overflow-hidden"></div>
        </div>
      </div>

      <!-- Right Utility Cluster -->
      <div class="hidden lg:flex items-center gap-2.5 shrink-0">
        <!-- Soft-tinted Pill Badge -->
        <a href="#courses" class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full accent-soft-bg accent-text text-xs font-bold smooth-200">
          <span class="w-2 h-2 rounded-full bg-[#10B981]"></span>
          <span>₹1 Trial Test</span>
        </a>

        <!-- 4-Color Interactive Theme Switcher Capsule -->
        <div class="inline-flex items-center gap-1.5 bg-white border border-[#E2E8F0] rounded-full px-2 py-1" role="group" aria-label="Accent Theme Switcher">
          <button type="button" data-set-theme="sky" title="Sky Blue" aria-label="Sky Blue theme"
            class="theme-swatch is-active w-4 h-4 rounded-full bg-[#0095E8] cursor-pointer"></button>
          <button type="button" data-set-theme="indigo" title="Indigo Purple" aria-label="Indigo Purple theme"
            class="theme-swatch w-4 h-4 rounded-full bg-[#6366F1] cursor-pointer"></button>
          <button type="button" data-set-theme="rose" title="Rose Pink" aria-label="Rose Pink theme"
            class="theme-swatch w-4 h-4 rounded-full bg-[#EC4899] cursor-pointer"></button>
          <button type="button" data-set-theme="emerald" title="Emerald Green" aria-label="Emerald Green theme"
            class="theme-swatch w-4 h-4 rounded-full bg-[#10B981] cursor-pointer"></button>
        </div>

        <!-- Soft Rose Utility Button (Cart / Mark) -->
        <a href="cart.php" id="navCartLink"
          class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-[#FFF1F2] hover:bg-[#FFE4E6] text-[#BE123C] border border-[#FECDD3] text-xs font-bold smooth-200">
          <span>Mark</span>
          <span class="px-1.5 py-0.5 rounded bg-white/80 text-[10px] font-extrabold" id="navCartCount"><?= (int) $cartCount ?></span>
        </a>

        <!-- Subtle Gray Utility Button (Admin) -->
        <a href="admin/login.php"
          class="px-3 py-2 rounded-lg bg-[#F1F5F9] hover:bg-[#E2E8F0] text-[#0F172A] text-xs font-bold smooth-200">
          Admin
        </a>

        <!-- Solid Primary CTA Button -->
        <?php if ($loggedUser): ?>
          <a id="navAuthLink" href="<?= ($loggedUser['role_slug'] ?? 'student') === 'student' ? 'student.php' : 'admin/dashboard.php' ?>"
            class="px-4 py-2 rounded-lg accent-bg text-white text-xs font-bold">
            Dashboard (<?= htmlspecialchars(explode(' ', (string) $loggedUser['full_name'])[0], ENT_QUOTES, 'UTF-8') ?>)
          </a>
        <?php else: ?>
          <button type="button" id="navAuthLink" onclick="openAuthModal('student')"
            class="px-4 py-2 rounded-lg accent-bg text-white text-xs font-bold">
            Login / Sign Up
          </button>
        <?php endif; ?>
      </div>

      <!-- Mobile Controls (< 1024px) -->
      <div class="flex lg:hidden items-center gap-2">
        <!-- Mobile Theme Switcher -->
        <div class="inline-flex items-center gap-1 bg-white border border-[#E2E8F0] rounded-full px-1.5 py-1">
          <button type="button" data-set-theme="sky" aria-label="Sky Blue theme" class="theme-swatch is-active w-3.5 h-3.5 rounded-full bg-[#0095E8]"></button>
          <button type="button" data-set-theme="indigo" aria-label="Indigo theme" class="theme-swatch w-3.5 h-3.5 rounded-full bg-[#6366F1]"></button>
          <button type="button" data-set-theme="rose" aria-label="Rose theme" class="theme-swatch w-3.5 h-3.5 rounded-full bg-[#EC4899]"></button>
          <button type="button" data-set-theme="emerald" aria-label="Emerald theme" class="theme-swatch w-3.5 h-3.5 rounded-full bg-[#10B981]"></button>
        </div>
        <a href="cart.php" class="px-2.5 py-1.5 rounded-lg bg-[#FFF1F2] border border-[#FECDD3] text-[#BE123C] text-xs font-bold">
          Mark (<span id="mobileCartCount"><?= (int) $cartCount ?></span>)
        </a>
        <button type="button" id="mobileMenuBtn" aria-expanded="false" aria-controls="mobileNavDrawer" aria-label="Toggle navigation menu"
          class="p-2 rounded-lg border border-[#E2E8F0] bg-white text-[#0F172A]">
          <svg id="hamburgerIcon" class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
          <svg id="closeIcon" class="w-5 h-5 hidden" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>
      </div>
    </div>

    <!-- Mobile Drawer -->
    <div id="mobileNavDrawer" class="hidden lg:hidden border-t border-[#E2E8F0] bg-white px-4 py-4 space-y-2">
      <a href="index.php" class="block px-3 py-2 rounded-lg accent-soft-bg accent-text text-sm font-bold">Home</a>
      <a href="#courses" class="mobile-nav-link block px-3 py-2 rounded-lg text-[#0F172A] hover:bg-[#F1F5F9] text-sm font-semibold">Courses</a>
      <a href="#passPlansSection" class="mobile-nav-link block px-3 py-2 rounded-lg text-[#0F172A] hover:bg-[#F1F5F9] text-sm font-semibold">Test Series</a>
      <a href="#bundles" class="mobile-nav-link block px-3 py-2 rounded-lg text-[#0F172A] hover:bg-[#F1F5F9] text-sm font-semibold">PYQs</a>
      <div class="pt-3 border-t border-[#E2E8F0] grid grid-cols-2 gap-2">
        <a href="admin/login.php" class="mobile-nav-link py-2.5 rounded-lg bg-[#F1F5F9] text-center text-xs font-bold text-[#0F172A]">
          Admin Login
        </a>
        <?php if ($loggedUser): ?>
          <a href="<?= ($loggedUser['role_slug'] ?? 'student') === 'student' ? 'student.php' : 'admin/dashboard.php' ?>" class="mobile-nav-link py-2.5 rounded-lg accent-bg text-white text-center text-xs font-bold">
            Dashboard
          </a>
        <?php else: ?>
          <button type="button" onclick="openAuthModal('student')" class="mobile-nav-link py-2.5 rounded-lg accent-bg text-white text-center text-xs font-bold">
            Login / Sign Up
          </button>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <!-- 3. HERO SECTION (2-Column Asymmetric Split) + 4. KEY METRICS STRIP -->
  <section class="hero-wash border-b border-[#E2E8F0]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 lg:py-20">
      <div class="grid lg:grid-cols-12 gap-10 lg:gap-12 items-center">

        <!-- Left Column (~55%) -->
        <div class="lg:col-span-7 space-y-6">
          <!-- Trust Pill Badge -->
          <div class="inline-flex items-center gap-2.5 px-4 py-1.5 rounded-full bg-white border border-[#E2E8F0] card-elevation">
            <span class="w-2 h-2 rounded-full accent-dot-bg"></span>
            <span class="text-xs font-semibold text-[#0F172A]">Trusted by Millions of Govt Exam Aspirants</span>
          </div>

          <!-- Split Two-Tone Hero H1 -->
          <h1 class="text-[36px] sm:text-[44px] lg:text-[52px] font-extrabold text-[#0F172A] leading-[1.15] tracking-[-0.025em]">
            One Destination for<br class="hidden sm:inline">
            <span class="accent-text">Complete Exam Preparation</span>
          </h1>

          <!-- Value Proposition -->
          <p class="text-[15px] sm:text-[16px] leading-[1.65] text-[#475569] max-w-xl">
            Practice authentic <strong class="text-[#0F172A] font-semibold">2011–2026 Previous Year Papers</strong> in a real timed CBT interface, unlock instant <strong class="text-[#0F172A] font-semibold">subject-wise analytics</strong>, and accelerate your rank with personal mentor guidance.
          </p>

          <!-- Dual CTA Button Group -->
          <div class="flex flex-wrap items-center gap-3.5 pt-1">
            <a href="#courses"
              class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl accent-bg accent-cta-shadow text-white text-sm font-bold">
              Start ₹1 Trial Test
            </a>
            <a href="#bundles"
              class="inline-flex items-center justify-center px-6 py-3.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-sm font-bold smooth-200">
              Explore Courses
            </a>
          </div>
        </div>

        <!-- Right Column (~45%): Clean Rounded Flat-Editorial Illustration Card -->
        <div class="lg:col-span-5">
          <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 sm:p-6 card-elevation">
            <!-- Flat-Editorial SVG Illustration: Student Studying with Tablet Analytics, Desk Lamp, Timer & Study Notes -->
            <svg viewBox="0 0 460 340" class="w-full h-auto rounded-xl bg-[#F8FAFC]" role="img" aria-label="Student studying at desk with analytics tablet, lamp, timer and notes">
              <!-- Soft Wall & Window Backdrop -->
              <rect x="0" y="0" width="460" height="340" rx="14" fill="#F8FAFC"/>
              <circle cx="380" cy="68" r="46" fill="#E0F2FE" opacity="0.65"/>
              <rect x="30" y="28" width="120" height="78" rx="10" fill="#FFFFFF" stroke="#E2E8F0" stroke-width="2"/>
              <path d="M46 50 H112 M46 66 H130 M46 82 H96" stroke="#CBD5E1" stroke-width="4" stroke-linecap="round"/>

              <!-- Desk Lamp -->
              <path d="M84 236 L84 148 L124 128" fill="none" stroke="#0F172A" stroke-width="5" stroke-linecap="round" stroke-linejoin="round"/>
              <ellipse cx="84" cy="238" rx="22" ry="6" fill="#0F172A"/>
              <path d="M112 122 L144 134 L134 152 L106 138 Z" fill="#081833"/>
              <polygon points="116,144 140,150 176,225 94,225" fill="#FEF08A" opacity="0.32"/>

              <!-- Timer Widget Card -->
              <rect x="310" y="34" width="120" height="58" rx="12" fill="#FFFFFF" stroke="#E2E8F0" stroke-width="2"/>
              <circle cx="334" cy="63" r="13" fill="#E0F2FE"/>
              <path d="M334 55 V63 L340 66" fill="none" stroke="#0284C7" stroke-width="2.5" stroke-linecap="round"/>
              <text x="356" y="58" font-family="Plus Jakarta Sans, sans-serif" font-size="10" font-weight="700" fill="#64748B">TIMER</text>
              <text x="356" y="75" font-family="Plus Jakarta Sans, sans-serif" font-size="15" font-weight="800" fill="#0F172A">01:42:18</text>

              <!-- Student Character (Focused at Desk) -->
              <ellipse cx="222" cy="126" rx="26" ry="28" fill="#FDBA74"/>
              <path d="M196 120 C196 96, 248 94, 248 122 C242 108, 206 108, 196 120 Z" fill="#0F172A"/>
              <!-- Glasses -->
              <rect x="206" y="122" width="12" height="9" rx="3" fill="none" stroke="#0F172A" stroke-width="2"/>
              <rect x="224" y="122" width="12" height="9" rx="3" fill="none" stroke="#0F172A" stroke-width="2"/>
              <line x1="218" y1="126" x2="224" y2="126" stroke="#0F172A" stroke-width="2"/>
              <!-- Torso -->
              <path d="M174 236 C176 176, 268 176, 270 236 Z" fill="#081833"/>
              <path d="M210 176 L222 198 L234 176" fill="#FFFFFF"/>

              <!-- Tablet Showing Analytics Charts -->
              <rect x="150" y="176" width="144" height="96" rx="10" fill="#0F172A"/>
              <rect x="157" y="183" width="130" height="82" rx="6" fill="#FFFFFF"/>
              <!-- Mini Bar Chart inside Tablet -->
              <rect x="168" y="232" width="14" height="22" rx="3" fill="#E0F2FE"/>
              <rect x="188" y="218" width="14" height="36" rx="3" fill="#38BDF8"/>
              <rect x="208" y="206" width="14" height="48" rx="3" fill="#0284C7"/>
              <rect x="228" y="214" width="14" height="40" rx="3" fill="#10B981"/>
              <rect x="248" y="196" width="14" height="58" rx="3" fill="#081833"/>
              <path d="M168 196 H224" stroke="#CBD5E1" stroke-width="4" stroke-linecap="round"/>

              <!-- Study Notes & Notebook on Right -->
              <rect x="318" y="212" width="106" height="62" rx="8" fill="#FFFFFF" stroke="#E2E8F0" stroke-width="2"/>
              <path d="M332 230 H406 M332 243 H394 M332 256 H380" stroke="#94A3B8" stroke-width="3" stroke-linecap="round"/>
              <circle cx="396" cy="256" r="7" fill="#10B981"/>
              <path d="M393 256 L395.5 258.5 L400 253.5" fill="none" stroke="#FFFFFF" stroke-width="2" stroke-linecap="round"/>

              <!-- Desk Surface -->
              <rect x="24" y="272" width="412" height="14" rx="7" fill="#CBD5E1"/>
              <rect x="44" y="286" width="372" height="22" rx="4" fill="#E2E8F0"/>
            </svg>
            <div class="mt-4 flex items-center justify-between text-xs text-[#475569]">
              <span class="font-bold text-[#0F172A]">Real CBT Simulator + Analytics</span>
              <span class="px-2.5 py-1 rounded-full accent-soft-bg accent-text font-bold">EN / हिंदी</span>
            </div>
          </div>
        </div>
      </div>

      <!-- 4. Key Metrics / Stats Strip (4-Column Grid) -->
      <div class="mt-12 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <div class="bg-white rounded-2xl border border-[#E2E8F0] px-6 py-5 card-elevation text-left accent-border-hover">
          <div class="text-2xl sm:text-[28px] font-extrabold text-[#0F172A] tracking-tight">1,50,000+</div>
          <div class="text-sm font-medium text-[#475569] mt-1">Mock Tests</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#E2E8F0] px-6 py-5 card-elevation text-left accent-border-hover">
          <div class="text-2xl sm:text-[28px] font-extrabold text-[#0F172A] tracking-tight">1,000+</div>
          <div class="text-sm font-medium text-[#475569] mt-1">Exams Covered</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#E2E8F0] px-6 py-5 card-elevation text-left accent-border-hover">
          <div class="text-2xl sm:text-[28px] font-extrabold text-[#0F172A] tracking-tight">30,000+</div>
          <div class="text-sm font-medium text-[#475569] mt-1">Previous Year Papers</div>
        </div>
        <div class="bg-white rounded-2xl border border-[#E2E8F0] px-6 py-5 card-elevation text-left accent-border-hover">
          <div class="text-2xl sm:text-[28px] font-extrabold text-[#0F172A] tracking-tight">10,000+</div>
          <div class="text-sm font-medium text-[#475569] mt-1">Study Notes</div>
        </div>
      </div>
    </div>
  </section>

  <!-- MAIN PAGE CONTENT (#F4F7FA) -->
  <main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-12 sm:py-16 space-y-14">

    <!-- 5. About & 4-Step Workflow Showcase (Centered Feature Container) -->
    <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-10 lg:p-12 card-elevation">
      <div class="grid lg:grid-cols-12 gap-10 lg:gap-12 items-center">

        <!-- Left Column (50%) -->
        <div class="lg:col-span-6 space-y-5">
          <span class="inline-block px-3 py-1 rounded-full accent-soft-bg accent-text text-[11px] font-bold uppercase tracking-[0.06em]">
            ABOUT PYQLAB
          </span>

          <h2 class="text-[28px] sm:text-[34px] font-extrabold text-[#0F172A] leading-[1.2] tracking-tight">
            Master Exams Through Real Previous Year Questions &amp; Mentorship
          </h2>

          <p class="text-[15px] sm:text-[16px] leading-[1.65] text-[#475569]">
            Stop guessing what examiners ask. Train directly on verified <strong class="text-[#0F172A] font-semibold">2015–2026 Previous Year Papers</strong>, uncover weak topics with <strong class="text-[#0F172A] font-semibold">subject-wise analytics</strong>, and refine your attempt strategy through <strong class="text-[#0F172A] font-semibold">personal mentor guidance</strong>.
          </p>

          <div class="flex flex-wrap items-center gap-3 pt-2">
            <a href="#bundles" class="px-5 py-3 rounded-xl accent-bg accent-cta-shadow text-white text-sm font-bold">
              View Course Bundles
            </a>
            <a href="#courses" class="px-5 py-3 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-sm font-bold smooth-200">
              Browse PYQs &amp; FAQs
            </a>
          </div>
        </div>

        <!-- Right Column (50%): 2x2 Grid of Inner Step Cards -->
        <div class="lg:col-span-6 grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 accent-border-hover">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 1</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Login &amp; ₹1 Trial</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Sign in and unlock your first full PYQ test for just ₹1.</p>
          </div>

          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 accent-border-hover">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 2</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Play / Pause Timer</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Practice in real exam mode with pause &amp; resume anytime.</p>
          </div>

          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 accent-border-hover">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 3</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Subject Analysis</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Instant topic-wise accuracy breakdown after every test.</p>
          </div>

          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 accent-border-hover">
            <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-1.5">STEP 4</div>
            <h3 class="text-[16px] font-extrabold text-[#0F172A] mb-1.5">Mentor Aptitude</h3>
            <p class="text-sm text-[#475569] leading-relaxed">Personal mentor tricks and strategy guidance.</p>
          </div>
        </div>
      </div>
    </section>

    <!-- 6. Course Bundles Section (4-Column Card Grid) -->
    <section id="bundles" class="space-y-6">
      <div class="flex flex-wrap items-end justify-between gap-4">
        <div>
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">CURATED EXAM TRACKS</div>
          <h2 class="text-[28px] sm:text-[34px] font-extrabold text-[#0F172A] leading-[1.2] mt-1">Course Bundles</h2>
        </div>
        <a href="#courses" class="text-sm font-bold accent-text hover:underline">Explore all papers &rarr;</a>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-5">
        <a href="#courses" class="bg-white rounded-2xl border border-[#E2E8F0] p-6 card-elevation accent-border-hover block">
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-2">BUNDLE 01</div>
          <h3 class="text-lg font-extrabold text-[#0F172A] mb-2">UPSC Module</h3>
          <p class="text-sm text-[#475569] leading-relaxed">Complete CSE Prelims, CSAT, CAPF, NDA &amp; CDS PYQ archives with official keys and bilingual notes.</p>
        </a>

        <a href="#courses" class="bg-white rounded-2xl border border-[#E2E8F0] p-6 card-elevation accent-border-hover block">
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-2">BUNDLE 02</div>
          <h3 class="text-lg font-extrabold text-[#0F172A] mb-2">UPPSC Bundle</h3>
          <p class="text-sm text-[#475569] leading-relaxed">Topic-tagged UPPSC GS 1, CSAT &amp; RO/ARO past papers with statement fact-checks and rank tracking.</p>
        </a>

        <a href="#courses" class="bg-white rounded-2xl border border-[#E2E8F0] p-6 card-elevation accent-border-hover block">
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-2">BUNDLE 03</div>
          <h3 class="text-lg font-extrabold text-[#0F172A] mb-2">BPSC Prelims</h3>
          <p class="text-sm text-[#475569] leading-relaxed">BPSC Combined Prelims &amp; Bihar Special PYQs mapped directly to recent exam pattern shifts.</p>
        </a>

        <a href="#courses" class="bg-white rounded-2xl border border-[#E2E8F0] p-6 card-elevation accent-border-hover block">
          <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text mb-2">BUNDLE 04</div>
          <h3 class="text-lg font-extrabold text-[#0F172A] mb-2">UGC NET Humanities</h3>
          <p class="text-sm text-[#475569] leading-relaxed">Paper 1 &amp; Humanities subject-wise PYQs across History, Polity, Sociology, Geography &amp; Hindi.</p>
        </a>
      </div>
    </section>

    <!-- EXPLORE COURSES & YEAR-WISE PAPERS (Interactive PHP/DB Module) -->
    <section id="courses" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 lg:p-10 card-elevation">
      <div class="max-w-2xl mb-7">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">EXAM PROGRAMS • 2011–2026</div>
        <h2 class="text-[28px] sm:text-[32px] font-extrabold text-[#0F172A] leading-[1.2] mt-1">Explore Courses &amp; Year-Wise Papers</h2>
        <p class="text-[#475569] text-[15px] mt-1.5">Choose a sub-course to try its 1st paper free or unlock the complete 16-year bilingual archive.</p>
      </div>

      <div class="grid md:grid-cols-2 gap-5" id="coursesGrid">
        <?php foreach ($examMeta as $examKey => $meta):
            $subCourses = $coursesByExam[$examKey] ?? [];
            if (empty($subCourses)) continue;
            $first = $subCourses[0];
        ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover" data-exam-card="<?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?>">
          <div>
            <div class="flex items-start justify-between gap-3 mb-2">
              <div>
                <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text"><?= htmlspecialchars($meta['eyebrow'], ENT_QUOTES, 'UTF-8') ?></div>
                <h3 class="text-lg font-extrabold text-[#0F172A] mt-0.5"><?= htmlspecialchars($examKey, ENT_QUOTES, 'UTF-8') ?> PYQ Archive</h3>
              </div>
              <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full accent-soft-bg accent-text text-[11px] font-bold shrink-0">
                <span class="w-1.5 h-1.5 rounded-full accent-dot-bg"></span>
                1st Test Free
              </span>
            </div>
            <p class="text-xs text-[#475569] mb-4 leading-relaxed"><?= htmlspecialchars($meta['desc'], ENT_QUOTES, 'UTF-8') ?></p>

            <label class="block text-[11px] font-bold uppercase tracking-[0.06em] text-[#475569] mb-1">Select Sub-Course</label>
            <select class="course-sub-select w-full border border-[#E2E8F0] rounded-xl px-3 py-2 text-sm font-semibold text-[#0F172A] bg-white focus:outline-none mb-4">
              <?php foreach ($subCourses as $sc): ?>
                <option value="<?= (int) $sc['id'] ?>"
                        data-title="<?= htmlspecialchars($sc['title'], ENT_QUOTES, 'UTF-8') ?>"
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

    <!-- PYQLAB PASS PLANS (3-Column Pricing Grid) -->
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

    <!-- MENTOR GUIDANCE LAB -->
    <section id="mentors" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 lg:p-10 card-elevation">
      <div class="max-w-2xl mb-7">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">1:1 STRATEGY SUPPORT</div>
        <h2 class="text-[28px] sm:text-[32px] font-extrabold text-[#0F172A] leading-[1.2] mt-1">Mentor Guidance Lab</h2>
        <p class="text-[#475569] text-[15px] mt-1.5">Actionable PYQ decoding frameworks and 1:1 mentorship for UPSC, UPPSC, BPSC, and UGC NET.</p>
      </div>
      <div class="grid md:grid-cols-2 gap-5" id="mentorsGrid"></div>
    </section>

    <!-- DYNAMIC ACHIEVEMENTS, ACHIEVERS, GALLERY & FAQS -->
    <section id="achievementsSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation hidden">
      <div class="mb-6">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">MILESTONES</div>
        <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Platform Achievements</h2>
      </div>
      <div class="grid sm:grid-cols-3 gap-5" id="achievementsGrid"></div>
    </section>

    <section id="achieversSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation hidden">
      <div class="mb-6">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">TOPPERS SHOWCASE</div>
        <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Our Achievers</h2>
      </div>
      <div class="grid md:grid-cols-3 gap-5" id="achieversGrid"></div>
    </section>

    <section id="gallerySection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation hidden">
      <div class="mb-6">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">SEMINARS &amp; EVENTS</div>
        <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Photo Gallery</h2>
      </div>
      <div class="grid sm:grid-cols-2 md:grid-cols-3 gap-5" id="galleryGrid"></div>
    </section>

    <section id="faqsSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation hidden">
      <div class="mb-6">
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">HELP CENTER</div>
        <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Frequently Asked Questions</h2>
      </div>
      <div class="space-y-3" id="faqsList"></div>
    </section>
  </main>

  <!-- 7. Deep Midnight Navy Footer -->
  <footer id="contact-us" class="bg-[#081833] text-white mt-auto py-12 lg:py-16">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8">
      <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-8 lg:gap-10">

        <!-- Col 1: Inverted Brand Logo + 2-Line Muted Tagline -->
        <div class="space-y-3">
          <a href="index.php" class="inline-flex items-center gap-2.5">
            <span class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#0F2952] via-[#0284C7] to-[#1EC8F5] text-white font-extrabold text-sm flex items-center justify-center tracking-tight">
              PQ
            </span>
            <span class="font-wordmark text-xl font-extrabold tracking-wider uppercase">
              <span class="text-white">PYQ</span><span class="text-[#1EC8F5]">LAB</span>
            </span>
          </a>
          <p class="text-xs text-[#94A3B8] leading-relaxed max-w-xs">
            High-trust bilingual PYQ practice, real CBT mock tests, and personal mentorship for India's top civil services &amp; NET exams.
          </p>
        </div>

        <!-- Col 2: Course Bundles -->
        <div>
          <h4 class="text-sm font-bold text-white mb-3">Course Bundles</h4>
          <ul class="space-y-2 text-xs text-[#94A3B8]">
            <li><a href="#courses" class="hover:text-white smooth-200">UPSC Module</a></li>
            <li><a href="#courses" class="hover:text-white smooth-200">UPPSC Bundle</a></li>
            <li><a href="#courses" class="hover:text-white smooth-200">BPSC Prelims</a></li>
            <li><a href="#courses" class="hover:text-white smooth-200">UGC NET Humanities</a></li>
          </ul>
        </div>

        <!-- Col 3: Practice -->
        <div>
          <h4 class="text-sm font-bold text-white mb-3">Practice</h4>
          <ul class="space-y-2 text-xs text-[#94A3B8]">
            <li><a href="#passPlansSection" class="hover:text-white smooth-200">Year-Wise Test Series</a></li>
            <li><a href="#courses" class="hover:text-white smooth-200">Previous Year Papers</a></li>
            <li><a href="#mentors" class="hover:text-white smooth-200">Mentor Guidance Lab</a></li>
          </ul>
        </div>

        <!-- Col 4: Languages & Contact -->
        <div class="space-y-3">
          <h4 class="text-sm font-bold text-white mb-3">Languages</h4>
          <p class="text-xs text-[#94A3B8] leading-relaxed">
            English, हिंदी (Hindi), বাংলা, मराठी, தமிழ், తెలుగు, ಕನ್ನಡ, ગુજરાતી
          </p>
          <div class="pt-2 text-xs text-[#94A3B8] space-y-1">
            <div id="footerEmail"><?= htmlspecialchars($cms['contact_email'] ?? 'support@pyqlab.in', ENT_QUOTES, 'UTF-8') ?></div>
            <div id="footerPhone"><?= htmlspecialchars($cms['contact_phone'] ?? '+91 98765 43210', ENT_QUOTES, 'UTF-8') ?></div>
          </div>
        </div>
      </div>

      <div class="mt-10 pt-6 border-t border-white/10 flex flex-wrap items-center justify-between gap-4 text-xs text-[#94A3B8]">
        <span>&copy; <?= date('Y') ?> PYQLAB. All rights reserved.</span>
        <span>Built for serious Govt Exam Aspirants.</span>
      </div>
    </div>
  </footer>

  <!-- Auth Modal (Student / Admin Login & Sign Up) -->
  <div id="authModal" class="hidden fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-md w-full border border-[#E2E8F0] shadow-xl overflow-hidden">
      <div class="p-5 border-b border-[#E2E8F0] flex items-center justify-between bg-[#F8FAFC]">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">ACCOUNT ACCESS</span>
          <h3 class="text-lg font-extrabold text-[#0F172A]">Continue to PYQLAB</h3>
        </div>
        <button type="button" onclick="closeAuthModal()" class="w-8 h-8 rounded-lg bg-white border border-[#E2E8F0] text-[#0F172A] font-bold">&times;</button>
      </div>
      <div class="p-6">
        <div id="loginTabs" class="grid grid-cols-2 bg-[#F1F5F9] p-1 rounded-xl mb-4 border border-[#E2E8F0]">
          <button type="button" onclick="setLoginType('student')" id="tabStudent"
            class="py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200">
            Student Login
          </button>
          <button type="button" onclick="setLoginType('staff')" id="tabStaff"
            class="py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200">
            Admin / Staff
          </button>
        </div>

        <form id="loginForm" class="space-y-3.5">
          <div>
            <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Mobile / Email</label>
            <input type="text" id="loginIdentifier" required placeholder="student@pyqlab.in"
              class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
          </div>
          <div>
            <label class="block text-[11px] font-bold text-[#475569] uppercase tracking-[0.06em] mb-1">Password</label>
            <input type="password" id="loginPassword" required placeholder="••••••••"
              class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] outline-none text-sm text-[#0F172A]">
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl accent-bg text-white font-bold text-sm">
            Continue to PYQLAB
          </button>
        </form>

        <form id="registerForm" class="space-y-3 hidden">
          <div id="regInlineAlert" class="hidden rounded-xl p-2.5 text-xs font-bold"></div>
          <input type="text" id="regName" name="full_name" required placeholder="Full Name" class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] text-sm text-[#0F172A]">
          <input type="email" id="regEmail" name="email" required placeholder="Email Address" class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] text-sm text-[#0F172A]">
          <input type="password" id="regPassword" name="password" required minlength="6" placeholder="Create Password (min 6 chars)" class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] text-sm text-[#0F172A]">
          <input type="password" id="regConfirmPassword" name="confirm_password" required minlength="6" placeholder="Confirm Password" class="w-full px-3.5 py-2.5 rounded-xl bg-white border border-[#E2E8F0] text-sm text-[#0F172A]">
          <button type="submit" id="regSubmitBtn" class="w-full py-2.5 rounded-xl accent-bg text-white font-bold text-sm">
            Create Free Account
          </button>
        </form>

        <div class="mt-4 pt-3 border-t border-[#E2E8F0] flex items-center justify-between text-xs">
          <span class="text-[#475569]" id="authToggleLabel">New to PYQLAB?</span>
          <button type="button" onclick="toggleRegister()" id="authToggleBtn" class="accent-text font-bold hover:underline">
            Sign Up Free
          </button>
        </div>
      </div>
    </div>
  </div>

  <!-- Mentor 1:1 Guidance Modal -->
  <div id="mentorModal" class="hidden fixed inset-0 z-50 bg-slate-900/45 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full border border-[#E2E8F0] shadow-xl overflow-hidden">
      <div class="p-5 border-b border-[#E2E8F0] flex items-center justify-between bg-[#F8FAFC]">
        <div>
          <span class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text" id="mmExamLabel">UPSC Mentor</span>
          <h3 class="text-lg font-extrabold text-[#0F172A]" id="mmMentorName">Book 1:1 Mentor Guidance</h3>
        </div>
        <button type="button" onclick="document.getElementById('mentorModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-[#E2E8F0] text-[#0F172A] font-bold">&times;</button>
      </div>
      <form id="mentorRequestForm" class="p-5 space-y-3 text-sm">
        <input type="hidden" id="mmExamInput">
        <div class="grid grid-cols-2 gap-3">
          <div>
            <label class="block text-[11px] font-bold uppercase text-[#475569] mb-1">Your Name</label>
            <input type="text" id="mmStudentName" required placeholder="Aspirant Name" class="w-full px-3 py-2 rounded-xl border border-[#E2E8F0] text-[#0F172A] text-sm">
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase text-[#475569] mb-1">Guidance Type</label>
            <select id="mmTopic" class="w-full px-3 py-2 rounded-xl border border-[#E2E8F0] bg-white text-[#0F172A] text-sm">
              <option value="PYQ Strategy Call">PYQ Strategy Call</option>
              <option value="Paper Analysis & Weak Areas">Paper Analysis &amp; Weak Areas</option>
              <option value="Subject / Optional Doubt">Subject / Optional Doubt</option>
            </select>
          </div>
        </div>
        <div>
          <label class="block text-[11px] font-bold uppercase text-[#475569] mb-1">Your Question / Goal</label>
          <textarea id="mmQuestion" required rows="3" placeholder="Share your target year or specific PYQ doubt..." class="w-full px-3 py-2 rounded-xl border border-[#E2E8F0] text-[#0F172A] text-sm"></textarea>
        </div>
        <button type="submit" class="w-full py-2.5 rounded-xl accent-bg text-white font-bold text-sm">
          Request Mentor Guidance
        </button>
      </form>
    </div>
  </div>

  <script src="assets/js/api.js"></script>
  <script>
    // 4-Color Interactive Theme Switcher
    const VALID_THEMES = ['sky', 'indigo', 'rose', 'emerald'];
    function applyAccentTheme(theme) {
      if (!VALID_THEMES.includes(theme)) theme = 'sky';
      document.documentElement.setAttribute('data-theme', theme);
      localStorage.setItem('pyqlab_accent_theme', theme);
      document.querySelectorAll('[data-set-theme]').forEach(btn => {
        btn.classList.toggle('is-active', btn.dataset.setTheme === theme);
      });
    }

    document.querySelectorAll('[data-set-theme]').forEach(btn => {
      btn.addEventListener('click', () => applyAccentTheme(btn.dataset.setTheme));
    });
    applyAccentTheme(localStorage.getItem('pyqlab_accent_theme') || 'sky');

    // Auth Modal & Login/Register Logic
    let loginType = 'student';
    let isRegisterMode = false;

    function openAuthModal(type = 'student') {
      setLoginType(type);
      document.getElementById('authModal').classList.remove('hidden');
    }
    function closeAuthModal() {
      document.getElementById('authModal').classList.add('hidden');
    }

    function setLoginType(type) {
      loginType = type;
      if (isRegisterMode) toggleRegister();
      document.getElementById('tabStudent').className = type === 'student'
        ? 'py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200'
        : 'py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200';
      document.getElementById('tabStaff').className = type === 'staff'
        ? 'py-2 rounded-lg text-xs font-bold bg-white text-[#0F172A] border border-[#E2E8F0] smooth-200'
        : 'py-2 rounded-lg text-xs font-bold text-[#475569] hover:text-[#0F172A] smooth-200';
      document.getElementById('loginIdentifier').placeholder = type === 'staff' ? 'admin@pyqlab.in' : 'student@pyqlab.in';
    }

    function toggleRegister() {
      isRegisterMode = !isRegisterMode;
      document.getElementById('loginForm').classList.toggle('hidden', isRegisterMode);
      document.getElementById('registerForm').classList.toggle('hidden', !isRegisterMode);
      document.getElementById('loginTabs').classList.toggle('hidden', isRegisterMode);
      document.getElementById('authToggleLabel').textContent = isRegisterMode ? 'Already registered?' : 'New to PYQLAB?';
      document.getElementById('authToggleBtn').textContent = isRegisterMode ? 'Back to Login' : 'Sign Up Free';
    }

    document.getElementById('loginForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      try {
        const res = await apiFetch('auth/login', {
          method: 'POST',
          body: {
            identifier: document.getElementById('loginIdentifier').value.trim(),
            password: document.getElementById('loginPassword').value,
            login_type: loginType,
          }
        });
        Auth.setSession(res.token, res.user);
        showToast(`Welcome back, ${res.user.full_name}!`);
        setTimeout(() => {
          window.location.href = res.user.role_slug === 'student' ? 'student.php' : 'admin/dashboard.php';
        }, 450);
      } catch (err) {
        showToast(err.message, 'error');
      }
    });

    function showRegAlert(msg, isError = true) {
      const box = document.getElementById('regInlineAlert');
      if (!box) return;
      box.textContent = msg;
      box.className = `rounded-xl p-2.5 text-xs font-bold ${isError
        ? 'bg-red-50 border border-red-200 text-red-700'
        : 'bg-emerald-50 border border-emerald-200 text-emerald-800'}`;
    }

    document.getElementById('registerForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const fullName = document.getElementById('regName').value.trim();
      const email = document.getElementById('regEmail').value.trim();
      const password = document.getElementById('regPassword').value;
      const confirmPassword = document.getElementById('regConfirmPassword').value;
      const btn = document.getElementById('regSubmitBtn');

      document.getElementById('regInlineAlert')?.classList.add('hidden');

      if (password.length < 6) {
        showRegAlert('Password must be at least 6 characters.');
        return;
      }
      if (password !== confirmPassword) {
        showRegAlert('Passwords do not match');
        return;
      }

      btn.disabled = true;
      btn.textContent = 'Creating Account...';

      try {
        const response = await fetch('api/register.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
          body: JSON.stringify({
            full_name: fullName,
            email: email,
            password: password,
            confirm_password: confirmPassword,
          }),
        });

        const rawText = await response.text();
        let data;
        try {
          data = JSON.parse(rawText);
        } catch (parseErr) {
          console.error('Non-JSON server response from api/register.php:', rawText);
          throw new Error('Server returned an unexpected response. Check browser console for details.');
        }

        if (!response.ok || data.status !== 'success') {
          throw new Error(data.message || data.error || 'Registration failed.');
        }

        if (data.token && data.user) {
          Auth.setSession(data.token, data.user);
        }
        showRegAlert(data.message || 'Account created!', false);
        showToast(data.message || 'Account created!');
        setTimeout(() => { window.location.href = data.redirect || 'student.php'; }, 450);
      } catch (err) {
        showRegAlert(err.message || 'Registration failed.');
        showToast(err.message || 'Registration failed.', 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Create Free Account';
      }
    });

    // Sub-course selector
    document.getElementById('coursesGrid').addEventListener('change', (e) => {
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

    async function addToCartAjax(itemType, itemId) {
      const fd = new FormData();
      fd.append('item_type', itemType);
      fd.append('item_id', String(itemId));
      fd.append('action_mode', 'add');
      fd.append('ajax', '1');
      try {
        const res = await fetch('cart_action.php', { method: 'POST', body: fd, headers: { 'Accept': 'application/json' } });
        const data = await res.json();
        if (!res.ok || !data.success) throw new Error(data.error || 'Could not add to cart');
        document.getElementById('navCartCount').textContent = String(data.count);
        const mobCnt = document.getElementById('mobileCartCount');
        if (mobCnt) mobCnt.textContent = String(data.count);
        showToast(data.message || 'Added to cart!');
      } catch (err) {
        showToast(err.message, 'error');
      }
    }

    function handleCourseCartClick(btn) {
      const card = btn.closest('[data-exam-card]');
      addToCartAjax('course', card.querySelector('.course-sub-select').value);
    }

    // Mentors Catalog
    const mentorsCatalog = [
      { exam: 'UPSC', name: 'Dr. Raghavendra Kulkarni', initials: 'RK', badge: '3x UPSC Interview • History & Polity', bio: 'Mentored 400+ CSE Prelims qualifiers over 7 years.', hackTitle: '2-Step Elimination + Chronology Anchor', hack: 'Map every History & Polity PYQ onto a 3-era timeline first.' },
      { exam: 'UPPSC', name: 'Anjali Srivastava', initials: 'AS', badge: 'UPPSC Top Ranker • GS1 & RO/ARO', bio: 'Cleared UPPSC Upper Subordinate & RO/ARO with top scores in Humanities GS.', hackTitle: 'Statement Fact-Check Grid', hack: 'Pair UPPSC PYQs from 2012–2026 by recurring themes.' },
      { exam: 'BPSC', name: 'Vivek Kumar Jha', initials: 'VJ', badge: 'BPSC Selected • GS & Bihar Special', bio: 'Specialist in 65th–70th BPSC Prelims evolution.', hackTitle: 'Bihar Trend & Static Link', hack: 'Every Modern History & Geography topic in BPSC has a Bihar anchor.' },
      { exam: 'UGC NET', name: 'Prof. Nandini Chatterjee', initials: 'NC', badge: 'UGC NET JRF (99.8%ile) • Humanities', bio: 'Senior Humanities researcher & JRF mentor.', hackTitle: 'Thinker–Concept–Work Matrix', hack: 'Build a 1-page thinker-book-concept matrix per unit.' },
    ];

    function renderMentorsHub() {
      document.getElementById('mentorsGrid').innerHTML = mentorsCatalog.map((m, idx) => `
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover">
          <div>
            <div class="flex items-center gap-3 mb-3">
              <div class="w-10 h-10 rounded-xl accent-soft-bg accent-text font-extrabold text-xs flex items-center justify-center">${escapeHtml(m.initials || 'PM')}</div>
              <div>
                <div class="font-extrabold text-[#0F172A] text-sm">${escapeHtml(m.name)}</div>
                <div class="text-xs text-[#475569]">${escapeHtml(m.badge || m.exam)}</div>
              </div>
            </div>
            <p class="text-xs text-[#475569] mb-3 leading-relaxed">${escapeHtml(m.bio || '')}</p>
            <div class="p-3 rounded-xl bg-white border border-[#E2E8F0] text-xs">
              <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">${escapeHtml(m.hackTitle || '')}</div>
              <div class="text-[#475569] mt-1">${escapeHtml(m.hack || '')}</div>
            </div>
          </div>
          <button type="button" onclick="openMentorModal(${idx})" class="mt-4 w-full py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-xs font-bold smooth-200">
            Book 1:1 ${escapeHtml(m.exam)} Mentor Session
          </button>
        </div>
      `).join('');
    }

    function openMentorModal(idx) {
      const m = mentorsCatalog[idx];
      document.getElementById('mmExamLabel').textContent = `${m.exam} Mentor`;
      document.getElementById('mmMentorName').textContent = m.name;
      document.getElementById('mmExamInput').value = m.exam;
      document.getElementById('mentorModal').classList.remove('hidden');
    }

    document.getElementById('mentorRequestForm').addEventListener('submit', (e) => {
      e.preventDefault();
      document.getElementById('mentorModal').classList.add('hidden');
      showToast('Mentor guidance request submitted!');
      e.target.reset();
    });

    async function loadShowcase() {
      try {
        const data = await apiFetch('public/landing');
        if (Array.isArray(data.mentors) && data.mentors.length) {
          mentorsCatalog.splice(0, mentorsCatalog.length, ...data.mentors);
          renderMentorsHub();
        }
        if (Array.isArray(data.achievements) && data.achievements.length) {
          document.getElementById('achievementsSection').classList.remove('hidden');
          document.getElementById('achievementsGrid').innerHTML = data.achievements.map(a => `
            <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 text-center">
              <div class="text-3xl font-extrabold accent-text">${escapeHtml(a.stat_number)}</div>
              <div class="font-bold text-[#0F172A] text-sm mt-1">${escapeHtml(a.title_en)}</div>
              <div class="text-xs text-[#475569] mt-1">${escapeHtml(a.description || '')}</div>
            </div>
          `).join('');
        }
        if (Array.isArray(data.achievers) && data.achievers.length) {
          document.getElementById('achieversSection').classList.remove('hidden');
          document.getElementById('achieversGrid').innerHTML = data.achievers.map(a => `
            <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5">
              <div class="flex items-center gap-3 mb-3">
                <img src="${escapeHtml(a.photo_url || 'assets/images/favicon.png')}" class="w-11 h-11 rounded-full object-cover border border-[#E2E8F0]">
                <div>
                  <div class="font-extrabold text-[#0F172A] text-sm">${escapeHtml(a.full_name)}</div>
                  <div class="text-xs font-semibold accent-text">${escapeHtml(a.rank_badge)} • ${escapeHtml(a.exam_year)}</div>
                </div>
              </div>
              <p class="text-xs text-[#475569] italic">"${escapeHtml(a.quote_en || '')}"</p>
            </div>
          `).join('');
        }
        if (Array.isArray(data.gallery) && data.gallery.length) {
          document.getElementById('gallerySection').classList.remove('hidden');
          document.getElementById('galleryGrid').innerHTML = data.gallery.map(g => `
            <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] overflow-hidden">
              <img src="${escapeHtml(g.image_url)}" class="w-full h-40 object-cover bg-[#F1F5F9]">
              <div class="p-3.5">
                <div class="font-bold text-[#0F172A] text-sm">${escapeHtml(g.title_en)}</div>
                <div class="text-[11px] font-semibold accent-text uppercase mt-0.5">${escapeHtml(g.category)}</div>
              </div>
            </div>
          `).join('');
        }
        if (Array.isArray(data.faqs) && data.faqs.length) {
          document.getElementById('faqsSection').classList.remove('hidden');
          document.getElementById('faqsList').innerHTML = data.faqs.map(f => `
            <details class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-4">
              <summary class="font-bold text-[#0F172A] text-sm cursor-pointer">${escapeHtml(f.question_en)}</summary>
              <p class="text-xs text-[#475569] mt-2 leading-relaxed">${escapeHtml(f.answer_en)}</p>
            </details>
          `).join('');
        }
      } catch {}
    }

    renderMentorsHub();
    loadShowcase();

    // Mobile drawer toggle
    const mobileMenuBtn = document.getElementById('mobileMenuBtn');
    const mobileNavDrawer = document.getElementById('mobileNavDrawer');
    const hamburgerIcon = document.getElementById('hamburgerIcon');
    const closeIcon = document.getElementById('closeIcon');
    mobileMenuBtn?.addEventListener('click', () => {
      const expanded = mobileMenuBtn.getAttribute('aria-expanded') === 'true';
      mobileMenuBtn.setAttribute('aria-expanded', String(!expanded));
      mobileNavDrawer.classList.toggle('hidden', expanded);
      hamburgerIcon.classList.toggle('hidden', !expanded);
      closeIcon.classList.toggle('hidden', expanded);
    });
    document.querySelectorAll('.mobile-nav-link').forEach(link => {
      link.addEventListener('click', () => {
        mobileMenuBtn?.setAttribute('aria-expanded', 'false');
        mobileNavDrawer?.classList.add('hidden');
        hamburgerIcon?.classList.remove('hidden');
        closeIcon?.classList.add('hidden');
      });
    });
  </script>
</body>
</html>
