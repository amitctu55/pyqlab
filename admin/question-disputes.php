<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Question Disputes — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  async function loadDisputesPage() {
    const res = await adminFetch('reports');
    document.getElementById('pageRoot').innerHTML = `
      <h1 class="text-2xl font-extrabold text-navy mb-6">Student Question Dispute Queue</h1>
      <div class="space-y-3">
        ${res.reports.length ? res.reports.map(r => `
          <div class="bg-white p-4 rounded-xl border border-slate-200 flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
              <div class="flex items-center gap-2 text-xs">
                <span class="font-bold text-navy">Q#${r.question_id} • ${escapeHtml(r.exam_code)} ${r.exam_year}</span>
                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-semibold">${escapeHtml(r.reason)}</span>
                <span class="px-2 py-0.5 rounded bg-slate-100">${escapeHtml(r.status)}</span>
              </div>
              <div class="text-sm font-medium mt-1">${escapeHtml(r.question_en.slice(0, 120))}...</div>
              <div class="text-xs text-slate-500 mt-1">Reported by ${escapeHtml(r.student_name)}: ${escapeHtml(r.details || 'No details')}</div>
            </div>
            <div class="flex gap-2 shrink-0">
              <a href="pyq-question-bank.php" class="px-3 py-1.5 rounded bg-navy text-white text-xs font-bold">Edit in Bank</a>
              <button onclick="resolveDispute(${r.id}, 'resolved')" class="px-3 py-1.5 rounded bg-emerald-600 text-white text-xs font-bold">Resolve</button>
              <button onclick="resolveDispute(${r.id}, 'dismissed')" class="px-3 py-1.5 rounded bg-slate-200 text-slate-700 text-xs font-bold">Dismiss</button>
            </div>
          </div>
        `).join('') : '<div class="bg-white p-8 rounded-xl text-center text-slate-500">No question disputes reported yet.</div>'}
      </div>
    `;
  }
  async function resolveDispute(id, status) {
    await adminFetch('reports/resolve', { method: 'POST', body: { id, status } });
    showToast(`Report #${id} marked ${status}`);
    loadDisputesPage();
  }
  loadDisputesPage();
</script>
