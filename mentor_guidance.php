<?php
declare(strict_types=1);

$pageTitle = 'Mentor Guidance — PYQLAB';
$pageBreadcrumb = 'Mentor Guidance';
$pageHeading = '1:1 Mentor Guidance & Session History';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';

// Load student's recent test attempts so they can attach one to a Connect Mentor request
$attStmt = $pdo->prepare(
    'SELECT ta.id, ta.score, ta.accuracy_pct, t.title AS test_title, e.code AS exam_code
     FROM test_attempts ta
     JOIN tests t ON t.id = ta.test_id
     JOIN exams e ON e.id = t.exam_id
     WHERE ta.user_id = ?
     ORDER BY ta.id DESC LIMIT 12'
);
$attStmt->execute([$userId]);
$recentAttempts = $attStmt->fetchAll();
?>

<!-- Hero Strip -->
<section class="bg-gradient-to-r from-[#0F3D2E] to-[#14533D] text-white rounded-3xl p-6 shadow-md flex flex-wrap items-center justify-between gap-4">
  <div class="space-y-1">
    <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-300">1:1 Strategy &amp; PYQ Mentorship</span>
    <h2 class="text-xl sm:text-2xl font-extrabold">Connect with Top Rankers &amp; Subject Mentors</h2>
    <p class="text-xs sm:text-sm text-emerald-100/85">Book timed strategy calls, review your recent CBT test attempts, and track mentor action items.</p>
  </div>
  <div class="flex flex-wrap gap-2">
    <a href="#requestsSection" class="px-4 py-2.5 rounded-xl bg-white/10 hover:bg-white/20 text-white text-xs font-bold transition">
      My Sessions &amp; History
    </a>
    <button type="button" onclick="openConnectModal(0)" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow transition">
      + Connect Mentor
    </button>
  </div>
</section>

<!-- Mentor Directory & Filters -->
<section class="space-y-4">
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs">
    <input type="text" id="mSearch" oninput="renderMentors()" placeholder="Search mentor name or expertise..." class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] focus:bg-white outline-none">
    <select id="mFilterExam" onchange="renderMentors()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] font-semibold">
      <option value="">All Exams</option>
      <option value="UPSC">UPSC</option>
      <option value="UPPSC">UPPSC</option>
      <option value="BPSC">BPSC</option>
      <option value="UGC NET">UGC NET</option>
    </select>
    <select id="mFilterDomain" onchange="renderMentors()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] font-semibold">
      <option value="">All Domains</option>
      <option value="Prelims Strategy">Prelims Strategy</option>
      <option value="Answer Writing">Answer Writing</option>
      <option value="Optional/Humanities">Optional / Humanities</option>
      <option value="Interview/DAF">Interview / DAF</option>
    </select>
    <select id="mFilterSlot" onchange="renderMentors()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] font-semibold">
      <option value="">All Availability</option>
      <option value="Available">Available</option>
      <option value="Limited Slots">Limited Slots</option>
      <option value="Busy">Busy</option>
    </select>
  </div>

  <div id="mentorsGrid" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="col-span-full bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-400">Loading mentors...</div>
  </div>
</section>

<!-- Mentorship History & Active Connections -->
<section id="requestsSection" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5">
  <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-200 pb-4">
    <div>
      <h2 class="text-lg font-extrabold text-[#0F3D2E]">My Mentorship Connections &amp; History</h2>
      <p class="text-xs text-slate-500">Manage upcoming slots, exchange follow-up notes, or rate completed sessions.</p>
    </div>
    <div class="flex gap-2 text-xs">
      <button type="button" onclick="setReqTab('active')" id="tabReqActive" class="px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold">
        Active &amp; Pending (<span id="cntActiveReq">0</span>)
      </button>
      <button type="button" onclick="setReqTab('history')" id="tabReqHistory" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold">
        Session History (<span id="cntHistoryReq">0</span>)
      </button>
    </div>
  </div>

  <div id="requestsList" class="space-y-4"></div>
</section>

<!-- Connect Mentor Modal -->
<div id="connectMentorModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
      <div>
        <span class="text-[11px] font-extrabold uppercase tracking-wider text-[#F97316]">Connect Mentor</span>
        <h3 class="text-lg font-extrabold text-[#0F3D2E]" id="cmTitle">Book 1:1 Mentorship Session</h3>
      </div>
      <button type="button" onclick="document.getElementById('connectMentorModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-slate-600 font-bold">&times;</button>
    </div>
    <form id="connectMentorForm" class="p-6 space-y-3.5 text-sm">
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Select Mentor</label>
        <select id="cmMentorId" required class="w-full border border-slate-200 rounded-xl p-2.5 bg-white font-semibold"></select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Target Exam</label>
          <select id="cmExam" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
            <option value="UPSC">UPSC</option>
            <option value="UPPSC">UPPSC</option>
            <option value="BPSC">BPSC</option>
            <option value="UGC NET">UGC NET</option>
          </select>
        </div>
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Session Mode</label>
          <select id="cmMode" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
            <option value="1-on-1 Call/Video">1-on-1 Call / Video</option>
            <option value="PYQ & Attempt Review">PYQ &amp; Attempt Review</option>
            <option value="Study Plan / Doubt">Study Plan / Doubt</option>
          </select>
        </div>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Preferred Date</label>
          <input type="date" id="cmDate" required min="<?= date('Y-m-d') ?>" value="<?= date('Y-m-d', strtotime('+1 day')) ?>"
            class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
        </div>
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Preferred Time Slot</label>
          <select id="cmTime" required class="w-full border border-slate-200 rounded-xl p-2.5 bg-white">
            <option value="09:00 AM – 09:30 AM IST">09:00 AM – 09:30 AM IST</option>
            <option value="10:00 AM – 10:30 AM IST">10:00 AM – 10:30 AM IST</option>
            <option value="11:30 AM – 12:00 PM IST">11:30 AM – 12:00 PM IST</option>
            <option value="02:00 PM – 02:30 PM IST">02:00 PM – 02:30 PM IST</option>
            <option value="04:00 PM – 04:30 PM IST">04:00 PM – 04:30 PM IST</option>
            <option value="06:00 PM – 06:30 PM IST" selected>06:00 PM – 06:30 PM IST</option>
            <option value="07:30 PM – 08:00 PM IST">07:30 PM – 08:00 PM IST</option>
            <option value="09:00 PM – 09:30 PM IST">09:00 PM – 09:30 PM IST</option>
          </select>
        </div>
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Attach Attempt (Optional)</label>
        <select id="cmAttemptId" class="w-full border border-slate-200 rounded-xl p-2.5 bg-white text-xs">
          <option value="">None</option>
          <?php foreach ($recentAttempts as $ra): ?>
            <option value="<?= (int) $ra['id'] ?>">
              #<?= (int) $ra['id'] ?> • <?= htmlspecialchars($ra['exam_code'] . ' — ' . $ra['test_title'], ENT_QUOTES, 'UTF-8') ?> (<?= number_format((float) $ra['accuracy_pct'], 0) ?>%)
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Topic / Query</label>
        <textarea id="cmTopic" required rows="3" placeholder="Share your target year, weak areas, or specific PYQ doubts..." class="w-full border border-slate-200 rounded-xl p-2.5"></textarea>
      </div>
      <button type="submit" id="cmSubmitBtn" class="w-full py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-bold shadow transition">
        Send Connection Request
      </button>
    </form>
  </div>
</div>

<!-- Live Mentor Chat Modal -->
<div id="msgThreadModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-[#0F3D2E] text-white flex items-center justify-between">
      <div>
        <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-300">Live Mentorship Chat</div>
        <h3 class="text-base font-extrabold" id="mtTitle">Chat with Mentor</h3>
      </div>
      <button type="button" onclick="closeMsgThread()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold">&times;</button>
    </div>
    <div id="mtMessages" class="p-4 h-80 overflow-y-auto space-y-3 bg-[#F4F8F6] text-xs"></div>
    <form id="mtForm" class="p-3.5 border-t border-slate-200 bg-white flex gap-2">
      <input type="hidden" id="mtRequestId">
      <input type="text" id="mtInput" required placeholder="Type a message to your mentor..." class="flex-1 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-[#0F3D2E]">
      <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold transition">Send</button>
    </form>
  </div>
</div>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  let mentorsData = [];
  let requestsData = [];
  let activeReqTab = 'active';

  async function loadMentorshipPage() {
    const [mRes, rRes] = await Promise.all([
      fetch('api/mentor_requests.php?action=list_mentors').then(r => r.json()),
      fetch('api/mentor_requests.php?action=student_requests').then(r => r.json()),
    ]);
    mentorsData = mRes.mentors || [];
    requestsData = rRes.requests || [];

    const sel = document.getElementById('cmMentorId');
    if (sel) {
      sel.innerHTML = mentorsData.map(m => `<option value="${m.id}">${escapeHtml(m.full_name)} (${escapeHtml(m.exams_csv)})</option>`).join('');
    }
    renderMentors();
    renderRequests();
  }

  function renderMentors() {
    const q = (document.getElementById('mSearch')?.value || '').trim().toLowerCase();
    const ex = document.getElementById('mFilterExam')?.value || '';
    const dom = document.getElementById('mFilterDomain')?.value || '';
    const slot = document.getElementById('mFilterSlot')?.value || '';

    const filtered = mentorsData.filter(m => {
      if (q && !(`${m.full_name} ${m.title_bio} ${m.subjects_csv}`.toLowerCase().includes(q))) return false;
      if (ex && !m.exams_csv.toUpperCase().includes(ex.toUpperCase())) return false;
      if (dom && !m.subjects_csv.toLowerCase().includes(dom.toLowerCase())) return false;
      if (slot && m.slot_status !== slot) return false;
      return true;
    });

    document.getElementById('mentorsGrid').innerHTML = filtered.map(m => {
      const slotCls = m.slot_status === 'Available' ? 'bg-emerald-50 text-emerald-800 border-emerald-200'
        : m.slot_status === 'Limited Slots' ? 'bg-amber-50 text-amber-800 border-amber-200'
        : 'bg-rose-50 text-rose-700 border-rose-200';
      return `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs flex flex-col justify-between space-y-4">
          <div class="space-y-2.5">
            <div class="flex items-start justify-between gap-2">
              <span class="px-2.5 py-0.5 rounded-lg bg-[#0F3D2E] text-white text-[10px] font-extrabold uppercase">${escapeHtml(m.exams_csv)}</span>
              <span class="px-2 py-0.5 rounded-full border text-[10px] font-bold ${slotCls}">${escapeHtml(m.slot_status)}</span>
            </div>
            <div>
              <h3 class="font-extrabold text-[#0F3D2E] text-base">${escapeHtml(m.full_name)}</h3>
              <p class="text-xs text-slate-500 mt-0.5">${escapeHtml(m.title_bio)}</p>
            </div>
            <div class="text-[11px] text-slate-600 font-semibold">
              ★ ${m.rating} • ${m.sessions_completed}+ sessions • ${m.experience_years} yrs exp
            </div>
            <div class="flex flex-wrap gap-1">
              ${m.subjects_csv.split(',').map(s => `<span class="px-2 py-0.5 rounded bg-[#F4F8F6] text-slate-600 text-[10px] font-semibold">${escapeHtml(s.trim())}</span>`).join('')}
            </div>
          </div>
          <button type="button" onclick="openConnectModal(${m.id})"
            class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold shadow-xs transition">
            Connect Mentor
          </button>
        </div>
      `;
    }).join('') || '<div class="col-span-full bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No mentors match your filters.</div>';
  }

  function openConnectModal(mentorId) {
    if (mentorId > 0) document.getElementById('cmMentorId').value = String(mentorId);
    document.getElementById('connectMentorModal').classList.remove('hidden');
  }

  document.getElementById('connectMentorForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const btn = document.getElementById('cmSubmitBtn');
    btn.disabled = true;
    btn.textContent = 'Sending Request...';
    try {
      const res = await fetch('api/mentor_requests.php?action=create_request', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          mentor_id: Number(document.getElementById('cmMentorId').value),
          target_exam: document.getElementById('cmExam').value,
          session_type: document.getElementById('cmMode').value,
          preferred_slot: `${document.getElementById('cmDate').value} • ${document.getElementById('cmTime').value}`,
          attempt_id: document.getElementById('cmAttemptId').value || null,
          topic_summary: document.getElementById('cmTopic').value.trim(),
        })
      });
      const data = await res.json();
      if (!res.ok || !data.success) throw new Error(data.error || 'Failed to send request');
      document.getElementById('connectMentorModal').classList.add('hidden');
      e.target.reset();
      showToast(data.message || 'Mentorship request sent!');
      await loadMentorshipPage();
    } catch (err) {
      showToast(err.message, 'error');
    } finally {
      btn.disabled = false;
      btn.textContent = 'Send Connection Request';
    }
  });

  function setReqTab(tab) {
    activeReqTab = tab;
    document.getElementById('tabReqActive').className = tab === 'active'
      ? 'px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold'
      : 'px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold';
    document.getElementById('tabReqHistory').className = tab === 'history'
      ? 'px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold'
      : 'px-4 py-2 rounded-xl bg-slate-100 text-slate-700 font-bold';
    renderRequests();
  }

  function renderRequests() {
    const activeRows = requestsData.filter(r => ['Pending Approval', 'Scheduled'].includes(r.status));
    const historyRows = requestsData.filter(r => ['Completed', 'Cancelled'].includes(r.status));
    document.getElementById('cntActiveReq').textContent = String(activeRows.length);
    document.getElementById('cntHistoryReq').textContent = String(historyRows.length);

    const rows = activeReqTab === 'active' ? activeRows : historyRows;
    document.getElementById('requestsList').innerHTML = rows.map(r => {
      const badgeCls = r.status === 'Scheduled' ? 'bg-emerald-100 text-emerald-800'
        : r.status === 'Pending Approval' ? 'bg-amber-100 text-amber-800'
        : r.status === 'Completed' ? 'bg-sky-100 text-sky-800'
        : 'bg-slate-100 text-slate-600';
      return `
        <div class="border border-slate-200 rounded-2xl p-4 bg-[#F4F8F6] space-y-3">
          <div class="flex flex-wrap items-start justify-between gap-2">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${badgeCls}">${escapeHtml(r.status)}</span>
                <span class="text-xs font-extrabold text-[#0F3D2E]">${escapeHtml(r.mentor_name)}</span>
                <span class="text-xs text-slate-500">• ${escapeHtml(r.target_exam)} • ${escapeHtml(r.session_type)}</span>
              </div>
              <div class="text-xs text-slate-600 mt-1"><strong>Slot:</strong> ${escapeHtml(r.preferred_slot)}</div>
            </div>
            <div class="text-[11px] text-slate-400">Req #${r.id}</div>
          </div>

          <p class="text-xs text-slate-700 bg-white p-3 rounded-xl border border-slate-200">${escapeHtml(r.topic_summary)}</p>

          ${r.attempt_test_title ? `<div class="text-[11px] text-[#14533D] font-semibold">Attached Attempt: ${escapeHtml(r.attempt_test_title)} (Score: ${r.attempt_score}, Acc: ${r.attempt_accuracy}%)</div>` : ''}
          ${r.meeting_link ? `<div class="text-xs font-bold text-sky-700">Meeting Link: <a href="${escapeHtml(r.meeting_link)}" target="_blank" class="underline">${escapeHtml(r.meeting_link)}</a></div>` : ''}
          ${r.mentor_notes ? `<div class="text-xs bg-emerald-50 border border-emerald-200 text-emerald-900 p-3 rounded-xl"><strong>Mentor Notes:</strong> ${escapeHtml(r.mentor_notes)}</div>` : ''}
          ${r.student_rating ? `<div class="text-xs font-bold text-amber-700">Your Rating: ${'★'.repeat(Number(r.student_rating))} ${r.student_feedback ? '— ' + escapeHtml(r.student_feedback) : ''}</div>` : ''}

          <div class="flex flex-wrap gap-2 text-xs pt-1">
            <button type="button" onclick="openMsgThread(${r.id}, '${escapeHtml(r.mentor_name)}')" class="px-3.5 py-1.5 rounded-lg bg-[#0F3D2E] hover:bg-[#14533D] text-white font-bold transition">Chat with Mentor</button>
            ${['Pending Approval', 'Scheduled'].includes(r.status) ? `
              <button type="button" onclick="rescheduleReq(${r.id})" class="px-3 py-1.5 rounded-lg bg-white border border-slate-300 text-[#0F3D2E] font-bold hover:bg-slate-50">Reschedule</button>
              <button type="button" onclick="rateAndCompleteReq(${r.id})" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white font-bold hover:bg-emerald-700">Mark Completed &amp; Rate</button>
              <button type="button" onclick="cancelReq(${r.id})" class="px-3 py-1.5 rounded-lg bg-red-50 border border-red-200 text-red-700 font-bold hover:bg-red-100">Cancel</button>
            ` : ''}
          </div>
        </div>
      `;
    }).join('') || '<div class="text-xs text-slate-400 py-6 text-center">No mentorship sessions in this tab yet.</div>';
  }

  async function cancelReq(id) {
    if (!confirm('Cancel this mentorship request?')) return;
    const res = await fetch('api/mentor_requests.php?action=cancel_request', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id: id })
    }).then(r => r.json());
    if (res.success) { showToast(res.message); loadMentorshipPage(); }
    else showToast(res.error || 'Error', 'error');
  }

  async function rescheduleReq(id) {
    const slot = prompt('Enter your new preferred date & time slot (e.g. Friday, 5:00 PM IST):');
    if (!slot) return;
    const res = await fetch('api/mentor_requests.php?action=reschedule_request', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id: id, preferred_slot: slot })
    }).then(r => r.json());
    if (res.success) { showToast(res.message); loadMentorshipPage(); }
    else showToast(res.error || 'Error', 'error');
  }

  async function rateAndCompleteReq(id) {
    const rating = prompt('Rate this session from 1 to 5:', '5');
    if (!rating) return;
    const feedback = prompt('Optional feedback for your mentor:', '') || '';
    const res = await fetch('api/mentor_requests.php?action=rate_request', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id: id, rating: Number(rating), feedback })
    }).then(r => r.json());
    if (res.success) { showToast(res.message); loadMentorshipPage(); }
    else showToast(res.error || 'Error', 'error');
  }

  let chatPollTimer = null;

  async function openMsgThread(reqId, mentorName) {
    document.getElementById('mtRequestId').value = String(reqId);
    document.getElementById('mtTitle').textContent = `${mentorName} (Req #${reqId})`;
    document.getElementById('msgThreadModal').classList.remove('hidden');
    await loadMessages(reqId);
    if (chatPollTimer) clearInterval(chatPollTimer);
    chatPollTimer = setInterval(() => loadMessages(reqId, false), 5000);
  }

  function closeMsgThread() {
    document.getElementById('msgThreadModal').classList.add('hidden');
    if (chatPollTimer) { clearInterval(chatPollTimer); chatPollTimer = null; }
  }

  async function loadMessages(reqId, scrollBottom = true) {
    const res = await fetch(`api/mentor_requests.php?action=get_messages&request_id=${reqId}`).then(r => r.json());
    const box = document.getElementById('mtMessages');
    box.innerHTML = (res.messages || []).map(m => {
      const isMe = m.sender_role === 'STUDENT';
      return `
        <div class="flex ${isMe ? 'justify-end' : 'justify-start'}">
          <div class="max-w-[82%] p-3 rounded-2xl ${isMe ? 'bg-[#0F3D2E] text-white rounded-br-xs' : 'bg-white border border-slate-200 text-slate-800 rounded-bl-xs'}">
            <div class="text-[10px] font-bold opacity-75 mb-1">${escapeHtml(m.sender_name)} • ${escapeHtml(m.created_at)}</div>
            <div class="whitespace-pre-line leading-relaxed">${escapeHtml(m.message_text)}</div>
          </div>
        </div>
      `;
    }).join('') || '<div class="text-slate-400 text-center py-8">Start the conversation with your mentor!</div>';
    if (scrollBottom) box.scrollTop = box.scrollHeight;
  }

  document.getElementById('mtForm').addEventListener('submit', async (e) => {
    e.preventDefault();
    const reqId = Number(document.getElementById('mtRequestId').value);
    const txt = document.getElementById('mtInput').value.trim();
    if (!txt) return;
    await fetch('api/mentor_requests.php?action=add_message', {
      method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id: reqId, message_text: txt })
    });
    document.getElementById('mtInput').value = '';
    await loadMessages(reqId);
  });

  loadMentorshipPage();
</script>
