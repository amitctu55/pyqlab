<?php
declare(strict_types=1);

$pageTitle = 'Bilingual PYQ Explorer — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';

$examFilter = trim((string) ($_GET['exam'] ?? ''));
$yearFilter = (int) ($_GET['year'] ?? 0);
$subjectFilter = (int) ($_GET['subject_id'] ?? 0);
$typeFilter = trim((string) ($_GET['type'] ?? ''));
$searchQ = trim((string) ($_GET['q'] ?? ''));

$exams = [];
$subjects = [];
$years = [];
$questions = [];
try {
    $exams = $pdo->query('SELECT id, code, name FROM exams ORDER BY sort_order, id')->fetchAll();
    $subjects = $pdo->query('SELECT id, name, name_hi FROM subjects ORDER BY id')->fetchAll();
    $years = $pdo->query('SELECT DISTINCT exam_year FROM questions WHERE status = "published" ORDER BY exam_year DESC')->fetchAll(PDO::FETCH_COLUMN);

    $where = ['q.status = "published"'];
    $params = [];
    if ($examFilter !== '') {
        $where[] = 'e.code = ?';
        $params[] = $examFilter;
    }
    if ($yearFilter > 0) {
        $where[] = 'q.exam_year = ?';
        $params[] = $yearFilter;
    }
    if ($subjectFilter > 0) {
        $where[] = 'q.subject_id = ?';
        $params[] = $subjectFilter;
    }
    if (in_array($typeFilter, ['mcq', 'assertion_reason', 'match_following', 'comprehension'], true)) {
        $where[] = 'q.question_type = ?';
        $params[] = $typeFilter;
    }
    if ($searchQ !== '') {
        $where[] = '(q.question_en LIKE ? OR q.question_hi LIKE ?)';
        $params[] = '%' . $searchQ . '%';
        $params[] = '%' . $searchQ . '%';
    }

    $qStmt = $pdo->prepare(
        'SELECT q.id, q.exam_year, q.question_en, q.question_hi, q.options_en, q.options_hi,
                q.correct_option, q.explanation_en, q.explanation_hi,
                e.code AS exam_code, s.name AS subject_name
         FROM questions q
         JOIN exams e ON e.id = q.exam_id
         LEFT JOIN subjects s ON s.id = q.subject_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY q.exam_year DESC, q.id DESC
         LIMIT 25'
    );
    $qStmt->execute($params);
    $questions = $qStmt->fetchAll();
} catch (Throwable) {}
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-8">

  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">FREE BILINGUAL SAMPLE BANK</div>
      <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Interactive PYQ Explorer</h1>
      <p class="text-sm sm:text-base text-[#475569] mt-1">Practice verified Previous Year Questions in English &amp; Hindi with instant answer verification.</p>
    </div>
    <a href="courses.php" class="px-5 py-2.5 rounded-xl accent-bg text-white text-xs font-bold">
      Unlock Full 2011–2026 Archive &rarr;
    </a>
  </div>

  <!-- Filter Bar -->
  <form method="GET" action="pyqs.php" class="bg-white rounded-2xl border border-[#E2E8F0] p-4 card-elevation grid sm:grid-cols-2 lg:grid-cols-12 gap-3 text-xs">
    <input type="text" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search question text (EN / HI)..."
      class="lg:col-span-3 px-3 py-2.5 rounded-xl border border-[#E2E8F0] outline-none focus:border-[#0284C7]">
    <select name="exam" class="lg:col-span-2 px-3 py-2.5 rounded-xl border border-[#E2E8F0] bg-white font-semibold">
      <option value="">All Exams</option>
      <?php foreach ($exams as $ex): ?>
        <option value="<?= htmlspecialchars($ex['code'], ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp($examFilter, $ex['code']) === 0 ? 'selected' : '' ?>>
          <?= htmlspecialchars($ex['code'], ENT_QUOTES, 'UTF-8') ?>
        </option>
      <?php endforeach; ?>
    </select>
    <select name="year" class="lg:col-span-2 px-3 py-2.5 rounded-xl border border-[#E2E8F0] bg-white font-semibold">
      <option value="0">All Years</option>
      <?php foreach ($years as $yr): ?>
        <option value="<?= (int) $yr ?>" <?= $yearFilter === (int) $yr ? 'selected' : '' ?>><?= (int) $yr ?></option>
      <?php endforeach; ?>
    </select>
    <select name="subject_id" class="lg:col-span-2 px-3 py-2.5 rounded-xl border border-[#E2E8F0] bg-white font-semibold">
      <option value="0">All Subjects</option>
      <?php foreach ($subjects as $sub): ?>
        <option value="<?= (int) $sub['id'] ?>" <?= $subjectFilter === (int) $sub['id'] ? 'selected' : '' ?>>
          <?= htmlspecialchars($sub['name'], ENT_QUOTES, 'UTF-8') ?>
        </option>
      <?php endforeach; ?>
    </select>
    <select name="type" class="lg:col-span-2 px-3 py-2.5 rounded-xl border border-[#E2E8F0] bg-white font-semibold">
      <option value="">All Types</option>
      <option value="mcq" <?= $typeFilter === 'mcq' ? 'selected' : '' ?>>MCQ</option>
      <option value="assertion_reason" <?= $typeFilter === 'assertion_reason' ? 'selected' : '' ?>>Assertion-Reason</option>
      <option value="match_following" <?= $typeFilter === 'match_following' ? 'selected' : '' ?>>Match Following</option>
      <option value="comprehension" <?= $typeFilter === 'comprehension' ? 'selected' : '' ?>>Comprehension</option>
    </select>
    <button type="submit" class="lg:col-span-1 py-2.5 rounded-xl bg-[#081833] hover:bg-[#0F172A] text-white font-bold">
      Filter
    </button>
  </form>

  <!-- Questions Feed -->
  <div class="space-y-4">
    <?php if (empty($questions)): ?>
      <div class="bg-white rounded-3xl border border-[#E2E8F0] p-12 text-center text-sm text-[#64748B]">
        No published PYQs match your filter. <a href="pyqs.php" class="accent-text font-bold underline">Reset filters</a>.
      </div>
    <?php else: ?>
      <?php foreach ($questions as $idx => $q):
          $optsEn = json_decode((string) ($q['options_en'] ?? '[]'), true) ?: [];
          $optsHi = json_decode((string) ($q['options_hi'] ?? '[]'), true) ?: [];
          $letters = ['A', 'B', 'C', 'D'];
          $correct = strtoupper((string) ($q['correct_option'] ?? 'A'));
      ?>
        <article class="pyq-card bg-white rounded-2xl border border-[#E2E8F0] p-5 sm:p-6 card-elevation" data-correct="<?= htmlspecialchars($correct, ENT_QUOTES, 'UTF-8') ?>">
          <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <div class="flex items-center gap-2 text-xs">
              <span class="px-2.5 py-0.5 rounded-md bg-[#081833] text-white font-extrabold"><?= htmlspecialchars($q['exam_code'], ENT_QUOTES, 'UTF-8') ?> <?= (int) $q['exam_year'] ?></span>
              <span class="px-2.5 py-0.5 rounded-md accent-soft-bg accent-text font-bold"><?= htmlspecialchars($q['subject_name'] ?? 'General', ENT_QUOTES, 'UTF-8') ?></span>
              <span class="text-[#94A3B8] font-bold">Q#<?= (int) $q['id'] ?></span>
            </div>
          </div>

          <div class="pyq-text-en text-sm sm:text-base font-semibold text-[#0F172A] leading-relaxed">
            <?= nl2br(htmlspecialchars((string) $q['question_en'], ENT_QUOTES, 'UTF-8')) ?>
          </div>
          <?php if (!empty($q['question_hi'])): ?>
            <div class="pyq-text-hi hidden text-sm sm:text-base font-semibold text-[#0F172A] leading-relaxed">
              <?= nl2br(htmlspecialchars((string) $q['question_hi'], ENT_QUOTES, 'UTF-8')) ?>
            </div>
          <?php endif; ?>

          <div class="mt-4 grid sm:grid-cols-2 gap-2.5">
            <?php foreach ($optsEn as $oIdx => $optVal):
                $ltr = $letters[$oIdx] ?? (string) ($oIdx + 1);
                $optHi = $optsHi[$oIdx] ?? '';
            ?>
              <button type="button" onclick="checkPyqAnswer(this, '<?= $ltr ?>')"
                class="pyq-opt-btn text-left px-3.5 py-2.5 rounded-xl border border-[#E2E8F0] bg-[#F8FAFC] hover:border-[#94A3B8] text-xs font-medium text-[#0F172A] smooth-200">
                <strong class="mr-1.5"><?= $ltr ?>.</strong>
                <span class="pyq-opt-en"><?= htmlspecialchars((string) $optVal, ENT_QUOTES, 'UTF-8') ?></span>
                <?php if ($optHi !== ''): ?>
                  <span class="pyq-opt-hi hidden"><?= htmlspecialchars((string) $optHi, ENT_QUOTES, 'UTF-8') ?></span>
                <?php endif; ?>
              </button>
            <?php endforeach; ?>
          </div>

          <div class="pyq-explanation hidden mt-4 rounded-xl bg-emerald-50/70 border border-emerald-200 p-3.5 text-xs text-[#0F172A]">
            <div class="font-extrabold text-emerald-800 mb-1">Answer: Option <?= htmlspecialchars($correct, ENT_QUOTES, 'UTF-8') ?></div>
            <?php if (!empty($q['explanation_en'])): ?>
              <p class="pyq-exp-en text-[#334155]"><?= htmlspecialchars((string) $q['explanation_en'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
            <?php if (!empty($q['explanation_hi'])): ?>
              <p class="pyq-exp-hi hidden text-[#334155]"><?= htmlspecialchars((string) $q['explanation_hi'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
          </div>
        </article>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</main>

<script>
  function syncPyqLanguage(lang) {
    const isHi = lang === 'hi';
    document.querySelectorAll('.pyq-card').forEach(card => {
      const hasHi = !!card.querySelector('.pyq-text-hi');
      if (hasHi) {
        card.querySelector('.pyq-text-en')?.classList.toggle('hidden', isHi);
        card.querySelector('.pyq-text-hi')?.classList.toggle('hidden', !isHi);
      }
      card.querySelectorAll('.pyq-opt-btn').forEach(btn => {
        const hiSpan = btn.querySelector('.pyq-opt-hi');
        if (hiSpan) {
          btn.querySelector('.pyq-opt-en')?.classList.toggle('hidden', isHi);
          hiSpan.classList.toggle('hidden', !isHi);
        }
      });
      const expHi = card.querySelector('.pyq-exp-hi');
      if (expHi) {
        card.querySelector('.pyq-exp-en')?.classList.toggle('hidden', isHi);
        expHi.classList.toggle('hidden', !isHi);
      }
    });
  }

  function checkPyqAnswer(btn, chosen) {
    const card = btn.closest('.pyq-card');
    const correct = card.dataset.correct;
    card.querySelectorAll('.pyq-opt-btn').forEach(b => {
      b.classList.remove('border-emerald-500', 'bg-emerald-50', 'border-red-400', 'bg-red-50');
    });
    if (chosen === correct) {
      btn.classList.add('border-emerald-500', 'bg-emerald-50');
    } else {
      btn.classList.add('border-red-400', 'bg-red-50');
    }
    card.querySelector('.pyq-explanation')?.classList.remove('hidden');
  }

  window.addEventListener('pyqlab:langchange', (e) => syncPyqLanguage(e.detail.lang));
  document.addEventListener('DOMContentLoaded', () => syncPyqLanguage(getPublicLang()));
</script>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
