<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Test & Exam Builder — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  async function loadTestsPage() {
    const [tax, testsRes, qRes] = await Promise.all([
      adminFetch('taxonomy'),
      adminFetch('tests'),
      adminFetch('questions', { query: 'status=published' })
    ]);
    const canPublish = Auth.hasPerm('tests.publish');

    document.getElementById('pageRoot').innerHTML = `
      <h1 class="text-2xl font-extrabold text-navy mb-6">Test &amp; Exam Builder</h1>
      <div class="grid lg:grid-cols-12 gap-6">
        <div class="lg:col-span-5 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-3">Create New PYQ Test</h3>
          <form id="testBuilderForm" class="space-y-3 text-sm">
            <input id="tbTitle" required class="w-full border rounded-lg p-2" placeholder="Test Title (e.g. UGC NET History June 2025)">
            <div class="grid grid-cols-2 gap-2">
              <select id="tbExam" class="border rounded-lg p-2">${tax.exams.map(e => `<option value="${e.id}">${escapeHtml(e.code)}</option>`).join('')}</select>
              <select id="tbType" class="border rounded-lg p-2"><option value="year_wise">Year-Wise Paper</option><option value="topic_wise">Topic-Wise Test</option><option value="mock">Full Mock</option></select>
            </div>
            <div class="grid grid-cols-3 gap-2">
              <input id="tbDuration" type="number" value="30" class="border rounded-lg p-2" placeholder="Mins">
              <input id="tbNeg" type="number" step="0.001" value="0.333" class="border rounded-lg p-2" placeholder="Neg Ratio">
              <select id="tbAccess" class="border rounded-lg p-2"><option value="free">Free</option><option value="paid">Paid</option></select>
            </div>
            <input id="tbSearchQ" oninput="filterPicker(this.value)" class="w-full border rounded-lg p-2 text-xs" placeholder="Filter question picker...">
            <div class="max-h-48 overflow-y-auto border rounded-lg p-2 space-y-1.5 text-xs">
              ${qRes.questions.map(q => `
                <label class="tb-q-item flex items-start gap-2 cursor-pointer" data-text="${escapeHtml((q.exam_code + ' ' + q.exam_year + ' ' + q.question_en).toLowerCase())}">
                  <input type="checkbox" class="tb-q-check mt-0.5" value="${q.id}">
                  <span>[${escapeHtml(q.exam_code)} ${q.exam_year}] ${escapeHtml(q.question_en.slice(0, 75))}...</span>
                </label>
              `).join('')}
            </div>
            <button type="submit" class="w-full py-2.5 rounded-lg bg-saffron hover:bg-orange-600 text-white font-bold">Build Test Paper</button>
          </form>
        </div>

        <div class="lg:col-span-7 bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-3">Existing Test Papers</h3>
          <div class="space-y-3">
            ${testsRes.tests.map(t => `
              <div class="border border-slate-200 rounded-xl p-4 flex items-center justify-between gap-4">
                <div>
                  <div class="flex items-center gap-2">
                    <span class="px-2 py-0.5 rounded bg-navy text-white text-[11px] font-bold">${escapeHtml(t.exam_code)}</span>
                    <span class="text-xs font-semibold uppercase text-saffron">${escapeHtml(t.access_type)}</span>
                    <span class="text-xs px-2 py-0.5 rounded bg-slate-100">${escapeHtml(t.status)}</span>
                  </div>
                  <div class="font-bold text-navy mt-1">${escapeHtml(t.title)}</div>
                  <div class="text-xs text-slate-500">${t.question_count} Questions • ${t.duration_minutes} mins • Neg: -${t.negative_marking_ratio}</div>
                </div>
                ${canPublish && t.status !== 'published' ? `<button onclick="pubTest(${t.id})" class="px-3 py-1.5 rounded-lg bg-emerald-600 text-white text-xs font-bold">Publish</button>` : ''}
              </div>
            `).join('')}
          </div>
        </div>
      </div>
    `;

    document.getElementById('testBuilderForm').addEventListener('submit', async (e) => {
      e.preventDefault();
      const qIds = Array.from(document.querySelectorAll('.tb-q-check:checked')).map(c => Number(c.value));
      try {
        await adminFetch('tests/save', {
          method: 'POST',
          body: {
            title: tbTitle.value, exam_id: tbExam.value, test_type: tbType.value,
            duration_minutes: tbDuration.value, negative_marking_ratio: tbNeg.value,
            access_type: tbAccess.value, question_ids: qIds, publish_now: canPublish,
          }
        });
        showToast('Test created successfully!');
        loadTestsPage();
      } catch (err) { showToast(err.message, 'error'); }
    });
  }

  function filterPicker(val) {
    const q = val.toLowerCase();
    document.querySelectorAll('.tb-q-item').forEach(el => el.classList.toggle('hidden', q && !el.dataset.text.includes(q)));
  }

  async function pubTest(testId) {
    await adminFetch('tests/publish', { method: 'POST', body: { test_id: testId, status: 'published' } });
    showToast('Test published!');
    loadTestsPage();
  }

  loadTestsPage();
</script>
