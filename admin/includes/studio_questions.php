<?php
declare(strict_types=1);
// Studio Tab Partial - included inside admin/exam-studio.php
?>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;600;700&family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
<style>
  .qb-scope { font-family: 'Plus Jakarta Sans', 'Noto Sans Devanagari', system-ui, sans-serif; }
  .qb-card { background: #FFFFFF; border: 1px solid #E2E8F0; box-shadow: 0 1px 3px rgba(15, 23, 42, 0.04); }
</style>

<div class="qb-scope space-y-5 pb-20">
  <!-- Header & Quick Actions -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Step 4 • Bilingual Question Repository</div>
      <h1 class="text-2xl font-extrabold text-[#0A3D2E] tracking-tight">PYQ Question Bank</h1>
      <p class="text-xs text-slate-500 mt-0.5">Filter by Exam &rarr; Sub-Exam &rarr; Year Paper, auto-tag 7 core subjects, or import in bulk.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2.5">
      <a href="question-images.php"
        class="px-4 py-2.5 rounded-xl bg-amber-50 border border-amber-200 hover:border-[#F97316] text-[#0A3D2E] text-xs font-extrabold shadow-2xs transition">
        Image Cropper &rarr;
      </a>
      <a href="import-xlsx-paper.php"
        class="px-4 py-2.5 rounded-xl bg-emerald-50 border border-emerald-200 hover:border-[#0A3D2E] text-[#0A3D2E] text-xs font-extrabold shadow-2xs transition">
        XLSX Passage &amp; Image Importer &rarr;
      </a>
      <button type="button" onclick="openBulkUploadModal()"
        class="px-4 py-2.5 rounded-xl bg-white border border-slate-300 hover:border-[#0A3D2E] text-[#0A3D2E] text-xs font-extrabold shadow-2xs transition">
        Bulk Import (CSV / Excel / PDF)
      </button>
      <button type="button" onclick="openSingleQModal(0)"
        class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow-sm transition">
        + Add PYQ
      </button>
    </div>
  </div>

  <!-- Slim KPI Strip -->
  <div class="grid grid-cols-3 gap-3 sm:gap-4">
    <div class="qb-card rounded-2xl px-4 py-3.5 flex items-center justify-between">
      <div>
        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Total PYQs</div>
        <div id="kpiTotalQ" class="text-xl sm:text-2xl font-black text-[#0A3D2E] mt-0.5">0</div>
      </div>
      <span class="w-8 h-8 rounded-xl bg-slate-100 text-[#0A3D2E] flex items-center justify-center text-xs font-extrabold">ALL</span>
    </div>
    <div class="qb-card rounded-2xl px-4 py-3.5 flex items-center justify-between">
      <div>
        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Published</div>
        <div id="kpiPubQ" class="text-xl sm:text-2xl font-black text-emerald-700 mt-0.5">0</div>
      </div>
      <span class="w-8 h-8 rounded-xl bg-emerald-50 text-emerald-700 flex items-center justify-center text-xs font-extrabold">✓</span>
    </div>
    <div class="qb-card rounded-2xl px-4 py-3.5 flex items-center justify-between">
      <div>
        <div class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Draft / Review</div>
        <div id="kpiDraftQ" class="text-xl sm:text-2xl font-black text-amber-600 mt-0.5">0</div>
      </div>
      <span class="w-8 h-8 rounded-xl bg-amber-50 text-amber-700 flex items-center justify-center text-xs font-extrabold">!</span>
    </div>
  </div>

  <!-- Sticky Smart Filter Bar -->
  <section class="qb-card rounded-2xl p-3.5 sticky top-3 z-20 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-2.5 text-xs items-end">
    <div class="lg:col-span-3">
      <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Search EN / HI</label>
      <input id="fltSearch" oninput="debounceLoad()" placeholder="Search question text or Q.No..."
        class="w-full rounded-xl border border-slate-200 px-3 py-2 outline-none focus:border-[#0A3D2E] bg-slate-50/50">
    </div>
    <div class="lg:col-span-2">
      <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Exam Body</label>
      <select id="fltCat" onchange="onFltCatChange()" class="w-full rounded-xl border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]">
        <option value="">All Exams</option>
      </select>
    </div>
    <div class="lg:col-span-2">
      <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Sub-Exam</label>
      <select id="fltSub" onchange="onFltSubChange()" class="w-full rounded-xl border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]">
        <option value="">All Sub-Exams</option>
      </select>
    </div>
    <div class="lg:col-span-2">
      <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Year Paper</label>
      <select id="fltPaper" onchange="loadQuestionsTable()" class="w-full rounded-xl border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]">
        <option value="">All Year Papers</option>
      </select>
    </div>
    <div class="lg:col-span-2">
      <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Subject &amp; Status</label>
      <div class="flex gap-1.5">
        <select id="fltSubj" onchange="loadQuestionsTable()" class="w-1/2 rounded-xl border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]">
          <option value="">Subject</option>
        </select>
        <select id="fltStatus" onchange="loadQuestionsTable()" class="w-1/2 rounded-xl border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]">
          <option value="">Status</option>
          <option value="published">Published</option>
          <option value="draft">Draft</option>
        </select>
      </div>
    </div>
    <div class="lg:col-span-1">
      <button type="button" onclick="resetFilters()" class="w-full py-2 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold transition">
        Reset
      </button>
    </div>
  </section>

  <!-- Scannable PYQ Data Table -->
  <section class="qb-card rounded-2xl overflow-x-auto">
    <table class="w-full text-sm text-left">
      <thead class="bg-slate-50/80 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500">
        <tr>
          <th class="p-3.5 w-10"><input type="checkbox" id="chkSelectAll" onchange="toggleSelectAll(this.checked)" class="w-4 h-4 rounded accent-[#F97316]"></th>
          <th class="p-3.5">ID</th>
          <th class="p-3.5">Exam &amp; Year</th>
          <th class="p-3.5">Subject</th>
          <th class="p-3.5">Question (EN / HI)</th>
          <th class="p-3.5">Status</th>
          <th class="p-3.5 text-right">Actions</th>
        </tr>
      </thead>
      <tbody id="qTableBody" class="divide-y divide-slate-100 text-xs">
        <tr><td colspan="7" class="p-10 text-center text-slate-400">Loading questions...</td></tr>
      </tbody>
    </table>
  </section>
</div>

<!-- Floating Bottom Bulk Action Bar -->
<div id="bulkActionBar" class="hidden fixed bottom-5 left-1/2 -translate-x-1/2 z-40 bg-[#0A3D2E] text-white rounded-2xl px-4 py-2.5 shadow-2xl border border-emerald-700 flex flex-wrap items-center gap-2.5 text-xs">
  <span class="font-extrabold text-amber-300"><span id="bulkSelCount">0</span> Selected</span>
  <span class="h-4 w-px bg-emerald-700"></span>
  <select id="bulkSubjectSelect" class="rounded-lg bg-emerald-900 border border-emerald-700 px-2.5 py-1.5 text-xs font-bold text-white outline-none">
    <option value="">Change Subject...</option>
  </select>
  <button type="button" onclick="applyBulkSubject()" class="px-3 py-1.5 rounded-lg bg-white text-[#0A3D2E] font-extrabold hover:bg-emerald-50">Apply Subject</button>
  <button type="button" onclick="applyBulkStatus('published')" class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 font-bold">Publish</button>
  <button type="button" onclick="applyBulkStatus('draft')" class="px-3 py-1.5 rounded-lg bg-amber-500 hover:bg-amber-400 text-slate-950 font-bold">Unpublish</button>
  <button type="button" onclick="applyBulkDelete()" class="px-3 py-1.5 rounded-lg bg-red-600 hover:bg-red-500 font-bold">Delete</button>
</div>

<!-- Slide-Over Single Question Entry / Edit Drawer -->
<div id="singleQDrawer" class="hidden fixed inset-0 z-50 bg-slate-950/45 backdrop-blur-xs flex justify-end">
  <div class="bg-white w-full max-w-3xl h-full overflow-y-auto p-6 shadow-2xl space-y-5">
    <div class="flex items-center justify-between border-b border-slate-200 pb-4">
      <div>
        <h2 id="sqModalTitle" class="text-lg font-extrabold text-[#0A3D2E]">Add PYQ Question</h2>
        <p class="text-xs text-slate-500">Linked to Exam &rarr; Sub-Exam &rarr; Year Paper with bilingual EN/HI support.</p>
      </div>
      <button type="button" onclick="closeSingleQModal()" class="w-8 h-8 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] font-bold">&times;</button>
    </div>

    <form id="singleQForm" onsubmit="saveSingleQuestion(event)" class="space-y-4 text-xs">
      <input type="hidden" id="sq-id" value="0">

      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 bg-slate-50 p-3.5 rounded-xl border border-slate-200">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Category</label>
          <select id="sq-cat" onchange="onModalCatChange()" class="w-full rounded-lg border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]"></select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sub-Exam</label>
          <select id="sq-sub" onchange="onModalSubChange()" class="w-full rounded-lg border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]"></select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Year-Wise Paper *</label>
          <select id="sq-paper" required class="w-full rounded-lg border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]"></select>
        </div>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-end">
        <div class="sm:col-span-2">
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Q. No</label>
          <input id="sq-qnum" placeholder="Auto (Q1)" class="w-full rounded-lg border border-slate-200 p-2 font-bold">
        </div>
        <div class="sm:col-span-5">
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Subject (7 Core) *</label>
          <div class="flex gap-1.5">
            <select id="sq-subj" required class="flex-1 rounded-lg border border-slate-200 p-2 bg-white font-bold text-[#0A3D2E]"></select>
            <button type="button" id="sq-auto-btn" onclick="autoDetectSingleSubject()" class="px-2.5 py-2 rounded-lg bg-emerald-50 hover:bg-emerald-100 border border-emerald-200 text-emerald-800 font-bold shrink-0">
              Auto-Detect
            </button>
          </div>
        </div>
        <div class="sm:col-span-3">
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Type</label>
          <select id="sq-type" class="w-full rounded-lg border border-slate-200 p-2 bg-white font-bold">
            <option value="MCQ">MCQ</option>
            <option value="ASSERTION_REASON">ASSERTION_REASON</option>
            <option value="MATCH_FOLLOWING">MATCH_FOLLOWING</option>
          </select>
        </div>
        <div class="sm:col-span-2">
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Correct</label>
          <select id="sq-correct" class="w-full rounded-lg border border-slate-200 p-2 bg-white font-bold">
            <option value="A">A</option><option value="B">B</option><option value="C">C</option><option value="D">D</option>
          </select>
        </div>
      </div>

      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Question Stem (English) *</label>
          <textarea id="sq-qen" required rows="4" class="w-full rounded-xl border border-slate-200 p-2.5 leading-relaxed"></textarea>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">प्रश्न (हिंदी)</label>
          <textarea id="sq-qhi" rows="4" class="w-full rounded-xl border border-slate-200 p-2.5 leading-relaxed"></textarea>
        </div>
      </div>

      <!-- Question Image Toggle -->
      <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
        <label class="inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-slate-100 border border-slate-200 text-[#0A3D2E] font-bold cursor-pointer">
          <input type="checkbox" id="sq-has-images" onchange="toggleQuestionImagesPanel()" class="h-3.5 w-3.5 accent-[#0A3D2E]">
          <span>This question / options have images</span>
        </label>
      </div>

      <!-- Question Image (URL / Path or Upload + Live Preview) -->
      <div id="sq-qimg-panel" class="hidden p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-3">
        <div class="space-y-1.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="text-[10px] font-bold uppercase text-slate-600">Question Image — English (Optional)</label>
            <label class="px-2.5 py-1 rounded-lg bg-[#0A3D2E] hover:bg-emerald-900 text-white text-[10px] font-bold cursor-pointer">
              Upload EN Image
              <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadSingleFieldImage(this, 'sq-qimg', 'sq-qimg-prev')">
            </label>
          </div>
          <div class="flex gap-2">
            <input id="sq-qimg" oninput="updateImgPreview('sq-qimg', 'sq-qimg-prev')" placeholder="uploads/questions/2026/diagram_en.png or https://..." class="flex-1 rounded-lg border border-slate-200 p-2 bg-white">
            <button type="button" onclick="clearImgField('sq-qimg', 'sq-qimg-prev')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-500 hover:text-rose-600 font-bold">Clear</button>
          </div>
          <div id="sq-qimg-prev" class="hidden pt-1"></div>
        </div>
        <div class="space-y-1.5 pt-2 border-t border-slate-200">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <label class="text-[10px] font-bold uppercase text-slate-600">Question Image — Hindi / हिंदी (Optional)</label>
            <label class="px-2.5 py-1 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-[10px] font-bold cursor-pointer">
              Upload HI Image
              <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadSingleFieldImage(this, 'sq-qimg-hi', 'sq-qimg-hi-prev')">
            </label>
          </div>
          <div class="flex gap-2">
            <input id="sq-qimg-hi" oninput="updateImgPreview('sq-qimg-hi', 'sq-qimg-hi-prev')" placeholder="uploads/questions/2026/diagram_hi.png or https://..." class="flex-1 rounded-lg border border-slate-200 p-2 bg-white">
            <button type="button" onclick="clearImgField('sq-qimg-hi', 'sq-qimg-hi-prev')" class="px-2.5 py-1 rounded-lg bg-white border border-slate-200 text-slate-500 hover:text-rose-600 font-bold">Clear</button>
          </div>
          <div id="sq-qimg-hi-prev" class="hidden pt-1"></div>
        </div>
      </div>

      <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
        <div class="font-bold text-[#0A3D2E]">Options (A, B, C, D)</div>
        <label id="sq-img-opts-toggle-wrap" class="hidden inline-flex items-center gap-2 px-3 py-1.5 rounded-lg bg-amber-50 border border-amber-200 text-amber-900 font-bold cursor-pointer">
          <input type="checkbox" id="sq-has-img-opts" onchange="toggleImageOptionsMode()" class="h-3.5 w-3.5 accent-[#F97316]">
          <span>Image-Based Options (2&times;2 Grid Mode)</span>
        </label>
      </div>

      <div class="grid sm:grid-cols-2 gap-3">
        <div class="space-y-1.5">
          <div class="font-bold text-[#0A3D2E]">Options (English)</div>
          <input id="sq-oa-en" required placeholder="Option A (EN)" class="sq-opt-en w-full rounded-lg border border-slate-200 p-2">
          <input id="sq-ob-en" required placeholder="Option B (EN)" class="sq-opt-en w-full rounded-lg border border-slate-200 p-2">
          <input id="sq-oc-en" required placeholder="Option C (EN)" class="sq-opt-en w-full rounded-lg border border-slate-200 p-2">
          <input id="sq-od-en" required placeholder="Option D (EN)" class="sq-opt-en w-full rounded-lg border border-slate-200 p-2">
        </div>
        <div class="space-y-1.5">
          <div class="font-bold text-[#0A3D2E]">Options (हिंदी)</div>
          <input id="sq-oa-hi" placeholder="विकल्प A (HI)" class="w-full rounded-lg border border-slate-200 p-2">
          <input id="sq-ob-hi" placeholder="विकल्प B (HI)" class="w-full rounded-lg border border-slate-200 p-2">
          <input id="sq-oc-hi" placeholder="विकल्प C (HI)" class="w-full rounded-lg border border-slate-200 p-2">
          <input id="sq-od-hi" placeholder="विकल्प D (HI)" class="w-full rounded-lg border border-slate-200 p-2">
        </div>
      </div>

      <!-- Option Images (Optional A-D) -->
      <div id="sq-oimg-panel" class="hidden p-3.5 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
        <div class="text-[10px] font-bold uppercase text-slate-600">Option Images (Optional — URL/Path or Upload)</div>
        <div class="grid sm:grid-cols-2 gap-2.5">
          <?php foreach (['a' => 'A', 'b' => 'B', 'c' => 'C', 'd' => 'D'] as $lk => $uk): ?>
            <div class="bg-white p-2.5 rounded-lg border border-slate-200 space-y-1.5">
              <div class="flex items-center justify-between gap-2">
                <span class="font-bold text-[#0A3D2E]">Option <?= $uk ?> Image</span>
                <label class="px-2 py-0.5 rounded bg-slate-100 hover:bg-[#0A3D2E] hover:text-white text-[10px] font-bold cursor-pointer transition">
                  Upload
                  <input type="file" accept="image/png,image/jpeg,image/webp,image/gif" class="hidden" onchange="uploadSingleFieldImage(this, 'sq-o<?= $lk ?>-img', 'sq-o<?= $lk ?>-img-prev')">
                </label>
              </div>
              <input id="sq-o<?= $lk ?>-img" oninput="updateImgPreview('sq-o<?= $lk ?>-img', 'sq-o<?= $lk ?>-img-prev')" placeholder="uploads/questions/..." class="w-full rounded border border-slate-200 p-1.5 text-[11px]">
              <div id="sq-o<?= $lk ?>-img-prev" class="hidden"></div>
            </div>
          <?php endforeach; ?>
        </div>
      </div>

      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Explanation (EN)</label>
          <textarea id="sq-exp-en" rows="2" class="w-full rounded-xl border border-slate-200 p-2"></textarea>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">व्याख्या (हिंदी)</label>
          <textarea id="sq-exp-hi" rows="2" class="w-full rounded-xl border border-slate-200 p-2"></textarea>
        </div>
      </div>

      <div class="flex justify-end gap-2 pt-3 border-t border-slate-200">
        <button type="button" onclick="closeSingleQModal()" class="px-4 py-2 rounded-xl bg-slate-100 text-[#0A3D2E] font-bold">Cancel</button>
        <button type="submit" id="sq-save-btn" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold shadow-xs">Save Question</button>
      </div>
    </form>
  </div>
</div>

<!-- Bulk Upload Modal (Tab A: CSV / Excel, Tab B: PDF Upload) -->
<div id="bulkUploadModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-3xl w-full max-h-[90vh] flex flex-col shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
      <div>
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Batch Question Importer</div>
        <h3 class="text-lg font-extrabold text-[#0A3D2E]">Bulk Upload (CSV / Excel / PDF)</h3>
      </div>
      <button type="button" onclick="document.getElementById('bulkUploadModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-[#0A3D2E] font-bold">&times;</button>
    </div>

    <div class="p-6 overflow-y-auto space-y-4 text-xs">
      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Target Year-Wise Paper *</label>
        <select id="bulk-paper-id" class="w-full rounded-xl border border-slate-200 p-2.5 bg-white font-bold text-[#0A3D2E]"></select>
      </div>

      <div class="flex gap-2 border-b border-slate-200 pb-2">
        <button type="button" id="tabBtnCsv" onclick="switchBulkTab('csv')" class="px-4 py-2 rounded-lg bg-[#0A3D2E] text-white font-extrabold">Tab A: CSV / Excel (.csv, .xlsx)</button>
        <button type="button" id="tabBtnPdf" onclick="switchBulkTab('pdf')" class="px-4 py-2 rounded-lg bg-slate-100 text-slate-600 font-extrabold">Tab B: PDF Question Paper (.pdf)</button>
      </div>

      <div id="bulkTabCsv" class="space-y-4">
        <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 space-y-2.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-bold text-[#0A3D2E]">Upload .CSV or .XLSX File (UTF-8)</span>
            <button type="button" onclick="downloadHierarchyCsvTemplate()" class="px-3 py-1 rounded-lg bg-white border border-emerald-300 text-[#0A3D2E] font-bold hover:bg-emerald-50">
              Download Sample CSV Template
            </button>
          </div>
          <input type="file" id="bulkFileInput" accept=".csv,.xlsx,.xls" onchange="handleBulkSpreadsheet(this)" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-[#0A3D2E] file:text-white file:font-bold">
          <p class="text-[11px] text-slate-500">
            Required: <code class="bg-white px-1 py-0.5 rounded border">paper_year, sub_exam, subject, question_en, question_hi, opt_a_en..opt_d_hi, correct_option, explanation_en, explanation_hi</code><br>
            Optional images: <code class="bg-white px-1 py-0.5 rounded border">question_image, option_a_image, option_b_image, option_c_image, option_d_image, has_image_options</code>
          </p>
        </div>

        <div id="csvPlaceholderWarnBanner" class="hidden p-3 rounded-xl bg-amber-50 border border-amber-300 text-amber-900 text-[11px] font-semibold"></div>

        <div id="csvPreviewWrap" class="hidden border border-slate-200 rounded-xl overflow-hidden">
          <div class="px-3.5 py-2 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
            <span class="font-extrabold text-[#0A3D2E]">Preview &amp; Auto-Subject Classification (<span id="csvPreviewCount">0</span> rows)</span>
          </div>
          <div id="csvPreviewRows" class="max-h-56 overflow-y-auto divide-y divide-slate-100"></div>
        </div>

        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="submitBulkCsvUpload()" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold">
            Import All Questions &rarr;
          </button>
        </div>
      </div>

      <div id="bulkTabPdf" class="hidden space-y-4">
        <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 space-y-2">
          <label class="block font-bold text-[#0A3D2E]">Attach Official Question Paper PDF (.pdf)</label>
          <input type="file" id="bulkPdfInput" accept=".pdf,application/pdf" class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-[#0A3D2E] file:text-white file:font-bold">
          <p class="text-[11px] text-slate-500">Attaches the PDF as a digital asset on the Year-Wise Paper and optionally imports pasted questions below.</p>
        </div>
        <div>
          <label class="block font-bold text-[#0A3D2E] mb-1">Quick Paste Questions (Optional — 1 per line)</label>
          <textarea id="pdfPasteQuestions" rows="5" placeholder="Paste extracted questions from the PDF (one per line)..." class="w-full rounded-xl border border-slate-200 p-3"></textarea>
        </div>
        <div class="flex justify-end gap-2 pt-2">
          <button type="button" onclick="submitBulkPdfUpload()" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold">
            Upload PDF &amp; Stage Questions &rarr;
          </button>
        </div>
      </div>
    </div>
  </div>
</div>

<!-- Quick Preview Modal -->
<div id="viewQModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-2xl w-full p-6 shadow-2xl space-y-4 text-xs">
    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
      <div id="vqMeta" class="font-extrabold text-[#0A3D2E] text-sm"></div>
      <button type="button" onclick="document.getElementById('viewQModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <div id="vqBody" class="space-y-3 max-h-[65vh] overflow-y-auto"></div>
  </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/xlsx@0.18.5/dist/xlsx.full.min.js"></script>
<script>
  const CORE_SUBJECTS = [
    'History', 'Polity', 'Geography', 'Economy', 'Science and Technology', 'Environment', 'Current Affairs',
    'Decision Making', 'English Comprehension', 'Logical Reasoning', 'Comprehension', 'Reading Comprehension',
    'Quantitative Aptitude', 'Data Interpretation'
  ];
  const SUBJECT_PILL_CLS = {
    'History': 'bg-amber-100 text-amber-800 border-amber-200',
    'Polity': 'bg-blue-100 text-blue-800 border-blue-200',
    'Geography': 'bg-emerald-100 text-emerald-800 border-emerald-200',
    'Economy': 'bg-purple-100 text-purple-800 border-purple-200',
    'Science and Technology': 'bg-cyan-100 text-cyan-800 border-cyan-200',
    'Environment': 'bg-teal-100 text-teal-800 border-teal-200',
    'Current Affairs': 'bg-rose-100 text-rose-800 border-rose-200',
    'Decision Making': 'bg-indigo-100 text-indigo-800 border-indigo-200',
    'English Comprehension': 'bg-sky-100 text-sky-800 border-sky-200',
    'Logical Reasoning': 'bg-violet-100 text-violet-800 border-violet-200',
    'Comprehension': 'bg-lime-100 text-lime-800 border-lime-200',
    'Reading Comprehension': 'bg-lime-100 text-lime-800 border-lime-200',
    'Quantitative Aptitude': 'bg-orange-100 text-orange-800 border-orange-200',
    'Data Interpretation': 'bg-fuchsia-100 text-fuchsia-800 border-fuchsia-200',
  };

  let qb = { categories: [], subExams: [], papers: [], questions: [], selectedIds: new Set(), csvRows: [], timer: null };

  async function hFetch(action, options = {}) {
    const isFormData = options.body instanceof FormData;
    const headers = { 'X-CSRF-Token': CSRF_TOKEN };
    if (!isFormData) headers['Content-Type'] = 'application/json';
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const q = options.query ? '&' + options.query : '';
    const res = await fetch(`../api/hierarchy_api.php?action=${encodeURIComponent(action)}${q}`, {
      method: options.method || 'GET',
      credentials: 'same-origin',
      headers,
      body: options.body ? (isFormData ? options.body : JSON.stringify(options.body)) : undefined,
    });
    const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
    if (!res.ok || data.success === false) throw new Error(data.error || 'Request failed');
    return data;
  }

  async function initQB() {
    try {
      const [tree, papersRes] = await Promise.all([hFetch('tree'), hFetch('papers/list')]);
      qb.categories = tree.categories || [];
      qb.subExams = tree.sub_exams || [];
      qb.papers = papersRes.papers || [];

      const dynamicSubjects = Array.from(new Set([
        ...CORE_SUBJECTS,
        ...((tree.subjects || []).map(s => String(s.name || '').trim()).filter(Boolean))
      ]));
      const subjOpts = dynamicSubjects.map(s => `<option value="${escapeHtml(s)}">${escapeHtml(s)}</option>`).join('');
      document.getElementById('fltSubj').innerHTML = `<option value="">Subject</option>${subjOpts}`;
      document.getElementById('sq-subj').innerHTML = subjOpts;
      document.getElementById('bulkSubjectSelect').innerHTML = `<option value="">Change Subject...</option>${subjOpts}`;

      const catOpts = qb.categories.map(c => `<option value="${c.id}">${escapeHtml(c.exam_name)}</option>`).join('');
      document.getElementById('fltCat').innerHTML = `<option value="">All Exams</option>${catOpts}`;
      document.getElementById('sq-cat').innerHTML = catOpts;
      document.getElementById('bulk-paper-id').innerHTML = qb.papers.map(p => `<option value="${p.id}">${escapeHtml(p.paper_title)} (${escapeHtml(p.exam_code)} • ${escapeHtml(p.sub_exam_code)})</option>`).join('');

      const urlPaperId = new URLSearchParams(window.location.search).get('paper_id') || '';
      if (urlPaperId) {
        const pObj = qb.papers.find(p => String(p.id) === urlPaperId);
        if (pObj) {
          document.getElementById('fltCat').value = String(pObj.exam_category_id);
          onFltCatChange(String(pObj.sub_exam_id), String(pObj.id));
          return;
        }
      }
      onFltCatChange();
    } catch (err) {
      const tbody = document.getElementById('qbTbody');
      if (tbody) {
        tbody.innerHTML = `<tr><td colspan="7" class="p-8 text-center text-rose-600 font-bold">Failed to load questions: ${escapeHtml(err.message || 'Server error')}</td></tr>`;
      }
    }
  }

  function resetFilters() {
    document.getElementById('fltSearch').value = '';
    document.getElementById('fltCat').value = '';
    document.getElementById('fltSubj').value = '';
    document.getElementById('fltStatus').value = '';
    onFltCatChange();
  }

  function onFltCatChange(preSub = '', prePaper = '') {
    const catId = Number(document.getElementById('fltCat').value || 0);
    const subs = catId ? qb.subExams.filter(s => Number(s.exam_category_id) === catId) : qb.subExams;
    const fltSub = document.getElementById('fltSub');
    fltSub.innerHTML = `<option value="">All Sub-Exams</option>` + subs.map(s => `<option value="${s.id}">${escapeHtml(s.sub_exam_code)} — ${escapeHtml(s.sub_exam_full_name)}</option>`).join('');
    if (preSub) fltSub.value = preSub;
    onFltSubChange(prePaper);
  }

  function onFltSubChange(prePaper = '') {
    const catId = Number(document.getElementById('fltCat').value || 0);
    const subId = Number(document.getElementById('fltSub').value || 0);
    const papers = qb.papers.filter(p => (!catId || Number(p.exam_category_id) === catId) && (!subId || Number(p.sub_exam_id) === subId));
    const fltPaper = document.getElementById('fltPaper');
    fltPaper.innerHTML = `<option value="">All Year Papers</option>` + papers.map(p => `<option value="${p.id}">${escapeHtml(p.paper_title)}</option>`).join('');
    if (prePaper) fltPaper.value = prePaper;
    loadQuestionsTable();
  }

  function debounceLoad() {
    clearTimeout(qb.timer);
    qb.timer = setTimeout(loadQuestionsTable, 220);
  }

  async function loadQuestionsTable() {
    const params = new URLSearchParams();
    const cat = document.getElementById('fltCat').value;
    const sub = document.getElementById('fltSub').value;
    const pap = document.getElementById('fltPaper').value;
    const subj = document.getElementById('fltSubj').value;
    const st = document.getElementById('fltStatus').value;
    const q = document.getElementById('fltSearch').value.trim();
    if (cat) params.set('exam_category_id', cat);
    if (sub) params.set('sub_exam_id', sub);
    if (pap) params.set('paper_id', pap);
    if (subj) params.set('subject_name', subj);
    if (st) params.set('status', st);
    if (q) params.set('q', q);

    const data = await hFetch('questions/list', { query: params.toString() });
    qb.questions = data.questions || [];
    qb.selectedIds.clear();
    syncBulkBar();

    const total = qb.questions.length;
    const pubCount = qb.questions.filter(x => x.status === 'published').length;
    document.getElementById('kpiTotalQ').textContent = String(total);
    document.getElementById('kpiPubQ').textContent = String(pubCount);
    document.getElementById('kpiDraftQ').textContent = String(total - pubCount);

    const tbody = document.getElementById('qTableBody');
    if (!total) {
      tbody.innerHTML = '<tr><td colspan="7" class="p-10 text-center text-slate-400">No questions match your filters. Click "+ Add PYQ" or "Bulk Import" above.</td></tr>';
      return;
    }

    tbody.innerHTML = qb.questions.map(row => {
      const pillCls = SUBJECT_PILL_CLS[row.subject_name] || 'bg-slate-100 text-slate-700 border-slate-200';
      const stCls = row.status === 'published' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800';
      const hasHi = !!(row.question_hi && row.question_hi.trim());
      const hasImg = !!(row.question_image || Number(row.has_image_options || 0) === 1 || row.option_a_image || row.option_b_image || row.option_c_image || row.option_d_image);
      const hasPlaceholder = Array.isArray(row.placeholder_warnings) && row.placeholder_warnings.length > 0;
      return `
        <tr class="hover:bg-slate-50/80 transition ${hasPlaceholder ? 'bg-amber-50/40' : ''}">
          <td class="p-3.5"><input type="checkbox" class="q-chk w-4 h-4 rounded accent-[#F97316]" data-id="${row.id}" onchange="toggleRow(${row.id}, this.checked)"></td>
          <td class="p-3.5 font-mono font-bold text-slate-500">#${row.id} <span class="text-[#0A3D2E]">(${escapeHtml(row.question_number)})</span></td>
          <td class="p-3.5">
            <div class="font-bold text-[#0A3D2E]">${escapeHtml(row.exam_code)} &gt; ${escapeHtml(row.sub_exam_code)}</div>
            <div class="text-[11px] text-slate-500">${row.paper_year} Paper</div>
          </td>
          <td class="p-3.5">
            <span class="inline-block px-2.5 py-0.5 rounded-full border text-[11px] font-bold ${pillCls}">${escapeHtml(row.subject_name)}</span>
          </td>
          <td class="p-3.5 max-w-md">
            <div class="flex flex-wrap items-center gap-1.5 mb-0.5">
              <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 text-[9px] font-extrabold">EN</span>
              ${hasHi ? '<span class="px-1.5 py-0.2 rounded bg-amber-100 text-amber-800 text-[9px] font-extrabold">HI</span>' : ''}
              ${hasImg ? '<span class="px-1.5 py-0.2 rounded bg-sky-100 text-sky-800 text-[9px] font-extrabold">IMG</span>' : ''}
              ${hasPlaceholder ? `<span title="${escapeHtml(row.placeholder_warnings.join(' '))}" class="px-1.5 py-0.2 rounded bg-rose-100 text-rose-700 text-[9px] font-extrabold">⚠ Placeholder</span>` : ''}
            </div>
            <div class="line-clamp-2 font-semibold text-slate-800 leading-relaxed">${escapeHtml(row.question_en)}</div>
            ${hasHi ? `<div class="line-clamp-1 text-[11px] text-slate-500 mt-0.5">${escapeHtml(row.question_hi)}</div>` : ''}
          </td>
          <td class="p-3.5"><span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold ${stCls}">${escapeHtml(row.status)}</span></td>
          <td class="p-3.5 whitespace-nowrap text-right space-x-1">
            <button type="button" onclick="viewQ(${row.id})" class="px-2 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-800 font-bold">Preview</button>
            <button type="button" onclick="openSingleQModal(${row.id})" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 text-[#0A3D2E] font-bold">Edit</button>
            <button type="button" onclick="duplicateQ(${row.id})" class="px-2 py-1 rounded-lg bg-indigo-50 hover:bg-indigo-100 text-indigo-700 font-bold">Clone</button>
            <button type="button" onclick="deleteQ(${row.id})" class="px-2 py-1 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 font-bold">Delete</button>
          </td>
        </tr>
      `;
    }).join('');
  }

  function toggleRow(id, checked) {
    if (checked) qb.selectedIds.add(id); else qb.selectedIds.delete(id);
    syncBulkBar();
  }

  function toggleSelectAll(checked) {
    qb.selectedIds.clear();
    document.querySelectorAll('.q-chk').forEach(cb => {
      cb.checked = checked;
      if (checked) qb.selectedIds.add(Number(cb.dataset.id));
    });
    syncBulkBar();
  }

  function syncBulkBar() {
    const bar = document.getElementById('bulkActionBar');
    document.getElementById('bulkSelCount').textContent = String(qb.selectedIds.size);
    bar.classList.toggle('hidden', qb.selectedIds.size === 0);
  }

  async function applyBulkSubject() {
    const ids = Array.from(qb.selectedIds);
    const subject_name = document.getElementById('bulkSubjectSelect').value;
    if (!ids.length || !subject_name) return showToast('Select questions and a subject.', 'warn');
    await hFetch('questions/bulk_subject', { method: 'POST', body: { ids, subject_name } });
    showToast(`Updated ${ids.length} question(s) to ${subject_name}.`);
    await loadQuestionsTable();
  }

  async function applyBulkStatus(status) {
    const ids = Array.from(qb.selectedIds);
    if (!ids.length) return;
    await Promise.all(ids.map(id => hFetch('questions/status', { method: 'POST', body: { id, status } })));
    showToast(`${ids.length} question(s) marked as ${status}.`);
    await loadQuestionsTable();
  }

  async function applyBulkDelete() {
    const ids = Array.from(qb.selectedIds);
    if (!ids.length || !confirm(`Delete ${ids.length} selected question(s)?`)) return;
    await hFetch('questions/bulk_delete', { method: 'POST', body: { ids } });
    showToast(`Deleted ${ids.length} question(s).`);
    await loadQuestionsTable();
  }

  // ---- Single Question Modal ----
  function onModalCatChange(preSub = '', prePaper = '') {
    const catId = Number(document.getElementById('sq-cat').value);
    const subs = qb.subExams.filter(s => Number(s.exam_category_id) === catId);
    const sel = document.getElementById('sq-sub');
    sel.innerHTML = subs.map(s => `<option value="${s.id}">${escapeHtml(s.sub_exam_code)} — ${escapeHtml(s.sub_exam_full_name)}</option>`).join('');
    if (preSub) sel.value = preSub;
    onModalSubChange(prePaper);
  }

  function onModalSubChange(prePaper = '') {
    const subId = Number(document.getElementById('sq-sub').value);
    const papers = qb.papers.filter(p => Number(p.sub_exam_id) === subId);
    const sel = document.getElementById('sq-paper');
    sel.innerHTML = papers.map(p => `<option value="${p.id}">${escapeHtml(p.paper_title)}</option>`).join('');
    if (prePaper) sel.value = prePaper;
  }

  async function openSingleQModal(editId = 0, cloneFromId = 0) {
    document.getElementById('singleQForm').reset();
    document.getElementById('sq-id').value = String(editId);
    const targetFetchId = editId > 0 ? editId : cloneFromId;
    if (targetFetchId > 0) {
      document.getElementById('sqModalTitle').textContent = editId > 0 ? `Edit Question #${editId}` : 'Duplicate Question';
      const res = await hFetch('questions/get', { query: `id=${targetFetchId}` });
      const q = res.question;
      document.getElementById('sq-cat').value = String(q.exam_category_id);
      onModalCatChange(String(q.sub_exam_id), String(q.paper_id));
      document.getElementById('sq-qnum').value = editId > 0 ? (q.question_number || '') : '';
      const subjVal = q.subject_name || 'Current Affairs';
      const subjSel = document.getElementById('sq-subj');
      if (subjSel && !Array.from(subjSel.options).some(o => o.value === subjVal)) {
        const opt = document.createElement('option');
        opt.value = subjVal;
        opt.textContent = subjVal;
        subjSel.appendChild(opt);
      }
      subjSel.value = subjVal;
      document.getElementById('sq-type').value = q.question_type || 'MCQ';
      document.getElementById('sq-correct').value = q.correct_option || 'A';
      document.getElementById('sq-qen').value = q.question_en || '';
      document.getElementById('sq-qhi').value = q.question_hi || '';
      const opts = q.options || {};
      document.getElementById('sq-oa-en').value = opts.en?.A || '';
      document.getElementById('sq-ob-en').value = opts.en?.B || '';
      document.getElementById('sq-oc-en').value = opts.en?.C || '';
      document.getElementById('sq-od-en').value = opts.en?.D || '';
      document.getElementById('sq-oa-hi').value = opts.hi?.A || '';
      document.getElementById('sq-ob-hi').value = opts.hi?.B || '';
      document.getElementById('sq-oc-hi').value = opts.hi?.C || '';
      document.getElementById('sq-od-hi').value = opts.hi?.D || '';
      document.getElementById('sq-exp-en').value = q.explanation_en || '';
      document.getElementById('sq-exp-hi').value = q.explanation_hi || '';
      document.getElementById('sq-qimg').value = q.question_image || q.image_path || '';
      document.getElementById('sq-qimg-hi').value = q.image_hi || q.question_image_hi || '';
      document.getElementById('sq-oa-img').value = q.option_a_image || '';
      document.getElementById('sq-ob-img').value = q.option_b_image || '';
      document.getElementById('sq-oc-img').value = q.option_c_image || '';
      document.getElementById('sq-od-img').value = q.option_d_image || '';
      document.getElementById('sq-has-img-opts').checked = Number(q.has_image_options || 0) === 1;
      document.getElementById('sq-has-images').checked = !!(
        (q.question_image || q.image_path || '').trim() ||
        (q.image_hi || q.question_image_hi || '').trim() ||
        (q.option_a_image || '').trim() || (q.option_b_image || '').trim() ||
        (q.option_c_image || '').trim() || (q.option_d_image || '').trim() ||
        Number(q.has_image_options || 0) === 1
      );
    } else {
      document.getElementById('sqModalTitle').textContent = 'Add PYQ Question';
      const fltCat = document.getElementById('fltCat').value;
      const fltSub = document.getElementById('fltSub').value;
      const fltPaper = document.getElementById('fltPaper').value;
      if (fltCat) document.getElementById('sq-cat').value = fltCat;
      onModalCatChange(fltSub, fltPaper);
      document.getElementById('sq-has-images').checked = false;
    }
    toggleQuestionImagesPanel();
    toggleImageOptionsMode();
    ['sq-qimg', 'sq-qimg-hi', 'sq-oa-img', 'sq-ob-img', 'sq-oc-img', 'sq-od-img'].forEach(id => updateImgPreview(id, id + '-prev'));
    document.getElementById('singleQDrawer').classList.remove('hidden');
  }

  function toggleQuestionImagesPanel() {
    const show = !!document.getElementById('sq-has-images')?.checked;
    document.getElementById('sq-qimg-panel')?.classList.toggle('hidden', !show);
    document.getElementById('sq-oimg-panel')?.classList.toggle('hidden', !show);
    document.getElementById('sq-img-opts-toggle-wrap')?.classList.toggle('hidden', !show);
    if (!show) {
      const chk = document.getElementById('sq-has-img-opts');
      if (chk) chk.checked = false;
      toggleImageOptionsMode();
    }
  }

  function resolveAdminImgSrc(val) {
    const v = String(val || '').trim();
    if (!v) return '';
    if (/^(https?:\/\/|data:|\/)/i.test(v)) return v;
    return '../' + v;
  }

  function updateImgPreview(inputId, prevId) {
    const val = document.getElementById(inputId)?.value.trim() || '';
    const prev = document.getElementById(prevId);
    if (!prev) return;
    if (!val) {
      prev.innerHTML = '';
      prev.classList.add('hidden');
      return;
    }
    const src = resolveAdminImgSrc(val);
    prev.classList.remove('hidden');
    prev.innerHTML = `<img src="${escapeHtml(src)}" alt="Preview" class="max-h-28 rounded-lg border border-slate-200 bg-white p-1" onerror="this.outerHTML='<div class=&quot;text-[10px] text-rose-600 font-bold&quot;>Image failed to load</div>'">`;
  }

  function clearImgField(inputId, prevId) {
    const inp = document.getElementById(inputId);
    if (inp) inp.value = '';
    updateImgPreview(inputId, prevId);
  }

  function toggleImageOptionsMode() {
    const isImgMode = !!document.getElementById('sq-has-img-opts')?.checked;
    document.querySelectorAll('.sq-opt-en').forEach(inp => {
      inp.required = !isImgMode;
    });
  }

  async function uploadSingleFieldImage(fileInput, targetInputId, prevId) {
    const file = fileInput.files?.[0];
    if (!file) return;
    const fd = new FormData();
    fd.append('image', file);
    try {
      const res = await hFetch('questions/upload_image', { method: 'POST', body: fd });
      document.getElementById(targetInputId).value = res.path;
      updateImgPreview(targetInputId, prevId);
      showToast('Image uploaded!');
    } catch (err) {
      showToast(err.message || 'Image upload failed.', 'warn');
    } finally {
      fileInput.value = '';
    }
  }

  function duplicateQ(id) { openSingleQModal(0, id); }
  function closeSingleQModal() { document.getElementById('singleQDrawer').classList.add('hidden'); }

  async function autoDetectSingleSubject() {
    const qEn = document.getElementById('sq-qen').value.trim();
    const qHi = document.getElementById('sq-qhi').value.trim();
    if (!qEn && !qHi) return showToast('Enter question text first.', 'warn');
    const res = await hFetch('classify_subject', { method: 'POST', body: { question_en: qEn, question_hi: qHi } });
    document.getElementById('sq-subj').value = res.subject;
    showToast(`Auto-detected: ${res.subject} (${Math.round((res.confidence || 0.8) * 100)}%)`);
  }

  async function saveSingleQuestion(e, confirmWarnings = false) {
    if (e) e.preventDefault();
    const body = {
      id: Number(document.getElementById('sq-id').value || 0),
      paper_id: Number(document.getElementById('sq-paper').value),
      question_number: document.getElementById('sq-qnum').value.trim(),
      subject_name: document.getElementById('sq-subj').value,
      question_type: document.getElementById('sq-type').value,
      correct_option: document.getElementById('sq-correct').value,
      question_en: document.getElementById('sq-qen').value.trim(),
      question_hi: document.getElementById('sq-qhi').value.trim(),
      question_image: document.getElementById('sq-qimg').value.trim(),
      question_image_hi: document.getElementById('sq-qimg-hi').value.trim(),
      option_a_image: document.getElementById('sq-oa-img').value.trim(),
      option_b_image: document.getElementById('sq-ob-img').value.trim(),
      option_c_image: document.getElementById('sq-oc-img').value.trim(),
      option_d_image: document.getElementById('sq-od-img').value.trim(),
      has_image_options: document.getElementById('sq-has-img-opts').checked ? 1 : 0,
      options: {
        en: { A: document.getElementById('sq-oa-en').value.trim(), B: document.getElementById('sq-ob-en').value.trim(), C: document.getElementById('sq-oc-en').value.trim(), D: document.getElementById('sq-od-en').value.trim() },
        hi: { A: document.getElementById('sq-oa-hi').value.trim(), B: document.getElementById('sq-ob-hi').value.trim(), C: document.getElementById('sq-oc-hi').value.trim(), D: document.getElementById('sq-od-hi').value.trim() },
      },
      explanation_en: document.getElementById('sq-exp-en').value.trim(),
      explanation_hi: document.getElementById('sq-exp-hi').value.trim(),
      confirm_publish_with_warnings: confirmWarnings,
    };
    const headers = { 'X-CSRF-Token': CSRF_TOKEN, 'Content-Type': 'application/json' };
    const token = Auth.getToken();
    if (token) headers['Authorization'] = `Bearer ${token}`;
    const res = await fetch('../api/hierarchy_api.php?action=' + encodeURIComponent('questions/save'), {
      method: 'POST', credentials: 'same-origin', headers, body: JSON.stringify(body),
    });
    const data = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
    if (data.warning_confirm_required && !confirmWarnings) {
      if (confirm('Placeholder Validation Warning:\n\n' + (data.warnings || []).join('\n') + '\n\nPublish anyway?')) {
        return saveSingleQuestion(null, true);
      }
      return;
    }
    if (!res.ok || data.success === false) {
      return showToast(data.error || 'Failed to save question.', 'warn');
    }
    closeSingleQModal();
    showToast(body.id ? 'Question updated!' : 'Question saved!');
    await loadQuestionsTable();
  }

  async function deleteQ(id) {
    if (!confirm(`Delete question #${id}?`)) return;
    await hFetch('questions/delete', { method: 'POST', body: { id } });
    showToast('Question deleted.');
    await loadQuestionsTable();
  }

  function viewQ(id) {
    const q = qb.questions.find(x => Number(x.id) === Number(id));
    if (!q) return;
    document.getElementById('vqMeta').textContent = `#${q.id} (${q.question_number}) • ${q.exam_code} > ${q.sub_exam_code} > ${q.paper_year} • ${q.subject_name}`;
    const opts = q.options || {};
    const qImg = q.question_image || q.image_path || '';
    const optImgs = { A: q.option_a_image || '', B: q.option_b_image || '', C: q.option_c_image || '', D: q.option_d_image || '' };
    document.getElementById('vqBody').innerHTML = `
      <div class="font-semibold text-slate-900 whitespace-pre-line leading-relaxed">${escapeHtml(q.question_en)}</div>
      ${q.question_hi ? `<div class="text-slate-700 bg-amber-50/50 p-3 rounded-xl leading-relaxed">${escapeHtml(q.question_hi)}</div>` : ''}
      ${qImg ? `<div><img src="${escapeHtml(resolveAdminImgSrc(qImg))}" class="max-h-48 rounded-xl border border-slate-200" alt="Question diagram"></div>` : ''}
      <div class="space-y-1.5">
        ${['A','B','C','D'].map(k => `
          <div class="p-2.5 rounded-xl border ${q.correct_option === k ? 'bg-emerald-50 border-emerald-300 font-bold' : 'border-slate-200'}">
            <div>${k}. ${escapeHtml(opts.en?.[k] || '')} ${opts.hi?.[k] ? ' / ' + escapeHtml(opts.hi[k]) : ''}</div>
            ${optImgs[k] ? `<img src="${escapeHtml(resolveAdminImgSrc(optImgs[k]))}" class="max-h-24 mt-1.5 rounded border border-slate-200" alt="Option ${k}">` : ''}
          </div>
        `).join('')}
      </div>
      ${q.explanation_en ? `<div class="p-3 rounded-xl bg-slate-50 border border-slate-200"><strong>Explanation:</strong> ${escapeHtml(q.explanation_en)}</div>` : ''}
    `;
    document.getElementById('viewQModal').classList.remove('hidden');
  }

  // ---- Bulk Upload (CSV / Excel / PDF) ----
  function openBulkUploadModal() {
    const fltPaper = document.getElementById('fltPaper').value;
    if (fltPaper) document.getElementById('bulk-paper-id').value = fltPaper;
    document.getElementById('bulkUploadModal').classList.remove('hidden');
  }

  function switchBulkTab(tab) {
    const isCsv = tab === 'csv';
    document.getElementById('bulkTabCsv').classList.toggle('hidden', !isCsv);
    document.getElementById('bulkTabPdf').classList.toggle('hidden', isCsv);
    document.getElementById('tabBtnCsv').className = isCsv ? 'px-4 py-2 rounded-lg bg-[#0A3D2E] text-white font-extrabold' : 'px-4 py-2 rounded-lg bg-slate-100 text-slate-600 font-extrabold';
    document.getElementById('tabBtnPdf').className = !isCsv ? 'px-4 py-2 rounded-lg bg-[#0A3D2E] text-white font-extrabold' : 'px-4 py-2 rounded-lg bg-slate-100 text-slate-600 font-extrabold';
  }

  function downloadHierarchyCsvTemplate() {
    const headers = [
      'paper_year','sub_exam','subject','question_en','question_hi',
      'opt_a_en','opt_b_en','opt_c_en','opt_d_en','opt_a_hi','opt_b_hi','opt_c_hi','opt_d_hi',
      'correct_option','explanation_en','explanation_hi',
      'question_image','option_a_image','option_b_image','option_c_image','option_d_image','has_image_options'
    ];
    const csvEscape = (v) => '"' + String(v ?? '').replace(/"/g, '""') + '"';
    const row1 = [
      '2024','CSE','Polity',
      'Which Article of the Constitution of India safeguards the Right to Life and Personal Liberty?',
      'भारत के संविधान का कौन सा अनुच्छेद जीवन और व्यक्तिगत स्वतंत्रता के अधिकार की रक्षा करता है?',
      'Article 14','Article 19','Article 21','Article 32',
      'अनुच्छेद 14','अनुच्छेद 19','अनुच्छेद 21','अनुच्छेद 32',
      'C','Article 21 guarantees protection of life and personal liberty.','अनुच्छेद 21 जीवन और व्यक्तिगत स्वतंत्रता की गारंटी देता है।',
      '','','','','','0'
    ];
    const row2 = [
      '2009','NDA','Quantitative Aptitude',
      'In the given figure, AB is parallel to CD and angle BAE = 40°. Find angle ECD.',
      'दिए गए चित्र में, AB, CD के समानांतर है और कोण BAE = 40° है। कोण ECD ज्ञात कीजिए।',
      '40°','50°','130°','140°',
      '40°','50°','130°','140°',
      'B','Using alternate interior angles and triangle sum property, angle ECD = 50°.','एकांतर अंतः कोणों का उपयोग करने पर कोण ECD = 50° प्राप्त होता है।',
      'uploads/questions/2009/nda_q21_diagram.png','','','','','0'
    ];
    const row3 = [
      '2009','NDA','Quantitative Aptitude',
      'Which of the following Venn diagrams best represents the relationship among Set A, Set B, and Set C?',
      'निम्नलिखित में से कौन सा वेन आरेख समुच्चय A, B और C के बीच संबंध को सर्वोत्तम रूप से दर्शाता है?',
      '','','','',
      '','','','',
      'A','Option A shows the exact intersection of sets A, B, and C.','विकल्प A सही प्रतिच्छेदन दर्शाता है।',
      '','uploads/questions/2009/nda_q22_opt_a.png','uploads/questions/2009/nda_q22_opt_b.png','uploads/questions/2009/nda_q22_opt_c.png','uploads/questions/2009/nda_q22_opt_d.png','1'
    ];
    const csv = '\uFEFF' + [headers, row1, row2, row3].map(r => r.map(csvEscape).join(',')).join('\n') + '\n';
    const a = document.createElement('a');
    a.href = URL.createObjectURL(new Blob([csv], { type: 'text/csv;charset=utf-8;' }));
    a.download = 'pyqlab_question_image_template.csv';
    a.click();
  }

  function detectCsvRowPlaceholders(r) {
    const qEn = String(r.question_en || '');
    const issues = [];
    if (/exact\s+formula\/diagram\s+in\s+attached\s+pdf|\battached\s+pdf\b|\bsee\s+attached\s+pdf\b/i.test(qEn)) {
      issues.push('Contains PDF placeholder text');
    }
    const hasOptImgs = !!(r.option_a_image || r.option_b_image || r.option_c_image || r.option_d_image || r.opt_a_image || r.opt_b_image || r.opt_c_image || r.opt_d_image);
    const bareOpts = ['a', 'b', 'c', 'd'].filter(k => {
      const val = String(r['opt_' + k + '_en'] ?? r['option_' + k + '_en'] ?? '').trim().toLowerCase();
      return val === `(${k})` || val === k || val === `${k}.`;
    });
    if (bareOpts.length >= 2 && !hasOptImgs) {
      issues.push('Bare (a)/(b)/(c)/(d) options without text or option images');
    }
    return issues;
  }

  async function handleBulkSpreadsheet(input) {
    const file = input.files?.[0];
    if (!file) return;
    const buf = await file.arrayBuffer();
    const wb = XLSX.read(buf, { type: 'array' });
    const sheet = wb.Sheets[wb.SheetNames[0]];
    const rawRows = XLSX.utils.sheet_to_json(sheet, { defval: '' });
    if (!rawRows.length) return showToast('Uploaded file has no rows.', 'warn');

    const enriched = await Promise.all(rawRows.map(async (r) => {
      const norm = {};
      Object.keys(r).forEach(k => { norm[k.trim().toLowerCase()] = String(r[k] ?? '').trim(); });
      let subj = CORE_SUBJECTS.find(s => s.toLowerCase() === (norm.subject || '').toLowerCase()) || '';
      if (!subj && norm.question_en) {
        try {
          const cls = await hFetch('classify_subject', { method: 'POST', body: { question_en: norm.question_en, question_hi: norm.question_hi || '' } });
          subj = cls.subject || 'Current Affairs';
        } catch { subj = 'Current Affairs'; }
      }
      norm.subject = subj || 'Current Affairs';
      norm._placeholderIssues = detectCsvRowPlaceholders(norm);
      return norm;
    }));

    qb.csvRows = enriched;
    const flaggedCount = enriched.filter(r => r._placeholderIssues.length > 0).length;
    const warnBanner = document.getElementById('csvPlaceholderWarnBanner');
    if (warnBanner) {
      if (flaggedCount > 0) {
        warnBanner.textContent = `⚠ Warning: ${flaggedCount} row(s) contain placeholder text (e.g. "attached PDF") or bare (a)/(b)/(c)/(d) options without images. Review before publishing.`;
        warnBanner.classList.remove('hidden');
      } else {
        warnBanner.classList.add('hidden');
      }
    }
    document.getElementById('csvPreviewCount').textContent = String(enriched.length);
    document.getElementById('csvPreviewWrap').classList.remove('hidden');
    document.getElementById('csvPreviewRows').innerHTML = enriched.map((r, i) => `
      <div class="px-3.5 py-2 flex items-center justify-between gap-3 ${r._placeholderIssues.length ? 'bg-amber-50/70' : ''}">
        <div class="truncate flex-1">
          <span class="font-bold text-slate-400 mr-1.5">Q${i+1}</span>
          ${r._placeholderIssues.length ? `<span class="px-1.5 py-0.5 mr-1.5 rounded bg-rose-100 text-rose-700 text-[10px] font-extrabold">⚠ ${escapeHtml(r._placeholderIssues[0])}</span>` : ''}
          ${escapeHtml(r.question_en)}
        </div>
        <select onchange="qb.csvRows[${i}].subject = this.value" class="border border-slate-200 rounded-lg px-2 py-1 font-bold text-[#0A3D2E] bg-white">
          ${CORE_SUBJECTS.map(s => `<option value="${s}" ${s === r.subject ? 'selected' : ''}>${s}</option>`).join('')}
        </select>
      </div>
    `).join('');
  }

  async function submitBulkCsvUpload() {
    const paperId = Number(document.getElementById('bulk-paper-id').value);
    if (!paperId || !qb.csvRows.length) return showToast('Select a Year Paper and upload a valid file first.', 'warn');
    const flagged = qb.csvRows.filter(r => r._placeholderIssues && r._placeholderIssues.length > 0).length;
    if (flagged > 0 && !confirm(`⚠ ${flagged} row(s) have placeholder text or bare (a)/(b)/(c)/(d) options.\n\nAre you sure you want to import and publish them?`)) {
      return;
    }
    const res = await hFetch('questions/bulk_upload_csv', { method: 'POST', body: { paper_id: paperId, rows: qb.csvRows } });
    document.getElementById('bulkUploadModal').classList.add('hidden');
    qb.csvRows = [];
    document.getElementById('csvPreviewWrap').classList.add('hidden');
    document.getElementById('csvPlaceholderWarnBanner')?.classList.add('hidden');
    showToast(`Imported ${res.inserted} question(s)!` + (res.warnings?.length ? ` (${res.warnings.length} warning(s))` : ''));
    await loadQuestionsTable();
  }

  async function submitBulkPdfUpload() {
    const paperId = Number(document.getElementById('bulk-paper-id').value);
    const pdfFile = document.getElementById('bulkPdfInput').files?.[0];
    const pasted = document.getElementById('pdfPasteQuestions').value.trim();
    if (!paperId) return showToast('Select a Year Paper.', 'warn');
    if (!pdfFile && !pasted) return showToast('Attach a PDF or paste questions.', 'warn');

    const fd = new FormData();
    fd.append('paper_id', String(paperId));
    if (pdfFile) fd.append('pdf_file', pdfFile);
    if (pasted) {
      const staged = pasted.split(/\r?\n/).map(l => l.trim()).filter(Boolean).map(q => ({ question_en: q }));
      fd.append('staged_rows', JSON.stringify(staged));
    }
    const res = await hFetch('questions/upload_pdf', { method: 'POST', body: fd });
    document.getElementById('bulkUploadModal').classList.add('hidden');
    showToast(`PDF saved${res.inserted ? ` & ${res.inserted} question(s) imported` : ''}!`);
    await loadQuestionsTable();
  }

  window.addEventListener('DOMContentLoaded', () => { initQB(); });
</script>

