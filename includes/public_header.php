<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

// Hydrate cart count from session or DB cart table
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
    } catch (Throwable) {}
}

// Resolve logged-in user (student or admin/staff)
$loggedUser = $_SESSION['student'] ?? null;
if (!$loggedUser && !empty($_SESSION['user_id'])) {
    try {
        $uStmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, r.slug AS role_slug, r.name AS role_name
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = "active" LIMIT 1'
        );
        $uStmt->execute([(int) $_SESSION['user_id']]);
        $loggedUser = $uStmt->fetch() ?: null;
    } catch (Throwable) {
        $loggedUser = null;
    }
}
$isLoggedStaff = $loggedUser && (($loggedUser['role_slug'] ?? 'student') !== 'student');
$loggedFirstName = $loggedUser ? htmlspecialchars(explode(' ', trim((string) ($loggedUser['full_name'] ?? 'User')))[0], ENT_QUOTES, 'UTF-8') : '';

// Load CMS settings & visibility helper
$cms = $cms ?? [];
if (empty($cms)) {
    try {
        foreach ($pdo->query('SELECT setting_key, setting_value FROM cms_settings')->fetchAll() as $row) {
            $cms[$row['setting_key']] = $row['setting_value'];
        }
    } catch (Throwable) {}
}
$cmsEnabled = static fn (string $k): bool => ($cms[$k] ?? '1') !== '0';

$pageTitle = $pageTitle ?? htmlspecialchars($cms['site_name'] ?? 'PYQLAB', ENT_QUOTES, 'UTF-8') . ' — One Destination for Complete Exam Preparation';
$currentPublicPage = basename($_SERVER['PHP_SELF']);

$publicNavTabs = [
    ['file' => 'index.php', 'label' => 'Home'],
    ['file' => 'courses.php', 'label' => 'Courses'],
    ['file' => 'test-series.php', 'label' => 'Test Series'],
    ['file' => 'pyqs.php', 'label' => 'PYQs'],
    ['file' => 'our-stories.php', 'label' => 'Our Stories'],
    ['file' => 'techniques.php', 'label' => 'Techniques'],
];
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth" data-theme="sky">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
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
            navy: '#064E3B',
            saffron: '#F97316',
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
    .hero-wash { background: linear-gradient(135deg, #F0F9FF 0%, #F7FEFF 55%, #EFFCF9 100%); }
    .card-elevation { box-shadow: 0 2px 10px rgba(15, 23, 42, 0.04); }
    .accent-text { color: var(--accent-primary); transition: color 200ms ease; }
    .accent-bg { background-color: var(--accent-primary); transition: background-color 200ms ease, box-shadow 200ms ease, transform 200ms ease; }
    .accent-bg:hover { background-color: var(--accent-hover); }
    .accent-soft-bg { background-color: var(--accent-soft); transition: background-color 200ms ease, color 200ms ease; }
    .accent-dot-bg { background-color: var(--accent-primary); transition: background-color 200ms ease; }
    .accent-cta-shadow { box-shadow: 0 8px 20px -4px var(--accent-shadow); }
    .accent-border-hover { transition: border-color 200ms ease, transform 200ms ease, box-shadow 200ms ease; }
    .accent-border-hover:hover {
      border-color: var(--accent-primary);
      transform: translateY(-2px);
      box-shadow: 0 10px 24px -8px rgba(15, 23, 42, 0.08);
    }
    .theme-swatch { transition: transform 200ms ease, box-shadow 200ms ease; }
    .theme-swatch.is-active { box-shadow: 0 0 0 2px #FFFFFF, 0 0 0 3.5px #0F172A; transform: scale(1.08); }
    .smooth-200 { transition: all 200ms ease; }
  </style>
</head>
<body class="bg-[#F4F7FA] text-[#475569] antialiased min-h-screen flex flex-col">

  <!-- 1. Top Announcement Bar -->
  <div id="announcementBar" class="bg-[#081833] text-white min-h-[40px] px-4 py-2 relative flex items-center justify-center">
    <div class="max-w-7xl w-full mx-auto flex flex-wrap items-center justify-center gap-2.5 text-xs pr-7">
      <span class="px-2.5 py-0.5 rounded-full bg-[#1EC8F5] text-[#081833] font-extrabold text-[10px] tracking-wider uppercase shrink-0">
        PYQ TRIAL
      </span>
      <p class="text-slate-200 text-center">
        <?= !empty($cms['announcement_bar'])
            ? htmlspecialchars($cms['announcement_bar'], ENT_QUOTES, 'UTF-8')
            : 'Unlock your first timed test for just ₹1 across <strong class="text-white font-bold">UPSC, UPPSC, BPSC &amp; UGC NET</strong>' ?>
      </p>
      <a href="courses.php" class="text-[#1EC8F5] underline underline-offset-2 font-bold hover:text-white smooth-200 shrink-0">
        Explore Courses
      </a>
    </div>
    <button type="button" onclick="document.getElementById('announcementBar').remove()" aria-label="Dismiss announcement"
      class="absolute right-3 top-1/2 -translate-y-1/2 w-6 h-6 rounded-md text-[#94A3B8] hover:text-white hover:bg-white/10 flex items-center justify-center text-base leading-none smooth-200">
      &times;
    </button>
  </div>

  <!-- 2. Sticky Navigation Bar (6 Active Tabs) -->
  <header class="sticky top-0 z-50 bg-white border-b border-[#E2E8F0]">
    <div class="max-w-[1280px] mx-auto px-4 sm:px-6 lg:px-8 h-[72px] flex items-center justify-between gap-3">

      <!-- Left: Brand + 6 Nav Tabs -->
      <div class="flex items-center gap-5 xl:gap-7">
        <a href="index.php" class="flex items-center gap-2.5 shrink-0 focus:outline-none" aria-label="PYQLAB Home">
          <span class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#081833] via-[#0284C7] to-[#1EC8F5] text-white font-extrabold text-sm flex items-center justify-center shadow-sm tracking-tight">
            PQ
          </span>
          <span class="font-wordmark text-xl font-extrabold tracking-wider uppercase">
            <span class="text-[#0F172A]">PYQ</span><span class="accent-text">LAB</span>
          </span>
        </a>

        <nav class="hidden lg:flex items-center gap-5 text-[13px] font-semibold text-[#475569]" aria-label="Primary Navigation">
          <?php foreach ($publicNavTabs as $tab):
              $isActive = $currentPublicPage === $tab['file'];
          ?>
            <a href="<?= $tab['file'] ?>"
               class="py-1.5 whitespace-nowrap smooth-200 <?= $isActive ? 'accent-text font-bold border-b-2 border-current' : 'hover:text-[#0F172A]' ?>"
               <?= $isActive ? 'aria-current="page"' : '' ?>>
              <?= htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8') ?>
            </a>
          <?php endforeach; ?>
        </nav>

        <?php if ($cmsEnabled('show_header_search')): ?>
        <div class="hidden 2xl:block relative w-44">
          <div class="flex items-center bg-[#F1F5F9] border border-transparent focus-within:border-[#CBD5E1] focus-within:bg-white rounded-lg px-3 py-1.5 smooth-200">
            <svg class="w-4 h-4 text-[#94A3B8] mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
              <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
            </svg>
            <input type="text" id="globalSearchInput" autocomplete="off" aria-label="Search" placeholder="Search..."
              class="w-full bg-transparent text-xs outline-none text-[#0F172A] placeholder:text-[#94A3B8]">
          </div>
          <div id="searchDropdown" class="hidden absolute left-0 right-0 top-full mt-1.5 bg-white border border-[#E2E8F0] rounded-xl shadow-lg z-50 overflow-hidden"></div>
        </div>
        <?php endif; ?>
      </div>

      <!-- Right Utility Cluster -->
      <div class="hidden lg:flex items-center gap-2 shrink-0">
        <!-- EN / HI Bilingual Toggle -->
        <button type="button" id="langToggleBtn" onclick="togglePublicLang()" title="Switch English / Hindi"
          class="px-2.5 py-1.5 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] hover:border-[#CBD5E1] text-[#0F172A] text-xs font-extrabold smooth-200">
          EN / हिं
        </button>

        <?php if ($cmsEnabled('show_header_theme')): ?>
        <div class="inline-flex items-center gap-1.5 bg-white border border-[#E2E8F0] rounded-full px-2 py-1" role="group" aria-label="Accent Theme Switcher">
          <button type="button" data-set-theme="sky" title="Sky Blue" class="theme-swatch is-active w-3.5 h-3.5 rounded-full bg-[#0095E8] cursor-pointer"></button>
          <button type="button" data-set-theme="indigo" title="Indigo Purple" class="theme-swatch w-3.5 h-3.5 rounded-full bg-[#6366F1] cursor-pointer"></button>
          <button type="button" data-set-theme="rose" title="Rose Pink" class="theme-swatch w-3.5 h-3.5 rounded-full bg-[#EC4899] cursor-pointer"></button>
          <button type="button" data-set-theme="emerald" title="Emerald Green" class="theme-swatch w-3.5 h-3.5 rounded-full bg-[#10B981] cursor-pointer"></button>
        </div>
        <?php endif; ?>

        <!-- Cart / Mark -->
        <a href="cart.php" id="navCartLink"
          class="inline-flex items-center gap-1.5 px-3 py-2 rounded-lg bg-[#FFF1F2] hover:bg-[#FFE4E6] text-[#BE123C] border border-[#FECDD3] text-xs font-bold smooth-200">
          <span>Mark</span>
          <span class="px-1.5 py-0.5 rounded bg-white/80 text-[10px] font-extrabold" id="navCartCount"><?= (int) $cartCount ?></span>
        </a>

        <!-- Dynamic Auth Controls -->
        <div id="desktopAuthControls" class="flex items-center gap-2">
          <?php if ($loggedUser): ?>
            <?php if ($isLoggedStaff): ?>
              <a href="admin/dashboard.php" class="px-3 py-2 rounded-lg bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 text-emerald-800 text-xs font-bold smooth-200">
                Admin Panel (<?= $loggedFirstName ?>)
              </a>
              <a href="admin/logout.php" onclick="if(window.Auth) Auth.clear();" class="px-3.5 py-2 rounded-lg bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold smooth-200">
                Logout
              </a>
            <?php else: ?>
              <a href="student.php" class="px-3.5 py-2 rounded-lg accent-bg text-white text-xs font-bold smooth-200">
                Dashboard (<?= $loggedFirstName ?>)
              </a>
              <a href="logout.php" onclick="if(window.Auth) Auth.clear();" class="px-3 py-2 rounded-lg bg-[#F1F5F9] hover:bg-[#E2E8F0] text-[#0F172A] text-xs font-bold smooth-200">
                Logout
              </a>
            <?php endif; ?>
          <?php else: ?>
            <a href="admin/login.php" class="px-3 py-2 rounded-lg bg-[#F1F5F9] hover:bg-[#E2E8F0] text-[#0F172A] text-xs font-bold smooth-200">
              Admin
            </a>
            <button type="button" onclick="openAuthModal('student')" class="px-3.5 py-2 rounded-lg accent-bg text-white text-xs font-bold">
              Login / Sign Up
            </button>
          <?php endif; ?>
        </div>
      </div>

      <!-- Mobile Controls -->
      <div class="flex lg:hidden items-center gap-2">
        <button type="button" onclick="togglePublicLang()" class="px-2 py-1 rounded-lg bg-[#F8FAFC] border border-[#E2E8F0] text-[11px] font-extrabold text-[#0F172A]">
          EN/हिं
        </button>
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
    <div id="mobileNavDrawer" class="hidden lg:hidden border-t border-[#E2E8F0] bg-white px-4 py-4 space-y-1.5">
      <?php foreach ($publicNavTabs as $tab):
          $isActive = $currentPublicPage === $tab['file'];
      ?>
        <a href="<?= $tab['file'] ?>" class="mobile-nav-link block px-3 py-2 rounded-lg text-sm font-semibold <?= $isActive ? 'accent-soft-bg accent-text font-bold' : 'text-[#0F172A] hover:bg-[#F1F5F9]' ?>">
          <?= htmlspecialchars($tab['label'], ENT_QUOTES, 'UTF-8') ?>
        </a>
      <?php endforeach; ?>
      <div class="pt-3 border-t border-[#E2E8F0] grid grid-cols-2 gap-2">
        <?php if ($loggedUser): ?>
          <?php if ($isLoggedStaff): ?>
            <a href="admin/dashboard.php" class="mobile-nav-link py-2.5 rounded-lg bg-emerald-50 border border-emerald-200 text-center text-xs font-bold text-emerald-800">Admin Panel</a>
            <a href="admin/logout.php" onclick="if(window.Auth) Auth.clear();" class="mobile-nav-link py-2.5 rounded-lg bg-slate-800 text-white text-center text-xs font-bold">Logout</a>
          <?php else: ?>
            <a href="student.php" class="mobile-nav-link py-2.5 rounded-lg accent-bg text-white text-center text-xs font-bold">Dashboard (<?= $loggedFirstName ?>)</a>
            <a href="logout.php" onclick="if(window.Auth) Auth.clear();" class="mobile-nav-link py-2.5 rounded-lg bg-[#F1F5F9] text-center text-xs font-bold text-[#0F172A]">Logout</a>
          <?php endif; ?>
        <?php else: ?>
          <a href="admin/login.php" class="mobile-nav-link py-2.5 rounded-lg bg-[#F1F5F9] text-center text-xs font-bold text-[#0F172A]">Admin Login</a>
          <button type="button" onclick="openAuthModal('student')" class="mobile-nav-link py-2.5 rounded-lg accent-bg text-white text-center text-xs font-bold">Login / Sign Up</button>
        <?php endif; ?>
      </div>
    </div>
  </header>
