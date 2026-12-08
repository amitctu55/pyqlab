<?php
require_once __DIR__ . '/../includes/auth_guard.php';
$pageTitle = 'Academic Taxonomy — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>
<div id="pageRoot"></div>
<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
<script>
  async function loadTaxonomyPage() {
    const tax = await adminFetch('taxonomy');
    document.getElementById('pageRoot').innerHTML = `
      <h1 class="text-2xl font-extrabold text-navy mb-6">Academic Taxonomy Manager</h1>
      <div class="grid lg:grid-cols-3 gap-6">
        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-3">Exams</h3>
          <div class="space-y-2 mb-4 max-h-64 overflow-y-auto text-sm">
            ${tax.exams.map(e => `<div class="p-2 bg-slate-50 rounded flex justify-between"><span>${escapeHtml(e.name)}</span><span class="font-bold text-xs">${escapeHtml(e.code)}</span></div>`).join('')}
          </div>
          <form id="addExamForm" class="space-y-2 text-sm">
            <input id="newExamName" required class="w-full border rounded-lg p-2" placeholder="Exam Name">
            <div class="flex gap-2">
              <input id="newExamCode" required class="w-28 border rounded-lg p-2" placeholder="Code">
              <button class="flex-1 py-2 bg-navy text-white rounded-lg font-bold">Add Exam</button>
            </div>
          </form>
        </div>

        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-3">Humanities Subjects</h3>
          <div class="space-y-2 mb-4 max-h-64 overflow-y-auto">
            ${tax.subjects.map(s => `<div class="p-2 bg-slate-50 rounded flex justify-between text-sm"><span>${escapeHtml(s.name)}</span><span class="text-slate-500">${escapeHtml(s.name_hi || '')}</span></div>`).join('')}
          </div>
          <form id="addSubjForm" class="flex gap-2">
            <input id="newSubjName" required class="flex-1 border rounded-lg p-2 text-sm" placeholder="New Subject (EN)">
            <button class="px-4 py-2 bg-navy text-white rounded-lg text-sm font-bold">Add</button>
          </form>
        </div>

        <div class="bg-white p-5 rounded-xl border border-slate-200 shadow-sm">
          <h3 class="font-bold text-navy mb-3">Units &amp; Topics</h3>
          <div class="space-y-2 mb-4 max-h-64 overflow-y-auto">
            ${tax.topics.map(t => `<div class="p-2 bg-slate-50 rounded flex justify-between text-sm"><span>${escapeHtml(t.name)}</span><span class="text-xs text-slate-500">${escapeHtml(t.subject_name)} (${t.level})</span></div>`).join('')}
          </div>
          <form id="addTopicForm" class="flex gap-2">
            <select id="newTopicSubj" class="border rounded-lg p-2 text-sm">${tax.subjects.map(s => `<option value="${s.id}">${escapeHtml(s.name)}</option>`).join('')}</select>
            <input id="newTopicName" required class="flex-1 border rounded-lg p-2 text-sm" placeholder="New Topic">
            <button class="px-4 py-2 bg-saffron text-white rounded-lg text-sm font-bold">Add</button>
          </form>
        </div>
      </div>
    `;
    addExamForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      await adminFetch('taxonomy/exam', { method: 'POST', body: { name: newExamName.value, code: newExamCode.value } });
      showToast('Exam added'); loadTaxonomyPage();
    });
    addSubjForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      await adminFetch('taxonomy/subject', { method: 'POST', body: { name: newSubjName.value } });
      showToast('Subject added'); loadTaxonomyPage();
    });
    addTopicForm.addEventListener('submit', async (e) => {
      e.preventDefault();
      await adminFetch('taxonomy/topic', { method: 'POST', body: { subject_id: newTopicSubj.value, name: newTopicName.value } });
      showToast('Topic added'); loadTaxonomyPage();
    });
  }
  loadTaxonomyPage();
</script>
