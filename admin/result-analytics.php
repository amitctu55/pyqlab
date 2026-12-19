<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('analytics.view');
$pageTitle = 'Result Analytics — PYQLAB Admin';
$activeNav = 'result-analytics.php';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-navy">Result &amp; Accuracy Analytics</h1>
    <p class="mt-0.5 text-sm text-slate-600">Monitor aspirant performance, attempt volume, and genuinely low-accuracy PYQs.</p>
  </div>
  <button type="button" onclick="downloadAnalyticsCsv()" class="rounded-xl bg-navy px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-emerald-900">
    Download CSV
  </button>
</div>

<!-- Top KPI Summary Row -->
<div class="mb-5 grid grid-cols-2 gap-4 lg:grid-cols-4">
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Attempts</div>
    <div id="kpi-attempts" class="mt-1 text-2xl font-black text-navy">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Average Accuracy %</div>
    <div id="kpi-accuracy" class="mt-1 text-2xl font-black text-emerald-700">0%</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Active Students</div>
    <div id="kpi-students" class="mt-1 text-2xl font-black text-saffron">0</div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Top Performing Exam</div>
    <div id="kpi-top-exam" class="mt-1 truncate text-xl font-black text-navy">—</div>
  </div>
</div>

<!-- Global Filters -->
<div class="mb-6 rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
  <div class="grid grid-cols-1 items-end gap-3 md:grid-cols-12">
    <div class="md:col-span-3">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Exam</label>
      <select id="ana-exam" onchange="onExamFilterChange()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="0">All Exams</option>
      </select>
    </div>
    <div class="md:col-span-4">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Test Paper</label>
      <select id="ana-test" onchange="loadAnalytics()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="0">All Test Papers</option>
      </select>
    </div>
    <div class="md:col-span-2">
      <label class="mb-1 block text-[11px] font-bold uppercase text-slate-500">Date Range</label>
      <select id="ana-range" onchange="loadAnalytics()" class="w-full rounded-xl border border-slate-200 bg-white px-3 py-2 text-xs outline-none focus:border-navy">
        <option value="all">All Time</option>
        <option value="7d">Last 7 Days</option>
        <option value="30d">Last 30 Days</option>
        <option value="90d">Last 90 Days</option>
      </select>
    </div>
    <div class="md:col-span-3 flex items-center justify-between rounded-xl border border-slate-200 bg-slate-50 px-3 py-2">
      <label for="ana-hide-admin" class="cursor-pointer text-xs font-bold text-slate-700">Hide Admin Test Runs</label>
      <input id="ana-hide-admin" type="checkbox" onchange="loadAnalytics()" class="h-4 w-4 rounded border-slate-300 text-navy focus:ring-navy" />
    </div>
  </div>
</div>

<!-- Chart -->
<div class="mb-6 rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-sm">
  <div class="mb-3 flex flex-wrap items-center justify-between gap-2">
    <div>
      <h2 class="text-base font-extrabold text-navy">Average Accuracy % &amp; Attempt Volume by Exam</h2>
      <p class="text-xs text-slate-500">Dual-axis comparison of exam accuracy (%) and total submitted attempts.</p>
    </div>
  </div>
  <div class="h-64">
    <canvas id="adminAnalyticsChart"></canvas>
  </div>
</div>

<!-- Bottom Grid: Recent Test Attempts + Most-Missed PYQs -->
<div class="grid grid-cols-1 gap-6 xl:grid-cols-12">
  <!-- Recent Test Attempts (7 cols) -->
  <div class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm xl:col-span-7">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 px-5 py-4">
      <h2 class="text-base font-extrabold text-navy">Recent Test Attempts</h2>
      <select id="attempt-sort" onchange="renderAttemptsTable()" class="rounded-lg border border-slate-200 bg-slate-50 px-2.5 py-1 text-xs font-bold text-slate-600">
        <option value="newest">Sort: Newest</option>
        <option value="score_desc">Sort: Highest Score</option>
        <option value="acc_desc">Sort: Highest Accuracy</option>
      </select>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase text-slate-500">
          <tr>
            <th class="px-4 py-3">Student &amp; Role</th>
            <th class="px-4 py-3">Test Name</th>
            <th class="px-4 py-3">Score</th>
            <th class="px-4 py-3">AIR</th>
            <th class="px-4 py-3">Accuracy</th>
            <th class="px-4 py-3">Date/Time</th>
            <th class="px-4 py-3 text-right">Action</th>
          </tr>
        </thead>
        <tbody id="attempts-tbody" class="divide-y divide-slate-100"></tbody>
      </table>
    </div>
  </div>

  <!-- Most-Missed PYQs (5 cols) -->
  <div class="overflow-hidden rounded-2xl border border-emerald-950/10 bg-white shadow-sm xl:col-span-5">
    <div class="border-b border-slate-100 px-5 py-4">
      <h2 class="text-base font-extrabold text-navy">Most-Missed PYQs (&lt; 50% Accuracy)</h2>
      <p class="text-xs text-slate-500">Questions with genuinely low accuracy across student responses.</p>
    </div>
    <div id="hard-questions-list" class="divide-y divide-slate-100 p-4"></div>
  </div>
</div>

<!-- Scorecard Modal -->
<div id="scorecard-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-4 flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 class="text-lg font-extrabold text-navy">Attempt Scorecard</h3>
      <button type="button" onclick="closeScorecard()" class="rounded-lg p-1 text-slate-400 hover:bg-slate-100">&times;</button>
    </div>
    <div id="scorecard-body" class="space-y-3 text-xs"></div>
  </div>
</div>

<script>
let analyticsState = {
  attempts: [],
  hardQuestions: [],
  examAccuracy: [],
  exams: [],
  tests: [],
  chart: null,
  initializedFilters: false,
};

function onExamFilterChange() {
  populateTestDropdown();
  loadAnalytics();
}

function populateTestDropdown() {
  const examId = Number(document.getElementById('ana-exam').value || 0);
  const sel = document.getElementById('ana-test');
  const prev = sel.value;
  const list = examId > 0
    ? analyticsState.tests.filter(t => Number(t.exam_id) === examId)
    : analyticsState.tests;
  sel.innerHTML = '<option value="0">All Test Papers</option>' +
    list.map(t => `<option value="${t.id}">${escapeHtml(t.title)}</option>`).join('');
  if ([...sel.options].some(o => o.value === prev)) sel.value = prev;
  else sel.value = '0';
}

async function loadAnalytics() {
  const examId = document.getElementById('ana-exam').value || 0;
  const testId = document.getElementById('ana-test').value || 0;
  const range = document.getElementById('ana-range').value || 'all';
  const hideAdmin = document.getElementById('ana-hide-admin').checked ? 1 : 0;

  const qs = new URLSearchParams({ exam_id: examId, test_id: testId, date_range: range, hide_admin: hideAdmin });
  try {
    const res = await adminFetch('analytics', { query: qs.toString() });

    analyticsState.attempts = res.attempts || [];
    analyticsState.hardQuestions = res.hard_questions || [];
    analyticsState.examAccuracy = res.exam_accuracy || [];
    analyticsState.exams = res.exams || [];
    analyticsState.tests = res.tests || [];

    if (!analyticsState.initializedFilters) {
      const examSel = document.getElementById('ana-exam');
      examSel.innerHTML = '<option value="0">All Exams</option>' +
        analyticsState.exams.map(e => `<option value="${e.id}">${escapeHtml(e.code)} — ${escapeHtml(e.name)}</option>`).join('');
      populateTestDropdown();
      analyticsState.initializedFilters = true;
    }

    const k = res.kpis || {};
    document.getElementById('kpi-attempts').textContent = String(k.total_attempts ?? 0);
    document.getElementById('kpi-accuracy').textContent = `${k.avg_accuracy ?? 0}%`;
    document.getElementById('kpi-students').textContent = String(k.active_students ?? 0);
    document.getElementById('kpi-top-exam').textContent = k.top_exam || '—';

    renderChart();
    renderAttemptsTable();
    renderHardQuestions();
  } catch (err) {
    console.error('Failed to load analytics:', err);
    document.getElementById('attempts-tbody').innerHTML =
      `<tr><td colspan="7" class="px-4 py-10 text-center text-xs text-red-600 font-semibold">${escapeHtml(err.message || 'Failed to load analytics data.')}</td></tr>`;
  }
}

function renderChart() {
  const ea = analyticsState.examAccuracy;
  const ctx = document.getElementById('adminAnalyticsChart').getContext('2d');
  if (analyticsState.chart) analyticsState.chart.destroy();

  analyticsState.chart = new Chart(ctx, {
    data: {
      labels: ea.map(x => x.exam_code),
      datasets: [
        {
          type: 'bar',
          label: 'Attempt Volume',
          data: ea.map(x => Number(x.attempt_count)),
          backgroundColor: 'rgba(249, 115, 22, 0.85)',
          borderRadius: 6,
          yAxisID: 'y1',
        },
        {
          type: 'line',
          label: 'Avg Accuracy %',
          data: ea.map(x => Number(x.avg_accuracy)),
          borderColor: '#064E3B',
          backgroundColor: '#10B981',
          tension: 0.3,
          borderWidth: 2.5,
          pointRadius: 4,
          yAxisID: 'y',
        }
      ]
    },
    options: {
      responsive: true,
      maintainAspectRatio: false,
      interaction: { mode: 'index', intersect: false },
      scales: {
        y: { type: 'linear', position: 'left', min: 0, max: 100, title: { display: true, text: 'Accuracy %' } },
        y1: { type: 'linear', position: 'right', beginAtZero: true, grid: { drawOnChartArea: false }, title: { display: true, text: 'Attempts' } }
      }
    }
  });
}

function renderAttemptsTable() {
  const tbody = document.getElementById('attempts-tbody');
  const sortMode = document.getElementById('attempt-sort').value;
  const rows = [...analyticsState.attempts];

  rows.sort((a, b) => {
    if (sortMode === 'score_desc') return Number(b.score) - Number(a.score);
    if (sortMode === 'acc_desc') return Number(b.accuracy_pct) - Number(a.accuracy_pct);
    return Number(b.id) - Number(a.id);
  });

  if (!rows.length) {
    tbody.innerHTML = '<tr><td colspan="7" class="px-4 py-10 text-center text-xs text-slate-400">No completed test attempts match your filters.</td></tr>';
    return;
  }

  tbody.innerHTML = rows.map(a => {
    const acc = Number(a.accuracy_pct || 0);
    const accCls = acc >= 70 ? 'bg-emerald-50 text-emerald-700' : (acc >= 45 ? 'bg-amber-50 text-amber-800' : 'bg-red-50 text-red-700');
    const isStaff = a.role_slug && a.role_slug !== 'student';
    return `
      <tr class="hover:bg-slate-50/70">
        <td class="px-4 py-3">
          <div class="font-bold text-navy">${escapeHtml(a.student_name)}</div>
          <span class="inline-block rounded px-1.5 py-0.5 text-[10px] font-bold ${isStaff ? 'bg-purple-50 text-purple-700' : 'bg-slate-100 text-slate-600'}">${escapeHtml(a.role_name || 'Student')}</span>
        </td>
        <td class="px-4 py-3">
          <div class="font-semibold text-slate-800">${escapeHtml(a.test_title)}</div>
          <div class="text-[10px] font-bold text-slate-400">${escapeHtml(a.exam_code)}</div>
        </td>
        <td class="px-4 py-3 font-extrabold text-navy">${Number(a.score).toFixed(2)}</td>
        <td class="px-4 py-3 font-bold text-slate-600">${a.air_rank ? `#${a.air_rank}` : '—'}</td>
        <td class="px-4 py-3"><span class="rounded-full px-2.5 py-0.5 text-[11px] font-extrabold ${accCls}">${acc}%</span></td>
        <td class="whitespace-nowrap px-4 py-3 text-[11px] text-slate-500">${escapeHtml((a.submitted_at || '').slice(0, 16))}</td>
        <td class="px-4 py-3 text-right">
          <button type="button" onclick="openScorecard(${Number(a.id)})" class="rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-navy hover:bg-emerald-50">View Scorecard</button>
        </td>
      </tr>`;
  }).join('');
}

function renderHardQuestions() {
  const list = document.getElementById('hard-questions-list');
  if (!analyticsState.hardQuestions.length) {
    list.innerHTML = '<div class="py-10 text-center text-xs text-slate-400">No low-accuracy (&lt; 50%) PYQs found for the selected filters.</div>';
    return;
  }

  list.innerHTML = analyticsState.hardQuestions.map(h => {
    const pct = Number(h.accuracy_pct ?? 0);
    return `
      <div class="py-3 first:pt-0 last:pb-0">
        <div class="mb-1.5 flex items-center justify-between gap-2">
          <span class="rounded-md bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-navy">${escapeHtml(h.exam_code)} ${Number(h.exam_year)}</span>
          <a href="pyq-question-bank.php" class="text-[11px] font-bold text-saffron hover:underline">View / Edit PYQ #${Number(h.id)} &rarr;</a>
        </div>
        <p class="text-xs font-medium text-slate-800">${escapeHtml(h.snippet)}...</p>
        <div class="mt-2 flex items-center gap-3">
          <div class="h-2 flex-1 overflow-hidden rounded-full bg-slate-100">
            <div class="h-full rounded-full ${pct < 30 ? 'bg-red-500' : 'bg-amber-500'}" style="width: ${Math.max(4, Math.min(100, pct))}%"></div>
          </div>
          <span class="shrink-0 text-[11px] font-extrabold text-red-600">${pct}% (${Number(h.correct_responses)}/${Number(h.total_responses)})</span>
        </div>
      </div>`;
  }).join('');
}

function openScorecard(attemptId) {
  const a = analyticsState.attempts.find(x => Number(x.id) === Number(attemptId));
  if (!a) return;
  document.getElementById('scorecard-body').innerHTML = `
    <div class="rounded-xl bg-emerald-50/70 p-3">
      <div class="font-extrabold text-navy">${escapeHtml(a.student_name)} <span class="text-slate-500">(${escapeHtml(a.role_name)})</span></div>
      <div class="mt-0.5 text-slate-600">${escapeHtml(a.test_title)} • ${escapeHtml(a.exam_code)}</div>
    </div>
    <div class="grid grid-cols-2 gap-3">
      <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-400">Final Score</div><div class="mt-0.5 text-lg font-black text-navy">${Number(a.score).toFixed(2)}</div></div>
      <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-400">Accuracy</div><div class="mt-0.5 text-lg font-black text-emerald-700">${a.accuracy_pct}%</div></div>
      <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-400">Correct / Wrong</div><div class="mt-0.5 text-base font-extrabold text-slate-800">${a.correct_count} / ${a.incorrect_count}</div></div>
      <div class="rounded-xl border border-slate-200 p-3"><div class="text-slate-400">AIR Rank</div><div class="mt-0.5 text-base font-extrabold text-saffron">${a.air_rank ? `#${a.air_rank}` : 'N/A'}</div></div>
    </div>
    <div class="text-right text-[11px] text-slate-400">Submitted: ${escapeHtml(a.submitted_at || '')}</div>`;
  const m = document.getElementById('scorecard-modal');
  m.classList.remove('hidden');
  m.classList.add('flex');
}

function closeScorecard() {
  const m = document.getElementById('scorecard-modal');
  m.classList.add('hidden');
  m.classList.remove('flex');
}

function downloadAnalyticsCsv() {
  const rows = [['Attempt ID', 'Student', 'Role', 'Exam', 'Test', 'Score', 'AIR', 'Accuracy %', 'Submitted At']];
  analyticsState.attempts.forEach(a => {
    rows.push([a.id, a.student_name, a.role_name, a.exam_code, a.test_title, a.score, a.air_rank || '', a.accuracy_pct, a.submitted_at || '']);
  });
  const csv = rows.map(r => r.map(v => `"${String(v ?? '').replace(/"/g, '""')}"`).join(',')).join('\n');
  const blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = `pyqlab_analytics_${new Date().toISOString().slice(0, 10)}.csv`;
  a.click();
}

document.addEventListener('DOMContentLoaded', loadAnalytics);
</script>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
