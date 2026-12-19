<?php
declare(strict_types=1);
// Studio Tab Partial - included inside admin/exam-studio.php
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  .tax-scope { font-family: 'Plus Jakarta Sans', 'Noto Sans Devanagari', system-ui, sans-serif; width: 100%; min-width: 0; max-width: 100%; }
  .tax-scope *, .tax-scope *::before, .tax-scope *::after { box-sizing: border-box; }
  .tax-card { background: #FFFFFF; border: 1px solid #E2E8F0; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); min-width: 0; max-width: 100%; }
  .tax-wrap-title { overflow-wrap: anywhere; word-break: break-word; }
</style>

<div class="tax-scope space-y-5">
  <!-- Compact Header -->
  <div class="flex flex-wrap items-center justify-between gap-4 min-w-0 max-w-full">
    <div class="min-w-0 max-w-full">
      <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Steps 1 &amp; 2 • Master-Detail Taxonomy &amp; Pricing</div>
      <h1 class="text-2xl font-extrabold text-[#0A3D2E] tracking-tight">Academic Taxonomy</h1>
      <p class="mt-0.5 text-xs sm:text-sm text-slate-500">Select an Exam Body on the left to manage its Sub-Exam pricing, validity, and access rules.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
      <button type="button" onclick="openCatModal(0)" class="px-4 py-2.5 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white text-xs font-extrabold shadow-xs transition">
        + Add Exam Body
      </button>
      <a href="exam-studio.php?tab=tests" class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow-xs transition">
        Next: Step 3 &rarr;
      </a>
    </div>
  </div>

  <!-- Master-Detail 2-Column Split Layout -->
  <div class="grid grid-cols-1 lg:grid-cols-[260px_minmax(0,1fr)] xl:grid-cols-[280px_minmax(0,1fr)] gap-5 items-start w-full min-w-0 max-w-full">

    <!-- Left Rail: Sticky Exam Bodies -->
    <aside class="w-full min-w-0 lg:sticky lg:top-20 tax-card rounded-2xl p-4 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 min-w-0">
        <div class="min-w-0">
          <h2 class="text-sm font-extrabold text-[#0A3D2E]">Exam Bodies</h2>
          <p class="text-[11px] text-slate-400">Hover row to edit or delete</p>
        </div>
        <button type="button" onclick="openCatModal(0)" class="px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-[#0A3D2E] hover:text-white text-[#0A3D2E] text-[11px] font-extrabold transition shrink-0">
          + Add
        </button>
      </div>
      <div id="col1-exams" class="space-y-2 text-xs min-w-0">
        <div class="py-6 text-center text-slate-400">Loading...</div>
      </div>
    </aside>

    <!-- Right Workspace: Sub-Exam Matrix + Core Subjects Strip -->
    <div class="min-w-0 w-full max-w-full space-y-5">

      <!-- Sub-Exam Pricing & Access Matrix -->
      <section class="tax-card rounded-2xl min-w-0 w-full max-w-full">
        <div class="p-4 sm:p-5 border-b border-slate-100 flex flex-wrap items-center justify-between gap-3 min-w-0">
          <div class="min-w-0 max-w-full">
            <h2 class="text-base font-extrabold text-[#0A3D2E] tax-wrap-title" id="col2-title">Sub-Exam Pricing &amp; Access Matrix</h2>
            <p class="text-[11px] text-slate-500">Edit Price, MRP, Validity, Mode, or Access toggles inline.</p>
          </div>
          <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
            <button type="button" onclick="copyFirstRowPricingToAll()"
                    title="Copy the first Sub-Exam's Price, MRP, Validity, Mode, and Access toggles to all Sub-Exams in this Exam Body"
                    class="px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 text-[11px] font-bold transition max-w-full text-left">
              Copy pricing &amp; rules to all sub-exams
            </button>
            <button type="button" onclick="openSubModal()" class="px-3.5 py-1.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold transition shrink-0">
              + Add Sub-Exam
            </button>
          </div>
        </div>

        <div id="col2-subexams" class="divide-y divide-slate-100 text-xs min-w-0 max-w-full">
          <div class="py-8 text-center text-slate-400">Select an Exam Body on the left.</div>
        </div>
      </section>

      <!-- Compact Core Subjects Strip -->
      <section class="tax-card rounded-2xl p-4 space-y-2.5">
        <div class="flex items-center justify-between">
          <span class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Standardized 7 Core Subjects</span>
          <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-extrabold">7 Fixed</span>
        </div>
        <div id="col3-subjects" class="flex flex-wrap items-center gap-2 text-xs"></div>
      </section>

    </div>
  </div>
</div>

<!-- Sticky Bottom Dirty-State Bar -->
<div id="dirtySaveBar" class="hidden fixed bottom-4 left-1/2 -translate-x-1/2 z-40 max-w-2xl w-[92%] rounded-2xl bg-[#0F172A] text-white px-5 py-3 shadow-2xl border border-slate-700 flex flex-wrap items-center justify-between gap-3 text-xs">
  <span id="dirtyBarText" class="font-bold">You have unsaved changes in 0 sub-exams</span>
  <div class="flex items-center gap-2">
    <button type="button" onclick="discardAllDirty()" class="px-3.5 py-1.5 rounded-xl bg-white/10 hover:bg-white/20 text-white font-bold transition">
      Discard
    </button>
    <button type="button" id="saveAllDirtyBtn" onclick="saveAllDirty()" class="px-4 py-1.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">
      Save All Changes
    </button>
  </div>
</div>

<!-- Modal: Add / Edit Exam Body -->
<div id="catModal" class="hidden fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="catModalTitle" class="text-base font-extrabold text-[#0A3D2E]">Add Exam Body</h3>
      <button type="button" onclick="document.getElementById('catModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form id="catForm" onsubmit="saveExamCategory(event)" enctype="multipart/form-data" class="space-y-3 text-xs">
      <input type="hidden" id="cat-id" value="">
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Name *</label>
        <input id="cat-name" name="exam_name" required placeholder="e.g. UPSC PYQs" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 font-semibold">
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Code *</label>
        <input id="cat-code" name="exam_code" required placeholder="e.g. UPSC" class="w-full rounded-xl border border-slate-200 px-3 py-2.5 font-bold uppercase">
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Logo (PNG, JPG, WEBP, SVG • Max 2MB)</label>
        <input id="cat-logo" name="logo" type="file" accept=".png,.jpg,.jpeg,.webp,.svg" onchange="previewCatLogo(this)"
               class="w-full rounded-xl border border-slate-200 px-3 py-2 text-[11px] bg-slate-50 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:bg-[#0A3D2E] file:text-white file:font-bold cursor-pointer">
        <div id="catLogoPreviewWrap" class="hidden mt-2 p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between gap-3">
          <div class="flex items-center gap-2.5">
            <img id="catLogoPreviewImg" src="" alt="Exam Logo" class="w-10 h-10 rounded-lg object-contain bg-white border border-slate-200 p-1">
            <span class="text-[11px] font-semibold text-slate-600">Current / Selected Logo</span>
          </div>
          <label class="inline-flex items-center gap-1.5 text-[11px] font-bold text-rose-600 cursor-pointer">
            <input type="checkbox" id="cat-remove-logo" onchange="onToggleRemoveLogo(this.checked)" class="w-3.5 h-3.5 accent-rose-600">
            <span>Remove</span>
          </label>
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('catModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" id="catSaveBtn" class="px-4 py-2 rounded-xl bg-[#0A3D2E] text-white font-extrabold">Save Exam</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Add / Edit Sub-Exam & Pricing -->
<div id="subModal" class="hidden fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <div class="flex items-center gap-2">
        <h3 id="subModalTitle" class="text-base font-extrabold text-[#0A3D2E]">Add Sub-Exam &amp; Pricing</h3>
        <span id="form-discount-badge" class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-extrabold">50% OFF</span>
      </div>
      <button type="button" onclick="document.getElementById('subModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form id="subForm" onsubmit="saveSubExam(event)" class="space-y-3 text-xs">
      <input type="hidden" id="sub-id" value="">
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
      <div class="grid sm:grid-cols-3 gap-3">
        <div class="sm:col-span-2">
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sub-Exam Full Name *</label>
          <input id="sub-name" required placeholder="Civil Services Examination" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status</label>
          <select id="sub-active" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 font-bold bg-white">
            <option value="1">Active</option>
            <option value="0">Archived</option>
          </select>
        </div>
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
        <button type="submit" id="subSaveBtn" class="px-4 py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">+ Create Sub-Exam &amp; Pricing</button>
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
  const dirtySubIds = new Set();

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
      credentials: 'same-origin',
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
    dirtySubIds.clear();
    updateDirtyBar();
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
      const logoHtml = c.logo
        ? `<img src="../${escapeHtml(c.logo)}" alt="" class="w-7 h-7 rounded-lg object-contain bg-white border border-slate-200 p-0.5 shrink-0">`
        : `<span class="w-7 h-7 rounded-lg ${active ? 'bg-[#ea580c] text-white' : 'bg-slate-200 text-slate-600'} flex items-center justify-center text-[11px] font-extrabold shrink-0">${escapeHtml((c.exam_code || 'EX').slice(0, 2))}</span>`;
      return `
        <div onclick="selectCategory(${c.id})"
             class="group p-3 rounded-xl border cursor-pointer transition ${active ? 'border-l-4 border-l-[#ea580c] bg-orange-50/70 border-orange-200 text-[#0F172A] shadow-2xs' : 'bg-white text-slate-800 border-slate-200 hover:border-slate-300 hover:bg-slate-50/60'}">
          <div class="flex items-center justify-between gap-2">
            <div class="flex items-center gap-2 min-w-0">
              ${logoHtml}
              <span class="font-extrabold truncate">${escapeHtml(c.exam_name)}</span>
            </div>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 ${active ? 'bg-orange-100 text-[#ea580c]' : 'bg-slate-100 text-slate-600'}">${c.question_count} PYQs</span>
          </div>
          <div class="mt-2 flex items-center justify-between text-[10px]">
            <span class="text-slate-500 font-semibold">${subCount} Sub-Exam${subCount === 1 ? '' : 's'} &bull; ${papCount} Paper${papCount === 1 ? '' : 's'}</span>
            <div class="flex gap-2 opacity-0 group-hover:opacity-100 focus-within:opacity-100 transition" onclick="event.stopPropagation()">
              <button type="button" onclick="openCatModal(${c.id})" class="font-bold text-[#0A3D2E] hover:underline">Edit</button>
              <button type="button" onclick="confirmDeleteCategory(${c.id})" class="font-bold text-rose-600 hover:underline">Delete</button>
            </div>
          </div>
        </div>
      `;
    }).join('') || '<div class="py-6 text-center text-slate-400">No exam bodies yet.</div>';
  }

  function selectCategory(id) {
    hState.activeCatId = Number(id);
    dirtySubIds.clear();
    updateDirtyBar();
    renderCol1Exams();
    renderCol2SubExams();
  }

  function calcDiscountLabel(price, mrp, isFree) {
    if (isFree || price <= 0) return 'FREE';
    if (mrp > price && mrp > 0) return `${Math.round(((mrp - price) / mrp) * 100)}% OFF`;
    return '0% OFF';
  }

  function renderCol2SubExams() {
    const cat = hState.categories.find(c => Number(c.id) === hState.activeCatId);
    document.getElementById('col2-title').textContent = cat ? `${cat.exam_name} — Sub-Exam Pricing & Access` : 'Sub-Exam Pricing & Access Matrix';
    const el = document.getElementById('col2-subexams');
    if (!cat) {
      el.innerHTML = '<div class="py-8 text-center text-slate-400">Select an Exam Body on the left.</div>';
      return;
    }
    const branches = hState.subExams.filter(se => Number(se.exam_category_id) === Number(cat.id));
    if (!branches.length) {
      el.innerHTML = '<div class="py-10 text-center text-slate-400">No Sub-Exams yet. Click "+ Add Sub-Exam" above.</div>';
      return;
    }

    el.innerHTML = branches.map(b => {
      const isFree = b.access_type === 'free';
      const isBuyable = Number(b.is_purchasable) === 1;
      const isFirstFree = Number(b.first_paper_free ?? 1) === 1;
      const valDays = Number(b.validity_days || 365);
      const priceVal = Number(b.selling_price || 499);
      const mrpVal = Number(b.mrp_price || 999);
      const bPapCount = Number(b.paper_count || 0);
      const yrText = (b.min_year && b.max_year) ? `${b.min_year}–${b.max_year}` : '';
      const statusText = bPapCount > 0 ? `${bPapCount} Paper${bPapCount === 1 ? '' : 's'}${yrText ? ' • ' + yrText : ''}` : '0 Papers';
      const statusCls = bPapCount > 0 ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : 'bg-slate-100 text-slate-500 border-slate-200';
      const discTxt = calcDiscountLabel(priceVal, mrpVal, isFree);

      return `
        <div id="subCard_${b.id}" class="p-4 flex flex-wrap items-center justify-between gap-3 min-w-0 max-w-full hover:bg-slate-50/50 transition">
          <!-- 1. Sub-Exam Info -->
          <div class="min-w-0 flex-1 basis-[200px] max-w-full space-y-1">
            <div class="flex flex-wrap items-center gap-1.5">
              <span class="px-2 py-0.5 rounded bg-[#0A3D2E] text-white text-[10px] font-extrabold uppercase">${escapeHtml(b.sub_exam_code)}</span>
              <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold ${statusCls}">${statusText}</span>
              <span id="subSavedBadge_${b.id}" class="hidden px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold">✓ Saved</span>
            </div>
            <div class="font-extrabold text-[#0F172A] text-xs tax-wrap-title" title="${escapeHtml(b.sub_exam_full_name)}">${escapeHtml(b.sub_exam_full_name)}</div>
          </div>

          <!-- 2. Connected Price & MRP Inputs + Live Discount Pill -->
          <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
            <div class="flex flex-wrap sm:flex-nowrap items-center rounded-xl border border-slate-200 bg-white overflow-hidden max-w-full min-w-0">
              <span class="px-2 py-1.5 bg-slate-50 text-slate-500 font-bold border-r border-slate-200">₹</span>
              <input type="number" min="0" id="scPrice_${b.id}" value="${priceVal.toFixed(0)}" ${isFree ? 'disabled' : ''}
                     oninput="onRowPriceInput(${b.id})" title="Selling Price (₹)"
                     class="w-16 min-w-[3.5rem] max-w-full px-2 py-1.5 font-extrabold text-[#0A3D2E] outline-none disabled:bg-slate-50">
              <span class="px-2 py-1.5 bg-slate-50 text-slate-400 font-bold border-x border-slate-200">MRP ₹</span>
              <input type="number" min="0" id="scMrp_${b.id}" value="${mrpVal.toFixed(0)}"
                     oninput="onRowPriceInput(${b.id})" title="MRP (₹)"
                     class="w-16 min-w-[3.5rem] max-w-full px-2 py-1.5 font-bold text-slate-500 outline-none">
            </div>
            <span id="scDisc_${b.id}" class="px-2 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-extrabold whitespace-nowrap">${discTxt}</span>
          </div>

          <!-- 3. Validity & Mode -->
          <div class="flex flex-wrap items-center gap-2 min-w-0 max-w-full">
            <select id="scVal_${b.id}" onchange="markSubCardDirty(${b.id})" class="max-w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 font-bold text-[#0A3D2E]">
              <option value="180" ${valDays === 180 ? 'selected' : ''}>180 Days</option>
              <option value="365" ${valDays === 365 ? 'selected' : ''}>365 Days</option>
              <option value="3650" ${valDays >= 3650 ? 'selected' : ''}>Lifetime</option>
            </select>
            <select id="scAcc_${b.id}" onchange="onCardAccessChange(${b.id})" class="max-w-full rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 font-bold text-[#0A3D2E]">
              <option value="paid" ${!isFree ? 'selected' : ''}>Paid</option>
              <option value="free" ${isFree ? 'selected' : ''}>Free</option>
            </select>
          </div>

          <!-- 4. Sleek Pill Toggle Switches (Buyable & 1st Free) -->
          <div class="flex flex-wrap items-center gap-3 min-w-0 max-w-full">
            <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
              <input type="checkbox" id="scBuy_${b.id}" ${isBuyable ? 'checked' : ''} onchange="markSubCardDirty(${b.id})" class="sr-only peer">
              <span class="w-8 h-4.5 rounded-full bg-slate-200 peer-checked:bg-[#0A3D2E] relative transition after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:w-3.5 after:h-3.5 after:bg-white after:rounded-full after:transition-all peer-checked:after:translate-x-3.5"></span>
              <span class="text-[11px] font-bold text-slate-700">Buyable</span>
            </label>
            <label class="inline-flex items-center gap-1.5 cursor-pointer select-none">
              <input type="checkbox" id="scFree1_${b.id}" ${isFirstFree ? 'checked' : ''} onchange="markSubCardDirty(${b.id})" class="sr-only peer">
              <span class="w-8 h-4.5 rounded-full bg-slate-200 peer-checked:bg-emerald-600 relative transition after:content-[''] after:absolute after:top-0.5 after:left-0.5 after:w-3.5 after:h-3.5 after:bg-white after:rounded-full after:transition-all peer-checked:after:translate-x-3.5"></span>
              <span class="text-[11px] font-bold text-emerald-800">1st Free</span>
            </label>
          </div>

          <!-- 5. Row Actions: [Papers ->] [Save] [••• Delete] -->
          <div class="flex flex-wrap items-center gap-1.5 min-w-0 max-w-full sm:ml-auto justify-end">
            <a href="exam-studio.php?tab=tests&exam_category_id=${cat.id}&sub_exam_id=${b.id}"
               class="px-2.5 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] font-bold transition whitespace-nowrap">
              Papers &rarr;
            </a>
            <button type="button" id="scSaveBtn_${b.id}" onclick="saveSubCardPricing(${b.id})" disabled
                    class="px-3 py-1.5 rounded-xl bg-slate-200 text-slate-500 font-extrabold disabled:opacity-60 transition">
              Save
            </button>
            <div class="relative">
              <button type="button" onclick="toggleRowMenu(event, ${b.id})" class="px-2 py-1.5 rounded-xl bg-white border border-slate-200 hover:bg-slate-100 text-slate-600 font-extrabold">
                •••
              </button>
              <div id="rowMenu_${b.id}" onclick="event.stopPropagation()" class="hidden absolute right-0 mt-1 w-32 rounded-xl bg-white border border-slate-200 shadow-lg py-1 z-40">
                <button type="button" onclick="closeAllRowMenus(); openSubModal(${b.id})"
                        class="w-full text-left px-3 py-1.5 text-[#0A3D2E] hover:bg-slate-50 font-bold">
                  Edit
                </button>
                <button type="button" onclick="closeAllRowMenus(); confirmDeleteSubExam(${b.id})"
                        class="w-full text-left px-3 py-1.5 text-rose-600 hover:bg-rose-50 font-bold">
                  Delete
                </button>
              </div>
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
        <span class="inline-flex items-center gap-1.5 rounded-full border px-3 py-1.5 ${cls}">
          <span class="font-extrabold">${escapeHtml(s.name)}</span>
          <span class="px-1.5 py-0.2 rounded-full bg-white/85 text-[10px] font-extrabold">${s.question_count}</span>
        </span>
      `;
    }).join('');
  }

  function closeAllRowMenus() {
    document.querySelectorAll('[id^="rowMenu_"]').forEach(el => el.classList.add('hidden'));
  }

  function toggleRowMenu(e, id) {
    if (e && e.stopPropagation) e.stopPropagation();
    const m = document.getElementById(`rowMenu_${id}`);
    if (!m) return;
    document.querySelectorAll('[id^="rowMenu_"]').forEach(el => { if (el !== m) el.classList.add('hidden'); });
    m.classList.toggle('hidden');
  }

  document.addEventListener('click', closeAllRowMenus);

  function onRowPriceInput(id) {
    const isFree = document.getElementById(`scAcc_${id}`).value === 'free';
    const price = Number(document.getElementById(`scPrice_${id}`).value || 0);
    const mrp = Number(document.getElementById(`scMrp_${id}`).value || 0);
    const discEl = document.getElementById(`scDisc_${id}`);
    if (discEl) discEl.textContent = calcDiscountLabel(price, mrp, isFree);
    markSubCardDirty(id);
  }

  function onCardAccessChange(id) {
    const isFree = document.getElementById(`scAcc_${id}`).value === 'free';
    const pEl = document.getElementById(`scPrice_${id}`);
    pEl.disabled = isFree;
    if (isFree) pEl.value = '0';
    else if (Number(pEl.value) === 0) pEl.value = '499';
    onRowPriceInput(id);
  }

  function markSubCardDirty(id) {
    dirtySubIds.add(Number(id));
    updateDirtyBar();
    const card = document.getElementById(`subCard_${id}`);
    const btn = document.getElementById(`scSaveBtn_${id}`);
    document.getElementById(`subSavedBadge_${id}`)?.classList.add('hidden');
    if (card) card.classList.add('bg-amber-50/50', 'ring-1', 'ring-amber-300');
    if (btn) {
      btn.disabled = false;
      btn.className = 'px-3 py-1.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shadow-xs transition';
    }
  }

  function updateDirtyBar() {
    const bar = document.getElementById('dirtySaveBar');
    const txt = document.getElementById('dirtyBarText');
    if (!bar || !txt) return;
    if (dirtySubIds.size > 0) {
      txt.textContent = `You have unsaved changes in ${dirtySubIds.size} sub-exam${dirtySubIds.size === 1 ? '' : 's'}`;
      bar.classList.remove('hidden');
    } else {
      bar.classList.add('hidden');
    }
  }

  function discardAllDirty() {
    dirtySubIds.clear();
    updateDirtyBar();
    renderCol2SubExams();
  }

  async function saveAllDirty() {
    const ids = Array.from(dirtySubIds);
    const btn = document.getElementById('saveAllDirtyBtn');
    if (btn) { btn.disabled = true; btn.textContent = 'Saving...'; }
    await Promise.all(ids.map(id => saveSubCardPricing(id)));
    if (btn) { btn.disabled = false; btn.textContent = 'Save All Changes'; }
  }

  function copyFirstRowPricingToAll() {
    const branches = hState.subExams.filter(se => Number(se.exam_category_id) === Number(hState.activeCatId));
    if (branches.length < 2) return showToast('Need at least 2 sub-exams to copy pricing.', 'warn');
    const firstId = branches[0].id;
    const price = document.getElementById(`scPrice_${firstId}`).value;
    const mrp = document.getElementById(`scMrp_${firstId}`).value;
    const val = document.getElementById(`scVal_${firstId}`).value;
    const acc = document.getElementById(`scAcc_${firstId}`).value;
    const buy = document.getElementById(`scBuy_${firstId}`).checked;
    const free1 = document.getElementById(`scFree1_${firstId}`).checked;

    branches.slice(1).forEach(b => {
      document.getElementById(`scAcc_${b.id}`).value = acc;
      const pEl = document.getElementById(`scPrice_${b.id}`);
      pEl.disabled = (acc === 'free');
      pEl.value = price;
      document.getElementById(`scMrp_${b.id}`).value = mrp;
      document.getElementById(`scVal_${b.id}`).value = val;
      document.getElementById(`scBuy_${b.id}`).checked = buy;
      document.getElementById(`scFree1_${b.id}`).checked = free1;
      onRowPriceInput(b.id);
    });
    showToast(`Copied pricing & rules from ${branches[0].sub_exam_code} to all sub-exams.`);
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
      dirtySubIds.delete(Number(id));
      updateDirtyBar();
      const card = document.getElementById(`subCard_${id}`);
      if (card) card.classList.remove('bg-amber-50/50', 'ring-1', 'ring-amber-300');
      btn.textContent = 'Save';
      btn.className = 'px-3 py-1.5 rounded-xl bg-slate-200 text-slate-500 font-extrabold disabled:opacity-60 transition';
      document.getElementById(`subSavedBadge_${id}`)?.classList.remove('hidden');
      showToast('Sub-Exam pricing saved & synced!');
    } catch (err) {
      btn.disabled = false; btn.textContent = 'Save';
      showToast(err.message, 'error');
    }
  }

  function openCatModal(id = 0) {
    const c = id ? hState.categories.find(x => Number(x.id) === Number(id)) : null;
    document.getElementById('catModalTitle').textContent = c ? 'Edit Exam Body' : 'Add Exam Body';
    document.getElementById('cat-id').value = c ? c.id : '';
    document.getElementById('cat-name').value = c ? c.exam_name : '';
    document.getElementById('cat-code').value = c ? c.exam_code : '';
    document.getElementById('cat-logo').value = '';
    const remCb = document.getElementById('cat-remove-logo');
    if (remCb) remCb.checked = false;

    const prevWrap = document.getElementById('catLogoPreviewWrap');
    const prevImg = document.getElementById('catLogoPreviewImg');
    if (c && c.logo) {
      prevImg.src = '../' + c.logo;
      prevWrap.classList.remove('hidden');
    } else {
      prevImg.src = '';
      prevWrap.classList.add('hidden');
    }
    document.getElementById('catModal').classList.remove('hidden');
  }

  function previewCatLogo(input) {
    const prevWrap = document.getElementById('catLogoPreviewWrap');
    const prevImg = document.getElementById('catLogoPreviewImg');
    const remCb = document.getElementById('cat-remove-logo');
    if (remCb) remCb.checked = false;
    if (input.files && input.files[0]) {
      if (input.files[0].size > 2 * 1024 * 1024) {
        showToast('Logo must be 2 MB or smaller.', 'error');
        input.value = '';
        return;
      }
      prevImg.src = URL.createObjectURL(input.files[0]);
      prevWrap.classList.remove('hidden');
    }
  }

  function onToggleRemoveLogo(checked) {
    if (checked) document.getElementById('cat-logo').value = '';
  }

  async function saveExamCategory(e) {
    e.preventDefault();
    const id = Number(document.getElementById('cat-id').value || 0);
    const btn = document.getElementById('catSaveBtn');
    const fd = new FormData();
    fd.append('id', String(id));
    fd.append('exam_name', document.getElementById('cat-name').value.trim());
    fd.append('exam_code', document.getElementById('cat-code').value.trim());
    if (document.getElementById('cat-remove-logo')?.checked) fd.append('remove_logo', '1');
    const fileInput = document.getElementById('cat-logo');
    if (fileInput?.files?.[0]) fd.append('logo', fileInput.files[0]);

    const headers = { 'X-CSRF-Token': CSRF_TOKEN };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;

    btn.disabled = true;
    try {
      const res = await fetch('../api/hierarchy_api.php?action=categories/save', { method: 'POST', headers, body: fd });
      const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
      if (!res.ok || data.success === false) throw new Error(data.error || 'Failed to save exam');
      document.getElementById('catModal').classList.add('hidden');
      hState.activeCatId = Number(data.id || hState.activeCatId);
      showToast(id ? 'Exam body updated!' : 'Exam body created!');
      await loadHierarchy();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      btn.disabled = false;
    }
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
      const btn = document.getElementById('delModalConfirmBtn');
      btn.disabled = true;
      btn.textContent = 'Deleting...';
      try {
        await hFetch('categories/delete', { method: 'POST', body: { id } });
        document.getElementById('deleteConfirmModal').classList.add('hidden');
        showToast('Exam body deleted.');
        await loadHierarchy();
      } catch (err) {
        showToast(err.message || 'Failed to delete exam body.', 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Delete';
      }
    };
    document.getElementById('deleteConfirmModal').classList.remove('hidden');
  }

  function openSubModal(id = 0) {
    const b = id ? hState.subExams.find(x => Number(x.id) === Number(id)) : null;
    document.getElementById('subForm').reset();
    document.getElementById('sub-cat-id').innerHTML = hState.categories.map(c => `<option value="${c.id}">${escapeHtml(c.exam_name)}</option>`).join('');

    document.getElementById('sub-id').value = b ? String(b.id) : '';
    document.getElementById('subModalTitle').textContent = b ? `Edit Sub-Exam: ${b.sub_exam_code}` : 'Add Sub-Exam & Pricing';
    document.getElementById('subSaveBtn').textContent = b ? 'Save Sub-Exam Changes' : '+ Create Sub-Exam & Pricing';

    if (b) {
      document.getElementById('sub-cat-id').value = String(b.exam_category_id);
      document.getElementById('sub-code').value = b.sub_exam_code || '';
      document.getElementById('sub-name').value = b.sub_exam_full_name || '';
      document.getElementById('sub-access').value = b.access_type || 'paid';
      document.getElementById('sub-price').value = String(Number(b.selling_price || 0));
      document.getElementById('sub-mrp').value = String(Number(b.mrp_price || 0));
      const valSel = document.getElementById('sub-validity');
      const valStr = String(b.validity_days || 365);
      if (!Array.from(valSel.options).some(o => o.value === valStr)) {
        valSel.insertAdjacentHTML('beforeend', `<option value="${valStr}">${valStr} Days</option>`);
      }
      valSel.value = valStr;
      document.getElementById('sub-purchasable').checked = Number(b.is_purchasable) === 1;
      document.getElementById('sub-first-free').checked = Number(b.first_paper_free) === 1;
      document.getElementById('sub-active').value = String(Number(b.is_active ?? 1) === 1 ? 1 : 0);
    } else {
      if (hState.activeCatId) document.getElementById('sub-cat-id').value = String(hState.activeCatId);
      document.getElementById('sub-active').value = '1';
    }

    onSubAccessChange();
    if (b && b.access_type !== 'free') {
      document.getElementById('sub-price').value = String(Number(b.selling_price || 0));
      updateFormDiscountBadge();
    }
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
    const id = Number(document.getElementById('sub-id').value || 0);
    const catId = Number(document.getElementById('sub-cat-id').value);
    const accessType = document.getElementById('sub-access').value;
    const sellingPrice = Number(document.getElementById('sub-price').value || 0);
    const mrpPrice = Number(document.getElementById('sub-mrp').value || 0);

    if (accessType === 'paid' && mrpPrice > 0 && sellingPrice > mrpPrice) {
      showToast('Selling Price cannot exceed MRP.', 'error');
      return;
    }

    const btn = document.getElementById('subSaveBtn');
    const origText = btn.textContent;
    btn.disabled = true;
    btn.textContent = 'Saving...';

    try {
      await hFetch('sub_exams/save', {
        method: 'POST',
        body: {
          id,
          exam_category_id: catId,
          sub_exam_code: document.getElementById('sub-code').value.trim(),
          sub_exam_full_name: document.getElementById('sub-name').value.trim(),
          access_type: accessType,
          selling_price: sellingPrice,
          mrp_price: mrpPrice,
          validity_days: Number(document.getElementById('sub-validity').value || 365),
          is_purchasable: document.getElementById('sub-purchasable').checked ? 1 : 0,
          first_paper_free: document.getElementById('sub-first-free').checked ? 1 : 0,
          is_active: Number(document.getElementById('sub-active').value || 1),
        }
      });
      document.getElementById('subModal').classList.add('hidden');
      hState.activeCatId = catId;
      showToast(id ? 'Sub-Exam updated!' : 'Sub-Exam & Pricing created!');
      await loadHierarchy();
    } catch (err) {
      showToast(err.message || 'Failed to save Sub-Exam.', 'error');
    } finally {
      btn.disabled = false;
      btn.textContent = origText;
    }
  }

  function confirmDeleteSubExam(id) {
    const b = hState.subExams.find(x => Number(x.id) === Number(id));
    if (!b) return;
    const paperCount = Number(b.paper_count || 0);
    const questionCount = Number(b.question_count || 0);
    document.getElementById('delModalMsg').textContent = `Delete "${b.sub_exam_code} — ${b.sub_exam_full_name}" (${paperCount} Papers)? This action cannot be undone.`;
    const warn = document.getElementById('delModalWarn');
    if (questionCount > 0 || paperCount > 0) {
      warn.textContent = `Blocked: ${paperCount} Paper(s) and ${questionCount} PYQ(s) are linked. Move/delete them first or Archive this Sub-Exam via Edit.`;
      warn.classList.remove('hidden');
    } else {
      warn.classList.add('hidden');
    }

    document.getElementById('delModalConfirmBtn').onclick = async () => {
      const btn = document.getElementById('delModalConfirmBtn');
      btn.disabled = true;
      btn.textContent = 'Deleting...';
      try {
        await hFetch('delete_sub_exam', { method: 'POST', body: { id } });
        document.getElementById('deleteConfirmModal').classList.add('hidden');
        showToast('Sub-Exam deleted.');
        await loadHierarchy();
      } catch (err) {
        showToast(err.message || 'Failed to delete Sub-Exam.', 'error');
      } finally {
        btn.disabled = false;
        btn.textContent = 'Delete';
      }
    };
    document.getElementById('deleteConfirmModal').classList.remove('hidden');
  }

  window.addEventListener('DOMContentLoaded', () => { loadHierarchy(); });
</script>
