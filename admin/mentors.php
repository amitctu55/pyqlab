<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Mentor System — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div class="space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-navy">Mentor System &amp; Sessions</h1>
      <p class="text-xs text-slate-600">Manage mentors, reassign student mentorship requests, and track session history.</p>
    </div>
    <div class="flex flex-wrap gap-2 text-xs">
      <a href="../mentor.php" target="_blank" class="px-4 py-2 rounded-lg bg-white border border-slate-300 text-navy font-bold hover:bg-slate-50">Open Mentor Portal &rarr;</a>
      <a href="../api/admin_mentors.php?action=export_csv" class="px-4 py-2 rounded-lg bg-navy text-white font-bold hover:bg-emerald-900">Export CSV</a>
      <button type="button" onclick="openMentorCrudModal()" class="px-4 py-2 rounded-lg bg-saffron hover:bg-orange-600 text-white font-bold shadow">+ Add Mentor</button>
    </div>
  </div>

  <!-- KPI Summary Strip -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4" id="amKpis"></div>

  <!-- Mentors CRUD Directory -->
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
    <h2 class="text-base font-extrabold text-navy">Mentors Directory</h2>
    <div id="amMentorsGrid" class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4"></div>
  </div>

  <!-- All Mentorship Requests & History -->
  <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-base font-extrabold text-navy">All Mentorship Requests &amp; History</h2>
      <div class="flex flex-wrap gap-2 text-xs">
        <select id="amFilterStatus" onchange="renderAdminRequests()" class="border rounded-lg p-2 bg-white">
          <option value="">All Status</option>
          <option value="Pending Approval">Pending Approval</option>
          <option value="Scheduled">Scheduled</option>
          <option value="Completed">Completed</option>
          <option value="Cancelled">Cancelled</option>
        </select>
        <select id="amFilterExam" onchange="renderAdminRequests()" class="border rounded-lg p-2 bg-white">
          <option value="">All Exams</option>
          <option value="UPSC">UPSC</option>
          <option value="UPPSC">UPPSC</option>
          <option value="BPSC">BPSC</option>
          <option value="UGC NET">UGC NET</option>
        </select>
      </div>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-xs text-left">
        <thead class="bg-slate-50 border-b border-slate-200 uppercase text-slate-500">
          <tr>
            <th class="p-3">ID</th>
            <th class="p-3">Student</th>
            <th class="p-3">Exam / Mode</th>
            <th class="p-3">Assigned Mentor</th>
            <th class="p-3">Slot &amp; Query</th>
            <th class="p-3">Status</th>
          </tr>
        </thead>
        <tbody id="amReqTableBody" class="divide-y divide-slate-100"></tbody>
      </table>
    </div>
  </div>
</div>

<!-- Mentor Add/Edit Modal -->
<div id="amModal" class="hidden fixed inset-0 z-50 bg-black/50 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 space-y-3 shadow-2xl text-sm">
    <div class="flex justify-between items-center border-b pb-2">
      <h3 class="font-extrabold text-navy" id="amModalTitle">Add Mentor</h3>
      <button type="button" onclick="document.getElementById('amModal').classList.add('hidden')" class="text-xl font-bold">&times;</button>
    </div>
    <form id="amForm" class="space-y-3">
      <input type="hidden" id="amId" value="0">
      <input id="amName" required placeholder="Full Name" class="w-full border rounded-lg p-2">
      <input id="amBio" required placeholder="Credentials / Bio" class="w-full border rounded-lg p-2">
      <input id="amExams" required value="UPSC,UPPSC" placeholder="Exams CSV (e.g. UPSC,UPPSC)" class="w-full border rounded-lg p-2">
      <input id="amSubjects" required value="Prelims Strategy,Answer Writing" placeholder="Domains CSV" class="w-full border rounded-lg p-2">
      <div class="grid grid-cols-2 gap-2">
        <input type="number" id="amExp" value="5" min="1" placeholder="Years Exp" class="border rounded-lg p-2">
        <select id="amSlot" class="border rounded-lg p-2 bg-white">
          <option value="Available">Available</option>
          <option value="Limited Slots">Limited Slots</option>
          <option value="Busy">Busy</option>
        </select>
      </div>
      <button type="submit" class="w-full py-2.5 rounded-lg bg-saffron text-white font-bold">Save Mentor</button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  let amMentors = [];
  let amRequests = [];

  async function loadAdminMentors() {
    const res = await fetch('../api/admin_mentors.php?action=overview').then(r => r.json());
    amMentors = res.mentors || [];
    amRequests = res.requests || [];
    const k = res.kpis || {};
    document.getElementById('amKpis').innerHTML = [
      ['Total Mentors', k.total_mentors ?? 0],
      ['Pending Requests', k.pending_requests ?? 0],
      ['Upcoming Sessions', k.upcoming_sessions ?? 0],
      ['Completed Sessions', k.completed_sessions ?? 0],
    ].map(([lbl, val]) => `
      <div class="bg-white rounded-xl border border-slate-200 p-4 shadow-xs">
        <div class="text-[11px] font-bold uppercase text-slate-500">${lbl}</div>
        <div class="text-2xl font-black text-navy mt-1">${val}</div>
      </div>
    `).join('');

    document.getElementById('amMentorsGrid').innerHTML = amMentors.map(m => `
      <div class="border border-slate-200 rounded-xl p-4 bg-slate-50 flex flex-col justify-between space-y-2 text-xs">
        <div>
          <div class="flex items-center justify-between gap-1">
            <span class="font-extrabold text-navy">${escapeHtml(m.full_name)}</span>
            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold ${Number(m.is_active) ? 'bg-emerald-100 text-emerald-800' : 'bg-red-100 text-red-700'}">${Number(m.is_active) ? 'Active' : 'Inactive'}</span>
          </div>
          <div class="text-slate-500 mt-1">${escapeHtml(m.title_bio)}</div>
          <div class="text-[11px] font-semibold text-navy mt-1">${escapeHtml(m.exams_csv)} • ${escapeHtml(m.slot_status)}</div>
        </div>
        <div class="flex gap-2 pt-2 border-t border-slate-200">
          <button type="button" onclick="openMentorCrudModal(${m.id})" class="px-2.5 py-1 rounded bg-white border border-slate-300 font-bold">Edit</button>
          <button type="button" onclick="toggleMentorStatus(${m.id})" class="px-2.5 py-1 rounded bg-slate-200 font-bold">${Number(m.is_active) ? 'Deactivate' : 'Activate'}</button>
        </div>
      </div>
    `).join('');

    renderAdminRequests();
  }

  function renderAdminRequests() {
    const st = document.getElementById('amFilterStatus').value;
    const ex = document.getElementById('amFilterExam').value;
    const rows = amRequests.filter(r => (!st || r.status === st) && (!ex || r.target_exam === ex));

    document.getElementById('amReqTableBody').innerHTML = rows.map(r => `
      <tr>
        <td class="p-3 font-mono">#${r.id}</td>
        <td class="p-3"><div class="font-bold text-navy">${escapeHtml(r.student_name)}</div><div class="text-slate-500">${escapeHtml(r.student_email)}</div></td>
        <td class="p-3"><div class="font-bold">${escapeHtml(r.target_exam)}</div><div class="text-slate-500">${escapeHtml(r.session_type)}</div></td>
        <td class="p-3">
          <select onchange="reassignMentor(${r.id}, this.value)" class="border rounded-lg p-1.5 bg-white">
            ${amMentors.map(m => `<option value="${m.id}" ${Number(m.id) === Number(r.mentor_id) ? 'selected' : ''}>${escapeHtml(m.full_name)}</option>`).join('')}
          </select>
        </td>
        <td class="p-3 max-w-xs"><div class="font-semibold">${escapeHtml(r.preferred_slot)}</div><div class="text-slate-500 line-clamp-2">${escapeHtml(r.topic_summary)}</div></td>
        <td class="p-3">
          <select onchange="forceStatus(${r.id}, this.value)" class="border rounded-lg p-1.5 bg-white font-bold">
            ${['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'].map(s => `<option value="${s}" ${r.status === s ? 'selected' : ''}>${s}</option>`).join('')}
          </select>
        </td>
      </tr>
    `).join('') || '<tr><td colspan="6" class="p-6 text-center text-slate-400">No mentorship requests match your filters.</td></tr>';
  }

  function openMentorCrudModal(id = 0) {
    document.getElementById('amId').value = String(id);
    document.getElementById('amModalTitle').textContent = id ? 'Edit Mentor' : 'Add Mentor';
    if (id) {
      const m = amMentors.find(x => Number(x.id) === id);
      if (m) {
        amName.value = m.full_name; amBio.value = m.title_bio;
        amExams.value = m.exams_csv; amSubjects.value = m.subjects_csv;
        amExp.value = m.experience_years; amSlot.value = m.slot_status;
      }
    } else {
      document.getElementById('amForm').reset();
    }
    document.getElementById('amModal').classList.remove('hidden');
  }

  document.getElementById('amForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const res = await fetch('../api/admin_mentors.php?action=save_mentor', {
      method: 'POST',
      headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({
        id: Number(amId.value), full_name: amName.value, title_bio: amBio.value,
        exams_csv: amExams.value, subjects_csv: amSubjects.value,
        experience_years: Number(amExp.value), slot_status: amSlot.value
      })
    }).then(r => r.json());
    if (res.success) {
      document.getElementById('amModal').classList.add('hidden');
      showToast(res.message);
      loadAdminMentors();
    } else showToast(res.error || 'Error', 'error');
  });

  async function toggleMentorStatus(id) {
    const res = await fetch('../api/admin_mentors.php?action=toggle_mentor', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ id })
    }).then(r => r.json());
    if (res.success) { showToast(res.message); loadAdminMentors(); }
  }

  async function reassignMentor(request_id, mentor_id) {
    const res = await fetch('../api/admin_mentors.php?action=assign_mentor', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id, mentor_id: Number(mentor_id) })
    }).then(r => r.json());
    if (res.success) showToast(res.message);
  }

  async function forceStatus(request_id, status) {
    const res = await fetch('../api/admin_mentors.php?action=update_request_status', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id, status })
    }).then(r => r.json());
    if (res.success) { showToast(res.message); loadAdminMentors(); }
  }

  loadAdminMentors();
</script>
