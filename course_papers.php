<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/check_access.php';

$subExamId = (int) ($_GET['sub_exam_id'] ?? 0);
$courseId = (int) ($_GET['course_id'] ?? 0);
$isFreeHighlight = (int) ($_GET['free'] ?? 0) === 1;
$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

$subExam = null;
if ($subExamId > 0) {
    $seStmt = $pdo->prepare(
        'SELECT se.*, ec.exam_code, ec.exam_name
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE se.id = ? AND se.is_active = 1 LIMIT 1'
    );
    $seStmt->execute([$subExamId]);
    $subExam = $seStmt->fetch() ?: null;
}

$course = null;
if ($courseId > 0) {
    $stmt = $pdo->prepare('SELECT * FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$courseId]);
    $course = $stmt->fetch() ?: null;
}
if (!$course && $subExam) {
    $cLookup = $pdo->prepare(
        'SELECT * FROM courses
         WHERE REPLACE(UPPER(exam_category), "_", " ") = REPLACE(UPPER(?), "_", " ")
           AND UPPER(sub_course_name) = UPPER(?)
         LIMIT 1'
    );
    $cLookup->execute([$subExam['exam_code'], $subExam['sub_exam_code']]);
    $course = $cLookup->fetch() ?: null;
}
if (!$course) {
    $course = $pdo->query('SELECT * FROM courses WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch();
}
if (!$subExam && $course) {
    $seLookup = $pdo->prepare(
        'SELECT se.*, ec.exam_code, ec.exam_name
         FROM sub_exams se
         JOIN exam_categories ec ON ec.id = se.exam_category_id
         WHERE REPLACE(UPPER(ec.exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")
           AND UPPER(se.sub_exam_code) = UPPER(?)
         LIMIT 1'
    );
    $seLookup->execute([$course['exam_category'], $course['sub_course_name']]);
    $subExam = $seLookup->fetch() ?: null;
}

if ($subExam) {
    $course = [
        'id' => (int) ($course['id'] ?? $subExam['id']),
        'exam_category' => str_replace('_', ' ', (string) $subExam['exam_code']),
        'sub_course_name' => (string) $subExam['sub_exam_code'],
        'title' => (string) $subExam['exam_code'] . ' ' . (string) $subExam['sub_exam_code'] . ' — ' . (string) $subExam['sub_exam_full_name'],
        'price_inr' => ($subExam['access_type'] === 'free') ? 0.0 : (float) $subExam['selling_price'],
        'mrp_inr' => (float) $subExam['mrp_price'],
    ];
    $subExamId = (int) $subExam['id'];
}

$legacyKey = $course['exam_category'] . '::' . $course['sub_course_name'];
$isUnlocked = hasAccess($pdo, $userId, (int) $course['id'], $legacyKey) || (($subExam['access_type'] ?? 'paid') === 'free');
$activePass = getActiveUserPass($pdo, $userId);

// Live Published Year-Wise Papers for this Sub-Exam
$publishedPapers = [];
if ($subExamId > 0) {
    $ypStmt = $pdo->prepare(
        'SELECT ywp.*,
                (SELECT COUNT(*) FROM pyq_questions pq WHERE pq.paper_id = ywp.id AND pq.status = "published") AS question_count
         FROM year_wise_papers ywp
         WHERE ywp.sub_exam_id = ? AND ywp.status = "published" AND ywp.is_live = 1
         ORDER BY ywp.paper_year ASC, ywp.id ASC'
    );
    $ypStmt->execute([$subExamId]);
    $publishedPapers = $ypStmt->fetchAll();
}
$hasPapers = count($publishedPapers) >= 1;
$firstUploadedPaper = null;
foreach ($publishedPapers as $ppRow) {
    if ((int) ($ppRow['question_count'] ?? 0) > 0) {
        $firstUploadedPaper = $ppRow;
        break;
    }
}
$portalNotice = $_SESSION['portal_error'] ?? null;
unset($_SESSION['portal_error']);
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8') ?> — PYQLAB Papers</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>
    tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', slatebg: '#F8FAFC', cyanbrand: '#F97316' } } } };
  </script>
</head>
<body class="bg-[#F8FAFC] text-navy min-h-screen flex flex-col font-sans">
  <header class="bg-white border-b border-emerald-100 sticky top-0 z-30 shadow-xs">
    <div class="max-w-6xl mx-auto px-4 h-16 flex items-center justify-between gap-4">
      <a href="index.php" class="flex items-center gap-2 font-extrabold text-navy">
        <img src="assets/images/pyqlab-logo.png" alt="PYQLAB" class="h-10 w-auto">
      </a>
      <div class="flex items-center gap-2.5 text-xs font-bold">
        <a href="index.php#courses" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50 text-navy">← All Courses</a>
        <a href="cart.php" class="px-3 py-2 rounded-lg border border-emerald-200 bg-emerald-50 text-navy">Cart (<?= $cartCount ?>)</a>
        <?php if ($userId > 0): ?>
          <a href="student.php" class="px-3.5 py-2 rounded-lg bg-navy text-white">Dashboard</a>
        <?php else: ?>
          <a href="login.php" class="px-3.5 py-2 rounded-lg bg-cyanbrand text-white">Login</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="max-w-6xl w-full mx-auto px-4 py-8 flex-1 space-y-6">
    <?php if ($portalNotice): ?>
      <div class="p-4 rounded-xl bg-amber-50 border border-amber-200 text-amber-900 text-xs sm:text-sm font-bold flex items-center justify-between">
        <span><?= htmlspecialchars((string) $portalNotice, ENT_QUOTES, 'UTF-8') ?></span>
        <button type="button" onclick="this.parentElement.remove()" class="text-base leading-none">&times;</button>
      </div>
    <?php endif; ?>
    <!-- Course Header Banner -->
    <div class="bg-[#064E3B] text-white rounded-2xl p-6 sm:p-8 shadow-md flex flex-wrap items-center justify-between gap-6">
      <div class="space-y-2">
        <div class="flex flex-wrap items-center gap-2">
          <span class="px-2.5 py-0.5 rounded-full bg-amber-400/20 text-amber-300 text-xs font-extrabold uppercase"><?= htmlspecialchars($course['exam_category'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php if ($firstUploadedPaper !== null): ?>
            <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/25 text-emerald-100 text-xs font-bold">1st Paper (<?= (int) $firstUploadedPaper['paper_year'] ?>) Free</span>
          <?php endif; ?>
          <?php if ($isUnlocked): ?>
            <span class="px-2.5 py-0.5 rounded-full bg-emerald-400 text-[#064E3B] text-xs font-extrabold">
              ✓ <?= $activePass ? 'Unlocked via ' . htmlspecialchars($activePass['item_name'], ENT_QUOTES, 'UTF-8') : 'Course Unlocked' ?>
            </span>
          <?php endif; ?>
        </div>
        <h1 class="text-2xl sm:text-3xl font-extrabold"><?= htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="text-xs sm:text-sm text-emerald-100/85">Attempt authentic bilingual Previous Year Papers (2011–2026) in the real exam interface.</p>
      </div>

      <?php if (!$isUnlocked): ?>
        <div class="bg-white/10 border border-white/20 rounded-2xl p-4 min-w-[240px] space-y-3">
          <div class="flex items-baseline justify-between">
            <span class="text-xs text-emerald-100">Full 16-Year PYQs</span>
            <span class="text-2xl font-black text-white">₹<?= number_format((float) $course['price_inr'], 0) ?></span>
          </div>
          <?php if ($hasPapers): ?>
          <div class="grid grid-cols-2 gap-2 text-xs">
            <form action="cart_action.php" method="POST">
              <input type="hidden" name="item_type" value="course">
              <input type="hidden" name="item_id" value="<?= (int) $course['id'] ?>">
              <input type="hidden" name="action_mode" value="add">
              <button type="submit" class="w-full py-2 rounded-lg bg-white text-navy font-extrabold hover:bg-emerald-50 transition">Add to Cart</button>
            </form>
            <form action="cart_action.php" method="POST">
              <input type="hidden" name="item_type" value="course">
              <input type="hidden" name="item_id" value="<?= (int) $course['id'] ?>">
              <input type="hidden" name="action_mode" value="buy_now">
              <button type="submit" class="w-full py-2 rounded-lg bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">Buy Now →</button>
            </form>
          </div>
          <?php else: ?>
            <button type="button" disabled class="w-full py-2 rounded-lg bg-white/15 text-emerald-100/80 text-xs font-bold cursor-not-allowed">
              Coming Soon — No Papers Uploaded Yet
            </button>
          <?php endif; ?>
        </div>
      <?php endif; ?>
    </div>

    <?php if ($isFreeHighlight && $firstUploadedPaper !== null):
      $freePaper = $firstUploadedPaper;
    ?>
      <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-3 text-xs sm:text-sm">
        <div>
          <strong class="text-navy">Free Trial Ready:</strong>
          <span class="text-slate-700">The <strong><?= htmlspecialchars((string) $freePaper['paper_title'], ENT_QUOTES, 'UTF-8') ?></strong> is ready to attempt.</span>
        </div>
        <a href="exam-simulator.php?ywp_id=<?= (int) $freePaper['id'] ?>" class="px-4 py-2 rounded-lg bg-[#064E3B] text-white font-bold">
          Launch Free Test →
        </a>
      </div>
    <?php endif; ?>

    <!-- Live Published Year-Wise Papers Grid -->
    <?php if (empty($publishedPapers)): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-10 text-center text-sm text-slate-500">
        No published year-wise papers are available for this sub-course yet.
      </div>
    <?php else: ?>
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <?php foreach ($publishedPapers as $yp):
        $qCount = (int) ($yp['question_count'] ?? 0);
        $isUploaded = $qCount > 0;
        $isFirstFree = $isUploaded && (
            ($firstUploadedPaper !== null && (int) $yp['id'] === (int) $firstUploadedPaper['id'])
            || ((int) $yp['is_free_trial'] === 1)
            || (($subExam['access_type'] ?? 'paid') === 'free')
        );
        $canOpen = $isUploaded && ($isFirstFree || $isUnlocked);
        $launchUrl = 'exam-simulator.php?ywp_id=' . (int) $yp['id'];
      ?>
      <div class="rounded-xl border <?= !$isUploaded ? 'bg-slate-50/80 border-slate-200 opacity-80' : ($isFirstFree ? 'bg-white border-emerald-400 ring-1 ring-emerald-200' : 'bg-white border-slate-200') ?> p-4 shadow-xs flex flex-col justify-between">
        <div>
          <div class="flex items-center justify-between mb-2">
            <span class="text-lg font-black <?= $isUploaded ? 'text-navy' : 'text-slate-500' ?>"><?= (int) $yp['paper_year'] ?></span>
            <?php if (!$isUploaded): ?>
              <span class="px-2 py-0.5 rounded-full bg-slate-200 text-slate-600 text-[10px] font-bold">Not Uploaded</span>
            <?php elseif ($isFirstFree): ?>
              <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">1st Paper Free</span>
            <?php elseif ($canOpen): ?>
              <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">✓ Unlocked</span>
            <?php else: ?>
              <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[10px] font-bold">🔒 Locked — Buy Sub-Exam to Unlock</span>
            <?php endif; ?>
          </div>
          <div class="text-xs font-bold <?= $isUploaded ? 'text-slate-700' : 'text-slate-500' ?>"><?= htmlspecialchars((string) $yp['paper_title'], ENT_QUOTES, 'UTF-8') ?></div>
          <div class="text-[11px] text-slate-500 mt-1">
            <?= $qCount ?> Qs &bull; <?= (int) $yp['duration_mins'] ?> Mins &bull; Bilingual EN / हिंदी
            <?php if ($isUploaded && !$isFirstFree && !$canOpen && !empty($yp['paper_price']) && (float) $yp['paper_price'] > 0): ?>
              &bull; <span class="font-bold text-navy">₹<?= number_format((float) $yp['paper_price'], 0) ?> / Paper</span>
            <?php endif; ?>
          </div>
        </div>

        <div class="mt-4 pt-3 border-t border-slate-100">
          <?php if (!$isUploaded): ?>
            <button type="button" disabled style="pointer-events: none;"
                    class="w-full py-2 rounded-lg bg-slate-200 text-slate-500 text-center text-xs font-bold cursor-not-allowed">
              Coming Soon
            </button>
          <?php elseif ($canOpen): ?>
            <a href="<?= $launchUrl ?>"
               class="block w-full py-2 rounded-lg <?= $isFirstFree ? 'bg-[#064E3B] hover:bg-emerald-900' : 'bg-[#F97316] hover:bg-orange-600' ?> text-white text-center text-xs font-extrabold transition">
              <?= $isFirstFree ? 'Attempt Free &rarr;' : 'Start Paper &rarr;' ?>
            </a>
          <?php else: ?>
            <form action="cart_action.php" method="POST">
              <input type="hidden" name="item_type" value="course">
              <input type="hidden" name="item_id" value="<?= (int) $course['id'] ?>">
              <input type="hidden" name="action_mode" value="buy_now">
              <button type="submit" class="w-full py-2 rounded-lg bg-slate-100 hover:bg-orange-50 text-navy border border-slate-200 text-xs font-bold transition">
                Unlock All (₹<?= number_format((float) $course['price_inr'], 0) ?>)
              </button>
            </form>
          <?php endif; ?>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </main>
</body>
</html>
