<?php
declare(strict_types=1);

$pageTitle = 'Refund & Cancellation Policy — PYQLAB (Bhagirathi Enterprises)';
require_once __DIR__ . '/includes/public_header.php';
?>

<main class="flex-1 bg-[#F8FAFC] py-10 sm:py-14">
  <div class="max-w-4xl mx-auto px-4 sm:px-6 space-y-6">
    <div class="rounded-3xl bg-white border border-slate-200 p-7 sm:p-10 shadow-xs space-y-6 text-xs sm:text-sm text-slate-700 leading-relaxed">
      <div class="border-b border-slate-200 pb-5">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-[#F97316]">Billing &amp; Compliance</div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0A3D2E] mt-1">Refund &amp; Cancellation Policy</h1>
        <p class="text-xs text-slate-500 mt-1">
          Effective Date: <?= date('F Y') ?> &bull; <strong>Bhagirathi Enterprises</strong> (<code>pyqlab.in</code>)
        </p>
      </div>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">1. Digital Products &amp; Non-Refundable Policy</h2>
        <p>
          Because <strong>PYQLAB</strong> provides digital educational content (online PYQ test series, bilingual papers, and CBT mock tests), all purchases are generally <strong>non-refundable and non-cancellable</strong> once the course or test paper has been unlocked and accessed on your student account. We encourage students to try the <strong>1st Free Paper</strong> (where available) before purchasing.
        </p>
      </section>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">2. Eligible Exceptions for Refund</h2>
        <p>A full refund or billing adjustment will be processed in the following verified cases:</p>
        <ul class="list-disc pl-5 space-y-1.5">
          <li><strong>Duplicate Payment:</strong> You were charged more than once for the same Order ID / course.</li>
          <li><strong>Failed / Debited UPI Transaction:</strong> Amount was debited from your bank/UPI app, but the order remained unfulfilled or rejected due to a technical gateway mismatch.</li>
          <li><strong>Incorrect Billing Amount:</strong> A verified overcharge compared to the displayed checkout total (including GST).</li>
        </ul>
      </section>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">3. How to Request a Refund &amp; Processing Timeline</h2>
        <p>
          To request a refund under the eligible exceptions above, please contact our support team within <strong>7 days</strong> of the transaction at <a href="tel:+917607777883" class="font-bold text-[#0A3D2E] hover:underline">+91 7607777883</a> with your:
        </p>
        <ul class="list-disc pl-5 space-y-1">
          <li>Registered Email / Mobile Number</li>
          <li><strong>Order ID</strong> (e.g., <code>PYQ-...</code>)</li>
          <li><strong>12-Digit UTR / UPI Transaction Reference</strong> and payment screenshot</li>
        </ul>
        <p>
          Once verified, approved refunds are initiated within <strong>7 working days</strong> to the original payment method / bank account.
        </p>
      </section>

      <section class="space-y-2">
        <h2 class="text-base font-extrabold text-[#0A3D2E]">4. Cancellation &amp; Dispute Resolution</h2>
        <p>
          Orders with pending UPI verification that have not yet been unlocked may be cancelled before admin approval by contacting support. Any unresolved billing disputes are subject to the jurisdiction of the <strong>Courts of Varanasi, Uttar Pradesh, India</strong>.
        </p>
      </section>

      <div class="rounded-2xl bg-slate-50 border border-slate-200 p-4 text-xs text-slate-600">
        <strong>Support Desk:</strong> Bhagirathi Enterprises, 100 Ledhupur, Ashapur, Sarnath, Varanasi - 221007, Uttar Pradesh, India &bull; Phone: <a href="tel:+917607777883" class="font-bold text-[#0A3D2E] hover:underline">+91 7607777883</a>
      </div>
    </div>
  </div>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
