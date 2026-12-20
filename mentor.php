<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth_guard.php';
$sessionUser = requireAdminAuth();
$mentorCsrf = pyqlab_csrf_token();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <meta name="csrf-token" content="<?= htmlspecialchars($mentorCsrf, ENT_QUOTES, 'UTF-8') ?>">
  <title>Mentor Portal — PYQLAB</title>
  <link rel="icon" type="image/png" href="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <link rel="apple-touch-icon" href="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }</style>
</head>
<body class="bg-[#F4F8F6] text-slate-900 min-h-screen flex flex-col">
  <header class="bg-[#0F3D2E] text-white h-16 px-4 sm:px-8 flex items-center justify-between shadow-md sticky top-0 z-30">
    <div class="flex items-center gap-3">
      <a href="<?= htmlspecialchars(BASE_URL . '/index.php', ENT_QUOTES, 'UTF-8') ?>" class="shrink-0">
        <img src="<?= htmlspecialchars(BASE_URL . '/assets/images/logo.png', ENT_QUOTES, 'UTF-8') ?>" alt="PYQ Lab Logo" class="w-9 h-9 rounded-xl bg-white p-1 object-contain">
      </a>
      <div>
        <div class="font-extrabold text-base leading-none">PYQLAB Mentor Portal</div>
        <div class="text-[11px] text-amber-300 mt-0.5">
          <?= htmlspecialchars((string) $sessionUser['full_name'], ENT_QUOTES, 'UTF-8') ?> &bull; <?= htmlspecialchars((string) $sessionUser['role_name'], ENT_QUOTES, 'UTF-8') ?>
        </div>
      </div>
    </div>
    <div class="flex items-center gap-2 text-xs font-bold">
      <?php
        $notifBarTheme = 'dark';
        include __DIR__ . '/includes/notification_bar.php';
      ?>
      <a href="admin/mentors.php" class="px-3.5 py-2 rounded-xl bg-[#14533D] hover:bg-white/15 transition">Admin Mentor Console</a>
      <a href="admin/logout.php" class="px-3.5 py-2 rounded-xl bg-red-600/85 hover:bg-red-600 transition">Sign Out</a>
    </div>
  </header>

  <main class="max-w-6xl w-full mx-auto px-4 sm:px-8 py-8 space-y-6 flex-1">
    <div class="flex flex-wrap items-center justify-between gap-4">
      <div>
        <h1 class="text-2xl font-extrabold text-[#0F3D2E] tracking-tight">Assigned Student Mentorship Queue</h1>
        <p class="text-xs text-slate-500 mt-0.5">Approve slots, add meeting links, log session notes, and connect via live chat.</p>
      </div>
    </div>

    <!-- KPI Summary Strip -->
    <section class="grid grid-cols-2 lg:grid-cols-4 gap-4">
      <div class="bg-white rounded-2xl border border-amber-200/80 p-4 shadow-xs">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-amber-700">Pending Approval</div>
        <div id="kpiPending" class="text-2xl font-black text-amber-600 mt-1">0</div>
      </div>
      <div class="bg-white rounded-2xl border border-blue-200/80 p-4 shadow-xs">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-blue-700">Scheduled</div>
        <div id="kpiScheduled" class="text-2xl font-black text-blue-700 mt-1">0</div>
      </div>
      <div class="bg-white rounded-2xl border border-emerald-200/80 p-4 shadow-xs">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-emerald-700">Completed</div>
        <div id="kpiCompleted" class="text-2xl font-black text-emerald-700 mt-1">0</div>
      </div>
      <div class="bg-white rounded-2xl border border-rose-200/80 p-4 shadow-xs">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-rose-700">Cancelled</div>
        <div id="kpiCancelled" class="text-2xl font-black text-rose-600 mt-1">0</div>
      </div>
    </section>

    <!-- Clickable Status Filter Pills -->
    <div id="mpFilterPills" class="flex flex-wrap items-center gap-2 text-xs font-extrabold"></div>

    <!-- Request Cards Queue -->
    <div id="mpQueue" class="space-y-5">
      <div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-400">Loading assigned requests...</div>
    </div>
  </main>

  <!-- Live Mentor-Student Chat Modal -->
  <div id="mpChatModal" class="hidden fixed inset-0 z-50 bg-slate-900/55 backdrop-blur-xs flex items-center justify-center p-4">
    <div class="bg-white rounded-2xl max-w-lg w-full shadow-2xl border border-slate-200 overflow-hidden flex flex-col">
      <div class="px-5 py-4 bg-[#0F3D2E] text-white flex items-center justify-between gap-3">
        <div class="min-w-0">
          <div class="flex items-center gap-2">
            <span class="text-[10px] font-bold uppercase tracking-wider text-emerald-300">Live Mentorship Chat</span>
            <span id="mpConnectingIndicator" class="hidden inline-flex items-center gap-1 px-2 py-0.5 rounded-full bg-amber-400/20 border border-amber-300/40 text-amber-200 text-[10px] font-extrabold animate-pulse">
              ● Connecting...
            </span>
          </div>
          <h3 class="text-base font-extrabold truncate mt-0.5" id="mpChatTitle">Chat with Student</h3>
        </div>
        <button type="button" onclick="closeMpChat()" class="w-8 h-8 rounded-lg bg-white/10 hover:bg-white/20 text-white font-bold shrink-0">&times;</button>
      </div>

      <!-- Read-Only Banner for Completed Sessions -->
      <div id="mpChatClosedBanner" class="hidden px-4 py-2.5 bg-emerald-50 border-b border-emerald-200 text-emerald-900 text-xs font-bold text-center">
        ✓ Session completed — chat is now read-only
      </div>

      <div id="mpChatMessages" class="p-4 h-80 overflow-y-auto space-y-3 bg-[#F4F8F6] text-xs"></div>

      <form id="mpChatForm" class="p-3.5 border-t border-slate-200 bg-white flex flex-wrap sm:flex-nowrap items-center gap-2">
        <input type="hidden" id="mpChatReqId">
        <input type="text" id="mpChatInput" required placeholder="Reply to student..."
               class="flex-1 min-w-[160px] border border-slate-200 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-[#0F3D2E] disabled:bg-slate-100 disabled:cursor-not-allowed">
        <button type="button" id="mpConnectingBtn" onclick="triggerConnecting()"
                class="px-3.5 py-2.5 rounded-xl bg-emerald-700 hover:bg-emerald-800 disabled:bg-slate-300 disabled:cursor-not-allowed text-white text-xs font-extrabold transition shrink-0">
          ⚡ Connecting
        </button>
        <button type="submit" id="mpChatSendBtn"
                class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 disabled:bg-slate-300 disabled:cursor-not-allowed text-white text-xs font-extrabold transition shrink-0">
          Send
        </button>
      </form>
    </div>
  </div>

  <script src="assets/js/api.js"></script>
  <script>
    const MENTOR_CSRF = document.querySelector('meta[name="csrf-token"]')?.content || '';
    let mpRequests = [];
    let mpActiveStatus = '';
    let mpChatTimer = null;
    let mpChatState = { reqId: 0, status: '', meetingLink: '', connStatus: 'idle' };

    const STATUS_BADGE_MAP = {
      'Pending Approval': 'bg-amber-100 text-amber-800 border border-amber-200',
      'Scheduled': 'bg-blue-100 text-blue-800 border border-blue-200',
      'Completed': 'bg-emerald-100 text-emerald-800 border border-emerald-200',
      'Cancelled': 'bg-rose-100 text-rose-700 border border-rose-200',
    };

    async function loadMentorQueue() {
      const res = await fetch('api/mentor_requests.php?action=mentor_requests', { credentials: 'same-origin' }).then(r => r.json());
      mpRequests = res.requests || [];
      renderSummaryAndPills();
      renderMentorQueue();
    }

    function renderSummaryAndPills() {
      const counts = { 'Pending Approval': 0, 'Scheduled': 0, 'Completed': 0, 'Cancelled': 0 };
      mpRequests.forEach(r => { if (counts[r.status] !== undefined) counts[r.status]++; });

      document.getElementById('kpiPending').textContent = String(counts['Pending Approval']);
      document.getElementById('kpiScheduled').textContent = String(counts['Scheduled']);
      document.getElementById('kpiCompleted').textContent = String(counts['Completed']);
      document.getElementById('kpiCancelled').textContent = String(counts['Cancelled']);

      const pills = [
        { val: '', label: `All (${mpRequests.length})` },
        { val: 'Pending Approval', label: `Pending Approval (${counts['Pending Approval']})` },
        { val: 'Scheduled', label: `Scheduled (${counts['Scheduled']})` },
        { val: 'Completed', label: `Completed (${counts['Completed']})` },
        { val: 'Cancelled', label: `Cancelled (${counts['Cancelled']})` },
      ];
      document.getElementById('mpFilterPills').innerHTML = pills.map(p => {
        const active = mpActiveStatus === p.val;
        return `<button type="button" onclick="setStatusFilter('${p.val}')"
                  class="px-3.5 py-2 rounded-xl border transition ${active ? 'bg-[#0F3D2E] border-[#0F3D2E] text-white shadow-xs' : 'bg-white border-slate-200 text-slate-700 hover:bg-slate-50'}">
                  ${escapeHtml(p.label)}
                </button>`;
      }).join('');
    }

    function setStatusFilter(val) {
      mpActiveStatus = val;
      renderSummaryAndPills();
      renderMentorQueue();
    }

    function renderMentorQueue() {
      const rows = mpRequests.filter(r => !mpActiveStatus || r.status === mpActiveStatus);
      document.getElementById('mpQueue').innerHTML = rows.map(r => {
        const badgeCls = STATUS_BADGE_MAP[r.status] || 'bg-slate-100 text-slate-700 border border-slate-200';
        const isCompleted = r.status === 'Completed';
        const chatBtnLabel = isCompleted ? 'View Chat (Closed)' : 'Chat with Student';
        const chatBtnCls = isCompleted
          ? 'bg-slate-100 hover:bg-slate-200 text-slate-700 border border-slate-200'
          : 'bg-[#0F3D2E] hover:bg-[#14533D] text-white';

        return `
        <article class="bg-white rounded-2xl border border-slate-200 shadow-xs overflow-hidden">
          <!-- 1. Student Request Header -->
          <div class="p-5 border-b border-slate-100 bg-slate-50/50 flex flex-wrap items-start justify-between gap-3">
            <div class="space-y-1.5">
              <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-extrabold ${badgeCls}">${escapeHtml(r.status)}</span>
                <span class="font-extrabold text-[#0F3D2E] text-base">${escapeHtml(r.student_name)}</span>
                <span class="text-xs text-slate-500">${escapeHtml(r.student_email)}</span>
              </div>
              <div class="flex flex-wrap items-center gap-2 text-xs text-slate-600">
                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 font-bold">${escapeHtml(r.target_exam)}</span>
                <span class="px-2 py-0.5 rounded-md bg-white border border-slate-200 font-semibold">${escapeHtml(r.session_type)}</span>
                <span><strong>Mentor:</strong> ${escapeHtml(r.mentor_name)}</span>
                <span class="font-mono text-slate-400">Req #${r.id}</span>
              </div>
            </div>
            <div class="flex items-center gap-2 shrink-0">
              <button type="button" onclick="openMpChat(${r.id}, '${escapeHtml(r.student_name)}')"
                      class="px-3.5 py-2 rounded-xl text-xs font-extrabold transition ${chatBtnCls}">
                ${chatBtnLabel}
              </button>
            </div>
          </div>

          <div class="p-5 space-y-4">
            <!-- Student Query Callout -->
            <div class="rounded-xl bg-[#F4F8F6] border-l-4 border-[#0F3D2E] p-3.5 text-xs text-slate-800 leading-relaxed">
              <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400 mb-1">Student Query / Topic</div>
              ${escapeHtml(r.topic_summary)}
            </div>
            ${r.attempt_test_title ? `<div class="text-xs font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 rounded-xl px-3.5 py-2">Attached Attempt: ${escapeHtml(r.attempt_test_title)} (Score: ${r.attempt_score}, Accuracy: ${r.attempt_accuracy}%)</div>` : ''}

            <!-- 2. Mentor Action Form -->
            <div class="space-y-3 pt-2 border-t border-slate-100 text-xs">
              <div class="grid grid-cols-1 md:grid-cols-3 gap-3">
                <div>
                  <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Session Status</label>
                  <select id="mpSt_${r.id}" class="w-full border border-slate-200 rounded-xl px-3 py-2.5 bg-white font-bold outline-none focus:border-[#0F3D2E]">
                    ${['Pending Approval', 'Scheduled', 'Completed', 'Cancelled'].map(s => `<option value="${s}" ${r.status === s ? 'selected' : ''}>${s}</option>`).join('')}
                  </select>
                </div>
                <div>
                  <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Confirmed Slot</label>
                  <input id="mpSlot_${r.id}" value="${escapeHtml(r.preferred_slot)}" placeholder="Confirmed Date & Time Slot"
                         class="w-full border border-slate-200 rounded-xl px-3 py-2.5 font-semibold outline-none focus:border-[#0F3D2E]">
                </div>
                <div>
                  <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Meeting / Call Link</label>
                  <input id="mpLink_${r.id}" value="${escapeHtml(r.meeting_link || '')}" placeholder="https://meet.google.com/..."
                         class="w-full border border-slate-200 rounded-xl px-3 py-2.5 font-semibold outline-none focus:border-[#0F3D2E]">
                </div>
              </div>

              <div>
                <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Mentor Session Notes &amp; Action Items</label>
                <div class="flex flex-col sm:flex-row gap-2.5 items-stretch sm:items-end">
                  <textarea id="mpNotes_${r.id}" rows="2" placeholder="Mentor session notes & action items (visible to student & admin)..."
                            class="flex-1 border border-slate-200 rounded-xl px-3 py-2 text-xs outline-none focus:border-[#0F3D2E]">${escapeHtml(r.mentor_notes || '')}</textarea>
                  <button type="button" onclick="saveMentorUpdate(${r.id})"
                          class="py-2.5 px-5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shrink-0 shadow-xs transition">
                    Save &amp; Sync
                  </button>
                </div>
              </div>
            </div>
          </div>
        </article>`;
      }).join('') || '<div class="bg-white rounded-2xl border border-slate-200 p-8 text-center text-xs text-slate-500">No mentorship requests found for this filter.</div>';
    }

    async function saveMentorUpdate(reqId) {
      const res = await fetch('api/mentor_requests.php?action=mentor_update_request', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': MENTOR_CSRF },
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

    function syncChatUiState() {
      const isCompleted = mpChatState.status === 'Completed';
      document.getElementById('mpChatClosedBanner').classList.toggle('hidden', !isCompleted);
      document.getElementById('mpChatInput').disabled = isCompleted;
      document.getElementById('mpChatSendBtn').disabled = isCompleted;
      document.getElementById('mpConnectingBtn').disabled = isCompleted;
      document.getElementById('mpConnectingIndicator').classList.toggle('hidden', isCompleted || mpChatState.connStatus !== 'connecting');
    }

    async function openMpChat(reqId, studentName) {
      mpChatState.reqId = reqId;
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
      const res = await fetch(`api/mentor_requests.php?action=get_messages&request_id=${reqId}`, { credentials: 'same-origin' }).then(r => r.json());
      if (!res.success) return;

      mpChatState.status = res.request_status || '';
      mpChatState.connStatus = res.chat_connection_status || 'idle';
      mpChatState.meetingLink = res.meeting_link || '';
      syncChatUiState();

      const box = document.getElementById('mpChatMessages');
      box.innerHTML = (res.messages || []).map(m => {
        if (m.message_type === 'system_connecting') {
          const joinBtn = mpChatState.meetingLink
            ? `<a href="${escapeHtml(mpChatState.meetingLink)}" target="_blank" rel="noopener" class="inline-block mt-1.5 px-3 py-1 rounded-lg bg-[#0F3D2E] hover:bg-emerald-900 text-white text-[11px] font-extrabold">Join Session &nearr;</a>`
            : '';
          return `
            <div class="flex justify-center">
              <div class="max-w-[90%] px-4 py-2.5 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-center shadow-2xs">
                <div class="font-bold">⚡ ${escapeHtml(m.message_text)}</div>
                <div class="text-[10px] text-amber-700 mt-0.5">${escapeHtml(m.created_at)}</div>
                ${joinBtn}
              </div>
            </div>`;
        }
        const isMe = m.sender_role !== 'STUDENT';
        return `
          <div class="flex ${isMe ? 'justify-end' : 'justify-start'}">
            <div class="max-w-[82%] p-3 rounded-2xl ${isMe ? 'bg-[#0F3D2E] text-white rounded-br-xs' : 'bg-white border border-slate-200 text-slate-800 rounded-bl-xs'}">
              <div class="text-[10px] font-bold opacity-75 mb-1">${escapeHtml(m.sender_name)} (${escapeHtml(m.sender_role)}) &bull; ${escapeHtml(m.created_at)}</div>
              <div class="whitespace-pre-line leading-relaxed">${escapeHtml(m.message_text)}</div>
            </div>
          </div>`;
      }).join('') || '<div class="text-slate-400 text-center py-8">No messages yet.</div>';
      if (scrollBottom) box.scrollTop = box.scrollHeight;
    }

    async function triggerConnecting() {
      const reqId = Number(document.getElementById('mpChatReqId').value);
      if (!reqId || mpChatState.status === 'Completed') return;
      const res = await fetch('ajax_mentor_connecting.php', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': MENTOR_CSRF },
        body: JSON.stringify({ request_id: reqId, action: 'connecting', csrf_token: MENTOR_CSRF })
      }).then(r => r.json());
      if (!res.success) {
        showToast(res.error || 'Could not update connection status', 'error');
        return;
      }
      await loadMpChat(reqId);
    }

    document.getElementById('mpChatForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      if (mpChatState.status === 'Completed') return;
      const reqId = Number(document.getElementById('mpChatReqId').value);
      const txt = document.getElementById('mpChatInput').value.trim();
      if (!txt) return;
      const res = await fetch('api/mentor_requests.php?action=add_message', {
        method: 'POST',
        credentials: 'same-origin',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': MENTOR_CSRF },
        body: JSON.stringify({ request_id: reqId, message_text: txt })
      }).then(r => r.json());
      if (!res.success) {
        showToast(res.error || 'Failed to send message', 'error');
        return;
      }
      document.getElementById('mpChatInput').value = '';
      await loadMpChat(reqId);
    });

    loadMentorQueue();
  </script>
</body>
</html>
