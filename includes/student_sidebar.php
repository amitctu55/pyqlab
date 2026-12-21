<?php
declare(strict_types=1);

$currentStudentPage = basename($_SERVER['PHP_SELF']);
$sidebarUserName = $sidebarUserName ?? 'Aspirant';
$sidebarInitials = $sidebarInitials ?? 'PY';
$sidebarRoleLabel = $sidebarRoleLabel ?? 'Student';
$sidebarTargetExam = $sidebarTargetExam ?? 'UPSC';
$sidebarAttemptsCount = $sidebarAttemptsCount ?? 0;
$sidebarBookmarksCount = $sidebarBookmarksCount ?? 0;

$isPortalPage = ($currentStudentPage === 'student.php');
?>
<!-- Mobile Sidebar Backdrop -->
<div id="mobileBackdrop" onclick="closeStudentSidebar()" class="hidden fixed inset-0 z-40 bg-slate-900/50 backdrop-blur-xs lg:hidden"></div>

<!-- Shared Left Navigation Sidebar (Fixed/Collapsible on Desktop, Slide-over Drawer on Mobile) -->
<aside id="portalSidebar"
  class="fixed lg:sticky top-0 left-0 z-50 h-screen w-64 bg-[#0F3D2E] text-white flex flex-col shrink-0 shadow-xl transition-all duration-200 -translate-x-full lg:translate-x-0">

  <!-- Brand Header -->
  <div class="px-4 py-4 border-b border-white/10 flex items-center justify-between gap-2">
    <a href="<?= htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') ?>" class="flex items-center gap-2.5 min-w-0">
      <img src="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>" alt="PYQ Lab Logo" class="w-9 h-9 rounded-xl bg-white p-1 object-contain shrink-0 shadow-xs">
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

  <!-- 6 Unified Navigation Links -->
  <nav class="flex-1 px-3 py-4 space-y-1.5 overflow-y-auto text-sm font-semibold">
    <a href="student.php#testSeriesSection" onclick="closeStudentSidebar()"
      class="sidebar-link flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition <?= $isPortalPage ? 'bg-[#14533D] text-white border border-white/10 shadow-xs' : 'text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white' ?>">
      <svg class="w-4 h-4 shrink-0 <?= $isPortalPage ? 'text-[#F97316]' : '' ?>" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2V6zM14 6a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2V6zM4 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2H6a2 2 0 01-2-2v-2zM14 16a2 2 0 012-2h2a2 2 0 012 2v2a2 2 0 01-2 2h-2a2 2 0 01-2-2v-2z"/>
      </svg>
      <span class="sidebar-label truncate">Dashboard / Test Series</span>
    </a>

    <a href="student.php#attemptsSection" onclick="closeStudentSidebar()"
      class="sidebar-link flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white transition">
      <span class="flex items-center gap-3 min-w-0">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 19v-6a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2a2 2 0 002-2zm0 0V9a2 2 0 012-2h2a2 2 0 012 2v10m-6 0a2 2 0 002 2h2a2 2 0 002-2m0 0V5a2 2 0 012-2h2a2 2 0 012 2v14a2 2 0 01-2 2h-2a2 2 0 01-2-2z"/>
        </svg>
        <span class="sidebar-label truncate">My Attempts &amp; Analytics</span>
      </span>
      <span id="navAttemptsCount" class="sidebar-label px-2 py-0.5 rounded-full bg-white/15 text-[11px] font-bold"><?= (int) $sidebarAttemptsCount ?></span>
    </a>

    <button type="button" onclick="openBookmarksModal(); closeStudentSidebar();"
      class="sidebar-link w-full flex items-center justify-between gap-2 px-3.5 py-2.5 rounded-xl text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white transition text-left">
      <span class="flex items-center gap-3 min-w-0">
        <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
          <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 5a2 2 0 012-2h10a2 2 0 012 2v16l-7-3.5L5 21V5z"/>
        </svg>
        <span class="sidebar-label truncate">Bookmarked Questions</span>
      </span>
      <span id="bmCount" class="sidebar-label px-2 py-0.5 rounded-full bg-amber-400/20 text-amber-300 text-[11px] font-bold"><?= (int) $sidebarBookmarksCount ?></span>
    </button>

    <a href="student.php#radarSection" onclick="closeStudentSidebar()"
      class="sidebar-link flex items-center gap-3 px-3.5 py-2.5 rounded-xl text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white transition">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 3.055A9.001 9.001 0 1020.945 13H11V3.055z"/>
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.488 9H15V3.512A9.025 9.025 0 0120.488 9z"/>
      </svg>
      <span class="sidebar-label truncate">Subject Strength Radar</span>
    </a>

    <button type="button" onclick="document.getElementById('stuMentorModal').classList.remove('hidden'); closeStudentSidebar();"
      class="sidebar-link w-full flex items-center gap-3 px-3.5 py-2.5 rounded-xl bg-[#F97316]/15 hover:bg-[#F97316] text-amber-200 hover:text-white border border-[#F97316]/40 transition text-left">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
      </svg>
      <span class="sidebar-label truncate font-bold">Mentor Guidance</span>
    </button>

    <a href="student_referrals.php" onclick="closeStudentSidebar()"
      class="sidebar-link flex items-center gap-3 px-3.5 py-2.5 rounded-xl transition <?= $currentStudentPage === 'student_referrals.php' ? 'bg-[#14533D] text-white border border-white/10 shadow-xs' : 'text-emerald-100/85 hover:bg-[#14533D]/70 hover:text-white' ?>">
      <svg class="w-4 h-4 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
      </svg>
      <span class="sidebar-label truncate font-bold">Refer &amp; Earn</span>
    </a>
  </nav>

  <!-- Sidebar Footer (User Profile Card) -->
  <div class="p-3.5 border-t border-white/10 bg-[#0A2E22]">
    <div class="sidebar-profile-card flex items-center gap-3">
      <div id="userAvatarInitials" class="w-10 h-10 rounded-xl bg-[#F97316] text-white font-extrabold text-sm flex items-center justify-center shrink-0">
        <?= htmlspecialchars($sidebarInitials, ENT_QUOTES, 'UTF-8') ?>
      </div>
      <div class="sidebar-profile-meta min-w-0 flex-1">
        <div id="userDisplayName" class="text-sm font-bold text-white truncate"><?= htmlspecialchars($sidebarUserName, ENT_QUOTES, 'UTF-8') ?></div>
        <div class="flex items-center gap-1.5 mt-0.5 flex-wrap">
          <span id="userRoleBadge" class="px-1.5 py-0.5 rounded bg-emerald-500/20 text-emerald-200 text-[10px] font-bold uppercase"><?= htmlspecialchars($sidebarRoleLabel, ENT_QUOTES, 'UTF-8') ?></span>
          <span id="userTargetExam" class="text-[11px] text-amber-300 font-semibold truncate">Target: <?= htmlspecialchars($sidebarTargetExam, ENT_QUOTES, 'UTF-8') ?></span>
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

<!-- Shared Bookmarks Modal -->
<div id="bmModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[85vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex justify-between items-center">
      <h3 class="text-lg font-extrabold text-[#0F3D2E]">Bookmarked PYQs</h3>
      <button type="button" onclick="document.getElementById('bmModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-600 font-bold">&times;</button>
    </div>
    <div id="bmList" class="p-6 overflow-y-auto space-y-4 text-sm"></div>
  </div>
</div>

<!-- Shared Mentor Guidance Modal -->
<div id="stuMentorModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex justify-between items-center">
      <h3 class="text-lg font-extrabold text-[#0F3D2E]">Ask Your Course Mentor</h3>
      <button type="button" onclick="document.getElementById('stuMentorModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-600 font-bold">&times;</button>
    </div>
    <form id="stuMentorForm" class="p-6 space-y-3 text-sm">
      <select id="smCourse" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
        <option value="UPSC">UPSC Mentor (Dr. Raghavendra Kulkarni)</option>
        <option value="UPPSC">UPPSC Mentor (Anjali Srivastava)</option>
        <option value="BPSC">BPSC Mentor (Vivek Kumar Jha)</option>
        <option value="UGC NET">UGC NET Mentor (Prof. Nandini Chatterjee)</option>
      </select>
      <textarea id="smQuery" required rows="3" class="w-full border border-slate-200 rounded-xl p-2.5" placeholder="Describe your PYQ doubt or strategy question..."></textarea>
      <button type="submit" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-bold transition">Send to Mentor</button>
    </form>
  </div>
</div>

<script>
  function toggleDesktopSidebar() {
    const sb = document.getElementById('portalSidebar');
    const icon = document.getElementById('collapseIcon');
    sb?.classList.toggle('sidebar-collapsed');
    icon?.classList.toggle('rotate-180');
  }
  function openStudentSidebar() {
    document.getElementById('portalSidebar')?.classList.remove('-translate-x-full');
    document.getElementById('mobileBackdrop')?.classList.remove('hidden');
  }
  function closeStudentSidebar() {
    document.getElementById('portalSidebar')?.classList.add('-translate-x-full');
    document.getElementById('mobileBackdrop')?.classList.add('hidden');
  }
  function logoutStudentPortal() {
    if (typeof Auth !== 'undefined') Auth.clear();
    localStorage.removeItem('pyq_token');
    localStorage.removeItem('pyq_user');
    window.location.href = 'logout.php';
  }
  async function openBookmarksModal() {
    document.getElementById('bmModal').classList.remove('hidden');
    if (typeof apiFetch !== 'function') return;
    try {
      const res = await apiFetch('student/bookmarks');
      document.getElementById('bmList').innerHTML = (res.bookmarks || []).map(b => `
        <div class="border border-slate-200 rounded-xl p-4 bg-[#F4F8F6]">
          <div class="text-xs font-bold text-[#F97316] mb-1">${escapeHtml(b.exam_code)} ${b.exam_year} • ${escapeHtml(b.subject_name || 'General')}</div>
          <div class="font-medium text-[#0F3D2E] whitespace-pre-line">${escapeHtml(b.question_en)}</div>
          <div class="text-xs text-emerald-700 font-semibold mt-2">Correct Option: ${escapeHtml(b.correct_option)}</div>
          <div class="text-xs text-slate-600 mt-1">${escapeHtml(b.explanation_en || '')}</div>
        </div>
      `).join('') || '<div class="text-slate-500 text-center py-6">No bookmarked questions yet.</div>';
    } catch {
      document.getElementById('bmList').innerHTML = '<div class="text-slate-500 text-center py-6">Unable to load bookmarks right now.</div>';
    }
  }
  document.getElementById('stuMentorForm')?.addEventListener('submit', (e) => {
    e.preventDefault();
    const course = document.getElementById('smCourse').value;
    document.getElementById('stuMentorModal').classList.add('hidden');
    document.getElementById('smQuery').value = '';
    if (typeof showToast === 'function') showToast(`Your question has been routed to the ${course} Mentor!`);
  });
</script>
