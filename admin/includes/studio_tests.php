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
            <select id="yp-year" required onchange="autoFillPaperTitle()" class="w-full rounded-xl border border-slate-200 p-2.5 bg-white font-bold text-[#0A3D2E]"></select>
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
          <label class="inline-flex items-center gap-2 font-bold text-emerald-800 cursor-pointer">
            <input type="checkbox" id="yp-free-trial" class="w-4 h-4 rounded accent-[#0A3D2E]">
            <span>Mark as 1st Paper Free (Free Trial for all students)</span>
          </label>
          <div class="flex items-center gap-2">
            <button type="button" id="yp-cancel-btn" onclick="resetPaperForm()" class="hidden px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel Edit</button>
            <button type="submit" id="yp-submit-btn" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shadow-xs transition">
              Create Year Paper
            </button>
          </div>
        </div>
      </form>
    </div>

    <!-- Tab 2: Split-Screen Question Picker -->
    <div id="tbTab2" class="hidden p-5 sm:p-6 grid lg:grid-cols-12 gap-5 text-xs">
      <!-- Left: Filterable PYQ Bank -->
      <div class="lg:col-span-6 space-y-3 border border-slate-200 rounded-2xl p-4 bg-slate-50/50">
        <div class="flex items-center justify-between gap-2">
          <h3 class="font-extrabold text-[#0A3D2E]">PYQ Question Bank</h3>
          <input id="qpSearch" oninput="loadPickerQuestions()" placeholder="Search bank..." class="rounded-lg border border-slate-200 px-2.5 py-1.5 bg-white w-44">
        </div>
        <div id="qpBankList" class="max-h-80 overflow-y-auto space-y-2 pr-1">
          <div class="text-center text-slate-400 py-8">Select a paper below or click "Manage Questions" to inspect its bank.</div>
        </div>
      </div>

      <!-- Right: Attached Questions in Selected Paper -->
      <div class="lg:col-span-6 space-y-3 border border-slate-200 rounded-2xl p-4 bg-white">
        <div class="flex items-center justify-between gap-2 border-b border-slate-100 pb-2">
          <div>
            <h3 class="font-extrabold text-[#0A3D2E]" id="qpPaperTitle">Attached Questions</h3>
            <span class="text-[11px] text-slate-500" id="qpPaperMeta">0 Questions</span>
          </div>
          <a id="qpUploadLink" href="exam-studio.php?tab=questions" class="px-3 py-1.5 rounded-lg bg-[#F97316] text-white font-bold">+ Upload New</a>
        </div>
        <div id="qpAttachedList" class="max-h-80 overflow-y-auto space-y-2 pr-1"></div>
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
        <select id="filter-cat" onchange="onFilterCatChange()" class="rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold text-[#0A3D2E]">
          <option value="">All Exam Categories</option>
        </select>
        <select id="filter-sub" onchange="loadPapersGrid()" class="rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold text-[#0A3D2E]">
          <option value="">All Sub-Exams</option>
        </select>
      </div>
    </div>

    <div id="papers-grid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
      <div class="col-span-full tb-card rounded-2xl p-8 text-center text-xs text-slate-400">Loading papers...</div>
    </div>
  </section>
</div>

<script>
  let pbState = { categories: [], subExams: [], papers: [], activePaperId: 0 };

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
    const sel = document.getElementById('yp-year');
    const years = [];
    for (let y = 2011; y <= 2026; y++) years.push(y);
    sel.innerHTML = years.map(y => `<option value="${y}">${y}</option>`).join('');
    sel.value = '2011';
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
    const year = document.getElementById('yp-year').value;
    const cat = pbState.categories.find(c => Number(c.id) === catId);
    const sub = pbState.subExams.find(s => Number(s.id) === subId);
    if (cat && sub && year) {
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

  async function loadPapersGrid() {
    const catId = document.getElementById('filter-cat').value;
    const subId = document.getElementById('filter-sub').value;
    const params = new URLSearchParams();
    if (catId) params.set('exam_category_id', catId);
    if (subId) params.set('sub_exam_id', subId);

    const data = await hFetch('papers/list', { query: params.toString() });
    pbState.papers = data.papers || [];
    if (!pbState.activePaperId && pbState.papers.length) pbState.activePaperId = Number(pbState.papers[0].id);
    document.getElementById('papers-summary-label').textContent = `${pbState.papers.length} Year-Wise Paper(s)`;

    const grid = document.getElementById('papers-grid');
    if (!pbState.papers.length) {
      grid.innerHTML = '<div class="col-span-full tb-card rounded-2xl p-8 text-center text-xs text-slate-400">No year-wise papers match this filter.</div>';
      return;
    }

    grid.innerHTML = pbState.papers.map(p => {
      const isPub = p.status === 'published';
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
              <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold ${isPub ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">
                ${escapeHtml(p.status)}
              </span>
            </div>

            <div class="flex items-start gap-3">
              <div class="w-10 h-12 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-center text-lg shrink-0">📄</div>
              <div>
                <h3 class="font-extrabold text-sm text-[#0A3D2E] leading-snug">${escapeHtml(p.paper_title)}</h3>
                <div class="text-[11px] font-bold text-emerald-700 mt-0.5">${p.question_count} Question(s) Attached</div>
              </div>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 font-semibold pt-1">
              <span>${p.duration_mins} Mins</span> •
              <span>${Number(p.total_marks).toFixed(0)} Marks</span> •
              <span>-${p.negative_marks} Neg</span>
              ${p.pdf_asset_url ? `• <a href="../${escapeHtml(p.pdf_asset_url)}" target="_blank" class="text-indigo-600 font-bold underline">PDF</a>` : ''}
            </div>
          </div>

          <div class="pt-3 border-t border-slate-100 grid grid-cols-2 gap-2 text-xs">
            <a href="exam-studio.php?tab=questions&paper_id=${p.id}"
               class="col-span-2 text-center py-2 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">
              + Upload Questions &rarr;
            </a>
            <button type="button" onclick="openPickerForPaper(${p.id})" class="py-1.5 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-800 font-bold">Manage Questions</button>
            <button type="button" onclick="editYearPaper(${p.id})" class="py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] font-bold">Edit</button>
            <button type="button" onclick="cloneYearPaper(${p.id})" class="py-1.5 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold">Clone</button>
            <button type="button" onclick="deleteYearPaper(${p.id})" class="py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 font-bold">Delete</button>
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

    const attached = attRes.questions || [];
    const attIds = new Set(attached.map(x => Number(x.id)));
    document.getElementById('qpPaperMeta').textContent = `${attached.length} Question(s) Attached`;

    document.getElementById('qpAttachedList').innerHTML = attached.length
      ? attached.map(a => `
          <div class="p-2.5 rounded-xl border border-slate-200 flex items-center justify-between gap-2">
            <div class="truncate flex-1"><span class="font-bold text-[#0A3D2E] mr-1">${escapeHtml(a.question_number)}</span>${escapeHtml(a.question_en)}</div>
            <span class="px-2 py-0.5 rounded-full bg-slate-100 text-[10px] font-bold shrink-0">${escapeHtml(a.subject_name)}</span>
          </div>
        `).join('')
      : '<div class="text-center text-slate-400 py-8">No questions attached to this paper yet.</div>';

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

  async function saveYearPaper(e) {
    e.preventDefault();
    const body = {
      id: Number(document.getElementById('yp-id').value || 0),
      exam_category_id: Number(document.getElementById('yp-cat').value),
      sub_exam_id: Number(document.getElementById('yp-sub').value),
      paper_year: Number(document.getElementById('yp-year').value),
      paper_title: document.getElementById('yp-title').value.trim(),
      duration_mins: Number(document.getElementById('yp-dur').value),
      total_marks: Number(document.getElementById('yp-marks').value),
      negative_marks: Number(document.getElementById('yp-neg').value),
      is_free_trial: document.getElementById('yp-free-trial').checked ? 1 : 0,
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
    document.getElementById('yp-id').value = p.id;
    document.getElementById('yp-cat').value = p.exam_category_id;
    onFormCatChange(p.sub_exam_id);
    document.getElementById('yp-year').value = p.paper_year;
    document.getElementById('yp-title').value = p.paper_title;
    document.getElementById('yp-dur').value = p.duration_mins;
    document.getElementById('yp-marks').value = p.total_marks;
    document.getElementById('yp-neg').value = p.negative_marks;
    document.getElementById('yp-price').value = (p.paper_price !== null && Number(p.paper_price) > 0) ? Number(p.paper_price) : '';
    document.getElementById('yp-free-trial').checked = Number(p.is_free_trial) === 1;
    document.getElementById('yp-status').value = p.status;
    document.getElementById('yp-submit-btn').textContent = 'Update Year Paper';
    document.getElementById('yp-cancel-btn').classList.remove('hidden');
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }

  function cloneYearPaper(id) {
    editYearPaper(id);
    document.getElementById('yp-id').value = '';
    document.getElementById('yp-title').value += ' (Copy)';
    document.getElementById('yp-submit-btn').textContent = 'Create Cloned Paper';
  }

  function resetPaperForm() {
    document.getElementById('yp-id').value = '';
    document.getElementById('yp-price').value = '';
    document.getElementById('yp-submit-btn').textContent = 'Create Year Paper';
    document.getElementById('yp-cancel-btn').classList.add('hidden');
    autoFillPaperTitle();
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

