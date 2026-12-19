<?php
declare(strict_types=1);

$pageTitle = 'Privacy Policy — PYQLAB (Bhagirathi Enterprises)';
require_once __DIR__ . '/includes/public_header.php';
?>

<main class="flex-1 bg-[#F8FAFC] py-10 sm:py-14">
  <div class="max-w-4xl mx-auto px-4 sm:px-6 space-y-6">
    <div class="rounded-3xl bg-white border border-slate-200 p-7 sm:p-10 shadow-xs space-y-6 text-xs sm:text-sm text-slate-700 leading-relaxed">
      <div class="border-b border-slate-200 pb-5">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#F97316]">Data Protection</div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0A3D2E] mt-1">Privacy Policy</h1>
        <p class="text-xs text-slate-500 mt-1">
          Effective Date: <?= date('F Y') ?> &bull; <strong>Bhagirathi Enterprises</strong> (<code>pyqlab.in</code>)
        </p>
      </div>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">1. Information We Collect</h2>
        <p>
          When you register or purchase a test series on <strong>PYQLAB</strong> (<code>pyqlab.in</code>), operated by <strong>Bhagirathi Enterprises</strong>, we collect only the information necessary to provide and verify your learning access:
        </p>
        <ul class="list-disc pl-5 space-y-1">
          <li><strong>Account Details:</strong> Full name, email address, mobile number, and target exam preference.</li>
          <li><strong>Test &amp; Learning Data:</strong> Exam attempts, answers, scores, time spent, and bookmarked questions.</li>
          <li><strong>Billing &amp; Verification Data:</strong> Billing state, optional Buyer GSTIN, Order ID, 12-digit UPI UTR reference, and uploaded payment proof (if provided).</li>
        </ul>
      </section>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">2. How We Use Your Data</h2>
        <p>
          Your information is used strictly to authenticate your account, deliver CBT mock tests and analytics, verify UPI/gateway payments, issue GST Tax Invoices, and provide customer support. <strong>We never sell, rent, or trade your personal data to third-party marketers.</strong>
        </p>
      </section>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">3. Data Security &amp; Retention</h2>
        <p>
          Passwords are stored using strong one-way cryptographic hashing (<code>bcrypt</code>), sessions are protected with <code>HttpOnly</code> cookies and CSRF tokens, and payment verification records are retained as required under Indian GST &amp; accounting regulations.
        </p>
      </section>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">4. Contact for Privacy Requests</h2>
        <p>
          For any data correction or account deletion requests, please contact <strong>Bhagirathi Enterprises</strong> at 100 Ledhupur, Ashapur, Sarnath, Varanasi - 221007, Uttar Pradesh, India, or call <a href="tel:+917607777883" class="font-bold text-[#0A3D2E] hover:underline">+91 7607777883</a>.
        </p>
      </section>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
