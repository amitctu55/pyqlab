<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = require_permission('questions.create');

$pageTitle = 'XLSX / Passage & Image Importer — PYQLAB Admin';
$activeNav = 'exam-studio.php';
require_once __DIR__ . '/includes/admin_header.php';

$exams = $pdo->query('SELECT id, exam_code, exam_name FROM exam_categories WHERE is_active = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$subExams = $pdo->query('SELECT id, exam_category_id, sub_exam_code, sub_exam_full_name FROM sub_exams WHERE is_active = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$papers = $pdo->query('SELECT id, exam_category_id, sub_exam_id, paper_year, paper_title FROM year_wise_papers ORDER BY paper_year DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
?>

<div class="space-y-6 pb-16">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-xs font-extrabold uppercase tracking-wider text-saffron">Exam &amp; Content Studio • 26-Column Importer</div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-navy">Upload XLSX / CSV Paper (Passages &amp; Images)</h1>
      <p class="text-xs text-slate-600 mt-1">Import bilingual EN/HI sheets, shared comprehension passages, and embedded images into any Year-Wise Paper.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="../api/import_paper_xlsx.php?action=download_template"
         class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:border-navy text-xs font-extrabold text-navy shadow-2xs">
        Download Sample Template (26 Cols)
      </a>
      <a href="exam-studio.php?tab=questions"
         class="px-4 py-2.5 rounded-xl bg-navy text-white text-xs font-extrabold hover:bg-emerald-900">
        &larr; Back to Exam Studio
      </a>
    </div>
  </div>

  <!-- Upload & Configuration Form -->
  <form id="xlsxImportForm" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-xs space-y-5 text-xs">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">

    <div class="grid sm:grid-cols-3 gap-4">
      <div>
        <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">1. Exam *</label>
        <select id="impExam" onchange="onImpExamChange()" required class="w-full rounded-xl border border-slate-300 p-2.5 bg-white font-bold text-navy"></select>
      </div>
      <div>
        <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">2. Sub-Exam / Paper *</label>
        <select id="impSub" onchange="onImpSubChange()" required class="w-full rounded-xl border border-slate-300 p-2.5 bg-white font-bold text-navy"></select>
      </div>
      <div>
        <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">3. Year / Paper Slot *</label>
        <select id="impPaper" name="ywp_id" required class="w-full rounded-xl border border-slate-300 p-2.5 bg-white font-bold text-navy"></select>
      </div>
    </div>

    <div class="grid sm:grid-cols-4 gap-4 items-end">
      <div class="sm:col-span-2">
        <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Spreadsheet File (.xlsx or .csv) *</label>
        <input id="impFile" type="file" name="spreadsheet" accept=".xlsx,.csv" required
               class="w-full rounded-xl border border-slate-300 bg-slate-50 px-3 py-2 text-xs">
      </div>
      <div>
        <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Positive Marks</label>
        <input id="impPosMarks" type="number" step="0.01" min="0.25" name="positive_marks" value="2.00"
               class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold text-navy">
      </div>
      <div>
        <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Negative Marks</label>
        <input id="impNegMarks" type="number" step="0.01" min="0" name="negative_marks" value="0.83"
               class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold text-rose-700">
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-4 border-t border-slate-100 pt-4">
      <div class="flex flex-wrap items-center gap-4">
        <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
          <input type="radio" name="import_mode" value="replace" checked class="accent-[#064E3B]">
          <span>Replace existing paper questions</span>
        </label>
        <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
          <input type="radio" name="import_mode" value="upsert" class="accent-[#064E3B]">
          <span>Append / Update by <code>question_no</code></span>
        </label>
      </div>
      <div class="flex flex-wrap gap-2">
        <button type="button" id="btnPreviewXlsx" onclick="runXlsxAction('preview')"
                class="px-5 py-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-navy font-extrabold transition">
          Preview Parsed Rows
        </button>
        <button type="button" id="btnImportXlsx" onclick="runXlsxAction('import')"
                class="px-5 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold shadow-xs transition">
          Confirm &amp; Import to Database
        </button>
      </div>
    </div>
  </form>

  <!-- Status / Warnings -->
  <div id="impAlert" class="hidden rounded-2xl border px-4 py-3 text-xs font-bold"></div>
  <div id="impWarnings" class="hidden rounded-2xl border border-amber-200 bg-amber-50 p-4 text-xs text-amber-900 space-y-1"></div>

  <!-- Preview Table -->
  <div id="impPreviewCard" class="hidden overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
      <div class="font-extrabold text-navy">Parsed Spreadsheet Preview (<span id="impPreviewCount">0</span> rows)</div>
      <div class="text-slate-500 font-semibold">Embedded Images Detected: <span id="impImgCount" class="font-extrabold text-saffron">0</span></div>
    </div>
    <div class="overflow-x-auto max-h-[520px]">
      <table class="w-full text-left text-xs">
        <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase text-slate-500 sticky top-0">
          <tr>
            <th class="px-3 py-2.5">Q#</th>
            <th class="px-3 py-2.5">Subject / Type</th>
            <th class="px-3 py-2.5">Passage</th>
            <th class="px-3 py-2.5">Image</th>
            <th class="px-3 py-2.5">Question (EN / HI)</th>
            <th class="px-3 py-2.5">Ans</th>
          </tr>
        </thead>
        <tbody id="impPreviewBody" class="divide-y divide-slate-100"></tbody>
      </table>
    </div>
  </div>
</div>

<script>
const impData = {
  exams: <?= json_encode($exams, JSON_UNESCAPED_UNICODE) ?>,
  subs: <?= json_encode($subExams, JSON_UNESCAPED_UNICODE) ?>,
  papers: <?= json_encode($papers, JSON_UNESCAPED_UNICODE) ?>,
};

function initImpDropdowns() {
  const exSel = document.getElementById('impExam');
  exSel.innerHTML = impData.exams.map(e => `<option value="${e.id}">${escapeHtml(e.exam_name)} (${escapeHtml(e.exam_code)})</option>`).join('');
  const upsc = impData.exams.find(e => e.exam_code === 'UPSC');
  if (upsc) exSel.value = String(upsc.id);
  onImpExamChange();
}

function onImpExamChange() {
  const exId = Number(document.getElementById('impExam').value);
  const subs = impData.subs.filter(s => Number(s.exam_category_id) === exId);
  const subSel = document.getElementById('impSub');
  subSel.innerHTML = subs.map(s => `<option value="${s.id}">${escapeHtml(s.sub_exam_code)} — ${escapeHtml(s.sub_exam_full_name)}</option>`).join('');
  const csat = subs.find(s => s.sub_exam_code === 'CSAT');
  if (csat) subSel.value = String(csat.id);
  onImpSubChange();
}

function onImpSubChange() {
  const subId = Number(document.getElementById('impSub').value);
  const paps = impData.papers.filter(p => Number(p.sub_exam_id) === subId);
  const pSel = document.getElementById('impPaper');
  pSel.innerHTML = paps.map(p => `<option value="${p.id}">${p.paper_year} — ${escapeHtml(p.paper_title)}</option>`).join('')
    || '<option value="">No year paper created yet (create in Studio Tab 3)</option>';
  const p2011 = paps.find(p => Number(p.paper_year) === 2011);
  if (p2011) pSel.value = String(p2011.id);
}

async function runXlsxAction(action) {
  const form = document.getElementById('xlsxImportForm');
  const fileInp = document.getElementById('impFile');
  const ywpId = document.getElementById('impPaper').value;
  if (!ywpId) return showToast('Please select a valid Year / Paper slot.', true);
  if (!fileInp.files || !fileInp.files.length) return showToast('Please choose an .xlsx or .csv file first.', true);

  const fd = new FormData(form);
  fd.append('action', action);

  const btn = document.getElementById(action === 'preview' ? 'btnPreviewXlsx' : 'btnImportXlsx');
  const orig = btn.textContent;
  btn.disabled = true;
  btn.textContent = action === 'preview' ? 'Parsing...' : 'Importing...';

  const alertEl = document.getElementById('impAlert');
  const warnEl = document.getElementById('impWarnings');
  alertEl.classList.add('hidden');
  warnEl.classList.add('hidden');

  try {
    const res = await fetch(`../api/import_paper_xlsx.php?action=${action}`, { method: 'POST', body: fd });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.error || 'Request failed');

    if (data.warnings && data.warnings.length) {
      warnEl.innerHTML = '<div class="font-extrabold">Warnings (' + data.warnings.length + '):</div>' +
        data.warnings.slice(0, 15).map(w => `<div>&bull; ${escapeHtml(w)}</div>`).join('');
      warnEl.classList.remove('hidden');
    }

    if (action === 'preview') {
      document.getElementById('impPreviewCount').textContent = String(data.total_rows || 0);
      document.getElementById('impImgCount').textContent = String(data.extracted_images || 0);
      document.getElementById('impPreviewBody').innerHTML = (data.rows || []).map(r => {
        const missingQ = !r.question_en && !r.question_hi;
        return `
          <tr class="${missingQ ? 'bg-rose-50/70' : 'hover:bg-slate-50/60'}">
            <td class="px-3 py-2 font-extrabold text-navy">Q${escapeHtml(r.question_no)}</td>
            <td class="px-3 py-2">
              <div class="font-bold text-slate-800">${escapeHtml(r.subject)}</div>
              <div class="text-[10px] text-slate-500">${escapeHtml(r.question_type)}</div>
            </td>
            <td class="px-3 py-2">
              ${r.has_passage === 'YES'
                ? `<span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-800 font-bold text-[10px]">${escapeHtml(r.passage_id || 'YES')}</span>`
                : '<span class="text-slate-400">—</span>'}
            </td>
            <td class="px-3 py-2">
              ${r.has_image === 'YES'
                ? `<span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 font-bold text-[10px]">${escapeHtml(r.image_path ? 'Image OK' : 'Ref Only')}</span>`
                : '<span class="text-slate-400">—</span>'}
            </td>
            <td class="px-3 py-2 max-w-md">
              <div class="font-semibold text-slate-800 line-clamp-2">${escapeHtml(r.question_en || '[Missing EN]')}</div>
              <div class="text-[11px] text-slate-500 line-clamp-1">${escapeHtml(r.question_hi || '')}</div>
            </td>
            <td class="px-3 py-2 font-extrabold text-navy">${escapeHtml(r.correct_answer)}</td>
          </tr>`;
      }).join('');
      document.getElementById('impPreviewCard').classList.remove('hidden');
      showToast(`Preview ready: ${data.total_rows} rows parsed.`);
    } else {
      alertEl.className = 'rounded-2xl border border-emerald-200 bg-emerald-50 text-emerald-800 px-4 py-3 text-xs font-bold flex flex-wrap items-center justify-between gap-2';
      alertEl.innerHTML = `<span>${escapeHtml(data.message)}</span> <a href="../exam-simulator.php?ywp_id=${encodeURIComponent(ywpId)}" target="_blank" class="underline font-extrabold">Open in Exam Simulator &rarr;</a>`;
      alertEl.classList.remove('hidden');
      showToast('Paper imported successfully!');
    }
  } catch (err) {
    alertEl.className = 'rounded-2xl border border-rose-200 bg-rose-50 text-rose-700 px-4 py-3 text-xs font-bold';
    alertEl.textContent = err.message || 'Operation failed';
    alertEl.classList.remove('hidden');
    showToast(err.message || 'Operation failed', true);
  } finally {
    btn.disabled = false;
    btn.textContent = orig;
  }
}

function escapeHtml(v) {
  return String(v ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
}

document.addEventListener('DOMContentLoaded', initImpDropdowns);
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
