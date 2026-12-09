<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/check_access.php';

$sessionId = session_id();

// Save intended checkout URL for post-login redirect if needed
$currentCheckoutUrl = $_SERVER['REQUEST_URI'] ?? 'checkout.php';

// Handle item removal (?remove=type:id)
if (!empty($_GET['remove'])) {
    $remKey = trim((string) $_GET['remove']);
    if (isset($_SESSION['cart'][$remKey])) {
        unset($_SESSION['cart'][$remKey]);
    }
    if ($sessionId !== '' && str_contains($remKey, ':')) {
        [$rType, $rId] = explode(':', $remKey, 2);
        try {
            $del = $pdo->prepare('DELETE FROM cart WHERE session_id = ? AND item_type = ? AND item_id = ?');
            $del->execute([$sessionId, $rType, (int) $rId]);
        } catch (Throwable) {}
    }
    $redir = 'checkout.php';
    if (!empty($_GET['type']) && !empty($_GET['id'])) {
        // Removing the direct item sends user to cart or courses
        $redir = !empty($_SESSION['cart']) ? 'checkout.php' : 'courses.php';
    }
    header('Location: ' . $redir);
    exit;
}

// Entry Mode 1: Direct "Buy Now" (?type=pass&id=2 or ?type=course&id=1)
$directType = strtolower(trim((string) ($_GET['type'] ?? '')));
$directId = (int) ($_GET['id'] ?? 0);
$isDirectMode = in_array($directType, ['pass', 'course'], true) && $directId > 0;

$verifiedItems = [];
$subtotal = 0.0;

if ($isDirectMode) {
    if ($directType === 'course') {
        $q = $pdo->prepare('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$directId]);
        $row = $q->fetch();
        if ($row) {
            $price = round((float) $row['price_inr'], 2);
            $verifiedItems['course:' . $directId] = [
                'item_type' => 'course',
                'item_id' => (int) $row['id'],
                'item_title' => (string) $row['title'],
                'badge_label' => '2011–2026 Sub-Course',
                'duration_label' => '365 Days Access • ' . (string) $row['exam_category'],
                'duration_days' => 365,
                'unit_price' => $price,
            ];
            $subtotal += $price;
        }
    } else {
        $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$directId]);
        $row = $q->fetch();
        if (!$row) {
            $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$directId]);
            $row = $q->fetch();
        }
        if ($row) {
            $days = (int) $row['duration_days'];
            $price = round((float) $row['price_inr'], 2);
            $isLifetime = $days >= 3650;
            $verifiedItems['pass:' . $directId] = [
                'item_type' => 'pass',
                'item_id' => (int) $row['id'],
                'item_title' => (string) $row['name'],
                'badge_label' => $isLifetime ? 'Lifetime Pass' : $days . ' Days Pass Pro',
                'duration_label' => $isLifetime ? 'Lifetime All-Courses Access' : $days . ' Days All-Courses Access',
                'duration_days' => $days,
                'unit_price' => $price,
            ];
            $subtotal += $price;
        }
    }
    if (empty($verifiedItems)) {
        header('Location: courses.php');
        exit;
    }
} else {
    // Entry Mode 2: Cart Mode
    if (empty($_SESSION['cart']) && $sessionId !== '') {
        try {
            $rows = $pdo->prepare('SELECT item_type, item_id FROM cart WHERE session_id = ? ORDER BY id ASC');
            $rows->execute([$sessionId]);
            $_SESSION['cart'] = [];
            foreach ($rows->fetchAll() as $r) {
                $_SESSION['cart'][$r['item_type'] . ':' . $r['item_id']] = [
                    'item_type' => $r['item_type'],
                    'item_id' => (int) $r['item_id'],
                ];
            }
        } catch (Throwable) {}
    }

    $rawCart = $_SESSION['cart'] ?? [];
    if (empty($rawCart)) {
        header('Location: cart.php');
        exit;
    }

    foreach ($rawCart as $k => $it) {
        $type = ($it['item_type'] ?? '') === 'pass' ? 'pass' : 'course';
        $id = (int) ($it['item_id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if ($type === 'course') {
            $q = $pdo->prepare('SELECT id, title, exam_category, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $row = $q->fetch();
            if (!$row) {
                continue;
            }
            $price = round((float) $row['price_inr'], 2);
            $verifiedItems[$k] = [
                'item_type' => 'course',
                'item_id' => (int) $row['id'],
                'item_title' => (string) $row['title'],
                'badge_label' => '2011–2026 Sub-Course',
                'duration_label' => '365 Days Access • ' . (string) $row['exam_category'],
                'duration_days' => 365,
                'unit_price' => $price,
            ];
            $subtotal += $price;
        } else {
            $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $row = $q->fetch();
            if (!$row) {
                $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
                $q->execute([$id]);
                $row = $q->fetch();
            }
            if (!$row) {
                continue;
            }
            $days = (int) $row['duration_days'];
            $price = round((float) $row['price_inr'], 2);
            $isLifetime = $days >= 3650;
            $verifiedItems[$k] = [
                'item_type' => 'pass',
                'item_id' => (int) $row['id'],
                'item_title' => (string) $row['name'],
                'badge_label' => $isLifetime ? 'Lifetime Pass' : $days . ' Days Pass Pro',
                'duration_label' => $isLifetime ? 'Lifetime All-Courses Access' : $days . ' Days All-Courses Access',
                'duration_days' => $days,
                'unit_price' => $price,
            ];
            $subtotal += $price;
        }
    }

    $_SESSION['cart'] = $verifiedItems;
    if (empty($verifiedItems)) {
        header('Location: cart.php');
        exit;
    }
}

// Resolve logged-in student
$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$student = null;
if ($userId > 0) {
    $uStmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.phone, r.slug AS role_slug
         FROM users u
         LEFT JOIN roles r ON r.id = u.role_id
         WHERE u.id = ? LIMIT 1'
    );
    $uStmt->execute([$userId]);
    $student = $uStmt->fetch() ?: null;
    if ($student) {
        $_SESSION['student'] = $student;
    }
}

if (!$student) {
    $_SESSION['redirect_after_login'] = $currentCheckoutUrl;
}

// Smart Duplicate & Pass Conflict Guard
$activePass = $student ? getActiveUserPass($pdo, (int) $student['id']) : null;
$hasPassInItems = false;
$hasCourseInItems = false;
foreach ($verifiedItems as $vi) {
    if ($vi['item_type'] === 'pass') {
        $hasPassInItems = true;
    } else {
        $hasCourseInItems = true;
    }
}
$hasPassAndCourseConflict = $hasPassInItems && $hasCourseInItems;

// Razorpay settings from cms_settings
$cms = [];
try {
    foreach ($pdo->query("SELECT setting_key, setting_value FROM cms_settings WHERE setting_key IN ('razorpay_key_id','razorpay_mode')")->fetchAll() as $r) {
        $cms[$r['setting_key']] = $r['setting_value'];
    }
} catch (Throwable) {}
$rzpKeyId = trim((string) ($cms['razorpay_key_id'] ?? ''));
$rzpMode = trim((string) ($cms['razorpay_mode'] ?? 'test'));

// CSRF token for payment_callback.php
if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['checkout_csrf'];

$paymentError = '';
if (!empty($_SESSION['payment_error'])) {
    $paymentError = (string) $_SESSION['payment_error'];
    unset($_SESSION['payment_error']);
}

$backUrl = $isDirectMode ? 'courses.php' : 'cart.php';
$backLabel = $isDirectMode ? '← Back to Courses' : '← Back to Cart';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Secure Checkout — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link rel="preconnect" href="https://fonts.googleapis.com">
  <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <script>
    tailwind.config = {
      theme: {
        extend: {
          fontFamily: { sans: ['Plus Jakarta Sans', 'system-ui', 'sans-serif'] }
        }
      }
    };
  </script>
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col font-sans antialiased">

  <!-- Minimal Distraction-Free Checkout Header -->
  <header class="bg-white border-b border-slate-200 sticky top-0 z-30">
    <div class="max-w-6xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between gap-4">
      <div class="flex items-center gap-4">
        <a href="index.php" class="flex items-center gap-2">
          <img src="assets/images/pyqlab-logo.png" alt="PYQLAB" class="h-9 w-auto">
        </a>
        <span class="hidden sm:inline-block h-5 w-px bg-slate-200"></span>
        <a href="<?= htmlspecialchars($backUrl, ENT_QUOTES, 'UTF-8') ?>" class="text-xs font-bold text-indigo-600 hover:text-indigo-800 transition">
          <?= htmlspecialchars($backLabel, ENT_QUOTES, 'UTF-8') ?>
        </a>
      </div>
      <div class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-full bg-emerald-50 border border-emerald-200 text-emerald-800 text-[11px] font-bold">
        <span>🔒</span>
        <span>100% Secure Payment • Instant Activation</span>
      </div>
    </div>
  </header>

  <main class="max-w-6xl w-full mx-auto px-4 sm:px-6 py-8 flex-1 space-y-5">

    <?php if ($paymentError !== ''): ?>
      <div class="bg-red-50 border border-red-200 text-red-800 rounded-2xl px-5 py-3.5 text-xs sm:text-sm font-semibold">
        <?= htmlspecialchars($paymentError, ENT_QUOTES, 'UTF-8') ?>
      </div>
    <?php endif; ?>

    <!-- Active Pass Duplicate Guard -->
    <?php if ($activePass): ?>
      <div class="bg-indigo-50 border border-indigo-200 rounded-2xl p-5 flex flex-wrap items-center justify-between gap-4">
        <div class="space-y-1">
          <div class="text-xs font-extrabold uppercase tracking-wider text-indigo-700">Active Subscription Detected</div>
          <p class="text-sm font-bold text-slate-900">
            You already have an active PYQLAB Pass (<?= htmlspecialchars((string) $activePass['item_name'], ENT_QUOTES, 'UTF-8') ?>) — all courses are already unlocked!
          </p>
          <p class="text-xs text-slate-600">
            Valid until: <?= !empty($activePass['valid_until']) ? date('d M Y', strtotime((string) $activePass['valid_until'])) : 'Lifetime Access' ?>. No additional purchase is required.
          </p>
        </div>
        <a href="student.php" class="px-5 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-xs sm:text-sm font-extrabold shadow-xs transition">
          Go to Student Portal &rarr;
        </a>
      </div>
    <?php endif; ?>

    <!-- Pass + Course Conflict Savings Banner -->
    <?php if ($hasPassAndCourseConflict): ?>
      <div class="bg-amber-50 border border-amber-200 rounded-2xl px-5 py-3.5 text-xs sm:text-sm text-amber-900 flex flex-wrap items-center justify-between gap-3">
        <span>
          <strong>Smart Savings Tip:</strong> Your cart includes a <strong>PYQLAB Pass</strong>, which already unlocks all sub-courses automatically. You can remove the individual ₹499 courses below to save money.
        </span>
      </div>
    <?php endif; ?>

    <div class="grid lg:grid-cols-12 gap-6 items-start">

      <!-- LEFT COLUMN: Order Summary & Coupon Box -->
      <section class="lg:col-span-6 bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-5">
        <div class="flex items-center justify-between border-b border-slate-100 pb-4">
          <div>
            <h1 class="text-lg font-extrabold text-slate-900">Order Summary</h1>
            <p class="text-xs text-slate-500 mt-0.5"><?= count($verifiedItems) ?> item(s) • Server-verified pricing</p>
          </div>
          <span class="px-2.5 py-1 rounded-lg bg-indigo-50 text-indigo-700 text-[11px] font-bold">
            <?= $isDirectMode ? 'Direct Buy Now' : 'Cart Checkout' ?>
          </span>
        </div>

        <!-- Itemized List -->
        <div class="space-y-3">
          <?php foreach ($verifiedItems as $k => $it):
            $removeHref = 'checkout.php?remove=' . urlencode((string) $k) . ($isDirectMode ? '&type=' . urlencode($directType) . '&id=' . $directId : '');
          ?>
            <div class="flex items-start justify-between gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200/80">
              <div class="space-y-1 min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                  <span class="font-extrabold text-sm text-slate-900"><?= htmlspecialchars($it['item_title'], ENT_QUOTES, 'UTF-8') ?></span>
                  <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $it['item_type'] === 'pass' ? 'bg-indigo-100 text-indigo-800' : 'bg-emerald-100 text-emerald-800' ?>">
                    <?= htmlspecialchars($it['badge_label'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                </div>
                <div class="text-xs text-slate-500"><?= htmlspecialchars($it['duration_label'], ENT_QUOTES, 'UTF-8') ?></div>
              </div>
              <div class="flex items-center gap-3 shrink-0">
                <span class="font-extrabold text-sm text-slate-900">₹<?= number_format($it['unit_price'], 0) ?></span>
                <a href="<?= htmlspecialchars($removeHref, ENT_QUOTES, 'UTF-8') ?>"
                   title="Remove item"
                   class="w-6 h-6 rounded-full bg-white border border-slate-200 hover:bg-red-50 hover:border-red-200 hover:text-red-600 text-slate-400 flex items-center justify-center text-sm font-bold transition">&times;</a>
              </div>
            </div>
          <?php endforeach; ?>
        </div>

        <!-- Promo / Coupon Box -->
        <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2.5">
          <label for="couponCodeInput" class="block text-xs font-extrabold text-slate-800">Promo / Coupon Code</label>
          <div class="flex gap-2">
            <input id="couponCodeInput" type="text" placeholder="Enter code (e.g. PYQ10, PYQ20)"
                   class="flex-1 bg-white border border-slate-300 focus:border-indigo-500 focus:ring-2 focus:ring-indigo-200 rounded-xl px-3.5 py-2 text-xs uppercase font-bold outline-none transition">
            <button type="button" onclick="applyCoupon()"
                    class="px-4 py-2 rounded-xl bg-slate-900 hover:bg-indigo-600 text-white text-xs font-bold transition">
              Apply
            </button>
          </div>
          <div id="couponOk" class="hidden text-xs font-bold text-emerald-700"></div>
          <div id="couponErr" class="hidden text-xs font-semibold text-red-600"></div>
        </div>

        <!-- Price Breakdown -->
        <div class="border-t border-slate-200 pt-4 space-y-2 text-xs">
          <div class="flex justify-between text-slate-600">
            <span>Subtotal</span>
            <span class="font-bold text-slate-900">₹<span id="sumSubtotal"><?= number_format($subtotal, 0, '.', '') ?></span></span>
          </div>
          <div id="sumDiscRow" class="hidden flex justify-between text-emerald-700 font-bold">
            <span>Promo Discount</span>
            <span>- ₹<span id="sumDisc">0</span></span>
          </div>
          <div class="flex justify-between items-center text-base font-black text-slate-900 pt-3 border-t border-slate-200">
            <span>Final Payable</span>
            <span class="text-xl text-indigo-700">₹<span id="sumTotal"><?= number_format($subtotal, 0, '.', '') ?></span></span>
          </div>
        </div>
      </section>

      <!-- RIGHT COLUMN: Auth Gate OR Billing Details & Payment Gateway -->
      <section class="lg:col-span-6 bg-white rounded-2xl border border-slate-200 shadow-xs p-6 space-y-5">
        <?php if (!$student): ?>
          <div>
            <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Account Required</span>
            <h2 class="text-lg font-extrabold text-slate-900 mt-0.5">Sign In or Create Account to Pay</h2>
            <p class="text-xs text-slate-500 mt-1">Your order (₹<?= number_format($subtotal, 0) ?>) is saved and will unlock immediately on your account.</p>
          </div>

          <div class="grid grid-cols-2 bg-slate-100 p-1 rounded-xl text-xs font-bold">
            <button type="button" id="coTabLogin" onclick="switchCoAuth('login')" class="py-2 rounded-lg bg-white text-slate-900 shadow-xs">Student Login</button>
            <button type="button" id="coTabReg" onclick="switchCoAuth('reg')" class="py-2 rounded-lg text-slate-500">Quick Sign Up</button>
          </div>
          <div id="coAuthErr" class="hidden p-3 rounded-xl bg-red-50 border border-red-200 text-red-700 text-xs font-semibold"></div>

          <form id="coLoginForm" class="space-y-3 text-sm">
            <input id="coLId" required placeholder="Email or Mobile (e.g. student@pyqlab.in)" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-indigo-500">
            <input id="coLPass" type="password" required placeholder="Password" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-indigo-500">
            <button type="submit" class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs sm:text-sm transition">
              Login &amp; Continue to Payment &rarr;
            </button>
          </form>

          <form id="coRegForm" class="hidden space-y-3 text-sm">
            <input id="coRName" required placeholder="Full Name" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-indigo-500">
            <div class="grid grid-cols-2 gap-2.5">
              <input id="coREmail" type="email" required placeholder="Email Address" class="border border-slate-300 rounded-xl px-3 py-2.5 text-xs outline-none focus:border-indigo-500">
              <input id="coRPhone" required placeholder="10-digit Mobile" class="border border-slate-300 rounded-xl px-3 py-2.5 text-xs outline-none focus:border-indigo-500">
            </div>
            <input id="coRPass" type="password" required minlength="6" placeholder="Password (min 6 chars)" class="w-full border border-slate-300 rounded-xl px-3.5 py-2.5 text-xs outline-none focus:border-indigo-500">
            <button type="submit" class="w-full py-3 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-xs sm:text-sm transition">
              Create Account &amp; Continue &rarr;
            </button>
          </form>
        <?php else: ?>
          <div class="flex items-center justify-between border-b border-slate-100 pb-4">
            <div>
              <span class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Step 2 of 2 • Billing &amp; Payment</span>
              <h2 class="text-lg font-extrabold text-slate-900 mt-0.5">Student Billing Details</h2>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 text-[11px] font-bold border border-emerald-200">
              Verified
            </span>
          </div>

          <!-- Pre-filled Billing Details -->
          <div class="grid sm:grid-cols-2 gap-3 text-xs">
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
              <div class="text-[10px] font-bold uppercase text-slate-400">Student Name</div>
              <div class="font-extrabold text-slate-900 mt-0.5"><?= htmlspecialchars((string) $student['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
              <div class="text-[10px] font-bold uppercase text-slate-400">Mobile Number</div>
              <div class="font-extrabold text-slate-900 mt-0.5"><?= htmlspecialchars((string) ($student['phone'] ?: 'Not provided'), ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <div class="sm:col-span-2 p-3 rounded-xl bg-slate-50 border border-slate-200">
              <div class="text-[10px] font-bold uppercase text-slate-400">Email Address (Receipt &amp; Access)</div>
              <div class="font-extrabold text-slate-900 mt-0.5"><?= htmlspecialchars((string) $student['email'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
          </div>

          <!-- Payment Gateway Form -->
          <form id="paymentForm" action="payment_callback.php" method="POST" class="space-y-4">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="checkout_mode" value="<?= $isDirectMode ? 'direct' : 'cart' ?>">
            <?php if ($isDirectMode): ?>
              <input type="hidden" name="direct_type" value="<?= htmlspecialchars($directType, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="direct_id" value="<?= $directId ?>">
            <?php endif; ?>
            <input type="hidden" name="coupon_code" id="hiddenCouponCode" value="">

            <div class="space-y-2.5">
              <div class="text-xs font-extrabold text-slate-800">Select Payment Method</div>

              <label class="flex items-start gap-3 p-3.5 rounded-xl border border-indigo-200 bg-indigo-50/40 cursor-pointer">
                <input type="radio" name="payment_mode" value="razorpay" class="mt-0.5 text-indigo-600 focus:ring-indigo-500" checked>
                <div class="text-xs">
                  <div class="font-extrabold text-slate-900">Pay Online via Razorpay (UPI / Cards / NetBanking — <?= htmlspecialchars(ucfirst($rzpMode), ENT_QUOTES, 'UTF-8') ?> Mode)</div>
                  <div class="text-slate-500 mt-0.5">Instant UPI, Debit/Credit Card, and NetBanking verification</div>
                </div>
              </label>

              <label class="flex items-start gap-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50/60 hover:border-indigo-200 cursor-pointer">
                <input type="radio" name="payment_mode" value="simulate" class="mt-0.5 text-indigo-600 focus:ring-indigo-500">
                <div class="text-xs">
                  <div class="font-extrabold text-slate-900">Simulate Instant Payment (Localhost Dev Mode)</div>
                  <div class="text-slate-500 mt-0.5">Creates a verified paid order in MySQL offline without external gateway calls</div>
                </div>
              </label>
            </div>

            <button type="submit" id="payCtaBtn"
                    class="w-full py-3.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white font-extrabold text-sm shadow-md transition">
              Pay ₹<span id="btnPayAmount"><?= number_format($subtotal, 0, '.', '') ?></span> &amp; Unlock Instantly &rarr;
            </button>
          </form>
        <?php endif; ?>
      </section>
    </div>
  </main>

  <script>
    const baseSubtotal = <?= json_encode(round($subtotal, 2)) ?>;

    function switchCoAuth(tab) {
      const isL = tab === 'login';
      document.getElementById('coLoginForm').classList.toggle('hidden', !isL);
      document.getElementById('coRegForm').classList.toggle('hidden', isL);
      document.getElementById('coTabLogin').className = isL ? 'py-2 rounded-lg bg-white text-slate-900 shadow-xs' : 'py-2 rounded-lg text-slate-500';
      document.getElementById('coTabReg').className = !isL ? 'py-2 rounded-lg bg-white text-slate-900 shadow-xs' : 'py-2 rounded-lg text-slate-500';
    }

    document.getElementById('coLoginForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = document.getElementById('coAuthErr'); err.classList.add('hidden');
      try {
        const res = await fetch('api/auth_api.php?action=login', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ identifier: coLId.value.trim(), password: coLPass.value })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.error || 'Login failed');
        window.location.reload();
      } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); }
    });

    document.getElementById('coRegForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const err = document.getElementById('coAuthErr'); err.classList.add('hidden');
      try {
        const res = await fetch('api/auth_api.php?action=register', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ full_name: coRName.value.trim(), email: coREmail.value.trim(), phone: coRPhone.value.trim(), password: coRPass.value })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.error || 'Signup failed');
        window.location.reload();
      } catch (ex) { err.textContent = ex.message; err.classList.remove('hidden'); }
    });

    async function applyCoupon() {
      const code = document.getElementById('couponCodeInput').value.trim();
      const ok = document.getElementById('couponOk');
      const err = document.getElementById('couponErr');
      ok.classList.add('hidden'); err.classList.add('hidden');
      try {
        const res = await fetch('api/checkout_api.php?action=apply_coupon', {
          method: 'POST', headers: { 'Content-Type': 'application/json' },
          body: JSON.stringify({ code, subtotal: baseSubtotal })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.error || 'Invalid coupon');
        const finalAmt = Number(d.final_amount).toFixed(0);
        const hiddenCoupon = document.getElementById('hiddenCouponCode');
        if (hiddenCoupon) hiddenCoupon.value = d.coupon_code;
        document.getElementById('sumDisc').textContent = Number(d.discount_amount).toFixed(0);
        document.getElementById('sumDiscRow').classList.remove('hidden');
        document.getElementById('sumTotal').textContent = finalAmt;
        const btnPay = document.getElementById('btnPayAmount');
        if (btnPay) btnPay.textContent = finalAmt;
        ok.textContent = `✓ ${d.message}`;
        ok.classList.remove('hidden');
      } catch (ex) {
        const hiddenCoupon = document.getElementById('hiddenCouponCode');
        if (hiddenCoupon) hiddenCoupon.value = '';
        document.getElementById('sumDiscRow').classList.add('hidden');
        const baseStr = baseSubtotal.toFixed(0);
        document.getElementById('sumTotal').textContent = baseStr;
        const btnPay = document.getElementById('btnPayAmount');
        if (btnPay) btnPay.textContent = baseStr;
        err.textContent = ex.message;
        err.classList.remove('hidden');
      }
    }
  </script>
</body>
</html>
