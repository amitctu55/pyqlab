<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/check_access.php';

$courseId = max(1, (int) ($_GET['course_id'] ?? 1));
$isFreeHighlight = (int) ($_GET['free'] ?? 0) === 1;
$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$cartCount = isset($_SESSION['cart']) && is_array($_SESSION['cart']) ? count($_SESSION['cart']) : 0;

$stmt = $pdo->prepare('SELECT * FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
$stmt->execute([$courseId]);
$course = $stmt->fetch();

if (!$course) {
    $course = $pdo->query('SELECT * FROM courses WHERE is_active = 1 ORDER BY id ASC LIMIT 1')->fetch();
}
if (!$course) {
    $course = [
        'id' => 1,
        'exam_category' => 'UPSC',
        'sub_course_name' => 'CSE',
        'title' => 'UPSC CSE (2011–2026)',
        'price_inr' => 790,
        'mrp_inr' => 1499,
    ];
}

$legacyKey = $course['exam_category'] . '::' . $course['sub_course_name'];
$isUnlocked = hasAccess($pdo, $userId, (int) $course['id'], $legacyKey);
$activePass = getActiveUserPass($pdo, $userId);

// Find a matching published test_id in tests table for CBT launch
$tStmt = $pdo->prepare(
    'SELECT t.id FROM tests t
     JOIN exams e ON e.id = t.exam_id
     WHERE e.code LIKE ? AND t.status = "published"
     ORDER BY t.id ASC LIMIT 1'
);
$tStmt->execute(['%' . $course['exam_category'] . '%']);
$defaultTestId = (int) ($tStmt->fetchColumn() ?: 1);

$years = range(2026, 2011);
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
    <!-- Course Header Banner -->
    <div class="bg-[#064E3B] text-white rounded-2xl p-6 sm:p-8 shadow-md flex flex-wrap items-center justify-between gap-6">
      <div class="space-y-2">
        <div class="flex flex-wrap items-center gap-2">
          <span class="px-2.5 py-0.5 rounded-full bg-amber-400/20 text-amber-300 text-xs font-extrabold uppercase"><?= htmlspecialchars($course['exam_category'], ENT_QUOTES, 'UTF-8') ?></span>
          <span class="px-2.5 py-0.5 rounded-full bg-emerald-500/25 text-emerald-100 text-xs font-bold">1st Test (2026) Free</span>
          <?php if ($isUnlocked): ?>
            <span class="px-2.5 py-0.5 rounded-full bg-emerald-400 text-[#064E3B] text-xs font-extrabold">
              ✓ <?= $activePass ? 'Unlocked via ' . htmlspecialchars($activePass['item_name'], ENT_QUOTES, 'UTF-8') : 'Course Unlocked' ?>
            </span>
          <?php endif; ?>
        </div>
        <h1 class="text-2xl sm:text-3xl font-extrabold"><?= htmlspecialchars($course['title'], ENT_QUOTES, 'UTF-8') ?></h1>
        <p class="text-xs sm:text-sm text-emerald-100/85">Attempt authentic bilingual Previous Year Papers (2011–2026) in the real CBT interface.</p>
      </div>

      <?php if (!$isUnlocked): ?>
        <div class="bg-white/10 border border-white/20 rounded-2xl p-4 min-w-[240px] space-y-3">
          <div class="flex items-baseline justify-between">
            <span class="text-xs text-emerald-100">Full 16-Year Archive</span>
            <span class="text-2xl font-black text-white">₹<?= number_format((float) $course['price_inr'], 0) ?></span>
          </div>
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
        </div>
      <?php endif; ?>
    </div>

    <?php if ($isFreeHighlight): ?>
      <div class="p-4 rounded-xl bg-emerald-50 border border-emerald-200 flex flex-wrap items-center justify-between gap-3 text-xs sm:text-sm">
        <div>
          <strong class="text-navy">Free Trial Ready:</strong>
          <span class="text-slate-700">The <strong>2026 <?= htmlspecialchars($course['sub_course_name'], ENT_QUOTES, 'UTF-8') ?> Paper</strong> is completely free—no payment required.</span>
        </div>
        <a href="exam-simulator.php?test_id=<?= $defaultTestId ?>&year=2026&course_id=<?= (int) $course['id'] ?>" class="px-4 py-2 rounded-lg bg-[#064E3B] text-white font-bold">
          Launch Free 2026 Test →
        </a>
      </div>
    <?php endif; ?>

    <!-- Year-Wise Papers Grid (2026 -> 2011) -->
    <div class="grid sm:grid-cols-2 lg:grid-cols-4 gap-4">
      <?php foreach ($years as $year):
        $canOpen = canAccessPaperYear($pdo, $userId, (int) $course['id'], $year, $legacyKey);
        $isFirstFree = ($year === 2026);
      ?>
      <div class="bg-white rounded-xl border <?= $isFirstFree ? 'border-emerald-400 ring-1 ring-emerald-200' : 'border-slate-200' ?> p-4 shadow-xs flex flex-col justify-between">
        <div>
          <div class="flex items-center justify-between mb-2">
            <span class="text-lg font-black text-navy"><?= $year ?></span>
            <?php if ($isFirstFree): ?>
              <span class="px-2 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[10px] font-extrabold uppercase">1st Test Free</span>
            <?php elseif ($canOpen): ?>
              <span class="px-2 py-0.5 rounded-full bg-emerald-50 text-emerald-700 text-[10px] font-bold">✓ Unlocked</span>
            <?php else: ?>
              <span class="px-2 py-0.5 rounded-full bg-slate-100 text-slate-500 text-[10px] font-bold">🔒 Locked</span>
            <?php endif; ?>
          </div>
          <div class="text-xs font-bold text-slate-700"><?= htmlspecialchars($course['exam_category'] . ' ' . $course['sub_course_name'], ENT_QUOTES, 'UTF-8') ?> Paper</div>
          <div class="text-[11px] text-slate-500 mt-0.5">Bilingual EN / हिंदी • Official Key</div>
        </div>

        <div class="mt-4 pt-3 border-t border-slate-100">
          <?php if ($canOpen): ?>
            <a href="exam-simulator.php?test_id=<?= $defaultTestId ?>&year=<?= $year ?>&course_id=<?= (int) $course['id'] ?>"
               class="block w-full py-2 rounded-lg <?= $isFirstFree ? 'bg-[#064E3B] hover:bg-emerald-900' : 'bg-[#F97316] hover:bg-orange-600' ?> text-white text-center text-xs font-extrabold transition">
              <?= $isFirstFree ? 'Attempt Free Test →' : 'Start Paper →' ?>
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
  </main>
</body>
</html>
