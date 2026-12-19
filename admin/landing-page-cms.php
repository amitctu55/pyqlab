<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('cms.view');
$pageTitle = 'Landing Page CMS — PYQLAB Admin';
$activeNav = 'landing-page-cms.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Landing Page CMS</h1>
    <p class="mt-0.5 text-sm text-slate-600">Customize hero copy, homepage counters, featured exams, FAQs, and contact details.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2">
    <a href="testimonials.php" class="rounded-xl bg-saffron px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-orange-600">
      Manage Testimonials &rarr;
    </a>
    <a href="../index.php" target="_blank" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-900">
      Preview Live Site &nearr;
    </a>
  </div>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12">
  <!-- Vertical Section Tabs -->
  <aside class="space-y-1.5 lg:col-span-3">
    <button type="button" data-sec="visibility" onclick="switchCmsSection('visibility')" class="cms-nav-btn w-full rounded-xl bg-navy px-4 py-2.5 text-left text-xs font-bold text-white">0. Section Visibility (On/Off)</button>
    <button type="button" data-sec="hero" onclick="switchCmsSection('hero')" class="cms-nav-btn w-full rounded-xl bg-white px-4 py-2.5 text-left text-xs font-bold text-slate-600 ring-1 ring-slate-200">1. Hero Section</button>
    <button type="button" data-sec="stats" onclick="switchCmsSection('stats')" class="cms-nav-btn w-full rounded-xl bg-white px-4 py-2.5 text-left text-xs font-bold text-slate-600 ring-1 ring-slate-200">2. Key Stats / Counters</button>
    <button type="button" data-sec="exams" onclick="switchCmsSection('exams')" class="cms-nav-btn w-full rounded-xl bg-white px-4 py-2.5 text-left text-xs font-bold text-slate-600 ring-1 ring-slate-200">3. Featured Exams</button>
    <button type="button" data-sec="faqs" onclick="switchCmsSection('faqs')" class="cms-nav-btn w-full rounded-xl bg-white px-4 py-2.5 text-left text-xs font-bold text-slate-600 ring-1 ring-slate-200">4. FAQs Manager</button>
    <button type="button" data-sec="footer" onclick="switchCmsSection('footer')" class="cms-nav-btn w-full rounded-xl bg-white px-4 py-2.5 text-left text-xs font-bold text-slate-600 ring-1 ring-slate-200">5. Footer &amp; Contact Info</button>
  </aside>

  <!-- Section Panels -->
  <div id="cms-editor-root" data-lock-container="true" data-lock-label="✎ Edit Landing Page CMS" class="space-y-6 lg:col-span-9">
    <!-- 0. Section Visibility -->
    <section id="sec-visibility" class="cms-panel rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
        <div>
          <h2 class="text-base font-extrabold text-navy">Landing Page Section Visibility</h2>
          <p class="text-xs text-slate-500">Enable or disable any section or header widget on the public landing page.</p>
        </div>
        <div class="flex gap-2 text-xs">
          <button type="button" onclick="toggleAllVisibility(true)" class="rounded-lg bg-emerald-50 px-3 py-1.5 font-bold text-navy hover:bg-emerald-100">Enable All</button>
          <button type="button" onclick="toggleAllVisibility(false)" class="rounded-lg bg-slate-100 px-3 py-1.5 font-bold text-slate-600 hover:bg-slate-200">Disable All</button>
        </div>
      </div>
      <div id="visibility-grid" class="grid grid-cols-1 gap-3 text-xs sm:grid-cols-2"></div>
    </section>

    <!-- 1. Hero Section -->
    <section id="sec-hero" class="cms-panel hidden rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <h2 class="mb-4 text-base font-extrabold text-navy">Hero Section</h2>
      <div class="grid grid-cols-1 gap-4 text-xs sm:grid-cols-2">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Headline (EN)</label>
          <input data-cms-key="hero_title_en" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="Master Competitive PYQs with AI Precision" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Headline (HI)</label>
          <input data-cms-key="hero_title_hi" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="पिछले वर्षों के प्रश्नों का सटीक अभ्यास" />
        </div>
        <div class="sm:col-span-2">
          <label class="mb-1 block font-bold text-slate-700">Subheadline</label>
          <textarea data-cms-key="hero_subtitle" rows="2" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm"></textarea>
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Primary CTA Text</label>
          <input data-cms-key="hero_cta_text" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="Start Free Mock Test" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Primary CTA Link</label>
          <input data-cms-key="hero_cta_link" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="exam-simulator.php" />
        </div>
        <div class="sm:col-span-2">
          <label class="mb-1 block font-bold text-slate-700">Hero Image / Banner URL</label>
          <input data-cms-key="hero_banner_url" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="assets/images/pyqlab-logo.png" />
        </div>
      </div>
    </section>

    <!-- 2. Key Stats / Counters -->
    <section id="sec-stats" class="cms-panel hidden rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <h2 class="mb-4 text-base font-extrabold text-navy">Key Stats / Counters</h2>
      <div class="grid grid-cols-1 gap-4 text-xs sm:grid-cols-2">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Total PYQs Counter</label>
          <input data-cms-key="stat_total_pyqs" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-bold" placeholder="25,000+" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Active Aspirants Counter</label>
          <input data-cms-key="stat_active_aspirants" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-bold" placeholder="1,20,000+" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Mock Tests Counter</label>
          <input data-cms-key="stat_mock_tests" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-bold" placeholder="450+" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Success Stories Counter</label>
          <input data-cms-key="stat_success_stories" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm font-bold" placeholder="850+" />
        </div>
      </div>
    </section>

    <!-- 3. Featured Exams -->
    <section id="sec-exams" class="cms-panel hidden rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <h2 class="mb-2 text-base font-extrabold text-navy">Featured Exams &amp; Courses</h2>
      <p class="mb-4 text-xs text-slate-500">Toggle which exams are highlighted on the public landing page.</p>
      <div id="featured-exams-list" class="grid grid-cols-1 gap-3 sm:grid-cols-2"></div>
      <input type="hidden" data-cms-key="featured_exam_codes" id="featured-exam-codes-input" class="cms-input" />
    </section>

    <!-- 4. FAQs Manager -->
    <section id="sec-faqs" class="cms-panel hidden rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <h2 class="mb-4 text-base font-extrabold text-navy">FAQs Manager</h2>
      <form id="faq-form" class="mb-5 space-y-3 rounded-xl border border-slate-200 bg-slate-50/70 p-4 text-xs">
        <input type="hidden" id="faq-id" value="0" />
        <input id="faq-q" required placeholder="Question (EN) *" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm" />
        <textarea id="faq-a" required rows="2" placeholder="Answer (EN) *" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm"></textarea>
        <div class="flex justify-end gap-2">
          <button type="button" onclick="resetFaqForm()" class="rounded-lg border border-slate-200 bg-white px-3 py-1.5 font-bold text-slate-600">Reset</button>
          <button type="submit" class="rounded-lg bg-saffron px-4 py-1.5 font-bold text-white">Save FAQ</button>
        </div>
      </form>
      <div id="faqs-list" class="space-y-2.5"></div>
    </section>

    <!-- 5. Footer & Contact Info -->
    <section id="sec-footer" class="cms-panel hidden rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-sm">
      <h2 class="mb-4 text-base font-extrabold text-navy">Footer &amp; Contact Info</h2>
      <div class="grid grid-cols-1 gap-4 text-xs sm:grid-cols-2">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Support Email</label>
          <input data-cms-key="contact_email" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="support@pyqlab.in" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Support Phone</label>
          <input data-cms-key="contact_phone" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="+91 98XXXXXXXX" />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">WhatsApp Link</label>
          <input data-cms-key="whatsapp_url" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="https://wa.me/..." />
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Telegram / Social URL</label>
          <input data-cms-key="telegram_url" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="https://t.me/pyqlab" />
        </div>
        <div class="sm:col-span-2">
          <label class="mb-1 block font-bold text-slate-700">Announcement Bar Text</label>
          <input data-cms-key="announcement_bar" class="cms-input w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" placeholder="New UPSC Prelims 2025 Mock Series Live Now!" />
        </div>
      </div>
    </section>
  </div>
</div>

<!-- Sticky Save Bar -->
<div id="cms-save-bar" class="sticky bottom-4 z-30 mt-6 flex items-center justify-between rounded-2xl border border-emerald-800 bg-navy px-5 py-3 text-xs text-white shadow-xl">
  <span id="cms-dirty-label" class="font-semibold">All CMS settings synced.</span>
  <button type="button" data-lock-save="true" onclick="saveCmsSettings()" class="rounded-xl bg-saffron px-5 py-2 font-bold text-white hover:bg-orange-600">
    Save Changes
  </button>
</div>

<script>
const VISIBILITY_SECTIONS = [
  ['show_hero_section', 'Hero Section & Key Metrics', 'Top hero banner, headline, and stat counters'],
  ['show_about_section', 'About & 4-Step Workflow', 'About PYQLAB and 4-step preparation showcase'],
  ['show_courses_section', 'Courses & Sub-Courses', 'Exam filterable sub-courses catalog'],
  ['show_pass_plans_section', 'PYQLAB Pass Plans', 'Subscription pass plans pricing cards'],
  ['show_mentors_section', 'Mentor Guidance', 'Mentor cards and mentorship CTA'],
  ['show_achievements_section', 'Achievements / Milestones', 'Key milestone stat cards'],
  ['show_achievers_section', 'Our Achievers / Toppers', 'Topper cards and achiever stories'],
  ['show_testimonials_section', 'Testimonials Section', 'Selected Officers & Student reviews showcase'],
  ['show_gallery_section', 'Photo Gallery', 'Events & seminars photo showcase'],
  ['show_faqs_section', 'FAQs Section', 'Frequently Asked Questions accordion'],
  ['show_footer_section', 'Footer & Contact Us', 'Site footer, links, and contact details'],
  ['show_header_search', 'Header Search Bar', 'Global search input in the top navbar'],
  ['show_header_theme', 'Header Theme Switcher', 'Color theme swatches in the top navbar'],
];

let cmsState = { settings: {}, exams: [], faqs: [], dirty: false };

function isCmsChecked(raw) {
  if (raw === undefined || raw === null) return true;
  return !['0', 'false', 'off', 'no', ''].includes(String(raw).trim().toLowerCase());
}

function renderVisibilityToggles() {
  document.getElementById('visibility-grid').innerHTML = VISIBILITY_SECTIONS.map(([key, label, desc]) => {
    const checked = isCmsChecked(cmsState.settings[key]);
    return `
      <label class="flex cursor-pointer items-center justify-between gap-3 rounded-xl border border-slate-200 bg-slate-50/50 p-3.5 hover:border-emerald-700/30">
        <div>
          <div class="font-extrabold text-navy">${escapeHtml(label)}</div>
          <div class="text-[11px] text-slate-500">${escapeHtml(desc)}</div>
        </div>
        <input type="checkbox" data-cms-toggle="${key}" ${checked ? 'checked' : ''} onchange="cmsState.settings['${key}'] = this.checked ? '1' : '0'; markCmsDirty()"
          class="cms-toggle h-5 w-5 rounded border-slate-300 text-navy focus:ring-navy" />
      </label>`;
  }).join('');
}

function toggleAllVisibility(enabled) {
  document.querySelectorAll('.cms-toggle').forEach(cb => {
    cb.checked = !!enabled;
    cmsState.settings[cb.dataset.cmsToggle] = enabled ? '1' : '0';
  });
  markCmsDirty();
}

function markCmsDirty() {
  cmsState.dirty = true;
  document.getElementById('cms-dirty-label').textContent = 'You have unsaved CMS changes.';
}

function switchCmsSection(sec) {
  document.querySelectorAll('.cms-panel').forEach(el => el.classList.add('hidden'));
  document.getElementById(`sec-${sec}`).classList.remove('hidden');
  document.querySelectorAll('.cms-nav-btn').forEach(btn => {
    const active = btn.dataset.sec === sec;
    btn.className = active
      ? 'cms-nav-btn w-full rounded-xl bg-navy px-4 py-2.5 text-left text-xs font-bold text-white'
      : 'cms-nav-btn w-full rounded-xl bg-white px-4 py-2.5 text-left text-xs font-bold text-slate-600 ring-1 ring-slate-200';
  });
}

async function loadCms() {
  const [cmsRes, taxRes, showRes] = await Promise.all([
    adminFetch('cms'),
    adminFetch('taxonomy'),
    adminFetch('showcase'),
  ]);

  cmsState.settings = {};
  (cmsRes.settings || []).forEach(r => { cmsState.settings[r.setting_key] = r.setting_value; });
  cmsState.exams = taxRes.exams || [];
  cmsState.faqs = showRes.faqs || [];

  document.querySelectorAll('.cms-input').forEach(inp => {
    const key = inp.dataset.cmsKey;
    if (cmsState.settings[key] !== undefined) {
      inp.value = cmsState.settings[key] || '';
    }
    inp.addEventListener('input', () => {
      cmsState.dirty = true;
      document.getElementById('cms-dirty-label').textContent = 'You have unsaved CMS changes.';
    });
  });

  renderVisibilityToggles();
  renderFeaturedExams();
  renderFaqs();
  if (window.EditLock) window.EditLock.lock(document.getElementById('cms-editor-root'));
}

function renderFeaturedExams() {
  const selected = new Set((document.getElementById('featured-exam-codes-input').value || 'UPSC,UPPSC,BPSC,UGC_NET').split(',').map(s => s.trim()).filter(Boolean));
  document.getElementById('featured-exams-list').innerHTML = cmsState.exams.map(e => `
    <label class="flex cursor-pointer items-center justify-between rounded-xl border border-slate-200 bg-slate-50/50 px-4 py-3 text-xs">
      <div>
        <div class="font-extrabold text-navy">${escapeHtml(e.name)}</div>
        <div class="text-[11px] text-slate-500">${escapeHtml(e.code)}</div>
      </div>
      <input type="checkbox" value="${escapeHtml(e.code)}" ${selected.has(e.code) ? 'checked' : ''} onchange="syncFeaturedExams()" class="feat-exam-cb h-4 w-4 rounded border-slate-300 text-navy" />
    </label>
  `).join('');
}

function syncFeaturedExams() {
  const codes = Array.from(document.querySelectorAll('.feat-exam-cb:checked')).map(cb => cb.value);
  document.getElementById('featured-exam-codes-input').value = codes.join(',');
  cmsState.dirty = true;
  document.getElementById('cms-dirty-label').textContent = 'You have unsaved CMS changes.';
}

async function saveCmsSettings() {
  const settings = {};
  document.querySelectorAll('.cms-input').forEach(inp => {
    settings[inp.dataset.cmsKey] = inp.value;
  });
  VISIBILITY_SECTIONS.forEach(([key]) => {
    const cb = document.querySelector(`[data-cms-toggle="${key}"]`);
    const enabled = cb ? cb.checked : isCmsChecked(cmsState.settings[key]);
    settings[key] = enabled ? '1' : '0';
  });
  try {
    await adminFetch('cms/save', { method: 'POST', body: JSON.stringify({ settings }) });
    cmsState.settings = { ...cmsState.settings, ...settings };
    renderVisibilityToggles();
    cmsState.dirty = false;
    document.getElementById('cms-dirty-label').textContent = 'All CMS settings saved.';
    if (window.EditLock) window.EditLock.lock(document.getElementById('cms-editor-root'));
    showToast('Landing Page CMS saved!');
  } catch (err) { showToast(err.message, true); }
}

function renderFaqs() {
  const list = document.getElementById('faqs-list');
  if (!cmsState.faqs.length) {
    list.innerHTML = '<div class="py-6 text-center text-xs text-slate-400">No FAQs added yet.</div>';
    return;
  }
  list.innerHTML = cmsState.faqs.map(f => `
    <div class="flex items-start justify-between gap-3 rounded-xl border border-slate-200 p-3.5 text-xs">
      <div>
        <div class="font-extrabold text-navy">${escapeHtml(f.question_en)}</div>
        <div class="mt-1 text-slate-600">${escapeHtml(f.answer_en)}</div>
      </div>
      <div class="flex shrink-0 gap-1.5">
        <button type="button" onclick="editFaq(${Number(f.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 font-bold text-navy">Edit</button>
        <button type="button" onclick="deleteFaq(${Number(f.id)})" class="rounded-lg bg-red-50 px-2.5 py-1 font-bold text-red-600">Delete</button>
      </div>
    </div>
  `).join('');
}

function editFaq(id) {
  const f = cmsState.faqs.find(x => Number(x.id) === Number(id));
  if (!f) return;
  document.getElementById('faq-id').value = f.id;
  document.getElementById('faq-q').value = f.question_en;
  document.getElementById('faq-a').value = f.answer_en;
}

function resetFaqForm() {
  document.getElementById('faq-id').value = 0;
  document.getElementById('faq-q').value = '';
  document.getElementById('faq-a').value = '';
}

document.getElementById('faq-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  await adminFetch('faqs/save', {
    method: 'POST',
    body: JSON.stringify({
      id: Number(document.getElementById('faq-id').value || 0),
      question_en: document.getElementById('faq-q').value.trim(),
      answer_en: document.getElementById('faq-a').value.trim(),
    }),
  });
  resetFaqForm();
  showToast('FAQ saved');
  await loadCms();
});

async function deleteFaq(id) {
  await adminFetch('faqs/delete', { method: 'POST', body: JSON.stringify({ id }) });
  showToast('FAQ deleted');
  await loadCms();
}

document.addEventListener('DOMContentLoaded', loadCms);
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
