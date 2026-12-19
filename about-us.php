<?php
declare(strict_types=1);

$pageTitle = 'About Us — PYQLAB (Bhagirathi Enterprises)';
require_once __DIR__ . '/includes/public_header.php';
?>

<main class="flex-1 bg-[#F8FAFC] py-10 sm:py-14">
  <div class="max-w-4xl mx-auto px-4 sm:px-6 space-y-8">
    <!-- Hero Card -->
    <section class="rounded-3xl bg-[#0A3D2E] text-white p-7 sm:p-10 shadow-lg space-y-4">
      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-white/10 text-[#F97316] text-[11px] font-extrabold uppercase tracking-wider">
        About PYQLAB
      </div>
      <h1 class="text-2xl sm:text-4xl font-extrabold tracking-tight leading-tight">
        Precision PYQ Practice &amp; CBT Mock Tests for India&rsquo;s Competitive Exams
      </h1>
      <p class="text-sm sm:text-base text-emerald-100 leading-relaxed max-w-2xl">
        <strong>PYQLAB</strong> (<code>pyqlab.in</code>) is an online previous-year question (PYQ) archive and computer-based test (CBT) simulation platform designed for serious aspirants preparing for <strong>UPSC CSE, CSAT, CAPF, NDA, CDS, UPPSC, BPSC, and UGC NET</strong>.
      </p>
    </section>

    <!-- Mission & Features -->
    <section class="grid sm:grid-cols-2 gap-5">
      <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs space-y-2.5">
        <div class="text-xs font-extrabold uppercase tracking-wider text-[#F97316]">Our Mission</div>
        <h2 class="text-lg font-extrabold text-[#0A3D2E]">Exam-Authentic Preparation</h2>
        <p class="text-xs sm:text-sm text-slate-600 leading-relaxed">
          We believe mastering past-year papers under real exam timing and negative-marking rules is the highest-yield strategy for clearing civil services and national eligibility exams.
        </p>
      </div>

      <div class="rounded-2xl bg-white border border-slate-200 p-6 shadow-xs space-y-2.5">
        <div class="text-xs font-extrabold uppercase tracking-wider text-[#F97316]">Key Platform Features</div>
        <ul class="space-y-2 text-xs sm:text-sm text-slate-700 font-medium">
          <li>&bull; Bilingual <strong>English &amp; हिंदी (Hindi)</strong> question papers</li>
          <li>&bull; Real CBT Exam Simulator with Pause/Resume &amp; Auto-Save</li>
          <li>&bull; Instant Scorecards, Negative Marking &amp; Subject Analytics</li>
          <li>&bull; Year-wise PYQ Archives (2011&ndash;2026) with Bookmarks</li>
        </ul>
      </div>
    </section>

    <!-- Official Operator & Contact Details -->
    <section class="rounded-2xl bg-white border border-slate-200 p-6 sm:p-8 shadow-xs space-y-4">
      <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
        <div>
          <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Official Business Ownership</div>
          <h2 class="text-xl font-extrabold text-[#0A3D2E]">Bhagirathi Enterprises</h2>
        </div>
        <span class="px-3 py-1 rounded-full bg-emerald-50 border border-emerald-200 text-[#0A3D2E] text-xs font-extrabold">
          Owned &amp; Operated in India
        </span>
      </div>

      <div class="grid sm:grid-cols-2 gap-4 text-xs sm:text-sm">
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
          <div class="text-[10px] font-bold uppercase text-slate-400">Registered Address</div>
          <div class="font-bold text-slate-800 leading-relaxed">
            100 Ledhupur, Ashapur, Sarnath,<br>
            Varanasi - 221007, Uttar Pradesh, India
          </div>
        </div>
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-1">
          <div class="text-[10px] font-bold uppercase text-slate-400">Phone / Student Support</div>
          <div class="font-extrabold text-[#0A3D2E] text-base">
            <a href="tel:+917607777883" class="hover:underline">+91 7607777883</a>
          </div>
          <div class="text-xs text-slate-500">Platform: <strong>pyqlab.in</strong></div>
        </div>
      </div>
    </section>
  </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
