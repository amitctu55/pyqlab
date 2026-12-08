<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Landing Page CMS — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="cmsPageRoot" class="space-y-8">
  <!-- Header -->
  <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
    <div>
      <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-900/10 text-emerald-900 text-xs font-bold mb-2">
        <span class="w-2 h-2 rounded-full bg-orange-500"></span> Live Zero-Reload CMS
      </div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-[#064E3B] tracking-tight">Landing Page CMS, Mentors &amp; FAQs</h1>
      <p class="text-sm text-slate-600 mt-1">Edit any setting, mentor profile, or FAQ individually with instant database updates and zero page reloads.</p>
    </div>
    <a href="../index.php" target="_blank" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-[#064E3B] hover:bg-emerald-900 text-white text-xs font-bold shadow-sm transition">
      <span>Preview Live Homepage</span>
      <span aria-hidden="true">↗</span>
    </a>
  </div>

  <!-- SECTION 1: SITE & CONTACT SETTINGS -->
  <section class="bg-white rounded-2xl border border-[#E2E8F0] shadow-sm overflow-hidden">
    <div class="px-6 py-4 bg-[#064E3B] text-white flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold tracking-wide">1. Site, Hero &amp; Gateway Settings</h2>
        <p class="text-xs text-emerald-100/80">Each setting saves independently. Modified cards highlight in amber until saved.</p>
      </div>
      <span class="px-2.5 py-1 rounded-full bg-amber-400/20 text-amber-200 text-[11px] font-bold">9 Core Keys</span>
    </div>
    <div id="settingsGrid" class="p-6 grid md:grid-cols-2 gap-4 bg-[#F8FAFC]">
      <div class="col-span-full py-10 text-center text-sm text-slate-500">Loading CMS settings...</div>
    </div>
  </section>

  <!-- SECTION 2: MENTOR GUIDANCE PROFILES -->
  <section class="bg-white rounded-2xl border border-[#E2E8F0] shadow-sm overflow-hidden">
    <div class="px-6 py-4 bg-[#064E3B] text-white flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold tracking-wide">2. Mentor Guidance Profiles</h2>
        <p class="text-xs text-emerald-100/80">Manage individual exam mentor cards shown on the public homepage.</p>
      </div>
      <button type="button" id="openAddMentorBtn" class="px-3.5 py-2 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold shadow-sm transition">
        + Add New Mentor
      </button>
    </div>

    <!-- Collapsible Add Mentor Drawer -->
    <div id="addMentorBox" class="hidden border-b border-slate-200 bg-orange-50/50 p-6">
      <div class="flex items-center justify-between mb-3">
        <h3 class="text-sm font-extrabold text-[#064E3B]">Add New Mentor Profile</h3>
        <button type="button" id="closeAddMentorBtn" class="text-xs font-bold text-slate-500 hover:text-slate-800">Cancel ✕</button>
      </div>
      <form id="addMentorForm" class="grid md:grid-cols-2 gap-3 text-sm">
        <input id="nmExam" required placeholder="Exam Category (e.g. UPSC, RAS)" class="border border-slate-300 rounded-lg px-3 py-2 bg-white">
        <input id="nmName" required placeholder="Mentor Name (e.g. Dr. Raghavendra Kulkarni)" class="border border-slate-300 rounded-lg px-3 py-2 bg-white">
        <input id="nmCreds" placeholder="Credentials / Subtitle" class="md:col-span-2 border border-slate-300 rounded-lg px-3 py-2 bg-white">
        <textarea id="nmBio" rows="2" placeholder="Bio / Experience Summary" class="md:col-span-2 border border-slate-300 rounded-lg px-3 py-2 bg-white"></textarea>
        <input id="nmStratTitle" placeholder="Signature Strategy Title" class="md:col-span-2 border border-slate-300 rounded-lg px-3 py-2 bg-white">
        <textarea id="nmStratDesc" rows="2" placeholder="Strategy Description" class="md:col-span-2 border border-slate-300 rounded-lg px-3 py-2 bg-white"></textarea>
        <div class="md:col-span-2 flex justify-end">
          <button type="submit" id="nmSubmitBtn" class="px-5 py-2.5 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold shadow-sm transition">
            Create Mentor Card
          </button>
        </div>
      </form>
    </div>

    <div id="mentorsGrid" class="p-6 grid md:grid-cols-2 gap-5 bg-[#F8FAFC]">
      <div class="col-span-full py-10 text-center text-sm text-slate-500">Loading mentor profiles...</div>
    </div>
  </section>

  <!-- SECTION 3: FAQ ACCORDION MANAGER -->
  <section class="bg-white rounded-2xl border border-[#E2E8F0] shadow-sm overflow-hidden">
    <div class="px-6 py-4 bg-[#064E3B] text-white flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-bold tracking-wide">3. FAQ Accordion Manager</h2>
        <p class="text-xs text-emerald-100/80">Add, inline-edit, reorder, toggle visibility, or delete individual FAQs without refreshing.</p>
      </div>
      <span id="faqCountBadge" class="px-2.5 py-1 rounded-full bg-white/15 text-white text-[11px] font-bold">0 FAQs</span>
    </div>

    <div class="p-6 grid lg:grid-cols-12 gap-6 bg-[#F8FAFC]">
      <!-- Quick Add Card -->
      <div class="lg:col-span-4">
        <form id="faqAddForm" class="bg-white rounded-xl border border-[#E2E8F0] p-5 space-y-3 shadow-sm sticky top-4">
          <div class="flex items-center justify-between">
            <h3 class="text-sm font-extrabold text-[#064E3B]">Quick Add FAQ</h3>
            <button type="button" id="toggleAddFaqHi" class="text-[11px] font-bold text-[#F97316] hover:underline">+ Hindi Fields</button>
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Question (EN) *</label>
            <input id="fqQuestionEn" required class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:border-[#064E3B] focus:outline-none" placeholder="e.g., Are bilingual Hindi + English PYQs included?">
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Answer (EN) *</label>
            <textarea id="fqAnswerEn" required rows="3" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:border-[#064E3B] focus:outline-none" placeholder="Write a clear, concise answer..."></textarea>
          </div>
          <div id="addFaqHiWrap" class="hidden space-y-3 pt-2 border-t border-slate-100">
            <div>
              <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Question (HI)</label>
              <input id="fqQuestionHi" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" placeholder="प्रश्न (हिंदी में)...">
            </div>
            <div>
              <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Answer (HI)</label>
              <textarea id="fqAnswerHi" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm" placeholder="उत्तर (हिंदी में)..."></textarea>
            </div>
          </div>
          <button type="submit" id="fqAddBtn" class="w-full py-2.5 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold shadow-sm transition">
            + Add FAQ
          </button>
        </form>
      </div>

      <!-- Individual FAQ Cards -->
      <div id="faqsList" class="lg:col-span-8 space-y-3">
        <div class="py-10 text-center text-sm text-slate-500">Loading FAQs...</div>
      </div>
    </div>
  </section>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
(() => {
  const API_BASE = '../api/cms_api.php';
  const state = {
    settings: [],
    mentors: [],
    faqs: [],
    heroLang: { hero_headline: 'en', hero_subheadline: 'en' }
  };

  async function cmsFetch(action, options = {}) {
    const headers = {
      'Content-Type': 'application/json',
      'X-CSRF-Token': CSRF_TOKEN,
      ...(options.headers || {})
    };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;

    const res = await fetch(`${API_BASE}?action=${encodeURIComponent(action)}`, {
      method: options.method || 'GET',
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
    });
    const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
    if (!res.ok || data.success === false) {
      if (res.status === 401) { Auth.clear(); window.location.href = 'login.php'; }
      throw new Error(data.error || `Request failed (${res.status})`);
    }
    return data;
  }

  function setCardDirty(card, isDirty) {
    if (!card) return;
    card.classList.toggle('border-amber-400', isDirty);
    card.classList.toggle('ring-2', isDirty);
    card.classList.toggle('ring-amber-200/70', isDirty);
    card.classList.toggle('border-[#E2E8F0]', !isDirty);

    const saveBtn = card.querySelector('[data-save-btn]');
    const resetBtn = card.querySelector('[data-reset-btn]');
    const badge = card.querySelector('[data-dirty-badge]');
    if (saveBtn) saveBtn.disabled = !isDirty;
    if (resetBtn) resetBtn.classList.toggle('hidden', !isDirty);
    if (badge) badge.classList.toggle('hidden', !isDirty);
  }

  function flashButtonSaved(btn, originalLabel) {
    if (!btn) return;
    btn.disabled = true;
    btn.dataset.origBg = btn.className;
    btn.className = 'px-3.5 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-bold transition';
    btn.textContent = '✓ Saved';
    setTimeout(() => {
      btn.className = btn.dataset.origBg;
      btn.textContent = originalLabel;
      btn.disabled = true;
    }, 2000);
  }

  function setButtonLoading(btn, isLoading, originalLabel) {
    if (!btn) return;
    if (isLoading) {
      btn.disabled = true;
      btn.innerHTML = `<span class="inline-block w-3 h-3 border-2 border-white/40 border-t-white rounded-full animate-spin mr-1.5 align-middle"></span>Saving...`;
    } else {
      btn.textContent = originalLabel;
    }
  }

  const SETTING_META = {
    contact_email: { label: 'CONTACT_EMAIL', type: 'email', placeholder: 'support@pyqlab.in', hint: 'Public support & footer email' },
    contact_phone: { label: 'CONTACT_PHONE', type: 'tel', placeholder: '+91 98765 43210', hint: 'Helpline / WhatsApp contact number' },
    website_url: { label: 'WEBSITE_URL', type: 'url', placeholder: 'https://pyqlab.in', hint: 'Canonical site URL' },
    site_name: { label: 'SITE_NAME', type: 'text', placeholder: 'PYQLAB', hint: 'Brand title displayed in headers & SEO' },
    hero_headline: { label: 'HERO_HEADLINE', type: 'bilingual_textarea', placeholder: 'Main hero headline...', hint: 'Supports EN & optional HI toggle', full: true },
    hero_subheadline: { label: 'HERO_SUBHEADLINE', type: 'bilingual_textarea', placeholder: 'Hero subtitle description...', hint: 'Supports EN & optional HI toggle', full: true },
    announcement_banner: { label: 'ANNOUNCEMENT_BANNER', type: 'banner', placeholder: 'New: UGC NET June 2025...', hint: 'Top ribbon notice with instant visibility toggle', full: true },
    razorpay_key_id: { label: 'RAZORPAY_KEY_ID', type: 'text', placeholder: 'rzp_test_pyqlab2026', hint: 'Razorpay public checkout key' },
    razorpay_mode: { label: 'RAZORPAY_MODE', type: 'mode_select', hint: 'Switch between Test sandbox & Live production' }
  };

  function renderSettings() {
    const grid = document.getElementById('settingsGrid');
    grid.innerHTML = state.settings.map(s => {
      const k = s.setting_key;
      const meta = SETTING_META[k] || { label: s.display_key, type: 'text', placeholder: '', hint: '' };
      const spanClass = meta.full ? 'md:col-span-2' : '';
      const activeLang = state.heroLang[k] || 'en';

      let controlHtml = '';
      if (meta.type === 'bilingual_textarea') {
        controlHtml = `
          <div class="flex items-center justify-between mb-1.5">
            <div class="inline-flex rounded-lg bg-slate-100 p-0.5 text-[11px] font-bold">
              <button type="button" data-action="switch-lang" data-key="${escapeHtml(k)}" data-lang="en" class="px-2.5 py-1 rounded-md ${activeLang === 'en' ? 'bg-white text-[#064E3B] shadow-sm' : 'text-slate-500'}">English</button>
              <button type="button" data-action="switch-lang" data-key="${escapeHtml(k)}" data-lang="hi" class="px-2.5 py-1 rounded-md ${activeLang === 'hi' ? 'bg-white text-[#064E3B] shadow-sm' : 'text-slate-500'}">Hindi (हिंदी)</button>
            </div>
          </div>
          <textarea data-field="value_en" rows="2" class="${activeLang === 'en' ? '' : 'hidden '}w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:border-[#064E3B] focus:outline-none" placeholder="${escapeHtml(meta.placeholder)}">${escapeHtml(s.setting_value)}</textarea>
          <textarea data-field="value_hi" rows="2" class="${activeLang === 'hi' ? '' : 'hidden '}w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:border-[#064E3B] focus:outline-none" placeholder="हिंदी अनुवाद (वैकल्पिक)...">${escapeHtml(s.setting_value_hi || '')}</textarea>
        `;
      } else if (meta.type === 'mode_select') {
        const isLive = s.setting_value === 'live';
        controlHtml = `
          <div class="flex items-center gap-3">
            <select data-field="value_en" class="flex-1 border border-slate-300 rounded-lg px-3 py-2 text-sm font-semibold bg-white focus:border-[#064E3B] focus:outline-none">
              <option value="test" ${!isLive ? 'selected' : ''}>test (Sandbox)</option>
              <option value="live" ${isLive ? 'selected' : ''}>live (Production)</option>
            </select>
            <span data-mode-badge class="px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase ${isLive ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">
              ${isLive ? 'LIVE' : 'TEST'}
            </span>
          </div>
        `;
      } else {
        const inputType = (meta.type === 'banner') ? 'text' : meta.type;
        controlHtml = `
          <input type="${inputType}" data-field="value_en" value="${escapeHtml(s.setting_value)}" placeholder="${escapeHtml(meta.placeholder)}" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-sm focus:border-[#064E3B] focus:outline-none">
        `;
      }

      const bannerToggle = (k === 'announcement_banner') ? `
        <label class="inline-flex items-center gap-2 cursor-pointer select-none">
          <input type="checkbox" data-action="toggle-setting" data-key="${escapeHtml(k)}" ${Number(s.is_active) ? 'checked' : ''} class="sr-only peer">
          <div class="w-9 h-5 bg-slate-200 rounded-full peer peer-checked:bg-emerald-600 relative transition after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
          <span data-toggle-label class="text-[11px] font-bold ${Number(s.is_active) ? 'text-emerald-700' : 'text-slate-400'}">${Number(s.is_active) ? 'Active' : 'Hidden'}</span>
        </label>
      ` : '';

      return `
        <div class="${spanClass} bg-white rounded-xl border border-[#E2E8F0] p-4 shadow-sm transition-colors" data-setting-card data-key="${escapeHtml(k)}">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
            <div>
              <span class="text-xs font-extrabold tracking-wider text-[#064E3B]">${escapeHtml(meta.label)}</span>
              <span data-dirty-badge class="hidden ml-2 px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Unsaved</span>
              <div class="text-[11px] text-slate-400">${escapeHtml(meta.hint)}</div>
            </div>
            ${bannerToggle}
          </div>
          ${controlHtml}
          <div class="flex items-center justify-end gap-2 mt-3">
            <button type="button" data-reset-btn data-action="reset-setting" data-key="${escapeHtml(k)}" class="hidden px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-xs font-bold">Reset</button>
            <button type="button" data-save-btn data-action="save-setting" data-key="${escapeHtml(k)}" disabled class="px-3.5 py-1.5 rounded-lg bg-[#F97316] hover:bg-orange-600 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold transition">Save</button>
          </div>
        </div>
      `;
    }).join('');
  }

  function renderMentors() {
    const grid = document.getElementById('mentorsGrid');
    if (!state.mentors.length) {
      grid.innerHTML = '<div class="col-span-full py-8 text-center text-sm text-slate-500">No mentor profiles yet. Click "+ Add New Mentor" to create one.</div>';
      return;
    }
    grid.innerHTML = state.mentors.map(m => `
      <div class="bg-white rounded-xl border border-[#E2E8F0] p-5 shadow-sm flex flex-col justify-between transition-colors" data-mentor-card data-id="${m.id}">
        <div class="space-y-3">
          <div class="flex items-center justify-between gap-3 pb-3 border-b border-slate-100">
            <div class="flex items-center gap-2.5">
              <div class="w-9 h-9 rounded-lg bg-[#064E3B] text-amber-300 font-extrabold text-xs flex items-center justify-center">${escapeHtml(m.initials || 'PM')}</div>
              <div>
                <div class="text-sm font-extrabold text-[#064E3B]">${escapeHtml(m.exam_label)} Mentor</div>
                <span data-dirty-badge class="hidden px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Unsaved Changes</span>
              </div>
            </div>
            <label class="inline-flex items-center gap-2 cursor-pointer select-none">
              <input type="checkbox" data-action="toggle-mentor" data-id="${m.id}" ${Number(m.is_active) ? 'checked' : ''} class="sr-only peer">
              <div class="w-9 h-5 bg-slate-200 rounded-full peer peer-checked:bg-emerald-600 relative transition after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-4 after:w-4 after:transition-all peer-checked:after:translate-x-4"></div>
              <span data-toggle-label class="text-[11px] font-bold ${Number(m.is_active) ? 'text-emerald-700' : 'text-slate-400'}">${Number(m.is_active) ? 'Show on Homepage' : 'Hidden'}</span>
            </label>
          </div>

          <div class="grid sm:grid-cols-2 gap-2.5 text-xs">
            <div>
              <label class="block font-bold text-slate-500 mb-1">Exam Category</label>
              <input data-m="exam_label" value="${escapeHtml(m.exam_label)}" class="w-full border border-slate-300 rounded-lg px-2.5 py-2 font-semibold">
            </div>
            <div>
              <label class="block font-bold text-slate-500 mb-1">Mentor Name</label>
              <input data-m="mentor_name" value="${escapeHtml(m.mentor_name)}" class="w-full border border-slate-300 rounded-lg px-2.5 py-2">
            </div>
          </div>
          <div class="text-xs">
            <label class="block font-bold text-slate-500 mb-1">Credentials / Subtitle</label>
            <input data-m="credentials" value="${escapeHtml(m.credentials)}" class="w-full border border-slate-300 rounded-lg px-2.5 py-2">
          </div>
          <div class="text-xs">
            <label class="block font-bold text-slate-500 mb-1">Bio / Experience Summary</label>
            <textarea data-m="bio" rows="2" class="w-full border border-slate-300 rounded-lg px-2.5 py-2">${escapeHtml(m.bio)}</textarea>
          </div>
          <div class="text-xs">
            <label class="block font-bold text-slate-500 mb-1">Signature Strategy Title</label>
            <input data-m="strategy_title" value="${escapeHtml(m.strategy_title)}" class="w-full border border-slate-300 rounded-lg px-2.5 py-2">
          </div>
          <div class="text-xs">
            <label class="block font-bold text-slate-500 mb-1">Strategy Description</label>
            <textarea data-m="strategy_desc" rows="2" class="w-full border border-slate-300 rounded-lg px-2.5 py-2">${escapeHtml(m.strategy_desc)}</textarea>
          </div>
        </div>

        <div class="flex items-center justify-end gap-2 pt-4 mt-4 border-t border-slate-100">
          <button type="button" data-reset-btn data-action="revert-mentor" data-id="${m.id}" class="hidden px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-xs font-bold">Revert</button>
          <button type="button" data-save-btn data-action="save-mentor" data-id="${m.id}" disabled class="px-4 py-1.5 rounded-lg bg-[#F97316] hover:bg-orange-600 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold transition">Save Mentor</button>
        </div>
      </div>
    `).join('');
  }

  function renderFaqs() {
    const list = document.getElementById('faqsList');
    document.getElementById('faqCountBadge').textContent = `${state.faqs.length} FAQ${state.faqs.length === 1 ? '' : 's'}`;
    if (!state.faqs.length) {
      list.innerHTML = '<div class="bg-white rounded-xl border border-[#E2E8F0] p-8 text-center text-sm text-slate-500">No FAQs added yet. Use the Quick Add card on the left.</div>';
      return;
    }

    list.innerHTML = state.faqs.map((f, idx) => `
      <div class="bg-white rounded-xl border border-[#E2E8F0] p-4 shadow-sm transition-colors" data-faq-card data-id="${f.id}">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
          <div class="flex items-center gap-2">
            <span class="px-2 py-0.5 rounded bg-emerald-900/10 text-[#064E3B] text-[11px] font-extrabold">#${f.id}</span>
            <span data-dirty-badge class="hidden px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[10px] font-bold">Unsaved</span>
          </div>
          <div class="flex items-center gap-2">
            <button type="button" data-action="move-faq" data-dir="up" data-id="${f.id}" ${idx === 0 ? 'disabled' : ''} title="Move Up" class="px-2 py-1 rounded border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-30">↑</button>
            <button type="button" data-action="move-faq" data-dir="down" data-id="${f.id}" ${idx === state.faqs.length - 1 ? 'disabled' : ''} title="Move Down" class="px-2 py-1 rounded border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 disabled:opacity-30">↓</button>
            <label class="inline-flex items-center gap-1.5 cursor-pointer select-none ml-1">
              <input type="checkbox" data-action="toggle-faq" data-id="${f.id}" ${Number(f.is_visible) ? 'checked' : ''} class="sr-only peer">
              <div class="w-8 h-4 bg-slate-200 rounded-full peer peer-checked:bg-emerald-600 relative transition after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:bg-white after:rounded-full after:h-3 after:w-3 after:transition-all peer-checked:after:translate-x-4"></div>
              <span data-toggle-label class="text-[11px] font-bold ${Number(f.is_visible) ? 'text-emerald-700' : 'text-slate-400'}">${Number(f.is_visible) ? 'Active' : 'Hidden'}</span>
            </label>
          </div>
        </div>

        <div class="space-y-2 text-xs">
          <input data-f="question_en" value="${escapeHtml(f.question_en)}" class="w-full border border-slate-300 rounded-lg px-3 py-2 font-bold text-[#064E3B]" placeholder="Question (EN)">
          <textarea data-f="answer_en" rows="2" class="w-full border border-slate-300 rounded-lg px-3 py-2 text-slate-700" placeholder="Answer (EN)">${escapeHtml(f.answer_en)}</textarea>
          ${(f.question_hi || f.answer_hi) ? `
            <div class="grid sm:grid-cols-2 gap-2 pt-1">
              <input data-f="question_hi" value="${escapeHtml(f.question_hi || '')}" class="border border-slate-200 rounded-lg px-2.5 py-1.5" placeholder="Question (HI)">
              <input data-f="answer_hi" value="${escapeHtml(f.answer_hi || '')}" class="border border-slate-200 rounded-lg px-2.5 py-1.5" placeholder="Answer (HI)">
            </div>
          ` : ''}
        </div>

        <div class="flex items-center justify-between gap-2 mt-3 pt-2.5 border-t border-slate-100">
          <button type="button" data-action="delete-faq" data-id="${f.id}" class="px-3 py-1.5 rounded-lg text-red-600 hover:bg-red-50 text-xs font-bold transition">Delete</button>
          <div class="flex items-center gap-2">
            <button type="button" data-reset-btn data-action="revert-faq" data-id="${f.id}" class="hidden px-3 py-1.5 rounded-lg border border-slate-300 text-slate-600 hover:bg-slate-50 text-xs font-bold">Reset</button>
            <button type="button" data-save-btn data-action="save-faq" data-id="${f.id}" disabled class="px-3.5 py-1.5 rounded-lg bg-[#F97316] hover:bg-orange-600 disabled:opacity-40 disabled:cursor-not-allowed text-white text-xs font-bold transition">Save</button>
          </div>
        </div>
      </div>
    `).join('');
  }

  async function initCms() {
    try {
      const data = await cmsFetch('get_all');
      state.settings = data.settings || [];
      state.mentors = data.mentors || [];
      state.faqs = data.faqs || [];
      renderSettings();
      renderMentors();
      renderFaqs();
    } catch (err) {
      showToast(err.message, 'error');
    }
  }

  // Event delegation for dirty tracking
  document.getElementById('cmsPageRoot').addEventListener('input', (e) => {
    const settingCard = e.target.closest('[data-setting-card]');
    if (settingCard) {
      setCardDirty(settingCard, true);
      if (settingCard.dataset.key === 'razorpay_mode') {
        const badge = settingCard.querySelector('[data-mode-badge]');
        const isLive = e.target.value === 'live';
        if (badge) {
          badge.textContent = isLive ? 'LIVE' : 'TEST';
          badge.className = `px-2.5 py-1 rounded-full text-[11px] font-extrabold uppercase ${isLive ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}`;
        }
      }
      return;
    }
    const mentorCard = e.target.closest('[data-mentor-card]');
    if (mentorCard) { setCardDirty(mentorCard, true); return; }
    const faqCard = e.target.closest('[data-faq-card]');
    if (faqCard) { setCardDirty(faqCard, true); }
  });

  // Event delegation for toggles
  document.getElementById('cmsPageRoot').addEventListener('change', async (e) => {
    const t = e.target;
    const action = t.dataset.action;
    if (!action) return;

    if (action === 'toggle-setting') {
      const key = t.dataset.key;
      const isActive = t.checked ? 1 : 0;
      const lbl = t.closest('label')?.querySelector('[data-toggle-label]');
      try {
        const res = await cmsFetch('toggle_status', { method: 'POST', body: { entity: 'setting', setting_key: key, is_active: isActive } });
        const item = state.settings.find(s => s.setting_key === key);
        if (item) item.is_active = isActive;
        if (lbl) {
          lbl.textContent = isActive ? 'Active' : 'Hidden';
          lbl.className = `text-[11px] font-bold ${isActive ? 'text-emerald-700' : 'text-slate-400'}`;
        }
        showToast(res.message);
      } catch (err) {
        t.checked = !t.checked;
        showToast(err.message, 'error');
      }
    } else if (action === 'toggle-mentor') {
      const id = Number(t.dataset.id);
      const isActive = t.checked ? 1 : 0;
      const lbl = t.closest('label')?.querySelector('[data-toggle-label]');
      try {
        const res = await cmsFetch('toggle_status', { method: 'POST', body: { entity: 'mentor', id, is_active: isActive } });
        const item = state.mentors.find(m => Number(m.id) === id);
        if (item) item.is_active = isActive;
        if (lbl) {
          lbl.textContent = isActive ? 'Show on Homepage' : 'Hidden';
          lbl.className = `text-[11px] font-bold ${isActive ? 'text-emerald-700' : 'text-slate-400'}`;
        }
        showToast(res.message);
      } catch (err) {
        t.checked = !t.checked;
        showToast(err.message, 'error');
      }
    } else if (action === 'toggle-faq') {
      const id = Number(t.dataset.id);
      const isActive = t.checked ? 1 : 0;
      const lbl = t.closest('label')?.querySelector('[data-toggle-label]');
      try {
        const res = await cmsFetch('toggle_status', { method: 'POST', body: { entity: 'faq', id, is_active: isActive } });
        const item = state.faqs.find(f => Number(f.id) === id);
        if (item) item.is_visible = isActive;
        if (lbl) {
          lbl.textContent = isActive ? 'Active' : 'Hidden';
          lbl.className = `text-[11px] font-bold ${isActive ? 'text-emerald-700' : 'text-slate-400'}`;
        }
        showToast(res.message);
      } catch (err) {
        t.checked = !t.checked;
        showToast(err.message, 'error');
      }
    }
  });

  // Event delegation for clicks
  document.getElementById('cmsPageRoot').addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-action]');
    if (!btn) return;
    const action = btn.dataset.action;

    if (action === 'switch-lang') {
      const key = btn.dataset.key;
      const lang = btn.dataset.lang;
      const card = btn.closest('[data-setting-card]');
      state.heroLang[key] = lang;
      card.querySelectorAll('[data-action="switch-lang"]').forEach(b => {
        const active = b.dataset.lang === lang;
        b.className = `px-2.5 py-1 rounded-md ${active ? 'bg-white text-[#064E3B] shadow-sm' : 'text-slate-500'}`;
      });
      card.querySelector('[data-field="value_en"]').classList.toggle('hidden', lang !== 'en');
      card.querySelector('[data-field="value_hi"]').classList.toggle('hidden', lang !== 'hi');
    }

    else if (action === 'save-setting') {
      const key = btn.dataset.key;
      const card = btn.closest('[data-setting-card]');
      const valEn = card.querySelector('[data-field="value_en"]').value;
      const hiEl = card.querySelector('[data-field="value_hi"]');
      const payload = { setting_key: key, setting_value: valEn };
      if (hiEl) payload.setting_value_hi = hiEl.value;

      setButtonLoading(btn, true, 'Save');
      try {
        const res = await cmsFetch('save_setting', { method: 'POST', body: payload });
        const idx = state.settings.findIndex(s => s.setting_key === key);
        if (idx >= 0) state.settings[idx] = { ...state.settings[idx], ...res.setting };
        setCardDirty(card, false);
        flashButtonSaved(btn, 'Save');
        showToast(res.message);
      } catch (err) {
        setButtonLoading(btn, false, 'Save');
        btn.disabled = false;
        showToast(err.message, 'error');
      }
    }

    else if (action === 'reset-setting') {
      const key = btn.dataset.key;
      const card = btn.closest('[data-setting-card]');
      const item = state.settings.find(s => s.setting_key === key);
      if (item) {
        card.querySelector('[data-field="value_en"]').value = item.setting_value || '';
        const hiEl = card.querySelector('[data-field="value_hi"]');
        if (hiEl) hiEl.value = item.setting_value_hi || '';
        setCardDirty(card, false);
      }
    }

    else if (action === 'save-mentor') {
      const id = Number(btn.dataset.id);
      const card = btn.closest('[data-mentor-card]');
      const payload = {
        id,
        exam_label: card.querySelector('[data-m="exam_label"]').value.trim(),
        mentor_name: card.querySelector('[data-m="mentor_name"]').value.trim(),
        credentials: card.querySelector('[data-m="credentials"]').value.trim(),
        bio: card.querySelector('[data-m="bio"]').value.trim(),
        strategy_title: card.querySelector('[data-m="strategy_title"]').value.trim(),
        strategy_desc: card.querySelector('[data-m="strategy_desc"]').value.trim(),
        is_active: card.querySelector('[data-action="toggle-mentor"]').checked ? 1 : 0,
      };
      setButtonLoading(btn, true, 'Save Mentor');
      try {
        const res = await cmsFetch('save_mentor', { method: 'POST', body: payload });
        const idx = state.mentors.findIndex(m => Number(m.id) === id);
        if (idx >= 0 && res.mentor) state.mentors[idx] = res.mentor;
        setCardDirty(card, false);
        flashButtonSaved(btn, 'Save Mentor');
        showToast(res.message);
      } catch (err) {
        setButtonLoading(btn, false, 'Save Mentor');
        btn.disabled = false;
        showToast(err.message, 'error');
      }
    }

    else if (action === 'revert-mentor') {
      renderMentors();
      showToast('Mentor card reverted to last saved values');
    }

    else if (action === 'save-faq') {
      const id = Number(btn.dataset.id);
      const card = btn.closest('[data-faq-card]');
      const payload = {
        id,
        question_en: card.querySelector('[data-f="question_en"]').value.trim(),
        answer_en: card.querySelector('[data-f="answer_en"]').value.trim(),
        question_hi: card.querySelector('[data-f="question_hi"]')?.value.trim() || '',
        answer_hi: card.querySelector('[data-f="answer_hi"]')?.value.trim() || '',
      };
      setButtonLoading(btn, true, 'Save');
      try {
        const res = await cmsFetch('update_faq', { method: 'POST', body: payload });
        const idx = state.faqs.findIndex(f => Number(f.id) === id);
        if (idx >= 0 && res.faq) state.faqs[idx] = res.faq;
        setCardDirty(card, false);
        flashButtonSaved(btn, 'Save');
        showToast(res.message);
      } catch (err) {
        setButtonLoading(btn, false, 'Save');
        btn.disabled = false;
        showToast(err.message, 'error');
      }
    }

    else if (action === 'revert-faq') {
      renderFaqs();
    }

    else if (action === 'delete-faq') {
      const id = Number(btn.dataset.id);
      if (!confirm(`Delete FAQ #${id}? This removes it from the public landing page immediately.`)) return;
      try {
        const res = await cmsFetch('delete_faq', { method: 'POST', body: { id } });
        state.faqs = state.faqs.filter(f => Number(f.id) !== id);
        renderFaqs();
        showToast(res.message);
      } catch (err) {
        showToast(err.message, 'error');
      }
    }

    else if (action === 'move-faq') {
      const id = Number(btn.dataset.id);
      const dir = btn.dataset.dir;
      const idx = state.faqs.findIndex(f => Number(f.id) === id);
      const swapIdx = dir === 'up' ? idx - 1 : idx + 1;
      if (idx < 0 || swapIdx < 0 || swapIdx >= state.faqs.length) return;
      const copy = [...state.faqs];
      [copy[idx], copy[swapIdx]] = [copy[swapIdx], copy[idx]];
      try {
        await cmsFetch('reorder_faq', { method: 'POST', body: { order: copy.map(f => Number(f.id)) } });
        state.faqs = copy;
        renderFaqs();
        showToast('FAQ order updated');
      } catch (err) {
        showToast(err.message, 'error');
      }
    }
  });

  // Add Mentor drawer & submit
  document.getElementById('openAddMentorBtn').addEventListener('click', () => {
    document.getElementById('addMentorBox').classList.remove('hidden');
  });
  document.getElementById('closeAddMentorBtn').addEventListener('click', () => {
    document.getElementById('addMentorBox').classList.add('hidden');
  });
  document.getElementById('addMentorForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('nmSubmitBtn');
    setButtonLoading(btn, true, 'Create Mentor Card');
    try {
      const res = await cmsFetch('save_mentor', {
        method: 'POST',
        body: {
          exam_label: document.getElementById('nmExam').value.trim(),
          mentor_name: document.getElementById('nmName').value.trim(),
          credentials: document.getElementById('nmCreds').value.trim(),
          bio: document.getElementById('nmBio').value.trim(),
          strategy_title: document.getElementById('nmStratTitle').value.trim(),
          strategy_desc: document.getElementById('nmStratDesc').value.trim(),
          is_active: 1
        }
      });
      if (res.mentor) state.mentors.push(res.mentor);
      renderMentors();
      e.target.reset();
      document.getElementById('addMentorBox').classList.add('hidden');
      showToast(res.message);
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      setButtonLoading(btn, false, 'Create Mentor Card');
      btn.disabled = false;
    }
  });

  // Quick Add FAQ
  document.getElementById('toggleAddFaqHi').addEventListener('click', () => {
    document.getElementById('addFaqHiWrap').classList.toggle('hidden');
  });
  document.getElementById('faqAddForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('fqAddBtn');
    setButtonLoading(btn, true, '+ Add FAQ');
    try {
      const res = await cmsFetch('add_faq', {
        method: 'POST',
        body: {
          question_en: document.getElementById('fqQuestionEn').value.trim(),
          answer_en: document.getElementById('fqAnswerEn').value.trim(),
          question_hi: document.getElementById('fqQuestionHi').value.trim(),
          answer_hi: document.getElementById('fqAnswerHi').value.trim(),
          is_visible: 1
        }
      });
      if (res.faq) state.faqs.push(res.faq);
      renderFaqs();
      e.target.reset();
      showToast(res.message);
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      setButtonLoading(btn, false, '+ Add FAQ');
      btn.disabled = false;
    }
  });

  initCms();
})();
</script>
