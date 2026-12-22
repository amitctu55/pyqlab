<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('cms.view');
$pageTitle = 'Mentor System — PYQLAB Admin';
$activeNav = 'mentors.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Mentor System &amp; Sessions</h1>
    <p class="mt-0.5 text-sm text-slate-600">Manage mentors, availability, active/hidden status, and student mentorship requests.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2 text-xs">
    <a href="../mentor.php" target="_blank" rel="noopener" class="rounded-xl border border-slate-200 bg-white px-3.5 py-2 font-bold text-navy hover:bg-slate-50">Open Mentor Portal &rarr;</a>
    <a href="../api/admin_mentors.php?action=export_csv" class="rounded-xl bg-navy px-3.5 py-2 font-bold text-white hover:bg-emerald-900">Export CSV</a>
    <button type="button" onclick="openMentorModal(0)" class="rounded-xl bg-saffron px-4 py-2 font-bold text-white shadow-xs hover:bg-orange-600">+ Add Mentor</button>
  </div>
</div>

<!-- KPI Summary Strip -->
<div id="mentor-kpis" class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4"></div>

<!-- Tabs + Directory Status Filter -->
<div class="mb-5 flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-3">
  <div class="flex items-center gap-2">
    <button id="tab-mentors" type="button" onclick="switchMentorTab('mentors')" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white">Mentors Directory</button>
    <button id="tab-requests" type="button" onclick="switchMentorTab('requests')" class="rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy">Mentorship Requests / Sessions</button>
  </div>
  <div id="mentor-filter-bar" class="flex flex-wrap items-center gap-2 text-xs">
    <button type="button" data-mfilter="all" onclick="setMentorStatusFilter('all')" class="m-filter-btn rounded-lg bg-navy px-3 py-1.5 font-bold text-white">All (<span id="cnt-m-all">0</span>)</button>
    <button type="button" data-mfilter="active" onclick="setMentorStatusFilter('active')" class="m-filter-btn rounded-lg bg-white px-3 py-1.5 font-bold text-slate-600 ring-1 ring-slate-200">Active (<span id="cnt-m-active">0</span>)</button>
    <button type="button" data-mfilter="inactive" onclick="setMentorStatusFilter('inactive')" class="m-filter-btn rounded-lg bg-white px-3 py-1.5 font-bold text-slate-600 ring-1 ring-slate-200">Hidden / Inactive (<span id="cnt-m-inactive">0</span>)</button>
  </div>
</div>

<!-- Tab 1: Mentors Directory -->
<section id="panel-mentors" class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-3"></section>

<!-- Tab 2: Mentorship Requests / Sessions -->
<section id="panel-requests" class="hidden overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 p-4 text-xs">
    <input id="req-search" type="text" placeholder="Search student or topic..." oninput="renderRequests()"
      class="w-full rounded-xl border border-slate-200 px-3 py-2 outline-none focus:border-navy sm:w-64" />
    <div class="flex flex-wrap gap-2">
      <select id="req-status" onchange="renderRequests()" class="rounded-xl border border-slate-200 bg-white px-3 py-2">
        <option value="">All Statuses</option>
        <option value="Pending Approval">Pending Approval</option>
        <option value="Scheduled">Scheduled</option>
        <option value="Completed">Completed</option>
        <option value="Cancelled">Cancelled</option>
      </select>
      <select id="req-exam" onchange="renderRequests()" class="rounded-xl border border-slate-200 bg-white px-3 py-2">
        <option value="">All Exams</option>
        <option value="UPSC">UPSC</option>
        <option value="UPPSC">UPPSC</option>
        <option value="BPSC">BPSC</option>
        <option value="UGC NET">UGC NET</option>
      </select>
    </div>
  </div>
  <div class="overflow-x-auto">
    <table class="w-full text-left text-xs">
      <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
        <tr>
          <th class="px-4 py-3">Student</th>
          <th class="px-4 py-3">Topic / Exam</th>
          <th class="px-4 py-3">Assigned Mentor</th>
          <th class="px-4 py-3">Scheduled Date / Time</th>
          <th class="px-4 py-3">Status</th>
        </tr>
      </thead>
      <tbody id="req-tbody" class="divide-y divide-slate-100"></tbody>
    </table>
  </div>
</section>

<!-- Add / Edit Mentor Modal -->
<div id="mentor-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div id="mentor-modal-card" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="mentor-modal-title" class="text-lg font-extrabold text-navy">Add Mentor</h3>
      <button type="button" onclick="closeMentorModal()" aria-label="Close modal" class="rounded-lg px-2 py-1 text-lg leading-none text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
    </div>
    <form id="mentor-form" class="space-y-3 text-xs">
      <input type="hidden" id="m-id" value="0" />
      <div>
        <label for="m-name" class="mb-1 block font-bold text-slate-700">Full Name *</label>
        <input id="m-name" required placeholder="e.g. Dr. Raghavendra Kulkarni" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" />
      </div>
      <div>
        <label for="m-bio" class="mb-1 block font-bold text-slate-700">Credentials / Bio *</label>
        <input id="m-bio" required placeholder="e.g. Ex-IAS Mentor, 12+ yrs UPSC GS" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" />
      </div>
      <div>
        <label for="m-exams" class="mb-1 block font-bold text-slate-700">Exam Expertise (CSV) *</label>
        <input id="m-exams" required value="UPSC, UPPSC" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" />
      </div>
      <div>
        <label for="m-subjects" class="mb-1 block font-bold text-slate-700">Subject Expertise (CSV) *</label>
        <input id="m-subjects" required value="History, Polity, Answer Writing" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" />
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label for="m-exp" class="mb-1 block font-bold text-slate-700">Experience (Years)</label>
          <input id="m-exp" type="number" min="1" max="60" value="5" class="w-full rounded-xl border border-slate-200 px-3 py-2 text-sm" />
        </div>
        <div>
          <label for="m-slot" class="mb-1 block font-bold text-slate-700">Availability</label>
          <select id="m-slot" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm">
            <option value="Available">Available</option>
            <option value="Limited Slots">Limited Slots</option>
            <option value="Busy">Busy</option>
          </select>
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="closeMentorModal()" class="rounded-xl border border-slate-200 px-4 py-2 font-bold text-slate-600 hover:bg-slate-50">Cancel</button>
        <button id="m-submit-btn" type="submit" class="rounded-xl bg-saffron px-5 py-2 font-bold text-white hover:bg-orange-600">Save Mentor</button>
      </div>
    </form>
  </div>
</div>

<script>
let mentorState = { mentors: [], requests: [], kpis: {}, statusFilter: 'all' };

function getCsrfToken() {
  return document.querySelector('meta[name="csrf-token"]')?.content || '';
}

function escapeHtmlSafe(v) {
  if (typeof escapeHtml === 'function') return escapeHtml(v);
  return String(v ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
}

function notifyUser(msg, isErr = false) {
  if (typeof showToast === 'function') {
    showToast(msg, isErr);
  } else {
    alert(msg);
  }
}

function normalizeSlotValue(raw) {
  const s = String(raw || '').trim().toLowerCase();
  if (s === 'limited slots' || s === 'limited' || s === 'limited_slots') return 'Limited Slots';
  if (s === 'busy' || s === 'unavailable') return 'Busy';
  return 'Available';
}

function switchMentorTab(tab) {
  document.getElementById('panel-mentors').classList.toggle('hidden', tab !== 'mentors');
  document.getElementById('mentor-filter-bar').classList.toggle('hidden', tab !== 'mentors');
  document.getElementById('panel-requests').classList.toggle('hidden', tab !== 'requests');
  document.getElementById('tab-mentors').className = tab === 'mentors'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200';
  document.getElementById('tab-requests').className = tab === 'requests'
    ? 'rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white'
    : 'rounded-xl bg-white px-4 py-2 text-xs font-bold text-slate-600 ring-1 ring-slate-200';
}

function setMentorStatusFilter(filter) {
  mentorState.statusFilter = filter;
  document.querySelectorAll('.m-filter-btn').forEach(btn => {
    const active = btn.getAttribute('data-mfilter') === filter;
    btn.className = active
      ? 'm-filter-btn rounded-lg bg-navy px-3 py-1.5 font-bold text-white'
      : 'm-filter-btn rounded-lg bg-white px-3 py-1.5 font-bold text-slate-600 ring-1 ring-slate-200 hover:text-navy';
  });
  renderMentors();
}

async function mentorPost(action, payload) {
  const res = await fetch(`../api/admin_mentors.php?action=${encodeURIComponent(action)}`, {
    method: 'POST',
    credentials: 'same-origin',
    headers: {
      'Content-Type': 'application/json',
      'X-CSRF-Token': getCsrfToken(),
    },
    body: JSON.stringify({ ...payload, csrf_token: getCsrfToken() }),
  });
  const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
  if (!res.ok || !data.success) {
    throw new Error(data.error || `Request failed (${res.status})`);
  }
  return data;
}

async function loadMentors() {
  try {
    const res = await fetch('../api/admin_mentors.php?action=overview', { credentials: 'same-origin' });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load mentors');
    mentorState.mentors = data.mentors || [];
    mentorState.requests = data.requests || [];
    mentorState.kpis = data.kpis || {};
    renderKpis();
    renderMentors();
    renderRequests();
  } catch (err) {
    notifyUser(err.message || 'Could not load mentor data', true);
  }
}

function renderKpis() {
  const k = mentorState.kpis;
  const activeCount = k.total_mentors ?? mentorState.mentors.filter(m => Number(m.is_active) === 1).length;
  const inactiveCount = k.inactive_mentors ?? mentorState.mentors.filter(m => Number(m.is_active) !== 1).length;
  const activeReqs = k.active_requests ?? mentorState.requests.filter(r => ['Pending Approval', 'Scheduled'].includes(r.status)).length;
  const pendingReqs = k.pending_requests ?? mentorState.requests.filter(r => r.status === 'Pending Approval').length;
  const completedReqs = k.completed_sessions ?? mentorState.requests.filter(r => r.status === 'Completed').length;

  const items = [
    ['Total Mentors', activeCount, 'text-navy', inactiveCount > 0 ? `${inactiveCount} hidden / inactive` : 'All active'],
    ['Active Requests', activeReqs, 'text-saffron', 'Pending + Scheduled'],
    ['Pending Approval', pendingReqs, 'text-amber-700', 'Awaiting action'],
    ['Completed Sessions', completedReqs, 'text-emerald-700', 'Finished sessions'],
  ];
  document.getElementById('mentor-kpis').innerHTML = items.map(([label, val, cls, sub]) => `
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">${label}</div>
      <div class="mt-1 text-2xl font-black ${cls}">${val}</div>
      <div class="mt-0.5 text-[10px] font-semibold text-slate-400">${sub}</div>
    </div>
  `).join('');
}

function initials(name) {
  return (name || 'M').split(/\s+/).filter(Boolean).slice(0, 2).map(w => w[0].toUpperCase()).join('');
}

function renderMentors() {
  const allCount = mentorState.mentors.length;
  const activeList = mentorState.mentors.filter(m => Number(m.is_active) === 1);
  const inactiveList = mentorState.mentors.filter(m => Number(m.is_active) !== 1);

  document.getElementById('cnt-m-all').textContent = allCount;
  document.getElementById('cnt-m-active').textContent = activeList.length;
  document.getElementById('cnt-m-inactive').textContent = inactiveList.length;

  let list = mentorState.mentors;
  if (mentorState.statusFilter === 'active') list = activeList;
  if (mentorState.statusFilter === 'inactive') list = inactiveList;

  const container = document.getElementById('panel-mentors');
  if (!list.length) {
    container.innerHTML = '<div class="col-span-full rounded-2xl border border-slate-200 bg-white p-10 text-center text-xs text-slate-400">No mentors match this filter.</div>';
    return;
  }

  const reqCountsByMentor = {};
  for (const r of mentorState.requests) {
    const mid = Number(r.mentor_id || 0);
    reqCountsByMentor[mid] = (reqCountsByMentor[mid] || 0) + 1;
  }

  container.innerHTML = list.map(m => {
    const active = Number(m.is_active) === 1;
    const reqCount = reqCountsByMentor[Number(m.id)] || 0;
    const slotNorm = normalizeSlotValue(m.slot_status);
    const availLabel = !active ? 'Hidden / Inactive' : slotNorm;
    const availCls = !active
      ? 'bg-slate-200 text-slate-600'
      : (slotNorm === 'Busy'
          ? 'bg-rose-100 text-rose-700'
          : (slotNorm === 'Limited Slots' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-700'));
    const cardCls = active
      ? 'border-emerald-950/10 bg-white'
      : 'border-slate-200 bg-slate-50/80 opacity-85';

    return `
      <div class="flex flex-col justify-between rounded-2xl border p-5 shadow-xs transition ${cardCls}">
        <div>
          <div class="flex items-start justify-between gap-2">
            <div class="flex items-center gap-3">
              <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-full ${active ? 'bg-emerald-100 text-navy' : 'bg-slate-200 text-slate-500'} text-sm font-black">${escapeHtmlSafe(initials(m.full_name))}</span>
              <div>
                <h3 class="text-sm font-extrabold ${active ? 'text-navy' : 'text-slate-600'}">${escapeHtmlSafe(m.full_name)}</h3>
                <div class="text-[11px] text-slate-500">${escapeHtmlSafe(m.experience_years || 5)} yrs exp &bull; ${reqCount} students</div>
              </div>
            </div>
            <span class="rounded-full px-2.5 py-0.5 text-[10px] font-extrabold ${availCls}">${escapeHtmlSafe(availLabel)}</span>
          </div>
          <p class="mt-3 text-xs text-slate-600">${escapeHtmlSafe(m.title_bio || '')}</p>
          <div class="mt-3 flex flex-wrap gap-1.5 text-[10px] font-bold">
            <span class="rounded-md bg-emerald-50 px-2 py-0.5 text-navy">${escapeHtmlSafe(m.exams_csv || '')}</span>
            <span class="rounded-md bg-orange-50 px-2 py-0.5 text-saffron">${escapeHtmlSafe(m.subjects_csv || '')}</span>
          </div>
        </div>
        <div class="mt-4 flex items-center justify-end gap-2 border-t border-slate-100 pt-3 text-xs">
          <button type="button" onclick="openMentorModal(${Number(m.id)})" class="rounded-lg bg-slate-100 px-3 py-1 font-bold text-navy hover:bg-emerald-50">Edit</button>
          <button type="button" onclick="toggleMentor(${Number(m.id)})" class="rounded-lg px-3 py-1 font-bold ${active ? 'bg-red-50 text-red-600 hover:bg-red-100' : 'bg-emerald-100 text-emerald-800 hover:bg-emerald-200'}">${active ? 'Deactivate' : 'Activate'}</button>
        </div>
      </div>`;
  }).join('');
}

function renderRequests() {
  const q = (document.getElementById('req-search').value || '').trim().toLowerCase();
  const st = document.getElementById('req-status').value;
  const ex = document.getElementById('req-exam').value;

  const rows = mentorState.requests.filter(r => {
    if (st && r.status !== st) return false;
    if (ex && String(r.target_exam || '').toUpperCase() !== ex.toUpperCase()) return false;
    if (q) {
      const hay = [r.student_name, r.student_email || '', r.topic_summary || '', r.target_exam || '', r.mentor_name || ''].join(' ').toLowerCase();
      if (!hay.includes(q)) return false;
    }
    return true;
  });

  const tbody = document.getElementById('req-tbody');
  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="px-4 py-10 text-center text-xs text-slate-400">No mentorship requests match your filters.</td></tr>';
    return;
  }

  tbody.innerHTML = rows.map(r => {
    const assignableMentors = mentorState.mentors.filter(m => Number(m.is_active) === 1 || Number(m.id) === Number(r.mentor_id));
    return `
      <tr class="hover:bg-slate-50/70">
        <td class="px-4 py-3">
          <div class="font-bold text-navy">${escapeHtmlSafe(r.student_name)}</div>
          <div class="text-[11px] text-slate-400">${escapeHtmlSafe(r.student_email || '')}</div>
        </td>
        <td class="px-4 py-3">
          <span class="rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-extrabold text-navy">${escapeHtmlSafe(r.target_exam || 'General')}</span>
          <div class="mt-1 max-w-xs truncate text-slate-600" title="${escapeHtmlSafe(r.topic_summary || '')}">${escapeHtmlSafe(r.topic_summary || '—')}</div>
        </td>
        <td class="px-4 py-3">
          <select onchange="assignMentor(${Number(r.id)}, this.value)" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-semibold">
            ${assignableMentors.map(m => `<option value="${Number(m.id)}" ${Number(m.id) === Number(r.mentor_id) ? 'selected' : ''}>${escapeHtmlSafe(m.full_name)}${Number(m.is_active) !== 1 ? ' (Inactive)' : ''}</option>`).join('')}
          </select>
        </td>
        <td class="px-4 py-3 text-slate-600">${escapeHtmlSafe(r.preferred_slot || 'Flexible')}</td>
        <td class="px-4 py-3">
          <select onchange="updateReqStatus(${Number(r.id)}, this.value)" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-xs font-bold">
            ${['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'].map(s => `<option value="${s}" ${r.status === s ? 'selected' : ''}>${s}</option>`).join('')}
          </select>
        </td>
      </tr>
    `;
  }).join('');
}

function openMentorModal(id = 0) {
  const form = document.getElementById('mentor-form');
  form.reset();

  const m = id ? mentorState.mentors.find(x => Number(x.id) === Number(id)) : null;
  document.getElementById('mentor-modal-title').textContent = m ? 'Edit Mentor' : 'Add Mentor';
  document.getElementById('m-id').value = m ? String(m.id) : '0';
  document.getElementById('m-name').value = m ? (m.full_name || '') : '';
  document.getElementById('m-bio').value = m ? (m.title_bio || '') : '';
  document.getElementById('m-exams').value = m ? (m.exams_csv || '') : 'UPSC, UPPSC';
  document.getElementById('m-subjects').value = m ? (m.subjects_csv || '') : 'Prelims Strategy, Answer Writing';
  document.getElementById('m-exp').value = m ? String(m.experience_years || 5) : '5';

  const slotSel = document.getElementById('m-slot');
  slotSel.value = m ? normalizeSlotValue(m.slot_status) : 'Available';

  const el = document.getElementById('mentor-modal');
  el.classList.remove('hidden');
  el.classList.add('flex');
}

function closeMentorModal() {
  const form = document.getElementById('mentor-form');
  form.reset();
  document.getElementById('m-id').value = '0';
  const el = document.getElementById('mentor-modal');
  el.classList.add('hidden');
  el.classList.remove('flex');
}

document.getElementById('mentor-modal').addEventListener('click', (e) => {
  if (e.target && e.target.id === 'mentor-modal') {
    closeMentorModal();
  }
});

document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape') {
    const modal = document.getElementById('mentor-modal');
    if (modal && !modal.classList.contains('hidden')) {
      closeMentorModal();
    }
  }
});

document.getElementById('mentor-form').addEventListener('submit', async (e) => {
  e.preventDefault();
  const btn = document.getElementById('m-submit-btn');
  const cleanCsv = (v) => String(v || '').split(',').map(s => s.trim()).filter(Boolean).join(', ');
  const payload = {
    id: Number(document.getElementById('m-id').value || 0),
    full_name: document.getElementById('m-name').value.trim(),
    title_bio: document.getElementById('m-bio').value.trim(),
    exams_csv: cleanCsv(document.getElementById('m-exams').value),
    subjects_csv: cleanCsv(document.getElementById('m-subjects').value),
    experience_years: Math.max(1, Number(document.getElementById('m-exp').value || 5)),
    slot_status: document.getElementById('m-slot').value,
  };

  if (!payload.full_name || !payload.title_bio || !payload.exams_csv || !payload.subjects_csv) {
    return notifyUser('Please fill in all required mentor fields.', true);
  }

  btn.disabled = true;
  btn.textContent = 'Saving...';
  try {
    const res = await mentorPost('save_mentor', payload);
    closeMentorModal();
    notifyUser(res.message || 'Mentor saved');
    await loadMentors();
  } catch (err) {
    notifyUser(err.message || 'Failed to save mentor', true);
  } finally {
    btn.disabled = false;
    btn.textContent = 'Save Mentor';
  }
});

async function toggleMentor(id) {
  try {
    const res = await mentorPost('toggle_mentor', { id: Number(id) });
    notifyUser(res.message || 'Mentor status updated');
    await loadMentors();
  } catch (err) {
    notifyUser(err.message || 'Failed to update mentor status', true);
  }
}

async function assignMentor(requestId, mentorId) {
  try {
    const res = await mentorPost('assign_mentor', { request_id: Number(requestId), mentor_id: Number(mentorId) });
    notifyUser(res.message || 'Mentor assigned');
    await loadMentors();
  } catch (err) {
    notifyUser(err.message || 'Failed to assign mentor', true);
    await loadMentors();
  }
}

async function updateReqStatus(requestId, status) {
  try {
    const res = await mentorPost('update_request_status', { request_id: Number(requestId), status });
    notifyUser(res.message || `Request marked ${status}`);
    await loadMentors();
  } catch (err) {
    notifyUser(err.message || 'Failed to update status', true);
    await loadMentors();
  }
}

document.addEventListener('DOMContentLoaded', loadMentors);
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
