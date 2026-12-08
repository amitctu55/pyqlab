<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

$sessionId = session_id();

// Handle Remove / Clear actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $act = $_POST['action'] ?? '';
    if ($act === 'remove') {
        $type = ($_POST['item_type'] ?? '') === 'pass' ? 'pass' : 'course';
        $id = (int) ($_POST['item_id'] ?? 0);
        unset($_SESSION['cart'][$type . ':' . $id]);
        $pdo->prepare('DELETE FROM cart WHERE session_id = ? AND item_type = ? AND item_id = ?')
            ->execute([$sessionId, $type, $id]);
    } elseif ($act === 'clear') {
        $_SESSION['cart'] = [];
        $pdo->prepare('DELETE FROM cart WHERE session_id = ?')->execute([$sessionId]);
    }
    header('Location: cart.php');
    exit;
}

// Hydrate from DB cart if session cart is empty
if (empty($_SESSION['cart']) && $sessionId !== '') {
    $rows = $pdo->prepare('SELECT item_type, item_id, item_title, unit_price FROM cart WHERE session_id = ? ORDER BY id ASC');
    $rows->execute([$sessionId]);
    $_SESSION['cart'] = [];
    foreach ($rows->fetchAll() as $r) {
        $_SESSION['cart'][$r['item_type'] . ':' . $r['item_id']] = [
            'item_type' => $r['item_type'],
            'item_id' => (int) $r['item_id'],
            'item_title' => $r['item_title'],
            'unit_price' => (float) $r['unit_price'],
        ];
    }
}

// Re-verify live prices from MySQL
$items = [];
$subtotal = 0.0;
foreach (($_SESSION['cart'] ?? []) as $key => $it) {
    $type = $it['item_type'] === 'pass' ? 'pass' : 'course';
    $id = (int) $it['item_id'];
    if ($type === 'course') {
        $q = $pdo->prepare('SELECT title, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch();
        if ($row) {
            $price = (float) $row['price_inr'];
            $title = (string) $row['title'];
        } else {
            continue;
        }
    } else {
        $q = $pdo->prepare('SELECT name, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch();
        if ($row) {
            $price = (float) $row['price_inr'];
            $title = (string) $row['name'];
        } else {
            continue;
        }
    }
    $items[$key] = [
        'item_type' => $type,
        'item_id' => $id,
        'item_title' => $title,
        'unit_price' => $price,
    ];
    $subtotal += $price;
}
$_SESSION['cart'] = $items;

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$upsellPlan = $pdo->query('SELECT id, name, price_inr FROM plans WHERE is_active = 1 ORDER BY price_inr ASC LIMIT 1, 1')->fetch()
    ?: $pdo->query('SELECT id, name, price_inr FROM plans WHERE is_active = 1 ORDER BY price_inr ASC LIMIT 1')->fetch();
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Your Study Cart — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', cyanbrand: '#F97316' } } } };</script>
</head>
<body class="bg-[#F8FAFC] text-navy min-h-screen flex flex-col font-sans">
  <header class="bg-white border-b border-emerald-100 sticky top-0 z-30 shadow-xs">
    <div class="max-w-6xl mx-auto px-4 h-16 flex items-center justify-between gap-4">
      <a href="index.php" class="flex items-center gap-2">
        <img src="assets/images/pyqlab-logo.png" alt="PYQLAB" class="h-10 w-auto">
      </a>
      <div class="flex items-center gap-2.5 text-xs font-bold">
        <a href="index.php#courses" class="px-3 py-2 rounded-lg border border-slate-200 hover:bg-slate-50">← Continue Browsing</a>
        <?php if ($userId > 0): ?>
          <a href="student.php" class="px-3.5 py-2 rounded-lg bg-navy text-white">Dashboard</a>
        <?php else: ?>
          <a href="login.php" class="px-3.5 py-2 rounded-lg bg-cyanbrand text-white">Login</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="max-w-6xl w-full mx-auto px-4 py-8 flex-1">
    <div class="flex items-center justify-between mb-6">
      <div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-navy">Your Study Cart (<?= count($items) ?>)</h1>
        <p class="text-xs sm:text-sm text-slate-500 mt-1">All prices are verified live from PYQLAB servers.</p>
      </div>
      <?php if (!empty($items)): ?>
        <form method="POST" action="cart.php">
          <input type="hidden" name="action" value="clear">
          <button type="submit" class="text-xs font-bold text-red-600 hover:underline">Clear Cart</button>
        </form>
      <?php endif; ?>
    </div>

    <?php if (empty($items)): ?>
      <div class="bg-white rounded-2xl border border-slate-200 p-12 text-center shadow-xs space-y-4">
        <div class="text-4xl">🛒</div>
        <h2 class="text-lg font-extrabold text-navy">Your study cart is empty</h2>
        <p class="text-xs text-slate-500 max-w-md mx-auto">Add individual sub-courses (UPSC, UPPSC, BPSC, UGC NET) or choose an all-access PYQLAB Pass Plan.</p>
        <div class="flex justify-center gap-3 pt-2">
          <a href="index.php#courses" class="px-5 py-2.5 rounded-xl bg-navy text-white text-xs font-bold">Browse Courses</a>
          <a href="index.php#passPlansSection" class="px-5 py-2.5 rounded-xl bg-cyanbrand text-white text-xs font-bold">View Pass Plans</a>
        </div>
      </div>
    <?php else: ?>
      <div class="grid lg:grid-cols-12 gap-6 items-start">
        <!-- Cart Items -->
        <div class="lg:col-span-8 space-y-3">
          <?php foreach ($items as $it): ?>
            <div class="bg-white rounded-xl border border-slate-200 p-4 flex flex-wrap items-center justify-between gap-4 shadow-xs">
              <div>
                <span class="inline-block px-2.5 py-0.5 rounded-full <?= $it['item_type'] === 'pass' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-50 text-navy' ?> text-[10px] font-extrabold uppercase">
                  <?= $it['item_type'] === 'pass' ? 'PYQLAB Pass' : 'Sub-Course Archive' ?>
                </span>
                <h3 class="text-sm sm:text-base font-extrabold text-navy mt-1"><?= htmlspecialchars($it['item_title'], ENT_QUOTES, 'UTF-8') ?></h3>
                <div class="text-xs text-slate-500"><?= $it['item_type'] === 'pass' ? 'Unlocks all exams & full CBT tests' : 'Includes all 2011–2026 bilingual PYQ papers' ?></div>
              </div>
              <div class="flex items-center gap-4">
                <div class="text-lg font-black text-navy">₹<?= number_format($it['unit_price'], 0) ?></div>
                <form method="POST" action="cart.php">
                  <input type="hidden" name="action" value="remove">
                  <input type="hidden" name="item_type" value="<?= htmlspecialchars($it['item_type'], ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>">
                  <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-700 text-xs font-bold">Remove</button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>

          <?php if ($upsellPlan): ?>
            <div class="bg-emerald-50/70 border border-emerald-200 rounded-xl p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
              <div>
                <div class="font-extrabold text-navy">Upgrade Tip: <?= htmlspecialchars($upsellPlan['name'], ENT_QUOTES, 'UTF-8') ?> (₹<?= number_format((float) $upsellPlan['price_inr'], 0) ?>)</div>
                <div class="text-slate-600">Unlock every UPSC, UPPSC, BPSC &amp; UGC NET course with one pass.</div>
              </div>
              <form action="cart_action.php" method="POST">
                <input type="hidden" name="item_type" value="pass">
                <input type="hidden" name="item_id" value="<?= (int) $upsellPlan['id'] ?>">
                <input type="hidden" name="action_mode" value="add">
                <button type="submit" class="px-3.5 py-2 rounded-lg bg-navy text-white font-bold">+ Add Pass</button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <!-- Summary Box -->
        <div class="lg:col-span-4 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
          <h2 class="text-base font-extrabold text-navy border-b border-slate-100 pb-3">Order Summary</h2>
          <div class="flex justify-between text-xs text-slate-600">
            <span>Items (<?= count($items) ?>)</span>
            <span class="font-bold text-navy">₹<?= number_format($subtotal, 0) ?></span>
          </div>
          <div class="flex justify-between text-sm font-black text-navy border-t border-slate-100 pt-3">
            <span>Subtotal</span>
            <span>₹<?= number_format($subtotal, 0) ?></span>
          </div>
          <p class="text-[11px] text-slate-500">Have a coupon code (e.g. <strong>PYQ20</strong>, <strong>UGC50</strong>)? Apply it at checkout.</p>
          <a href="checkout.php" class="block w-full py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-center text-sm font-extrabold shadow-sm transition">
            Proceed to Checkout →
          </a>
        </div>
      </div>
    <?php endif; ?>
  </main>
</body>
</html>
