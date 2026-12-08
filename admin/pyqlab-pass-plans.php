<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'PYQLAB Pass Plans & Pricing — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot">
  <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
    <div>
      <h1 class="text-2xl font-extrabold text-navy">Course Pricing &amp; Pass Plans</h1>
      <p class="text-xs text-slate-500">High-speed paginated manager built for 10,000+ sub-courses with transactional bulk saves.</p>
    </div>
  </div>

  <!-- SECTION A: Sub-Course Pricing Manager -->
  <div class="bg-white p-5 rounded-2xl border border-slate-200 shadow-sm mb-8">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4 pb-3 border-b border-slate-100">
      <div class="flex flex-wrap gap-1.5" id="examFilterTabs"></div>
      <div class="flex flex-wrap items-center gap-2 text-xs">
        <input id="courseSearchInput" type="text" placeholder="Search sub-course (e.g., CSE, History, CSAT)..."
          class="border border-slate-300 rounded-lg px-3 py-1.5 w-64 outline-none focus:border-saffron">
        <select id="perPageSelect" class="border border-slate-300 rounded-lg px-2.5 py-1.5 bg-white font-bold text-navy">
          <option value="10" selected>10 / page</option>
          <option value="20">20 / page</option>
          <option value="50">50 / page</option>
          <option value="100">100 / page</option>
        </select>
      </div>
    </div>

    <!-- Single Delegated Container -->
    <div id="subCourseContainer" class="space-y-2">
      <div class="p-6 text-center text-xs text-slate-400">Loading sub-course pricing...</div>
    </div>

    <!-- Pagination Bar -->
    <div id="coursePaginationBar" class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap items-center justify-between gap-3 text-xs"></div>

    <!-- Quick Add Sub-Course -->
    <form id="quickAddCourseForm" class="mt-4 pt-3 border-t border-slate-100 flex flex-wrap gap-2 text-xs">
      <select id="qaExam" class="border rounded-lg px-2.5 py-1.5 bg-white font-bold text-navy">
        <option value="UPSC">UPSC</option>
        <option value="UPPSC">UPPSC</option>
        <option value="BPSC">BPSC</option>
        <option value="UGC NET">UGC NET</option>
      </select>
      <input id="qaName" required class="flex-1 min-w-[180px] border rounded-lg px-3 py-1.5" placeholder="+ Add new sub-course name">
      <input id="qaSell" type="number" min="0" value="499" class="w-20 border rounded-lg px-2.5 py-1.5 font-bold" placeholder="Price ₹">
      <input id="qaMrp" type="number" min="0" value="999" class="w-20 border rounded-lg px-2.5 py-1.5" placeholder="MRP ₹">
      <button type="submit" class="px-4 py-1.5 rounded-lg bg-navy hover:bg-emerald-900 text-white font-bold transition">Add Sub-Course</button>
    </form>
  </div>

  <!-- SECTION B: Active Pass Plans (High-Scale Paginated) -->
  <div class="mb-8">
    <div class="flex flex-wrap items-center justify-between gap-3 mb-4">
      <div>
        <h2 class="text-xl font-extrabold text-navy">Active Pass Plans</h2>
        <p class="text-xs text-slate-500">Click Edit on any card to modify pricing, badge, validity, or features inline.</p>
      </div>
      <a href="create-pass-plan.php" class="inline-flex items-center gap-1.5 px-4 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white text-xs font-bold shadow-sm transition shrink-0">
        <span>+ Create New Pass Plan</span>
      </a>
    </div>

    <!-- Filter & Pagination Toolbar -->
    <div class="bg-white p-3.5 rounded-xl border border-[#E2E8F0] shadow-sm mb-5 flex flex-wrap items-center justify-between gap-3">
      <div class="flex flex-wrap items-center gap-2.5 flex-1">
        <input id="planSearchInput" type="text" placeholder="Search pass plans by name, badge, or feature..." class="border border-slate-300 rounded-lg px-3 py-1.5 text-xs w-full sm:w-72 outline-none focus:border-saffron">
        <select id="planStatusFilter" class="border border-slate-300 rounded-lg px-3 py-1.5 text-xs font-semibold text-navy bg-white outline-none focus:border-saffron">
          <option value="all">All Plans</option>
          <option value="active">Active Only</option>
          <option value="inactive">Paused / Inactive</option>
        </select>
      </div>
      <div class="flex items-center gap-2 text-xs">
        <label for="planPerPageSelect" class="font-semibold text-slate-500">Show:</label>
        <select id="planPerPageSelect" class="border border-slate-300 rounded-lg px-2.5 py-1.5 font-bold text-navy bg-white outline-none focus:border-saffron">
          <option value="10" selected>10 / page</option>
          <option value="20">20 / page</option>
          <option value="50">50 / page</option>
          <option value="100">100 / page</option>
        </select>
      </div>
    </div>

    <div id="passPlansGrid" class="grid md:grid-cols-2 lg:grid-cols-3 gap-5"></div>

    <!-- Bottom Pagination Bar -->
    <div class="mt-5 bg-white px-4 py-3 rounded-xl border border-[#E2E8F0] flex flex-wrap items-center justify-between gap-3 text-xs">
      <div id="planPaginationSummary" class="text-slate-600 font-medium">Showing 0 of 0 pass plans</div>
      <div id="planPaginationBar" class="flex flex-wrap items-center gap-1.5"></div>
    </div>
  </div>
</div>

<!-- Floating Sticky Unsaved Changes Bar -->
<div id="stickySaveBar" class="hidden fixed bottom-5 left-1/2 -translate-x-1/2 z-40 bg-navy text-white px-5 py-3 rounded-2xl shadow-2xl border border-emerald-700 flex items-center gap-4 text-xs sm:text-sm">
  <span><strong id="dirtyCountLabel">0</strong> unsaved price changes</span>
  <button type="button" id="bulkSaveNowBtn" class="px-4 py-1.5 rounded-lg bg-saffron hover:bg-orange-600 text-white font-bold transition">Save All Now</button>
  <button type="button" onclick="discardDirtyChanges()" class="text-white/75 hover:text-white font-semibold">Discard</button>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  async function pricingApi(action, options = {}) {
    const headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const q = options.query ? '&' + options.query : '';
    const res = await fetch(`api/pricing_api.php?action=${encodeURIComponent(action)}${q}`, {
      method: options.method || 'GET',
      headers,
      body: options.body ? JSON.stringify(options.body) : undefined,
    });
    const data = await res.json().catch(() => ({ success: false, error: 'Invalid response' }));
    if (!res.ok || data.success === false) throw new Error(data.error || `Error (${res.status})`);
    return data;
  }

  const courseState = {
    rows: [],
    exam: 'ALL',
    search: '',
    page: 1,
    limit: 10,
    total: 0,
    totalPages: 1,
    examCounts: { ALL: 0, UPSC: 0, UPPSC: 0, BPSC: 0, 'UGC NET': 0 },
    dirtyMap: new Map(), // id -> { id, selling_price, mrp_price }
    searchTimer: null,
  };

  const planState = { rows: [], search: '', status: 'all', page: 1, limit: 10, total: 0, totalPages: 1, editingId: null, timer: null };

  // 1. Fetch Paginated Sub-Courses
  async function fetchCourses() {
    const q = new URLSearchParams({
      exam: courseState.exam,
      search: courseState.search,
      page: String(courseState.page),
      limit: String(courseState.limit),
    });
    const res = await pricingApi('list_courses', { query: q.toString() });
    courseState.rows = res.data || [];
    courseState.total = res.total || 0;
    courseState.totalPages = res.total_pages || 1;
    if (res.exam_counts) courseState.examCounts = res.exam_counts;
    renderExamTabs();
    renderCourseRows();
    renderCoursePagination();
  }

  function renderExamTabs() {
    const tabs = ['ALL', 'UPSC', 'UPPSC', 'BPSC', 'UGC NET'];
    document.getElementById('examFilterTabs').innerHTML = tabs.map(t => {
      const cnt = courseState.examCounts[t] ?? 0;
      const active = courseState.exam === t;
      return `
        <button type="button" data-exam-tab="${escapeHtml(t)}"
          class="px-3 py-1 rounded-full text-xs font-bold border transition ${active ? 'bg-saffron text-white border-saffron' : 'bg-slate-50 text-navy border-slate-200 hover:border-saffron'}">
          ${t === 'ALL' ? 'All Exams' : escapeHtml(t)} <span class="opacity-80">(${cnt})</span>
        </button>
      `;
    }).join('');
  }

  function renderCourseRows() {
    const container = document.getElementById('subCourseContainer');
    if (!courseState.rows.length) {
      container.innerHTML = '<div class="p-6 text-center text-xs text-slate-400">No sub-courses match your search.</div>';
      return;
    }
    container.innerHTML = courseState.rows.map(r => {
      const dirty = courseState.dirtyMap.get(r.id);
      const sell = dirty ? dirty.selling_price : Number(r.selling_price);
      const mrp = dirty ? dirty.mrp_price : Number(r.mrp_price);
      const active = Number(r.is_active) === 1;
      return `
        <div data-row-id="${r.id}" class="flex flex-wrap items-center justify-between gap-3 p-3 rounded-xl border ${dirty ? 'border-amber-400 ring-1 ring-amber-300 bg-amber-50/20' : 'border-slate-200 bg-white'} transition">
          <div class="flex items-center gap-2.5 min-w-[200px]">
            <button type="button" data-action="toggle-course" data-id="${r.id}" data-active="${active ? 1 : 0}"
              class="w-9 h-5 rounded-full transition relative shrink-0 ${active ? 'bg-emerald-500' : 'bg-slate-300'}">
              <span class="w-4 h-4 bg-white rounded-full absolute top-0.5 transition ${active ? 'right-0.5' : 'left-0.5'}"></span>
            </button>
            <span class="px-2 py-0.5 rounded bg-slate-100 text-[10px] font-extrabold text-navy">${escapeHtml(r.exam_category)}</span>
            <span class="text-xs sm:text-sm font-bold ${active ? 'text-navy' : 'text-slate-400 line-through'}">${escapeHtml(r.sub_course_name)}</span>
          </div>
          <div class="flex items-center gap-2 text-xs">
            <label class="text-[10px] text-slate-400">₹</label>
            <input type="number" min="0" data-field="selling_price" data-id="${r.id}" value="${sell}"
              class="w-20 border rounded-lg px-2.5 py-1 font-bold text-navy outline-none focus:border-saffron">
            <label class="text-[10px] text-slate-400">MRP</label>
            <input type="number" min="0" data-field="mrp_price" data-id="${r.id}" value="${mrp}"
              class="w-20 border rounded-lg px-2.5 py-1 text-slate-500 outline-none focus:border-saffron">
            <button type="button" data-action="save-course" data-id="${r.id}" ${dirty ? '' : 'disabled'}
              class="px-3 py-1.5 rounded-lg font-bold transition ${dirty ? 'bg-saffron hover:bg-orange-600 text-white' : 'bg-slate-100 text-slate-400 cursor-not-allowed'}">Save</button>
            <button type="button" data-action="delete-course" data-id="${r.id}"
              class="px-2.5 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 font-bold">Del</button>
          </div>
        </div>
      `;
    }).join('');
    updateStickyBar();
  }

  function renderCoursePagination() {
    const start = courseState.total === 0 ? 0 : ((courseState.page - 1) * courseState.limit) + 1;
    const end = Math.min(courseState.total, courseState.page * courseState.limit);
    const tp = courseState.totalPages, cp = courseState.page;
    let pagesHtml = '';
    const startP = Math.max(1, cp - 2), endP = Math.min(tp, cp + 2);
    for (let p = startP; p <= endP; p++) {
      pagesHtml += `<button type="button" data-page="${p}" class="px-2.5 py-1 rounded-lg border font-bold ${p === cp ? 'bg-saffron text-white border-saffron' : 'bg-white text-navy hover:border-saffron'}">${p}</button>`;
    }
    document.getElementById('coursePaginationBar').innerHTML = `
      <div class="text-slate-500 font-medium">Showing <strong>${start}–${end}</strong> of <strong>${courseState.total}</strong> sub-courses</div>
      <div class="flex items-center gap-1.5">
        <button type="button" data-page="${cp - 1}" ${cp <= 1 ? 'disabled' : ''} class="px-3 py-1 rounded-lg border bg-white font-bold disabled:opacity-40">Previous</button>
        ${pagesHtml}
        <button type="button" data-page="${cp + 1}" ${cp >= tp ? 'disabled' : ''} class="px-3 py-1 rounded-lg border bg-white font-bold disabled:opacity-40">Next</button>
      </div>
    `;
  }

  function updateStickyBar() {
    const cnt = courseState.dirtyMap.size;
    document.getElementById('dirtyCountLabel').textContent = cnt;
    document.getElementById('stickySaveBar').classList.toggle('hidden', cnt === 0);
  }

  function discardDirtyChanges() {
    courseState.dirtyMap.clear();
    renderCourseRows();
  }

  // Single Delegated Listeners (Zero per-row inline onclicks)
  document.getElementById('examFilterTabs').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-exam-tab]');
    if (!btn) return;
    courseState.exam = btn.dataset.examTab;
    courseState.page = 1;
    fetchCourses();
  });

  document.getElementById('coursePaginationBar').addEventListener('click', (e) => {
    const btn = e.target.closest('[data-page]');
    if (!btn || btn.disabled) return;
    courseState.page = Math.max(1, Math.min(courseState.totalPages, Number(btn.dataset.page)));
    fetchCourses();
  });

  const subContainer = document.getElementById('subCourseContainer');
  subContainer.addEventListener('input', (e) => {
    const inp = e.target.closest('input[data-field]');
    if (!inp) return;
    const id = Number(inp.dataset.id);
    const orig = courseState.rows.find(x => Number(x.id) === id);
    if (!orig) return;
    const entry = courseState.dirtyMap.get(id) || { id, selling_price: Number(orig.selling_price), mrp_price: Number(orig.mrp_price) };
    entry[inp.dataset.field] = Math.max(0, Number(inp.value || 0));

    if (entry.selling_price === Number(orig.selling_price) && entry.mrp_price === Number(orig.mrp_price)) {
      courseState.dirtyMap.delete(id);
    } else {
      courseState.dirtyMap.set(id, entry);
    }

    const rowEl = subContainer.querySelector(`[data-row-id="${id}"]`);
    const saveBtn = rowEl?.querySelector(`[data-action="save-course"]`);
    const isDirty = courseState.dirtyMap.has(id);
    if (rowEl) rowEl.className = `flex flex-wrap items-center justify-between gap-3 p-3 rounded-xl border ${isDirty ? 'border-amber-400 ring-1 ring-amber-300 bg-amber-50/20' : 'border-slate-200 bg-white'} transition`;
    if (saveBtn) {
      saveBtn.disabled = !isDirty;
      saveBtn.className = `px-3 py-1.5 rounded-lg font-bold transition ${isDirty ? 'bg-saffron hover:bg-orange-600 text-white' : 'bg-slate-100 text-slate-400 cursor-not-allowed'}`;
    }
    updateStickyBar();
  });

  subContainer.addEventListener('click', async (e) => {
    const btn = e.target.closest('[data-action]');
    if (!btn) return;
    const id = Number(btn.dataset.id);
    const action = btn.dataset.action;

    if (action === 'save-course') {
      const entry = courseState.dirtyMap.get(id);
      if (!entry) return;
      btn.disabled = true; btn.textContent = '...';
      try {
        const res = await pricingApi('update_single_course', { method: 'POST', body: entry });
        const idx = courseState.rows.findIndex(x => Number(x.id) === id);
        if (idx >= 0 && res.sub_course) courseState.rows[idx] = res.sub_course;
        courseState.dirtyMap.delete(id);
        renderCourseRows();
        showToast(`${res.sub_course.exam_category} ${res.sub_course.sub_course_name} price updated to ₹${Number(res.sub_course.selling_price).toFixed(0)}`);
      } catch (err) { showToast(err.message, 'error'); btn.disabled = false; btn.textContent = 'Save'; }
    } else if (action === 'toggle-course') {
      const nextActive = btn.dataset.active === '1' ? 0 : 1;
      await pricingApi('toggle_course_status', { method: 'POST', body: { id, is_active: nextActive } });
      const row = courseState.rows.find(x => Number(x.id) === id);
      if (row) row.is_active = nextActive;
      renderCourseRows();
      showToast(`${row?.sub_course_name || 'Course'} marked ${nextActive ? 'Active' : 'Inactive'}`);
    } else if (action === 'delete-course') {
      if (!confirm('Delete this sub-course?')) return;
      await pricingApi('delete_course', { method: 'POST', body: { id } });
      courseState.dirtyMap.delete(id);
      showToast('Sub-course deleted');
      fetchCourses();
    }
  });

  // Bulk Save All Modified (1 Single SQL Transaction)
  document.getElementById('bulkSaveNowBtn').addEventListener('click', async (e) => {
    const btn = e.target;
    const items = Array.from(courseState.dirtyMap.values());
    if (!items.length) return;
    btn.disabled = true; btn.textContent = 'Saving...';
    try {
      const res = await pricingApi('bulk_update_prices', { method: 'POST', body: { items } });
      courseState.dirtyMap.clear();
      await fetchCourses();
      showToast(`Saved ${res.updated} sub-course prices in one transaction!`);
    } catch (err) { showToast(err.message, 'error'); }
    finally { btn.disabled = false; btn.textContent = 'Save All Now'; }
  });

  // Debounced Search & Per Page
  document.getElementById('courseSearchInput').addEventListener('input', (e) => {
    clearTimeout(courseState.searchTimer);
    courseState.searchTimer = setTimeout(() => {
      courseState.search = e.target.value.trim();
      courseState.page = 1;
      fetchCourses();
    }, 300);
  });
  document.getElementById('perPageSelect').addEventListener('change', (e) => {
    courseState.limit = Number(e.target.value);
    courseState.page = 1;
    fetchCourses();
  });

  document.getElementById('quickAddCourseForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    await pricingApi('create_course', {
      method: 'POST',
      body: {
        exam_category: qaExam.value,
        sub_course_name: qaName.value.trim(),
        selling_price: Number(qaSell.value || 499),
        mrp_price: Number(qaMrp.value || 999),
      }
    });
    qaName.value = '';
    showToast('Sub-course added!');
    fetchCourses();
  });

  const BADGE_THEMES = {
    amber: 'bg-amber-100 text-amber-800',
    emerald: 'bg-emerald-100 text-emerald-800',
    orange: 'bg-orange-100 text-orange-800',
    blue: 'bg-blue-100 text-blue-800',
  };

  // 2. Paginated Active Pass Plans
  async function fetchPlans() {
    const q = new URLSearchParams({
      search: planState.search,
      status: planState.status,
      page: String(planState.page),
      limit: String(planState.limit),
    });
    const res = await pricingApi('list_plans', { query: q.toString() });
    planState.rows = res.data || [];
    planState.total = res.total || 0;
    planState.totalPages = res.total_pages || 1;
    renderPlansGrid();
    renderPlanPagination();
  }

  function renderPlansGrid(highlightId = null) {
    const grid = document.getElementById('passPlansGrid');
    if (!planState.rows.length) {
      grid.innerHTML = '<div class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-xs text-slate-500">No pass plans match your filters.</div>';
      return;
    }
    grid.innerHTML = planState.rows.map(p => {
      const isEd = Number(planState.editingId) === Number(p.id), act = Number(p.is_active) === 1;
      const mrp = Number(p.mrp_inr || 0), price = Number(p.price_inr || 0), off = mrp > price ? Math.round(((mrp - price) / mrp) * 100) : 0;
      const badgeCls = BADGE_THEMES[p.badge_theme || 'amber'] || BADGE_THEMES.amber;
      if (isEd) {
        return `
          <div class="bg-white rounded-2xl border-2 border-saffron p-5 shadow-md space-y-3 text-xs">
            <div class="font-extrabold text-navy text-sm">Edit Plan #${p.id}</div>
            <input id="epName_${p.id}" value="${escapeHtml(p.name)}" class="w-full border rounded-lg p-2 font-semibold">
            <div class="grid grid-cols-2 gap-2">
              <input id="epBadge_${p.id}" value="${escapeHtml(p.badge || '')}" class="border rounded-lg p-2" placeholder="Badge">
              <input id="epScope_${p.id}" value="${escapeHtml(p.exam_scope || 'All Exams Pass')}" class="border rounded-lg p-2" placeholder="Exam Scope">
            </div>
            <div class="grid grid-cols-3 gap-2">
              <input id="epPrice_${p.id}" type="number" step="0.01" value="${price}" class="border rounded-lg p-1.5 font-bold" placeholder="Price">
              <input id="epMrp_${p.id}" type="number" step="0.01" value="${mrp}" class="border rounded-lg p-1.5" placeholder="MRP">
              <input id="epDays_${p.id}" type="number" value="${p.duration_days}" class="border rounded-lg p-1.5" placeholder="Days">
            </div>
            <textarea id="epFeat_${p.id}" rows="3" class="w-full border rounded-lg p-2">${escapeHtml((p.features || []).join('\n'))}</textarea>
            <div class="flex gap-2">
              <button type="button" onclick="savePlan(${p.id})" class="flex-1 py-2 rounded-lg bg-saffron text-white font-bold">Save Changes</button>
              <button type="button" onclick="planState.editingId=null; renderPlansGrid()" class="px-3 py-2 rounded-lg bg-slate-100 text-navy font-bold">Cancel</button>
            </div>
          </div>`;
      }
      return `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between ${Number(highlightId)===Number(p.id)?'ring-2 ring-saffron':''}">
          <div>
            <div class="flex justify-between items-center mb-2">
              <span class="px-2.5 py-0.5 rounded-full ${badgeCls} text-[11px] font-bold">${escapeHtml(p.badge || 'Pass')}</span>
              <button type="button" onclick="togglePlan(${p.id}, ${act?0:1})" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${act?'bg-emerald-100 text-emerald-700':'bg-slate-200 text-slate-600'}">${act?'Active':'Paused'}</button>
            </div>
            <div class="text-[10px] font-bold uppercase tracking-wider text-saffron">${escapeHtml(p.exam_scope || 'All Exams Pass')}</div>
            <h3 class="font-extrabold text-navy text-lg">${escapeHtml(p.name)}</h3>
            <div class="flex items-baseline gap-2 my-2">
              <span class="text-2xl font-black text-navy">₹${price.toFixed(2)}</span>
              <span class="text-xs text-slate-400 line-through">₹${mrp.toFixed(2)}</span>
              ${off > 0 ? `<span class="text-[11px] font-extrabold text-emerald-700 bg-emerald-50 px-2 py-0.5 rounded">${off}% OFF</span>` : ''}
            </div>
            <div class="text-xs font-semibold text-slate-500 mb-3">Validity: ${p.duration_days} Days</div>
            <ul class="space-y-1 text-xs text-slate-600 mb-4">${(p.features || []).map(f => `<li>✓ ${escapeHtml(f)}</li>`).join('')}</ul>
          </div>
          <div class="pt-3 border-t border-slate-100 flex gap-2 text-xs">
            <button type="button" onclick="planState.editingId=${p.id}; renderPlansGrid()" class="flex-1 py-2 rounded-lg bg-navy text-white font-bold">Edit</button>
            <button type="button" onclick="deletePlan(${p.id}, '${escapeHtml(p.name)}')" class="px-3 py-2 rounded-lg bg-red-50 text-red-700 font-bold">Delete</button>
          </div>
        </div>`;
    }).join('');
  }

  function renderPlanPagination() {
    const start = planState.total === 0 ? 0 : (planState.page - 1) * planState.limit + 1;
    const end = Math.min(planState.page * planState.limit, planState.total);
    document.getElementById('planPaginationSummary').textContent = `Showing ${start}–${end} of ${planState.total} pass plans`;

    const bar = document.getElementById('planPaginationBar');
    if (planState.totalPages <= 1) { bar.innerHTML = ''; return; }

    const btns = [];
    btns.push(`<button type="button" onclick="goPlanPage(${planState.page - 1})" ${planState.page <= 1 ? 'disabled' : ''} class="px-3 py-1.5 rounded-lg border border-slate-200 font-semibold text-navy hover:bg-slate-50 disabled:opacity-40">Previous</button>`);
    for (let p = 1; p <= planState.totalPages; p++) {
      if (p === 1 || p === planState.totalPages || Math.abs(p - planState.page) <= 1) {
        btns.push(`<button type="button" onclick="goPlanPage(${p})" class="px-3 py-1.5 rounded-lg font-bold ${p === planState.page ? 'bg-saffron text-white' : 'border border-slate-200 text-navy hover:bg-slate-50'}">${p}</button>`);
      } else if (Math.abs(p - planState.page) === 2) {
        btns.push('<span class="px-1 text-slate-400">…</span>');
      }
    }
    btns.push(`<button type="button" onclick="goPlanPage(${planState.page + 1})" ${planState.page >= planState.totalPages ? 'disabled' : ''} class="px-3 py-1.5 rounded-lg border border-slate-200 font-semibold text-navy hover:bg-slate-50 disabled:opacity-40">Next</button>`);
    bar.innerHTML = btns.join('');
  }

  function goPlanPage(p) {
    if (p < 1 || p > planState.totalPages) return;
    planState.page = p;
    fetchPlans();
  }

  async function savePlan(id) {
    const features = document.getElementById(`epFeat_${id}`).value.split(/\r?\n/).map(s => s.trim()).filter(Boolean);
    const res = await pricingApi('update_pass_plan', {
      method: 'POST',
      body: {
        id,
        name: document.getElementById(`epName_${id}`).value.trim(),
        badge: document.getElementById(`epBadge_${id}`).value.trim(),
        exam_scope: document.getElementById(`epScope_${id}`).value.trim() || 'All Exams Pass',
        price_inr: Number(document.getElementById(`epPrice_${id}`).value),
        mrp_inr: Number(document.getElementById(`epMrp_${id}`).value),
        duration_days: Number(document.getElementById(`epDays_${id}`).value),
        features
      }
    });
    const idx = planState.rows.findIndex(x => Number(x.id) === Number(id));
    if (idx >= 0 && res.plan) planState.rows[idx] = res.plan;
    planState.editingId = null; renderPlansGrid(id); showToast(`Updated "${res.plan.name}"!`);
  }
  async function togglePlan(id, isActive) {
    await pricingApi('toggle_pass_plan', { method: 'POST', body: { id, is_active: isActive } });
    const p = planState.rows.find(x => Number(x.id) === Number(id)); if (p) p.is_active = isActive;
    renderPlansGrid(); showToast(`Plan marked ${isActive ? 'Active' : 'Paused'}`);
  }
  async function deletePlan(id, name) {
    if (!confirm(`Delete pass plan "${name}"?`)) return;
    await pricingApi('delete_pass_plan', { method: 'POST', body: { id } });
    planState.rows = planState.rows.filter(x => Number(x.id) !== Number(id));
    renderPlansGrid(); showToast(`Deleted "${name}"`);
  }

  document.getElementById('planSearchInput').addEventListener('input', (e) => {
    clearTimeout(planState.timer);
    planState.timer = setTimeout(() => { planState.search = e.target.value.trim(); planState.page = 1; fetchPlans(); }, 300);
  });
  document.getElementById('planStatusFilter').addEventListener('change', (e) => {
    planState.status = e.target.value;
    planState.page = 1;
    fetchPlans();
  });
  document.getElementById('planPerPageSelect').addEventListener('change', (e) => {
    planState.limit = Number(e.target.value);
    planState.page = 1;
    fetchPlans();
  });

  fetchCourses();
  fetchPlans();
</script>
