<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'PYQ Question Bank — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';

$qbFlashError = $_SESSION['qb_flash_error'] ?? null;
$qbFlashSuccess = $_SESSION['qb_flash_success'] ?? null;
unset($_SESSION['qb_flash_error'], $_SESSION['qb_flash_success']);
?>
<?php if ($qbFlashError): ?>
  <div class="mb-4 p-4 rounded-xl bg-red-50 border border-red-300 text-red-800 text-sm font-bold flex items-center justify-between">
    <span><?= htmlspecialchars((string) $qbFlashError, ENT_QUOTES, 'UTF-8') ?></span>
    <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none">&times;</button>
  </div>
<?php endif; ?>
<?php if ($qbFlashSuccess): ?>
  <div class="mb-4 p-4 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-800 text-sm font-bold flex items-center justify-between">
    <span><?= htmlspecialchars((string) $qbFlashSuccess, ENT_QUOTES, 'UTF-8') ?></span>
    <button type="button" onclick="this.parentElement.remove()" class="text-lg leading-none">&times;</button>
  </div>
<?php endif; ?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/bulk_upload_modal.php'; ?>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  let cachedQuestions = [];
  let bulkPreviewRows = [];
  let qbState = { statusCounts: { all: 0, published: 0, pending_review: 0, draft: 0, rejected: 0 }, activeStatus: '', activePaperKey: null, searchTimer: null, selectedIds: new Set() };

  (async function initQuestionBank() {
    const tax = await adminFetch('taxonomy');
    const canCreate = Auth.hasPerm('questions.create');
    const canPublish = Auth.hasPerm('questions.publish');
    const canDelete = Auth.hasPerm('questions.delete');

    document.getElementById('pageRoot').innerHTML = `
      <div class="flex flex-wrap items-center justify-between gap-4 mb-5">
        <div>
          <h1 class="text-2xl font-extrabold text-navy">PYQ Question Bank</h1>
          <p class="text-xs text-slate-600">Bilingual (English + Hindi) Humanities PYQs with Zero-Reload Moderation</p>
        </div>
        <div class="flex flex-wrap gap-2">
          ${canDelete ? `<button id="bulkDeleteBtn" onclick="confirmBulkDeleteQ()" class="hidden px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white text-sm font-bold shadow transition">Delete Selected (<span id="bulkDeleteCount">0</span>)</button>` : ''}
          ${canCreate ? `<button onclick="openQModal()" class="px-4 py-2 rounded-lg bg-saffron hover:bg-orange-600 text-white text-sm font-bold shadow transition">+ Add PYQ</button>` : ''}
          ${canCreate ? `<button onclick="document.getElementById('bulkModal').classList.remove('hidden')" class="px-4 py-2 rounded-lg bg-navy hover:bg-emerald-900 text-white text-sm font-bold transition">Bulk CSV Import</button>` : ''}
        </div>
      </div>

      <div id="qStatusPills" class="flex flex-wrap gap-2 mb-4 text-xs"></div>

      <div class="bg-white p-3.5 rounded-xl border border-slate-200 mb-4 grid grid-cols-2 sm:grid-cols-6 gap-2 text-xs shadow-sm">
        <input id="fSearch" oninput="debounceQFilter()" placeholder="Search EN / HI text..." class="border rounded-lg p-2 sm:col-span-2 outline-none focus:border-saffron">
        <select id="fExam" onchange="fetchQuestionsList()" class="border rounded-lg p-2 bg-white"><option value="">All Exams</option>${tax.exams.map(e=>`<option value="${e.id}">${escapeHtml(e.code)}</option>`).join('')}</select>
        <select id="fSubject" onchange="fetchQuestionsList()" class="border rounded-lg p-2 bg-white"><option value="">All Subjects</option>${tax.subjects.map(s=>`<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('')}</select>
        <select id="fType" onchange="fetchQuestionsList()" class="border rounded-lg p-2 bg-white">
          <option value="">All Types</option><option value="mcq">MCQ</option><option value="assertion_reason">ASSERTION_REASON</option><option value="match_following">MATCH_FOLLOWING</option>
        </select>
        <select id="fStatus" onchange="qbState.activeStatus=this.value; renderQStatusPills(); fetchQuestionsList()" class="border rounded-lg p-2 bg-white">
          <option value="">All Status</option><option value="published">published</option><option value="pending_review">pending_review</option><option value="draft">draft</option><option value="rejected">rejected</option>
        </select>
      </div>

      <!-- 1. Paper List View (Default State) -->
      <div id="paperListSection" class="space-y-3">
        <div class="flex items-center justify-between text-xs text-slate-500">
          <span id="paperCountLabel" class="font-bold text-navy">Loading papers...</span>
          <span>Click any paper to view, moderate, or bulk-delete its questions</span>
        </div>
        <div id="paperListGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
          <div class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-400 text-sm">Loading papers...</div>
        </div>
      </div>

      <!-- 2. Paper Detail / Question List View (On Click) -->
      <div id="paperDetailSection" class="hidden space-y-4">
        <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-sm flex flex-wrap items-center justify-between gap-3">
          <div class="flex flex-wrap items-center gap-3">
            <button type="button" onclick="backToPapersList()" class="px-3.5 py-2 rounded-lg bg-slate-100 hover:bg-slate-200 text-navy text-xs font-bold transition">
              &larr; Back to All Papers
            </button>
            <div>
              <div class="flex items-center gap-2">
                <span id="pdExamBadge" class="px-2 py-0.5 rounded bg-navy text-white text-[10px] font-extrabold uppercase"></span>
                <span id="pdCountBadge" class="text-xs font-semibold text-slate-500"></span>
              </div>
              <h2 id="pdTitle" class="text-base sm:text-lg font-extrabold text-navy mt-0.5"></h2>
            </div>
          </div>
          ${canCreate ? `<button type="button" onclick="addQuestionToActivePaper()" class="px-4 py-2 rounded-lg bg-saffron hover:bg-orange-600 text-white text-xs font-bold shadow transition">+ Add PYQ to this Paper</button>` : ''}
        </div>

        <div class="bg-white rounded-xl border border-slate-200 shadow-sm overflow-x-auto">
          <table class="w-full text-sm text-left">
            <thead class="bg-slate-50 border-b border-slate-200 text-xs uppercase text-slate-500">
              <tr>
                ${canDelete ? `<th class="p-3 w-10"><input type="checkbox" id="qSelectAll" onchange="toggleSelectAllQ(this.checked)" aria-label="Select all questions" class="w-4 h-4 rounded border-slate-300 text-saffron focus:ring-saffron cursor-pointer"></th>` : ''}
                <th class="p-3">ID</th><th class="p-3">Subject / Type</th><th class="p-3">Question (EN / HI)</th><th class="p-3">Status</th><th class="p-3">Actions</th>
              </tr>
            </thead>
            <tbody id="qTableBody" class="divide-y divide-slate-100"></tbody>
          </table>
        </div>
      </div>

      <div id="qViewModal" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-4xl w-full max-h-[90vh] flex flex-col shadow-2xl overflow-hidden">
          <div class="p-5 border-b border-slate-200 bg-slate-50 flex items-center justify-between">
            <div id="qvMetaHeader" class="flex flex-wrap items-center gap-2 text-xs"></div>
            <button onclick="document.getElementById('qViewModal').classList.add('hidden')" class="text-slate-400 hover:text-navy text-xl font-bold">&times;</button>
          </div>
          <div id="qvBody" class="p-6 overflow-y-auto space-y-5 text-sm"></div>
          <div id="qvFooter" class="p-4 border-t border-slate-200 bg-slate-50 flex flex-wrap justify-end gap-2 text-xs"></div>
        </div>
      </div>

      <div id="qEditDrawer" class="hidden fixed inset-0 z-50 bg-black/40 backdrop-blur-sm flex justify-end">
        <div class="bg-white w-full max-w-4xl h-full overflow-y-auto p-6 shadow-2xl">
          <div class="flex justify-between items-center pb-4 mb-4 border-b border-slate-200">
            <div>
              <h3 class="text-lg font-extrabold text-navy" id="qModalTitle">Create PYQ Paper &amp; Questions</h3>
              <p class="text-xs text-slate-500" id="qModalSubtitle">Set paper metadata once, then add multiple bilingual questions onto the same paper.</p>
            </div>
            <button onclick="closeQDrawer()" class="w-8 h-8 rounded-lg bg-slate-100 text-navy font-bold hover:bg-slate-200">&times;</button>
          </div>

          <!-- Multi-Question Paper Builder Form (Create Mode) -->
          <form id="paperMultiForm" action="save_paper_questions.php" method="POST" class="space-y-5 text-sm">
            <input type="hidden" name="csrf_token" value="${escapeHtml(CSRF_TOKEN)}">
            <input type="hidden" name="paper_id" id="pmPaperId" value="">
            <input type="hidden" name="ajax" value="1">

            <!-- Paper Header Section -->
            <div class="bg-slate-50 border border-slate-200 rounded-2xl p-4 space-y-3">
              <div class="flex items-center justify-between">
                <span class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Paper Header (Set Once for Whole Paper)</span>
                <span id="pmPaperBadge" class="hidden px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-bold"></span>
              </div>
              <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
                <div class="sm:col-span-3">
                  <label class="block text-[11px] font-bold text-slate-600 mb-1">Exam Category</label>
                  <select name="exam_id" id="pmExam" required class="w-full border border-slate-200 rounded-lg p-2 bg-white">
                    ${tax.exams.map(e => `<option value="${e.id}">${escapeHtml(e.code)}</option>`).join('')}
                  </select>
                </div>
                <div class="sm:col-span-2">
                  <label class="block text-[11px] font-bold text-slate-600 mb-1">Exam Year</label>
                  <input type="number" name="exam_year" id="pmYear" value="2024" min="1990" max="2035" required class="w-full border border-slate-200 rounded-lg p-2 bg-white">
                </div>
                <div class="sm:col-span-5">
                  <label class="block text-[11px] font-bold text-slate-600 mb-1">Paper Title</label>
                  <input type="text" name="paper_title" id="pmTitle" required placeholder="e.g. UPSC CSE 2024 Prelims - GS Paper 1" class="w-full border border-slate-200 rounded-lg p-2 bg-white">
                </div>
                <div class="sm:col-span-2">
                  <label class="block text-[11px] font-bold text-slate-600 mb-1">Paper Status</label>
                  <select name="paper_status" id="pmStatus" class="w-full border border-slate-200 rounded-lg p-2 bg-white">
                    <option value="draft">draft</option>
                    <option value="pending_review">pending_review</option>
                    ${canPublish ? '<option value="published">published</option>' : ''}
                  </select>
                </div>
              </div>
            </div>

            <!-- Repeatable Question Cards Container -->
            <div id="pmQuestionsContainer" class="space-y-4"></div>

            <div class="flex flex-wrap items-center justify-between gap-3 pt-2 border-t border-slate-200">
              <button type="button" onclick="addPaperQuestionCard()" class="px-4 py-2.5 rounded-xl bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-navy font-bold text-xs transition">
                + Add Another Question
              </button>
              <div class="flex flex-wrap gap-2">
                <button type="button" onclick="submitPaperMultiForm('add_next')" id="pmSaveNextBtn" class="px-4 py-2.5 rounded-xl bg-navy hover:bg-emerald-900 text-white font-bold text-xs transition">
                  Save &amp; Add Next Question
                </button>
                <button type="button" onclick="submitPaperMultiForm('complete')" id="pmSaveCompleteBtn" class="px-5 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-bold text-xs shadow transition">
                  Save Complete Paper
                </button>
                <button type="button" onclick="closeQDrawer()" class="px-4 py-2.5 rounded-xl bg-slate-100 text-navy font-bold text-xs">Cancel</button>
              </div>
            </div>
          </form>

          <!-- Single-Question Edit Form (Edit Mode) -->
          <form id="qForm" class="hidden space-y-3 text-sm">
            <input type="hidden" id="qEditId" value="">
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
              <select id="qExam" class="border rounded-lg p-2">${tax.exams.map(e => `<option value="${e.id}">${escapeHtml(e.code)}</option>`).join('')}</select>
              <input type="number" id="qYear" value="2024" class="border rounded-lg p-2" placeholder="Year">
              <select id="qType" class="border rounded-lg p-2"><option value="mcq">MCQ</option><option value="assertion_reason">ASSERTION_REASON</option><option value="match_following">MATCH_FOLLOWING</option></select>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
              <div><label class="text-[11px] font-bold text-slate-500">Question Stem (EN)</label><textarea id="qEn" required rows="3" class="w-full border rounded-lg p-2.5 mt-1"></textarea></div>
              <div><label class="text-[11px] font-bold text-slate-500">प्रश्न (हिंदी)</label><textarea id="qHi" rows="3" class="w-full border rounded-lg p-2.5 mt-1"></textarea></div>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
              <div class="space-y-1.5">
                <div class="text-xs font-bold text-navy">Options (English)</div>
                <input id="optA" required class="w-full border rounded-lg p-2" placeholder="Option A (EN)">
                <input id="optB" required class="w-full border rounded-lg p-2" placeholder="Option B (EN)">
                <input id="optC" required class="w-full border rounded-lg p-2" placeholder="Option C (EN)">
                <input id="optD" required class="w-full border rounded-lg p-2" placeholder="Option D (EN)">
              </div>
              <div class="space-y-1.5">
                <div class="text-xs font-bold text-navy">Options (हिंदी)</div>
                <input id="optAHi" class="w-full border rounded-lg p-2" placeholder="विकल्प A (HI)">
                <input id="optBHi" class="w-full border rounded-lg p-2" placeholder="विकल्प B (HI)">
                <input id="optCHi" class="w-full border rounded-lg p-2" placeholder="विकल्प C (HI)">
                <input id="optDHi" class="w-full border rounded-lg p-2" placeholder="विकल्प D (HI)">
              </div>
            </div>
            <div class="grid grid-cols-3 gap-3">
              <select id="qCorrect" class="border rounded-lg p-2"><option value="A">Correct: A</option><option value="B">Correct: B</option><option value="C">Correct: C</option><option value="D">Correct: D</option></select>
              <select id="qDiff" class="border rounded-lg p-2"><option value="easy">Easy</option><option value="medium" selected>Medium</option><option value="hard">Hard</option></select>
              <select id="qStatus" class="border rounded-lg p-2">
                <option value="draft">draft</option><option value="pending_review">pending_review</option>
                ${canPublish ? '<option value="published">published</option><option value="rejected">rejected</option>' : ''}
              </select>
            </div>
            <div class="grid sm:grid-cols-2 gap-3">
              <div><label class="text-[11px] font-bold text-slate-500">Explanation (EN)</label><textarea id="expEn" rows="2" class="w-full border rounded-lg p-2.5 mt-1"></textarea></div>
              <div><label class="text-[11px] font-bold text-slate-500">व्याख्या (हिंदी)</label><textarea id="expHi" rows="2" class="w-full border rounded-lg p-2.5 mt-1"></textarea></div>
            </div>
            <div class="flex gap-2 pt-3">
              <button type="submit" id="qSaveBtn" class="flex-1 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-bold shadow transition">Save Changes</button>
              <button type="button" onclick="closeQDrawer()" class="px-5 py-2.5 rounded-xl bg-slate-100 text-navy font-bold">Cancel</button>
            </div>
          </form>
        </div>
      </div>

      <div id="qDeleteModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
        <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl">
          <h3 class="text-lg font-extrabold text-navy mb-2">Confirm Delete PYQ</h3>
          <p id="qDeleteSnippet" class="text-xs text-slate-600 bg-slate-50 p-3 rounded-lg border mb-4"></p>
          <div class="flex justify-end gap-2 text-xs">
            <button type="button" onclick="document.getElementById('qDeleteModal').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-slate-100 text-navy font-bold">Cancel</button>
            <button type="button" id="qConfirmDelBtn" class="px-4 py-2 rounded-lg bg-red-600 hover:bg-red-700 text-white font-bold">Delete Question</button>
          </div>
        </div>
      </div>
    `;

    document.getElementById('qForm').addEventListener('submit', submitQForm);
    await fetchQuestionsList();
  })();

  function renderQStatusPills() {
    const c = qbState.statusCounts;
    const pills = [
      { key: '', label: `All (${c.all})` },
      { key: 'published', label: `Published (${c.published})` },
      { key: 'pending_review', label: `Pending Review (${c.pending_review})` },
      { key: 'draft', label: `Draft (${c.draft})` },
      { key: 'rejected', label: `Rejected (${c.rejected})` },
    ];
    document.getElementById('qStatusPills').innerHTML = pills.map(p => `
      <button type="button" onclick="qbState.activeStatus='${p.key}'; document.getElementById('fStatus').value='${p.key}'; renderQStatusPills(); fetchQuestionsList();"
        class="px-3.5 py-1.5 rounded-full font-bold border transition ${qbState.activeStatus === p.key ? 'bg-saffron text-white border-saffron shadow-sm' : 'bg-white text-navy border-slate-200 hover:border-saffron'}">
        ${p.label}
      </button>
    `).join('');
  }

  function debounceQFilter() {
    clearTimeout(qbState.searchTimer);
    qbState.searchTimer = setTimeout(fetchQuestionsList, 280);
  }

  async function fetchQuestionsList() {
    const p = new URLSearchParams();
    const s = document.getElementById('fSearch')?.value.trim();
    const ex = document.getElementById('fExam')?.value;
    const su = document.getElementById('fSubject')?.value;
    const ty = document.getElementById('fType')?.value;
    const st = document.getElementById('fStatus')?.value;
    if (s) p.set('q', s);
    if (ex) p.set('exam_id', ex);
    if (su) p.set('subject_id', su);
    if (ty) p.set('question_type', ty);
    if (st) p.set('status', st);

    const res = await adminFetch('questions', { query: p.toString() });
    cachedQuestions = res.questions || [];
    qbState.selectedIds.clear();
    if (res.status_counts) qbState.statusCounts = res.status_counts;
    renderQStatusPills();
    renderQTableRows();
  }

  function getQuestionPaperGroup(q) {
    if (q.paper_id) {
      return {
        key: `paper_${q.paper_id}`,
        paperId: Number(q.paper_id),
        examId: Number(q.exam_id),
        examCode: q.exam_code || 'EXAM',
        year: Number(q.exam_year || 2024),
        title: q.paper_title || `${q.exam_code} ${q.exam_year} — General`,
      };
    }
    const subj = q.subject_name || 'General';
    return {
      key: `group_${q.exam_code}_${q.exam_year}_${subj}`,
      paperId: 0,
      examId: Number(q.exam_id),
      examCode: q.exam_code || 'EXAM',
      year: Number(q.exam_year || 2024),
      title: `${q.exam_code} ${q.exam_year} — ${subj}`,
    };
  }

  function buildPaperGroups() {
    const map = new Map();
    cachedQuestions.forEach(q => {
      const g = getQuestionPaperGroup(q);
      if (!map.has(g.key)) {
        map.set(g.key, { ...g, questions: [], counts: { published: 0, pending_review: 0, draft: 0, rejected: 0 } });
      }
      const entry = map.get(g.key);
      entry.questions.push(q);
      if (entry.counts[q.status] !== undefined) entry.counts[q.status]++;
    });
    return Array.from(map.values());
  }

  function openPaperView(paperKey) {
    qbState.activePaperKey = paperKey;
    qbState.selectedIds.clear();
    renderQTableRows();
  }

  function backToPapersList() {
    qbState.activePaperKey = null;
    qbState.selectedIds.clear();
    renderQTableRows();
  }

  function addQuestionToActivePaper() {
    const groups = buildPaperGroups();
    const active = groups.find(g => g.key === qbState.activePaperKey);
    openQModal(0);
    if (active) {
      document.getElementById('pmExam').value = String(active.examId);
      document.getElementById('pmYear').value = String(active.year);
      document.getElementById('pmTitle').value = active.title;
      if (active.paperId > 0) {
        document.getElementById('pmPaperId').value = String(active.paperId);
        const badge = document.getElementById('pmPaperBadge');
        badge.textContent = `Paper #${active.paperId} • ${active.questions.length} existing`;
        badge.classList.remove('hidden');
        pmBaseQuestionNumber = active.questions.length + 1;
        reindexPaperQuestionCards();
      }
    }
  }

  function buildQRowHtml(q) {
    const canPublish = Auth.hasPerm('questions.publish');
    const canEdit = Auth.hasPerm('questions.edit');
    const canDelete = Auth.hasPerm('questions.delete');
    const isChecked = qbState.selectedIds.has(Number(q.id));
    const badgeCls = q.status === 'published' ? 'bg-emerald-100 text-emerald-800'
      : q.status === 'pending_review' ? 'bg-amber-100 text-amber-800'
      : q.status === 'rejected' ? 'bg-red-100 text-red-700' : 'bg-slate-100 text-slate-600';

    return `
      <tr id="qRow_${q.id}" class="hover:bg-slate-50 transition-colors duration-300 ${isChecked ? 'bg-red-50/40' : ''}">
        ${canDelete ? `<td class="p-3 w-10"><input type="checkbox" class="q-row-check w-4 h-4 rounded border-slate-300 text-saffron focus:ring-saffron cursor-pointer" data-qid="${q.id}" ${isChecked ? 'checked' : ''} onchange="toggleSelectQ(${q.id}, this.checked)" aria-label="Select question #${q.id}"></td>` : ''}
        <td class="p-3 font-mono text-xs">#${q.id}</td>
        <td class="p-3"><div class="font-semibold">${escapeHtml(q.subject_name || 'General')}</div><div class="text-[11px] text-slate-500 uppercase">${escapeHtml(q.question_type)}</div></td>
        <td class="p-3 max-w-md"><div class="line-clamp-2 text-slate-800 whitespace-pre-line">${escapeHtml(q.question_en)}</div>${q.question_hi ? `<div class="text-xs text-slate-500 line-clamp-1 mt-0.5">${escapeHtml(q.question_hi)}</div>` : ''}</td>
        <td class="p-3"><span class="px-2 py-0.5 rounded-full text-xs font-semibold ${badgeCls}">${escapeHtml(q.status)}</span></td>
        <td class="p-3 space-x-1 whitespace-nowrap text-xs">
          <button onclick="openQView(${q.id})" class="px-2 py-1 rounded bg-sky-50 hover:bg-sky-100 text-sky-800 font-bold">View</button>
          ${canEdit ? `<button onclick="openQModal(${q.id})" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 text-navy font-bold">Edit</button>` : ''}
          ${canPublish && q.status !== 'published' ? `<button onclick="setQStatus(${q.id}, 'published')" class="px-2 py-1 rounded bg-emerald-600 hover:bg-emerald-700 text-white font-bold">Approve</button>` : ''}
          ${canPublish && q.status !== 'rejected' ? `<button onclick="setQStatus(${q.id}, 'rejected')" class="px-2 py-1 rounded bg-amber-100 hover:bg-amber-200 text-amber-800 font-bold">Reject</button>` : ''}
          ${canDelete ? `<button onclick="confirmDeleteQ(${q.id})" class="px-2 py-1 rounded bg-red-100 hover:bg-red-200 text-red-700 font-bold">Delete</button>` : ''}
        </td>
      </tr>
    `;
  }

  function getActivePaperQuestions() {
    const groups = buildPaperGroups();
    const active = groups.find(g => g.key === qbState.activePaperKey);
    return active ? active.questions : [];
  }

  function renderQTableRows() {
    const groups = buildPaperGroups();
    const listSec = document.getElementById('paperListSection');
    const detailSec = document.getElementById('paperDetailSection');

    if (qbState.activePaperKey) {
      const active = groups.find(g => g.key === qbState.activePaperKey);
      if (!active) {
        qbState.activePaperKey = null;
      } else {
        listSec.classList.add('hidden');
        detailSec.classList.remove('hidden');
        document.getElementById('pdExamBadge').textContent = `${active.examCode} ${active.year}`;
        document.getElementById('pdCountBadge').textContent = `${active.questions.length} Question(s)`;
        document.getElementById('pdTitle').textContent = active.title;

        const colspan = Auth.hasPerm('questions.delete') ? 6 : 5;
        document.getElementById('qTableBody').innerHTML = active.questions.length
          ? active.questions.map(buildQRowHtml).join('')
          : `<tr><td colspan="${colspan}" class="p-6 text-center text-slate-500">No PYQs in this paper.</td></tr>`;
        syncBulkDeleteUI();
        return;
      }
    }

    // Default Paper List View
    detailSec.classList.add('hidden');
    listSec.classList.remove('hidden');
    document.getElementById('paperCountLabel').textContent = `${groups.length} Paper(s) • ${cachedQuestions.length} Total Questions`;
    document.getElementById('paperListGrid').innerHTML = groups.length
      ? groups.map(g => `
        <div onclick="openPaperView('${escapeHtml(g.key)}')"
          class="bg-white rounded-2xl border border-slate-200 hover:border-saffron p-5 shadow-sm hover:shadow-md transition cursor-pointer flex flex-col justify-between space-y-4">
          <div class="space-y-2">
            <div class="flex items-center justify-between gap-2">
              <span class="px-2.5 py-0.5 rounded-lg bg-navy text-white text-[11px] font-extrabold uppercase">${escapeHtml(g.examCode)} ${g.year}</span>
              <span class="text-xs font-bold text-slate-500">${g.questions.length} Questions</span>
            </div>
            <h3 class="text-base font-extrabold text-navy leading-snug">${escapeHtml(g.title)}</h3>
            <div class="flex flex-wrap gap-1.5 text-[10px] font-bold pt-1">
              <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800">${g.counts.published} Published</span>
              <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800">${g.counts.pending_review} Pending</span>
              <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600">${g.counts.draft} Draft</span>
              ${g.counts.rejected ? `<span class="px-2 py-0.5 rounded-full bg-red-100 text-red-700">${g.counts.rejected} Rejected</span>` : ''}
            </div>
          </div>
          <div class="pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-bold text-saffron">
            <span>Open Paper &amp; Moderate</span>
            <span>&rarr;</span>
          </div>
        </div>
      `).join('')
      : '<div class="col-span-full bg-white rounded-xl border border-slate-200 p-8 text-center text-slate-500 text-sm">No papers or PYQs match your filters.</div>';
    syncBulkDeleteUI();
  }

  function toggleSelectQ(id, checked) {
    const numId = Number(id);
    if (checked) qbState.selectedIds.add(numId);
    else qbState.selectedIds.delete(numId);
    const rowEl = document.getElementById(`qRow_${numId}`);
    if (rowEl) rowEl.classList.toggle('bg-red-50/40', checked);
    syncBulkDeleteUI();
  }

  function toggleSelectAllQ(checked) {
    qbState.selectedIds.clear();
    const visible = getActivePaperQuestions();
    if (checked) visible.forEach(q => qbState.selectedIds.add(Number(q.id)));
    document.querySelectorAll('.q-row-check').forEach(cb => {
      cb.checked = checked;
      const rowEl = document.getElementById(`qRow_${cb.dataset.qid}`);
      if (rowEl) rowEl.classList.toggle('bg-red-50/40', checked);
    });
    syncBulkDeleteUI();
  }

  function syncBulkDeleteUI() {
    const btn = document.getElementById('bulkDeleteBtn');
    const countEl = document.getElementById('bulkDeleteCount');
    const selectAll = document.getElementById('qSelectAll');
    const selectedCount = qbState.selectedIds.size;
    if (btn && countEl) {
      countEl.textContent = String(selectedCount);
      btn.classList.toggle('hidden', selectedCount === 0);
    }
    if (selectAll) {
      const total = getActivePaperQuestions().length;
      selectAll.checked = total > 0 && selectedCount === total;
      selectAll.indeterminate = selectedCount > 0 && selectedCount < total;
    }
  }

  async function openQView(id) {
    const res = await adminFetch('questions/get', { query: `id=${id}` });
    const q = res.question;
    document.getElementById('qvMetaHeader').innerHTML = `
      <span class="font-mono font-bold text-navy">#${q.id}</span>
      <span class="px-2 py-0.5 rounded bg-navy text-white font-bold">${escapeHtml(q.exam_code)} ${q.exam_year}</span>
      <span class="px-2 py-0.5 rounded bg-emerald-50 text-navy font-semibold">${escapeHtml(q.subject_name)}</span>
      <span class="px-2 py-0.5 rounded bg-slate-200 text-navy uppercase font-semibold">${escapeHtml(q.question_type)}</span>
      <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold">${escapeHtml(q.status)}</span>
    `;
    document.getElementById('qvBody').innerHTML = `
      <div class="grid md:grid-cols-2 gap-5">
        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3">
          <div class="text-xs font-extrabold uppercase text-navy">English Version</div>
          <div class="whitespace-pre-line font-medium text-slate-900">${escapeHtml(q.question_en)}</div>
          <div class="space-y-1.5 text-xs">${['A','B','C','D'].map(k => `<div class="p-2 rounded-lg border ${q.correct_option===k ? 'bg-emerald-50 border-emerald-400 font-bold' : 'bg-white border-slate-200'}"><strong>(${k})</strong> ${escapeHtml(q.options_en?.[k] || '')}</div>`).join('')}</div>
        </div>
        <div class="bg-slate-50 p-4 rounded-xl border border-slate-200 space-y-3">
          <div class="text-xs font-extrabold uppercase text-navy">हिंदी संस्करण</div>
          <div class="whitespace-pre-line font-medium text-slate-900">${escapeHtml(q.question_hi || 'Hindi text not added yet.')}</div>
          <div class="space-y-1.5 text-xs">${['A','B','C','D'].map(k => `<div class="p-2 rounded-lg border ${q.correct_option===k ? 'bg-emerald-50 border-emerald-400 font-bold' : 'bg-white border-slate-200'}"><strong>(${k})</strong> ${escapeHtml(q.options_hi?.[k] || '-')}</div>`).join('')}</div>
        </div>
      </div>
      <div class="p-4 rounded-xl border border-emerald-300 space-y-2" style="background:#DCFCE7">
        <div class="font-extrabold text-navy">Correct Answer: Option (${escapeHtml(q.correct_option)})</div>
        <div class="text-xs text-slate-800"><strong>Explanation (EN):</strong> ${escapeHtml(q.explanation_en || 'N/A')}</div>
        ${q.explanation_hi ? `<div class="text-xs text-slate-800"><strong>व्याख्या (HI):</strong> ${escapeHtml(q.explanation_hi)}</div>` : ''}
      </div>
    `;
    document.getElementById('qvFooter').innerHTML = `
      ${Auth.hasPerm('questions.edit') ? `<button onclick="document.getElementById('qViewModal').classList.add('hidden'); openQModal(${q.id})" class="px-4 py-2 rounded-lg bg-navy text-white font-bold">Switch to Edit Mode</button>` : ''}
      ${Auth.hasPerm('questions.publish') && q.status !== 'published' ? `<button onclick="setQStatus(${q.id}, 'published'); document.getElementById('qViewModal').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-emerald-600 text-white font-bold">Approve</button>` : ''}
      <button onclick="document.getElementById('qViewModal').classList.add('hidden')" class="px-4 py-2 rounded-lg bg-white border border-slate-300 text-navy font-bold">Close</button>
    `;
    document.getElementById('qViewModal').classList.remove('hidden');
  }

  let pmBaseQuestionNumber = 1;

  function addPaperQuestionCard() {
    const container = document.getElementById('pmQuestionsContainer');
    const idx = container.children.length;
    const displayNum = pmBaseQuestionNumber + idx;
    const card = document.createElement('div');
    card.className = 'pm-q-card bg-white border border-slate-200 rounded-2xl p-4 space-y-3 shadow-xs';
    card.innerHTML = `
      <div class="flex items-center justify-between border-b border-slate-100 pb-2.5">
        <span class="pm-q-num text-xs font-extrabold uppercase tracking-wider text-navy">Question #${displayNum}</span>
        <div class="flex items-center gap-2">
          <select data-field="question_type" class="border border-slate-200 rounded-lg px-2 py-1 text-xs bg-white">
            <option value="mcq">MCQ</option>
            <option value="assertion_reason">ASSERTION_REASON</option>
            <option value="match_following">MATCH_FOLLOWING</option>
          </select>
          <select data-field="difficulty" class="border border-slate-200 rounded-lg px-2 py-1 text-xs bg-white">
            <option value="medium" selected>Medium</option>
            <option value="easy">Easy</option>
            <option value="hard">Hard</option>
          </select>
          <button type="button" onclick="removePaperQuestionCard(this)" class="pm-remove-btn px-2.5 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold">Remove</button>
        </div>
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="text-[11px] font-bold text-slate-500">Question Stem (EN) *</label>
          <textarea data-field="question_en" required rows="3" class="w-full border border-slate-200 rounded-lg p-2.5 mt-1"></textarea>
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-500">प्रश्न (हिंदी)</label>
          <textarea data-field="question_hi" rows="3" class="w-full border border-slate-200 rounded-lg p-2.5 mt-1"></textarea>
        </div>
      </div>
      <div class="grid sm:grid-cols-2 gap-3">
        <div class="space-y-1.5">
          <div class="text-xs font-bold text-navy">Options (English)</div>
          <input data-field="option_a_en" required class="w-full border border-slate-200 rounded-lg p-2" placeholder="Option A (EN)">
          <input data-field="option_b_en" required class="w-full border border-slate-200 rounded-lg p-2" placeholder="Option B (EN)">
          <input data-field="option_c_en" required class="w-full border border-slate-200 rounded-lg p-2" placeholder="Option C (EN)">
          <input data-field="option_d_en" required class="w-full border border-slate-200 rounded-lg p-2" placeholder="Option D (EN)">
        </div>
        <div class="space-y-1.5">
          <div class="text-xs font-bold text-navy">Options (हिंदी)</div>
          <input data-field="option_a_hi" class="w-full border border-slate-200 rounded-lg p-2" placeholder="विकल्प A (HI)">
          <input data-field="option_b_hi" class="w-full border border-slate-200 rounded-lg p-2" placeholder="विकल्प B (HI)">
          <input data-field="option_c_hi" class="w-full border border-slate-200 rounded-lg p-2" placeholder="विकल्प C (HI)">
          <input data-field="option_d_hi" class="w-full border border-slate-200 rounded-lg p-2" placeholder="विकल्प D (HI)">
        </div>
      </div>
      <div class="grid sm:grid-cols-3 gap-3 items-end">
        <div>
          <label class="text-[11px] font-bold text-slate-500">Correct Answer</label>
          <select data-field="correct_option" class="w-full border border-slate-200 rounded-lg p-2 mt-1 bg-white">
            <option value="A">Correct: A</option><option value="B">Correct: B</option><option value="C">Correct: C</option><option value="D">Correct: D</option>
          </select>
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-500">Explanation (EN)</label>
          <textarea data-field="explanation_en" rows="2" class="w-full border border-slate-200 rounded-lg p-2 mt-1"></textarea>
        </div>
        <div>
          <label class="text-[11px] font-bold text-slate-500">व्याख्या (हिंदी)</label>
          <textarea data-field="explanation_hi" rows="2" class="w-full border border-slate-200 rounded-lg p-2 mt-1"></textarea>
        </div>
      </div>
    `;
    container.appendChild(card);
    reindexPaperQuestionCards();
  }

  function removePaperQuestionCard(btn) {
    const container = document.getElementById('pmQuestionsContainer');
    if (container.children.length <= 1) {
      return showToast('At least one question card is required.', 'warn');
    }
    btn.closest('.pm-q-card').remove();
    reindexPaperQuestionCards();
  }

  function reindexPaperQuestionCards() {
    const cards = document.querySelectorAll('#pmQuestionsContainer .pm-q-card');
    cards.forEach((card, idx) => {
      card.querySelector('.pm-q-num').textContent = `Question #${pmBaseQuestionNumber + idx}`;
      const remBtn = card.querySelector('.pm-remove-btn');
      if (remBtn) remBtn.classList.toggle('hidden', cards.length <= 1);
      card.querySelectorAll('[data-field]').forEach(el => {
        el.name = `questions[${idx}][${el.dataset.field}]`;
      });
    });
  }

  async function submitPaperMultiForm(mode) {
    const form = document.getElementById('paperMultiForm');
    if (!form.reportValidity()) return;

    const btnNext = document.getElementById('pmSaveNextBtn');
    const btnComplete = document.getElementById('pmSaveCompleteBtn');
    btnNext.disabled = true;
    btnComplete.disabled = true;

    try {
      const fd = new FormData(form);
      fd.set('save_mode', mode);
      const res = await fetch('save_paper_questions.php', {
        method: 'POST',
        body: fd,
        headers: { 'Accept': 'application/json' }
      });
      const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
      if (!res.ok || !data.success) throw new Error(data.error || 'Failed to save paper questions');

      showToast(`Saved ${data.inserted} question(s) to ${data.paper_title} (Total: ${data.total_in_paper})`);
      await fetchQuestionsList();

      if (mode === 'add_next') {
        document.getElementById('pmPaperId').value = String(data.paper_id);
        const badge = document.getElementById('pmPaperBadge');
        badge.textContent = `Paper #${data.paper_id} • ${data.total_in_paper} saved`;
        badge.classList.remove('hidden');
        pmBaseQuestionNumber = data.next_question_number || (data.total_in_paper + 1);
        document.getElementById('pmQuestionsContainer').innerHTML = '';
        addPaperQuestionCard();
        document.getElementById('qEditDrawer').querySelector('.overflow-y-auto').scrollTop = 0;
      } else {
        closeQDrawer();
      }
    } catch (err) {
      showToast(err.message || 'Save failed', 'error');
    } finally {
      btnNext.disabled = false;
      btnComplete.disabled = false;
    }
  }

  async function openQModal(editId = 0) {
    const multiForm = document.getElementById('paperMultiForm');
    const editForm = document.getElementById('qForm');
    if (editId) {
      multiForm.classList.add('hidden');
      editForm.classList.remove('hidden');
      editForm.reset();
      qEditId.value = String(editId);
      document.getElementById('qModalTitle').textContent = `Edit PYQ #${editId}`;
      document.getElementById('qModalSubtitle').textContent = 'Update this bilingual question.';
      const res = await adminFetch('questions/get', { query: `id=${editId}` });
      const q = res.question;
      qExam.value = q.exam_id;
      qYear.value = q.exam_year; qType.value = q.question_type;
      qEn.value = q.question_en || ''; qHi.value = q.question_hi || '';
      optA.value = q.options_en?.A || ''; optB.value = q.options_en?.B || ''; optC.value = q.options_en?.C || ''; optD.value = q.options_en?.D || '';
      optAHi.value = q.options_hi?.A || ''; optBHi.value = q.options_hi?.B || ''; optCHi.value = q.options_hi?.C || ''; optDHi.value = q.options_hi?.D || '';
      qCorrect.value = q.correct_option; qDiff.value = q.difficulty; qStatus.value = q.status;
      expEn.value = q.explanation_en || ''; expHi.value = q.explanation_hi || '';
    } else {
      editForm.classList.add('hidden');
      multiForm.classList.remove('hidden');
      multiForm.reset();
      document.getElementById('pmPaperId').value = '';
      document.getElementById('pmPaperBadge').classList.add('hidden');
      pmBaseQuestionNumber = 1;
      document.getElementById('pmQuestionsContainer').innerHTML = '';
      addPaperQuestionCard();
      document.getElementById('qModalTitle').textContent = 'Create PYQ Paper & Questions';
      document.getElementById('qModalSubtitle').textContent = 'Set paper metadata once, then add multiple bilingual questions onto the same paper.';
    }
    document.getElementById('qEditDrawer').classList.remove('hidden');
  }
  function closeQDrawer() { document.getElementById('qEditDrawer').classList.add('hidden'); }

  async function submitQForm(e) {
    e.preventDefault();
    const btn = document.getElementById('qSaveBtn');
    const editId = qEditId.value ? Number(qEditId.value) : 0;
    btn.disabled = true; btn.textContent = 'Saving...';
    try {
      const res = await adminFetch('questions/save', {
        method: 'POST',
        body: {
          id: editId, exam_id: qExam.value, subject_id: null, topic_id: null,
          exam_year: qYear.value, question_type: qType.value, question_en: qEn.value, question_hi: qHi.value,
          options_en: { A: optA.value, B: optB.value, C: optC.value, D: optD.value },
          options_hi: optAHi.value ? { A: optAHi.value, B: optBHi.value, C: optCHi.value, D: optDHi.value } : null,
          correct_option: qCorrect.value, difficulty: qDiff.value, status: qStatus.value,
          explanation_en: expEn.value, explanation_hi: expHi.value,
        }
      });
      closeQDrawer();
      if (editId && res.question) {
        const idx = cachedQuestions.findIndex(x => Number(x.id) === editId);
        if (idx >= 0) cachedQuestions[idx] = res.question;
        const rowEl = document.getElementById(`qRow_${editId}`);
        if (rowEl) {
          rowEl.outerHTML = buildQRowHtml(res.question);
          const fresh = document.getElementById(`qRow_${editId}`);
          if (fresh) { fresh.classList.add('bg-emerald-50'); setTimeout(() => fresh.classList.remove('bg-emerald-50'), 1100); }
        }
        showToast(`Question #${editId} updated!`);
      } else {
        await fetchQuestionsList();
        showToast(`Question #${res.id} created!`);
      }
    } catch (err) { showToast(err.message, 'error'); }
    finally { btn.disabled = false; btn.textContent = 'Save Changes'; }
  }

  function parseCsvText(rawText) {
    const text = String(rawText || '').replace(/^\uFEFF/, '');
    const rows = [];
    let row = [];
    let field = '';
    let inQuotes = false;

    for (let i = 0; i < text.length; i++) {
      const ch = text[i];
      if (inQuotes) {
        if (ch === '"') {
          if (text[i + 1] === '"') {
            field += '"';
            i++;
          } else {
            inQuotes = false;
          }
        } else {
          field += ch;
        }
      } else {
        if (ch === '"') {
          inQuotes = true;
        } else if (ch === ',') {
          row.push(field.trim());
          field = '';
        } else if (ch === '\r' || ch === '\n') {
          if (ch === '\r' && text[i + 1] === '\n') i++;
          row.push(field.trim());
          if (row.some(cell => cell !== '')) rows.push(row);
          row = [];
          field = '';
        } else {
          field += ch;
        }
      }
    }
    row.push(field.trim());
    if (row.some(cell => cell !== '')) rows.push(row);
    return rows;
  }

  function handleCsvFile(e) {
    const file = e.target.files[0];
    if (!file) return;
    const reader = new FileReader();
    reader.onload = () => {
      const parsed = parseCsvText(reader.result);
      const box = document.getElementById('csvPreviewBox');
      box.classList.remove('hidden');
      if (parsed.length < 2) {
        bulkPreviewRows = [];
        box.innerHTML = '<div class="font-bold text-red-600">CSV must contain a header row and at least 1 data row.</div>';
        return;
      }
      const headers = parsed[0].map(h => h.replace(/^\uFEFF/, '').trim().toLowerCase());
      bulkPreviewRows = parsed.slice(1).map(cols => {
        const obj = {};
        headers.forEach((h, i) => { if (h) obj[h] = (cols[i] || '').trim(); });
        return obj;
      }).filter(r => r.question_en || r.exam_id || r.exam_code || r.subject_id || r.subject_name);

      const validCount = bulkPreviewRows.filter(r => r.question_en && (r.exam_id || r.exam_code) && (r.subject_id || r.subject_name)).length;
      box.innerHTML = `<div class="font-bold ${validCount ? 'text-emerald-700' : 'text-red-600'} mb-1">Parsed ${bulkPreviewRows.length} rows (${validCount} valid ready to import)</div>`
        + bulkPreviewRows.slice(0, 5).map(r => `<div class="truncate">• [${escapeHtml(r.exam_year || '2024')}] ${escapeHtml(r.question_en || '(missing question_en)')}</div>`).join('');
    };
    reader.readAsText(file, 'UTF-8');
  }
  function downloadCsvTemplate() {
    const csv = '\uFEFFexam_id,subject_id,exam_year,question_type,question_en,question_hi,option_a_en,option_b_en,option_c_en,option_d_en,correct_option,explanation_en\n1,1,2024,mcq,"Sample question text, with comma","नमूना प्रश्न",Opt A,Opt B,Opt C,Opt D,A,"Sample explanation"';
    const a = document.createElement('a'); a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' })); a.download = 'pyqlab_bulk_template.csv'; a.click();
  }
  async function submitBulkCsv() {
    if (!bulkPreviewRows.length) return showToast('Select a valid CSV file first.', 'warn');
    const btn = document.getElementById('bulkImportSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Importing...';
    try {
      const res = await adminFetch('questions/bulk-import', { method: 'POST', body: { rows: bulkPreviewRows } });
      document.getElementById('bulkModal').classList.add('hidden');
      bulkPreviewRows = [];
      const fileInput = document.getElementById('csvFileInput');
      if (fileInput) fileInput.value = '';
      const box = document.getElementById('csvPreviewBox');
      if (box) { box.innerHTML = ''; box.classList.add('hidden'); }
      const skippedMsg = res.skipped ? ` (${res.skipped} skipped)` : '';
      showToast(`Imported ${res.imported} PYQs (${res.status})${skippedMsg}!`);
      await fetchQuestionsList();
    } catch (err) {
      showToast(err.message || 'Bulk import failed', 'error');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Import Validated Rows';
    }
  }

  async function setQStatus(id, status) {
    await adminFetch('questions/status', { method: 'POST', body: { id, status } });
    const q = cachedQuestions.find(x => Number(x.id) === Number(id));
    if (q) {
      qbState.statusCounts[q.status] = Math.max(0, (qbState.statusCounts[q.status] || 0) - 1);
      qbState.statusCounts[status] = (qbState.statusCounts[status] || 0) + 1;
      q.status = status;
      const rowEl = document.getElementById(`qRow_${id}`);
      if (rowEl) rowEl.outerHTML = buildQRowHtml(q);
      renderQStatusPills();
    }
    showToast(`Question #${id} ${status === 'published' ? 'approved & published' : 'marked ' + status}`);
  }

  function confirmDeleteQ(id) {
    const q = cachedQuestions.find(x => Number(x.id) === Number(id));
    document.getElementById('qDeleteSnippet').textContent = `#${id} - ${(q?.question_en || '').slice(0, 110)}...`;
    document.getElementById('qConfirmDelBtn').textContent = 'Delete Question';
    document.getElementById('qConfirmDelBtn').onclick = () => deleteQ(id);
    document.getElementById('qDeleteModal').classList.remove('hidden');
  }
  async function deleteQ(id) {
    await adminFetch('questions/delete', { method: 'POST', body: { id } });
    document.getElementById('qDeleteModal').classList.add('hidden');
    qbState.selectedIds.delete(Number(id));
    const q = cachedQuestions.find(x => Number(x.id) === Number(id));
    if (q) { qbState.statusCounts[q.status] = Math.max(0, (qbState.statusCounts[q.status] || 0) - 1); qbState.statusCounts.all = Math.max(0, qbState.statusCounts.all - 1); }
    cachedQuestions = cachedQuestions.filter(x => Number(x.id) !== Number(id));
    const rowEl = document.getElementById(`qRow_${id}`);
    if (rowEl) { rowEl.style.opacity = '0'; setTimeout(() => { rowEl.remove(); if (!cachedQuestions.length) renderQTableRows(); }, 220); }
    renderQStatusPills();
    syncBulkDeleteUI();
    showToast(`Question #${id} deleted`);
  }

  function confirmBulkDeleteQ() {
    const ids = Array.from(qbState.selectedIds);
    if (!ids.length) return;
    document.getElementById('qDeleteSnippet').textContent = `You are about to permanently delete ${ids.length} selected PYQ(s) (${ids.slice(0, 8).map(id => '#' + id).join(', ')}${ids.length > 8 ? '…' : ''}).`;
    document.getElementById('qConfirmDelBtn').textContent = `Delete ${ids.length} Questions`;
    document.getElementById('qConfirmDelBtn').onclick = () => bulkDeleteQ(ids);
    document.getElementById('qDeleteModal').classList.remove('hidden');
  }
  async function bulkDeleteQ(ids) {
    const btn = document.getElementById('qConfirmDelBtn');
    btn.disabled = true;
    try {
      const res = await adminFetch('questions/bulk-delete', { method: 'POST', body: { ids } });
      document.getElementById('qDeleteModal').classList.add('hidden');
      const idSet = new Set(ids.map(Number));
      cachedQuestions.forEach(q => {
        if (idSet.has(Number(q.id))) {
          qbState.statusCounts[q.status] = Math.max(0, (qbState.statusCounts[q.status] || 0) - 1);
          qbState.statusCounts.all = Math.max(0, qbState.statusCounts.all - 1);
        }
      });
      cachedQuestions = cachedQuestions.filter(x => !idSet.has(Number(x.id)));
      qbState.selectedIds.clear();
      renderQStatusPills();
      renderQTableRows();
      showToast(`${res.deleted ?? ids.length} question(s) deleted`);
    } catch (err) {
      showToast(err.message || 'Bulk delete failed', 'error');
    } finally {
      btn.disabled = false;
    }
  }
</script>
