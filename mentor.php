<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_guard.php';
$sessionUser = requireAdminAuth();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Mentor Portal — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }</style>
</head>
<body class="bg-[#F4F8F6] text-slate-900 min-h-screen flex flex-col">
  <header class="bg-[#0F3D2E] text-white h-16 px-4 sm:px-8 flex items-center justify-between shadow">
    <div class="flex items-center gap-3">
      <span class="w-9 h-9 rounded-xl bg-white text-[#0F3D2E] font-extrabold text-sm flex items-center justify-center">PQ</span>
      <div>
        <div class="font-extrabold text-base leading-none">PYQLAB Mentor Portal</div>
        <div class="text-[11px] text-amber-300 mt-0.5"><?= htmlspecialchars((string) $sessionUser['full_name'], ENT_QUOTES, 'UTF-8') ?> • <?= htmlspecialchars((string) $sessionUser['role_name'], ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>
    <div class="flex items-center gap-2 text-xs font-bold">
      <a href="admin/mentors.php" class="px-3.5 py-2 rounded-xl bg-[#14533D] hover:bg-white/15">Admin Mentor Console</a>
      <a href="admin/logout.php" class="px-3.5 py-2 rounded-xl bg-red-600/80 hover:bg-red-600">Sign Out</a>
    </div>
  </header>

  <main class="max-w-6xl w-full mx-auto px-4 sm:px-8 py-8 space-y-6 flex-1">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold text-[#0F3D2E]">Assigned Student Mentorship Queue</h1>
        <p class="text-xs text-slate-500">Approve slots, add meeting links, log session notes, and update completion status.</p>
      </div>
      <select id="mpFilterStatus" onchange="renderMentorQueue()" class="border border-slate-200 rounded-xl px-3 py-2 text-xs font-bold bg-white">
        <option value="">All Statuses</option>
        <option value="Pending Approval">Pending Approval</option>
        <option value="Scheduled">Scheduled</option>
        <option value="Completed">Completed</option>
        <option value="Cancelled">Cancelled</option>
      </select>
    </div>

    <div id="mpQueue" class="space-y-4">
      <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-400">Loading assigned requests...</div>
    </div>
  </main>

  <!-- Live Mentor-Student Chat Modal -->
  <div id="mpChatModal" class="hidden fixed inset-0 z-50 bg-slate-900/50 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden">
      <div class="px-6 py-4 bg-[#0F3D2E] text-white flex items-center justify-between">
        <div>
          <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-300">Live Mentorship Chat</div>
          <h3 class="text-base font-extrabold" id="mpChatTitle">Chat with Student</h3>
        </div>
        <button type="button" onclick="closeMpChat()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold">&times;</button>
      </div>
      <div id="mpChatMessages" class="p-4 h-80 overflow-y-auto space-y-3 bg-[#F4F8F6] text-xs"></div>
      <form id="mpChatForm" class="p-3.5 border-t border-slate-200 bg-white flex gap-2">
        <input type="hidden" id="mpChatReqId">
        <input type="text" id="mpChatInput" required placeholder="Reply to student..." class="flex-1 border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-[#0F3D2E]">
        <button type="submit" class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-bold transition">Send</button>
      </form>
    </div>
  </div>

  <script src="assets/js/api.js"></script>
  <script>
    let mpRequests = [];
    let mpChatTimer = null;

    async function loadMentorQueue() {
      const res = await fetch('api/mentor_requests.php?action=mentor_requests').then(r => r.json());
      mpRequests = res.requests || [];
      renderMentorQueue();
    }

    function renderMentorQueue() {
      const st = document.getElementById('mpFilterStatus').value;
      const rows = mpRequests.filter(r => !st || r.status === st);
      document.getElementById('mpQueue').innerHTML = rows.map(r => `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-3">
          <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-bold">${escapeHtml(r.status)}</span>
                <span class="font-extrabold text-[#0F3D2E] text-sm">${escapeHtml(r.student_name)}</span>
                <span class="text-xs text-slate-500">(${escapeHtml(r.student_email)}) • ${escapeHtml(r.target_exam)} • ${escapeHtml(r.session_type)}</span>
              </div>
              <div class="text-xs text-slate-600 mt-1"><strong>Mentor:</strong> ${escapeHtml(r.mentor_name)} • <strong>Preferred Slot:</strong> ${escapeHtml(r.preferred_slot)}</div>
            </div>
            <div class="flex items-center gap-2">
              <button type="button" onclick="openMpChat(${r.id}, '${escapeHtml(r.student_name)}')" class="px-3 py-1.5 rounded-lg bg-[#0F3D2E] hover:bg-[#14533D] text-white text-xs font-bold transition">Chat with Student</button>
              <span class="text-xs font-mono text-slate-400">Req #${r.id}</span>
            </div>
          </div>

          <p class="text-xs text-slate-800 bg-[#F4F8F6] p-3 rounded-xl border border-slate-200">${escapeHtml(r.topic_summary)}</p>
          ${r.attempt_test_title ? `<div class="text-xs font-semibold text-emerald-700">Attached Attempt: ${escapeHtml(r.attempt_test_title)} (Score: ${r.attempt_score}, Acc: ${r.attempt_accuracy}%)</div>` : ''}

          <div class="grid sm:grid-cols-4 gap-2.5 text-xs pt-2 border-t border-slate-100">
            <select id="mpSt_${r.id}" class="border border-slate-200 rounded-lg p-2 bg-white font-semibold">
              ${['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'].map(s => `<option value="${s}" ${r.status === s ? 'selected' : ''}>${s}</option>`).join('')}
            </select>
            <input id="mpSlot_${r.id}" value="${escapeHtml(r.preferred_slot)}" placeholder="Confirmed Slot" class="border border-slate-200 rounded-lg p-2">
            <input id="mpLink_${r.id}" value="${escapeHtml(r.meeting_link || '')}" placeholder="Meeting / Call Link" class="border border-slate-200 rounded-lg p-2">
            <button type="button" onclick="saveMentorUpdate(${r.id})" class="py-2 px-4 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white font-bold">Save &amp; Sync</button>
          </div>
          <textarea id="mpNotes_${r.id}" rows="2" placeholder="Mentor session notes & action items (visible to student & admin)..." class="w-full border border-slate-200 rounded-lg p-2 text-xs">${escapeHtml(r.mentor_notes || '')}</textarea>
        </div>
      `).join('') || '<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No mentorship requests found.</div>';
    }

    async function saveMentorUpdate(reqId) {
      const res = await fetch('api/mentor_requests.php?action=mentor_update_request', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({
          request_id: reqId,
          status: document.getElementById(`mpSt_${reqId}`).value,
          preferred_slot: document.getElementById(`mpSlot_${reqId}`).value,
          meeting_link: document.getElementById(`mpLink_${reqId}`).value,
          mentor_notes: document.getElementById(`mpNotes_${reqId}`).value,
        })
      }).then(r => r.json());
      if (res.success) { showToast(res.message); loadMentorQueue(); }
      else showToast(res.error || 'Update failed', 'error');
    }

    async function openMpChat(reqId, studentName) {
      document.getElementById('mpChatReqId').value = String(reqId);
      document.getElementById('mpChatTitle').textContent = `${studentName} (Req #${reqId})`;
      document.getElementById('mpChatModal').classList.remove('hidden');
      await loadMpChat(reqId);
      if (mpChatTimer) clearInterval(mpChatTimer);
      mpChatTimer = setInterval(() => loadMpChat(reqId, false), 5000);
    }

    function closeMpChat() {
      document.getElementById('mpChatModal').classList.add('hidden');
      if (mpChatTimer) { clearInterval(mpChatTimer); mpChatTimer = null; }
    }

    async function loadMpChat(reqId, scrollBottom = true) {
      const res = await fetch(`api/mentor_requests.php?action=get_messages&request_id=${reqId}`).then(r => r.json());
      const box = document.getElementById('mpChatMessages');
      box.innerHTML = (res.messages || []).map(m => {
        const isMe = m.sender_role !== 'STUDENT';
        return `
          <div class="flex ${isMe ? 'justify-end' : 'justify-start'}">
            <div class="max-w-[82%] p-3 rounded-2xl ${isMe ? 'bg-[#0F3D2E] text-white rounded-br-xs' : 'bg-white border border-slate-200 text-slate-800 rounded-bl-xs'}">
              <div class="text-[10px] font-bold opacity-75 mb-1">${escapeHtml(m.sender_name)} (${escapeHtml(m.sender_role)}) • ${escapeHtml(m.created_at)}</div>
              <div class="whitespace-pre-line leading-relaxed">${escapeHtml(m.message_text)}</div>
            </div>
          </div>
        `;
      }).join('') || '<div class="text-slate-400 text-center py-8">No messages yet.</div>';
      if (scrollBottom) box.scrollTop = box.scrollHeight;
    }

    document.getElementById('mpChatForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const reqId = Number(document.getElementById('mpChatReqId').value);
      const txt = document.getElementById('mpChatInput').value.trim();
      if (!txt) return;
      await fetch('api/mentor_requests.php?action=add_message', {
        method: 'POST', headers: { 'Content-Type': 'application/json' }, body: JSON.stringify({ request_id: reqId, message_text: txt })
      });
      document.getElementById('mpChatInput').value = '';
      await loadMpChat(reqId);
    });

    loadMentorQueue();
  </script>
</body>
</html>
