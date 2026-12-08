<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Test & Exam Builder — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  let tbTax = { exams: [], subjects: [] };
  let tbTests = [];
  let tbQuestions = [];
  let tbSelectedQIds = new Set();
  let tbCollapsedGroups = new Set();
  let tbActiveTab = 'existing';

  async function loadTestsPage() {
    const [tax, testsRes, qRes] = await Promise.all([
      adminFetch('taxonomy'),
      adminFetch('tests'),
      adminFetch('questions', { query: 'status=published' })
    ]);
    tbTax = tax;
    tbTests = testsRes.tests || [];
    tbQuestions = qRes.questions || [];
    renderBuilderShell();
  }

  function renderBuilderShell() {
    const canPublish = Auth.hasPerm('tests.publish');
    const years = Array.from(new Set(tbQuestions.map(q => Number(q.exam_year)).filter(Boolean))).sort((a, b) => b - a);

    document.getElementById('pageRoot').innerHTML = `
      <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
        <div>
          <h1 class="text-2xl font-extrabold text-navy">Test &amp; Exam Builder</h1>
          <p class="text-xs text-slate-600">Manage existing PYQ test papers or assemble new tests from grouped questions.</p>
        </div>
        <div class="flex gap-2 text-xs">
          <button type="button" onclick="switchTbTab('existing')" id="tabBtnExisting"
            class="px-4 py-2 rounded-xl font-bold transition ${tbActiveTab === 'existing' ? 'bg-navy text-white shadow' : 'bg-white border border-slate-200 text-navy hover:bg-slate-50'}">
            Existing Test Papers (${tbTests.length})
          </button>
          <button type="button" onclick="openNewTestTab()" id="tabBtnCreate"
            class="px-4 py-2 rounded-xl font-bold transition ${tbActiveTab === 'create' ? 'bg-saffron text-white shadow' : 'bg-white border border-slate-200 text-navy hover:border-saffron'}">
            + Create New PYQ Test
          </button>
        </div>
      </div>

      <!-- TAB 1: EXISTING TEST PAPERS -->
      <div id="tbExistingTab" class="${tbActiveTab === 'existing' ? '' : 'hidden'} space-y-4">
        <div class="bg-white p-4 rounded-xl border border-slate-200 shadow-sm grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
          <input id="etSearch" oninput="renderExistingTests()" placeholder="Search test title..." class="border border-slate-200 rounded-lg p-2 outline-none focus:border-saffron">
          <select id="etExam" onchange="renderExistingTests()" class="border border-slate-200 rounded-lg p-2 bg-white">
            <option value="">All Exams</option>
            ${tbTax.exams.map(e => `<option value="${escapeHtml(e.code)}">${escapeHtml(e.code)}</option>`).join('')}
          </select>
          <select id="etAccess" onchange="renderExistingTests()" class="border border-slate-200 rounded-lg p-2 bg-white">
            <option value="">All Access (Free &amp; Paid)</option>
            <option value="free">Free</option>
            <option value="paid">Paid</option>
          </select>
          <select id="etStatus" onchange="renderExistingTests()" class="border border-slate-200 rounded-lg p-2 bg-white">
            <option value="">All Status</option>
            <option value="published">Published</option>
            <option value="draft">Draft</option>
          </select>
        </div>

        <div id="existingTestsList" class="grid grid-cols-1 md:grid-cols-2 gap-4"></div>
      </div>

      <!-- TAB 2: CREATE / EDIT PYQ TEST -->
      <div id="tbCreateTab" class="${tbActiveTab === 'create' ? '' : 'hidden'} space-y-5">
        <form id="testBuilderForm" class="bg-white p-6 rounded-2xl border border-slate-200 shadow-sm space-y-5 text-sm">
          <input type="hidden" id="tbEditId" value="0">
          <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <h2 id="tbFormHeading" class="text-lg font-extrabold text-navy">Create New PYQ Test</h2>
            <button type="button" onclick="switchTbTab('existing')" class="text-xs font-bold text-slate-500 hover:text-navy">&larr; Back to Existing Tests</button>
          </div>

          <!-- 2-Column Responsive Form Grid -->
          <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
            <div class="sm:col-span-2">
              <label class="block text-xs font-bold text-slate-600 mb-1">Test Title <span class="text-red-500">*</span></label>
              <input id="tbTitle" required class="w-full border border-slate-200 rounded-xl p-2.5 outline-none focus:border-saffron" placeholder="e.g. UGC NET History June 2025">
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Exam</label>
              <select id="tbExam" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
                ${tbTax.exams.map(e => `<option value="${e.id}">${escapeHtml(e.code)}</option>`).join('')}
              </select>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Test Type</label>
              <select id="tbType" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
                <option value="year_wise">Year-Wise Paper</option>
                <option value="topic_wise">Topic-Wise Test</option>
                <option value="mock">Full Mock</option>
              </select>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Duration (Minutes)</label>
              <input id="tbDuration" type="number" min="5" max="360" value="30" class="w-full border border-slate-200 rounded-xl p-2.5">
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Negative Marking Ratio (e.g. 0.333 or 0)</label>
              <input id="tbNeg" type="number" step="0.001" min="0" value="0.333" class="w-full border border-slate-200 rounded-xl p-2.5">
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Access / Pricing</label>
              <div class="grid grid-cols-2 gap-2">
                <label class="flex items-center justify-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:bg-emerald-50 has-[:checked]:border-emerald-400">
                  <input type="radio" name="tbAccess" value="free" checked class="text-saffron"> <span class="text-xs font-bold">Free</span>
                </label>
                <label class="flex items-center justify-center gap-2 p-2.5 rounded-xl border border-slate-200 cursor-pointer has-[:checked]:bg-amber-50 has-[:checked]:border-amber-400">
                  <input type="radio" name="tbAccess" value="paid" class="text-saffron"> <span class="text-xs font-bold">Paid</span>
                </label>
              </div>
            </div>

            <div>
              <label class="block text-xs font-bold text-slate-600 mb-1">Status</label>
              <select id="tbStatus" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
                <option value="draft">Draft</option>
                ${canPublish ? '<option value="published">Published</option>' : ''}
              </select>
            </div>
          </div>

          <div class="flex flex-wrap gap-5 pt-2 text-xs">
            <label class="inline-flex items-center gap-2 font-bold text-navy cursor-pointer">
              <input type="checkbox" id="tbDisablePalette" class="w-4 h-4 rounded border-slate-300 text-saffron">
              <span>Disable Question Palette (Sequential Mode)</span>
            </label>
            <label class="inline-flex items-center gap-2 font-bold text-navy cursor-pointer">
              <input type="checkbox" id="tbAllowPause" checked class="w-4 h-4 rounded border-slate-300 text-saffron">
              <span>Allow Test Pause / Resume</span>
            </label>
          </div>

          <!-- Grouped Question Picker -->
          <div class="border border-slate-200 rounded-2xl overflow-hidden">
            <div class="bg-slate-50 p-3.5 border-b border-slate-200 grid grid-cols-1 sm:grid-cols-4 gap-2 text-xs">
              <input id="qpSearch" oninput="renderQuestionPicker()" placeholder="Search questions..." class="border border-slate-200 rounded-lg p-2 bg-white outline-none focus:border-saffron">
              <select id="qpExam" onchange="renderQuestionPicker()" class="border border-slate-200 rounded-lg p-2 bg-white">
                <option value="">All Exams</option>
                ${tbTax.exams.map(e => `<option value="${escapeHtml(e.code)}">${escapeHtml(e.code)}</option>`).join('')}
              </select>
              <select id="qpYear" onchange="renderQuestionPicker()" class="border border-slate-200 rounded-lg p-2 bg-white">
                <option value="">All Years</option>
                ${years.map(y => `<option value="${y}">${y}</option>`).join('')}
              </select>
              <select id="qpSubject" onchange="renderQuestionPicker()" class="border border-slate-200 rounded-lg p-2 bg-white">
                <option value="">All Subjects</option>
                ${tbTax.subjects.map(s => `<option value="${escapeHtml(s.name)}">${escapeHtml(s.name)}</option>`).join('')}
              </select>
            </div>

            <div id="qpGroupsContainer" class="max-h-96 overflow-y-auto p-3 space-y-3 bg-white"></div>

            <!-- Sticky Live Selection Bar -->
            <div class="bg-slate-50 border-t border-slate-200 px-4 py-3 flex flex-wrap items-center justify-between gap-3 text-xs">
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-3 py-1 rounded-full bg-navy text-white font-extrabold">Selected: <span id="qpSelectedCount">0</span> Questions</span>
                <button type="button" onclick="selectAllFilteredQ()" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-bold text-navy hover:bg-slate-100">Select All Filtered</button>
                <button type="button" onclick="clearSelectedQ()" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 font-bold text-slate-600 hover:bg-slate-100">Clear Selection</button>
                <button type="button" onclick="previewSelectedQ()" class="px-3 py-1.5 rounded-lg bg-sky-50 border border-sky-200 font-bold text-sky-800 hover:bg-sky-100">Preview Selected</button>
              </div>
              <button type="submit" id="tbBuildBtn" disabled class="px-5 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 disabled:opacity-45 disabled:cursor-not-allowed text-white font-bold shadow transition">
                Build Test Paper
              </button>
            </div>
          </div>
        </form>
      </div>

      <!-- Delete Confirmation Modal -->
      <div id="tbDeleteModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
          <h3 class="text-lg font-extrabold text-navy">Delete Test Paper</h3>
          <p id="tbDeleteText" class="text-xs text-slate-600 bg-slate-50 p-3 rounded-xl border"></p>
          <div class="flex justify-end gap-2 text-xs">
            <button type="button" onclick="document.getElementById('tbDeleteModal').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-slate-100 text-navy font-bold">Cancel</button>
            <button type="button" id="tbConfirmDeleteBtn" class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold">Delete Test</button>
          </div>
        </div>
      </div>

      <!-- Preview Selected Questions Modal -->
      <div id="tbPreviewModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-2xl w-full max-h-[80vh] flex flex-col shadow-2xl overflow-hidden">
          <div class="px-5 py-3.5 bg-slate-50 border-b flex justify-between items-center">
            <h3 class="font-extrabold text-navy text-sm" id="tbPreviewTitle">Selected Questions</h3>
            <button type="button" onclick="document.getElementById('tbPreviewModal').classList.add('hidden')" class="text-xl font-bold">&times;</button>
          </div>
          <div id="tbPreviewBody" class="p-5 overflow-y-auto space-y-2.5 text-xs"></div>
        </div>
      </div>
    `;

    document.getElementById('testBuilderForm').addEventListener('submit', submitTestBuilder);
    renderExistingTests();
    renderQuestionPicker();
  }

  function switchTbTab(tab) {
    tbActiveTab = tab;
    document.getElementById('tbExistingTab').classList.toggle('hidden', tab !== 'existing');
    document.getElementById('tbCreateTab').classList.toggle('hidden', tab !== 'create');
    document.getElementById('tabBtnExisting').className = `px-4 py-2 rounded-xl font-bold transition ${tab === 'existing' ? 'bg-navy text-white shadow' : 'bg-white border border-slate-200 text-navy hover:bg-slate-50'}`;
    document.getElementById('tabBtnCreate').className = `px-4 py-2 rounded-xl font-bold transition ${tab === 'create' ? 'bg-saffron text-white shadow' : 'bg-white border border-slate-200 text-navy hover:border-saffron'}`;
  }

  function openNewTestTab() {
    document.getElementById('tbEditId').value = '0';
    document.getElementById('tbFormHeading').textContent = 'Create New PYQ Test';
    document.getElementById('testBuilderForm').reset();
    tbSelectedQIds.clear();
    renderQuestionPicker();
    switchTbTab('create');
  }

  function renderExistingTests() {
    const q = (document.getElementById('etSearch')?.value || '').trim().toLowerCase();
    const ex = document.getElementById('etExam')?.value || '';
    const ac = document.getElementById('etAccess')?.value || '';
    const st = document.getElementById('etStatus')?.value || '';
    const canPublish = Auth.hasPerm('tests.publish');

    const rows = tbTests.filter(t => {
      if (q && !t.title.toLowerCase().includes(q)) return false;
      if (ex && t.exam_code !== ex) return false;
      if (ac && t.access_type !== ac) return false;
      if (st && t.status !== st) return false;
      return true;
    });

    document.getElementById('existingTestsList').innerHTML = rows.map(t => {
      const qCnt = Number(t.question_count || 0);
      const isZero = qCnt === 0;
      const isPub = t.status === 'published';
      return `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-col justify-between space-y-4">
          <div class="space-y-2">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <span class="px-2.5 py-0.5 rounded-lg bg-navy text-white text-[11px] font-extrabold uppercase">${escapeHtml(t.exam_code)}</span>
              <div class="flex items-center gap-1.5 text-[10px] font-extrabold uppercase">
                <span class="px-2 py-0.5 rounded-full ${t.access_type === 'free' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">${escapeHtml(t.access_type)}</span>
                <span class="px-2 py-0.5 rounded-full ${isPub ? 'bg-sky-100 text-sky-800' : 'bg-slate-100 text-slate-600'}">${escapeHtml(t.status)}</span>
              </div>
            </div>
            <h3 class="font-extrabold text-navy text-base leading-snug">${escapeHtml(t.title)}</h3>
            <div class="flex flex-wrap items-center gap-3 text-xs font-semibold">
              <span class="${isZero ? 'text-red-600 font-extrabold' : 'text-slate-600'}">${qCnt} Questions${isZero ? ' (Empty)' : ''}</span> •
              <span class="text-slate-600">${t.duration_minutes} mins</span> •
              <span class="text-slate-600">Neg: -${t.negative_marking_ratio}</span>
            </div>
          </div>

          <div class="flex flex-wrap gap-2 pt-3 border-t border-slate-100 text-xs">
            <button type="button" onclick="editTest(${t.id})" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 text-navy font-bold">Edit / Manage Questions</button>
            ${canPublish ? `
              <button type="button" onclick="togglePublishTest(${t.id}, '${isPub ? 'draft' : 'published'}')"
                class="px-3 py-1.5 rounded-lg ${isPub ? 'bg-amber-100 text-amber-800 hover:bg-amber-200' : 'bg-emerald-600 text-white hover:bg-emerald-700'} font-bold">
                ${isPub ? 'Unpublish' : 'Publish'}
              </button>
            ` : ''}
            <button type="button" onclick="confirmDeleteTest(${t.id}, '${escapeHtml(t.title)}')" class="px-3 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 font-bold">Delete</button>
          </div>
        </div>
      `;
    }).join('') || '<div class="col-span-full bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No test papers match your filters.</div>';
  }

  function getFilteredPickerQuestions() {
    const q = (document.getElementById('qpSearch')?.value || '').trim().toLowerCase();
    const ex = document.getElementById('qpExam')?.value || '';
    const yr = document.getElementById('qpYear')?.value || '';
    const su = document.getElementById('qpSubject')?.value || '';

    return tbQuestions.filter(item => {
      if (ex && item.exam_code !== ex) return false;
      if (yr && String(item.exam_year) !== yr) return false;
      if (su && (item.subject_name || 'General') !== su) return false;
      if (q && !(`${item.question_en} ${item.question_hi || ''} ${item.paper_title || ''}`.toLowerCase().includes(q))) return false;
      return true;
    });
  }

  function renderQuestionPicker() {
    const filtered = getFilteredPickerQuestions();
    const groupsMap = new Map();
    filtered.forEach(q => {
      const key = q.paper_id ? `paper_${q.paper_id}` : `grp_${q.exam_code}_${q.exam_year}`;
      const label = q.paper_title ? `${q.paper_title}` : `${q.exam_code} ${q.exam_year}`;
      if (!groupsMap.has(key)) groupsMap.set(key, { key, label, exam: q.exam_code, year: q.exam_year, items: [] });
      groupsMap.get(key).items.push(q);
    });

    const groups = Array.from(groupsMap.values());
    document.getElementById('qpGroupsContainer').innerHTML = groups.map(g => {
      const collapsed = tbCollapsedGroups.has(g.key);
      const allChecked = g.items.length > 0 && g.items.every(x => tbSelectedQIds.has(Number(x.id)));
      return `
        <div class="border border-slate-200 rounded-xl overflow-hidden">
          <div class="bg-slate-50 px-3.5 py-2.5 flex items-center justify-between gap-2 text-xs">
            <label class="flex items-center gap-2 font-extrabold text-navy cursor-pointer">
              <input type="checkbox" ${allChecked ? 'checked' : ''} onchange="toggleGroupSelection('${escapeHtml(g.key)}', this.checked)" class="w-4 h-4 rounded border-slate-300 text-saffron">
              <span>${escapeHtml(g.label)}</span>
              <span class="px-2 py-0.5 rounded-full bg-white border border-slate-200 text-[10px] font-bold text-slate-600">${g.items.length} Questions</span>
            </label>
            <button type="button" onclick="toggleGroupCollapse('${escapeHtml(g.key)}')" class="text-[11px] font-bold text-saffron hover:underline">
              ${collapsed ? 'Expand' : 'Collapse'}
            </button>
          </div>
          <div class="${collapsed ? 'hidden' : ''} divide-y divide-slate-100 p-2 space-y-1">
            ${g.items.map(item => `
              <label class="flex items-start gap-2.5 p-2 rounded-lg hover:bg-slate-50 cursor-pointer text-xs">
                <input type="checkbox" ${tbSelectedQIds.has(Number(item.id)) ? 'checked' : ''} onchange="toggleSingleQ(${item.id}, this.checked)" class="mt-0.5 w-3.5 h-3.5 rounded border-slate-300 text-saffron">
                <div class="min-w-0">
                  <span class="font-mono text-[10px] text-slate-400 mr-1">#${item.id}</span>
                  <span class="text-slate-800">${escapeHtml(item.question_en.slice(0, 120))}${item.question_en.length > 120 ? '...' : ''}</span>
                </div>
              </label>
            `).join('')}
          </div>
        </div>
      `;
    }).join('') || '<div class="text-xs text-slate-400 py-8 text-center">No published questions match your picker filters.</div>';

    syncPickerCounter();
  }

  function toggleGroupCollapse(key) {
    if (tbCollapsedGroups.has(key)) tbCollapsedGroups.delete(key);
    else tbCollapsedGroups.add(key);
    renderQuestionPicker();
  }

  function toggleGroupSelection(key, checked) {
    const filtered = getFilteredPickerQuestions();
    filtered.forEach(q => {
      const gKey = q.paper_id ? `paper_${q.paper_id}` : `grp_${q.exam_code}_${q.exam_year}`;
      if (gKey === key) {
        if (checked) tbSelectedQIds.add(Number(q.id));
        else tbSelectedQIds.delete(Number(q.id));
      }
    });
    renderQuestionPicker();
  }

  function toggleSingleQ(id, checked) {
    if (checked) tbSelectedQIds.add(Number(id));
    else tbSelectedQIds.delete(Number(id));
    syncPickerCounter();
  }

  function selectAllFilteredQ() {
    getFilteredPickerQuestions().forEach(q => tbSelectedQIds.add(Number(q.id)));
    renderQuestionPicker();
  }

  function clearSelectedQ() {
    tbSelectedQIds.clear();
    renderQuestionPicker();
  }

  function syncPickerCounter() {
    const cnt = tbSelectedQIds.size;
    const cntEl = document.getElementById('qpSelectedCount');
    const btn = document.getElementById('tbBuildBtn');
    if (cntEl) cntEl.textContent = String(cnt);
    if (btn) btn.disabled = cnt === 0;
  }

  function previewSelectedQ() {
    const items = tbQuestions.filter(q => tbSelectedQIds.has(Number(q.id)));
    document.getElementById('tbPreviewTitle').textContent = `Selected Questions (${items.length})`;
    document.getElementById('tbPreviewBody').innerHTML = items.map((q, i) => `
      <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
        <span class="font-bold text-navy mr-1">${i + 1}. (#${q.id})</span>
        <span>${escapeHtml(q.question_en)}</span>
      </div>
    `).join('') || '<div class="text-slate-400 text-center py-6">No questions selected yet.</div>';
    document.getElementById('tbPreviewModal').classList.remove('hidden');
  }

  async function editTest(id) {
    const res = await adminFetch('tests/get', { query: `id=${id}` });
    const t = res.test;
    switchTbTab('create');
    document.getElementById('tbEditId').value = String(t.id);
    document.getElementById('tbFormHeading').textContent = `Edit Test #${t.id}: ${t.title}`;
    document.getElementById('tbTitle').value = t.title;
    document.getElementById('tbExam').value = String(t.exam_id);
    document.getElementById('tbType').value = t.test_type;
    document.getElementById('tbDuration').value = String(t.duration_minutes);
    document.getElementById('tbNeg').value = String(t.negative_marking_ratio);
    const accRadio = document.querySelector(`input[name="tbAccess"][value="${t.access_type}"]`);
    if (accRadio) accRadio.checked = true;
    document.getElementById('tbStatus').value = t.status === 'published' ? 'published' : 'draft';
    document.getElementById('tbDisablePalette').checked = Number(t.disable_question_palette || 0) === 1;
    document.getElementById('tbAllowPause').checked = Number(t.allow_test_pause ?? 1) === 1;
    tbSelectedQIds = new Set((t.question_ids || []).map(Number));
    renderQuestionPicker();
  }

  async function submitTestBuilder(e) {
    e.preventDefault();
    const qIds = Array.from(tbSelectedQIds);
    if (!qIds.length) return showToast('Select at least 1 question before building.', 'warn');
    const accessVal = document.querySelector('input[name="tbAccess"]:checked')?.value || 'free';
    const editId = Number(document.getElementById('tbEditId').value || 0);
    const statusVal = document.getElementById('tbStatus').value;

    try {
      await adminFetch('tests/save', {
        method: 'POST',
        body: {
          id: editId,
          title: document.getElementById('tbTitle').value.trim(),
          exam_id: Number(document.getElementById('tbExam').value),
          test_type: document.getElementById('tbType').value,
          duration_minutes: Number(document.getElementById('tbDuration').value),
          negative_marking_ratio: Number(document.getElementById('tbNeg').value),
          access_type: accessVal,
          status: statusVal,
          publish_now: statusVal === 'published',
          disable_question_palette: document.getElementById('tbDisablePalette').checked ? 1 : 0,
          allow_test_pause: document.getElementById('tbAllowPause').checked ? 1 : 0,
          question_ids: qIds,
        }
      });
      showToast(editId ? 'Test paper updated!' : 'Test paper created!');
      tbActiveTab = 'existing';
      await loadTestsPage();
    } catch (err) {
      showToast(err.message || 'Failed to save test', 'error');
    }
  }

  async function togglePublishTest(testId, status) {
    await adminFetch('tests/publish', { method: 'POST', body: { test_id: testId, status } });
    showToast(`Test marked ${status}!`);
    loadTestsPage();
  }

  function confirmDeleteTest(testId, title) {
    document.getElementById('tbDeleteText').textContent = `Are you sure you want to delete "${title}" (#${testId})?`;
    document.getElementById('tbConfirmDeleteBtn').onclick = async () => {
      await adminFetch('tests/delete', { method: 'POST', body: { test_id: testId } });
      document.getElementById('tbDeleteModal').classList.add('hidden');
      showToast('Test paper deleted');
      loadTestsPage();
    };
    document.getElementById('tbDeleteModal').classList.remove('hidden');
  }

  loadTestsPage();
</script>
