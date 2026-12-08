<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Result Analytics — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  (async function loadAnalyticsPage() {
    const res = await adminFetch('analytics');
    document.getElementById('pageRoot').innerHTML = `
      <h1 class="text-2xl font-extrabold text-navy mb-6">Result &amp; Accuracy Analytics</h1>
      <div class="bg-white p-5 rounded-xl border border-slate-200 mb-6">
        <h3 class="font-bold text-navy mb-3">Average Accuracy % &amp; Attempt Volume by Exam</h3>
        <canvas id="adminAnalyticsChart" height="90"></canvas>
      </div>
      <div class="grid lg:grid-cols-2 gap-6">
        <div class="bg-white p-5 rounded-xl border border-slate-200">
          <h3 class="font-bold text-navy mb-3">Recent Test Attempts</h3>
          <div class="space-y-2 text-xs">
            ${res.attempts.map(a => `
              <div class="flex justify-between py-2 border-b border-slate-100">
                <div><span class="font-semibold">${escapeHtml(a.student_name)}</span> • ${escapeHtml(a.test_title)}</div>
                <div class="font-bold text-navy">Score: ${a.score} | AIR #${a.air_rank || '-'} (${a.accuracy_pct}%)</div>
              </div>
            `).join('') || '<div class="text-slate-400">No completed attempts yet.</div>'}
          </div>
        </div>
        <div class="bg-white p-5 rounded-xl border border-slate-200">
          <h3 class="font-bold text-navy mb-3">Most-Missed PYQs (Lowest Accuracy)</h3>
          <div class="space-y-2 text-xs">
            ${res.hard_questions.map(h => `
              <div class="py-2 border-b border-slate-100">
                <div class="font-medium">${escapeHtml(h.snippet)}...</div>
                <div class="text-slate-500 mt-0.5">${escapeHtml(h.exam_code)} ${h.exam_year} • Correct: ${h.correct_responses}/${h.total_responses}</div>
              </div>
            `).join('') || '<div class="text-slate-400">Not enough attempt data yet.</div>'}
          </div>
        </div>
      </div>
    `;
    const ea = res.exam_accuracy || [];
    new Chart(document.getElementById('adminAnalyticsChart'), {
      type: 'bar',
      data: {
        labels: ea.map(x => x.exam_code),
        datasets: [
          { label: 'Avg Accuracy %', data: ea.map(x => Number(x.avg_accuracy)), backgroundColor: '#10B981' },
          { label: 'Attempt Volume', data: ea.map(x => Number(x.attempt_count)), backgroundColor: '#F97316' }
        ]
      }
    });
  })();
</script>
