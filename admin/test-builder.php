<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
require_permission('tests.view');
$pageTitle = 'Paper Test Builder — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';

$paperId = (int) ($_GET['paper_id'] ?? 0);
$justImported = !empty($_GET['imported']);

// Handle one-click Publish Paper POST or Simulator Controls POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $paperId > 0) {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    $postAction = (string) ($_POST['action'] ?? '');
    if (!empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $csrf)) {
        if ($postAction === 'publish_paper' && hasAdminPerm($sessionUser, 'questions.publish')) {
            $pdo->prepare("UPDATE exam_papers SET status = 'published' WHERE id = ?")->execute([$paperId]);
            $pdo->prepare("UPDATE questions SET status = 'published' WHERE paper_id = ?")->execute([$paperId]);
            $publishSuccess = true;
        } elseif ($postAction === 'save_simulator_controls' && hasAdminPerm($sessionUser, 'tests.view')) {
            $disablePalette = !empty($_POST['disable_question_palette']) ? 1 : 0;
            $allowPause = !empty($_POST['allow_test_pause']) ? 1 : 0;
            $maxPauses = max(0, (int) ($_POST['max_pauses'] ?? 0));
            $pdo->prepare('UPDATE exam_papers SET disable_question_palette = ?, allow_test_pause = ?, max_pauses = ? WHERE id = ?')
                ->execute([$disablePalette, $allowPause, $maxPauses, $paperId]);
            $pdo->prepare('UPDATE tests t JOIN exam_papers ep ON ep.test_id = t.id SET t.disable_question_palette = ?, t.allow_test_pause = ?, t.max_pauses = ? WHERE ep.id = ?')
                ->execute([$disablePalette, $allowPause, $maxPauses, $paperId]);
            $controlsSaved = true;
        }
    }
}

$papers = $pdo->query(
    'SELECT ep.*, e.code AS exam_code
     FROM exam_papers ep
     JOIN exams e ON e.id = ep.exam_id
     ORDER BY ep.id DESC
     LIMIT 30'
)->fetchAll();

if ($paperId <= 0 && !empty($papers)) {
    $paperId = (int) $papers[0]['id'];
}

$activePaper = null;
$paperQuestions = [];
if ($paperId > 0) {
    $pStmt = $pdo->prepare('SELECT ep.*, e.code AS exam_code FROM exam_papers ep JOIN exams e ON e.id = ep.exam_id WHERE ep.id = ? LIMIT 1');
    $pStmt->execute([$paperId]);
    $activePaper = $pStmt->fetch() ?: null;

    if ($activePaper) {
        $qStmt = $pdo->prepare('SELECT * FROM questions WHERE paper_id = ? ORDER BY question_order ASC, id ASC');
        $qStmt->execute([$paperId]);
        $paperQuestions = $qStmt->fetchAll();
    }
}
?>

<div class="space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-navy">Test &amp; Paper Builder</h1>
      <p class="text-xs text-slate-600">Review complete grouped Previous Year Question Papers (#1 to #N) before publishing.</p>
    </div>
    <div class="flex items-center gap-2">
      <a href="pyq-question-bank.php" class="px-4 py-2 rounded-lg bg-white border border-slate-300 text-navy text-xs font-bold hover:bg-slate-50">&larr; Back to Question Bank</a>
      <a href="test-exam-builder.php" class="px-4 py-2 rounded-lg bg-navy text-white text-xs font-bold hover:bg-emerald-900">All Mock Tests</a>
    </div>
  </div>

  <?php if ($justImported && $activePaper): ?>
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-sm font-bold">
      Successfully imported <?= count($paperQuestions) ?> bilingual questions into "<?= htmlspecialchars($activePaper['title'], ENT_QUOTES, 'UTF-8') ?>"!
    </div>
  <?php endif; ?>

  <?php if (!empty($publishSuccess)): ?>
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-sm font-bold">
      Paper and all <?= count($paperQuestions) ?> questions are now published!
    </div>
  <?php endif; ?>

  <?php if (!empty($controlsSaved)): ?>
    <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-300 text-emerald-900 text-sm font-bold">
      Simulator controls (Question Palette &amp; Pause settings) saved!
    </div>
  <?php endif; ?>

  <!-- Paper Selector -->
  <?php if (!empty($papers)): ?>
    <form method="GET" class="bg-white p-4 rounded-xl border border-slate-200 flex flex-wrap items-center gap-3">
      <label class="text-xs font-bold uppercase text-slate-500">Select Paper:</label>
      <select name="paper_id" onchange="this.form.submit()" class="flex-1 min-w-[260px] border border-slate-200 rounded-lg p-2 text-sm font-semibold text-navy bg-white">
        <?php foreach ($papers as $p): ?>
          <option value="<?= (int) $p['id'] ?>" <?= (int) $p['id'] === $paperId ? 'selected' : '' ?>>
            [<?= htmlspecialchars($p['exam_code'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $p['exam_year'] ?>] <?= htmlspecialchars($p['title'], ENT_QUOTES, 'UTF-8') ?> (<?= (int) $p['total_questions'] ?> Qs • <?= htmlspecialchars($p['status'], ENT_QUOTES, 'UTF-8') ?>)
          </option>
        <?php endforeach; ?>
      </select>
    </form>
  <?php endif; ?>

  <?php if ($activePaper): ?>
    <!-- Active Paper Summary Card -->
    <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm flex flex-wrap items-center justify-between gap-4">
      <div class="space-y-1.5">
        <div class="flex flex-wrap items-center gap-2 text-xs">
          <span class="px-2.5 py-0.5 rounded-full bg-navy text-white font-bold"><?= htmlspecialchars($activePaper['exam_code'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $activePaper['exam_year'] ?></span>
          <span class="px-2.5 py-0.5 rounded-full <?= $activePaper['access_type'] === 'free' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?> font-bold uppercase"><?= htmlspecialchars($activePaper['access_type'], ENT_QUOTES, 'UTF-8') ?></span>
          <span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-700 font-bold uppercase"><?= htmlspecialchars($activePaper['status'], ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <h2 class="text-xl font-extrabold text-navy"><?= htmlspecialchars($activePaper['title'], ENT_QUOTES, 'UTF-8') ?></h2>
        <p class="text-xs text-slate-600">
          <strong><?= count($paperQuestions) ?></strong> Questions •
          <strong><?= (int) $activePaper['duration_minutes'] ?></strong> Minutes •
          Marking: <strong>+<?= number_format((float) $activePaper['marks_per_question'], 2) ?></strong> / <strong>-<?= number_format((float) $activePaper['negative_marks'], 2) ?></strong>
        </p>
      </div>
      <div class="flex flex-wrap gap-2">
        <?php if ($activePaper['status'] !== 'published' && hasAdminPerm($sessionUser, 'questions.publish')): ?>
          <form method="POST">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="publish_paper">
            <button type="submit" class="px-4 py-2.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold shadow">Publish Entire Paper</button>
          </form>
        <?php endif; ?>
        <a href="../exam-simulator.php?paper_id=<?= (int) $activePaper['id'] ?>" target="_blank" class="px-4 py-2.5 rounded-xl bg-saffron hover:bg-orange-600 text-white text-xs font-bold shadow">Preview Test &rarr;</a>
      </div>
    </div>

    <!-- Admin Simulator Controls: Question Palette & Pause/Resume -->
    <form method="POST" class="bg-white rounded-2xl border border-slate-200 p-5 shadow-sm flex flex-wrap items-center justify-between gap-4 text-xs">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="save_simulator_controls">
      <div class="flex flex-wrap items-center gap-5">
        <label class="inline-flex items-center gap-2 font-bold text-navy cursor-pointer">
          <input type="checkbox" name="disable_question_palette" value="1" <?= !empty($activePaper['disable_question_palette']) ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-300 text-saffron focus:ring-saffron">
          <span>Disable Question Palette (Sequential Mode)</span>
        </label>
        <label class="inline-flex items-center gap-2 font-bold text-navy cursor-pointer">
          <input type="checkbox" name="allow_test_pause" value="1" <?= !isset($activePaper['allow_test_pause']) || !empty($activePaper['allow_test_pause']) ? 'checked' : '' ?> class="w-4 h-4 rounded border-slate-300 text-saffron focus:ring-saffron">
          <span>Allow Test Pause / Resume</span>
        </label>
        <label class="inline-flex items-center gap-2 font-bold text-slate-600">
          <span>Max Pauses (0 = Unlimited):</span>
          <input type="number" name="max_pauses" min="0" max="50" value="<?= (int) ($activePaper['max_pauses'] ?? 0) ?>" class="w-16 border border-slate-200 rounded-lg px-2 py-1 text-navy font-bold">
        </label>
      </div>
      <button type="submit" class="px-4 py-2 rounded-xl bg-navy hover:bg-emerald-900 text-white font-bold transition">
        Save Simulator Controls
      </button>
    </form>

    <!-- Ordered Questions #1..#N -->
    <div class="space-y-3">
      <?php foreach ($paperQuestions as $idx => $q):
        $optsEn = json_decode((string) $q['options_en'], true) ?: [];
        $optsHi = json_decode((string) ($q['options_hi'] ?? ''), true) ?: [];
      ?>
      <div class="bg-white rounded-xl border border-slate-200 p-5 space-y-3">
        <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
          <div class="flex items-center gap-2">
            <span class="px-2.5 py-0.5 rounded-lg bg-navy text-white font-extrabold">#<?= (int) ($q['question_order'] ?: ($idx + 1)) ?></span>
            <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 uppercase font-bold"><?= htmlspecialchars((string) $q['question_type'], ENT_QUOTES, 'UTF-8') ?></span>
            <span class="px-2 py-0.5 rounded bg-amber-50 text-amber-800 uppercase font-bold"><?= htmlspecialchars((string) $q['difficulty'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
          <span class="font-bold text-emerald-700">Answer: (<?= htmlspecialchars((string) $q['correct_option'], ENT_QUOTES, 'UTF-8') ?>)</span>
        </div>
        <div class="grid md:grid-cols-2 gap-4 text-sm">
          <div class="space-y-1.5">
            <div class="font-semibold text-slate-900 whitespace-pre-line"><?= htmlspecialchars((string) $q['question_en'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="grid grid-cols-2 gap-1.5 text-xs pt-1">
              <?php foreach (['A','B','C','D'] as $k): ?>
                <div class="p-2 rounded border <?= $q['correct_option'] === $k ? 'bg-emerald-50 border-emerald-400 font-bold' : 'bg-slate-50 border-slate-200' ?>">
                  <strong>(<?= $k ?>)</strong> <?= htmlspecialchars((string) ($optsEn[$k] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                </div>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="space-y-1.5">
            <div class="font-semibold text-slate-800 whitespace-pre-line"><?= htmlspecialchars((string) ($q['question_hi'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></div>
            <?php if (!empty($optsHi)): ?>
              <div class="grid grid-cols-2 gap-1.5 text-xs pt-1">
                <?php foreach (['A','B','C','D'] as $k): ?>
                  <div class="p-2 rounded border <?= $q['correct_option'] === $k ? 'bg-emerald-50 border-emerald-400 font-bold' : 'bg-slate-50 border-slate-200' ?>">
                    <strong>(<?= $k ?>)</strong> <?= htmlspecialchars((string) ($optsHi[$k] ?? ''), ENT_QUOTES, 'UTF-8') ?>
                  </div>
                <?php endforeach; ?>
              </div>
            <?php endif; ?>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  <?php else: ?>
    <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
      No exam papers uploaded yet. Use <strong>Bulk CSV Import</strong> or <strong>+ Add PYQ</strong> in Question Bank to create a paper.
    </div>
  <?php endif; ?>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
