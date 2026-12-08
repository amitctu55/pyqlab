<?php
declare(strict_types=1);
// Included inside admin/pyq-question-bank.php (expects $pdo and $csrfToken)
$modalExams = [];
try {
    $modalExams = $pdo->query('SELECT id, code, name FROM exams WHERE is_active = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
} catch (Throwable) {
    $modalExams = [
        ['id' => 1, 'code' => 'UPSC', 'name' => 'UPSC'],
        ['id' => 2, 'code' => 'UPPSC', 'name' => 'UPPSC'],
        ['id' => 3, 'code' => 'BPSC', 'name' => 'BPSC'],
        ['id' => 4, 'code' => 'UGC NET', 'name' => 'UGC NET'],
    ];
}
$canPublishPaper = hasAdminPerm($sessionUser ?? null, 'questions.publish');
?>
<div id="bulkModal" class="hidden fixed inset-0 z-50 bg-black/50 backdrop-blur-sm flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-2xl w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
      <div>
        <span class="text-[11px] font-extrabold uppercase tracking-wider text-saffron">Paper-Level Bulk Import</span>
        <h3 class="text-lg font-extrabold text-navy">Upload Complete PYQ Paper (.CSV)</h3>
      </div>
      <button type="button" onclick="document.getElementById('bulkModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white border border-slate-200 text-navy font-bold hover:bg-slate-100">&times;</button>
    </div>

    <form action="bulk_upload_paper.php" method="POST" enctype="multipart/form-data" class="p-6 space-y-4 text-sm">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">

      <div class="grid grid-cols-1 sm:grid-cols-12 gap-3">
        <div class="sm:col-span-4">
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Exam Category</label>
          <select name="exam_id" required class="w-full border border-slate-200 rounded-lg p-2 bg-white text-navy font-semibold">
            <?php foreach ($modalExams as $ex): ?>
              <option value="<?= (int) $ex['id'] ?>"><?= htmlspecialchars($ex['code'], ENT_QUOTES, 'UTF-8') ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="sm:col-span-3">
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Exam Year</label>
          <input type="number" name="exam_year" value="2024" min="1990" max="2035" required class="w-full border border-slate-200 rounded-lg p-2">
        </div>
        <div class="sm:col-span-5">
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Paper Status</label>
          <select name="paper_status" class="w-full border border-slate-200 rounded-lg p-2 bg-white">
            <?php if ($canPublishPaper): ?><option value="published">published</option><?php endif; ?>
            <option value="draft">draft</option>
            <option value="pending_review">pending_review</option>
          </select>
        </div>
      </div>

      <div>
        <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Paper Title</label>
        <input type="text" name="paper_title" required placeholder="e.g. UPSC CSE 2024 Prelims - GS Paper 1"
          class="w-full border border-slate-200 rounded-lg p-2.5 text-navy font-medium">
      </div>

      <div class="grid grid-cols-3 gap-3">
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Duration (Min)</label>
          <input type="number" name="duration_minutes" value="120" min="10" max="360" required class="w-full border border-slate-200 rounded-lg p-2">
        </div>
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Marks (+)</label>
          <input type="number" step="0.01" name="positive_marks" value="2.00" min="0.25" required class="w-full border border-slate-200 rounded-lg p-2">
        </div>
        <div>
          <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Negative Marks (-)</label>
          <input type="number" step="0.01" name="negative_marks" value="0.66" min="0" required class="w-full border border-slate-200 rounded-lg p-2">
        </div>
      </div>

      <label class="flex items-center gap-2.5 p-3 rounded-xl bg-emerald-50/70 border border-emerald-200 cursor-pointer">
        <input type="checkbox" name="is_free_trial" value="1" class="w-4 h-4 rounded border-slate-300 text-saffron focus:ring-saffron">
        <span class="text-xs font-bold text-navy">Mark as 1st Test Free <span class="font-normal text-slate-600">(unchecked = Paid via PYQLAB Pass or ₹499 Course)</span></span>
      </label>

      <div class="p-4 rounded-xl bg-slate-50 border border-dashed border-slate-300 space-y-2.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
          <span class="text-xs font-bold text-navy">Select Bilingual CSV File (UTF-8)</span>
          <button type="button" onclick="downloadPaperCsvTemplate()" class="px-3 py-1 rounded-lg bg-white border border-emerald-300 text-navy text-xs font-bold hover:bg-emerald-50">
            Download Sample CSV Template
          </button>
        </div>
        <input type="file" name="csv_file" accept=".csv,text/csv" required class="block w-full text-xs text-slate-600 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:bg-navy file:text-white file:font-bold hover:file:bg-emerald-900">
        <p class="text-[11px] text-slate-500">
          Columns: <code class="text-[10px] bg-white px-1 py-0.5 rounded border">q_no, question_type, difficulty, question_en, question_hi, option_a_en..d_en, option_a_hi..d_hi, correct_option, explanation_en, explanation_hi</code>
        </p>
      </div>

      <div class="flex justify-end gap-2 pt-2 border-t border-slate-200">
        <button type="button" onclick="document.getElementById('bulkModal').classList.add('hidden')" class="px-4 py-2.5 rounded-xl bg-slate-100 text-navy text-xs font-bold">Cancel</button>
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white text-xs font-bold shadow transition">
          Upload &amp; Build Paper &rarr;
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  function downloadPaperCsvTemplate() {
    const headers = [
      'q_no','question_type','difficulty','question_en','question_hi',
      'option_a_en','option_b_en','option_c_en','option_d_en',
      'option_a_hi','option_b_hi','option_c_hi','option_d_hi',
      'correct_option','explanation_en','explanation_hi'
    ];
    const sample1 = [
      '1','mcq','medium',
      '"Which Article of the Constitution of India safeguards one\'s right to marry the person of one\'s choice?"',
      '"भारत के संविधान का कौन सा अनुच्छेद अपनी पसंद के व्यक्ति से विवाह करने के अधिकार की रक्षा करता है?"',
      '"Article 19"','"Article 21"','"Article 25"','"Article 29"',
      '"अनुच्छेद 19"','"अनुच्छेद 21"','"अनुच्छेद 25"','"अनुच्छेद 29"',
      'B',
      '"The Supreme Court held in 2018 that the right to marry a person of one\'s choice is integral to Article 21."',
      '"सर्वोच्च न्यायालय ने 2018 में माना कि अपनी पसंद के व्यक्ति से विवाह करने का अधिकार अनुच्छेद 21 का अभिन्न अंग है।"'
    ];
    const csvContent = '\uFEFF' + headers.join(',') + '\n' + sample1.join(',') + '\n';
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const a = document.createElement('a');
    a.href = URL.createObjectURL(blob);
    a.download = 'pyqlab_paper_template.csv';
    a.click();
  }
</script>
