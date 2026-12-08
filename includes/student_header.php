<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/../config/db.php';

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    header('Location: login.php');
    exit;
}

$uStmt = $pdo->prepare(
    'SELECT u.id, u.full_name, u.email, u.phone, u.preferred_exam, r.name AS role_name, r.slug AS role_slug
     FROM users u
     LEFT JOIN roles r ON r.id = u.role_id
     WHERE u.id = ? LIMIT 1'
);
$uStmt->execute([$userId]);
$student = $uStmt->fetch();
if (!$student) {
    header('Location: login.php');
    exit;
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
    $bmCntStmt = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = ?');
    $bmCntStmt->execute([$userId]);
    $sidebarBookmarksCount = (int) $bmCntStmt->fetchColumn();
}

$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

$nameParts = preg_split('/\s+/', trim((string) $student['full_name'])) ?: ['ST'];
$initials = strtoupper(substr($nameParts[0], 0, 1) . (isset($nameParts[1]) ? substr($nameParts[1], 0, 1) : ''));
$targetExam = (string) ($student['preferred_exam'] ?: 'UPSC');
$currentStudentPage = basename($_SERVER['PHP_SELF']);

$pageTitle = $pageTitle ?? 'Student PYQ Portal — PYQLAB';
$pageBreadcrumb = $pageBreadcrumb ?? 'Available Test Series';
$pageHeading = $pageHeading ?? 'PYQ Portal & Workspace';
$showTopSearch = $showTopSearch ?? false;
$showTargetSwitcher = $showTargetSwitcher ?? false;
?>
<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($pageTitle, ENT_QUOTES, 'UTF-8') ?></title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          colors: {
            forest: '#0F3D2E',
            forestdeep: '#14533D',
            saffron: '#F97316',
            mintbg: '#F4F8F6',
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
    body {
      font-family: 'Plus Jakarta Sans', system-ui, sans-serif;
      background-color: #F4F8F6;
      color: #0F172A;
    }
    .sidebar-collapsed { width: 80px !important; }
    .sidebar-collapsed .sidebar-label,
    .sidebar-collapsed .sidebar-brand-text,
    .sidebar-collapsed .sidebar-profile-meta { display: none; }
    .sidebar-collapsed .sidebar-link { justify-content: center; padding-left: 0; padding-right: 0; }
    .sidebar-collapsed .sidebar-profile-card { justify-content: center; }
  </style>
</head>
<body class="bg-[#F4F8F6] text-slate-900 antialiased min-h-screen flex">

  <!-- Mobile Sidebar Backdrop -->
  <div id="mobileBackdrop" onclick="closeStudentSidebar()" class="hidden fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-xs lg:hidden"></div>

  <!-- Left Navigation Sidebar -->
  <aside id="portalSidebar"
    class="fixed lg:sticky top-0 left-0 z-50 h-screen w-64 bg-[#0F3D2E] text-white flex flex-col shrink-0 shadow-xl transition-all duration-200 -translate-x-full lg:translate-x-0">

    <!-- Brand Header -->
    <div class="px-4 py-4 border-b border-white/10 flex items-center justify-between gap-2">
      <a href="index.php" class="flex items-center gap-2.5 min-w-0">
        <span class="w-9 h-9 rounded-xl bg-white text-[#0F3D2E] font-extrabold text-sm flex items-center justify-center shrink-0 shadow-sm">
          PQ
        </span>
        <div class="sidebar-brand-text min-w-0">
          <div class="font-wordmark text-base font-extrabold tracking-wider text-white leading-none">PYQLAB</div>
          <div class="text-[9px] font-bold tracking-[0.14em] text-emerald-300 uppercase mt-1 truncate">DECODE EVERY EXAM</div>
        </div>
      </a>
      <button type="button" id="sidebarToggleBtn" onclick="toggleDesktopSidebar()" title="Collapse / Expand Sidebar"
        class="hidden lg:flex w-7 h-7 rounded-lg bg-[#14533D] hover:bg-white/15 items-center justify-center text-emerald-200 hover:text-white transition shrink-0">
        <svg id="collapseIcon" class="w-4 h-4 transition-transform" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 19l-7-7 7-7m8 14l-7-7 7-7"/>
        </svg>
      </button>
      <button type="button" onclick="closeStudentSidebar()" class="lg:hidden w-7 h-7 rounded-lg bg-[#14533D] text-white font-bold">&times;</button>
    </div>

    <!-- Real Multi-Page Navigation Links -->
    <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto text-sm font-semibold">
      <a href="student.php"
        class="sidebar-link flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition <?= $currentStudentPage === 'student.php' ? 'bg-[#14533D] text-white border border-white/10 shadow-xs' : 'text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white' ?>">
        <svg class="w-4 h-4 shrink-0 <?= $currentStudentPage === 'student.php' ? 'text-[#F97316]' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
        </svg>
        <span class="sidebar-label truncate">Dashboard / Test Series</span>
      </a>

      <a href="student_attempts.php"
        class="sidebar-link flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl transition <?= in_array($currentStudentPage, ['student_attempts.php', 'results.php'], true) ? 'bg-[#14533D] text-white border border-white/10 shadow-xs' : 'text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white' ?>">
        <span class="flex items-center gap-3 min-w-0">
          <svg class="w-4 h-4 shrink-0 <?= in_array($currentStudentPage, ['student_attempts.php', 'results.php'], true) ? 'text-[#F97316]' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
          </svg>
          <span class="sidebar-label truncate">My Attempts &amp; Analytics</span>
        </span>
        <span id="navAttemptsCount" class="sidebar-label px-2 py-0.5 rounded-full bg-white/15 text-[11px] font-bold"><?= $sidebarAttemptsCount ?></span>
      </a>

      <a href="student_bookmarks.php"
        class="sidebar-link flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl transition <?= $currentStudentPage === 'student_bookmarks.php' ? 'bg-[#14533D] text-white border border-white/10 shadow-xs' : 'text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white' ?>">
        <span class="flex items-center gap-3 min-w-0">
          <svg class="w-4 h-4 shrink-0 <?= $currentStudentPage === 'student_bookmarks.php' ? 'text-[#F97316]' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
          </svg>
          <span class="sidebar-label truncate">Bookmarked Questions</span>
        </span>
        <span id="bmCount" class="sidebar-label px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-300 text-[11px] font-bold"><?= $sidebarBookmarksCount ?></span>
      </a>

      <a href="student_radar.php"
        class="sidebar-link flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition <?= $currentStudentPage === 'student_radar.php' ? 'bg-[#14533D] text-white border border-white/10 shadow-xs' : 'text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white' ?>">
        <svg class="w-4 h-4 shrink-0 <?= $currentStudentPage === 'student_radar.php' ? 'text-[#F97316]' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
        </svg>
        <span class="sidebar-label truncate">Subject Strength Radar</span>
      </a>

      <a href="mentor_guidance.php"
        class="sidebar-link w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition <?= $currentStudentPage === 'mentor_guidance.php' ? 'bg-[#F97316] text-white shadow-xs' : 'bg-[#F97316]/15 hover:bg-[#F97316] text-amber-200 hover:text-white border border-[#F97316]/40' ?>">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
        </svg>
        <span class="sidebar-label truncate font-bold">Mentor Guidance</span>
      </a>
    </nav>

    <!-- Sidebar Footer (User Profile Card) -->
    <div class="p-3.5 border-t border-white/10 bg-[#0A2E22]">
      <div class="sidebar-profile-card flex items-center gap-3">
        <div id="userAvatarInitials" class="w-10 h-10 rounded-xl bg-[#F97316] text-white font-extrabold text-sm flex items-center justify-center shrink-0">
          <?= htmlspecialchars($initials, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="sidebar-profile-meta min-w-0 flex-1">
          <div id="userDisplayName" class="text-sm font-bold text-white truncate"><?= htmlspecialchars((string) $student['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
            <span class="px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-200 text-[10px] font-bold uppercase"><?= htmlspecialchars((string) ($student['role_name'] ?: 'Student'), ENT_QUOTES, 'UTF-8') ?></span>
            <span id="userTargetExam" class="text-[11px] text-amber-300 font-semibold truncate">Target: <?= htmlspecialchars($targetExam, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        </div>
      </div>
      <button type="button" onclick="logoutStudentPortal()"
        class="sidebar-link mt-3 w-full flex items-center justify-center gap-2 py-2 rounded-xl bg-white/10 hover:bg-red-600 text-white text-xs font-bold transition">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/>
        </svg>
        <span class="sidebar-label">Logout</span>
      </button>
    </div>
  </aside>

  <!-- Main Workspace Wrapper -->
  <div class="flex-1 min-w-0 flex flex-col">

    <!-- Top Header Bar -->
    <header class="sticky top-0 z-30 bg-white/95 backdrop-blur-md border-b border-slate-200 px-4 sm:px-6 lg:px-8 h-16 flex items-center justify-between gap-4">
      <div class="flex items-center gap-3 min-w-0">
        <button type="button" onclick="openStudentSidebar()" aria-label="Open menu"
          class="lg:hidden p-2 rounded-lg border border-slate-200 text-[#0F3D2E] hover:bg-slate-50">
          <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/>
          </svg>
        </button>
        <div class="min-w-0">
          <div class="text-[11px] font-semibold text-slate-400 truncate">
            Student PYQ Portal <span class="mx-1">/</span> <span class="text-[#0F3D2E] font-bold"><?= htmlspecialchars($pageBreadcrumb, ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <h1 class="text-base sm:text-lg font-extrabold text-[#0F3D2E] truncate leading-tight"><?= htmlspecialchars($pageHeading, ENT_QUOTES, 'UTF-8') ?></h1>
        </div>
      </div>

      <?php if ($showTopSearch): ?>
        <div class="hidden md:flex flex-1 max-w-md items-center bg-[#F4F8F6] border border-slate-200 focus-within:border-[#0F3D2E] focus-within:bg-white rounded-xl px-3.5 py-2 transition">
          <svg class="w-4 h-4 text-slate-400 mr-2 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
          </svg>
          <input type="text" id="globalTestSearch" oninput="filterPortalPapers()" placeholder="Search PYQ papers by exam, year, or title..."
            class="w-full bg-transparent text-xs text-slate-800 placeholder:text-slate-400 outline-none">
        </div>
      <?php endif; ?>

      <div class="flex items-center gap-2 shrink-0">
        <?php if ($showTargetSwitcher): ?>
          <div class="hidden sm:flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-xs font-bold text-[#0F3D2E]">
            <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
            <span>Target:</span>
            <select id="quickTargetExam" onchange="switchTargetExam(this.value)" class="bg-transparent font-extrabold text-[#0F3D2E] outline-none cursor-pointer">
              <option value="">All</option>
              <option value="UPSC" <?= strtoupper($targetExam) === 'UPSC' ? 'selected' : '' ?>>UPSC</option>
              <option value="UPPSC" <?= strtoupper($targetExam) === 'UPPSC' ? 'selected' : '' ?>>UPPSC</option>
              <option value="BPSC" <?= strtoupper($targetExam) === 'BPSC' ? 'selected' : '' ?>>BPSC</option>
              <option value="UGC NET" <?= strtoupper($targetExam) === 'UGC NET' ? 'selected' : '' ?>>UGC NET</option>
            </select>
          </div>
        <?php endif; ?>

        <a href="cart.php" class="px-3 py-1.5 rounded-xl bg-[#FFF1F2] hover:bg-[#FFE4E6] text-[#BE123C] border border-[#FECDD3] text-xs font-bold transition">
          Cart (<?= $cartCount ?>)
        </a>

        <button type="button" onclick="logoutStudentPortal()" class="hidden sm:inline-flex px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-red-600 hover:text-white text-slate-700 text-xs font-bold transition">
          Logout
        </button>
      </div>
    </header>

    <!-- Main Content Area -->
    <main class="flex-1 max-w-[1440px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-6 lg:py-8 space-y-6">
