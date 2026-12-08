<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('reports.view');
$pageTitle = 'Question Disputes — PYQLAB Admin';
$activeNav = 'question-disputes.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Student Question Dispute Queue</h1>
    <p class="mt-0.5 text-sm text-slate-600">Review student-reported answer key issues, translation errors, and question ambiguities.</p>
  </div>
  <button type="button" onclick="loadDisputes()" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-slate-700 shadow-xs hover:bg-slate-50">
    Refresh Queue
  </button>
</div>

<!-- 1. Top Summary Bar & Status Tabs -->
<div id="status-tabs" class="mb-5 grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-5">
  <button type="button" data-status="all" onclick="setStatusTab('all')" class="status-tab rounded-2xl border border-navy bg-emerald-50/80 p-3.5 text-left shadow-xs transition">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">All Disputes</div>
    <div id="cnt-all" class="mt-1 text-2xl font-black text-navy">0</div>
  </button>
  <button type="button" data-status="open" onclick="setStatusTab('open')" class="status-tab rounded-2xl border border-amber-200 bg-amber-50/60 p-3.5 text-left transition hover:border-amber-300">
    <div class="text-[11px] font-bold uppercase tracking-wide text-amber-800">Open / Pending</div>
    <div id="cnt-open" class="mt-1 text-2xl font-black text-red-600">0</div>
  </button>
  <button type="button" data-status="under_review" onclick="setStatusTab('under_review')" class="status-tab rounded-2xl border border-slate-200 bg-white p-3.5 text-left transition hover:border-blue-300">
    <div class="text-[11px] font-bold uppercase tracking-wide text-blue-700">Under Review</div>
    <div id="cnt-under_review" class="mt-1 text-2xl font-black text-blue-700">0</div>
  </button>
  <button type="button" data-status="resolved" onclick="setStatusTab('resolved')" class="status-tab rounded-2xl border border-slate-200 bg-white p-3.5 text-left transition hover:border-emerald-300">
    <div class="text-[11px] font-bold uppercase tracking-wide text-emerald-700">Resolved</div>
    <div id="cnt-resolved" class="mt-1 text-2xl font-black text-emerald-700">0</div>
  </button>
  <button type="button" data-status="dismissed" onclick="setStatusTab('dismissed')" class="status-tab rounded-2xl border border-slate-200 bg-white p-3.5 text-left transition hover:border-slate-300">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Rejected</div>
    <div id="cnt-dismissed" class="mt-1 text-2xl font-black text-slate-600">0</div>
  </button>
</div>

<!-- 2. Search & Filter Bar -->
<div class="mb-5 rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
  <div class="grid grid-cols-1 gap-3 md:grid-cols-12">
    <div class="md:col-span-4">
      <label class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-slate-500">Search</label>
      <input id="filter-search" type="text" placeholder="Question ID (#514), text, student name/email..." oninput="renderDisputesTable()"
        class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy" />
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-slate-500">Exam</label>
      <select id="filter-exam" onchange="renderDisputesTable()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="">All Exams</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-slate-500">Category</label>
      <select id="filter-category" onchange="renderDisputesTable()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="">All Categories</option>
        <option value="wrong_answer_key">Wrong Answer Key</option>
        <option value="translation_error">Typo / Translation Error (EN/HI)</option>
        <option value="typo_formatting">Typo / Formatting</option>
        <option value="out_of_syllabus">Outdated / Ambiguous Question</option>
        <option value="other">Other</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-slate-500">Status</label>
      <select id="filter-status" onchange="syncStatusDropdown()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="all">All Statuses</option>
        <option value="open">Open</option>
        <option value="under_review">Under Review</option>
        <option value="resolved">Resolved</option>
        <option value="dismissed">Rejected</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase tracking-wide text-slate-500">Sort By</label>
      <select id="filter-sort" onchange="renderDisputesTable()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="newest">Newest First</option>
        <option value="oldest">Oldest First</option>
        <option value="most_reported">Most Reported</option>
      </select>
    </div>
  </div>
</div>

<!-- 3. Dispute Queue Table / 5. Polished Empty State -->
<div id="disputes-container" class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
  <div class="p-10 text-center text-xs text-slate-400">Loading dispute queue...</div>
</div>

<!-- 4. Review & Resolution Slide-Over Drawer -->
<div id="dispute-drawer-backdrop" class="fixed inset-0 z-50 hidden bg-slate-900/50 backdrop-blur-xs" onclick="closeDisputeDrawer()"></div>
<aside id="dispute-drawer" class="fixed inset-y-0 right-0 z-50 flex w-full max-w-2xl translate-x-full flex-col bg-white shadow-2xl transition-transform duration-200">
  <div class="flex items-center justify-between border-b border-slate-200 px-6 py-4">
    <div>
      <div class="flex items-center gap-2">
        <span id="drawer-dispute-id" class="text-xs font-extrabold uppercase tracking-wide text-saffron">#DSP-0</span>
        <span id="drawer-status-pill"></span>
      </div>
      <h2 class="mt-0.5 text-lg font-extrabold text-navy">Review &amp; Resolve Question Dispute</h2>
    </div>
    <button type="button" onclick="closeDisputeDrawer()" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
  </div>

  <div id="drawer-body" class="flex-1 space-y-5 overflow-y-auto p-6">
    <!-- Populated dynamically -->
  </div>
</aside>

<script>
let disputeState = {
  reports: [],
  exams: [],
  statusTab: 'all',
  activeReportId: null,
  canEdit: false,
};

const CATEGORY_META = {
  wrong_answer_key: { label: 'Wrong Answer Key', cls: 'bg-red-50 text-red-700 border-red-200' },
  translation_error: { label: 'Typo / Translation Error (EN/HI)', cls: 'bg-amber-50 text-amber-800 border-amber-200' },
  typo_formatting: { label: 'Missing Option / Formatting', cls: 'bg-orange-50 text-orange-700 border-orange-200' },
  out_of_syllabus: { label: 'Outdated / Ambiguous Question', cls: 'bg-purple-50 text-purple-700 border-purple-200' },
  other: { label: 'Other', cls: 'bg-slate-100 text-slate-700 border-slate-200' },
};

const STATUS_META = {
  open: { label: 'Open', cls: 'bg-red-50 text-red-700 ring-1 ring-red-200' },
  under_review: { label: 'Under Review', cls: 'bg-blue-50 text-blue-700 ring-1 ring-blue-200' },
  resolved: { label: 'Resolved', cls: 'bg-emerald-50 text-emerald-700 ring-1 ring-emerald-200' },
  dismissed: { label: 'Rejected', cls: 'bg-slate-100 text-slate-600 ring-1 ring-slate-200' },
};

function formatDate(ts) {
  if (!ts) return '—';
  const d = new Date(ts.replace(' ', 'T'));
  if (Number.isNaN(d.getTime())) return escapeHtml(ts);
  return d.toLocaleDateString('en-IN', { day: '2-digit', month: 'short', year: 'numeric' });
}

function parseOptions(raw) {
  if (!raw) return [];
  if (Array.isArray(raw)) return raw;
  try {
    const parsed = JSON.parse(raw);
    if (Array.isArray(parsed)) return parsed;
    if (parsed && typeof parsed === 'object') return Object.entries(parsed).map(([k, v]) => `${k}: ${v}`);
  } catch (_) {}
  return [];
}

function setStatusTab(status) {
  disputeState.statusTab = status;
  document.getElementById('filter-status').value = status;
  document.querySelectorAll('.status-tab').forEach(tab => {
    const active = tab.dataset.status === status;
    tab.classList.toggle('ring-2', active);
    tab.classList.toggle('ring-navy', active);
  });
  renderDisputesTable();
}

function syncStatusDropdown() {
  setStatusTab(document.getElementById('filter-status').value);
}

async function loadDisputes() {
  const res = await adminFetch('reports');
  disputeState.reports = res.reports || [];
  disputeState.exams = res.exams || [];

  const examSel = document.getElementById('filter-exam');
  const prevExam = examSel.value;
  examSel.innerHTML = '<option value="">All Exams</option>' +
    disputeState.exams.map(e => `<option value="${escapeHtml(e.code)}">${escapeHtml(e.code)} — ${escapeHtml(e.name)}</option>`).join('');
  examSel.value = prevExam;

  updateSummaryCounts();
  renderDisputesTable();
}

function updateSummaryCounts() {
  const counts = { all: disputeState.reports.length, open: 0, under_review: 0, resolved: 0, dismissed: 0 };
  disputeState.reports.forEach(r => {
    if (counts[r.status] !== undefined) counts[r.status]++;
  });
  Object.entries(counts).forEach(([k, v]) => {
    const el = document.getElementById(`cnt-${k}`);
    if (el) el.textContent = String(v);
  });
}

function getFilteredDisputes() {
  const search = (document.getElementById('filter-search').value || '').trim().toLowerCase().replace(/^#/, '');
  const exam = document.getElementById('filter-exam').value;
  const category = document.getElementById('filter-category').value;
  const status = disputeState.statusTab;
  const sort = document.getElementById('filter-sort').value;

  const filtered = disputeState.reports.filter(r => {
    if (status !== 'all' && r.status !== status) return false;
    if (exam && r.exam_code !== exam) return false;
    if (category && r.reason !== category) return false;
    if (search) {
      const hay = [
        String(r.question_id),
        `dsp-${r.id}`,
        r.question_en || '',
        r.question_hi || '',
        r.student_name || '',
        r.student_email || '',
        r.details || '',
      ].join(' ').toLowerCase();
      if (!hay.includes(search)) return false;
    }
    return true;
  });

  filtered.sort((a, b) => {
    if (sort === 'oldest') return Number(a.id) - Number(b.id);
    if (sort === 'most_reported') {
      const diff = Number(b.question_report_count || 1) - Number(a.question_report_count || 1);
      return diff !== 0 ? diff : Number(b.id) - Number(a.id);
    }
    return Number(b.id) - Number(a.id);
  });

  return filtered;
}

function renderDisputesTable() {
  const container = document.getElementById('disputes-container');
  const rows = getFilteredDisputes();

  if (!rows.length) {
    const hasFilters = disputeState.reports.length > 0;
    container.innerHTML = `
      <div class="flex flex-col items-center justify-center px-6 py-14 text-center">
        <div class="mb-3 flex h-14 w-14 items-center justify-center rounded-2xl bg-emerald-50 text-navy">
          <svg class="h-7 w-7" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75L11.25 15 15 9.75M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
          </svg>
        </div>
        <h3 class="text-base font-extrabold text-navy">${hasFilters ? 'No disputes match your current filters' : 'All clear — no question disputes yet'}</h3>
        <p class="mt-1 max-w-md text-xs text-slate-500">
          ${hasFilters
            ? 'Try clearing the search query or changing the exam, category, or status filter.'
            : 'When students flag answer key issues, Hindi/English translation typos, or ambiguous PYQs during practice or mock tests, they will appear here for review.'}
        </p>
      </div>`;
    return;
  }

  container.innerHTML = `
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="border-b border-slate-200 bg-slate-50/80 text-[11px] font-extrabold uppercase tracking-wide text-slate-500">
          <tr>
            <th class="px-4 py-3">Dispute ID &amp; Date</th>
            <th class="px-4 py-3">Question</th>
            <th class="px-4 py-3">Issue Category</th>
            <th class="px-4 py-3">Reported By</th>
            <th class="px-4 py-3">Status</th>
            <th class="px-4 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          ${rows.map(r => {
            const cat = CATEGORY_META[r.reason] || CATEGORY_META.other;
            const st = STATUS_META[r.status] || STATUS_META.open;
            const extraFlags = Math.max(0, Number(r.question_report_count || 1) - 1);
            return `
              <tr class="transition hover:bg-slate-50/70">
                <td class="whitespace-nowrap px-4 py-3.5 align-top">
                  <div class="font-extrabold text-navy">#DSP-${Number(r.id)}</div>
                  <div class="mt-0.5 text-[11px] text-slate-500">${formatDate(r.created_at)}</div>
                </td>
                <td class="max-w-md px-4 py-3.5 align-top">
                  <div class="flex flex-wrap items-center gap-1.5">
                    <button type="button" onclick="openDisputeDrawer(${Number(r.id)})" class="font-extrabold text-navy underline decoration-emerald-700/30 hover:text-saffron">
                      Q#${Number(r.question_id)}
                    </button>
                    <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-navy">${escapeHtml(r.exam_code)} ${Number(r.exam_year)}</span>
                    ${r.subject_name ? `<span class="text-[11px] font-semibold text-slate-500">${escapeHtml(r.subject_name)}</span>` : ''}
                  </div>
                  <p class="mt-1 line-clamp-1 text-xs font-medium text-slate-700">${escapeHtml(r.question_en || '')}</p>
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 align-top">
                  <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-bold ${cat.cls}">${escapeHtml(cat.label)}</span>
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 align-top">
                  <div class="font-bold text-slate-800">${escapeHtml(r.student_name)}</div>
                  <div class="text-[11px] text-slate-500">ID #${Number(r.user_id)}
                    ${extraFlags > 0 ? `<span class="ml-1 rounded-full bg-amber-100 px-1.5 py-0.5 text-[10px] font-extrabold text-amber-800">+${extraFlags} other${extraFlags === 1 ? '' : 's'}</span>` : ''}
                  </div>
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 align-top">
                  <span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ${st.cls}">${escapeHtml(st.label)}</span>
                </td>
                <td class="whitespace-nowrap px-4 py-3.5 text-right align-top">
                  <button type="button" onclick="openDisputeDrawer(${Number(r.id)})" class="rounded-lg bg-navy px-3 py-1.5 text-[11px] font-bold text-white hover:bg-emerald-900">
                    Review &amp; Resolve
                  </button>
                </td>
              </tr>`;
          }).join('')}
        </tbody>
      </table>
    </div>`;
}

function openDisputeDrawer(id) {
  const r = disputeState.reports.find(item => Number(item.id) === Number(id));
  if (!r) return;
  disputeState.activeReportId = Number(r.id);

  const cat = CATEGORY_META[r.reason] || CATEGORY_META.other;
  const st = STATUS_META[r.status] || STATUS_META.open;
  document.getElementById('drawer-dispute-id').textContent = `#DSP-${Number(r.id)} • Q#${Number(r.question_id)}`;
  document.getElementById('drawer-status-pill').innerHTML = `<span class="inline-flex rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ${st.cls}">${escapeHtml(st.label)}</span>`;

  const optsEn = parseOptions(r.options_en);
  const optsHi = parseOptions(r.options_hi);
  const letters = ['A', 'B', 'C', 'D'];
  const correctOpt = String(r.correct_option || '').toUpperCase();

  const defaultSelect = r.status === 'dismissed'
    ? 'dismissed|Rejected — Question is Correct'
    : (r.status === 'resolved' ? 'resolved|Resolved — Question Updated' : 'under_review|Under Review');

  document.getElementById('drawer-body').innerHTML = `
    <!-- Question Context Panel -->
    <section class="rounded-2xl border border-slate-200 bg-slate-50/60 p-4">
      <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
        <div class="flex items-center gap-2">
          <span class="rounded-md bg-navy px-2 py-0.5 text-[10px] font-extrabold text-white">${escapeHtml(r.exam_code)} ${Number(r.exam_year)}</span>
          <span class="text-xs font-bold text-slate-600">${escapeHtml(r.subject_name || 'General')}</span>
        </div>
        <a href="pyq-question-bank.php" class="rounded-lg bg-saffron px-3 py-1.5 text-[11px] font-bold text-white hover:bg-orange-600">
          Edit Question in Bank &rarr;
        </a>
      </div>

      <div class="space-y-2 text-sm text-slate-800">
        <p class="font-semibold leading-relaxed">${escapeHtml(r.question_en || '')}</p>
        ${r.question_hi ? `<p class="rounded-lg bg-white p-2.5 text-xs leading-relaxed text-slate-600 ring-1 ring-slate-200">${escapeHtml(r.question_hi)}</p>` : ''}
      </div>

      ${optsEn.length ? `
        <div class="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-2">
          ${optsEn.map((opt, idx) => {
            const letter = letters[idx] || String(idx + 1);
            const isCorrect = letter === correctOpt;
            const hiText = optsHi[idx] ? `<div class="mt-0.5 text-[11px] text-slate-500">${escapeHtml(optsHi[idx])}</div>` : '';
            return `
              <div class="rounded-xl border px-3 py-2 text-xs ${isCorrect ? 'border-emerald-400 bg-emerald-50 font-bold text-emerald-900' : 'border-slate-200 bg-white text-slate-700'}">
                <div class="flex items-center justify-between gap-2">
                  <span><strong class="mr-1">${letter}.</strong> ${escapeHtml(opt)}</span>
                  ${isCorrect ? '<span class="rounded bg-emerald-600 px-1.5 py-0.5 text-[9px] font-extrabold uppercase text-white">Correct</span>' : ''}
                </div>
                ${hiText}
              </div>`;
          }).join('')}
        </div>` : `<div class="mt-2 text-xs font-bold text-emerald-700">Marked Correct Option: ${escapeHtml(correctOpt || '—')}</div>`}

      ${(r.explanation_en || r.explanation_hi) ? `
        <div class="mt-3 rounded-xl border border-emerald-200 bg-emerald-50/50 p-3 text-xs text-slate-700">
          <div class="mb-1 text-[10px] font-extrabold uppercase tracking-wide text-navy">Official Explanation</div>
          ${r.explanation_en ? `<p>${escapeHtml(r.explanation_en)}</p>` : ''}
          ${r.explanation_hi ? `<p class="mt-1 text-slate-600">${escapeHtml(r.explanation_hi)}</p>` : ''}
        </div>` : ''}
    </section>

    <!-- Student Report Panel -->
    <section class="rounded-2xl border border-amber-200 bg-amber-50/40 p-4">
      <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
        <span class="text-xs font-extrabold uppercase tracking-wide text-amber-900">Student Report</span>
        <span class="inline-flex rounded-full border px-2.5 py-0.5 text-[11px] font-bold ${cat.cls}">${escapeHtml(cat.label)}</span>
      </div>
      <div class="grid grid-cols-1 gap-2 text-xs text-slate-700 sm:grid-cols-2">
        <div><span class="font-bold text-slate-500">Reporter:</span> ${escapeHtml(r.student_name)} (#${Number(r.user_id)})</div>
        <div><span class="font-bold text-slate-500">Email:</span> ${escapeHtml(r.student_email || '—')}</div>
        <div><span class="font-bold text-slate-500">Test Context:</span> ${escapeHtml(r.test_title || 'Practice / Question Bank')}</div>
        <div><span class="font-bold text-slate-500">Reported On:</span> ${formatDate(r.created_at)}</div>
      </div>
      <div class="mt-3 rounded-xl border border-amber-200/80 bg-white p-3 text-xs text-slate-800">
        <div class="mb-1 text-[10px] font-bold uppercase text-slate-400">Student Explanation / Comment</div>
        <p class="whitespace-pre-line">${escapeHtml(r.details || 'No additional explanation provided by student.')}</p>
      </div>
    </section>

    <!-- Admin Resolution Form -->
    <form id="resolution-form" class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs" onsubmit="submitResolution(event)">
      <h3 class="mb-3 text-sm font-extrabold text-navy">Admin Resolution</h3>
      <div class="space-y-3">
        <div>
          <label class="mb-1 block text-xs font-bold text-slate-700">Resolution Status</label>
          <select id="res-status-select" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs font-semibold outline-none focus:border-navy">
            <option value="under_review|Under Review" ${defaultSelect.startsWith('under_review') ? 'selected' : ''}>Under Review</option>
            <option value="resolved|Resolved — Question Updated" ${defaultSelect.startsWith('resolved') ? 'selected' : ''}>Resolved — Question Updated</option>
            <option value="resolved|Resolved — Answer Key Changed">Resolved — Answer Key Changed</option>
            <option value="dismissed|Rejected — Question is Correct" ${defaultSelect.startsWith('dismissed') ? 'selected' : ''}>Rejected — Question is Correct</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block text-xs font-bold text-slate-700">Admin Remarks / Resolution Note</label>
          <textarea id="res-note" rows="3" placeholder="Explain the verification outcome or correction applied..."
            class="w-full rounded-xl border border-slate-200 px-3 py-2 text-xs outline-none focus:border-navy">${escapeHtml(r.resolution_note || '')}</textarea>
        </div>
        <div class="flex flex-col gap-2 pt-1 text-xs text-slate-700">
          <label class="flex cursor-pointer items-center gap-2">
            <input id="res-notify" type="checkbox" checked class="h-4 w-4 rounded border-slate-300 text-navy focus:ring-navy" />
            <span><strong>Notify Student</strong> — send resolution update to ${escapeHtml(r.student_name)}</span>
          </label>
          <label class="flex cursor-pointer items-center gap-2">
            <input id="res-recalc" type="checkbox" class="h-4 w-4 rounded border-slate-300 text-navy focus:ring-navy" />
            <span><strong>Recalculate Affected Test Scores</strong> — re-score submitted attempts for Q#${Number(r.question_id)}</span>
          </label>
        </div>
        <div class="flex justify-end gap-2 border-t border-slate-100 pt-3">
          <button type="button" onclick="closeDisputeDrawer()" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-bold text-slate-600 hover:bg-slate-50">Cancel</button>
          <button type="submit" ${disputeState.canEdit ? '' : 'disabled'} class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900 disabled:opacity-50">
            Save Resolution
          </button>
        </div>
      </div>
    </form>`;

  document.getElementById('dispute-drawer-backdrop').classList.remove('hidden');
  document.getElementById('dispute-drawer').classList.remove('translate-x-full');
}

function closeDisputeDrawer() {
  document.getElementById('dispute-drawer-backdrop').classList.add('hidden');
  document.getElementById('dispute-drawer').classList.add('translate-x-full');
}

async function submitResolution(e) {
  e.preventDefault();
  if (!disputeState.activeReportId) return;
  const rawVal = document.getElementById('res-status-select').value;
  const [status, actionLabel] = rawVal.split('|');
  const noteInput = document.getElementById('res-note').value.trim();
  const resolutionNote = noteInput ? `[${actionLabel}] ${noteInput}` : actionLabel;

  try {
    const res = await adminFetch('reports/resolve', {
      method: 'POST',
      body: JSON.stringify({
        id: disputeState.activeReportId,
        status,
        resolution_note: resolutionNote,
        notify_student: document.getElementById('res-notify').checked,
        recalculate_scores: document.getElementById('res-recalc').checked,
      }),
    });
    const extra = res.recalculated_attempts ? ` (${res.recalculated_attempts} attempt(s) re-scored)` : '';
    showToast(`Dispute #DSP-${disputeState.activeReportId} updated${extra}`);
    closeDisputeDrawer();
    await loadDisputes();
  } catch (err) {
    showToast(err.message, true);
  }
}

document.addEventListener('DOMContentLoaded', async () => {
  disputeState.canEdit = Auth.hasPerm('reports.edit');
  await loadDisputes();
});
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
