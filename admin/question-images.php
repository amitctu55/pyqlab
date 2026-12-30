<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = require_permission('questions.edit');

$pageTitle = 'Question Image Manager & Cropper — PYQLAB Admin';
$activeNav = 'exam-studio.php';
require_once __DIR__ . '/includes/admin_header.php';

$exams = $pdo->query('SELECT id, exam_code, exam_name FROM exam_categories WHERE is_active = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$subExams = $pdo->query('SELECT id, exam_category_id, sub_exam_code, sub_exam_full_name FROM sub_exams WHERE is_active = 1 ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC);
$papers = $pdo->query('SELECT id, exam_category_id, sub_exam_id, paper_year, paper_title FROM year_wise_papers ORDER BY paper_year DESC, id DESC')->fetchAll(PDO::FETCH_ASSOC);
?>

<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.css" />
<style>
  .cropper-stage { max-height: 58vh; min-height: 300px; background: #0f172a; }
  .cropper-stage img { display: block; max-width: 100%; }
</style>

<div class="space-y-6 pb-16">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-xs font-extrabold uppercase tracking-wider text-saffron">Visual Diagrams &amp; Multi-Question Cropping</div>
      <h1 class="text-2xl sm:text-3xl font-extrabold text-navy">Question Image Manager &amp; Cropper</h1>
      <p class="text-xs text-slate-600 mt-1">Upload any scanned page or multi-diagram screenshot, crop each diagram, and attach it to one or more questions.</p>
    </div>
    <div class="flex flex-wrap gap-2">
      <a href="import-xlsx-paper.php" class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:border-navy text-xs font-extrabold text-navy">
        XLSX Importer &rarr;
      </a>
      <a href="exam-studio.php?tab=questions" class="px-4 py-2.5 rounded-xl bg-navy text-white text-xs font-extrabold hover:bg-emerald-900">
        &larr; Back to Exam Studio
      </a>
    </div>
  </div>

  <!-- Paper Selector & Missing-Image Filter -->
  <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs grid grid-cols-1 sm:grid-cols-12 gap-3 items-end text-xs">
    <div class="sm:col-span-3">
      <label class="block text-[10px] font-extrabold uppercase text-slate-500 mb-1">Exam</label>
      <select id="imExam" onchange="onImExamChange()" class="w-full rounded-xl border border-slate-300 p-2.5 bg-white font-bold text-navy"></select>
    </div>
    <div class="sm:col-span-3">
      <label class="block text-[10px] font-extrabold uppercase text-slate-500 mb-1">Sub-Exam</label>
      <select id="imSub" onchange="onImSubChange()" class="w-full rounded-xl border border-slate-300 p-2.5 bg-white font-bold text-navy"></select>
    </div>
    <div class="sm:col-span-3">
      <label class="block text-[10px] font-extrabold uppercase text-slate-500 mb-1">Year / Paper</label>
      <select id="imPaper" onchange="loadPaperQuestions()" class="w-full rounded-xl border border-slate-300 p-2.5 bg-white font-bold text-navy"></select>
    </div>
    <div class="sm:col-span-3 flex flex-col gap-1.5 pb-0.5">
      <label class="inline-flex items-center gap-2 font-bold text-slate-700 cursor-pointer">
        <input id="imMissingOnly" type="checkbox" checked onchange="toggleMissingModeSelect(); loadPaperQuestions()" class="h-4 w-4 accent-[#064E3B]">
        <span>Show Only Image-Missing</span>
      </label>
      <select id="imMissingMode" onchange="loadPaperQuestions()" class="w-full rounded-lg border border-slate-300 px-2.5 py-1.5 bg-white font-semibold text-[11px] text-navy">
        <option value="any">Missing EN or HI</option>
        <option value="en">Missing EN Only</option>
        <option value="hi">Missing HI Only</option>
        <option value="both">Missing Both (EN &amp; HI)</option>
      </select>
    </div>
  </div>

  <!-- Questions Table -->
  <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-sm">
    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2 text-xs">
      <span class="font-extrabold text-navy">Questions (<span id="imQCount">0</span>)</span>
      <span id="imSourceBadge" class="hidden rounded-full bg-emerald-100 px-3 py-0.5 text-[11px] font-bold text-emerald-800">
        Source image cached in memory for quick multi-crop
      </span>
    </div>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="bg-slate-50 border-b border-slate-200 text-[11px] font-extrabold uppercase text-slate-500">
          <tr>
            <th class="px-4 py-3">Q#</th>
            <th class="px-4 py-3">Question Snippet</th>
            <th class="px-4 py-3">Image Ref / Description</th>
            <th class="px-4 py-3">Current Image</th>
            <th class="px-4 py-3 text-right">Action</th>
          </tr>
        </thead>
        <tbody id="imTbody" class="divide-y divide-slate-100">
          <tr><td colspan="5" class="px-4 py-10 text-center text-slate-400">Select a paper to load questions...</td></tr>
        </tbody>
      </table>
    </div>
  </div>
</div>

<!-- Cropper.js Modal -->
<div id="cropModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/70 p-3 sm:p-5 backdrop-blur-xs overflow-y-auto">
  <div class="w-full max-w-5xl rounded-2xl bg-white shadow-2xl border border-slate-200 overflow-hidden my-auto">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-3">
      <div>
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-saffron">Interactive Diagram Cropper</div>
        <h2 id="cropModalTitle" class="text-base sm:text-lg font-extrabold text-navy">Upload &amp; Crop Image</h2>
      </div>
      <div class="flex items-center gap-2">
        <div class="inline-flex items-center rounded-xl bg-slate-200/80 p-1 text-xs font-extrabold">
          <button type="button" id="cropLangBtnEn" onclick="setCropLanguage('en')" class="px-3 py-1 rounded-lg bg-navy text-white transition">English</button>
          <button type="button" id="cropLangBtnHi" onclick="setCropLanguage('hi')" class="px-3 py-1 rounded-lg text-slate-600 hover:text-navy transition">Hindi</button>
        </div>
        <button type="button" onclick="closeCropModal()" class="rounded-lg px-2.5 py-1 text-xl font-bold text-slate-400 hover:bg-slate-200">&times;</button>
      </div>
    </div>

    <div class="p-5 grid lg:grid-cols-12 gap-5 text-xs">
      <!-- Left: Source Upload + Cropper Stage -->
      <div class="lg:col-span-8 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <input id="cropFileInput" type="file" accept=".png,.jpg,.jpeg,.webp" onchange="onCropFileChosen(this)"
                 class="flex-1 rounded-xl border border-slate-300 bg-slate-50 px-3 py-1.5 text-xs">
          <button type="button" id="btnUseLastSrc" onclick="loadCachedSource()" class="hidden px-3 py-2 rounded-xl bg-emerald-50 border border-emerald-200 font-bold text-navy hover:bg-emerald-100">
            Use Last Uploaded Source
          </button>
        </div>

        <div class="cropper-stage rounded-xl overflow-hidden border border-slate-200 flex items-center justify-center">
          <img id="cropTargetImg" src="" alt="" class="hidden">
          <div id="cropEmptyHint" class="text-slate-400 text-xs font-semibold p-8 text-center">
            Upload a full-page scan or diagram screenshot (.png, .jpg, .webp) to start cropping.
          </div>
        </div>

        <!-- Cropper Controls -->
        <div class="flex flex-wrap items-center gap-2">
          <button type="button" onclick="cropZoom(0.15)" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-navy">Zoom +</button>
          <button type="button" onclick="cropZoom(-0.15)" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-navy">Zoom -</button>
          <button type="button" onclick="cropRotate(-90)" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-navy">Rotate &larr;</button>
          <button type="button" onclick="cropRotate(90)" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-navy">Rotate &rarr;</button>
          <button type="button" onclick="cropReset()" class="px-3 py-1.5 rounded-lg bg-slate-100 hover:bg-slate-200 font-bold text-slate-600">Reset</button>
        </div>
      </div>

      <!-- Right: Live Preview & Multi-Question Share -->
      <div class="lg:col-span-4 space-y-4">
        <div>
          <div class="text-[11px] font-extrabold uppercase text-slate-500 mb-1.5">Live Crop Preview</div>
          <div class="rounded-xl border border-slate-200 bg-slate-50 p-2 flex items-center justify-center min-h-[160px] overflow-hidden">
            <div id="cropLivePreview" class="w-full h-40 overflow-hidden mx-auto"></div>
          </div>
        </div>

        <div>
          <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">Target Filename (Optional)</label>
          <input id="cropPrefName" type="text" placeholder="e.g. q12_age_pyramids.png"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 font-mono text-xs">
        </div>

        <div>
          <label class="block text-[11px] font-extrabold uppercase text-slate-500 mb-1">
            Share / Apply to Multiple Questions (Q#)
          </label>
          <input id="cropApplyQnos" type="text" placeholder="e.g. 14, 15 or 31, 32, 33"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold text-navy">
          <p class="mt-1 text-[10px] text-slate-500">Comma-separated question numbers in this paper to share this diagram.</p>
          <div id="cropQuickQnos" class="mt-2 flex flex-wrap gap-1.5"></div>
        </div>

        <div class="pt-2 flex flex-col gap-2">
          <button type="button" id="btnCropSave" onclick="saveCroppedImage()"
                  class="w-full py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white font-extrabold shadow-xs transition">
            Crop &amp; Save
          </button>
          <button type="button" onclick="closeCropModal()"
                  class="w-full py-2 rounded-xl border border-slate-200 font-bold text-slate-600 hover:bg-slate-50">
            Cancel
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/cropperjs/1.6.2/cropper.min.js"></script>
<script>
const imData = {
  exams: <?= json_encode($exams, JSON_UNESCAPED_UNICODE) ?>,
  subs: <?= json_encode($subExams, JSON_UNESCAPED_UNICODE) ?>,
  papers: <?= json_encode($papers, JSON_UNESCAPED_UNICODE) ?>,
  questions: [],
};

let cropperInstance = null;
let lastSourceDataUrl = '';
let activeQuestionId = 0;
let activeQuestionNo = '';
let activeLanguage = 'en';

function toggleMissingModeSelect() {
  const checked = document.getElementById('imMissingOnly').checked;
  document.getElementById('imMissingMode').disabled = !checked;
}

function esc(v) {
  return String(v ?? '').replace(/[&<>"']/g, m => ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[m]);
}

function initImSelectors() {
  const exSel = document.getElementById('imExam');
  exSel.innerHTML = imData.exams.map(e => `<option value="${e.id}">${esc(e.exam_name)} (${esc(e.exam_code)})</option>`).join('');
  const upsc = imData.exams.find(e => e.exam_code === 'UPSC');
  if (upsc) exSel.value = String(upsc.id);
  onImExamChange();
}

function onImExamChange() {
  const exId = Number(document.getElementById('imExam').value);
  const subs = imData.subs.filter(s => Number(s.exam_category_id) === exId);
  const subSel = document.getElementById('imSub');
  subSel.innerHTML = subs.map(s => `<option value="${s.id}">${esc(s.sub_exam_code)} — ${esc(s.sub_exam_full_name)}</option>`).join('');
  const csat = subs.find(s => s.sub_exam_code === 'CSAT');
  if (csat) subSel.value = String(csat.id);
  onImSubChange();
}

function onImSubChange() {
  const subId = Number(document.getElementById('imSub').value);
  const paps = imData.papers.filter(p => Number(p.sub_exam_id) === subId);
  const pSel = document.getElementById('imPaper');
  pSel.innerHTML = paps.map(p => `<option value="${p.id}">${p.paper_year} — ${esc(p.paper_title)}</option>`).join('')
    || '<option value="">No year paper found</option>';
  const p2011 = paps.find(p => Number(p.paper_year) === 2011);
  if (p2011) pSel.value = String(p2011.id);
  loadPaperQuestions();
}

async function loadPaperQuestions() {
  const ywpId = document.getElementById('imPaper').value;
  const tbody = document.getElementById('imTbody');
  if (!ywpId) {
    tbody.innerHTML = '<tr><td colspan="5" class="px-4 py-10 text-center text-slate-400">Select a valid Year Paper.</td></tr>';
    return;
  }
  const missingOnly = document.getElementById('imMissingOnly').checked ? 1 : 0;
  const missingMode = document.getElementById('imMissingMode').value || 'any';
  try {
    const res = await fetch(`../api/upload_question_image.php?action=list_questions&ywp_id=${encodeURIComponent(ywpId)}&missing_only=${missingOnly}&missing_mode=${encodeURIComponent(missingMode)}`);
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.error || 'Failed to load questions');
    imData.questions = data.questions || [];
    document.getElementById('imQCount').textContent = String(imData.questions.length);
    renderQuestionsTable();
  } catch (err) {
    tbody.innerHTML = `<tr><td colspan="5" class="px-4 py-8 text-center text-rose-600 font-bold">${esc(err.message)}</td></tr>`;
  }
}

function buildLangImageBadgeHtml(q, lang) {
  const url = lang === 'hi' ? q.image_hi_url : q.image_url;
  const lbl = lang.toUpperCase();
  if (url) {
    return `
      <div class="flex items-center gap-2">
        <span class="inline-block rounded bg-emerald-100 px-1.5 py-0.5 text-[10px] font-extrabold text-emerald-800">${lbl}: Uploaded</span>
        <img src="${esc(url)}?t=${Date.now()}" alt="${lbl}" class="h-10 w-16 rounded border border-slate-200 object-contain bg-slate-50">
      </div>`;
  }
  return `
    <div class="flex items-center gap-2">
      <span class="inline-block rounded bg-amber-100 px-1.5 py-0.5 text-[10px] font-extrabold text-amber-800">${lbl}: Missing</span>
    </div>`;
}

function renderQuestionImageCell(q) {
  return `<div class="space-y-1.5">${buildLangImageBadgeHtml(q, 'en')}${buildLangImageBadgeHtml(q, 'hi')}</div>`;
}

function renderQuestionActionCell(q) {
  const id = Number(q.id);
  const delEnBtn = q.image_url
    ? `<button type="button" onclick="deleteQuestionImage(${id}, 'en')"
               class="rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 px-2.5 py-1.5 text-[11px] font-bold text-rose-700 transition">
         Delete (EN)
       </button>`
    : '';
  const delHiBtn = q.image_hi_url
    ? `<button type="button" onclick="deleteQuestionImage(${id}, 'hi')"
               class="rounded-xl bg-rose-50 hover:bg-rose-100 border border-rose-200 px-2.5 py-1.5 text-[11px] font-bold text-rose-700 transition">
         Delete (HI)
       </button>`
    : '';
  return `
    <div class="inline-flex flex-wrap justify-end gap-1.5">
      <button type="button" onclick="openCropModal(${id}, 'en')"
              class="rounded-xl bg-navy px-3 py-1.5 text-[11px] font-bold text-white hover:bg-emerald-900">
        Upload / Crop (EN)
      </button>
      ${delEnBtn}
      <button type="button" onclick="openCropModal(${id}, 'hi')"
              class="rounded-xl bg-saffron px-3 py-1.5 text-[11px] font-bold text-white hover:bg-orange-600">
        Upload / Crop (HI)
      </button>
      ${delHiBtn}
    </div>`;
}

async function deleteQuestionImage(qId, lang) {
  const qObj = imData.questions.find(x => Number(x.id) === Number(qId));
  if (!qObj) return;
  const langLabel = lang === 'hi' ? 'Hindi' : 'English';
  if (!confirm(`Delete the ${langLabel} image for Q${qObj.question_number}?`)) return;

  const ywpId = document.getElementById('imPaper').value;
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';
  try {
    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('action', 'delete_image');
    fd.append('ywp_id', ywpId);
    fd.append('question_id', String(qId));
    fd.append('language', lang);

    const res = await fetch('../api/upload_question_image.php?action=delete_image', { method: 'POST', body: fd });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.error || 'Delete failed');

    if (lang === 'hi') {
      qObj.image_hi = null;
      qObj.image_hi_url = '';
    } else {
      qObj.image_path = null;
      qObj.image_url = '';
    }

    const imgCell = document.getElementById(`cell-img-${qId}`);
    if (imgCell) imgCell.innerHTML = renderQuestionImageCell(qObj);
    const actCell = document.getElementById(`cell-act-${qId}`);
    if (actCell) actCell.innerHTML = renderQuestionActionCell(qObj);

    showToast(data.message || `${langLabel} image deleted!`);
  } catch (err) {
    showToast(err.message || 'Could not delete image', true);
  }
}

function renderQuestionsTable() {
  const tbody = document.getElementById('imTbody');
  if (!imData.questions.length) {
    tbody.innerHTML = '<tr><td colspan="5" class="px-4 py-10 text-center text-slate-400">No matching questions found in this paper.</td></tr>';
    return;
  }
  tbody.innerHTML = imData.questions.map(q => {
    return `
      <tr class="hover:bg-slate-50/70">
        <td class="px-4 py-3 font-extrabold text-navy">Q${esc(q.question_number)}</td>
        <td class="px-4 py-3 max-w-sm">
          <div class="font-semibold text-slate-800 line-clamp-2">${esc(q.question_snippet || '')}</div>
          <div class="text-[10px] text-slate-400 mt-0.5">${esc(q.subject_name)}</div>
        </td>
        <td class="px-4 py-3 max-w-xs text-[11px] text-slate-600">${esc(q.image_alt || '—')}</td>
        <td class="px-4 py-3" id="cell-img-${q.id}">${renderQuestionImageCell(q)}</td>
        <td class="px-4 py-3 text-right whitespace-nowrap" id="cell-act-${q.id}">${renderQuestionActionCell(q)}</td>
      </tr>`;
  }).join('');
}

function setCropLanguage(lang) {
  activeLanguage = (lang === 'hi') ? 'hi' : 'en';
  const langName = activeLanguage === 'hi' ? 'Hindi' : 'English';
  document.getElementById('cropModalTitle').textContent = `Crop Diagram for Q${activeQuestionNo} — ${langName}`;

  const btnEn = document.getElementById('cropLangBtnEn');
  const btnHi = document.getElementById('cropLangBtnHi');
  if (btnEn && btnHi) {
    btnEn.className = activeLanguage === 'en'
      ? 'px-3 py-1 rounded-lg bg-navy text-white transition'
      : 'px-3 py-1 rounded-lg text-slate-600 hover:text-navy transition';
    btnHi.className = activeLanguage === 'hi'
      ? 'px-3 py-1 rounded-lg bg-saffron text-white transition'
      : 'px-3 py-1 rounded-lg text-slate-600 hover:text-navy transition';
  }

  const saveBtn = document.getElementById('btnCropSave');
  if (saveBtn && !saveBtn.disabled) {
    saveBtn.textContent = `Crop & Save (${activeLanguage.toUpperCase()})`;
  }

  const prefInp = document.getElementById('cropPrefName');
  if (prefInp && prefInp.value.trim()) {
    prefInp.value = prefInp.value.trim().replace(/(?:_(en|hi))?(\.(?:png|jpe?g|webp))$/i, `_${activeLanguage}$2`);
  }
}

function openCropModal(qId, lang = 'en') {
  const q = imData.questions.find(x => Number(x.id) === Number(qId));
  if (!q) return;
  activeQuestionId = Number(q.id);
  activeQuestionNo = String(q.question_number);
  document.getElementById('cropApplyQnos').value = String(q.question_number);
  const rawRef = String(q.image_alt || '');
  const refFile = rawRef.includes('|') ? rawRef.split('|')[0].trim() : rawRef.trim();
  document.getElementById('cropPrefName').value = /\.(png|jpe?g|webp)$/i.test(refFile) ? refFile : '';
  setCropLanguage(lang);

  // Quick-share pills for other questions in view
  document.getElementById('cropQuickQnos').innerHTML = imData.questions.slice(0, 16).map(item => `
    <button type="button" onclick="toggleQuickQno('${esc(item.question_number)}')"
            class="px-2 py-0.5 rounded bg-slate-100 hover:bg-emerald-100 text-[10px] font-bold text-navy">
      +Q${esc(item.question_number)}
    </button>
  `).join('');

  document.getElementById('btnUseLastSrc').classList.toggle('hidden', !lastSourceDataUrl);
  const modal = document.getElementById('cropModal');
  modal.classList.remove('hidden');
  modal.classList.add('flex');

  if (lastSourceDataUrl) {
    initCropperWithDataUrl(lastSourceDataUrl);
  } else {
    resetCropStage();
  }
}

function closeCropModal() {
  if (cropperInstance) {
    cropperInstance.destroy();
    cropperInstance = null;
  }
  const modal = document.getElementById('cropModal');
  modal.classList.add('hidden');
  modal.classList.remove('flex');
}

function resetCropStage() {
  if (cropperInstance) {
    cropperInstance.destroy();
    cropperInstance = null;
  }
  const img = document.getElementById('cropTargetImg');
  img.src = '';
  img.classList.add('hidden');
  document.getElementById('cropEmptyHint').classList.remove('hidden');
  document.getElementById('cropLivePreview').innerHTML = '';
}

function toggleQuickQno(qno) {
  const inp = document.getElementById('cropApplyQnos');
  const cur = inp.value.split(',').map(s => s.trim()).filter(Boolean);
  if (!cur.includes(String(qno))) cur.push(String(qno));
  inp.value = cur.join(', ');
}

function onCropFileChosen(input) {
  const file = input.files && input.files[0];
  if (!file) return;
  const reader = new FileReader();
  reader.onload = (e) => {
    lastSourceDataUrl = String(e.target.result || '');
    document.getElementById('imSourceBadge').classList.remove('hidden');
    document.getElementById('btnUseLastSrc').classList.remove('hidden');
    initCropperWithDataUrl(lastSourceDataUrl);
  };
  reader.readAsDataURL(file);
}

function loadCachedSource() {
  if (lastSourceDataUrl) initCropperWithDataUrl(lastSourceDataUrl);
}

function initCropperWithDataUrl(dataUrl) {
  if (cropperInstance) {
    cropperInstance.destroy();
    cropperInstance = null;
  }
  const img = document.getElementById('cropTargetImg');
  document.getElementById('cropEmptyHint').classList.add('hidden');
  img.classList.remove('hidden');
  img.src = dataUrl;
  cropperInstance = new Cropper(img, {
    viewMode: 1,
    autoCropArea: 0.45,
    responsive: true,
    background: false,
    preview: '#cropLivePreview',
  });
}

function cropZoom(delta) { if (cropperInstance) cropperInstance.zoom(delta); }
function cropRotate(deg) { if (cropperInstance) cropperInstance.rotate(deg); }
function cropReset() { if (cropperInstance) cropperInstance.reset(); }

async function saveCroppedImage() {
  if (!cropperInstance) return showToast('Please upload an image and select a crop area first.', true);
  const ywpId = document.getElementById('imPaper').value;
  const applyQnos = document.getElementById('cropApplyQnos').value.trim();
  const prefName = document.getElementById('cropPrefName').value.trim();
  const csrf = document.querySelector('meta[name="csrf-token"]')?.content || '';

  const btn = document.getElementById('btnCropSave');
  btn.disabled = true;
  btn.textContent = 'Saving...';

  try {
    const canvas = cropperInstance.getCroppedCanvas({ maxWidth: 1600, maxHeight: 1600, fillColor: '#ffffff' });
    const blob = await new Promise((resolve) => canvas.toBlob(resolve, 'image/png', 0.92));
    if (!blob) throw new Error('Failed to generate cropped PNG.');

    const fd = new FormData();
    fd.append('csrf_token', csrf);
    fd.append('ywp_id', ywpId);
    fd.append('language', activeLanguage);
    fd.append('question_ids', String(activeQuestionId));
    fd.append('apply_qnos', applyQnos);
    fd.append('preferred_name', prefName);
    fd.append('image', blob, prefName || `diagram_${activeLanguage}.png`);

    const res = await fetch('../api/upload_question_image.php', { method: 'POST', body: fd });
    const data = await res.json();
    if (!res.ok || !data.success) throw new Error(data.error || 'Upload failed');

    // Update affected thumbnails immediately without reloading
    (data.updated_ids || []).forEach(qid => {
      const qObj = imData.questions.find(x => Number(x.id) === Number(qid));
      if (qObj) {
        if ((data.language || activeLanguage) === 'hi') {
          qObj.image_hi = data.image_path;
          qObj.image_hi_url = data.image_url;
        } else {
          qObj.image_path = data.image_path;
          qObj.image_url = data.image_url;
        }
        const cell = document.getElementById(`cell-img-${qid}`);
        if (cell) {
          cell.innerHTML = renderQuestionImageCell(qObj);
        }
        const actCell = document.getElementById(`cell-act-${qid}`);
        if (actCell) {
          actCell.innerHTML = renderQuestionActionCell(qObj);
        }
      }
    });

    showToast(`${activeLanguage.toUpperCase()} diagram saved & attached to ${data.updated_ids.length} question(s)!`);
    closeCropModal();
  } catch (err) {
    showToast(err.message || 'Could not save cropped image', true);
  } finally {
    btn.disabled = false;
    btn.textContent = `Crop & Save (${activeLanguage.toUpperCase()})`;
  }
}

document.addEventListener('DOMContentLoaded', initImSelectors);
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
