<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

$sessionUserId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

// Handle AJAX bookmark management actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_GET['ajax'] ?? '') === '1') {
    header('Content-Type: application/json; charset=utf-8');
    if ($sessionUserId <= 0) {
        http_response_code(401);
        echo json_encode(['success' => false, 'error' => 'Session expired.']);
        exit;
    }
    $body = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
    $action = (string) ($body['action'] ?? '');
    $bmId = (int) ($body['bookmark_id'] ?? 0);
    $qId = (int) ($body['question_id'] ?? 0);

    try {
        if ($action === 'save_note' && $bmId > 0) {
            $note = trim((string) ($body['personal_note'] ?? ''));
            $pdo->prepare('UPDATE student_bookmarks SET personal_note = ? WHERE id = ? AND user_id = ?')
                ->execute([$note !== '' ? $note : null, $bmId, $sessionUserId]);
            echo json_encode(['success' => true, 'message' => 'Revision note saved!']);
        } elseif ($action === 'toggle_status' && $bmId > 0) {
            $newSt = ($body['revision_status'] ?? 'mastered') === 'mastered' ? 'mastered' : 'to_revise';
            $pdo->prepare('UPDATE student_bookmarks SET revision_status = ? WHERE id = ? AND user_id = ?')
                ->execute([$newSt, $bmId, $sessionUserId]);
            echo json_encode(['success' => true, 'revision_status' => $newSt]);
        } elseif ($action === 'remove_bookmark' && $bmId > 0) {
            $pdo->prepare('DELETE FROM student_bookmarks WHERE id = ? AND user_id = ?')->execute([$bmId, $sessionUserId]);
            if ($qId > 0) {
                $pdo->prepare('DELETE FROM bookmarks WHERE user_id = ? AND question_id = ?')->execute([$sessionUserId, $qId]);
            }
            echo json_encode(['success' => true, 'message' => 'Bookmark removed.']);
        } else {
            http_response_code(422);
            echo json_encode(['success' => false, 'error' => 'Invalid action.']);
        }
    } catch (Throwable $e) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => $e->getMessage()]);
    }
    exit;
}

$pageTitle = 'Bookmarked Questions — PYQLAB';
$pageBreadcrumb = 'Bookmarked Questions';
$pageHeading = 'Bookmarked Questions & Revision Hub';
$showTopSearch = false;
$showTargetSwitcher = false;

require_once __DIR__ . '/includes/student_header.php';

$bmStmt = $pdo->prepare(
    'SELECT sb.id AS bookmark_id, sb.question_id, sb.paper_id, sb.personal_note, sb.revision_status, sb.created_at,
            COALESCE(ywp.paper_year, q.exam_year, 0) AS exam_year,
            COALESCE(pq.question_type, q.question_type, "mcq") AS question_type,
            COALESCE(pq.question_en, q.question_en) AS question_en,
            COALESCE(pq.question_hi, q.question_hi) AS question_hi,
            pq.options_json AS pq_options_json,
            q.options_en AS q_options_en,
            q.options_hi AS q_options_hi,
            COALESCE(pq.correct_option, q.correct_option) AS correct_option,
            COALESCE(pq.explanation_en, q.explanation_en) AS explanation_en,
            COALESCE(pq.explanation_hi, q.explanation_hi) AS explanation_hi,
            COALESCE(q.difficulty, "medium") AS difficulty,
            COALESCE(ec.exam_code, e.code, "EXAM") AS exam_code,
            COALESCE(ywp.paper_title, ep.title, "") AS paper_title
     FROM student_bookmarks sb
     LEFT JOIN pyq_questions pq ON pq.id = sb.question_id
     LEFT JOIN year_wise_papers ywp ON ywp.id = COALESCE(sb.paper_id, pq.paper_id)
     LEFT JOIN exam_categories ec ON ec.id = pq.exam_category_id
     LEFT JOIN questions q ON q.id = sb.question_id AND pq.id IS NULL
     LEFT JOIN exams e ON e.id = q.exam_id
     LEFT JOIN exam_papers ep ON ep.id = COALESCE(sb.paper_id, q.paper_id)
     WHERE sb.user_id = ?
       AND (pq.id IS NOT NULL OR q.id IS NOT NULL)
     ORDER BY sb.id DESC'
);
$bmStmt->execute([$userId]);
$rawBookmarks = $bmStmt->fetchAll();

$bookmarks = [];
$toReviseCnt = 0;
$masteredCnt = 0;
foreach ($rawBookmarks as $b) {
    if ($b['revision_status'] === 'mastered') {
        $masteredCnt++;
    } else {
        $toReviseCnt++;
    }
    $optsEn = [];
    $optsHi = [];
    if (!empty($b['pq_options_json'])) {
        $decoded = json_decode((string) $b['pq_options_json'], true) ?: [];
        $optsEn = $decoded['en'] ?? $decoded;
        $optsHi = $decoded['hi'] ?? [];
    } else {
        $optsEn = json_decode((string) ($b['q_options_en'] ?? ''), true) ?: [];
        $optsHi = json_decode((string) ($b['q_options_hi'] ?? ''), true) ?: [];
    }
    $bookmarks[] = [
        'bookmark_id' => (int) $b['bookmark_id'],
        'question_id' => (int) $b['question_id'],
        'exam_code' => str_replace('_', ' ', strtoupper((string) $b['exam_code'])),
        'exam_year' => (int) $b['exam_year'],
        'paper_title' => (string) $b['paper_title'],
        'difficulty' => (string) $b['difficulty'],
        'question_en' => (string) $b['question_en'],
        'question_hi' => (string) ($b['question_hi'] ?? ''),
        'options_en' => $optsEn,
        'options_hi' => $optsHi,
        'correct_option' => strtoupper((string) $b['correct_option']),
        'explanation_en' => (string) ($b['explanation_en'] ?? ''),
        'explanation_hi' => (string) ($b['explanation_hi'] ?? ''),
        'personal_note' => (string) ($b['personal_note'] ?? ''),
        'revision_status' => (string) $b['revision_status'],
    ];
}
?>

<!-- Top Banner & Mini Quiz Launcher -->
<section class="bg-gradient-to-r from-[#0F3D2E] to-[#14533D] text-white rounded-3xl p-6 shadow-md flex flex-wrap items-center justify-between gap-4">
  <div class="space-y-1">
    <span class="text-[11px] font-extrabold uppercase tracking-wider text-amber-300">Active Recall &amp; Revision</span>
    <h2 class="text-xl sm:text-2xl font-extrabold">Saved PYQs (<span id="bmTotalBanner"><?= count($bookmarks) ?></span>)</h2>
    <p class="text-xs text-emerald-100/85">
      Needs Revision: <strong><?= $toReviseCnt ?></strong> • Mastered: <strong><?= $masteredCnt ?></strong>
    </p>
  </div>
  <div class="flex flex-wrap items-center gap-2.5">
    <div class="flex bg-white/10 rounded-xl p-1 text-xs font-bold">
      <button type="button" onclick="setBmLang('en')" id="bmLangEn" class="px-3 py-1.5 rounded-lg bg-[#F97316] text-white">English</button>
      <button type="button" onclick="setBmLang('hi')" id="bmLangHi" class="px-3 py-1.5 rounded-lg text-emerald-100">हिंदी</button>
      <button type="button" onclick="setBmLang('both')" id="bmLangBoth" class="px-3 py-1.5 rounded-lg text-emerald-100">Both</button>
    </div>
    <?php if (!empty($bookmarks)): ?>
      <button type="button" onclick="startMiniQuiz()" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold shadow transition">
        Practice Bookmarked (Mini Quiz) &rarr;
      </button>
    <?php endif; ?>
  </div>
</section>

<!-- Filters Bar -->
<section class="bg-white rounded-2xl border border-slate-200 p-4 shadow-xs flex flex-wrap items-center justify-between gap-3 text-xs">
  <div class="flex flex-wrap gap-2">
    <button type="button" onclick="setBmStatus('all')" data-st="all" class="bm-st-tab px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold">All</button>
    <button type="button" onclick="setBmStatus('to_revise')" data-st="to_revise" class="bm-st-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold">Needs Revision</button>
    <button type="button" onclick="setBmStatus('mastered')" data-st="mastered" class="bm-st-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold">Mastered</button>
  </div>
  <div class="flex flex-wrap gap-2">
    <select id="bmExamFilter" onchange="renderBookmarks()" class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] font-semibold">
      <option value="">All Exams</option>
      <option value="UPSC">UPSC</option>
      <option value="UPPSC">UPPSC</option>
      <option value="BPSC">BPSC</option>
      <option value="UGC NET">UGC NET</option>
    </select>
    <input type="text" id="bmSearch" oninput="renderBookmarks()" placeholder="Search saved PYQs..." class="border border-slate-200 rounded-xl px-3 py-2 bg-[#F4F8F6] outline-none">
  </div>
</section>

<!-- Bookmarks List -->
<section id="bmCardsContainer" class="space-y-4"></section>

<!-- Mini Quiz Modal -->
<div id="miniQuizModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 backdrop-blur-xs flex items-center justify-center p-4">
  <div class="bg-white rounded-3xl max-w-2xl w-full shadow-2xl border border-slate-200 overflow-hidden">
    <div class="px-6 py-4 bg-[#0F3D2E] text-white flex items-center justify-between">
      <div>
        <div class="text-[10px] font-bold uppercase tracking-wider text-amber-300">Bookmarked Mini Quiz</div>
        <h3 class="text-base font-extrabold" id="mqCounter">Question 1 of 1</h3>
      </div>
      <button type="button" onclick="document.getElementById('miniQuizModal').classList.add('hidden')" class="w-8 h-8 rounded-lg bg-white/10 text-white font-bold">&times;</button>
    </div>
    <div id="mqBody" class="p-6 space-y-4 text-sm"></div>
  </div>
</div>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
<script>
  let bookmarksData = <?= json_encode($bookmarks, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
  let bmLang = 'en';
  let bmStatusFilter = 'all';
  let revealedAnswers = new Set();
  let mqIndex = 0;
  let mqScore = 0;

  function setBmLang(l) {
    bmLang = l;
    ['en', 'hi', 'both'].forEach(k => {
      const el = document.getElementById('bmLang' + k.charAt(0).toUpperCase() + k.slice(1));
      if (el) el.className = k === l ? 'px-3 py-1.5 rounded-lg bg-[#F97316] text-white' : 'px-3 py-1.5 rounded-lg text-emerald-100';
    });
    renderBookmarks();
  }

  function setBmStatus(st) {
    bmStatusFilter = st;
    document.querySelectorAll('.bm-st-tab').forEach(btn => {
      btn.className = btn.dataset.st === st
        ? 'bm-st-tab px-4 py-2 rounded-xl bg-[#0F3D2E] text-white font-bold'
        : 'bm-st-tab px-4 py-2 rounded-xl bg-[#F4F8F6] text-slate-700 font-bold';
    });
    renderBookmarks();
  }

  function toggleRevealAnswer(bmId) {
    if (revealedAnswers.has(bmId)) revealedAnswers.delete(bmId);
    else revealedAnswers.add(bmId);
    renderBookmarks();
  }

  async function saveBmNote(bmId) {
    const note = document.getElementById(`bmNote_${bmId}`).value;
    const res = await fetch('student_bookmarks.php?ajax=1', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'save_note', bookmark_id: bmId, personal_note: note })
    }).then(r => r.json());
    if (res.success) {
      const item = bookmarksData.find(x => x.bookmark_id === bmId);
      if (item) item.personal_note = note;
      showToast(res.message);
    } else showToast(res.error || 'Error', 'error');
  }

  async function toggleMastered(bmId, currentStatus) {
    const nextStatus = currentStatus === 'mastered' ? 'to_revise' : 'mastered';
    const res = await fetch('student_bookmarks.php?ajax=1', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'toggle_status', bookmark_id: bmId, revision_status: nextStatus })
    }).then(r => r.json());
    if (res.success) {
      const item = bookmarksData.find(x => x.bookmark_id === bmId);
      if (item) item.revision_status = nextStatus;
      renderBookmarks();
      showToast(nextStatus === 'mastered' ? 'Marked as Mastered!' : 'Moved to Needs Revision');
    }
  }

  async function removeBm(bmId, qId) {
    if (!confirm('Remove this question from bookmarks?')) return;
    const res = await fetch('student_bookmarks.php?ajax=1', {
      method: 'POST', headers: { 'Content-Type': 'application/json' },
      body: JSON.stringify({ action: 'remove_bookmark', bookmark_id: bmId, question_id: qId })
    }).then(r => r.json());
    if (res.success) {
      bookmarksData = bookmarksData.filter(x => x.bookmark_id !== bmId);
      document.getElementById('bmTotalBanner').textContent = String(bookmarksData.length);
      const sb = document.getElementById('bmCount');
      if (sb) sb.textContent = String(bookmarksData.length);
      renderBookmarks();
      showToast(res.message);
    }
  }

  function renderBookmarks() {
    const ex = document.getElementById('bmExamFilter').value.toUpperCase();
    const q = document.getElementById('bmSearch').value.trim().toLowerCase();

    const filtered = bookmarksData.filter(b => {
      if (bmStatusFilter !== 'all' && b.revision_status !== bmStatusFilter) return false;
      if (ex && b.exam_code.toUpperCase() !== ex) return false;
      if (q && !(`${b.question_en} ${b.question_hi} ${b.paper_title} ${b.personal_note}`.toLowerCase().includes(q))) return false;
      return true;
    });

    const container = document.getElementById('bmCardsContainer');
    if (!filtered.length) {
      container.innerHTML = `
        <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center space-y-2">
          <div class="text-sm font-extrabold text-[#0F3D2E]">No bookmarked questions found</div>
          <p class="text-xs text-slate-500">Star questions during a test or inside Detailed Solutions to build your revision deck.</p>
        </div>
      `;
      return;
    }

    container.innerHTML = filtered.map(b => {
      const showAns = revealedAnswers.has(b.bookmark_id);
      const isMastered = b.revision_status === 'mastered';
      const qHtml = bmLang === 'both'
        ? `<div class="space-y-2"><div class="text-slate-900 font-semibold">${escapeHtml(b.question_en)}</div>${b.question_hi ? `<div class="text-slate-700 text-sm border-t border-slate-100 pt-2">${escapeHtml(b.question_hi)}</div>` : ''}</div>`
        : `<div class="text-slate-900 font-semibold">${escapeHtml((bmLang === 'hi' && b.question_hi) ? b.question_hi : b.question_en)}</div>`;
      const opts = (bmLang === 'hi' && b.options_hi && Object.keys(b.options_hi).length) ? b.options_hi : b.options_en;
      const exp = (bmLang === 'hi' && b.explanation_hi) ? b.explanation_hi : b.explanation_en;

      return `
        <div class="bg-white rounded-2xl border border-slate-200 p-5 shadow-xs space-y-4">
          <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
            <div class="flex flex-wrap items-center gap-2">
              <span class="px-2.5 py-0.5 rounded-lg bg-[#0F3D2E] text-white font-extrabold uppercase">${escapeHtml(b.exam_code)} ${b.exam_year}</span>
              ${b.paper_title ? `<span class="text-slate-500 font-semibold">${escapeHtml(b.paper_title)}</span>` : ''}
              <span class="px-2.5 py-0.5 rounded-full font-bold ${isMastered ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800'}">
                ${isMastered ? 'Mastered' : 'Needs Revision'}
              </span>
            </div>
            <div class="flex flex-wrap gap-2">
              <button type="button" onclick="toggleRevealAnswer(${b.bookmark_id})" class="px-3 py-1 rounded-lg bg-[#F4F8F6] border border-slate-200 text-[#0F3D2E] font-bold hover:border-[#0F3D2E]">
                ${showAns ? 'Hide Answer' : 'Show Answer & Explanation'}
              </button>
              <button type="button" onclick="toggleMastered(${b.bookmark_id}, '${b.revision_status}')" class="px-3 py-1 rounded-lg ${isMastered ? 'bg-slate-100 text-slate-700' : 'bg-emerald-600 text-white'} font-bold">
                ${isMastered ? 'Unmark Mastered' : 'Mark as Mastered'}
              </button>
              <button type="button" onclick="removeBm(${b.bookmark_id}, ${b.question_id})" class="px-3 py-1 rounded-lg bg-red-50 border border-red-200 text-red-700 font-bold">Remove</button>
            </div>
          </div>

          <div class="text-sm sm:text-[15px] whitespace-pre-line leading-relaxed">${qHtml}</div>

          <div class="grid sm:grid-cols-2 gap-2 text-xs">
            ${['A', 'B', 'C', 'D'].map(k => `
              <div class="p-2.5 rounded-xl border ${showAns && k === b.correct_option ? 'bg-emerald-50 border-emerald-400 font-bold text-emerald-900' : 'bg-slate-50 border-slate-200 text-slate-800'}">
                <strong>(${k})</strong> ${escapeHtml(opts?.[k] || '')}
              </div>
            `).join('')}
          </div>

          ${showAns ? `
            <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs text-emerald-950">
              <div class="font-extrabold mb-1">Official Answer: (${escapeHtml(b.correct_option)})</div>
              <p class="whitespace-pre-line">${escapeHtml(exp || 'No explanation added.')}</p>
            </div>
          ` : ''}

          <div class="pt-3 border-t border-slate-100 flex flex-col sm:flex-row gap-2">
            <input type="text" id="bmNote_${b.bookmark_id}" value="${escapeHtml(b.personal_note)}" placeholder="Add personal revision note or mnemonic..." class="flex-1 border border-slate-200 rounded-xl px-3 py-2 text-xs bg-[#F4F8F6] focus:bg-white outline-none">
            <button type="button" onclick="saveBmNote(${b.bookmark_id})" class="px-4 py-2 rounded-xl bg-[#0F3D2E] hover:bg-[#14533D] text-white text-xs font-bold">Save Note</button>
          </div>
        </div>
      `;
    }).join('');
  }

  function startMiniQuiz() {
    if (!bookmarksData.length) return;
    mqIndex = 0;
    mqScore = 0;
    document.getElementById('miniQuizModal').classList.remove('hidden');
    renderMiniQuizQ();
  }

  function renderMiniQuizQ() {
    if (mqIndex >= bookmarksData.length) {
      document.getElementById('mqCounter').textContent = 'Mini Quiz Completed';
      document.getElementById('mqBody').innerHTML = `
        <div class="text-center py-6 space-y-3">
          <div class="text-3xl font-black text-[#0F3D2E]">${mqScore} / ${bookmarksData.length}</div>
          <p class="text-xs text-slate-500">Great active-recall session on your bookmarked PYQs!</p>
          <button type="button" onclick="document.getElementById('miniQuizModal').classList.add('hidden')" class="px-5 py-2.5 rounded-xl bg-[#F97316] text-white text-xs font-bold">Close</button>
        </div>
      `;
      return;
    }
    const q = bookmarksData[mqIndex];
    document.getElementById('mqCounter').textContent = `Question ${mqIndex + 1} of ${bookmarksData.length}`;
    document.getElementById('mqBody').innerHTML = `
      <div class="font-semibold text-slate-900 whitespace-pre-line">${escapeHtml(q.question_en)}</div>
      <div class="space-y-2">
        ${['A', 'B', 'C', 'D'].map(k => `
          <button type="button" onclick="answerMiniQuiz('${k}')" class="w-full text-left p-3 rounded-xl border border-slate-200 hover:border-[#F97316] hover:bg-amber-50/50 text-xs font-semibold">
            <strong>(${k})</strong> ${escapeHtml(q.options_en?.[k] || '')}
          </button>
        `).join('')}
      </div>
    `;
  }

  function answerMiniQuiz(choice) {
    const q = bookmarksData[mqIndex];
    if (choice === q.correct_option) {
      mqScore++;
      showToast('Correct!');
    } else {
      showToast(`Incorrect — Official Answer is (${q.correct_option})`, 'warn');
    }
    mqIndex++;
    renderMiniQuizQ();
  }

  renderBookmarks();
</script>
