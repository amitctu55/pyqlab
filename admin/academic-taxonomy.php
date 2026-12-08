<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('taxonomy.view');
$pageTitle = 'Academic Taxonomy Manager';
$activeNav = 'academic-taxonomy.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Academic Taxonomy Manager</h1>
    <p class="mt-0.5 text-sm text-slate-600">Organize competitive exams, bilingual humanities subjects, and hierarchical units &amp; topics.</p>
  </div>
  <div class="flex items-center gap-2">
    <button id="open-add-exam-btn" type="button" onclick="openExamModal()" class="hidden rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-emerald-900">
      + Add Exam
    </button>
  </div>
</div>

<!-- Section A: Exams -->
<section class="mb-6 rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3">
    <div class="flex items-center gap-2.5">
      <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-emerald-50 text-xs font-extrabold text-navy">A</span>
      <div>
        <h2 class="text-base font-extrabold text-navy">Exams</h2>
        <p class="text-xs text-slate-500">Competitive exams and their linked PYQ / mock test counts.</p>
      </div>
    </div>
    <span id="exams-count-pill" class="rounded-full bg-slate-100 px-3 py-1 text-xs font-bold text-slate-600">0 Exams</span>
  </div>
  <div id="exams-grid" class="grid grid-cols-1 gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <div class="col-span-full py-6 text-center text-xs text-slate-400">Loading exams...</div>
  </div>
</section>

<!-- Section B: Subjects, Units & Topics (Master-Detail 2-Column Split) -->
<section class="rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
    <div class="flex items-center gap-2.5">
      <span class="flex h-7 w-7 items-center justify-center rounded-lg bg-orange-50 text-xs font-extrabold text-saffron">B</span>
      <div>
        <h2 class="text-base font-extrabold text-navy">Subjects, Units &amp; Topics</h2>
        <p class="text-xs text-slate-500">Select a subject on the left to inspect and manage its hierarchical units &amp; topics on the right.</p>
      </div>
    </div>
    <div class="flex items-center gap-2 text-xs text-slate-500">
      <span id="subjects-count-pill" class="rounded-full bg-slate-100 px-2.5 py-1 font-bold text-slate-600">0 Subjects</span>
      <span id="topics-count-pill" class="rounded-full bg-slate-100 px-2.5 py-1 font-bold text-slate-600">0 Units/Topics</span>
    </div>
  </div>

  <div class="grid grid-cols-1 gap-5 lg:grid-cols-12">
    <!-- Left Master Panel: Humanities Subjects -->
    <div class="flex flex-col rounded-xl border border-slate-200 bg-slate-50/60 p-4 lg:col-span-4">
      <div class="mb-3 flex items-center justify-between gap-2">
        <h3 class="text-sm font-extrabold text-navy">Humanities Subjects</h3>
        <button id="open-add-subject-btn" type="button" onclick="openSubjectModal()" class="hidden rounded-lg bg-navy px-2.5 py-1.5 text-[11px] font-bold text-white hover:bg-emerald-900">
          + Add Subject
        </button>
      </div>
      <div class="relative mb-3">
        <input id="subject-search" type="text" placeholder="Search subjects (EN / HI)..." oninput="renderSubjects()"
          class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy" />
      </div>
      <div id="subjects-list" class="max-h-[540px] space-y-1.5 overflow-y-auto pr-1">
        <div class="py-8 text-center text-xs text-slate-400">Loading subjects...</div>
      </div>
    </div>

    <!-- Right Detail Panel: Units & Topics for Selected Subject -->
    <div class="flex flex-col rounded-xl border border-slate-200 bg-white p-4 lg:col-span-8">
      <div id="detail-header" class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
        <div>
          <div class="flex items-center gap-2">
            <h3 id="selected-subject-title" class="text-base font-extrabold text-navy">Select a Subject</h3>
            <span id="selected-subject-hi" class="text-sm font-semibold text-slate-500"></span>
          </div>
          <p id="selected-subject-meta" class="mt-0.5 text-xs text-slate-500">Choose a subject from the left panel.</p>
        </div>
        <button id="open-add-topic-btn" type="button" onclick="openTopicModal()" class="hidden rounded-lg bg-saffron px-3 py-2 text-xs font-bold text-white shadow-sm hover:bg-orange-600">
          + Add Unit / Topic
        </button>
      </div>

      <!-- Detail Search & Type Filter -->
      <div class="mb-4 flex flex-wrap items-center gap-2">
        <input id="topic-search" type="text" placeholder="Search units &amp; topics (EN / HI)..." oninput="renderTopicsDetail()"
          class="min-w-[200px] flex-1 rounded-lg border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy" />
        <div class="inline-flex rounded-lg border border-slate-200 bg-slate-50 p-0.5 text-xs font-bold">
          <button type="button" data-type-filter="all" onclick="setTopicTypeFilter('all')" class="topic-filter-btn rounded-md bg-navy px-3 py-1.5 text-white">All</button>
          <button type="button" data-type-filter="unit" onclick="setTopicTypeFilter('unit')" class="topic-filter-btn rounded-md px-3 py-1.5 text-slate-600 hover:text-navy">Units Only</button>
          <button type="button" data-type-filter="topic" onclick="setTopicTypeFilter('topic')" class="topic-filter-btn rounded-md px-3 py-1.5 text-slate-600 hover:text-navy">Topics Only</button>
        </div>
      </div>

      <!-- Grouped Units & Topics Container -->
      <div id="topics-detail-container" class="max-h-[480px] space-y-3 overflow-y-auto pr-1">
        <div class="py-10 text-center text-xs text-slate-400">Loading taxonomy...</div>
      </div>
    </div>
  </div>
</section>

<!-- Modal: Add / Edit Exam -->
<div id="exam-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
    <div class="mb-4 flex items-center justify-between">
      <h3 id="exam-modal-title" class="text-lg font-extrabold text-navy">Add Exam</h3>
      <button type="button" onclick="closeModal('exam-modal')" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
    </div>
    <form id="exam-form" class="space-y-3">
      <input type="hidden" id="exam-id" value="" />
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Exam Name <span class="text-red-500">*</span></label>
        <input id="exam-name" type="text" required placeholder="e.g. UPSC Civil Services" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Exam Code <span class="text-red-500">*</span></label>
        <input id="exam-code" type="text" required placeholder="e.g. UPSC" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm uppercase outline-none focus:border-navy" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block text-xs font-bold text-slate-700">Year Range</label>
          <input id="exam-year-range" type="text" value="2011-2026" placeholder="2011-2026" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
        <div>
          <label class="mb-1 block text-xs font-bold text-slate-700">Negative Ratio</label>
          <input id="exam-neg-ratio" type="number" step="0.001" min="0" max="1" value="0.333" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('exam-modal')" class="rounded-lg border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Cancel</button>
        <button type="submit" class="rounded-lg bg-navy px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900">Save Exam</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Add / Edit Subject -->
<div id="subject-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
    <div class="mb-4 flex items-center justify-between">
      <h3 id="subject-modal-title" class="text-lg font-extrabold text-navy">Add Subject</h3>
      <button type="button" onclick="closeModal('subject-modal')" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
    </div>
    <form id="subject-form" class="space-y-3">
      <input type="hidden" id="subject-id" value="" />
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Subject Name (EN) <span class="text-red-500">*</span></label>
        <input id="subject-name" type="text" required placeholder="e.g. History" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Subject Name (HI)</label>
        <input id="subject-name-hi" type="text" placeholder="e.g. इतिहास" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('subject-modal')" class="rounded-lg border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Cancel</button>
        <button type="submit" class="rounded-lg bg-navy px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900">Save Subject</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Add / Edit Unit or Topic -->
<div id="topic-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
    <div class="mb-4 flex items-center justify-between">
      <h3 id="topic-modal-title" class="text-lg font-extrabold text-navy">Add Unit / Topic</h3>
      <button type="button" onclick="closeModal('topic-modal')" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
    </div>
    <form id="topic-form" class="space-y-3">
      <input type="hidden" id="topic-id" value="" />
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Subject <span class="text-red-500">*</span></label>
        <select id="topic-subject-id" required onchange="refreshParentUnitSelect()" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy"></select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Type <span class="text-red-500">*</span></label>
        <select id="topic-level" onchange="toggleParentUnitField()" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy">
          <option value="unit">Unit (Parent Group)</option>
          <option value="topic">Topic (Child Item)</option>
        </select>
      </div>
      <div id="parent-unit-wrapper">
        <label class="mb-1 block text-xs font-bold text-slate-700">Parent Unit</label>
        <select id="topic-parent-id" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy">
          <option value="">— Unassigned (No Parent Unit) —</option>
        </select>
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Title (EN) <span class="text-red-500">*</span></label>
        <input id="topic-name" type="text" required placeholder="e.g. Mughal Administration & Culture" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div>
        <label class="mb-1 block text-xs font-bold text-slate-700">Title (HI)</label>
        <input id="topic-name-hi" type="text" placeholder="e.g. मुगल प्रशासन एवं संस्कृति" class="w-full rounded-lg border border-slate-200 px-3 py-2 text-sm outline-none focus:border-navy" />
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeModal('topic-modal')" class="rounded-lg border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Cancel</button>
        <button type="submit" class="rounded-lg bg-saffron px-4 py-2 text-xs font-bold text-white hover:bg-orange-600">Save</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Delete Confirmation -->
<div id="delete-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-xl">
    <h3 class="text-lg font-extrabold text-red-700">Confirm Deletion</h3>
    <p id="delete-modal-message" class="mt-2 text-sm text-slate-600"></p>
    <div id="delete-modal-warning" class="mt-3 hidden rounded-xl border border-amber-200 bg-amber-50 p-3 text-xs font-semibold text-amber-800"></div>
    <div class="mt-5 flex justify-end gap-2">
      <button type="button" onclick="closeModal('delete-modal')" class="rounded-lg border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Cancel</button>
      <button id="confirm-delete-btn" type="button" class="rounded-lg bg-red-600 px-4 py-2 text-xs font-bold text-white hover:bg-red-700">Delete</button>
    </div>
  </div>
</div>

<script>
let taxonomyState = {
  exams: [],
  subjects: [],
  topics: [],
  selectedSubjectId: null,
  topicTypeFilter: 'all',
  collapsedUnits: {},
  canEdit: false,
};

function openModal(id) {
  const el = document.getElementById(id);
  el.classList.remove('hidden');
  el.classList.add('flex');
}

function closeModal(id) {
  const el = document.getElementById(id);
  el.classList.add('hidden');
  el.classList.remove('flex');
}

async function loadTaxonomy() {
  const data = await adminFetch('taxonomy');
  taxonomyState.exams = data.exams || [];
  taxonomyState.subjects = data.subjects || [];
  taxonomyState.topics = data.topics || [];

  if (taxonomyState.subjects.length > 0) {
    const stillExists = taxonomyState.subjects.some(s => Number(s.id) === Number(taxonomyState.selectedSubjectId));
    if (!stillExists) {
      taxonomyState.selectedSubjectId = Number(taxonomyState.subjects[0].id);
    }
  } else {
    taxonomyState.selectedSubjectId = null;
  }

  renderExams();
  renderSubjects();
  renderTopicsDetail();
}

function renderExams() {
  const grid = document.getElementById('exams-grid');
  document.getElementById('exams-count-pill').textContent = `${taxonomyState.exams.length} Exam${taxonomyState.exams.length === 1 ? '' : 's'}`;

  if (!taxonomyState.exams.length) {
    grid.innerHTML = '<div class="col-span-full py-6 text-center text-xs text-slate-400">No exams configured yet.</div>';
    return;
  }

  grid.innerHTML = taxonomyState.exams.map(e => {
    const qCount = Number(e.question_count || 0);
    const tCount = Number(e.test_count || 0);
    const actionsHtml = taxonomyState.canEdit ? `
      <div class="mt-3 flex items-center justify-end gap-1.5 border-t border-slate-100 pt-2.5">
        <button type="button" onclick="openExamModal(${Number(e.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-emerald-50 hover:text-navy">Edit</button>
        <button type="button" onclick="confirmDeleteExam(${Number(e.id)})" class="rounded-lg bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-600 hover:bg-red-100">Delete</button>
      </div>` : '';

    return `
      <div class="flex flex-col justify-between rounded-xl border border-slate-200 bg-slate-50/40 p-3.5 transition hover:border-emerald-700/30 hover:bg-white hover:shadow-xs">
        <div>
          <div class="flex items-start justify-between gap-2">
            <h3 class="text-sm font-extrabold text-navy leading-snug">${escapeHtml(e.name)}</h3>
            <span class="shrink-0 rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold tracking-wide text-navy">${escapeHtml(e.code)}</span>
          </div>
          <div class="mt-2.5 flex flex-wrap items-center gap-2 text-[11px] text-slate-600">
            <span class="rounded-full bg-white px-2 py-0.5 font-semibold ring-1 ring-slate-200">${qCount} PYQs</span>
            <span class="rounded-full bg-white px-2 py-0.5 font-semibold ring-1 ring-slate-200">${tCount} Tests</span>
            <span class="text-slate-400">-${Number(e.default_negative_ratio ?? 0.333)}</span>
          </div>
        </div>
        ${actionsHtml}
      </div>`;
  }).join('');
}

function getSubjectTopicCounts(subjectId) {
  const rows = taxonomyState.topics.filter(t => Number(t.subject_id) === Number(subjectId));
  const units = rows.filter(t => t.level === 'unit').length;
  const topics = rows.filter(t => t.level !== 'unit').length;
  return { total: rows.length, units, topics };
}

function renderSubjects() {
  const listEl = document.getElementById('subjects-list');
  const query = (document.getElementById('subject-search').value || '').trim().toLowerCase();
  document.getElementById('subjects-count-pill').textContent = `${taxonomyState.subjects.length} Subjects`;
  document.getElementById('topics-count-pill').textContent = `${taxonomyState.topics.length} Units/Topics`;

  const filtered = taxonomyState.subjects.filter(s => {
    if (!query) return true;
    return (s.name || '').toLowerCase().includes(query) || (s.name_hi || '').toLowerCase().includes(query);
  });

  if (!filtered.length) {
    listEl.innerHTML = '<div class="py-8 text-center text-xs text-slate-400">No matching subjects.</div>';
    return;
  }

  listEl.innerHTML = filtered.map(s => {
    const sid = Number(s.id);
    const active = sid === Number(taxonomyState.selectedSubjectId);
    const counts = getSubjectTopicCounts(sid);
    const editBtns = taxonomyState.canEdit ? `
      <div class="flex items-center gap-1 opacity-0 transition group-hover:opacity-100" onclick="event.stopPropagation()">
        <button type="button" title="Edit Subject" onclick="openSubjectModal(${sid})" class="rounded p-1 text-[11px] font-bold text-slate-500 hover:bg-white hover:text-navy">Edit</button>
        <button type="button" title="Delete Subject" onclick="confirmDeleteSubject(${sid})" class="rounded p-1 text-[11px] font-bold text-red-500 hover:bg-red-50">Del</button>
      </div>` : '';

    return `
      <div onclick="selectSubject(${sid})"
        class="group flex cursor-pointer items-center justify-between gap-2 rounded-xl border px-3 py-2.5 transition ${active ? 'border-navy bg-emerald-50/90 shadow-xs' : 'border-transparent bg-white hover:border-slate-200'}">
        <div class="min-w-0">
          <div class="truncate text-sm font-bold ${active ? 'text-navy' : 'text-slate-800'}">${escapeHtml(s.name)}</div>
          ${s.name_hi ? `<div class="truncate text-xs text-slate-500">${escapeHtml(s.name_hi)}</div>` : ''}
        </div>
        <div class="flex shrink-0 items-center gap-1.5">
          ${editBtns}
          <span class="rounded-full px-2 py-0.5 text-[11px] font-bold ${active ? 'bg-navy text-white' : 'bg-slate-100 text-slate-600'}">${counts.total}</span>
        </div>
      </div>`;
  }).join('');
}

function selectSubject(subjectId) {
  taxonomyState.selectedSubjectId = Number(subjectId);
  renderSubjects();
  renderTopicsDetail();
}

function setTopicTypeFilter(type) {
  taxonomyState.topicTypeFilter = type;
  document.querySelectorAll('.topic-filter-btn').forEach(btn => {
    const isActive = btn.dataset.typeFilter === type;
    btn.className = isActive
      ? 'topic-filter-btn rounded-md bg-navy px-3 py-1.5 text-white'
      : 'topic-filter-btn rounded-md px-3 py-1.5 text-slate-600 hover:text-navy';
  });
  renderTopicsDetail();
}

function toggleUnitCollapse(unitId) {
  taxonomyState.collapsedUnits[unitId] = !taxonomyState.collapsedUnits[unitId];
  renderTopicsDetail();
}

function renderTopicRow(item, isUnit = false) {
  const id = Number(item.id);
  const badge = isUnit
    ? '<span class="rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold uppercase text-navy">Unit</span>'
    : '<span class="rounded-md bg-orange-50 px-2 py-0.5 text-[10px] font-bold uppercase text-saffron">Topic</span>';

  const actions = taxonomyState.canEdit ? `
    <div class="flex shrink-0 items-center gap-1.5">
      <button type="button" onclick="openTopicModal(${id})" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-emerald-50 hover:text-navy">Edit</button>
      <button type="button" onclick="confirmDeleteTopic(${id})" class="rounded-lg bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-600 hover:bg-red-100">Delete</button>
    </div>` : '';

  return `
    <div class="flex items-center justify-between gap-3 rounded-lg border border-slate-100 bg-white px-3 py-2 hover:border-slate-200">
      <div class="flex min-w-0 items-center gap-2.5">
        ${badge}
        <div class="min-w-0">
          <div class="truncate text-sm font-semibold text-slate-800">${escapeHtml(item.name)}</div>
          ${item.name_hi ? `<div class="truncate text-xs text-slate-500">${escapeHtml(item.name_hi)}</div>` : ''}
        </div>
      </div>
      ${actions}
    </div>`;
}

function renderTopicsDetail() {
  const container = document.getElementById('topics-detail-container');
  const subject = taxonomyState.subjects.find(s => Number(s.id) === Number(taxonomyState.selectedSubjectId));

  if (!subject) {
    document.getElementById('selected-subject-title').textContent = 'No Subject Selected';
    document.getElementById('selected-subject-hi').textContent = '';
    document.getElementById('selected-subject-meta').textContent = 'Create or select a subject from the left panel.';
    container.innerHTML = '<div class="py-10 text-center text-xs text-slate-400">No subject selected.</div>';
    return;
  }

  const counts = getSubjectTopicCounts(subject.id);
  document.getElementById('selected-subject-title').textContent = subject.name;
  document.getElementById('selected-subject-hi').textContent = subject.name_hi ? `(${subject.name_hi})` : '';
  document.getElementById('selected-subject-meta').textContent = `${counts.units} Units • ${counts.topics} Topics`;

  const query = (document.getElementById('topic-search').value || '').trim().toLowerCase();
  const typeFilter = taxonomyState.topicTypeFilter;
  const scoped = taxonomyState.topics.filter(t => Number(t.subject_id) === Number(subject.id));

  const matchesQuery = (item) => {
    if (!query) return true;
    return (item.name || '').toLowerCase().includes(query) || (item.name_hi || '').toLowerCase().includes(query);
  };

  if (!scoped.length) {
    container.innerHTML = '<div class="rounded-xl border border-dashed border-slate-200 py-10 text-center text-xs text-slate-400">No units or topics added for this subject yet.</div>';
    return;
  }

  const units = scoped.filter(t => t.level === 'unit');
  const childTopics = scoped.filter(t => t.level !== 'unit');

  if (typeFilter === 'unit') {
    const filteredUnits = units.filter(matchesQuery);
    container.innerHTML = filteredUnits.length
      ? `<div class="space-y-2">${filteredUnits.map(u => renderTopicRow(u, true)).join('')}</div>`
      : '<div class="py-8 text-center text-xs text-slate-400">No matching units.</div>';
    return;
  }

  if (typeFilter === 'topic') {
    const filteredTopics = childTopics.filter(matchesQuery);
    container.innerHTML = filteredTopics.length
      ? `<div class="space-y-2">${filteredTopics.map(t => renderTopicRow(t, false)).join('')}</div>`
      : '<div class="py-8 text-center text-xs text-slate-400">No matching topics.</div>';
    return;
  }

  // Hierarchical view: Units as collapsible parent headers with nested child topics
  let html = '';
  const unitIds = new Set(units.map(u => Number(u.id)));

  units.forEach(u => {
    const uid = Number(u.id);
    const children = childTopics.filter(t => Number(t.parent_id) === uid);
    const unitMatched = matchesQuery(u);
    const matchedChildren = children.filter(matchesQuery);

    if (query && !unitMatched && matchedChildren.length === 0) {
      return;
    }

    const visibleChildren = query && !unitMatched ? matchedChildren : children;
    const isCollapsed = !!taxonomyState.collapsedUnits[uid] && !query;
    const actions = taxonomyState.canEdit ? `
      <div class="flex shrink-0 items-center gap-1.5" onclick="event.stopPropagation()">
        <button type="button" onclick="openTopicModalForUnit(${uid})" class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-navy ring-1 ring-emerald-700/20 hover:bg-emerald-50">+ Topic</button>
        <button type="button" onclick="openTopicModal(${uid})" class="rounded-lg bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 ring-1 ring-slate-200 hover:bg-slate-50">Edit</button>
        <button type="button" onclick="confirmDeleteTopic(${uid})" class="rounded-lg bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-600 hover:bg-red-100">Delete</button>
      </div>` : '';

    html += `
      <div class="overflow-hidden rounded-xl border border-slate-200 bg-slate-50/70">
        <div onclick="toggleUnitCollapse(${uid})" class="flex cursor-pointer flex-wrap items-center justify-between gap-2 bg-emerald-50/70 px-3.5 py-2.5 hover:bg-emerald-50">
          <div class="flex min-w-0 items-center gap-2">
            <span class="text-xs font-extrabold text-navy">${isCollapsed ? '▸' : '▾'}</span>
            <span class="rounded-md bg-navy px-2 py-0.5 text-[10px] font-extrabold uppercase text-white">Unit</span>
            <div class="min-w-0">
              <span class="text-sm font-extrabold text-navy">${escapeHtml(u.name)}</span>
              ${u.name_hi ? `<span class="ml-1.5 text-xs font-medium text-slate-500">(${escapeHtml(u.name_hi)})</span>` : ''}
            </div>
            <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-bold text-slate-600 ring-1 ring-slate-200">${children.length}</span>
          </div>
          ${actions}
        </div>
        ${isCollapsed ? '' : `
          <div class="space-y-1.5 p-3">
            ${visibleChildren.length
              ? visibleChildren.map(c => renderTopicRow(c, false)).join('')
              : '<div class="py-2 text-center text-xs text-slate-400">No topics inside this unit yet.</div>'}
          </div>`}
      </div>`;
  });

  // Unassigned topics (no parent_id or parent_id not in this subject's units)
  const unassigned = childTopics.filter(t => !t.parent_id || !unitIds.has(Number(t.parent_id))).filter(matchesQuery);
  if (unassigned.length) {
    html += `
      <div class="overflow-hidden rounded-xl border border-amber-200/80 bg-amber-50/30">
        <div class="flex items-center justify-between bg-amber-50/80 px-3.5 py-2">
          <div class="flex items-center gap-2">
            <span class="rounded-md bg-amber-100 px-2 py-0.5 text-[10px] font-extrabold uppercase text-amber-800">Unassigned Topics</span>
            <span class="text-xs font-semibold text-amber-800">${unassigned.length} item${unassigned.length === 1 ? '' : 's'}</span>
          </div>
        </div>
        <div class="space-y-1.5 p-3">
          ${unassigned.map(t => renderTopicRow(t, false)).join('')}
        </div>
      </div>`;
  }

  container.innerHTML = html || '<div class="py-8 text-center text-xs text-slate-400">No matching units or topics found.</div>';
}

// ---- Exam Modal & Delete ----
function openExamModal(id = null) {
  const exam = id ? taxonomyState.exams.find(e => Number(e.id) === Number(id)) : null;
  document.getElementById('exam-modal-title').textContent = exam ? 'Edit Exam' : 'Add Exam';
  document.getElementById('exam-id').value = exam ? exam.id : '';
  document.getElementById('exam-name').value = exam ? exam.name : '';
  document.getElementById('exam-code').value = exam ? exam.code : '';
  document.getElementById('exam-year-range').value = exam ? (exam.year_range || '2011-2026') : '2011-2026';
  document.getElementById('exam-neg-ratio').value = exam ? (exam.default_negative_ratio ?? 0.333) : 0.333;
  openModal('exam-modal');
}

function confirmDeleteExam(id) {
  const exam = taxonomyState.exams.find(e => Number(e.id) === Number(id));
  if (!exam) return;
  const qCount = Number(exam.question_count || 0);
  const tCount = Number(exam.test_count || 0);
  document.getElementById('delete-modal-message').textContent = `Are you sure you want to delete exam "${exam.name}" (${exam.code})?`;
  const warn = document.getElementById('delete-modal-warning');
  if (qCount > 0 || tCount > 0) {
    warn.textContent = `Warning: ${qCount} questions and ${tCount} tests are currently linked to this exam. Deletion will be blocked until linked items are reassigned or removed.`;
    warn.classList.remove('hidden');
  } else {
    warn.classList.add('hidden');
  }
  document.getElementById('confirm-delete-btn').onclick = async () => {
    try {
      await adminFetch('taxonomy/exam/delete', { method: 'POST', body: JSON.stringify({ id }) });
      closeModal('delete-modal');
      showToast('Exam deleted');
      await loadTaxonomy();
    } catch (err) {
      showToast(err.message, true);
    }
  };
  openModal('delete-modal');
}

// ---- Subject Modal & Delete ----
function openSubjectModal(id = null) {
  const subj = id ? taxonomyState.subjects.find(s => Number(s.id) === Number(id)) : null;
  document.getElementById('subject-modal-title').textContent = subj ? 'Edit Subject' : 'Add Subject';
  document.getElementById('subject-id').value = subj ? subj.id : '';
  document.getElementById('subject-name').value = subj ? subj.name : '';
  document.getElementById('subject-name-hi').value = subj ? (subj.name_hi || '') : '';
  openModal('subject-modal');
}

function confirmDeleteSubject(id) {
  const subj = taxonomyState.subjects.find(s => Number(s.id) === Number(id));
  if (!subj) return;
  const counts = getSubjectTopicCounts(id);
  document.getElementById('delete-modal-message').textContent = `Delete subject "${subj.name}"?`;
  const warn = document.getElementById('delete-modal-warning');
  if (counts.total > 0) {
    warn.textContent = `Note: This subject has ${counts.units} units and ${counts.topics} topics. Deletion will fail if any questions are still linked to this subject.`;
    warn.classList.remove('hidden');
  } else {
    warn.classList.add('hidden');
  }
  document.getElementById('confirm-delete-btn').onclick = async () => {
    try {
      await adminFetch('taxonomy/subject/delete', { method: 'POST', body: JSON.stringify({ id }) });
      closeModal('delete-modal');
      showToast('Subject deleted');
      await loadTaxonomy();
    } catch (err) {
      showToast(err.message, true);
    }
  };
  openModal('delete-modal');
}

// ---- Topic / Unit Modal & Delete ----
function populateTopicSubjectSelect(selectedId) {
  const sel = document.getElementById('topic-subject-id');
  sel.innerHTML = taxonomyState.subjects.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('');
  if (selectedId) sel.value = String(selectedId);
}

function refreshParentUnitSelect(selectedParentId = '') {
  const subjectId = Number(document.getElementById('topic-subject-id').value || 0);
  const editingId = Number(document.getElementById('topic-id').value || 0);
  const units = taxonomyState.topics.filter(t => Number(t.subject_id) === subjectId && t.level === 'unit' && Number(t.id) !== editingId);
  const sel = document.getElementById('topic-parent-id');
  sel.innerHTML = '<option value="">— Unassigned (No Parent Unit) —</option>' +
    units.map(u => `<option value="${u.id}">${escapeHtml(u.name)}</option>`).join('');
  if (selectedParentId) sel.value = String(selectedParentId);
}

function toggleParentUnitField() {
  const level = document.getElementById('topic-level').value;
  document.getElementById('parent-unit-wrapper').classList.toggle('hidden', level === 'unit');
}

function openTopicModal(id = null) {
  const item = id ? taxonomyState.topics.find(t => Number(t.id) === Number(id)) : null;
  document.getElementById('topic-modal-title').textContent = item ? `Edit ${item.level === 'unit' ? 'Unit' : 'Topic'}` : 'Add Unit / Topic';
  document.getElementById('topic-id').value = item ? item.id : '';
  populateTopicSubjectSelect(item ? item.subject_id : taxonomyState.selectedSubjectId);
  document.getElementById('topic-level').value = item ? (item.level === 'unit' ? 'unit' : 'topic') : 'topic';
  refreshParentUnitSelect(item ? (item.parent_id || '') : '');
  toggleParentUnitField();
  document.getElementById('topic-name').value = item ? item.name : '';
  document.getElementById('topic-name-hi').value = item ? (item.name_hi || '') : '';
  openModal('topic-modal');
}

function openTopicModalForUnit(unitId) {
  openTopicModal(null);
  document.getElementById('topic-level').value = 'topic';
  toggleParentUnitField();
  document.getElementById('topic-parent-id').value = String(unitId);
}

function confirmDeleteTopic(id) {
  const item = taxonomyState.topics.find(t => Number(t.id) === Number(id));
  if (!item) return;
  document.getElementById('delete-modal-message').textContent = `Delete ${item.level === 'unit' ? 'unit' : 'topic'} "${item.name}"?`;
  const warn = document.getElementById('delete-modal-warning');
  if (item.level === 'unit') {
    const childCount = taxonomyState.topics.filter(t => Number(t.parent_id) === Number(id)).length;
    if (childCount > 0) {
      warn.textContent = `Warning: ${childCount} child topic(s) belong to this unit and will become Unassigned Topics.`;
      warn.classList.remove('hidden');
    } else {
      warn.classList.add('hidden');
    }
  } else {
    warn.classList.add('hidden');
  }
  document.getElementById('confirm-delete-btn').onclick = async () => {
    try {
      await adminFetch('taxonomy/topic/delete', { method: 'POST', body: JSON.stringify({ id }) });
      closeModal('delete-modal');
      showToast('Deleted successfully');
      await loadTaxonomy();
    } catch (err) {
      showToast(err.message, true);
    }
  };
  openModal('delete-modal');
}

// ---- Form Submissions ----
document.getElementById('exam-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    const id = document.getElementById('exam-id').value;
    await adminFetch('taxonomy/exam', {
      method: 'POST',
      body: JSON.stringify({
        id: id ? Number(id) : 0,
        name: document.getElementById('exam-name').value,
        code: document.getElementById('exam-code').value,
        year_range: document.getElementById('exam-year-range').value,
        default_negative_ratio: Number(document.getElementById('exam-neg-ratio').value || 0.333),
      }),
    });
    closeModal('exam-modal');
    showToast(id ? 'Exam updated' : 'Exam added');
    await loadTaxonomy();
  } catch (err) { showToast(err.message, true); }
});

document.getElementById('subject-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    const id = document.getElementById('subject-id').value;
    const res = await adminFetch('taxonomy/subject', {
      method: 'POST',
      body: JSON.stringify({
        id: id ? Number(id) : 0,
        name: document.getElementById('subject-name').value,
        name_hi: document.getElementById('subject-name-hi').value,
      }),
    });
    if (!id && res.id) {
      taxonomyState.selectedSubjectId = Number(res.id);
    }
    closeModal('subject-modal');
    showToast(id ? 'Subject updated' : 'Subject added');
    await loadTaxonomy();
  } catch (err) { showToast(err.message, true); }
});

document.getElementById('topic-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  try {
    const id = document.getElementById('topic-id').value;
    const subjectId = Number(document.getElementById('topic-subject-id').value);
    const level = document.getElementById('topic-level').value;
    const parentId = level === 'topic' ? (document.getElementById('topic-parent-id').value || null) : null;
    await adminFetch('taxonomy/topic', {
      method: 'POST',
      body: JSON.stringify({
        id: id ? Number(id) : 0,
        subject_id: subjectId,
        level,
        parent_id: parentId ? Number(parentId) : null,
        name: document.getElementById('topic-name').value,
        name_hi: document.getElementById('topic-name-hi').value,
      }),
    });
    taxonomyState.selectedSubjectId = subjectId;
    closeModal('topic-modal');
    showToast(id ? 'Updated successfully' : 'Added successfully');
    await loadTaxonomy();
  } catch (err) { showToast(err.message, true); }
});

document.addEventListener('DOMContentLoaded', async () => {
  taxonomyState.canEdit = Auth.hasPerm('taxonomy.create');
  if (taxonomyState.canEdit) {
    document.getElementById('open-add-exam-btn').classList.remove('hidden');
    document.getElementById('open-add-subject-btn').classList.remove('hidden');
    document.getElementById('open-add-topic-btn').classList.remove('hidden');
  }
  await loadTaxonomy();
});
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
