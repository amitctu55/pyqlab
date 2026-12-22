<?php
declare(strict_types=1);

$pageTitle = 'Mentor Techniques, Strategies & FAQs — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';

$mentors = [];
$faqs = [];
try {
    $mentors = $pdo->query('SELECT * FROM cms_mentors WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
    $faqs = $pdo->query('SELECT * FROM faqs WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
} catch (Throwable) {}

if (empty($mentors)) {
    $mentors = [
        ['exam_label' => 'UPSC', 'initials' => 'RK', 'mentor_name' => 'Dr. Raghavendra Kulkarni', 'credentials' => '3x UPSC Interview • History & Polity', 'bio' => 'Mentored 400+ CSE Prelims qualifiers over 7 years.', 'strategy_title' => '2-Step Elimination + Chronology Anchor', 'strategy_desc' => 'Map every History & Polity PYQ onto a 3-era timeline first to eliminate anachronistic statements.'],
        ['exam_label' => 'UPPSC', 'initials' => 'AS', 'mentor_name' => 'Anjali Srivastava', 'credentials' => 'UPPSC Top Ranker • GS1 & RO/ARO', 'bio' => 'Cleared UPPSC Upper Subordinate & RO/ARO with top scores in Humanities GS.', 'strategy_title' => 'Statement Fact-Check Grid', 'strategy_desc' => 'Pair UPPSC PYQs from 2012–2026 by recurring themes and verify extreme-word traps.'],
        ['exam_label' => 'BPSC', 'initials' => 'VJ', 'mentor_name' => 'Vivek Kumar Jha', 'credentials' => 'BPSC Selected • GS & Bihar Special', 'bio' => 'Specialist in 65th–70th BPSC Prelims evolution.', 'strategy_title' => 'Bihar Trend & Static Link', 'strategy_desc' => 'Every Modern History & Geography topic in BPSC has a Bihar-specific anchor.'],
        ['exam_label' => 'UGC NET', 'initials' => 'NC', 'mentor_name' => 'Prof. Nandini Chatterjee', 'credentials' => 'UGC NET JRF (99.8%ile) • Humanities', 'bio' => 'Senior Humanities researcher & JRF mentor.', 'strategy_title' => 'Thinker–Concept–Work Matrix', 'strategy_desc' => 'Build a 1-page thinker-book-concept matrix per unit for Match-the-Following questions.'],
    ];
}
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-10">

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">1:1 STRATEGY &amp; ELIMINATION LAB</div>
      <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Mentor Techniques &amp; FAQs</h1>
      <p class="text-sm sm:text-base text-[#475569] mt-1">Actionable PYQ decoding frameworks, option elimination strategies, and personal mentorship.</p>
    </div>
    <a href="mentor_guidance.php" class="px-5 py-2.5 rounded-xl accent-bg text-white text-xs font-bold">
      Book 1:1 Mentor Session &rarr;
    </a>
  </div>

  <?php if ($cmsEnabled('show_mentors_section')): ?>
  <!-- Mentor Guidance Strategies -->
  <section id="mentors" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 lg:p-10 card-elevation">
    <div class="mb-6">
      <h2 class="text-2xl font-extrabold text-[#0F172A]">Signature Elimination Frameworks</h2>
      <p class="text-sm text-[#475569] mt-1">Learn how toppers decode recurring PYQ patterns across UPSC, UPPSC, BPSC, and UGC NET.</p>
    </div>

    <div class="grid md:grid-cols-2 gap-5">
      <?php foreach ($mentors as $m): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover">
          <div>
            <div class="flex items-center gap-3 mb-3">
              <div class="w-10 h-10 rounded-xl accent-soft-bg accent-text font-extrabold text-xs flex items-center justify-center shrink-0">
                <?= htmlspecialchars((string) ($m['initials'] ?? 'PM'), ENT_QUOTES, 'UTF-8') ?>
              </div>
              <div>
                <div class="font-extrabold text-[#0F172A] text-sm"><?= htmlspecialchars((string) ($m['mentor_name'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                <div class="text-xs text-[#475569]"><?= htmlspecialchars((string) ($m['credentials'] ?? $m['exam_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
              </div>
            </div>
            <p class="text-xs text-[#475569] mb-3 leading-relaxed"><?= htmlspecialchars((string) ($m['bio'] ?? ''), ENT_QUOTES, 'UTF-8') ?></p>
            <div class="p-3.5 rounded-xl bg-white border border-[#E2E8F0] text-xs">
              <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text"><?= htmlspecialchars((string) ($m['strategy_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-[#475569] mt-1 leading-relaxed"><?= htmlspecialchars((string) ($m['strategy_desc'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>
          <a href="mentor_guidance.php" class="mt-4 w-full py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-center text-[#0F172A] text-xs font-bold smooth-200">
            Book 1:1 <?= htmlspecialchars((string) ($m['exam_label'] ?? ''), ENT_QUOTES, 'UTF-8') ?> Mentor Session
          </a>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <?php if ($cmsEnabled('show_faqs_section')): ?>
  <!-- Searchable FAQs -->
  <section id="faqsSection" class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
      <div>
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">HELP CENTER</div>
        <h2 class="text-2xl font-extrabold text-[#0F172A] mt-1">Frequently Asked Questions</h2>
      </div>
      <input type="text" id="faqSearchInput" placeholder="Search FAQs..." oninput="filterFaqs()"
        class="w-full sm:w-64 px-3.5 py-2 rounded-xl border border-[#E2E8F0] text-xs outline-none focus:border-[#0284C7]">
    </div>
    <?php if (empty($faqs)): ?>
      <div class="rounded-2xl border border-dashed border-[#CBD5E1] p-8 text-center text-sm text-[#64748B]">
        FAQs managed in Admin &rarr; Landing Page CMS will appear here.
      </div>
    <?php else: ?>
      <div class="space-y-3" id="faqsAccordion">
        <?php foreach ($faqs as $f): ?>
          <details class="faq-item bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-4">
            <summary class="font-bold text-[#0F172A] text-sm cursor-pointer"><?= htmlspecialchars((string) $f['question_en'], ENT_QUOTES, 'UTF-8') ?></summary>
            <p class="text-xs text-[#475569] mt-2 leading-relaxed"><?= htmlspecialchars((string) $f['answer_en'], ENT_QUOTES, 'UTF-8') ?></p>
          </details>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
  <script>
    function filterFaqs() {
      const q = (document.getElementById('faqSearchInput')?.value || '').trim().toLowerCase();
      document.querySelectorAll('.faq-item').forEach(el => {
        el.classList.toggle('hidden', q !== '' && !el.textContent.toLowerCase().includes(q));
      });
    }
  </script>
  <?php endif; ?>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
