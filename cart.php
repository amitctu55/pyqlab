<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/payment_helpers.php';

if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(16));
}
$cartCsrf = $_SESSION['checkout_csrf'];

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
    try {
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
    } catch (Throwable) {}
}

// Re-verify live prices from MySQL
$items = [];
$subtotal = 0.0;
$mrpTotal = 0.0;

foreach (($_SESSION['cart'] ?? []) as $key => $it) {
    $type = ($it['item_type'] ?? '') === 'pass' ? 'pass' : 'course';
    $id = (int) ($it['item_id'] ?? 0);
    $row = null;

    if ($type === 'course') {
        try {
            $q = $pdo->prepare('SELECT title, price_inr, mrp_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $row = $q->fetch() ?: null;
        } catch (Throwable) {
            $row = null;
        }
        if (!$row) continue;
        $title = (string) $row['title'];
        $price = (float) $row['price_inr'];
        $mrp = (float) ($row['mrp_inr'] ?? $price);
    } else {
        try {
            $q = $pdo->prepare('SELECT name, price_inr, mrp_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $row = $q->fetch() ?: null;
        } catch (Throwable) {
            $row = null;
        }
        if (!$row) {
            try {
                $q = $pdo->prepare('SELECT name, price_inr, mrp_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
                $q->execute([$id]);
                $row = $q->fetch() ?: null;
            } catch (Throwable) {
                $row = null;
            }
        }
        if (!$row) continue;
        $title = (string) $row['name'];
        $price = (float) $row['price_inr'];
        $mrp = (float) ($row['mrp_inr'] ?? $price);
    }

    $items[$key] = [
        'item_type' => $type,
        'item_id' => $id,
        'item_title' => $title,
        'unit_price' => $price,
        'mrp_price' => max($price, $mrp),
    ];
    $subtotal += $price;
    $mrpTotal += max($price, $mrp);
}
$_SESSION['cart'] = array_map(static fn (array $x): array => [
    'item_type' => $x['item_type'],
    'item_id' => $x['item_id'],
    'item_title' => $x['item_title'],
    'unit_price' => $x['unit_price'],
], $items);

$totalSavings = max(0.0, $mrpTotal - $subtotal);
$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;

$cartCoupon = null;
$cartDiscount = 0.0;
$cartFinal = $subtotal;
if (!empty($items) && !empty($_SESSION['checkout_coupon'])) {
    $cChk = validateAndCalculateCoupon($pdo, (string) $_SESSION['checkout_coupon'], $userId, array_values($items), $subtotal);
    if ($cChk['valid']) {
        $cartCoupon = $cChk;
        $cartDiscount = (float) $cChk['discount_amount'];
        $cartFinal = (float) $cChk['final_amount'];
    } else {
        unset($_SESSION['checkout_coupon']);
    }
}

$fromTestId = !empty($_GET['from_test']) ? (int) $_GET['from_test'] : 0;
$fromYwpId = !empty($_GET['from_ywp']) ? (int) $_GET['from_ywp'] : 0;
$fromPaperId = !empty($_GET['from_paper']) ? (int) $_GET['from_paper'] : 0;
if ($fromTestId > 0) {
    $_SESSION['return_to_test_url'] = 'exam-simulator.php?test_id=' . $fromTestId;
    $_SESSION['return_to_test_label'] = 'Test #' . $fromTestId;
} elseif ($fromYwpId > 0) {
    $_SESSION['return_to_test_url'] = 'exam-simulator.php?ywp_id=' . $fromYwpId;
    $_SESSION['return_to_test_label'] = 'Paper #' . $fromYwpId;
} elseif ($fromPaperId > 0) {
    $_SESSION['return_to_test_url'] = 'exam-simulator.php?paper_id=' . $fromPaperId;
    $_SESSION['return_to_test_label'] = 'Paper #' . $fromPaperId;
}
$paymentSuccess = ($_GET['payment'] ?? '') === 'success';
$unlockedTestUrl = $_SESSION['last_unlocked_test_url'] ?? ($_SESSION['return_to_test_url'] ?? '');
$unlockedTestLabel = $_SESSION['last_unlocked_test_label'] ?? ($_SESSION['return_to_test_label'] ?? 'Unlocked Test');

$upsellPlan = null;
if (ENABLE_PASS_PLANS) {
    try {
        $upsellPlan = $pdo->query('SELECT id, name, price_inr FROM plans WHERE is_active = 1 ORDER BY price_inr ASC LIMIT 1, 1')->fetch()
            ?: $pdo->query('SELECT id, name, price_inr FROM plans WHERE is_active = 1 ORDER BY price_inr ASC LIMIT 1')->fetch();
    } catch (Throwable) {
        try {
            $upsellPlan = $pdo->query('SELECT id, name, price_inr FROM pass_plans WHERE is_active = 1 ORDER BY price_inr ASC LIMIT 1, 1')->fetch()
                ?: $pdo->query('SELECT id, name, price_inr FROM pass_plans WHERE is_active = 1 ORDER BY price_inr ASC LIMIT 1')->fetch();
        } catch (Throwable) {}
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Your Study Cart — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Syne:wght@700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; background-color: #F4F7FA; color: #0F172A; }
    .font-wordmark { font-family: 'Syne', sans-serif; }
  </style>
</head>
<body class="min-h-screen flex flex-col antialiased">

  <!-- Clean Unified Header -->
  <header class="sticky top-0 z-30 bg-white/95 backdrop-blur-md border-b border-[#E2E8F0]">
    <div class="max-w-[1200px] mx-auto px-4 sm:px-6 h-[70px] flex items-center justify-between gap-4">
      <a href="index.php" class="flex items-center gap-2.5 shrink-0">
        <span class="w-9 h-9 rounded-xl bg-gradient-to-br from-[#081833] via-[#0284C7] to-[#1EC8F5] text-white font-extrabold text-sm flex items-center justify-center shadow-xs">
          PQ
        </span>
        <span class="font-wordmark text-xl font-extrabold tracking-wider uppercase">
          <span class="text-[#0F172A]">PYQ</span><span class="text-[#0284C7]">LAB</span>
        </span>
      </a>

      <div class="hidden sm:flex items-center gap-2 text-xs font-bold text-[#64748B]">
        <span class="px-2.5 py-1 rounded-full bg-[#E0F2FE] text-[#0284C7]">1. Study Cart</span>
        <span>&rarr;</span>
        <span>2. Checkout</span>
        <span>&rarr;</span>
        <span>3. Instant Access</span>
      </div>

      <div class="flex items-center gap-2.5 text-xs font-bold">
        <a href="index.php#courses" class="px-3.5 py-2 rounded-xl border border-[#CBD5E1] bg-white hover:bg-[#F8FAFC] text-[#0F172A] transition">
          &larr; Browse Courses
        </a>
        <?php if ($userId > 0): ?>
          <a href="student.php" class="px-4 py-2 rounded-xl bg-[#0284C7] hover:bg-[#0369A1] text-white transition">Dashboard</a>
        <?php else: ?>
          <a href="login.php" class="px-4 py-2 rounded-xl bg-[#0284C7] hover:bg-[#0369A1] text-white transition">Login</a>
        <?php endif; ?>
      </div>
    </div>
  </header>

  <main class="max-w-[1200px] w-full mx-auto px-4 sm:px-6 py-8 sm:py-10 flex-1">
    <?php if ($paymentSuccess): ?>
      <div class="mb-6 bg-emerald-50 border border-emerald-200 rounded-2xl p-6 flex flex-wrap items-center justify-between gap-4">
        <div>
          <div class="text-xs font-extrabold uppercase tracking-wider text-emerald-700">Payment Verified • Access Activated</div>
          <h2 class="text-lg font-extrabold text-[#064E3B] mt-0.5">Your subscription is active!</h2>
          <p class="text-xs text-slate-600 mt-0.5">You can launch your unlocked test immediately or view all active courses in your Bucket List.</p>
        </div>
        <div class="flex flex-wrap gap-2.5 text-xs font-extrabold">
          <?php if ($unlockedTestUrl !== ''): ?>
            <a href="<?= htmlspecialchars($unlockedTestUrl, ENT_QUOTES, 'UTF-8') ?>" class="px-5 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white shadow-xs transition">
              Launch <?= htmlspecialchars($unlockedTestLabel, ENT_QUOTES, 'UTF-8') ?> Now &rarr;
            </a>
          <?php endif; ?>
          <a href="student_attempts.php" class="px-5 py-2.5 rounded-xl bg-[#064E3B] hover:bg-emerald-900 text-white transition">
            Go to My Bucket List &rarr;
          </a>
        </div>
      </div>
    <?php elseif ($fromTestId > 0 || $fromYwpId > 0 || $fromPaperId > 0): ?>
      <div class="mb-6 bg-amber-50 border border-amber-200 rounded-2xl px-5 py-3.5 text-xs sm:text-sm text-amber-900 font-semibold flex items-center justify-between gap-3">
        <span>Complete this purchase to immediately unlock <strong><?= htmlspecialchars($_SESSION['return_to_test_label'] ?? 'this paper', ENT_QUOTES, 'UTF-8') ?></strong>.</span>
        <a href="checkout.php" class="shrink-0 px-4 py-1.5 rounded-lg bg-[#F97316] text-white text-xs font-extrabold">Proceed to Checkout &rarr;</a>
      </div>
    <?php endif; ?>

    <div class="flex flex-wrap items-end justify-between gap-4 mb-6">
      <div>
        <div class="text-[11px] font-bold uppercase tracking-[0.06em] text-[#0284C7]">ORDER REVIEW</div>
        <h1 class="text-2xl sm:text-3xl font-extrabold text-[#0F172A] mt-0.5">
          Your Study Cart <span class="text-[#64748B] font-bold text-xl">(<?= count($items) ?>)</span>
        </h1>
      </div>
      <?php if (!empty($items)): ?>
        <form method="POST" action="cart.php">
          <input type="hidden" name="action" value="clear">
          <button type="submit" class="px-3 py-1.5 rounded-lg bg-red-50 hover:bg-red-100 text-red-600 text-xs font-bold transition">
            Clear Cart
          </button>
        </form>
      <?php endif; ?>
    </div>

    <?php if (empty($items)): ?>
      <div class="bg-white rounded-3xl border border-[#E2E8F0] p-12 sm:p-16 text-center shadow-xs max-w-2xl mx-auto">
        <div class="w-16 h-16 mx-auto mb-4 rounded-2xl bg-[#E0F2FE] text-[#0284C7] flex items-center justify-center">
          <svg class="w-8 h-8" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
            <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 3h1.386c.51 0 .955.343 1.087.835l.383 1.437M7.5 14.25a3 3 0 00-3 3h15.75m-12.75-3h11.218c1.121-2.3 2.1-4.684 2.924-7.138a60.114 60.114 0 00-16.536-1.84M7.5 14.25L5.106 5.272M6 20.25a.75.75 0 11-1.5 0 .75.75 0 011.5 0zm12.75 0a.75.75 0 11-1.5 0 .75.75 0 011.5 0z"/>
          </svg>
        </div>
        <h2 class="text-xl font-extrabold text-[#0F172A]">Your study cart is empty</h2>
        <p class="text-sm text-[#64748B] max-w-md mx-auto mt-2">
          <?= ENABLE_PASS_PLANS ? 'Add individual exam courses (UPSC, UPPSC, BPSC, UGC NET) or unlock everything with an all-access PYQLAB Pass Plan.' : 'Add individual exam courses or test series (UPSC CSE, CSAT, CAPF, UPPSC, BPSC, UGC NET) to begin.' ?>
        </p>
        <div class="flex flex-wrap justify-center gap-3 mt-6">
          <a href="courses.php" class="px-5 py-2.5 rounded-xl bg-[#0284C7] hover:bg-[#0369A1] text-white text-xs font-bold shadow-xs transition">
            Browse Courses
          </a>
          <?php if (ENABLE_PASS_PLANS): ?>
          <a href="index.php#passPlansSection" class="px-5 py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:bg-[#F8FAFC] text-[#0F172A] text-xs font-bold transition">
            View Pass Plans
          </a>
          <?php else: ?>
          <a href="test-series.php" class="px-5 py-2.5 rounded-xl bg-white border border-[#CBD5E1] hover:bg-[#F8FAFC] text-[#0F172A] text-xs font-bold transition">
            Browse Test Series
          </a>
          <?php endif; ?>
        </div>
      </div>
    <?php else: ?>
      <div class="grid lg:grid-cols-12 gap-6 items-start">
        <!-- Left: Cart Items -->
        <div class="lg:col-span-8 space-y-3.5">
          <?php foreach ($items as $it):
              $discPct = ($it['mrp_price'] > $it['unit_price'] && $it['mrp_price'] > 0)
                  ? (int) round((($it['mrp_price'] - $it['unit_price']) / $it['mrp_price']) * 100)
                  : 0;
          ?>
            <div class="bg-white rounded-2xl border border-[#E2E8F0] p-5 flex flex-wrap items-center justify-between gap-4 shadow-xs hover:border-[#BAE6FD] transition">
              <div class="min-w-0 flex-1">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-extrabold uppercase tracking-wide <?= $it['item_type'] === 'pass' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-[#E0F2FE] text-[#0284C7]' ?>">
                  <?= $it['item_type'] === 'pass' ? 'PYQLAB All-Access Pass' : 'Sub-Course PYQ Pack' ?>
                </span>
                <h3 class="text-base font-extrabold text-[#0F172A] mt-1.5"><?= htmlspecialchars($it['item_title'], ENT_QUOTES, 'UTF-8') ?></h3>
                <p class="text-xs text-[#64748B] mt-0.5">
                  <?= $it['item_type'] === 'pass' ? 'Unlocks all exams, mock tests &amp; AIR analytics' : 'Includes 2011–2026 bilingual (EN/HI) papers &amp; explanations' ?>
                </p>
              </div>

              <div class="flex items-center gap-5 shrink-0">
                <div class="text-right">
                  <div class="text-xl font-black text-[#0F172A]">₹<?= number_format($it['unit_price'], 0) ?></div>
                  <?php if ($discPct > 0): ?>
                    <div class="text-[11px] text-[#94A3B8]">
                      <span class="line-through">₹<?= number_format($it['mrp_price'], 0) ?></span>
                      <span class="ml-1 font-bold text-emerald-600"><?= $discPct ?>% OFF</span>
                    </div>
                  <?php endif; ?>
                </div>

                <form method="POST" action="cart.php">
                  <input type="hidden" name="action" value="remove">
                  <input type="hidden" name="item_type" value="<?= htmlspecialchars($it['item_type'], ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="item_id" value="<?= (int) $it['item_id'] ?>">
                  <button type="submit" title="Remove item" class="p-2 rounded-xl bg-red-50 hover:bg-red-100 text-red-600 transition">
                    <svg class="w-4 h-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                      <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                  </button>
                </form>
              </div>
            </div>
          <?php endforeach; ?>

          <?php if (ENABLE_PASS_PLANS && $upsellPlan): ?>
            <div class="bg-gradient-to-r from-[#EFF6FF] to-[#F0FDF4] border border-[#BAE6FD] rounded-2xl p-4 sm:p-5 flex flex-wrap items-center justify-between gap-4">
              <div>
                <div class="text-[11px] font-extrabold uppercase tracking-wide text-[#0284C7]">Smart Upgrade</div>
                <div class="text-sm font-extrabold text-[#0F172A] mt-0.5">
                  <?= htmlspecialchars($upsellPlan['name'], ENT_QUOTES, 'UTF-8') ?> — ₹<?= number_format((float) $upsellPlan['price_inr'], 0) ?>
                </div>
                <div class="text-xs text-[#475569]">Unlock every UPSC, UPPSC, BPSC &amp; UGC NET course with one pass.</div>
              </div>
              <form action="cart_action.php" method="POST">
                <input type="hidden" name="item_type" value="pass">
                <input type="hidden" name="item_id" value="<?= (int) $upsellPlan['id'] ?>">
                <input type="hidden" name="action_mode" value="add">
                <button type="submit" class="px-4 py-2 rounded-xl bg-[#081833] hover:bg-[#0F172A] text-white text-xs font-bold shadow-xs transition">
                  + Add Pass
                </button>
              </form>
            </div>
          <?php endif; ?>
        </div>

        <!-- Right: Order Summary -->
        <aside class="lg:col-span-4 bg-white rounded-3xl border border-[#E2E8F0] p-6 shadow-sm sticky top-24 space-y-4">
          <h2 class="text-base font-extrabold text-[#0F172A] border-b border-[#E2E8F0] pb-3">Order Summary</h2>

          <div class="space-y-2.5 text-xs">
            <div class="flex justify-between text-[#475569]">
              <span>Items (<?= count($items) ?>)</span>
              <span class="font-bold text-[#0F172A]">₹<?= number_format($mrpTotal, 0) ?></span>
            </div>
            <?php if ($totalSavings > 0): ?>
              <div class="flex justify-between text-emerald-700 font-semibold">
                <span>Bundle Savings</span>
                <span>-₹<?= number_format($totalSavings, 0) ?></span>
              </div>
            <?php endif; ?>
            <div id="cartDiscRow" class="<?= $cartDiscount > 0 ? '' : 'hidden' ?> flex justify-between items-center text-emerald-700 font-bold">
              <span>Coupon Discount <span id="cartDiscCode"><?= $cartCoupon ? '(' . htmlspecialchars((string) $cartCoupon['coupon_code'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></span></span>
              <div class="flex items-center gap-2">
                <span>-₹<span id="cartDisc"><?= number_format($cartDiscount, 2, '.', '') ?></span></span>
                <button type="button" onclick="removeCartCoupon()" class="text-[10px] font-extrabold text-red-500 hover:underline">Remove</button>
              </div>
            </div>
            <div class="flex justify-between text-base font-black text-[#0F172A] border-t border-[#E2E8F0] pt-3">
              <span>Total Payable</span>
              <span>₹<span id="cartFinalTotal"><?= number_format($cartFinal, 2, '.', '') ?></span></span>
            </div>
          </div>

          <div class="rounded-xl bg-[#F8FAFC] border border-[#E2E8F0] p-3 space-y-2">
            <label for="cartCouponInput" class="block text-[11px] font-extrabold text-[#0F172A]">Apply Coupon Code</label>
            <div class="flex gap-1.5">
              <input id="cartCouponInput" type="text"
                     value="<?= htmlspecialchars((string) ($cartCoupon['coupon_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                     placeholder="e.g. PYQ50"
                     class="flex-1 bg-white border border-[#CBD5E1] rounded-lg px-2.5 py-1.5 text-xs font-bold uppercase outline-none focus:border-[#0284C7]">
              <button type="button" onclick="applyCartCoupon()" class="px-3 py-1.5 rounded-lg bg-[#0F172A] hover:bg-[#0284C7] text-white text-xs font-bold transition">
                Apply
              </button>
            </div>
            <div id="cartCouponOk" class="<?= $cartCoupon ? '' : 'hidden' ?> text-[11px] font-bold text-emerald-700">
              <?= $cartCoupon ? '✓ ' . htmlspecialchars((string) $cartCoupon['message'], ENT_QUOTES, 'UTF-8') : '' ?>
            </div>
            <div id="cartCouponErr" class="hidden text-[11px] font-semibold text-red-600"></div>
          </div>

          <a href="checkout.php" class="block w-full py-3.5 rounded-xl bg-[#0284C7] hover:bg-[#0369A1] text-white text-center text-sm font-extrabold shadow-sm transition">
            Proceed to Checkout &rarr;
          </a>

          <div class="pt-2 border-t border-[#E2E8F0] grid grid-cols-3 gap-2 text-center text-[10px] font-bold text-[#64748B]">
            <div class="rounded-lg bg-[#F8FAFC] py-2 px-1">Instant Access</div>
            <div class="rounded-lg bg-[#F8FAFC] py-2 px-1">EN / HI Keys</div>
            <div class="rounded-lg bg-[#F8FAFC] py-2 px-1">100% Secure</div>
          </div>
        </aside>
      </div>
    <?php endif; ?>

    <?php
      $myOrders = [];
      $cartUid = !empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : (!empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0);
      if ($cartUid > 0) {
          try {
              $moStmt = $pdo->prepare(
                  'SELECT o.*,
                          (SELECT GROUP_CONCAT(oi.item_title SEPARATOR ", ") FROM order_items oi WHERE oi.order_id = o.id) AS items_summary
                   FROM orders o
                   WHERE o.user_id = ?
                   ORDER BY o.id DESC
                   LIMIT 15'
              );
              $moStmt->execute([$cartUid]);
              $myOrders = $moStmt->fetchAll();
          } catch (Throwable) {}
      }
      if (!empty($myOrders)):
    ?>
      <section class="mt-8 bg-white rounded-3xl border border-[#E2E8F0] p-6 shadow-xs space-y-4">
        <div class="flex items-center justify-between border-b border-[#E2E8F0] pb-3">
          <div>
            <h2 class="text-lg font-extrabold text-[#0F172A]">My Orders &amp; Verification Status</h2>
            <p class="text-xs text-[#64748B]">Track UPI UTR verification, approvals, and receipts</p>
          </div>
        </div>
        <div class="space-y-3">
          <?php foreach ($myOrders as $mo):
            $st = (string) ($mo['payment_status'] ?? $mo['status']);
            $ordNum = (string) ($mo['order_number'] ?: $mo['order_uid']);
            if (in_array($st, ['paid', 'success'], true)) {
                $stBadge = '<span class="px-2.5 py-0.5 rounded-full bg-emerald-100 text-emerald-800 text-[11px] font-extrabold">✓ Approved / Unlocked</span>';
            } elseif ($st === 'pending_verification') {
                $stBadge = '<span class="px-2.5 py-0.5 rounded-full bg-amber-100 text-amber-800 text-[11px] font-extrabold">⏳ Pending Verification</span>';
            } elseif ($st === 'rejected') {
                $stBadge = '<span class="px-2.5 py-0.5 rounded-full bg-rose-100 text-rose-700 text-[11px] font-extrabold">✕ Rejected</span>';
            } else {
                $stBadge = '<span class="px-2.5 py-0.5 rounded-full bg-slate-100 text-slate-600 text-[11px] font-bold">' . htmlspecialchars(ucfirst($st), ENT_QUOTES, 'UTF-8') . '</span>';
            }
          ?>
            <div class="rounded-2xl border border-[#E2E8F0] bg-[#F8FAFC] p-4 flex flex-wrap items-center justify-between gap-3 text-xs">
              <div class="space-y-1">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-mono font-extrabold text-[#0F172A]"><?= htmlspecialchars($ordNum, ENT_QUOTES, 'UTF-8') ?></span>
                  <?= $stBadge ?>
                  <?php if (!empty($mo['utr_number'])): ?>
                    <span class="px-2 py-0.5 rounded bg-white border border-slate-200 font-mono text-[11px] text-slate-600">UTR: <?= htmlspecialchars((string) $mo['utr_number'], ENT_QUOTES, 'UTF-8') ?></span>
                  <?php endif; ?>
                </div>
                <div class="font-bold text-[#334155]"><?= htmlspecialchars((string) ($mo['items_summary'] ?: 'Course Purchase'), ENT_QUOTES, 'UTF-8') ?></div>
                <?php if ($st === 'rejected' && !empty($mo['rejection_reason'])): ?>
                  <div class="text-rose-700 font-semibold">Reason: <?= htmlspecialchars((string) $mo['rejection_reason'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
              </div>
              <div class="flex items-center gap-2">
                <span class="text-base font-extrabold text-[#0F172A]">₹<?= number_format((float) ($mo['final_amount'] ?? $mo['total_amount']), 2) ?></span>
                <?php if (in_array($st, ['paid', 'success'], true)): ?>
                  <a href="invoice.php?order_id=<?= (int) $mo['id'] ?>" target="_blank" class="px-3 py-1.5 rounded-xl bg-emerald-50 border border-emerald-200 hover:bg-emerald-100 font-bold text-emerald-800">
                    🧾 Invoice
                  </a>
                <?php endif; ?>
                <a href="order-success.php?order=<?= urlencode($ordNum) ?>" class="px-3 py-1.5 rounded-xl bg-white border border-slate-200 hover:border-[#0284C7] font-bold text-[#0284C7]">
                  Details &rarr;
                </a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>
      </section>
    <?php endif; ?>
  </main>
  <script>
    const cartCsrf = <?= json_encode($cartCsrf) ?>;
    const cartSubtotal = <?= json_encode(round($subtotal, 2)) ?>;

    async function applyCartCoupon() {
      const code = document.getElementById('cartCouponInput').value.trim();
      const ok = document.getElementById('cartCouponOk');
      const err = document.getElementById('cartCouponErr');
      ok.classList.add('hidden'); err.classList.add('hidden');
      try {
        const res = await fetch('api/apply-coupon.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cartCsrf },
          body: JSON.stringify({ action: 'apply', code, checkout_mode: 'cart', csrf_token: cartCsrf })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.error || 'Invalid coupon');
        document.getElementById('cartDisc').textContent = Number(d.discount_amount).toFixed(2);
        document.getElementById('cartDiscCode').textContent = `(${d.coupon_code})`;
        document.getElementById('cartDiscRow').classList.remove('hidden');
        document.getElementById('cartFinalTotal').textContent = Number(d.final_amount).toFixed(2);
        ok.textContent = `✓ ${d.message}`;
        ok.classList.remove('hidden');
      } catch (ex) {
        document.getElementById('cartDiscRow').classList.add('hidden');
        document.getElementById('cartFinalTotal').textContent = cartSubtotal.toFixed(2);
        err.textContent = ex.message;
        err.classList.remove('hidden');
      }
    }

    async function removeCartCoupon() {
      document.getElementById('cartCouponInput').value = '';
      document.getElementById('cartCouponOk').classList.add('hidden');
      document.getElementById('cartCouponErr').classList.add('hidden');
      try {
        const res = await fetch('api/apply-coupon.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': cartCsrf },
          body: JSON.stringify({ action: 'remove', checkout_mode: 'cart', csrf_token: cartCsrf })
        });
        const d = await res.json();
        document.getElementById('cartDiscRow').classList.add('hidden');
        document.getElementById('cartFinalTotal').textContent = Number(d.final_amount ?? cartSubtotal).toFixed(2);
      } catch {
        document.getElementById('cartDiscRow').classList.add('hidden');
        document.getElementById('cartFinalTotal').textContent = cartSubtotal.toFixed(2);
      }
    }
  </script>
</body>
</html>
