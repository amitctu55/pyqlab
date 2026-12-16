<?php
declare(strict_types=1);
// Studio Tab Partial - included inside admin/exam-studio.php
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  .tax-scope { font-family: 'Plus Jakarta Sans', 'Noto Sans Devanagari', system-ui, sans-serif; }
  .tax-card { background: #FFFFFF; border: 1px solid #E2E8F0; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); }
</style>

<div class="tax-scope space-y-6">
  <!-- Header -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Steps 1 &amp; 2 • Cascading Hierarchy &amp; Pricing</div>
      <h1 class="text-2xl font-extrabold text-[#0A3D2E] tracking-tight">Academic Taxonomy</h1>
      <p class="mt-0.5 text-xs sm:text-sm text-slate-500">Manage Exam Bodies, Sub-Exam pricing/payment rules, and the 7 standardized core subjects.</p>
    </div>
    <a href="exam-studio.php?tab=tests" class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow-xs transition">
      Next: Step 3 (Year-Wise Papers) &rarr;
    </a>
  </div>

  <!-- 3-Column Cascading Layout -->
  <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">

    <!-- Column 1: Exam Bodies -->
    <section class="lg:col-span-3 tax-card rounded-2xl p-4 space-y-3">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <div>
          <h2 class="text-sm font-extrabold text-[#0A3D2E]">1. Exam Bodies</h2>
          <p class="text-[11px] text-slate-400">Select to filter Sub-Exams</p>
        </div>
        <button type="button" onclick="openCatModal(0)" class="px-2.5 py-1.5 rounded-lg bg-[#0A3D2E] hover:bg-emerald-900 text-white text-[11px] font-extrabold transition">
          + Add
        </button>
      </div>
      <div id="col1-exams" class="space-y-2 text-xs">
        <div class="py-6 text-center text-slate-400">Loading...</div>
      </div>
    </section>

    <!-- Column 2: Sub-Exams & Individual Pricing Cards -->
    <section class="lg:col-span-6 tax-card rounded-2xl p-4 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
        <div>
          <h2 class="text-sm font-extrabold text-[#0A3D2E]" id="col2-title">2. Sub-Exams &amp; Pricing</h2>
          <p class="text-[11px] text-slate-400">Edit price, validity, or 1st Paper Free and click Save on that card.</p>
        </div>
        <button type="button" onclick="openSubModal()" class="px-3 py-1.5 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-[11px] font-extrabold transition">
          + Add Sub-Exam
        </button>
      </div>
      <div id="col2-subexams" class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
        <div class="col-span-full py-6 text-center text-slate-400">Select an Exam Body on the left.</div>
      </div>
    </section>

    <!-- Column 3: Standardized 7 Core Subjects -->
    <section class="lg:col-span-3 tax-card rounded-2xl p-4 space-y-3">
      <div class="flex items-center justify-between border-b border-slate-100 pb-3">
        <div>
          <h2 class="text-sm font-extrabold text-[#0A3D2E]">3. Core Subjects</h2>
          <p class="text-[11px] text-slate-400">Standardized 7-subject tags</p>
        </div>
        <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-extrabold">7 Fixed</span>
      </div>
      <div id="col3-subjects" class="space-y-2 text-xs"></div>
    </section>

  </div>
</div>

<!-- Modal: Add / Edit Exam Body -->
<div id="catModal" class="hidden fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="catModalTitle" class="text-base font-extrabold text-[#0A3D2E]">Add Exam Body</h3>
      <button type="button" onclick="document.getElementById('catModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form id="catForm" onsubmit="saveExamCategory(event)" class="space-y-3 text-xs">
      <input type="hidden" id="cat-id" value="">
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Name *</label>
        <input id="cat-name" required placeholder="e.g. UPSC PYQs" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 font-semibold">
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Code *</label>
        <input id="cat-code" required placeholder="e.g. UPSC" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 font-bold uppercase">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('catModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0A3D2E] text-white font-extrabold">Save Exam</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Create Sub-Exam & Pricing -->
<div id="subModal" class="hidden fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <div class="flex items-center gap-2">
        <h3 class="text-base font-extrabold text-[#0A3D2E]">Add Sub-Exam &amp; Pricing</h3>
        <span id="form-discount-badge" class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-extrabold">50% OFF</span>
      </div>
      <button type="button" onclick="document.getElementById('subModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form id="subForm" onsubmit="saveSubExam(event)" class="space-y-3 text-xs">
      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Parent Exam *</label>
          <select id="sub-cat-id" required class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold bg-white"></select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sub-Exam Code *</label>
          <input id="sub-code" required placeholder="e.g. CSE, CSAT, NDA" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold uppercase">
        </div>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sub-Exam Full Name *</label>
        <input id="sub-name" required placeholder="Civil Services Examination" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
      </div>
      <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Mode</label>
          <select id="sub-access" onchange="onSubAccessChange()" class="w-full rounded-xl border border-slate-200 px-2 py-2 font-bold bg-white">
            <option value="paid">Paid</option>
            <option value="free">Free</option>
          </select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Price (₹)</label>
          <input id="sub-price" type="number" min="0" value="499" required oninput="updateFormDiscountBadge()" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 font-bold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">MRP (₹)</label>
          <input id="sub-mrp" type="number" min="0" value="999" required oninput="updateFormDiscountBadge()" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 font-bold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Validity</label>
          <select id="sub-validity" class="w-full rounded-xl border border-slate-200 px-2 py-2 font-bold bg-white">
            <option value="365">365 Days</option>
            <option value="180">180 Days</option>
            <option value="3650">Lifetime</option>
          </select>
        </div>
      </div>
      <div class="flex flex-wrap gap-4 pt-1">
        <label class="inline-flex items-center gap-2 font-bold text-[#0A3D2E] cursor-pointer">
          <input type="checkbox" id="sub-purchasable" checked class="w-4 h-4 rounded accent-[#F97316]">
          <span>Enable Online Checkout</span>
        </label>
        <label class="inline-flex items-center gap-2 font-bold text-emerald-800 cursor-pointer">
          <input type="checkbox" id="sub-first-free" checked class="w-4 h-4 rounded accent-[#0A3D2E]">
          <span>1st Paper Free</span>
        </label>
      </div>
      <div class="flex justify-end gap-2 pt-3 border-t border-slate-100">
        <button type="button" onclick="document.getElementById('subModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#F97316] text-white font-extrabold">+ Create Sub-Exam &amp; Pricing</button>
      </div>
    </form>
  </div>
</div>

<!-- Safe Delete Confirmation Modal -->
<div id="deleteConfirmModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4 text-xs">
    <h3 class="text-base font-extrabold text-red-700">Confirm Deletion</h3>
    <p id="delModalMsg" class="text-slate-700 font-semibold"></p>
    <div id="delModalWarn" class="hidden p-3 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 font-semibold"></div>
    <div class="flex justify-end gap-2 pt-2">
      <button type="button" onclick="document.getElementById('deleteConfirmModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">Cancel</button>
      <button type="button" id="delModalConfirmBtn" class="px-4 py-2 rounded-xl bg-red-600 hover:bg-red-700 text-white font-extrabold">Delete</button>
    </div>
  </div>
</div>

<script>
  let hState = { categories: [], subExams: [], subjects: [], activeCatId: 0 };

  const SUBJECT_PILLS = {
    'History': 'bg-amber-50 border-amber-200 text-amber-900',
    'Polity': 'bg-blue-50 border-blue-200 text-blue-900',
    'Geography': 'bg-emerald-50 border-emerald-200 text-emerald-900',
    'Economy': 'bg-purple-50 border-purple-200 text-purple-900',
    'Science and Technology': 'bg-cyan-50 border-cyan-200 text-cyan-900',
    'Environment': 'bg-teal-50 border-teal-200 text-teal-900',
    'Current Affairs': 'bg-rose-50 border-rose-200 text-rose-900',
  };

  async function hFetch(action, options = {}) {
    const headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const q = options.query ? '&' + options.query : '';
    const res = await fetch(`../api/hierarchy_api.php?action=${encodeURIComponent(action)}${q}`, {
      method: options.method || 'GET',
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
    });
    const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
    if (!res.ok || data.success === false) throw new Error(data.error || 'Request failed');
    return data;
  }

  async function loadHierarchy() {
    const data = await hFetch('tree');
    hState.categories = data.categories || [];
    hState.subExams = data.sub_exams || [];
    hState.subjects = data.subjects || [];
    if (!hState.activeCatId && hState.categories.length) hState.activeCatId = Number(hState.categories[0].id);
    if (hState.activeCatId && !hState.categories.some(c => Number(c.id) === hState.activeCatId)) {
      hState.activeCatId = hState.categories.length ? Number(hState.categories[0].id) : 0;
    }
    renderCol1Exams();
    renderCol2SubExams();
    renderCol3Subjects();
  }

  function renderCol1Exams() {
    const el = document.getElementById('col1-exams');
    el.innerHTML = hState.categories.map(c => {
      const active = Number(c.id) === hState.activeCatId;
      const subCount = Number(c.sub_exam_count || 0);
      const papCount = Number(c.paper_count || 0);
      const subLbl = `${subCount} ${subCount === 1 ? 'Sub-Exam' : 'Sub-Exams'}`;
      const papLbl = `${papCount} ${papCount === 1 ? 'Paper' : 'Papers'}`;
      return `
        <div onclick="selectCategory(${c.id})"
             class="p-3 rounded-xl border cursor-pointer transition ${active ? 'bg-[#0A3D2E] text-white border-[#0A3D2E] shadow-xs' : 'bg-slate-50/70 text-slate-800 border-slate-200 hover:border-[#0A3D2E]'}">
          <div class="flex items-center justify-between gap-2">
            <span class="font-extrabold">${escapeHtml(c.exam_name)}</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${active ? 'bg-white/15 text-amber-300' : 'bg-white text-slate-600 border border-slate-200'}">${c.question_count} PYQs</span>
          </div>
          <div class="mt-2 flex items-center justify-between text-[10px]">
            <span class="${active ? 'text-emerald-200' : 'text-slate-500'}">${subLbl} &bull; ${papLbl}</span>
            <div class="flex gap-1.5" onclick="event.stopPropagation()">
              <button type="button" onclick="openCatModal(${c.id})" class="font-bold underline ${active ? 'text-white' : 'text-[#0A3D2E]'}">Edit</button>
              <button type="button" onclick="confirmDeleteCategory(${c.id})" class="font-bold underline ${active ? 'text-red-300' : 'text-red-600'}">Del</button>
            </div>
          </div>
        </div>
      `;
    }).join('') || '<div class="py-6 text-center text-slate-400">No exam bodies yet.</div>';
  }

  function selectCategory(id) {
    hState.activeCatId = Number(id);
    renderCol1Exams();
    renderCol2SubExams();
  }

  function renderCol2SubExams() {
    const cat = hState.categories.find(c => Number(c.id) === hState.activeCatId);
    document.getElementById('col2-title').textContent = cat ? `2. ${cat.exam_name} — Sub-Exams` : '2. Sub-Exams & Pricing';
    const el = document.getElementById('col2-subexams');
    if (!cat) {
      el.innerHTML = '<div class="col-span-full py-6 text-center text-slate-400">Select an Exam Body on the left.</div>';
      return;
    }
    const branches = hState.subExams.filter(se => Number(se.exam_category_id) === Number(cat.id));
    if (!branches.length) {
      el.innerHTML = '<div class="col-span-full py-8 text-center text-slate-400">No Sub-Exams yet. Click "+ Add Sub-Exam" above.</div>';
      return;
    }

    el.innerHTML = branches.map(b => {
      const isFree = b.access_type === 'free';
      const isBuyable = Number(b.is_purchasable) === 1;
      const valDays = Number(b.validity_days || 365);
      const yrText = (b.min_year && b.max_year) ? `${b.min_year}–${b.max_year}` : 'No Papers Yet';
      const bPapCount = Number(b.paper_count || 0);
      const bPapLbl = `${bPapCount} ${bPapCount === 1 ? 'Paper' : 'Papers'}`;
      return `
        <div id="subCard_${b.id}" class="rounded-xl border-2 border-slate-200 bg-slate-50/50 p-3.5 flex flex-col justify-between space-y-2.5 transition">
          <div class="space-y-2">
            <div class="flex items-start justify-between gap-2">
              <div>
                <div class="flex items-center gap-1.5">
                  <span class="px-2 py-0.5 rounded bg-[#F97316] text-white text-[10px] font-extrabold">${escapeHtml(b.sub_exam_code)}</span>
                  <span class="text-[10px] font-bold text-slate-500">${yrText} &bull; ${bPapLbl}</span>
                </div>
                <h3 class="font-extrabold text-[#0A3D2E] text-xs mt-1">${escapeHtml(b.sub_exam_full_name)}</h3>
              </div>
              <span id="subSavedBadge_${b.id}" class="hidden px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">✓ Saved</span>
            </div>

            <div class="grid grid-cols-2 gap-1.5 text-[11px]">
              <div>
                <label class="block text-[10px] font-bold text-slate-500">Price (₹)</label>
                <input type="number" min="0" id="scPrice_${b.id}" value="${Number(b.selling_price || 499).toFixed(0)}"
                  ${isFree ? 'disabled' : ''} oninput="markSubCardDirty(${b.id})"
                  class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 font-extrabold text-[#0A3D2E]">
              </div>
              <div>
                <label class="block text-[10px] font-bold text-slate-500">MRP (₹)</label>
                <input type="number" min="0" id="scMrp_${b.id}" value="${Number(b.mrp_price || 999).toFixed(0)}"
                  oninput="markSubCardDirty(${b.id})"
                  class="w-full rounded-lg border border-slate-200 bg-white px-2 py-1 font-bold text-slate-600">
              </div>
              <div>
                <label class="block text-[10px] font-bold text-slate-500">Validity</label>
                <select id="scVal_${b.id}" onchange="markSubCardDirty(${b.id})" class="w-full rounded-lg border border-slate-200 bg-white px-1.5 py-1 font-bold text-[#0A3D2E]">
                  <option value="180" ${valDays === 180 ? 'selected' : ''}>180 Days</option>
                  <option value="365" ${valDays === 365 ? 'selected' : ''}>365 Days</option>
                  <option value="3650" ${valDays >= 3650 ? 'selected' : ''}>Lifetime</option>
                </select>
              </div>
              <div>
                <label class="block text-[10px] font-bold text-slate-500">Mode</label>
                <select id="scAcc_${b.id}" onchange="onCardAccessChange(${b.id})" class="w-full rounded-lg border border-slate-200 bg-white px-1.5 py-1 font-bold text-[#0A3D2E]">
                  <option value="paid" ${!isFree ? 'selected' : ''}>Paid</option>
                  <option value="free" ${isFree ? 'selected' : ''}>Free</option>
                </select>
              </div>
            </div>

            <div class="grid grid-cols-2 gap-1.5 text-[10px] font-bold">
              <label class="flex items-center justify-between bg-white border border-slate-200 rounded-lg px-2 py-1.5 cursor-pointer">
                <span>Buyable</span>
                <input type="checkbox" id="scBuy_${b.id}" ${isBuyable ? 'checked' : ''} onchange="toggleSubPayment(${b.id}, this.checked)" class="w-3.5 h-3.5 accent-[#0A3D2E]">
              </label>
              <label class="flex items-center justify-between bg-emerald-50/70 border border-emerald-200 rounded-lg px-2 py-1.5 text-emerald-800 cursor-pointer">
                <span>1st Free</span>
                <input type="checkbox" id="scFree1_${b.id}" ${Number(b.first_paper_free ?? 1) === 1 ? 'checked' : ''} onchange="markSubCardDirty(${b.id})" class="w-3.5 h-3.5 accent-[#0A3D2E]">
              </label>
            </div>
          </div>

          <div class="pt-2 border-t border-slate-200 flex items-center justify-between gap-1.5 text-[11px]">
            <a href="exam-studio.php?tab=tests&exam_category_id=${cat.id}&sub_exam_id=${b.id}" class="font-bold text-[#0A3D2E] hover:underline">Papers &rarr;</a>
            <div class="flex gap-1.5">
              <button type="button" id="scSaveBtn_${b.id}" onclick="saveSubCardPricing(${b.id})" disabled
                class="px-2.5 py-1 rounded-lg bg-slate-200 text-slate-500 font-extrabold disabled:opacity-60">Save</button>
              <button type="button" onclick="confirmDeleteSubExam(${b.id})"
                class="px-2 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 font-bold">Del</button>
            </div>
          </div>
        </div>
      `;
    }).join('');
  }

  function renderCol3Subjects() {
    document.getElementById('col3-subjects').innerHTML = hState.subjects.map(s => {
      const cls = SUBJECT_PILLS[s.name] || 'bg-slate-50 border-slate-200 text-slate-800';
      return `
        <div class="rounded-xl border px-3 py-2.5 flex items-center justify-between ${cls}">
          <span class="font-extrabold">${escapeHtml(s.name)}</span>
          <span class="px-2 py-0.5 rounded-full bg-white/85 text-[10px] font-extrabold">${s.question_count} PYQs</span>
        </div>
      `;
    }).join('');
  }

  function onCardAccessChange(id) {
    const isFree = document.getElementById(`scAcc_${id}`).value === 'free';
    const pEl = document.getElementById(`scPrice_${id}`);
    pEl.disabled = isFree;
    if (isFree) pEl.value = '0';
    else if (Number(pEl.value) === 0) pEl.value = '499';
    markSubCardDirty(id);
  }

  function markSubCardDirty(id) {
    const card = document.getElementById(`subCard_${id}`);
    const btn = document.getElementById(`scSaveBtn_${id}`);
    document.getElementById(`subSavedBadge_${id}`)?.classList.add('hidden');
    if (card) {
      card.classList.remove('border-slate-200');
      card.classList.add('border-amber-400', 'ring-2', 'ring-amber-100');
    }
    if (btn) {
      btn.disabled = false;
      btn.className = 'px-2.5 py-1 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shadow-xs';
    }
  }

  async function saveSubCardPricing(id) {
    const btn = document.getElementById(`scSaveBtn_${id}`);
    btn.disabled = true; btn.textContent = '...';
    try {
      await hFetch('update_sub_exam_pricing', {
        method: 'POST',
        body: {
          id,
          access_type: document.getElementById(`scAcc_${id}`).value,
          selling_price: Number(document.getElementById(`scPrice_${id}`).value || 0),
          mrp_price: Number(document.getElementById(`scMrp_${id}`).value || 0),
          validity_days: Number(document.getElementById(`scVal_${id}`).value || 365),
          is_purchasable: document.getElementById(`scBuy_${id}`).checked ? 1 : 0,
          first_paper_free: document.getElementById(`scFree1_${id}`).checked ? 1 : 0,
        }
      });
      const card = document.getElementById(`subCard_${id}`);
      if (card) {
        card.classList.remove('border-amber-400', 'ring-2', 'ring-amber-100');
        card.classList.add('border-slate-200');
      }
      btn.textContent = 'Save';
      btn.className = 'px-2.5 py-1 rounded-lg bg-slate-200 text-slate-500 font-extrabold disabled:opacity-60';
      document.getElementById(`subSavedBadge_${id}`)?.classList.remove('hidden');
      showToast('Sub-Exam pricing saved & synced!');
    } catch (err) {
      btn.disabled = false; btn.textContent = 'Save';
      showToast(err.message, 'error');
    }
  }

  async function toggleSubPayment(id, checked) {
    try {
      await hFetch('toggle_sub_exam_payment', { method: 'POST', body: { id, is_purchasable: checked ? 1 : 0 } });
      showToast(checked ? 'Online checkout enabled.' : 'Online checkout disabled.');
    } catch (err) { showToast(err.message, 'error'); }
  }

  function openCatModal(id = 0) {
    const c = id ? hState.categories.find(x => Number(x.id) === Number(id)) : null;
    document.getElementById('catModalTitle').textContent = c ? 'Edit Exam Body' : 'Add Exam Body';
    document.getElementById('cat-id').value = c ? c.id : '';
    document.getElementById('cat-name').value = c ? c.exam_name : '';
    document.getElementById('cat-code').value = c ? c.exam_code : '';
    document.getElementById('catModal').classList.remove('hidden');
  }

  async function saveExamCategory(e) {
    e.preventDefault();
    const id = Number(document.getElementById('cat-id').value || 0);
    const res = await hFetch('categories/save', {
      method: 'POST',
      body: { id, exam_name: document.getElementById('cat-name').value.trim(), exam_code: document.getElementById('cat-code').value.trim() }
    });
    document.getElementById('catModal').classList.add('hidden');
    hState.activeCatId = Number(res.id || hState.activeCatId);
    showToast(id ? 'Exam body updated!' : 'Exam body created!');
    await window.addEventListener('DOMContentLoaded', () => { loadHierarchy(); });
  }

  function confirmDeleteCategory(id) {
    const c = hState.categories.find(x => Number(x.id) === Number(id));
    if (!c) return;
    document.getElementById('delModalMsg').textContent = `Delete exam body "${c.exam_name}" (${c.exam_code})?`;
    const warn = document.getElementById('delModalWarn');
    if (Number(c.question_count) > 0 || Number(c.paper_count) > 0) {
      warn.textContent = `Warning: ${c.question_count} PYQs and ${c.paper_count} Year Papers are linked and will also be deleted.`;
      warn.classList.remove('hidden');
    } else warn.classList.add('hidden');
    document.getElementById('delModalConfirmBtn').onclick = async () => {
      await hFetch('categories/delete', { method: 'POST', body: { id } });
      document.getElementById('deleteConfirmModal').classList.add('hidden');
      showToast('Exam body deleted.');
      await window.addEventListener('DOMContentLoaded', () => { loadHierarchy(); });
    };
    document.getElementById('deleteConfirmModal').classList.remove('hidden');
  }

  function openSubModal() {
    document.getElementById('subForm').reset();
    document.getElementById('sub-cat-id').innerHTML = hState.categories.map(c => `<option value="${c.id}">${escapeHtml(c.exam_name)}</option>`).join('');
    if (hState.activeCatId) document.getElementById('sub-cat-id').value = String(hState.activeCatId);
    onSubAccessChange();
    document.getElementById('subModal').classList.remove('hidden');
  }

  function onSubAccessChange() {
    const isFree = document.getElementById('sub-access').value === 'free';
    const priceEl = document.getElementById('sub-price');
    priceEl.disabled = isFree;
    if (isFree) priceEl.value = '0';
    else if (Number(priceEl.value) === 0) priceEl.value = '499';
    updateFormDiscountBadge();
  }

  function updateFormDiscountBadge() {
    const price = Number(document.getElementById('sub-price').value || 0);
    const mrp = Number(document.getElementById('sub-mrp').value || 0);
    const badge = document.getElementById('form-discount-badge');
    if (document.getElementById('sub-access').value === 'free') { badge.textContent = 'FREE'; return; }
    const pct = mrp > price && mrp > 0 ? Math.round(((mrp - price) / mrp) * 100) : 0;
    badge.textContent = `${pct}% OFF`;
  }

  async function saveSubExam(e) {
    e.preventDefault();
    const catId = Number(document.getElementById('sub-cat-id').value);
    await hFetch('create_sub_exam', {
      method: 'POST',
      body: {
        exam_category_id: catId,
        sub_exam_code: document.getElementById('sub-code').value.trim(),
        sub_exam_full_name: document.getElementById('sub-name').value.trim(),
        access_type: document.getElementById('sub-access').value,
        selling_price: Number(document.getElementById('sub-price').value || 0),
        mrp_price: Number(document.getElementById('sub-mrp').value || 0),
        validity_days: Number(document.getElementById('sub-validity').value || 365),
        is_purchasable: document.getElementById('sub-purchasable').checked ? 1 : 0,
        first_paper_free: document.getElementById('sub-first-free').checked ? 1 : 0,
      }
    });
    document.getElementById('subModal').classList.add('hidden');
    hState.activeCatId = catId;
    showToast('Sub-Exam & Pricing created!');
    await window.addEventListener('DOMContentLoaded', () => { loadHierarchy(); });
  }

  function confirmDeleteSubExam(id) {
    const b = hState.subExams.find(x => Number(x.id) === Number(id));
    if (!b) return;
    document.getElementById('delModalMsg').textContent = `Delete Sub-Exam "${b.sub_exam_code} — ${b.sub_exam_full_name}"?`;
    const warn = document.getElementById('delModalWarn');
    if (Number(b.question_count) > 0 || Number(b.paper_count) > 0) {
      warn.textContent = `Warning: ${b.question_count} PYQs and ${b.paper_count} Year Papers are linked to this Sub-Exam and will also be deleted.`;
      warn.classList.remove('hidden');
    } else warn.classList.add('hidden');
    document.getElementById('delModalConfirmBtn').onclick = async () => {
      await hFetch('delete_sub_exam', { method: 'POST', body: { id } });
      document.getElementById('deleteConfirmModal').classList.add('hidden');
      showToast('Sub-Exam deleted.');
      await window.addEventListener('DOMContentLoaded', () => { loadHierarchy(); });
    };
    document.getElementById('deleteConfirmModal').classList.remove('hidden');
  }

  window.addEventListener('DOMContentLoaded', () => { loadHierarchy(); });
</script>

