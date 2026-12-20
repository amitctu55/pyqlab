<?php
declare(strict_types=1);

if (!headers_sent()) {
    header('Content-Type: text/html; charset=utf-8');
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/student_access.php';
pyqlab_start_session();

$userId = !empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : (!empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0);
if ($userId <= 0) {
    $_SESSION['redirect_after_login'] = $_SERVER['REQUEST_URI'] ?? 'student.php';
    header('Location: login.php');
    exit;
}

$uStmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.email, u.phone, u.preferred_exam, u.preferred_lang, u.status, r.name AS role_name, r.slug AS role_slug
     FROM users u
     JOIN roles r ON r.id = u.role_id
     WHERE u.id = ? AND u.status = "active" AND r.slug = "student" LIMIT 1'
);
$uStmt->execute([$userId]);
$student = $uStmt->fetch();
if (!$student) {
    header('Location: login.php');
    exit;
}
$_SESSION['student_id'] = (int) $student['id'];
$_SESSION['user_id'] = (int) $student['id'];

// Active Subscriptions for Sidebar Badge
$sidebarSubs = getStudentActiveSubscriptions($pdo, $userId);
$hasProPass = false;
foreach ($sidebarSubs as $ss) {
    if (in_array(strtolower((string) ($ss['item_type'] ?? '')), ['pass_plan', 'pass'], true)) {
        $hasProPass = true;
        break;
    }
}

// Live sidebar badge counts
$attCntStmt = $pdo->prepare('SELECT COUNT(*) FROM test_attempts WHERE user_id = ?');
$attCntStmt->execute([$userId]);
$sidebarAttemptsCount = (int) $attCntStmt->fetchColumn();

$sidebarBookmarksCount = 0;
try {
    $bmCntStmt = $pdo->prepare('SELECT COUNT(*) FROM student_bookmarks WHERE user_id = ?');
    $bmCntStmt->execute([$userId]);
    $sidebarBookmarksCount = (int) $bmCntStmt->fetchColumn();
} catch (Throwable) {
    try {
        $bmCntStmt = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = ?');
        $bmCntStmt->execute([$userId]);
        $sidebarBookmarksCount = (int) $bmCntStmt->fetchColumn();
    } catch (Throwable) {}
}

$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

$nameParts = preg_split('/\s+/', trim((string) $student['full_name'])) ?: ['ST'];
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$targetExam = (string) ($student['preferred_exam'] ?: 'UPSC');
$currentStudentPage = basename($_SERVER['PHP_SELF']);

$pageTitle = $pageTitle ?? 'Student PYQ Portal — PYQLAB';
$pageBreadcrumb = $pageBreadcrumb ?? 'Dashboard Overview';
$pageHeading = $pageHeading ?? 'Student Learning Portal';
$showTopSearch = $showTopSearch ?? false;
$showTargetSwitcher = $showTargetSwitcher ?? false;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <meta property="og:image" content="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
  <link rel="stylesheet" href="assets/css/theme.css">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            ocean: '#0F172A',
            emeralddeep: '#0F766E',
            royal: '#0F766E',
            icebg: '#F8FAFC',
          },
          fontFamily: {
            sans: ['Plus Jakarta Sans', 'Noto Sans Devanagari', 'system-ui', 'sans-serif'],
            wordmark: ['Syne', 'Plus Jakarta Sans', 'sans-serif'],
          }
        }
      }
    }
  </script>
  <style>
    body {
      font-family: 'Plus Jakarta Sans', 'Noto Sans Devanagari', system-ui, sans-serif;
      background-color: var(--surface-bg, #F8FAFC);
      color: var(--text-primary, #0F172A);
    }
    .stu-card {
      background: var(--card-bg, #FFFFFF);
      border: 1px solid var(--border-subtle, #E2E8F0);
      border-radius: 14px;
      box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04);
    }
    .sidebar-collapsed { width: 80px !important; }
    .sidebar-collapsed .sidebar-label,
    .sidebar-collapsed .sidebar-brand-text,
    .sidebar-collapsed .sidebar-profile-meta { display: none; }
    .sidebar-collapsed .sidebar-link { justify-content: center; padding-left: 0; padding-right: 0; }
    .sidebar-collapsed .sidebar-profile-card { justify-content: center; }
  </style>
</head>
<body class="bg-[#F8FAFC] text-[#0F172A] antialiased min-h-screen flex">

  <!-- Mobile Sidebar Backdrop -->
  <div id="mobileBackdrop" onclick="closeStudentSidebar()" class="hidden fixed inset-0 z-40 bg-slate-950/60 backdrop-blur-xs transition-opacity lg:hidden"></div>

  <!-- Refined Deep Charcoal-Slate Sidebar -->
  <aside id="portalSidebar"
    class="fixed lg:sticky top-0 left-0 z-50 h-screen w-64 bg-[#0F172A] border-r border-slate-800/80 text-white flex flex-col shrink-0 shadow-xl transition-all duration-200 -translate-x-full lg:translate-x-0">

    <!-- Brand Header -->
    <div class="px-4 py-4 border-b border-white/[0.08] flex items-center justify-between gap-2">
      <a href="index.php" class="flex items-center gap-2.5 min-w-0">
        <span class="w-9 h-9 rounded-xl bg-[#0F766E] text-white font-extrabold text-sm flex items-center justify-center shrink-0 shadow-xs ring-1 ring-teal-400/30">
          PQ
        </span>
        <div class="sidebar-brand-text min-w-0">
          <div class="font-wordmark text-base font-extrabold tracking-wider text-white leading-none">PYQLAB</div>
          <span class="inline-block mt-1 px-2 py-0.5 rounded-full bg-teal-500/15 text-teal-300 text-[9px] font-bold tracking-wider uppercase">Student Portal</span>
        </div>
      </a>
      <button type="button" id="sidebarToggleBtn" onclick="toggleDesktopSidebar()" title="Collapse / Expand Sidebar"
        class="hidden lg:flex w-7 h-7 rounded-lg bg-white/5 hover:bg-white/10 items-center justify-center text-slate-400 hover:text-white transition shrink-0">
        <svg id="collapseIcon" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/>
        </svg>
      </button>
      <button type="button" onclick="closeStudentSidebar()" aria-label="Close sidebar"
        class="lg:hidden w-7 h-7 rounded-lg bg-white/10 hover:bg-white/20 text-slate-200 hover:text-white flex items-center justify-center text-base font-bold transition">&times;</button>
    </div>

    <!-- Top Student Profile Summary Card -->
    <div class="px-3.5 py-3 border-b border-white/[0.08] bg-[#1E293B]/60">
      <div class="sidebar-profile-card flex items-center gap-3">
        <div class="w-10 h-10 rounded-xl bg-gradient-to-br from-[#0F766E] to-[#14B8A6] text-white font-extrabold text-sm flex items-center justify-center shrink-0 shadow-xs">
          <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="sidebar-profile-meta min-w-0 flex-1">
          <div class="text-xs font-extrabold text-white truncate"><?= htmlspecialchars((string) $student['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="text-[10px] text-slate-400 truncate"><?= htmlspecialchars((string) ($student['email'] ?: $student['phone']), ENT_QUOTES, 'UTF-8') ?></div>
          <div class="mt-1.5">
            <?php if (ENABLE_PASS_PLANS && $hasProPass): ?>
              <span class="inline-block px-2 py-0.5 rounded-full bg-teal-500/20 border border-teal-400/30 text-teal-200 text-[9px] font-extrabold tracking-wide uppercase">PRO PASS ACTIVE</span>
            <?php elseif (!empty($sidebarSubs)): ?>
              <span class="inline-block px-2 py-0.5 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-300 text-[9px] font-extrabold tracking-wide uppercase">COURSE ACTIVE</span>
            <?php else: ?>
              <span class="inline-block px-2 py-0.5 rounded-full bg-slate-700/80 text-slate-300 text-[9px] font-extrabold tracking-wide uppercase">FREE TIER</span>
            <?php endif; ?>
          </div>
        </div>
      </div>
    </div>

    <!-- Student Navigation Links -->
    <nav class="sidebar-scroll flex-1 px-3 py-3.5 space-y-1 overflow-y-auto text-xs font-semibold">
      <?php
        $navActive = 'bg-teal-500/15 border-l-[3px] border-[#14B8A6] text-white font-bold';
        $navIdle = 'text-slate-300 hover:bg-white/[0.06] hover:text-white border-l-[3px] border-transparent';
      ?>
      <a href="student.php" class="sidebar-link flex items-center gap-3 px-3 py-2.5 rounded-r-xl transition <?= $currentStudentPage === 'student.php' ? $navActive : $navIdle ?>">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/></svg>
        <span class="sidebar-label leading-snug">Dashboard Overview</span>
      </a>

      <a href="subscribed-papers.php" class="sidebar-link flex items-center justify-between gap-2 px-3 py-2.5 rounded-r-xl transition <?= $currentStudentPage === 'subscribed-papers.php' ? $navActive : $navIdle ?>">
        <span class="flex items-center gap-3 min-w-0">
          <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 6.253v13m0-13C10.832 5.477 9.246 5 7.5 5S4.168 5.477 3 6.253v13C4.168 18.477 5.754 18 7.5 18s3.332.477 4.5 1.253m0-13C13.168 5.477 14.754 5 16.5 5c1.747 0 3.332.477 4.5 1.253v13C19.832 18.477 18.247 18 16.5 18c-1.746 0-3.332.477-4.5 1.253"/></svg>
          <span class="sidebar-label leading-snug">My Subscribed Papers</span>
        </span>
        <span class="sidebar-label shrink-0 px-2 py-0.5 rounded-full bg-teal-500/20 text-teal-300 text-[10px] font-bold"><?= count($sidebarSubs) ?></span>
      </a>

      <a href="test-series.php" class="sidebar-link flex items-center gap-3 px-3 py-2.5 rounded-r-xl transition <?= $navIdle ?>">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2"/></svg>
        <span class="sidebar-label leading-snug">Mock Test Series</span>
      </a>

      <a href="student_attempts.php" class="sidebar-link flex items-center justify-between gap-2 px-3 py-2.5 rounded-r-xl transition <?= in_array($currentStudentPage, ['student_attempts.php', 'results.php'], true) ? $navActive : $navIdle ?>">
        <span class="flex items-center gap-3 min-w-0">
          <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/></svg>
          <span class="sidebar-label leading-snug">My Attempts &amp; Scorecards</span>
        </span>
        <span class="sidebar-label shrink-0 px-2 py-0.5 rounded-full bg-white/10 text-slate-200 text-[10px] font-bold"><?= $sidebarAttemptsCount ?></span>
      </a>

      <a href="student_bookmarks.php" class="sidebar-link flex items-center justify-between gap-2 px-3 py-2.5 rounded-r-xl transition <?= $currentStudentPage === 'student_bookmarks.php' ? $navActive : $navIdle ?>">
        <span class="flex items-center gap-3 min-w-0">
          <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/></svg>
          <span class="sidebar-label leading-snug">Bookmarked Questions</span>
        </span>
        <span id="bmCount" class="sidebar-label shrink-0 px-2 py-0.5 rounded-full bg-white/10 text-slate-200 text-[10px] font-bold"><?= $sidebarBookmarksCount ?></span>
      </a>

      <a href="student_radar.php" class="sidebar-link flex items-center gap-3 px-3 py-2.5 rounded-r-xl transition <?= $currentStudentPage === 'student_radar.php' ? $navActive : $navIdle ?>">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/></svg>
        <span class="sidebar-label leading-snug">Subject Strength Radar</span>
      </a>

      <a href="courses.php" class="sidebar-link flex items-center gap-3 px-3 py-2.5 rounded-r-xl transition <?= $navIdle ?>">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
        <span class="sidebar-label leading-snug"><?= ENABLE_PASS_PLANS ? 'Browse Courses &amp; Passes' : 'Browse Courses &amp; Papers' ?></span>
      </a>

      <a href="cart.php" class="sidebar-link flex items-center justify-between gap-2 px-3 py-2.5 rounded-r-xl transition <?= $navIdle ?>">
        <span class="flex items-center gap-3 min-w-0">
          <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M3 3h2l.4 2M7 13h10l4-8H5.4M7 13L5.4 5M7 13l-2.293 2.293c-.63.63-.184 1.707.707 1.707H17m0 0a2 2 0 100 4 2 2 0 000-4zm-8 2a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
          <span class="sidebar-label leading-snug">My Cart &amp; Orders</span>
        </span>
        <span class="sidebar-label shrink-0 px-2 py-0.5 rounded-full bg-white/10 text-slate-200 text-[10px] font-bold"><?= $cartCount ?></span>
      </a>

      <a href="mentor_guidance.php" class="sidebar-link flex items-center gap-3 px-3 py-2.5 rounded-r-xl transition <?= $currentStudentPage === 'mentor_guidance.php' ? $navActive : $navIdle ?>">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/></svg>
        <span class="sidebar-label leading-snug">Mentor Guidance</span>
      </a>
    </nav>

    <!-- Sidebar Footer -->
    <div class="p-3.5 border-t border-white/[0.08] bg-[#1E293B]/50 space-y-2 text-xs">
      <a href="index.php" class="sidebar-link flex items-center justify-center gap-2 py-2 rounded-xl bg-white/[0.06] hover:bg-white/[0.12] text-slate-200 hover:text-white font-bold transition">
        <span class="sidebar-label">&larr; Back to Public Home</span>
        <span class="hidden [.sidebar-collapsed_&]:inline">&larr;</span>
      </a>
      <button type="button" onclick="logoutStudentPortal()"
        class="sidebar-link w-full flex items-center justify-center gap-2 py-2 rounded-xl bg-rose-500/15 hover:bg-rose-600 text-rose-200 hover:text-white font-bold transition">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
        </svg>
        <span class="sidebar-label">Sign Out</span>
      </button>
    </div>
  </aside>

  <!-- Main Workspace Wrapper -->
  <div class="flex-1 min-w-0 flex flex-col">

    <!-- Top Header Bar -->
    <header class="sticky top-0 z-30 bg-white/95 backdrop-blur-md border-b border-[#E2E8F0] px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" onclick="openStudentSidebar()" aria-label="Open menu"
          class="lg:hidden p-2 rounded-lg border border-[#E2E8F0] text-[#0F172A] hover:bg-[#F8FAFC]">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
          </svg>
        </button>
        <div class="min-w-0">
          <div class="text-[11px] font-semibold text-slate-400 truncate">
            Student Portal <span class="mx-1">/</span> <span class="text-[#0F766E] font-bold"><?= htmlspecialchars($pageBreadcrumb, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <h1 class="text-base sm:text-lg font-extrabold text-[#0F172A] truncate leading-tight"><?= htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
      </div>

      <?php if ($showTopSearch): ?>
        <div class="hidden md:flex flex-1 max-w-md items-center bg-[#F8FAFC] border border-[#E2E8F0] focus-within:border-[#0F766E] focus-within:bg-white rounded-xl px-3.5 py-2 transition">
          <svg class="w-4 h-4 text-slate-400 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
          </svg>
          <input type="text" id="globalTestSearch" oninput="filterPortalPapers()" placeholder="Search PYQ papers by exam, year, or title..."
            class="w-full bg-transparent text-xs text-slate-800 placeholder:text-slate-400 outline-none">
        </div>
      <?php endif; ?>

      <div class="flex items-center gap-2 shrink-0">
        <?php
          $notifBarTheme = 'light';
          include __DIR__ . '/notification_bar.php';
        ?>
        <a href="courses.php" class="hidden sm:inline-flex px-3.5 py-1.5 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white text-xs font-bold shadow-2xs transition">
          + Browse Courses
        </a>
        <a href="cart.php" class="px-3 py-1.5 rounded-xl bg-[#F0FDFA] hover:bg-teal-100/70 text-[#0F766E] border border-teal-200 text-xs font-bold transition">
          Cart (<?= $cartCount ?>)
        </a>
        <button type="button" id="portalLangBtn" onclick="togglePortalLang()" class="px-2.5 py-1.5 rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] text-[#0F172A] text-xs font-extrabold transition">
          EN / हिंदी
        </button>
      </div>
    </header>

    <!-- Main Content Area -->
    <main class="flex-1 max-w-[1440px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8 space-y-6">
