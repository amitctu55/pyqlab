<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Dashboard — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  (async function loadDashboard() {
    const res = await adminFetch('dashboard');
    const m = res.metrics;
    document.getElementById('pageRoot').innerHTML = `
      <div class="flex flex-wrap items-center justify-between gap-4 mb-6">
        <h1 class="text-2xl font-extrabold text-navy">Super Admin Overview</h1>
        <div class="flex flex-wrap gap-2 text-xs">
          <a href="exam-studio.php?tab=questions" class="px-3.5 py-2 rounded-lg bg-navy text-white font-bold">+ Add PYQ / Bulk Import</a>
          <a href="payments-transactions.php" class="px-3.5 py-2 rounded-lg bg-saffron text-white font-bold">Payments Ledger</a>
          <a href="question-disputes.php" class="px-3.5 py-2 rounded-lg bg-white border border-slate-300 text-navy font-bold">Review Disputes (${m.open_disputes})</a>
        </div>
      </div>

      <div class="grid sm:grid-cols-2 lg:grid-cols-5 gap-4 mb-8">
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <div class="text-[11px] font-bold text-slate-500 uppercase">Total PYQs</div>
          <div class="text-3xl font-black text-navy mt-1">${m.total_pyqs}</div>
          <div class="text-xs text-emerald-700 mt-1">Published: ${m.published_pyqs} • Pending: ${m.pending_approvals}</div>
        </div>
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <div class="text-[11px] font-bold text-slate-500 uppercase">Published Tests</div>
          <div class="text-3xl font-black text-navy mt-1">${m.published_tests}</div>
          <div class="text-xs text-slate-500 mt-1">Attempts: ${m.total_attempts}</div>
        </div>
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <div class="text-[11px] font-bold text-slate-500 uppercase">Open Disputes</div>
          <div class="text-3xl font-black text-saffron mt-1">${m.open_disputes}</div>
          <div class="text-xs text-slate-500 mt-1">Students: ${m.total_students}</div>
        </div>
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <div class="text-[11px] font-bold text-slate-500 uppercase">Pass Subscribers</div>
          <div class="text-3xl font-black text-navy mt-1">${m.pass_subscribers}</div>
          <div class="text-xs text-emerald-700 mt-1">Active Passes</div>
        </div>
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <div class="text-[11px] font-bold text-slate-500 uppercase">Total Revenue</div>
          <div class="text-3xl font-black text-navy mt-1">₹${Number(m.total_revenue || 0).toFixed(0)}</div>
          <div class="text-xs text-slate-500 mt-1">Active Today: ${m.active_takers_today}</div>
        </div>
      </div>

      <div class="grid lg:grid-cols-2 gap-6">
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-4">PYQ Distribution by Exam Body</h3>
          <div class="space-y-3">
            ${res.exam_breakdown.map(e => `
              <div class="flex items-center justify-between text-sm border-b border-slate-100 pb-2">
                <span class="font-medium">${escapeHtml(e.name)} (${escapeHtml(e.code)})</span>
                <span class="px-2.5 py-0.5 rounded bg-emerald-50 font-bold text-navy">${e.question_count} PYQs</span>
              </div>
            `).join('')}
          </div>
        </div>
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-4">Recent Staff Activity Feed</h3>
          <div class="space-y-2 text-xs">
            ${res.recent_logs.map(l => `
              <div class="flex items-center justify-between py-1.5 border-b border-slate-100">
                <div><span class="font-bold text-navy">${escapeHtml(l.action)}</span> <span class="text-slate-500">by ${escapeHtml(l.full_name || 'System')}</span></div>
                <span class="text-slate-400">${escapeHtml(l.created_at)}</span>
              </div>
            `).join('')}
          </div>
        </div>
      </div>
    `;
  })();
</script>
