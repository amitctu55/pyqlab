<?php
declare(strict_types=1);

$pageTitle = 'Live Test Series & Mock Tests — PYQLAB';
require_once __DIR__ . '/includes/public_header.php';

$examFilter = trim((string) ($_GET['exam'] ?? ''));
$accessFilter = trim((string) ($_GET['access'] ?? ''));

$exams = [];
$tests = [];
$series = [];
try {
    $exams = $pdo->query(
        'SELECT ec.id, ec.exam_code AS code, ec.exam_name AS name
         FROM exam_categories ec
         WHERE ec.is_active = 1
           AND EXISTS (SELECT 1 FROM year_wise_papers ywp WHERE ywp.exam_category_id = ec.id AND ywp.status = "published")
         ORDER BY ec.id ASC'
    )->fetchAll();

    // 1. Live Published Year-Wise Papers from Admin Test & Exam Builder
    $ywpWhere = ['ywp.status = "published"', 'ec.is_active = 1', 'se.is_active = 1'];
    $ywpParams = [];
    if ($examFilter !== '') {
        $ywpWhere[] = 'REPLACE(UPPER(ec.exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")';
        $ywpParams[] = $examFilter;
    }
    if ($accessFilter === 'free') {
        $ywpWhere[] = '(ywp.is_free_trial = 1 OR se.access_type = "free")';
    } elseif ($accessFilter === 'paid') {
        $ywpWhere[] = 'ywp.is_free_trial = 0 AND se.access_type = "paid"';
    }

    $ywpStmt = $pdo->prepare(
        'SELECT ywp.id, ywp.paper_title AS title, ywp.paper_year, ywp.duration_mins AS duration_minutes,
                ywp.total_marks, ywp.negative_marks AS negative_marking_ratio, ywp.is_free_trial,
                ec.exam_code, se.sub_exam_code, se.access_type AS sub_access_type,
                (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS question_count
         FROM year_wise_papers ywp
         JOIN exam_categories ec ON ec.id = ywp.exam_category_id
         JOIN sub_exams se ON se.id = ywp.sub_exam_id
         WHERE ' . implode(' AND ', $ywpWhere) . '
         ORDER BY ywp.is_free_trial DESC, ywp.paper_year ASC, ywp.id ASC
         LIMIT 60'
    );
    $ywpStmt->execute($ywpParams);
    foreach ($ywpStmt->fetchAll() as $yr) {
        $isFree = ((int) $yr['is_free_trial'] === 1) || ($yr['sub_access_type'] === 'free');
        $tests[] = [
            'kind' => 'ywp',
            'id' => (int) $yr['id'],
            'title' => (string) $yr['title'],
            'exam_code' => (string) $yr['exam_code'] . ' • ' . (string) $yr['sub_exam_code'],
            'question_count' => (int) $yr['question_count'],
            'duration_minutes' => (int) $yr['duration_minutes'],
            'negative_marking_ratio' => (float) $yr['negative_marking_ratio'],
            'access_type' => $isFree ? 'free' : 'paid',
        ];
    }

    // 2. Also include published legacy `tests` if any
    $where = ['t.status = "published"'];
    $params = [];
    if ($examFilter !== '') {
        $where[] = 'REPLACE(UPPER(e.code), "_", " ") = REPLACE(UPPER(?), "_", " ")';
        $params[] = $examFilter;
    }
    if (in_array($accessFilter, ['free', 'paid'], true)) {
        $where[] = 't.access_type = ?';
        $params[] = $accessFilter;
    }
    $tStmt = $pdo->prepare(
        'SELECT t.id, t.title, t.duration_minutes, t.negative_marking_ratio, t.access_type, e.code AS exam_code,
                (SELECT COUNT(*) FROM test_questions tq WHERE tq.test_id = t.id) AS question_count
         FROM tests t
         JOIN exams e ON e.id = t.exam_id
         WHERE ' . implode(' AND ', $where) . '
         ORDER BY FIELD(t.access_type, "free", "paid"), t.id DESC
         LIMIT 30'
    );
    $tStmt->execute($params);
    foreach ($tStmt->fetchAll() as $tr) {
        $tests[] = [
            'kind' => 'test',
            'id' => (int) $tr['id'],
            'title' => (string) $tr['title'],
            'exam_code' => (string) $tr['exam_code'],
            'question_count' => (int) $tr['question_count'],
            'duration_minutes' => (int) $tr['duration_minutes'],
            'negative_marking_ratio' => (float) $tr['negative_marking_ratio'],
            'access_type' => (string) $tr['access_type'],
        ];
    }
} catch (Throwable) {}
?>

<main class="flex-1 max-w-[1280px] w-full mx-auto px-4 sm:px-6 lg:px-8 py-10 sm:py-12 space-y-10">

  <!-- Header & Filters -->
  <div class="flex flex-wrap items-end justify-between gap-4">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-[0.06em] accent-text">MOCK TEST ENGINE &amp; SCHEDULES</div>
      <h1 class="text-3xl sm:text-4xl font-extrabold text-[#0F172A] mt-1">Live Test Series &amp; Demo Tests</h1>
      <p class="text-sm sm:text-base text-[#475569] mt-1">Attempt timed bilingual tests with real negative marking, question palette, and All-India Rank.</p>
    </div>

    <div class="flex flex-wrap items-center gap-2 text-xs font-bold">
      <a href="test-series.php" class="px-3.5 py-2 rounded-xl border <?= $examFilter === '' && $accessFilter === '' ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">All Tests</a>
      <a href="test-series.php?access=free" class="px-3.5 py-2 rounded-xl border <?= $accessFilter === 'free' ? 'bg-emerald-600 text-white border-transparent' : 'bg-white border-[#E2E8F0] text-emerald-700' ?>">Free Demo Tests</a>
      <?php foreach ($exams as $ex): ?>
        <a href="test-series.php?exam=<?= urlencode($ex['code']) ?>"
           class="px-3.5 py-2 rounded-xl border <?= strcasecmp($examFilter, $ex['code']) === 0 ? 'accent-bg text-white border-transparent' : 'bg-white border-[#E2E8F0] text-[#0F172A]' ?>">
          <?= htmlspecialchars($ex['code'], ENT_QUOTES, 'UTF-8') ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!empty($series)): ?>
  <!-- Featured Test Series Bundles -->
  <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
    <h2 class="text-xl font-extrabold text-[#0F172A] mb-4">Scheduled Test Series Programs</h2>
    <div class="grid md:grid-cols-3 gap-4">
      <?php foreach ($series as $sr): ?>
        <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between">
          <div>
            <div class="flex items-center justify-between gap-2 mb-2">
              <span class="px-2.5 py-0.5 rounded-full accent-soft-bg accent-text text-[10px] font-extrabold uppercase">
                <?= htmlspecialchars($sr['exam_code'], ENT_QUOTES, 'UTF-8') ?>
              </span>
              <span class="text-[11px] font-bold text-emerald-700"><?= (int) $sr['free_tests_count'] ?> Free / <?= (int) $sr['total_tests_count'] ?> Total</span>
            </div>
            <h3 class="text-base font-extrabold text-[#0F172A]"><?= htmlspecialchars($sr['title'], ENT_QUOTES, 'UTF-8') ?></h3>
            <?php if (!empty($sr['description'])): ?>
              <p class="text-xs text-[#475569] mt-1.5"><?= htmlspecialchars($sr['description'], ENT_QUOTES, 'UTF-8') ?></p>
            <?php endif; ?>
          </div>
          <a href="courses.php#passPlansSection" class="mt-4 inline-block text-xs font-bold accent-text hover:underline">Unlock with Pass &rarr;</a>
        </div>
      <?php endforeach; ?>
    </div>
  </section>
  <?php endif; ?>

  <!-- Published Mock & PYQ Tests -->
  <section class="bg-white rounded-3xl border border-[#E2E8F0] p-6 sm:p-8 card-elevation">
    <div class="flex items-center justify-between mb-6">
      <h2 class="text-xl font-extrabold text-[#0F172A]">Available Mock Tests (<?= count($tests) ?>)</h2>
      <span class="text-xs text-[#64748B]">Real-time timer &amp; instant AIR scorecard</span>
    </div>

    <?php if (empty($tests)): ?>
      <div class="rounded-2xl border border-dashed border-[#CBD5E1] p-10 text-center text-sm text-[#64748B]">
        No published tests match your current filter. <a href="test-series.php" class="accent-text font-bold underline">View all tests</a>.
      </div>
    <?php else: ?>
      <div class="grid md:grid-cols-2 lg:grid-cols-3 gap-5">
        <?php foreach ($tests as $t):
            $isFree = ($t['access_type'] ?? 'free') === 'free';
        ?>
          <div class="bg-[#F8FAFC] rounded-2xl border border-[#E2E8F0] p-5 flex flex-col justify-between accent-border-hover">
            <div>
              <div class="flex items-center justify-between gap-2 mb-2.5">
                <span class="px-2.5 py-0.5 rounded-md bg-[#081833] text-white text-[10px] font-extrabold uppercase">
                  <?= htmlspecialchars($t['exam_code'], ENT_QUOTES, 'UTF-8') ?>
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $isFree ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' ?>">
                  <?= $isFree ? 'FREE DEMO' : 'PASS REQUIRED' ?>
                </span>
              </div>
              <h3 class="text-base font-extrabold text-[#0F172A] leading-snug"><?= htmlspecialchars($t['title'], ENT_QUOTES, 'UTF-8') ?></h3>
              <div class="mt-3 flex flex-wrap gap-2 text-[11px] font-semibold text-[#475569]">
                <span class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0]"><?= (int) $t['question_count'] ?> Qs</span>
                <span class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0]"><?= (int) $t['duration_minutes'] ?> Mins</span>
                <span class="px-2 py-0.5 rounded bg-white border border-[#E2E8F0]">-<?= (float) $t['negative_marking_ratio'] ?> Neg</span>
              </div>
            </div>

            <div class="mt-5 pt-3 border-t border-[#E2E8F0] flex items-center justify-between gap-2">
              <?php
                $launchHref = ($t['kind'] ?? 'test') === 'ywp'
                    ? 'exam-simulator.php?ywp_id=' . (int) $t['id']
                    : 'exam-simulator.php?test_id=' . (int) $t['id'];
              ?>
              <?php if ($isFree || $loggedUser): ?>
                <a href="<?= $launchHref ?>"
                   class="w-full py-2.5 rounded-xl accent-bg text-white text-center text-xs font-bold">
                  Attempt Test &rarr;
                </a>
              <?php else: ?>
                <a href="courses.php#passPlansSection"
                   class="w-full py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:border-[#94A3B8] text-[#0F172A] text-center text-xs font-bold">
                  Unlock with Pass
                </a>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </section>
</main>

<?php require_once __DIR__ . '/includes/public_footer.php'; ?>
