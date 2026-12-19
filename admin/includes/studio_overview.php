<?php
declare(strict_types=1);
// Visual 2-Column Overview Partial — included inside admin/exam-studio.php

$studioExams = [];
$studioSubExams = [];
$studioPapers = [];
$firstQuestionByPaper = [];

try {
    $studioExams = $pdo->query(
        'SELECT ec.*,
                (SELECT COUNT(*) FROM sub_exams se WHERE se.exam_category_id = ec.id AND se.is_active = 1) AS sub_count,
                (SELECT COUNT(*) FROM year_wise_papers ywp WHERE ywp.exam_category_id = ec.id) AS paper_count
         FROM exam_categories ec
         WHERE ec.is_active = 1
         ORDER BY ec.id ASC'
    )->fetchAll();

    $studioSubExams = $pdo->query(
        'SELECT se.*, ec.exam_code, ec.exam_name,
                (SELECT COUNT(*) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS paper_count,
                (SELECT MIN(ywp.paper_year) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS min_year,
                (SELECT MAX(ywp.paper_year) FROM year_wise_papers ywp WHERE ywp.sub_exam_id = se.id) AS max_year
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE ec.is_active = 1 AND se.is_active = 1
         ORDER BY se.exam_category_id ASC, se.id ASC'
    )->fetchAll();

    $studioPapers = $pdo->query(
        'SELECT ywp.id, ywp.exam_category_id, ywp.sub_exam_id, ywp.paper_title, ywp.paper_year,
                ywp.duration_mins, ywp.total_marks, ywp.status, ywp.is_live,
                ec.exam_code, se.sub_exam_code,
                (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS question_count
         FROM year_wise_papers ywp
         JOIN exam_categories ec ON ec.id = ywp.exam_category_id
         JOIN sub_exams se ON se.id = ywp.sub_exam_id
         ORDER BY ywp.paper_year DESC, ywp.id DESC
         LIMIT 250'
    )->fetchAll();

    // Fetch first uploaded question snippet per paper
    $fqStmt = $pdo->query(
        'SELECT pq.paper_id, pq.question_en
         FROM pyq_questions pq
         INNER JOIN (
             SELECT paper_id, MIN(id) AS min_id
             FROM pyq_questions
             WHERE status = "published"
             GROUP BY paper_id
         ) first_q ON first_q.min_id = pq.id'
    );
    foreach ($fqStmt->fetchAll() as $fq) {
        $firstQuestionByPaper[(int) $fq['paper_id']] = trim(strip_tags((string) $fq['question_en']));
    }
} catch (Throwable) {}

$selectedExamId = isset($_GET['exam_id']) ? (int) $_GET['exam_id'] : (!empty($studioExams) ? (int) $studioExams[0]['id'] : 0);
$selectedExamRow = null;
foreach ($studioExams as $ex) {
    if ((int) $ex['id'] === $selectedExamId) {
        $selectedExamRow = $ex;
        break;
    }
}
if ($selectedExamRow === null && !empty($studioExams)) {
    $selectedExamRow = $studioExams[0];
    $selectedExamId = (int) $selectedExamRow['id'];
}

$examFullNames = [
    'UPSC'    => 'Union Public Service Commission Previous Year Questions',
    'UPPSC'   => 'Uttar Pradesh Public Service Commission Previous Year Questions',
    'BPSC'    => 'Bihar Public Service Commission Previous Year Questions',
    'UGC NET' => 'National Testing Agency UGC NET / JRF Previous Year Questions',
];

$accentTopBorders = [
    'border-t-[#0A3D2E]',
    'border-t-[#334155]',
    'border-t-[#D97706]',
    'border-t-[#047857]',
    'border-t-[#0284C7]',
];
?>

<div class="space-y-6">
  <!-- Centered Top Studio Header Banner + Exam Body Switcher -->
  <section class="bg-white rounded-[14px] border border-[#E2E8F0] p-5 sm:p-6 shadow-xs text-center space-y-4">
    <div class="inline-flex items-center justify-center w-12 h-12 rounded-2xl bg-[#0A3D2E] text-white shadow-xs mx-auto">
      <svg class="w-6 h-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3l7 4v5c0 5-3.5 8.5-7 9-3.5-.5-7-4-7-9V7l7-4z"/>
      </svg>
    </div>
    <div>
      <h2 class="text-xl sm:text-2xl font-extrabold text-[#0F172A] tracking-tight">Exam &amp; Content Studio — PYQs</h2>
      <p class="text-[11px] font-extrabold uppercase tracking-[0.14em] text-[#64748B] mt-1">
        EXAM HIERARCHY, PAST PAPERS STRUCTURE &amp; QUESTION UPLOAD PIPELINE
      </p>
    </div>

    <!-- Exam Body Switcher Pill Bar -->
    <div class="flex flex-wrap items-center justify-center gap-2 pt-1">
      <?php foreach ($studioExams as $ex):
        $eId = (int) $ex['id'];
        $isCur = $eId === $selectedExamId;
      ?>
        <a href="exam-studio.php?tab=overview&exam_id=<?= $eId ?>"
           class="px-4 py-2 rounded-full text-xs font-extrabold border transition <?= $isCur ? 'bg-[#0A3D2E] text-white border-transparent shadow-xs' : 'bg-[#F8FAFC] text-[#0F172A] border-[#E2E8F0] hover:border-[#0A3D2E]' ?>">
          <?= htmlspecialchars((string) $ex['exam_name'], ENT_QUOTES, 'UTF-8') ?>
          <span class="ml-1 opacity-75">(<?= (int) $ex['paper_count'] ?>)</span>
        </a>
      <?php endforeach; ?>
      <button type="button" onclick="openStudioExamModal(0)"
              class="px-3.5 py-2 rounded-full text-xs font-extrabold bg-amber-50 border border-amber-200 text-amber-800 hover:bg-amber-100 transition">
        + Add Exam
      </button>
    </div>
  </section>

  <!-- 2-Column Main Workspace (Left ~65% | Right ~35%) -->
  <div class="grid grid-cols-1 xl:grid-cols-12 gap-6 items-start">

    <!-- ==================== LEFT COLUMN (~65%) ==================== -->
    <div class="xl:col-span-8 space-y-6">

      <!-- TOP PANEL: EXAM HIERARCHY & STRUCTURE -->
      <section class="bg-white rounded-[14px] border border-[#E2E8F0] p-5 sm:p-6 shadow-xs space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
          <div class="text-[11px] font-extrabold uppercase tracking-[0.1em] text-[#64748B]">
            EXAM HIERARCHY &amp; STRUCTURE
          </div>
          <a href="exam-studio.php?tab=taxonomy" class="text-xs font-bold text-[#0284C7] hover:underline">
            Full Taxonomy &amp; Subjects &rarr;
          </a>
        </div>

        <?php if ($selectedExamRow):
          $selCodeClean = str_replace('_', ' ', strtoupper((string) $selectedExamRow['exam_code']));
          $selFullDesc = $examFullNames[$selCodeClean] ?? ((string) $selectedExamRow['exam_name'] . ' — Official Previous Year Questions');
          $selSubs = array_values(array_filter($studioSubExams, static fn ($s) => (int) $s['exam_category_id'] === $selectedExamId));
          $selLogo = trim((string) ($selectedExamRow['logo'] ?? ''));
        ?>
          <!-- Root Node (Centered) -->
          <div class="flex flex-col items-center">
            <div class="w-full max-w-md rounded-[14px] border-2 border-[#0A3D2E] bg-[#F8FAFC] p-4 shadow-xs flex items-center justify-between gap-3">
              <div class="flex items-center gap-3 min-w-0">
                <?php if ($selLogo !== ''): ?>
                  <img src="../<?= htmlspecialchars($selLogo, ENT_QUOTES, 'UTF-8') ?>" alt="" class="w-11 h-11 rounded-xl object-contain bg-white border border-slate-200 p-1 shrink-0">
                <?php else: ?>
                  <div class="w-11 h-11 rounded-xl bg-[#0A3D2E] text-white flex items-center justify-center font-extrabold text-sm shrink-0">
                    <?= htmlspecialchars(substr($selCodeClean, 0, 4), ENT_QUOTES, 'UTF-8') ?>
                  </div>
                <?php endif; ?>
                <div class="min-w-0">
                  <div class="font-extrabold text-sm sm:text-base text-[#0F172A] truncate">
                    <?= htmlspecialchars((string) $selectedExamRow['exam_name'], ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <div class="text-[11px] text-[#64748B] truncate"><?= htmlspecialchars($selFullDesc, ENT_QUOTES, 'UTF-8') ?></div>
                </div>
              </div>
              <button type="button" onclick="openStudioExamModal(<?= $selectedExamId ?>)"
                      class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:border-[#0A3D2E] text-[11px] font-extrabold text-[#0A3D2E] shrink-0 transition">
                Edit
              </button>
            </div>

            <!-- Branching Connector Lines -->
            <?php if (!empty($selSubs)): ?>
              <div class="w-0.5 h-5 bg-slate-300"></div>
              <div class="hidden sm:block w-4/5 h-0.5 bg-slate-300"></div>
            <?php endif; ?>
          </div>

          <!-- Sub-Exam Row (Up to 5-column responsive grid) -->
          <?php if (empty($selSubs)): ?>
            <div class="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-6 text-center text-xs text-slate-500">
              No Sub-Exams added for <?= htmlspecialchars((string) $selectedExamRow['exam_name'], ENT_QUOTES, 'UTF-8') ?> yet.
              <button type="button" onclick="openStudioSubModal()" class="ml-1 font-bold text-[#F97316] underline">+ Add Sub-Exam</button>
            </div>
          <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-<?= min(5, max(2, count($selSubs))) ?> gap-3">
              <?php foreach ($selSubs as $idx => $se):
                $seId = (int) ($se['sub_exam_id'] ?? $se['id'] ?? 0);
                $topBorder = $accentTopBorders[$idx % count($accentTopBorders)];
                $isFree = ($se['access_type'] ?? 'paid') === 'free';
                $feeTxt = $isFree ? 'FREE' : ('₹' . number_format((float) ($se['selling_price'] ?? 499), 0));
                $yrTxt = (!empty($se['min_year']) && !empty($se['max_year'])) ? ($se['min_year'] . '–' . $se['max_year']) : '2011–2026';
              ?>
                <div class="flex flex-col items-center space-y-2">
                  <!-- Sub-Exam Card -->
                  <div onclick="filterPreviewBySubExam(<?= $seId ?>)"
                       data-sub-node="<?= $seId ?>"
                       class="w-full cursor-pointer rounded-[14px] border border-[#E2E8F0] border-t-4 <?= $topBorder ?> bg-white hover:shadow-md p-3.5 space-y-2 transition">
                    <div class="flex items-center justify-between gap-1">
                      <span class="text-sm font-extrabold text-[#0F172A]"><?= htmlspecialchars((string) $se['sub_exam_code'], ENT_QUOTES, 'UTF-8') ?></span>
                      <button type="button" onclick="event.stopPropagation(); openFeeModal(<?= $seId ?>)"
                              title="Edit Fee & Rules"
                              class="px-2 py-0.5 rounded bg-slate-100 hover:bg-amber-100 text-[10px] font-extrabold text-[#0A3D2E] transition">
                        <?= $feeTxt ?> ✎
                      </button>
                    </div>
                    <div class="text-[11px] text-[#64748B] line-clamp-2 min-h-[30px]">
                      <?= htmlspecialchars((string) $se['sub_exam_full_name'], ENT_QUOTES, 'UTF-8') ?>
                    </div>
                  </div>

                  <!-- Downward Arrow -->
                  <div class="text-slate-400 text-xs font-bold leading-none">&darr;</div>

                  <!-- Year-wise Papers Box -->
                  <button type="button" onclick="filterPreviewBySubExam(<?= $seId ?>)"
                          class="w-full rounded-xl border border-dashed border-slate-300 bg-[#F8FAFC] hover:border-[#0284C7] hover:bg-sky-50/40 px-3 py-2.5 text-center transition">
                    <div class="text-[10px] font-extrabold uppercase text-[#0284C7]">Year-wise Papers</div>
                    <div class="text-xs font-extrabold text-[#0F172A] mt-0.5"><?= htmlspecialchars($yrTxt, ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-[10px] font-semibold text-slate-500 mt-0.5">📄 <?= (int) $se['paper_count'] ?> Paper(s)</div>
                  </button>
                </div>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php endif; ?>
      </section>

      <!-- BOTTOM PANEL: SAMPLE PAPERS & QUESTION ASSETS PREVIEW -->
      <section class="bg-white rounded-[14px] border border-[#E2E8F0] p-5 sm:p-6 shadow-xs space-y-4">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3">
          <div class="flex items-center gap-2">
            <span class="text-[11px] font-extrabold uppercase tracking-[0.1em] text-[#64748B]">
              SAMPLE PAPERS &amp; QUESTION ASSETS PREVIEW
            </span>
            <span id="previewFilterBadge" class="hidden px-2.5 py-0.5 rounded-full bg-sky-100 text-[#0284C7] text-[10px] font-extrabold"></span>
          </div>
          <div class="flex items-center gap-2 text-xs">
            <button type="button" id="resetPreviewBtn" onclick="filterPreviewBySubExam(0)" class="hidden font-bold text-[#F97316] hover:underline">
              Show All Sub-Exams
            </button>
            <a href="exam-studio.php?tab=tests&exam_category_id=<?= $selectedExamId ?>" class="font-bold text-[#0A3D2E] hover:underline">
              Open Paper Builder &rarr;
            </a>
          </div>
        </div>

        <?php
          $examPapers = array_values(array_filter($studioPapers, static fn ($p) => (int) $p['exam_category_id'] === $selectedExamId));
        ?>
        <?php if (empty($examPapers)): ?>
          <div class="rounded-xl bg-slate-50 border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500">
            No year-wise papers created for this exam yet. Use <strong>Step 3</strong> on the right to generate papers.
          </div>
        <?php else: ?>
          <div id="previewStrip" class="flex gap-4 overflow-x-auto pb-2 snap-x">
            <?php foreach ($examPapers as $p):
              $pId = (int) $p['id'];
              $qCnt = (int) $p['question_count'];
              $snippet = $firstQuestionByPaper[$pId] ?? '';
              $isLive = (int) ($p['is_live'] ?? 0) === 1 && $p['status'] === 'published';
            ?>
              <a href="exam-studio.php?tab=questions&paper_id=<?= $pId ?>"
                 data-preview-card
                 data-sub-id="<?= (int) $p['sub_exam_id'] ?>"
                 class="snap-start shrink-0 w-72 rounded-[14px] border border-[#E2E8F0] bg-[#F8FAFC] hover:bg-white hover:border-[#0284C7] p-4 flex flex-col justify-between space-y-3 transition">
                <div class="space-y-2">
                  <div class="flex items-center justify-between gap-2">
                    <span class="px-2 py-0.5 rounded bg-[#0F172A] text-white text-[10px] font-extrabold"><?= (int) $p['paper_year'] ?></span>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold <?= $isLive ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-200 text-slate-600' ?>">
                      <?= $isLive ? '● LIVE' : '○ DRAFT' ?>
                    </span>
                  </div>
                  <h3 class="text-xs font-extrabold text-[#0F172A] line-clamp-1"><?= htmlspecialchars((string) $p['paper_title'], ENT_QUOTES, 'UTF-8') ?></h3>
                  <div class="text-[11px] font-semibold text-slate-500">
                    <?= $qCnt ?> Qs &bull; <?= number_format((float) $p['total_marks'], 0) ?> Marks &bull; <?= (int) $p['duration_mins'] ?>m
                  </div>
                  <p class="text-[11px] text-slate-600 line-clamp-2 pt-1 border-t border-slate-200/70">
                    <?= $snippet !== '' ? htmlspecialchars($snippet, ENT_QUOTES, 'UTF-8') : '<span class="italic text-slate-400">No questions uploaded yet — click to upload</span>' ?>
                  </p>
                </div>
                <div class="text-[11px] font-extrabold text-[#0284C7]">
                  Manage Questions &rarr;
                </div>
              </a>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </section>
    </div>

    <!-- ==================== RIGHT COLUMN (~35%): 4-STEP PIPELINE ==================== -->
    <aside class="xl:col-span-4 bg-white rounded-[14px] border border-[#E2E8F0] p-5 sm:p-6 shadow-xs space-y-5">
      <div class="border-b border-slate-100 pb-3">
        <div class="text-[11px] font-extrabold uppercase tracking-[0.1em] text-[#64748B]">
          CONTENT CREATION &amp; UPLOAD WORKFLOW
        </div>
      </div>

      <div class="relative space-y-3">
        <!-- Step 1 -->
        <div class="rounded-[14px] border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex items-start gap-3">
          <span class="w-7 h-7 rounded-full bg-[#0F172A] text-white text-xs font-extrabold flex items-center justify-center shrink-0">1</span>
          <div class="flex-1 min-w-0 space-y-1.5">
            <div class="flex items-center justify-between gap-2">
              <h3 class="text-xs font-extrabold uppercase tracking-wide text-[#0F172A]">Create Exam Name</h3>
              <span class="text-sm">🗄️</span>
            </div>
            <p class="text-[11px] text-slate-500">Add or edit Exam Bodies (e.g., UPSC PYQs) and upload exam logos.</p>
            <button type="button" onclick="openStudioExamModal(0)"
                    class="px-3 py-1.5 rounded-lg bg-[#0A3D2E] hover:bg-emerald-900 text-white text-[11px] font-extrabold transition">
              + Create / Edit Exam
            </button>
          </div>
        </div>

        <div class="text-center text-slate-400 text-xs font-bold leading-none">&darr;</div>

        <!-- Step 2 -->
        <div class="rounded-[14px] border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex items-start gap-3">
          <span class="w-7 h-7 rounded-full bg-[#0F172A] text-white text-xs font-extrabold flex items-center justify-center shrink-0">2</span>
          <div class="flex-1 min-w-0 space-y-1.5">
            <div class="flex items-center justify-between gap-2">
              <h3 class="text-xs font-extrabold uppercase tracking-wide text-[#0F172A]">Create Sub-Exam Name</h3>
              <span class="text-sm">🗂️</span>
            </div>
            <p class="text-[11px] text-slate-500">Add Sub-Exams (CSE, CSAT, CAPF, NDA, CDS) &amp; set Fee (₹), MRP &amp; 1st Free.</p>
            <button type="button" onclick="openStudioSubModal()"
                    class="px-3 py-1.5 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white text-[11px] font-extrabold transition">
              + Add Sub-Exam &amp; Fee
            </button>
          </div>
        </div>

        <div class="text-center text-slate-400 text-xs font-bold leading-none">&darr;</div>

        <!-- Step 3 -->
        <div class="rounded-[14px] border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex items-start gap-3">
          <span class="w-7 h-7 rounded-full bg-[#0F172A] text-white text-xs font-extrabold flex items-center justify-center shrink-0">3</span>
          <div class="flex-1 min-w-0 space-y-1.5">
            <div class="flex items-center justify-between gap-2">
              <h3 class="text-xs font-extrabold uppercase tracking-wide text-[#0F172A]">Create Every Year Paper</h3>
              <span class="text-sm">📅</span>
            </div>
            <p class="text-[11px] text-slate-500">Generate Year-wise Papers (2011–2026+) &amp; toggle Live / Draft visibility.</p>
            <div class="flex flex-wrap gap-1.5">
              <button type="button" onclick="openBulkYearsModal()"
                      class="px-3 py-1.5 rounded-lg bg-[#0284C7] hover:bg-[#0369A1] text-white text-[11px] font-extrabold transition">
                Generate 2011–2026
              </button>
              <a href="exam-studio.php?tab=tests&exam_category_id=<?= $selectedExamId ?>"
                 class="px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:border-[#0A3D2E] text-[#0A3D2E] text-[11px] font-extrabold transition">
                Manage Papers &rarr;
              </a>
            </div>
          </div>
        </div>

        <div class="text-center text-slate-400 text-xs font-bold leading-none">&darr;</div>

        <!-- Step 4: Upload Questions + 2 Branching Cards -->
        <div class="rounded-[14px] border border-[#E2E8F0] bg-[#F8FAFC] p-4 space-y-3">
          <div class="flex items-center gap-3">
            <span class="w-7 h-7 rounded-full bg-[#0F172A] text-white text-xs font-extrabold flex items-center justify-center shrink-0">4</span>
            <h3 class="text-xs font-extrabold uppercase tracking-wide text-[#0F172A]">Upload Questions</h3>
          </div>

          <div class="grid grid-cols-2 gap-2.5">
            <a href="exam-studio.php?tab=questions"
               class="rounded-xl border border-slate-200 bg-white hover:border-[#0A3D2E] hover:shadow-xs p-3 text-center space-y-1.5 transition">
              <div class="text-lg">📝</div>
              <div class="text-[11px] font-extrabold text-[#0F172A]">Upload Individual Questions</div>
              <div class="text-[10px] text-slate-500">EN / हिंदी Form</div>
            </a>
            <a href="exam-studio.php?tab=questions&bulk=1"
               class="rounded-xl border border-slate-200 bg-white hover:border-[#F97316] hover:shadow-xs p-3 text-center space-y-1.5 transition">
              <div class="text-lg">☁️</div>
              <div class="text-[11px] font-extrabold text-[#0F172A]">Bulk Upload</div>
              <div class="text-[10px] text-slate-500">CSV / PDF / Excel</div>
            </a>
          </div>
        </div>
      </div>
    </aside>

  </div>
</div>

<!-- Modal: Add / Edit Exam Body (with Logo Upload) -->
<div id="stExamModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="stExamModalTitle" class="text-base font-extrabold text-[#0A3D2E]">Add Exam Body</h3>
      <button type="button" onclick="document.getElementById('stExamModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form onsubmit="submitStudioExam(event)" enctype="multipart/form-data" class="space-y-3 text-xs">
      <input type="hidden" id="st-cat-id" value="0">
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Name *</label>
        <input id="st-cat-name" required placeholder="e.g. UPSC PYQs" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Code *</label>
        <input id="st-cat-code" required placeholder="e.g. UPSC" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold uppercase">
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Exam Logo (PNG/JPG/WEBP/SVG)</label>
        <input id="st-cat-logo" type="file" accept=".png,.jpg,.jpeg,.webp,.svg" class="w-full rounded-xl border border-slate-200 px-3 py-1.5 bg-slate-50 text-[11px]">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('stExamModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0A3D2E] text-white font-extrabold">Save Exam</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Edit Sub-Exam Fee & Pricing -->
<div id="stFeeModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 id="stFeeTitle" class="text-base font-extrabold text-[#0A3D2E]">Edit Sub-Exam Fee</h3>
      <button type="button" onclick="document.getElementById('stFeeModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form onsubmit="submitStudioFee(event)" class="space-y-3 text-xs">
      <input type="hidden" id="fee-sub-id" value="0">
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Selling Price (₹)</label>
          <input type="number" id="fee-price" min="0" required class="w-full rounded-xl border border-slate-200 px-3 py-2 font-extrabold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">MRP (₹)</label>
          <input type="number" id="fee-mrp" min="0" required class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
        </div>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Access Mode</label>
          <select id="fee-access" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold">
            <option value="paid">Paid</option>
            <option value="free">Free</option>
          </select>
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Validity (Days)</label>
          <select id="fee-validity" class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold">
            <option value="180">180 Days</option>
            <option value="365">365 Days</option>
            <option value="3650">Lifetime</option>
          </select>
        </div>
      </div>
      <label class="inline-flex items-center gap-2 font-bold text-emerald-800 cursor-pointer">
        <input type="checkbox" id="fee-first-free" class="w-4 h-4 accent-[#0A3D2E]">
        <span>1st Paper Free (Free Trial)</span>
      </label>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('stFeeModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#F97316] text-white font-extrabold">Save Pricing</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Add Sub-Exam -->
<div id="stSubModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 class="text-base font-extrabold text-[#0A3D2E]">Add Sub-Exam</h3>
      <button type="button" onclick="document.getElementById('stSubModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form onsubmit="submitStudioSub(event)" class="space-y-3 text-xs">
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Parent Exam *</label>
        <select id="st-sub-cat" required class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold">
          <?php foreach ($studioExams as $ex): ?>
            <option value="<?= (int) $ex['id'] ?>" <?= (int) $ex['id'] === $selectedExamId ? 'selected' : '' ?>>
              <?= htmlspecialchars((string) $ex['exam_name'], ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sub-Exam Code *</label>
          <input id="st-sub-code" required placeholder="e.g. CSE" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold uppercase">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Selling Price (₹)</label>
          <input type="number" id="st-sub-price" value="499" min="0" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
        </div>
      </div>
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Full Name *</label>
        <input id="st-sub-name" required placeholder="e.g. Civil Services Examination" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-semibold">
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('stSubModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#F97316] text-white font-extrabold">Create Sub-Exam</button>
      </div>
    </form>
  </div>
</div>

<!-- Modal: Bulk Generate 2011–2026 Papers -->
<div id="stBulkModal" class="hidden fixed inset-0 z-50 bg-slate-950/50 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl max-w-md w-full p-6 shadow-2xl space-y-4">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
      <h3 class="text-base font-extrabold text-[#0A3D2E]">Generate Year-Wise Papers (2011–2026)</h3>
      <button type="button" onclick="document.getElementById('stBulkModal').classList.add('hidden')" class="text-lg font-bold text-slate-400">&times;</button>
    </div>
    <form onsubmit="submitBulkYears(event)" class="space-y-3 text-xs">
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Sub-Exam *</label>
        <select id="bulk-sub-id" required class="w-full rounded-xl border border-slate-200 px-3 py-2 bg-white font-bold">
          <?php foreach ($studioSubExams as $se):
            $sId = (int) ($se['sub_exam_id'] ?? $se['id']);
          ?>
            <option value="<?= $sId ?>" data-cat="<?= (int) $se['exam_category_id'] ?>" <?= (int) $se['exam_category_id'] === $selectedExamId ? 'selected' : '' ?>>
              <?= htmlspecialchars($se['exam_code'] . ' • ' . $se['sub_exam_code'] . ' (' . $se['sub_exam_full_name'] . ')', ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Start Year</label>
          <input type="number" id="bulk-start" value="2011" min="1990" max="2035" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-500 mb-1">End Year</label>
          <input type="number" id="bulk-end" value="2026" min="1990" max="2035" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold">
        </div>
      </div>
      <div class="flex justify-end gap-2 pt-2">
        <button type="button" onclick="document.getElementById('stBulkModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 text-slate-600 font-bold">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0284C7] text-white font-extrabold">Generate Papers</button>
      </div>
    </form>
  </div>
</div>

<script>
  const STUDIO_EXAMS = <?= json_encode($studioExams, JSON_UNESCAPED_UNICODE) ?>;
  const STUDIO_SUBS = <?= json_encode($studioSubExams, JSON_UNESCAPED_UNICODE) ?>;

  function filterPreviewBySubExam(subId) {
    const cards = document.querySelectorAll('#previewStrip [data-preview-card]');
    const badge = document.getElementById('previewFilterBadge');
    const resetBtn = document.getElementById('resetPreviewBtn');
    document.querySelectorAll('[data-sub-node]').forEach(n => {
      n.classList.toggle('ring-2', Number(n.dataset.subNode) === Number(subId) && subId > 0);
      n.classList.toggle('ring-[#0284C7]', Number(n.dataset.subNode) === Number(subId) && subId > 0);
    });
    cards.forEach(c => {
      c.classList.toggle('hidden', subId > 0 && Number(c.dataset.subId) !== Number(subId));
    });
    if (subId > 0) {
      const sub = STUDIO_SUBS.find(s => Number(s.id) === Number(subId));
      if (badge && sub) {
        badge.textContent = sub.sub_exam_code;
        badge.classList.remove('hidden');
      }
      if (resetBtn) resetBtn.classList.remove('hidden');
    } else {
      if (badge) badge.classList.add('hidden');
      if (resetBtn) resetBtn.classList.add('hidden');
    }
  }

  function openStudioExamModal(id) {
    const ex = id ? STUDIO_EXAMS.find(x => Number(x.id) === Number(id)) : null;
    document.getElementById('stExamModalTitle').textContent = ex ? 'Edit Exam Body' : 'Add Exam Body';
    document.getElementById('st-cat-id').value = ex ? ex.id : '0';
    document.getElementById('st-cat-name').value = ex ? ex.exam_name : '';
    document.getElementById('st-cat-code').value = ex ? ex.exam_code : '';
    document.getElementById('st-cat-logo').value = '';
    document.getElementById('stExamModal').classList.remove('hidden');
  }

  async function submitStudioExam(e) {
    e.preventDefault();
    const fd = new FormData();
    fd.append('id', document.getElementById('st-cat-id').value || '0');
    fd.append('exam_name', document.getElementById('st-cat-name').value.trim());
    fd.append('exam_code', document.getElementById('st-cat-code').value.trim());
    const f = document.getElementById('st-cat-logo')?.files?.[0];
    if (f) fd.append('logo', f);

    const headers = { 'X-CSRF-Token': CSRF_TOKEN };
    if (Auth.getToken()) headers['Authorization'] = `Bearer ${Auth.getToken()}`;
    const res = await fetch('../api/hierarchy_api.php?action=categories/save', { method: 'POST', headers, body: fd });
    const d = await res.json().catch(() => ({}));
    if (!res.ok || !d.success) return showToast(d.error || 'Failed to save exam.', 'error');
    showToast('Exam saved!');
    window.location.href = `exam-studio.php?tab=overview&exam_id=${d.id || <?= $selectedExamId ?>}`;
  }

  function openFeeModal(subId) {
    const sub = STUDIO_SUBS.find(s => Number(s.id) === Number(subId));
    if (!sub) return;
    document.getElementById('stFeeTitle').textContent = `Edit ${sub.sub_exam_code} Fee & Rules`;
    document.getElementById('fee-sub-id').value = sub.id;
    document.getElementById('fee-price').value = Number(sub.selling_price || 499).toFixed(0);
    document.getElementById('fee-mrp').value = Number(sub.mrp_price || 999).toFixed(0);
    document.getElementById('fee-access').value = sub.access_type || 'paid';
    document.getElementById('fee-validity').value = String(sub.validity_days || 365);
    document.getElementById('fee-first-free').checked = Number(sub.first_paper_free ?? 1) === 1;
    document.getElementById('stFeeModal').classList.remove('hidden');
  }

  async function submitStudioFee(e) {
    e.preventDefault();
    const headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
    if (Auth.getToken()) headers['Authorization'] = `Bearer ${Auth.getToken()}`;
    const res = await fetch('../api/hierarchy_api.php?action=update_sub_exam_pricing', {
      method: 'POST',
      headers,
      body: JSON.stringify({
        id: Number(document.getElementById('fee-sub-id').value),
        selling_price: Number(document.getElementById('fee-price').value || 0),
        mrp_price: Number(document.getElementById('fee-mrp').value || 0),
        access_type: document.getElementById('fee-access').value,
        validity_days: Number(document.getElementById('fee-validity').value || 365),
        first_paper_free: document.getElementById('fee-first-free').checked ? 1 : 0,
      })
    });
    const d = await res.json().catch(() => ({}));
    if (!res.ok || !d.success) return showToast(d.error || 'Failed to update fee.', 'error');
    showToast('Pricing updated!');
    location.reload();
  }

  function openStudioSubModal() { document.getElementById('stSubModal').classList.remove('hidden'); }
  async function submitStudioSub(e) {
    e.preventDefault();
    const headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
    if (Auth.getToken()) headers['Authorization'] = `Bearer ${Auth.getToken()}`;
    const res = await fetch('../api/hierarchy_api.php?action=create_sub_exam', {
      method: 'POST',
      headers,
      body: JSON.stringify({
        exam_category_id: Number(document.getElementById('st-sub-cat').value),
        sub_exam_code: document.getElementById('st-sub-code').value.trim(),
        sub_exam_full_name: document.getElementById('st-sub-name').value.trim(),
        selling_price: Number(document.getElementById('st-sub-price').value || 499),
        mrp_price: 999,
        access_type: 'paid',
        validity_days: 365,
        is_purchasable: 1,
        first_paper_free: 1,
      })
    });
    const d = await res.json().catch(() => ({}));
    if (!res.ok || !d.success) return showToast(d.error || 'Failed to create sub-exam.', 'error');
    showToast('Sub-Exam created!');
    location.reload();
  }

  function openBulkYearsModal() { document.getElementById('stBulkModal').classList.remove('hidden'); }
  async function submitBulkYears(e) {
    e.preventDefault();
    const sel = document.getElementById('bulk-sub-id');
    const opt = sel.options[sel.selectedIndex];
    const headers = { 'Content-Type': 'application/json', 'X-CSRF-Token': CSRF_TOKEN };
    if (Auth.getToken()) headers['Authorization'] = `Bearer ${Auth.getToken()}`;
    const res = await fetch('../api/hierarchy_api.php?action=papers/bulk_generate', {
      method: 'POST',
      headers,
      body: JSON.stringify({
        exam_category_id: Number(opt.dataset.cat),
        sub_exam_id: Number(sel.value),
        start_year: Number(document.getElementById('bulk-start').value || 2011),
        end_year: Number(document.getElementById('bulk-end').value || 2026),
        duration_mins: 120,
        total_marks: 200,
        negative_marks: 0.66,
        status: 'published',
      })
    });
    const d = await res.json().catch(() => ({}));
    if (!res.ok || !d.success) return showToast(d.error || 'Failed to generate papers.', 'error');
    showToast(`Generated ${d.created || 0} missing year paper(s)!`);
    location.reload();
  }
</script>
