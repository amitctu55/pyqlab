<?php
declare(strict_types=1);
// Studio Tab Partial - included inside admin/exam-studio.php
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  .tb-scope { font-family: 'Plus Jakarta Sans', 'Noto Sans Devanagari', system-ui, sans-serif; }
  .tb-card { background: #FFFFFF; border: 1px solid #E2E8F0; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); }
</style>

<div class="tb-scope space-y-6">
  <!-- Header -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Step 3 • Year-Wise Papers &amp; Question Assembly</div>
      <h1 class="text-2xl font-extrabold text-[#0A3D2E] tracking-tight">Test &amp; Exam Builder</h1>
      <p class="text-xs text-slate-500 mt-0.5">Configure year-wise papers, bulk-generate 2011–2026 series, and inspect attached questions.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="exam-studio.php?tab=taxonomy" class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:border-[#0A3D2E] text-[#0A3D2E] text-xs font-extrabold transition">
        &larr; Hierarchy &amp; Pricing
      </a>
      <button type="button" onclick="bulkGenerateYears()" class="px-4 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 text-xs font-extrabold transition">
        Bulk Generate Years 2011–2026
      </button>
    </div>
  </div>

  <!-- Guided 2-Tab Builder Card -->
  <section class="tb-card rounded-2xl overflow-hidden">
    <div class="px-5 py-3.5 bg-slate-50/80 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <div class="flex items-center gap-2">
        <button type="button" id="tbTabBtn1" onclick="switchBuilderTab(1)" class="px-4 py-2 rounded-xl bg-[#0A3D2E] text-white text-xs font-extrabold transition">
          Tab 1 — Paper Settings
        </button>
        <button type="button" id="tbTabBtn2" onclick="switchBuilderTab(2)" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-[#0A3D2E] text-xs font-extrabold transition">
          Tab 2 — Question Picker &amp; Preview
        </button>
      </div>
      <span id="tbActivePaperBadge" class="hidden px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] font-extrabold"></span>
    </div>

    <!-- Tab 1: Paper Settings -->
    <div id="tbTab1" class="p-5 sm:p-6">
      <div id="ypEditBanner" class="hidden mb-4 rounded-xl bg-amber-50 border border-amber-200 px-4 py-2.5 text-xs font-extrabold text-amber-900 flex items-center justify-between">
        <span id="ypEditBannerText">Editing Paper</span>
        <button type="button" onclick="resetPaperForm()" class="text-amber-700 underline">Cancel Edit</button>
      </div>
      <form id="yearPaperForm" onsubmit="saveYearPaper(event)" class="space-y-4 text-xs">
        <input type="hidden" id="yp-id" value="">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">1. Exam Category *</label>
            <select id="yp-cat" required onchange="onFormCatChange()" class="w-full rounded-xl border border-slate-200 p-2.5 bg-white font-bold text-[#0A3D2E]"></select>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">2. Sub-Exam *</label>
            <select id="yp-sub" required onchange="autoFillPaperTitle()" class="w-full rounded-xl border border-slate-200 p-2.5 bg-white font-bold text-[#0A3D2E]"></select>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">3. Paper Year *</label>
            <input id="yp-year" type="number" list="paper-years" min="1900" max="2100" step="1" required
                   placeholder="e.g., 2024" oninput="autoFillPaperTitle()" onchange="autoFillPaperTitle()"
                   class="w-full rounded-xl border border-slate-200 p-2.5 bg-white font-bold text-[#0A3D2E]">
            <datalist id="paper-years"></datalist>
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">4. Paper Title *</label>
            <input id="yp-title" required placeholder="e.g. UPSC CSE 2024 Paper" class="w-full rounded-xl border border-slate-200 p-2.5 font-semibold text-[#0A3D2E]">
          </div>
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-5 gap-3">
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Duration (Mins)</label>
            <input id="yp-dur" type="number" min="10" max="360" value="120" required class="w-full rounded-xl border border-slate-200 p-2.5">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Total Marks</label>
            <input id="yp-marks" type="number" step="0.5" value="200" required class="w-full rounded-xl border border-slate-200 p-2.5">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Negative Marking</label>
            <input id="yp-neg" type="number" step="0.01" min="0" value="0.66" required class="w-full rounded-xl border border-slate-200 p-2.5">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Optional Paper Fee (₹)</label>
            <input id="yp-price" type="number" step="1" min="0" placeholder="Leave blank = Sub-Exam" class="w-full rounded-xl border border-slate-200 p-2.5">
          </div>
          <div>
            <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status</label>
            <select id="yp-status" class="w-full rounded-xl border border-slate-200 p-2.5 bg-white font-bold">
              <option value="published">Published</option>
              <option value="draft">Draft</option>
            </select>
          </div>
        </div>

        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-100">
          <div class="flex flex-wrap items-center gap-4">
            <label class="inline-flex items-center gap-2 font-bold text-emerald-800 cursor-pointer">
              <input type="checkbox" id="yp-free-trial" class="w-4 h-4 rounded accent-[#0A3D2E]">
              <span>1st Paper Free (Free Trial)</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold text-[#0A3D2E] cursor-pointer">
              <input type="checkbox" id="yp-is-live" checked class="w-4 h-4 rounded accent-emerald-600">
              <span>Live on Test Series</span>
            </label>
          </div>
          <div class="flex items-center gap-2">
            <button type="button" id="yp-cancel-btn" onclick="resetPaperForm()" class="hidden px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel Edit</button>
            <button type="submit" id="yp-submit-btn" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shadow-xs transition">
              Create Year Paper
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Tab 2: Question Manager & Preview -->
    <div id="tbTab2" class="hidden p-5 sm:p-6 text-xs">
      <div class="grid lg:grid-cols-12 gap-5">
        <!-- Left: Filterable PYQ Bank -->
        <div class="lg:col-span-4 space-y-3 border border-slate-200 rounded-2xl p-4 bg-slate-50/50">
          <div class="flex items-center justify-between gap-2">
            <h3 class="font-extrabold text-[#0A3D2E]">PYQ Bank</h3>
            <input id="qpSearch" oninput="loadPickerQuestions()" placeholder="Search bank..." class="rounded-lg border border-slate-200 px-2.5 py-1.5 bg-white w-36">
          </div>
          <div id="qpBankList" class="max-h-[34rem] overflow-y-auto space-y-2 pr-1">
            <div class="text-center text-slate-400 py-8">Select a paper below or click "Manage Questions" to inspect its bank.</div>
          </div>
        </div>

        <!-- Right: Attached Questions in Selected Paper -->
        <div class="lg:col-span-8 space-y-3 border border-slate-200 rounded-2xl p-4 bg-white">
          <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
            <div>
              <h3 class="font-extrabold text-[#0A3D2E] text-sm" id="qpPaperTitle">Attached Questions</h3>
              <span class="text-[11px] text-slate-500 font-semibold" id="qpPaperMeta">0 Questions</span>
            </div>
            <div class="flex flex-wrap items-center gap-2">
              <input id="qpAttachedSearch" oninput="renderAttachedQuestions()" placeholder="Filter Q# or text..." class="rounded-lg border border-slate-200 px-2.5 py-1.5 bg-slate-50 w-40">
              <button type="button" onclick="openPaperPreviewModal(pbState.activePaperId)" class="px-3 py-1.5 rounded-lg bg-[#0A3D2E] hover:bg-emerald-900 text-white font-bold transition">
                View Paper Preview
              </button>
              <a id="qpUploadLink" href="exam-studio.php?tab=questions" class="px-3 py-1.5 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white font-bold transition">
                + Upload New
              </a>
            </div>
          </div>
          <div id="qpAttachedList" class="max-h-[34rem] overflow-y-auto space-y-3 pr-1"></div>
        </div>
      </div>
    </div>
  </section>

  <!-- Test Library View -->
  <section class="space-y-4">
    <div class="tb-card rounded-2xl p-4 flex flex-wrap items-center justify-between gap-3">
      <div>
        <h2 class="text-base font-extrabold text-[#0A3D2E]">Year-Wise Paper Library</h2>
        <p class="text-xs text-slate-500" id="papers-summary-label">Loading papers...</p>
      </div>
      <div class="flex flex-wrap items-center gap-2 text-xs">
        <div class="inline-flex rounded-xl bg-slate-100 p-1 font-bold" id="libQFilterPills">
          <button type="button" onclick="setLibQFilter('all')" data-qf="all" class="px-2.5 py-1 rounded-lg bg-[#0A3D2E] text-white transition">All</button>
          <button type="button" onclick="setLibQFilter('uploaded')" data-qf="uploaded" class="px-2.5 py-1 rounded-lg text-slate-600 hover:text-[#0A3D2E] transition">Uploaded (&gt;0 Qs)</button>
          <button type="button" onclick="setLibQFilter('empty')" data-qf="empty" class="px-2.5 py-1 rounded-lg text-slate-600 hover:text-[#0A3D2E] transition">Empty (0 Qs)</button>
        </div>

        <select id="filter-cat" onchange="onFilterCatChange()" class="rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold text-[#0A3D2E]">
          <option value="">All Exam Categories</option>
        </select>
        <select id="filter-sub" onchange="loadPapersGrid()" class="rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold text-[#0A3D2E]">
          <option value="">All Sub-Exams</option>
        </select>

        <div class="inline-flex rounded-xl border border-slate-200 bg-white p-0.5 font-bold" id="libViewToggle">
          <button type="button" onclick="setLibViewMode('list')" data-vm="list" title="List View" class="px-2.5 py-1.5 rounded-lg bg-[#0A3D2E] text-white transition">☰ List</button>
          <button type="button" onclick="setLibViewMode('grid')" data-vm="grid" title="Grid View" class="px-2.5 py-1.5 rounded-lg text-slate-600 hover:text-[#0A3D2E] transition">⊞ Grid</button>
        </div>
      </div>
    </div>

    <div id="papers-list-wrap" class="tb-card rounded-2xl overflow-hidden">
      <div class="p-8 text-center text-xs text-slate-400">Loading papers...</div>
    </div>
    <div id="papers-grid" class="hidden grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4"></div>
  </section>
</div>

<!-- Modal: Edit Attached Question -->
<div id="stEditQModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[90vh] overflow-y-auto p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 class="text-base font-extrabold text-[#0A3D2E]">Edit Question</h3>
      <button type="button" onclick="document.getElementById('stEditQModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form onsubmit="saveEditedQuestion(event)" class="space-y-3 text-xs">
      <input type="hidden" id="eq-id">
      <input type="hidden" id="eq-paper-id">
      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Question #</label>
          <input id="eq-num" required class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Subject</label>
          <select id="eq-subject" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold">
            <option value="History">History</option>
            <option value="Polity">Polity</option>
            <option value="Geography">Geography</option>
            <option value="Economy">Economy</option>
            <option value="Science and Technology">Science and Technology</option>
            <option value="Environment">Environment</option>
            <option value="Current Affairs">Current Affairs</option>
          </select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Status</label>
          <select id="eq-status" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold">
            <option value="published">Published</option>
            <option value="draft">Draft</option>
          </select>
        </div>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Question (English) *</label>
        <textarea id="eq-q-en" rows="3" required class="w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Question (हिंदी)</label>
        <textarea id="eq-q-hi" rows="2" class="w-full rounded-xl border border-slate-200 px-3 py-2"></textarea>
      </div>
      <div class="grid sm:grid-cols-2 gap-2.5">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Option A</label>
          <input id="eq-opt-a" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Option B</label>
          <input id="eq-opt-b" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Option C</label>
          <input id="eq-opt-c" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Option D</label>
          <input id="eq-opt-d" required class="w-full rounded-xl border border-slate-200 px-3 py-2">
        </div>
      </div>
      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Correct Answer</label>
          <select id="eq-correct" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-extrabold text-emerald-700">
            <option value="A">A</option>
            <option value="B">B</option>
            <option value="C">C</option>
            <option value="D">D</option>
          </select>
        </div>
        <div class="col-span-2">
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Explanation</label>
          <input id="eq-exp-en" class="w-full rounded-xl border border-slate-200 px-3 py-2">
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('stEditQModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-5 py-2 rounded-xl bg-[#0A3D2E] text-white font-extrabold">Save Question</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Read-Only Paper Preview -->
<div id="stPaperPreviewModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-[#F8FAFC] rounded-2xl max-w-4xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
    <div class="bg-[#0A3D2E] text-white px-6 py-4 flex items-center justify-between gap-3">
      <div>
        <h3 id="pvPaperTitle" class="text-base font-extrabold">Paper Preview</h3>
        <div id="pvPaperMeta" class="text-[11px] text-emerald-200"></div>
      </div>
      <button type="button" onclick="document.getElementById('stPaperPreviewModal').classList.add('hidden')" class="text-xl font-bold text-white/80 hover:text-white">&times;</button>
    </div>
    <div id="pvPaperBody" class="p-5 overflow-y-auto space-y-3 flex-1"></div>
  </div>
</div>

<script>
  let pbState = { categories: [], subExams: [], papers: [], activePaperId: 0, attachedQuestions: [], qFilter: 'all', viewMode: 'list' };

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

  function switchBuilderTab(num) {
    const isT1 = num === 1;
    document.getElementById('tbTab1').classList.toggle('hidden', !isT1);
    document.getElementById('tbTab2').classList.toggle('hidden', isT1);
    document.getElementById('tbTabBtn1').className = isT1
      ? 'px-4 py-2 rounded-xl bg-[#0A3D2E] text-white text-xs font-extrabold transition'
      : 'px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-[#0A3D2E] text-xs font-extrabold transition';
    document.getElementById('tbTabBtn2').className = !isT1
      ? 'px-4 py-2 rounded-xl bg-[#0A3D2E] text-white text-xs font-extrabold transition'
      : 'px-4 py-2 rounded-xl bg-white border border-slate-200 text-slate-600 hover:text-[#0A3D2E] text-xs font-extrabold transition';
    if (!isT1) loadPickerQuestions();
  }

  function populateYearsDropdown() {
    const dl = document.getElementById('paper-years');
    const inp = document.getElementById('yp-year');
    const years = [];
    for (let y = 2026; y >= 2011; y--) years.push(y);
    if (dl) {
      dl.innerHTML = years.map(y => `<option value="${y}"></option>`).join('');
    }
    if (inp && !inp.value) {
      inp.value = '2024';
    }
  }

  async function initPaperBuilder() {
    populateYearsDropdown();
    const tree = await hFetch('tree');
    pbState.categories = tree.categories || [];
    pbState.subExams = tree.sub_exams || [];

    const urlParams = new URLSearchParams(window.location.search);
    const preCat = urlParams.get('exam_category_id') || '';
    const preSub = urlParams.get('sub_exam_id') || '';

    const ypCat = document.getElementById('yp-cat');
    const fltCat = document.getElementById('filter-cat');
    const catOpts = pbState.categories.map(c => `<option value="${c.id}">${escapeHtml(c.exam_name)}</option>`).join('');
    ypCat.innerHTML = catOpts;
    fltCat.innerHTML = `<option value="">All Exam Categories</option>${catOpts}`;

    if (preCat && pbState.categories.some(c => String(c.id) === preCat)) {
      ypCat.value = preCat;
      fltCat.value = preCat;
    }
    onFormCatChange(preSub);
    onFilterCatChange(preSub);
  }

  function onFormCatChange(preSubId = '') {
    const catId = Number(document.getElementById('yp-cat').value);
    const subs = pbState.subExams.filter(s => Number(s.exam_category_id) === catId);
    const ypSub = document.getElementById('yp-sub');
    ypSub.innerHTML = subs.map(s => `<option value="${s.id}">${escapeHtml(s.sub_exam_code)} — ${escapeHtml(s.sub_exam_full_name)}</option>`).join('');
    if (preSubId && subs.some(s => String(s.id) === String(preSubId))) ypSub.value = String(preSubId);
    autoFillPaperTitle();
  }

  function autoFillPaperTitle() {
    if (document.getElementById('yp-id').value) return;
    const catId = Number(document.getElementById('yp-cat').value);
    const subId = Number(document.getElementById('yp-sub').value);
    const year = String(document.getElementById('yp-year').value || '').trim();
    const cat = pbState.categories.find(c => Number(c.id) === catId);
    const sub = pbState.subExams.find(s => Number(s.id) === subId);
    if (cat && sub && /^\d{4}$/.test(year)) {
      document.getElementById('yp-title').value = `${cat.exam_code} ${sub.sub_exam_code} ${year} Paper`;
    }
  }

  function onFilterCatChange(preSubId = '') {
    const catId = Number(document.getElementById('filter-cat').value || 0);
    const subs = catId ? pbState.subExams.filter(s => Number(s.exam_category_id) === catId) : pbState.subExams;
    const fltSub = document.getElementById('filter-sub');
    fltSub.innerHTML = `<option value="">All Sub-Exams</option>` + subs.map(s => `<option value="${s.id}">${escapeHtml(s.exam_code)} • ${escapeHtml(s.sub_exam_code)}</option>`).join('');
    if (preSubId && subs.some(s => String(s.id) === String(preSubId))) fltSub.value = String(preSubId);
    loadPapersGrid();
  }

  function setLibQFilter(mode) {
    pbState.qFilter = mode;
    document.querySelectorAll('#libQFilterPills [data-qf]').forEach(btn => {
      const act = btn.dataset.qf === mode;
      btn.className = act ? 'px-2.5 py-1 rounded-lg bg-[#0A3D2E] text-white transition' : 'px-2.5 py-1 rounded-lg text-slate-600 hover:text-[#0A3D2E] transition';
    });
    renderPapersLibrary();
  }

  function setLibViewMode(mode) {
    pbState.viewMode = mode;
    document.querySelectorAll('#libViewToggle [data-vm]').forEach(btn => {
      const act = btn.dataset.vm === mode;
      btn.className = act ? 'px-2.5 py-1.5 rounded-lg bg-[#0A3D2E] text-white transition' : 'px-2.5 py-1.5 rounded-lg text-slate-600 hover:text-[#0A3D2E] transition';
    });
    document.getElementById('papers-list-wrap').classList.toggle('hidden', mode !== 'list');
    document.getElementById('papers-grid').classList.toggle('hidden', mode !== 'grid');
    renderPapersLibrary();
  }

  async function loadPapersGrid() {
    const catId = document.getElementById('filter-cat').value;
    const subId = document.getElementById('filter-sub').value;
    const params = new URLSearchParams();
    if (catId) params.set('exam_category_id', catId);
    if (subId) params.set('sub_exam_id', subId);

    const data = await hFetch('papers/list', { query: params.toString() });
    pbState.papers = data.papers || [];
    if (!pbState.activePaperId && pbState.papers.length) pbState.activePaperId = Number(pbState.papers[0].id);
    renderPapersLibrary();
  }

  function getPaperUploadBadge(p) {
    const qCnt = Number(p.question_count || 0);
    const pdfUrl = String(p.pdf_asset_url || '').trim();
    if (pdfUrl !== '') {
      return `<a href="../${escapeHtml(pdfUrl)}" target="_blank" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-indigo-50 border border-indigo-200 text-indigo-700 hover:bg-indigo-100 text-[10px] font-extrabold transition" title="Open uploaded source PDF">PDF Uploaded</a>`;
    }
    if (qCnt > 0) {
      return `<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-700 text-[10px] font-extrabold" title="Questions attached; no source PDF file">Qs Attached (No PDF)</span>`;
    }
    return `<span class="inline-flex items-center px-2 py-0.5 rounded-full bg-slate-100 border border-slate-200 text-slate-500 text-[10px] font-bold">Not Uploaded</span>`;
  }

  function renderPapersLibrary() {
    const filtered = pbState.papers.filter(p => {
      const qCnt = Number(p.question_count || 0);
      if (pbState.qFilter === 'uploaded') return qCnt > 0;
      if (pbState.qFilter === 'empty') return qCnt === 0;
      return true;
    });

    document.getElementById('papers-summary-label').textContent = `${filtered.length} of ${pbState.papers.length} Year-Wise Paper(s)`;

    const listWrap = document.getElementById('papers-list-wrap');
    const grid = document.getElementById('papers-grid');

    if (!filtered.length) {
      const emptyHtml = '<div class="p-8 text-center text-xs text-slate-400">No year-wise papers match this filter.</div>';
      listWrap.innerHTML = emptyHtml;
      grid.innerHTML = `<div class="col-span-full tb-card rounded-2xl">${emptyHtml}</div>`;
      return;
    }

    // List View (Table)
    listWrap.innerHTML = `
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs border-collapse">
          <thead class="bg-[#F8FAFC] border-b border-[#E2E8F0] text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
            <tr>
              <th class="px-4 py-3 whitespace-nowrap">Exam &amp; Year</th>
              <th class="px-4 py-3">Paper Title</th>
              <th class="px-4 py-3 whitespace-nowrap">Questions</th>
              <th class="px-4 py-3 whitespace-nowrap">Specs</th>
              <th class="px-4 py-3 whitespace-nowrap">Status</th>
              <th class="px-4 py-3 text-right whitespace-nowrap">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-[#E2E8F0] bg-white">
            ${filtered.map(p => {
              const isLive = Number(p.is_live ?? (p.status === 'published' ? 1 : 0)) === 1;
              const isFree = Number(p.is_free_trial) === 1;
              const qCnt = Number(p.question_count || 0);
              const pPrice = p.paper_price !== null && Number(p.paper_price) > 0 ? Number(p.paper_price) : 0;
              const accessTag = isFree ? '1st Paper Free' : (pPrice > 0 ? `₹${pPrice.toFixed(0)} / Paper` : 'Sub-Exam / Pass');
              return `
                <tr class="hover:bg-slate-50/80 transition">
                  <td class="px-4 py-3 whitespace-nowrap">
                    <div class="flex items-center gap-1.5">
                      <span class="px-2 py-0.5 rounded bg-[#0A3D2E] text-white text-[10px] font-extrabold uppercase">${escapeHtml(p.exam_code)} &bull; ${escapeHtml(p.sub_exam_code)}</span>
                      <span class="font-extrabold text-[#0F172A]">${p.paper_year}</span>
                    </div>
                  </td>
                  <td class="px-4 py-3">
                    <div class="font-extrabold text-[#0F172A]">${escapeHtml(p.paper_title)}</div>
                    <div class="flex flex-wrap items-center gap-1.5 mt-1">
                      <span class="text-[10px] font-bold ${isFree ? 'text-emerald-700' : 'text-slate-500'}">${accessTag}</span>
                      ${getPaperUploadBadge(p)}
                    </div>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold ${qCnt > 0 ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-50 text-amber-700 border border-amber-200'}">
                      ${qCnt} Qs
                    </span>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap text-[11px] font-semibold text-slate-600">
                    ${p.duration_mins}m &bull; ${Number(p.total_marks).toFixed(0)}M &bull; -${p.negative_marks}
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap">
                    <button type="button" onclick="togglePaperLive(${p.id}, ${isLive ? 0 : 1})"
                            title="Click to toggle Live / Draft on test-series.php"
                            class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border transition ${isLive ? 'bg-emerald-100 border-emerald-300 text-emerald-800 hover:bg-emerald-200' : 'bg-amber-50 border-amber-200 text-amber-800 hover:bg-amber-100'}">
                      ${isLive ? '● LIVE' : 'Draft'}
                    </button>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap text-right">
                    <div class="inline-flex items-center gap-1.5">
                      <a href="exam-studio.php?tab=questions&paper_id=${p.id}"
                         class="px-2.5 py-1 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-[11px] font-extrabold transition">
                        + Upload
                      </a>
                      <button type="button" onclick="openPickerForPaper(${p.id})"
                              class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-[#0A3D2E] text-[#0A3D2E] text-[11px] font-bold transition">
                        Manage Qs
                      </button>
                      <button type="button" onclick="editYearPaper(${p.id})"
                              class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] text-[11px] font-bold transition">
                        Edit
                      </button>
                      <button type="button" onclick="cloneYearPaper(${p.id})"
                              class="px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 text-[11px] font-bold transition">
                        Clone
                      </button>
                      <button type="button" onclick="deleteYearPaper(${p.id})"
                              class="px-2 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 text-[11px] font-bold transition">
                        Delete
                      </button>
                    </div>
                  </td>
                </tr>
              `;
            }).join('')}
          </tbody>
        </table>
      </div>
    `;

    // Grid View (Optional toggle)
    grid.innerHTML = filtered.map(p => {
      const isLive = Number(p.is_live ?? (p.status === 'published' ? 1 : 0)) === 1;
      const isFree = Number(p.is_free_trial) === 1;
      const pPrice = p.paper_price !== null && Number(p.paper_price) > 0 ? Number(p.paper_price) : 0;
      const accessBadge = isFree
        ? '1st Paper Free'
        : (pPrice > 0 ? `₹${pPrice.toFixed(0)} / Paper` : 'Sub-Exam / Pass');
      return `
        <article class="tb-card rounded-2xl hover:border-[#F97316] p-5 flex flex-col justify-between space-y-4 transition">
          <div class="space-y-2.5">
            <div class="flex items-center justify-between gap-2">
              <div class="flex flex-wrap items-center gap-1.5">
                <span class="px-2 py-0.5 rounded bg-[#0A3D2E] text-white text-[10px] font-extrabold uppercase">${escapeHtml(p.exam_code)} &bull; ${escapeHtml(p.sub_exam_code)}</span>
                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 text-[10px] font-extrabold">${p.paper_year}</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold ${isFree ? 'bg-emerald-100 text-emerald-800' : 'bg-indigo-50 text-indigo-700'}">
                  ${accessBadge}
                </span>
              </div>
              <button type="button" onclick="togglePaperLive(${p.id}, ${isLive ? 0 : 1})"
                      title="Click to toggle Live / Draft on test-series.php"
                      class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold border transition ${isLive ? 'bg-emerald-100 border-emerald-300 text-emerald-800 hover:bg-emerald-200' : 'bg-slate-100 border-slate-300 text-slate-600 hover:bg-slate-200'}">
                ${isLive ? '● LIVE' : '○ DRAFT'}
              </button>
            </div>

            <div class="flex items-start gap-3">
              <div class="w-10 h-12 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center text-lg shrink-0">📄</div>
              <div class="min-w-0">
                <h3 class="font-extrabold text-sm text-[#0A3D2E] leading-snug">${escapeHtml(p.paper_title)}</h3>
                <div class="flex flex-wrap items-center gap-1.5 mt-1">
                  <span class="text-[11px] font-bold ${Number(p.question_count || 0) > 0 ? 'text-emerald-700' : 'text-slate-500'}">${p.question_count} Question(s)</span>
                  ${getPaperUploadBadge(p)}
                </div>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 font-semibold pt-1">
              <span>${p.duration_mins} Mins</span> •
              <span>${Number(p.total_marks).toFixed(0)} Marks</span> •
              <span>-${p.negative_marks} Neg</span>
            </div>
          </div>

          <div class="pt-3 border-t border-slate-100 grid grid-cols-2 gap-2 text-xs">
            ${Number(p.question_count) > 0 ? `
              <button type="button" onclick="openPickerForPaper(${p.id})"
                      class="col-span-2 text-center py-2 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white font-extrabold transition">
                View &amp; Manage Questions (${p.question_count}) &rarr;
              </button>
              <button type="button" onclick="editYearPaper(${p.id})" class="py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] font-bold">Edit Paper</button>
              <a href="exam-studio.php?tab=questions&paper_id=${p.id}" class="text-center py-1.5 rounded-lg bg-orange-50 hover:bg-orange-100 text-[#F97316] font-bold">+ Add More</a>
              <button type="button" onclick="openPaperPreviewModal(${p.id})" class="py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold">Preview Paper</button>
              <button type="button" onclick="cloneYearPaper(${p.id})" class="py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold">Clone</button>
              <button type="button" onclick="deleteYearPaper(${p.id})" class="col-span-2 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 font-bold">Delete Paper</button>
            ` : `
              <a href="exam-studio.php?tab=questions&paper_id=${p.id}"
                 class="col-span-2 text-center py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">
                + Upload Questions &rarr;
              </a>
              <button type="button" onclick="openPickerForPaper(${p.id})" class="py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold">Manage Questions</button>
              <button type="button" onclick="editYearPaper(${p.id})" class="py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] font-bold">Edit Paper</button>
              <button type="button" onclick="cloneYearPaper(${p.id})" class="py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold">Clone</button>
              <button type="button" onclick="deleteYearPaper(${p.id})" class="py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 font-bold">Delete</button>
            `}
          </div>
        </article>
      `;
    }).join('');
  }

  async function openPickerForPaper(paperId) {
    pbState.activePaperId = Number(paperId);
    const p = pbState.papers.find(x => Number(x.id) === Number(paperId));
    const badge = document.getElementById('tbActivePaperBadge');
    if (p && badge) {
      badge.textContent = `Active: ${p.paper_title}`;
      badge.classList.remove('hidden');
    }
    switchBuilderTab(2);
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  async function loadPickerQuestions() {
    const p = pbState.papers.find(x => Number(x.id) === pbState.activePaperId);
    document.getElementById('qpPaperTitle').textContent = p ? p.paper_title : 'Attached Questions';
    document.getElementById('qpUploadLink').href = p ? `exam-studio.php?tab=questions&paper_id=${p.id}` : 'exam-studio.php?tab=questions';

    const q = document.getElementById('qpSearch').value.trim();
    const [bankRes, attRes] = await Promise.all([
      hFetch('questions/list', { query: q ? `q=${encodeURIComponent(q)}` : '' }),
      pbState.activePaperId ? hFetch('questions/list', { query: `paper_id=${pbState.activePaperId}` }) : Promise.resolve({ questions: [] }),
    ]);

    const attached = (attRes.questions || []).slice().sort((a, b) => {
      const na = parseInt(String(a.question_number || '').replace(/\D+/g, ''), 10) || a.id;
      const nb = parseInt(String(b.question_number || '').replace(/\D+/g, ''), 10) || b.id;
      return na - nb || (a.id - b.id);
    });
    pbState.attachedQuestions = attached;
    const attIds = new Set(attached.map(x => Number(x.id)));
    document.getElementById('qpPaperMeta').textContent = `${attached.length} Question(s) Attached`;

    renderAttachedQuestions();

    const bank = (bankRes.questions || []).filter(b => !attIds.has(Number(b.id))).slice(0, 40);
    document.getElementById('qpBankList').innerHTML = bank.length
      ? bank.map(b => `
          <div class="p-2.5 rounded-xl bg-white border border-slate-200 flex items-center justify-between gap-2">
            <div class="truncate flex-1"><span class="font-bold text-slate-400 mr-1">#${b.id}</span>${escapeHtml(b.question_en)}</div>
            <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-800 text-[10px] font-bold shrink-0">${escapeHtml(b.subject_name)}</span>
          </div>
        `).join('')
      : '<div class="text-center text-slate-400 py-8">No additional questions found.</div>';
  }

  function renderAttachedQuestions() {
    const q = (document.getElementById('qpAttachedSearch')?.value || '').trim().toLowerCase();
    const list = pbState.attachedQuestions.filter(a => {
      if (!q) return true;
      return (String(a.question_number || '') + ' ' + String(a.question_en || '') + ' ' + String(a.question_hi || '') + ' ' + String(a.subject_name || '')).toLowerCase().includes(q);
    });

    const wrap = document.getElementById('qpAttachedList');
    if (!list.length) {
      wrap.innerHTML = '<div class="text-center text-slate-400 py-8">No attached questions match your filter.</div>';
      return;
    }

    wrap.innerHTML = list.map(a => {
      const optsEn = (a.options && a.options.en) ? a.options.en : (a.options || {});
      const corr = String(a.correct_option || '').toUpperCase();
      const optsHtml = ['A', 'B', 'C', 'D'].filter(k => optsEn[k]).map(k => {
        const isC = k === corr;
        return `<div class="px-2.5 py-1 rounded-lg border text-[11px] ${isC ? 'bg-emerald-50 border-emerald-300 text-emerald-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'}">
          <span class="font-extrabold mr-1">${k})</span>${escapeHtml(optsEn[k])}${isC ? ' <span class="ml-1 text-emerald-700">✓</span>' : ''}
        </div>`;
      }).join('');

      return `
        <div class="p-3.5 rounded-xl border border-slate-200 bg-[#F8FAFC] space-y-2.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <div class="flex items-center gap-1.5">
              <span class="px-2 py-0.5 rounded bg-[#0A3D2E] text-white text-[10px] font-extrabold">${escapeHtml(a.question_number || ('#' + a.id))}</span>
              <span class="px-2 py-0.5 rounded-full bg-white border border-slate-200 text-[10px] font-bold text-slate-700">${escapeHtml(a.subject_name || 'General')}</span>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${a.status === 'published' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">${escapeHtml(a.status || 'published')}</span>
            </div>
            <div class="flex items-center gap-1.5">
              <button type="button" onclick="openEditQuestionModal(${a.id})" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 hover:border-[#0A3D2E] text-[#0A3D2E] font-bold">Edit Question</button>
              <button type="button" onclick="deleteAttachedQuestion(${a.id})" class="px-2.5 py-1 rounded-lg bg-rose-50 border border-rose-200 hover:bg-rose-100 text-rose-700 font-bold">Delete</button>
            </div>
          </div>
          <div class="text-xs font-semibold text-[#0F172A] whitespace-pre-line">${escapeHtml(a.question_en || '')}</div>
          ${a.question_hi ? `<div class="text-[11px] text-slate-600 whitespace-pre-line border-l-2 border-amber-300 pl-2">${escapeHtml(a.question_hi)}</div>` : ''}
          <div class="grid sm:grid-cols-2 gap-1.5">${optsHtml}</div>
          ${a.explanation_en ? `<div class="text-[11px] text-emerald-900 bg-emerald-50/70 border border-emerald-200 rounded-lg p-2"><strong>Explanation:</strong> ${escapeHtml(a.explanation_en)}</div>` : ''}
        </div>
      `;
    }).join('');
  }

  async function saveYearPaper(e) {
    e.preventDefault();
    const rawYear = String(document.getElementById('yp-year').value || '').trim();
    const yearNum = Number(rawYear);
    if (!/^\d{4}$/.test(rawYear) || yearNum < 1900 || yearNum > 2100) {
      showToast('Please enter a valid 4-digit Paper Year (1900–2100).', 'error');
      return;
    }
    const body = {
      id: Number(document.getElementById('yp-id').value || 0),
      exam_category_id: Number(document.getElementById('yp-cat').value),
      sub_exam_id: Number(document.getElementById('yp-sub').value),
      paper_year: yearNum,
      paper_title: document.getElementById('yp-title').value.trim(),
      duration_mins: Number(document.getElementById('yp-dur').value),
      total_marks: Number(document.getElementById('yp-marks').value),
      negative_marks: Number(document.getElementById('yp-neg').value),
      is_free_trial: document.getElementById('yp-free-trial').checked ? 1 : 0,
      is_live: document.getElementById('yp-is-live').checked ? 1 : 0,
      paper_price: document.getElementById('yp-price').value !== '' ? Number(document.getElementById('yp-price').value) : null,
      status: document.getElementById('yp-status').value,
    };
    try {
      await hFetch('papers/save', { method: 'POST', body });
      showToast(body.id ? 'Year paper updated!' : 'Year paper created!');
      resetPaperForm();
      await loadPapersGrid();
    } catch (err) { showToast(err.message, 'error'); }
  }

  function editYearPaper(id) {
    const p = pbState.papers.find(x => Number(x.id) === Number(id));
    if (!p) return;
    switchBuilderTab(1);
    document.getElementById('yp-id').value = String(p.id);
    document.getElementById('yp-cat').value = String(p.exam_category_id);
    onFormCatChange(p.sub_exam_id);

    const yrInput = document.getElementById('yp-year');
    if (yrInput) yrInput.value = String(p.paper_year);
    document.getElementById('yp-title').value = p.paper_title || '';
    document.getElementById('yp-dur').value = p.duration_mins || 120;
    document.getElementById('yp-marks').value = p.total_marks || 200;
    document.getElementById('yp-neg').value = p.negative_marks ?? 0.66;
    document.getElementById('yp-price').value = (p.paper_price !== null && Number(p.paper_price) > 0) ? Number(p.paper_price) : '';
    document.getElementById('yp-free-trial').checked = Number(p.is_free_trial) === 1;
    document.getElementById('yp-is-live').checked = Number(p.is_live ?? (p.status === 'published' ? 1 : 0)) === 1;
    document.getElementById('yp-status').value = p.status || 'published';
    document.getElementById('yp-submit-btn').textContent = 'Update Year Paper';
    document.getElementById('yp-cancel-btn').classList.remove('hidden');

    const banner = document.getElementById('ypEditBanner');
    const bannerTxt = document.getElementById('ypEditBannerText');
    if (banner && bannerTxt) {
      bannerTxt.textContent = `Editing Paper #${p.id}: ${p.paper_title} (${p.question_count} Qs preserved)`;
      banner.classList.remove('hidden');
    }
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function cloneYearPaper(id) {
    editYearPaper(id);
    document.getElementById('yp-id').value = '';
    document.getElementById('yp-title').value += ' (Copy)';
    document.getElementById('yp-submit-btn').textContent = 'Create Cloned Paper';
    document.getElementById('ypEditBanner')?.classList.add('hidden');
  }

  function resetPaperForm() {
    document.getElementById('yp-id').value = '';
    document.getElementById('yp-price').value = '';
    document.getElementById('yp-is-live').checked = true;
    document.getElementById('yp-submit-btn').textContent = 'Create Year Paper';
    document.getElementById('yp-cancel-btn').classList.add('hidden');
    document.getElementById('ypEditBanner')?.classList.add('hidden');
    autoFillPaperTitle();
  }

  function openEditQuestionModal(qId) {
    const q = pbState.attachedQuestions.find(x => Number(x.id) === Number(qId));
    if (!q) return;
    const optsEn = (q.options && q.options.en) ? q.options.en : (q.options || {});
    document.getElementById('eq-id').value = String(q.id);
    document.getElementById('eq-paper-id').value = String(q.paper_id);
    document.getElementById('eq-num').value = q.question_number || '';
    document.getElementById('eq-subject').value = q.subject_name || 'Polity';
    document.getElementById('eq-status').value = q.status || 'published';
    document.getElementById('eq-q-en').value = q.question_en || '';
    document.getElementById('eq-q-hi').value = q.question_hi || '';
    document.getElementById('eq-opt-a').value = optsEn.A || '';
    document.getElementById('eq-opt-b').value = optsEn.B || '';
    document.getElementById('eq-opt-c').value = optsEn.C || '';
    document.getElementById('eq-opt-d').value = optsEn.D || '';
    document.getElementById('eq-correct').value = String(q.correct_option || 'A').toUpperCase();
    document.getElementById('eq-exp-en').value = q.explanation_en || '';
    document.getElementById('stEditQModal').classList.remove('hidden');
  }

  async function saveEditedQuestion(e) {
    e.preventDefault();
    const existing = pbState.attachedQuestions.find(x => Number(x.id) === Number(document.getElementById('eq-id').value));
    const oldHi = (existing && existing.options && existing.options.hi) ? existing.options.hi : {};
    const body = {
      id: Number(document.getElementById('eq-id').value),
      paper_id: Number(document.getElementById('eq-paper-id').value),
      question_number: document.getElementById('eq-num').value.trim(),
      subject_name: document.getElementById('eq-subject').value,
      status: document.getElementById('eq-status').value,
      question_en: document.getElementById('eq-q-en').value.trim(),
      question_hi: document.getElementById('eq-q-hi').value.trim(),
      options_en: {
        A: document.getElementById('eq-opt-a').value.trim(),
        B: document.getElementById('eq-opt-b').value.trim(),
        C: document.getElementById('eq-opt-c').value.trim(),
        D: document.getElementById('eq-opt-d').value.trim(),
      },
      options_hi: oldHi,
      correct_option: document.getElementById('eq-correct').value,
      explanation_en: document.getElementById('eq-exp-en').value.trim(),
    };
    try {
      await hFetch('questions/save', { method: 'POST', body });
      document.getElementById('stEditQModal').classList.add('hidden');
      showToast('Question updated!');
      await loadPickerQuestions();
    } catch (err) { showToast(err.message, 'error'); }
  }

  async function deleteAttachedQuestion(qId) {
    if (!confirm('Delete this question from the paper?')) return;
    try {
      await hFetch('questions/delete', { method: 'POST', body: { id: qId } });
      showToast('Question deleted.');
      await Promise.all([loadPickerQuestions(), loadPapersGrid()]);
    } catch (err) { showToast(err.message, 'error'); }
  }

  async function openPaperPreviewModal(paperId) {
    const pid = Number(paperId || pbState.activePaperId);
    if (!pid) return showToast('Select a paper first.', 'warn');
    const p = pbState.papers.find(x => Number(x.id) === pid);
    document.getElementById('pvPaperTitle').textContent = p ? p.paper_title : 'Paper Preview';
    document.getElementById('pvPaperBody').innerHTML = '<div class="py-10 text-center text-slate-400">Loading questions...</div>';
    document.getElementById('stPaperPreviewModal').classList.remove('hidden');
    try {
      const res = await hFetch('questions/list', { query: `paper_id=${pid}` });
      const qs = (res.questions || []).slice().sort((a, b) => {
        const na = parseInt(String(a.question_number || '').replace(/\D+/g, ''), 10) || a.id;
        const nb = parseInt(String(b.question_number || '').replace(/\D+/g, ''), 10) || b.id;
        return na - nb || (a.id - b.id);
      });
      document.getElementById('pvPaperMeta').textContent = `${qs.length} Question(s) • ${p ? p.duration_mins + ' Mins • ' + Number(p.total_marks).toFixed(0) + ' Marks' : ''}`;
      if (!qs.length) {
        document.getElementById('pvPaperBody').innerHTML = '<div class="py-10 text-center text-slate-400">No questions uploaded for this paper yet.</div>';
        return;
      }
      document.getElementById('pvPaperBody').innerHTML = qs.map((q, idx) => {
        const opts = (q.options && q.options.en) ? q.options.en : (q.options || {});
        const corr = String(q.correct_option || '').toUpperCase();
        return `
          <div class="rounded-xl border border-slate-200 bg-white p-4 space-y-2.5">
            <div class="flex items-center justify-between text-[11px]">
              <span class="px-2 py-0.5 rounded bg-[#0A3D2E] text-white font-extrabold">Q${idx + 1} (${escapeHtml(q.question_number || '')})</span>
              <span class="font-bold text-slate-500">${escapeHtml(q.subject_name || '')}</span>
            </div>
            <div class="text-xs font-semibold text-[#0F172A] whitespace-pre-line">${escapeHtml(q.question_en || '')}</div>
            ${q.question_hi ? `<div class="text-xs text-slate-600 whitespace-pre-line border-l-2 border-amber-300 pl-2.5">${escapeHtml(q.question_hi)}</div>` : ''}
            <div class="grid sm:grid-cols-2 gap-1.5 text-[11px]">
              ${['A', 'B', 'C', 'D'].filter(k => opts[k]).map(k => `
                <div class="px-2.5 py-1.5 rounded-lg border ${k === corr ? 'bg-emerald-50 border-emerald-300 text-emerald-900 font-bold' : 'bg-slate-50 border-slate-200 text-slate-700'}">
                  <strong>${k})</strong> ${escapeHtml(opts[k])}
                </div>
              `).join('')}
            </div>
          </div>
        `;
      }).join('');
    } catch (err) {
      document.getElementById('pvPaperBody').innerHTML = `<div class="py-8 text-center text-rose-600">${escapeHtml(err.message)}</div>`;
    }
  }

  async function togglePaperLive(id, nextLive) {
    try {
      await hFetch('papers/toggle_live', { method: 'POST', body: { id, is_live: nextLive } });
      showToast(nextLive ? 'Paper is now LIVE on Test Series!' : 'Paper moved to Draft (hidden from students).');
      await loadPapersGrid();
    } catch (err) { showToast(err.message, 'error'); }
  }

  async function deleteYearPaper(id) {
    if (!confirm('Delete this Year-Wise Paper and all attached questions?')) return;
    try {
      await hFetch('papers/delete', { method: 'POST', body: { id } });
      showToast('Paper deleted.');
      await loadPapersGrid();
    } catch (err) { showToast(err.message, 'error'); }
  }

  async function bulkGenerateYears() {
    const exam_category_id = Number(document.getElementById('yp-cat').value);
    const sub_exam_id = Number(document.getElementById('yp-sub').value);
    if (!exam_category_id || !sub_exam_id) return showToast('Select Exam Category and Sub-Exam first.', 'warn');
    try {
      const res = await hFetch('papers/bulk_generate', {
        method: 'POST',
        body: {
          exam_category_id,
          sub_exam_id,
          start_year: 2011,
          end_year: 2026,
          duration_mins: Number(document.getElementById('yp-dur').value || 120),
          total_marks: Number(document.getElementById('yp-marks').value || 200),
          negative_marks: Number(document.getElementById('yp-neg').value || 0.66),
          status: document.getElementById('yp-status').value || 'published',
        }
      });
      showToast(`Generated ${res.created} missing year paper(s) (2011–2026)!`);
      await loadPapersGrid();
    } catch (err) { showToast(err.message, 'error'); }
  }

  window.addEventListener('DOMContentLoaded', () => { initPaperBuilder(); });
</script>

