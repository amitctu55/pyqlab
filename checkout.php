<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/student_access.php';
require_once __DIR__ . '/check_access.php';
require_once __DIR__ . '/includes/payment_helpers.php';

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
if ($directType === 'pass' && !ENABLE_PASS_PLANS) {
    header('Location: test-series.php');
    exit;
}
$isDirectMode = in_array($directType, ['pass', 'course'], true) && $directId > 0;

$verifiedItems = [];
$subtotal = 0.0;

if ($isDirectMode) {
    if ($directType === 'course') {
        $q = $pdo->prepare('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$directId]);
        $row = $q->fetch();
        if ($row) {
            $sessUid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
            if ($sessUid > 0 && isStudentCoursePurchased($pdo, $sessUid, (int) $row['id'], 0, (string) ($row['exam_category'] ?? ''), (string) ($row['sub_course_name'] ?? ''))) {
                $_SESSION['portal_error'] = 'You have already purchased this course.';
                header('Location: courses.php');
                exit;
            }
            if (countSubExamPublishedPapers($pdo, 0, (string) ($row['exam_category'] ?? ''), (string) ($row['sub_course_name'] ?? '')) < 1) {
                $_SESSION['portal_error'] = 'This course is not available for purchase yet because no papers have been uploaded.';
                header('Location: courses.php');
                exit;
            }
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
        if ($type === 'pass' && !ENABLE_PASS_PLANS) {
            continue;
        }
        $id = (int) ($it['item_id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if ($type === 'course') {
            $q = $pdo->prepare('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $row = $q->fetch();
            $sessUid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
            if (!$row
                || ($sessUid > 0 && isStudentCoursePurchased($pdo, $sessUid, (int) $row['id'], 0, (string) ($row['exam_category'] ?? ''), (string) ($row['sub_course_name'] ?? '')))
                || countSubExamPublishedPapers($pdo, 0, (string) ($row['exam_category'] ?? ''), (string) ($row['sub_course_name'] ?? '')) < 1
            ) {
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

// Payment gateway settings from payment_settings (with cms_settings fallback)
$gwSettings = getPaymentSettings($pdo, false);
$rzpKeyId = (string) ($gwSettings['api_key_id'] ?? '');
$rzpMode = (string) ($gwSettings['gateway_mode'] ?? 'test');
$activeGateway = (string) ($gwSettings['active_gateway'] ?? 'demo_test');
$isRazorpayReady = ($activeGateway === 'razorpay' && $rzpKeyId !== '' && !empty($gwSettings['has_api_secret']));

// Re-hydrate any previously applied coupon in session
$appliedCoupon = null;
$initialDiscount = 0.0;
$initialFinal = $subtotal;
if (!empty($_SESSION['checkout_coupon'])) {
    $cCheck = validateAndCalculateCoupon($pdo, (string) $_SESSION['checkout_coupon'], $userId, $verifiedItems, $subtotal);
    if ($cCheck['valid']) {
        $appliedCoupon = $cCheck;
        $initialDiscount = (float) $cCheck['discount_amount'];
        $initialFinal = (float) $cCheck['final_amount'];
    } else {
        unset($_SESSION['checkout_coupon']);
    }
}

// CSRF token for payment_callback.php
if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(16));
}
$csrfToken = $_SESSION['checkout_csrf'];
$initialGst = calculateOrderGst($initialFinal, $gwSettings, (string) ($gwSettings['seller_state'] ?? 'Uttar Pradesh'));
$initialFinal = (float) $initialGst['final_amount'];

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
          <label for="couponCodeInput" class="block text-xs font-extrabold text-slate-800">Apply Coupon Code</label>
          <div class="flex gap-2">
            <input id="couponCodeInput" type="text"
                   value="<?= htmlspecialchars((string) ($appliedCoupon['coupon_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Enter code (e.g. PYQ50, UPSC2026)"
                   class="flex-1 bg-white border border-slate-300 focus:border-[#0A3D2E] focus:ring-2 focus:ring-emerald-200 rounded-xl px-3.5 py-2 text-xs uppercase font-bold outline-none transition">
            <button type="button" id="applyCouponBtn" onclick="applyCoupon()"
                    class="px-4 py-2 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white text-xs font-bold transition">
              Apply
            </button>
          </div>
          <div id="couponOk" class="<?= $appliedCoupon ? '' : 'hidden' ?> flex items-center justify-between gap-2 text-xs font-bold text-emerald-700">
            <span id="couponOkText"><?= $appliedCoupon ? '✓ ' . htmlspecialchars((string) $appliedCoupon['message'], ENT_QUOTES, 'UTF-8') : '' ?></span>
            <button type="button" onclick="removeCoupon()" class="text-[11px] font-extrabold text-red-600 hover:underline shrink-0">Remove</button>
          </div>
          <div id="couponErr" class="hidden text-xs font-semibold text-red-600"></div>
        </div>

        <?php
          require_once __DIR__ . '/includes/ReferralService.php';
          $coRefCfg = ReferralService::getSettings($pdo);
          $coPtVal = max(0.01, (float) ($coRefCfg['point_value_inr'] ?? 1.00));
          $coRedeemablePts = ReferralService::getMaxRedeemablePoints($pdo, $userId, $netAfterDiscount ?? $subtotal);
        ?>
        <?php if ($coRedeemablePts > 0): ?>
          <div class="border-t border-slate-200 pt-3">
            <label class="flex items-center justify-between gap-2 p-3 rounded-xl bg-teal-50/60 border border-teal-200 cursor-pointer text-xs">
              <span class="flex items-center gap-2 font-bold text-[#0A3D2E]">
                <input type="checkbox" id="useReferralPointsChk" onchange="recalcGstPreview()" class="w-4 h-4 accent-[#0F766E]">
                Redeem Referral Points (<?= number_format($coRedeemablePts) ?> pts available)
              </span>
              <span class="font-extrabold text-[#0F766E]">-₹<?= number_format($coRedeemablePts * $coPtVal, 2) ?></span>
            </label>
          </div>
        <?php endif; ?>

        <!-- Price Breakdown -->
        <div class="border-t border-slate-200 pt-4 space-y-2 text-xs">
          <div class="flex justify-between text-slate-600">
            <span>Subtotal</span>
            <span class="font-bold text-slate-900">₹<span id="sumSubtotal"><?= number_format($subtotal, 2, '.', '') ?></span></span>
          </div>
          <div id="sumDiscRow" class="<?= $initialDiscount > 0 ? '' : 'hidden' ?> flex justify-between items-center text-emerald-700 font-bold">
            <span>Coupon Discount <span id="sumDiscCode"><?= $appliedCoupon ? '(' . htmlspecialchars((string) $appliedCoupon['coupon_code'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></span></span>
            <div class="flex items-center gap-2">
              <span>-₹<span id="sumDisc"><?= number_format($initialDiscount, 2, '.', '') ?></span></span>
              <button type="button" onclick="removeCoupon()" class="text-[10px] font-extrabold text-red-500 hover:underline">Remove</button>
            </div>
          </div>
          <?php if (!empty($gwSettings['gst_enabled'])): ?>
            <div id="sumGstWrap" class="<?= $initialGst['taxable_amount'] > 0 ? '' : 'hidden' ?> space-y-1.5 pt-2 border-t border-dashed border-slate-200">
              <div class="flex justify-between text-slate-600">
                <span>Taxable Value <?= $initialGst['gst_mode'] === 'inclusive' ? '(Incl. GST)' : '' ?></span>
                <span class="font-bold text-slate-800">₹<span id="sumTaxable"><?= number_format($initialGst['taxable_amount'], 2, '.', '') ?></span></span>
              </div>
              <div id="sumIntraRow" class="<?= $initialGst['is_intra_state'] ? '' : 'hidden' ?> space-y-1">
                <div class="flex justify-between text-slate-600">
                  <span>CGST (<span id="sumCgstRate"><?= number_format($initialGst['gst_rate'] / 2, 1) ?></span>%)</span>
                  <span class="font-semibold text-slate-800">₹<span id="sumCgst"><?= number_format($initialGst['cgst_amount'], 2, '.', '') ?></span></span>
                </div>
                <div class="flex justify-between text-slate-600">
                  <span>SGST (<span id="sumSgstRate"><?= number_format($initialGst['gst_rate'] / 2, 1) ?></span>%)</span>
                  <span class="font-semibold text-slate-800">₹<span id="sumSgst"><?= number_format($initialGst['sgst_amount'], 2, '.', '') ?></span></span>
                </div>
              </div>
              <div id="sumInterRow" class="<?= !$initialGst['is_intra_state'] ? '' : 'hidden' ?> flex justify-between text-slate-600">
                <span>IGST (<span id="sumIgstRate"><?= number_format($initialGst['gst_rate'], 1) ?></span>%)</span>
                <span class="font-semibold text-slate-800">₹<span id="sumIgst"><?= number_format($initialGst['igst_amount'], 2, '.', '') ?></span></span>
              </div>
            </div>
          <?php endif; ?>
          <div class="flex justify-between items-center text-base font-black text-slate-900 pt-3 border-t border-slate-200">
            <span>Grand Total Payable</span>
            <span class="text-xl text-[#0A3D2E]">₹<span id="sumTotal"><?= number_format($initialFinal, 2, '.', '') ?></span></span>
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
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
              <label for="buyerStateSelect" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">Billing State (Place of Supply)</label>
              <select id="buyerStateSelect" onchange="recalcGstPreview()" class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-bold text-slate-900 outline-none focus:border-[#0A3D2E]">
                <?php foreach (getIndianStatesList() as $stName => $stCode): ?>
                  <option value="<?= htmlspecialchars($stName, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($gwSettings['seller_state'] ?? 'Uttar Pradesh'), $stName) === 0 ? 'selected' : '' ?>>
                    <?= htmlspecialchars($stName, ENT_QUOTES, 'UTF-8') ?>
                  </option>
                <?php endforeach; ?>
              </select>
            </div>
            <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
              <label for="buyerGstinInput" class="block text-[10px] font-bold uppercase text-slate-500 mb-1">GSTIN (Optional — If Claiming ITC)</label>
              <input id="buyerGstinInput" type="text" maxlength="15" placeholder="e.g. 09AABCP1234A1Z5"
                     class="w-full rounded-lg border border-slate-300 bg-white px-2.5 py-1.5 font-mono uppercase font-bold text-slate-900 outline-none focus:border-[#0A3D2E]">
            </div>
          </div>

          <!-- Payment Gateway Form -->
          <div id="paymentStatusBanner" class="hidden rounded-xl border border-red-200 bg-red-50 p-3.5 text-xs font-semibold text-red-700"></div>

          <form id="paymentForm" class="space-y-4">
            <input type="hidden" name="csrf_token" id="checkoutCsrf" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="checkout_mode" id="checkoutMode" value="<?= $isDirectMode ? 'direct' : 'cart' ?>">
            <?php if ($isDirectMode): ?>
              <input type="hidden" name="direct_type" id="directType" value="<?= htmlspecialchars($directType, ENT_QUOTES, 'UTF-8') ?>">
              <input type="hidden" name="direct_id" id="directId" value="<?= $directId ?>">
            <?php endif; ?>
            <input type="hidden" name="coupon_code" id="hiddenCouponCode" value="<?= htmlspecialchars((string) ($appliedCoupon['coupon_code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">

            <div id="gatewaySelectionWrap" class="space-y-2.5 <?= $initialFinal <= 0 ? 'hidden' : '' ?>">
              <div class="text-xs font-extrabold text-slate-800">Select Payment Method</div>

              <?php if ($isRazorpayReady): ?>
                <label class="flex items-start gap-3 p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/40 cursor-pointer">
                  <input type="radio" name="payment_mode" value="razorpay" class="mt-0.5 text-[#0A3D2E] focus:ring-[#0A3D2E]" checked>
                  <div class="text-xs">
                    <div class="font-extrabold text-slate-900">Pay Online via Razorpay (UPI / Cards / NetBanking — <?= htmlspecialchars(ucfirst($rzpMode), ENT_QUOTES, 'UTF-8') ?> Mode)</div>
                    <div class="text-slate-500 mt-0.5">Instant UPI, Debit/Credit Card, and NetBanking verification</div>
                  </div>
                </label>
              <?php endif; ?>

              <?php if (!empty($gwSettings['upi_enabled'])): ?>
              <label class="flex items-start gap-3 p-3.5 rounded-xl border border-emerald-200 bg-emerald-50/40 cursor-pointer">
                <input type="radio" name="payment_mode" value="upi_qr" class="mt-0.5 text-[#0A3D2E] focus:ring-[#0A3D2E]" <?= !$isRazorpayReady ? 'checked' : '' ?>>
                <div class="text-xs">
                  <div class="font-extrabold text-slate-900">Pay via Dynamic UPI &amp; QR Code (GPay / PhonePe / Paytm)</div>
                  <div class="text-slate-500 mt-0.5">Scan the exact-amount QR code and submit your 12-digit UTR for verification</div>
                </div>
              </label>
              <?php endif; ?>
            </div>

            <p class="text-[11px] text-slate-500 leading-relaxed">
              By proceeding, you agree to our
              <a href="terms-and-conditions.php" target="_blank" class="font-bold text-[#0A3D2E] underline">Terms &amp; Conditions</a>
              and
              <a href="refund-policy.php" target="_blank" class="font-bold text-[#0A3D2E] underline">Refund Policy</a>.
            </p>

            <button type="submit" id="payCtaBtn"
                    class="w-full py-3.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm shadow-md transition">
              <?php if ($initialFinal <= 0): ?>
                Claim Free Access &amp; Unlock Instantly &rarr;
              <?php else: ?>
                Proceed to Pay ₹<span id="btnPayAmount"><?= number_format($initialFinal, 2, '.', '') ?></span> &rarr;
              <?php endif; ?>
            </button>
          </form>
        <?php endif; ?>
      </section>
    </div>
  </main>

  <!-- Dynamic UPI QR & UTR Verification Modal -->
  <div id="upiQrModal" class="fixed inset-0 z-50 hidden items-center justify-center bg-slate-900/65 p-4 backdrop-blur-xs overflow-y-auto">
    <div class="w-full max-w-lg rounded-3xl bg-white shadow-2xl border border-slate-200 overflow-hidden my-6">
      <div class="bg-[#0A3D2E] text-white px-6 py-4 flex items-center justify-between">
        <div>
          <div class="text-[10px] font-bold uppercase tracking-wider text-emerald-200">Dynamic UPI Payment</div>
          <div class="text-base font-extrabold">Scan QR &amp; Submit 12-Digit UTR</div>
        </div>
        <button type="button" onclick="closeUpiQrModal()" class="text-white/80 hover:text-white text-xl font-bold">&times;</button>
      </div>

      <div class="p-6 space-y-4 text-xs">
        <!-- Amount & Order Info -->
        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-4 flex items-center justify-between">
          <div>
            <div class="text-slate-500 font-semibold">Order Number</div>
            <div id="upiOrderNum" class="font-mono font-extrabold text-slate-900 mt-0.5">-</div>
          </div>
          <div class="text-right">
            <div class="text-slate-500 font-semibold">Exact Payable Amount</div>
            <div class="text-xl font-black text-[#0A3D2E]">₹<span id="upiAmount">0.00</span></div>
          </div>
        </div>

        <!-- QR Code + UPI ID Copy + Deep Link -->
        <div class="flex flex-col sm:flex-row items-center gap-4 rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4">
          <div id="upiQrCanvas" class="bg-white p-2.5 rounded-xl border border-slate-200 shrink-0"></div>
          <div class="flex-1 space-y-2.5 text-center sm:text-left min-w-0">
            <div>
              <div class="text-[10px] font-bold uppercase text-slate-500">Merchant UPI ID</div>
              <div class="flex items-center justify-center sm:justify-start gap-2 mt-0.5">
                <code id="upiIdDisplay" class="font-mono font-extrabold text-slate-900 bg-white px-2.5 py-1 rounded-lg border border-slate-200"></code>
                <button type="button" onclick="copyUpiId()" class="px-2.5 py-1 rounded-lg bg-[#0A3D2E] text-white font-bold text-[11px]">Copy</button>
              </div>
            </div>
            <a id="upiDeepLink" href="#"
               class="inline-flex items-center justify-center w-full sm:w-auto px-4 py-2.5 rounded-xl bg-[#0284C7] hover:bg-[#0369A1] text-white font-extrabold transition">
              Pay via UPI App (GPay / PhonePe / Paytm) &nearr;
            </a>
          </div>
        </div>

        <!-- UTR & Screenshot Submission Form -->
        <form id="upiUtrForm" onsubmit="submitUpiUtr(event)" enctype="multipart/form-data" class="space-y-3 border-t border-slate-100 pt-4">
          <input type="hidden" id="utrOrderId" name="order_id" value="">
          <div id="utrFormErr" class="hidden rounded-xl bg-rose-50 border border-rose-200 px-3 py-2 text-rose-700 font-bold"></div>
          <div>
            <label class="block text-[11px] font-extrabold uppercase text-slate-700 mb-1">12-Digit UTR / UPI Reference Number *</label>
            <input type="text" id="utrInput" name="utr_number" required minlength="10" maxlength="30"
                   placeholder="e.g. 412345678901"
                   class="w-full rounded-xl border border-slate-300 px-3.5 py-2.5 font-mono text-sm font-bold uppercase outline-none focus:border-[#0A3D2E]">
          </div>
          <div>
            <label class="block text-[11px] font-bold uppercase text-slate-500 mb-1">Payment Screenshot (Optional • JPG/PNG/WEBP, Max 2MB)</label>
            <input type="file" id="utrProofInput" name="payment_proof" accept=".jpg,.jpeg,.png,.webp"
                   class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-[11px]">
          </div>
          <button type="submit" id="utrSubmitBtn"
                  class="w-full py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm shadow-sm transition">
            Submit UTR for Verification &rarr;
          </button>
        </form>
      </div>
    </div>
  </div>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>

  <?php if ($isRazorpayReady): ?>
    <script src="https://checkout.razorpay.com/v1/checkout.js"></script>
  <?php endif; ?>

  <script>
    const baseSubtotal = <?= json_encode(round($subtotal, 2)) ?>;
    const checkoutCsrf = <?= json_encode($csrfToken) ?>;
    const checkoutMode = <?= json_encode($isDirectMode ? 'direct' : 'cart') ?>;
    const directType = <?= json_encode($directType) ?>;
    const directId = <?= json_encode($directId) ?>;
    let currentSandboxPayload = null;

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

    const gstCfg = <?= json_encode([
      'enabled' => !empty($gwSettings['gst_enabled']),
      'rate' => (float) ($gwSettings['gst_rate'] ?? 18.0),
      'mode' => (string) ($gwSettings['gst_mode'] ?? 'exclusive'),
      'seller_state' => (string) ($gwSettings['seller_state'] ?? 'Uttar Pradesh'),
    ], JSON_UNESCAPED_UNICODE) ?>;
    let currentDiscountAmt = <?= json_encode($initialDiscount) ?>;
    let currentCouponCode = <?= json_encode((string) ($appliedCoupon['coupon_code'] ?? '')) ?>;
    const maxReferralDiscountAmt = <?= json_encode(isset($coRedeemablePts, $coPtVal) ? round($coRedeemablePts * $coPtVal, 2) : 0.0) ?>;

    function recalcGstPreview() {
      const buyerState = (document.getElementById('buyerStateSelect')?.value || gstCfg.seller_state).trim();
      const afterCoupon = Math.max(0, Number((baseSubtotal - currentDiscountAmt).toFixed(2)));
      const useRef = document.getElementById('useReferralPointsChk')?.checked;
      const refDisc = useRef ? Math.min(afterCoupon, maxReferralDiscountAmt) : 0;
      const netAfterDisc = Math.max(0, Number((afterCoupon - refDisc).toFixed(2)));
      let taxable = netAfterDisc;
      let gstTotal = 0;
      let finalAmt = netAfterDisc;

      if (gstCfg.enabled && gstCfg.rate > 0 && netAfterDisc > 0) {
        if (gstCfg.mode === 'inclusive') {
          finalAmt = netAfterDisc;
          taxable = Number((finalAmt / (1 + gstCfg.rate / 100)).toFixed(2));
          gstTotal = Number((finalAmt - taxable).toFixed(2));
        } else {
          taxable = netAfterDisc;
          gstTotal = Number((taxable * (gstCfg.rate / 100)).toFixed(2));
          finalAmt = Number((taxable + gstTotal).toFixed(2));
        }
      }

      const isIntra = buyerState.toLowerCase() === gstCfg.seller_state.toLowerCase();
      const cgst = isIntra ? Number((gstTotal / 2).toFixed(2)) : 0;
      const sgst = isIntra ? Number((gstTotal - cgst).toFixed(2)) : 0;
      const igst = isIntra ? 0 : gstTotal;

      const gstWrap = document.getElementById('sumGstWrap');
      if (gstWrap) gstWrap.classList.toggle('hidden', netAfterDisc <= 0);
      const tEl = document.getElementById('sumTaxable'); if (tEl) tEl.textContent = taxable.toFixed(2);
      const cEl = document.getElementById('sumCgst'); if (cEl) cEl.textContent = cgst.toFixed(2);
      const sEl = document.getElementById('sumSgst'); if (sEl) sEl.textContent = sgst.toFixed(2);
      const iEl = document.getElementById('sumIgst'); if (iEl) iEl.textContent = igst.toFixed(2);
      const intraRow = document.getElementById('sumIntraRow'); if (intraRow) intraRow.classList.toggle('hidden', !isIntra);
      const interRow = document.getElementById('sumInterRow'); if (interRow) interRow.classList.toggle('hidden', isIntra);

      updatePriceUI(finalAmt, currentDiscountAmt, currentCouponCode);
    }

    function updatePriceUI(finalAmt, discountAmt, couponCode) {
      currentDiscountAmt = Number(discountAmt || 0);
      currentCouponCode = couponCode || '';
      const fStr = Number(finalAmt).toFixed(2);
      const dStr = Number(discountAmt).toFixed(2);
      const hiddenCoupon = document.getElementById('hiddenCouponCode');
      if (hiddenCoupon) hiddenCoupon.value = couponCode || '';

      document.getElementById('sumTotal').textContent = fStr;
      if (Number(discountAmt) > 0) {
        document.getElementById('sumDisc').textContent = dStr;
        document.getElementById('sumDiscCode').textContent = couponCode ? `(${couponCode})` : '';
        document.getElementById('sumDiscRow').classList.remove('hidden');
      } else {
        document.getElementById('sumDiscRow').classList.add('hidden');
      }

      const gwWrap = document.getElementById('gatewaySelectionWrap');
      const payBtn = document.getElementById('payCtaBtn');
      if (gwWrap) gwWrap.classList.toggle('hidden', Number(finalAmt) <= 0);
      if (payBtn) {
        if (Number(finalAmt) <= 0) {
          payBtn.innerHTML = 'Claim Free Access &amp; Unlock Instantly &rarr;';
        } else {
          payBtn.innerHTML = `Proceed to Pay ₹<span id="btnPayAmount">${fStr}</span> &rarr;`;
        }
      }
    }

    async function applyCoupon() {
      const code = document.getElementById('couponCodeInput').value.trim();
      const ok = document.getElementById('couponOk');
      const okText = document.getElementById('couponOkText');
      const err = document.getElementById('couponErr');
      ok.classList.add('hidden'); err.classList.add('hidden');
      try {
        const res = await fetch('api/apply-coupon.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': checkoutCsrf },
          body: JSON.stringify({
            action: 'apply',
            code,
            checkout_mode: checkoutMode,
            direct_type: directType,
            direct_id: directId,
            buyer_state: document.getElementById('buyerStateSelect')?.value || gstCfg.seller_state,
            csrf_token: checkoutCsrf
          })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.error || 'Invalid coupon');
        currentDiscountAmt = Number(d.discount_amount || 0);
        currentCouponCode = d.coupon_code || '';
        recalcGstPreview();
        okText.textContent = `✓ ${d.message}`;
        ok.classList.remove('hidden');
      } catch (ex) {
        currentDiscountAmt = 0;
        currentCouponCode = '';
        recalcGstPreview();
        err.textContent = ex.message;
        err.classList.remove('hidden');
      }
    }

    async function removeCoupon() {
      const ok = document.getElementById('couponOk');
      const err = document.getElementById('couponErr');
      ok.classList.add('hidden'); err.classList.add('hidden');
      document.getElementById('couponCodeInput').value = '';
      try {
        const res = await fetch('api/apply-coupon.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': checkoutCsrf },
          body: JSON.stringify({
            action: 'remove',
            checkout_mode: checkoutMode,
            direct_type: directType,
            direct_id: directId,
            csrf_token: checkoutCsrf
          })
        });
        const d = await res.json();
        currentDiscountAmt = 0;
        currentCouponCode = '';
        recalcGstPreview();
      } catch {
        currentDiscountAmt = 0;
        currentCouponCode = '';
        recalcGstPreview();
      }
    }

    function showPaymentError(msg) {
      const banner = document.getElementById('paymentStatusBanner');
      if (!banner) return;
      banner.textContent = msg;
      banner.classList.remove('hidden');
    }

    function hidePaymentError() {
      const banner = document.getElementById('paymentStatusBanner');
      if (banner) banner.classList.add('hidden');
    }

    let isCheckoutSubmitting = false;
    document.getElementById('paymentForm')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      if (isCheckoutSubmitting) return;
      isCheckoutSubmitting = true;
      hidePaymentError();
      const payBtn = document.getElementById('payCtaBtn');
      const origHtml = payBtn.innerHTML;
      payBtn.disabled = true;
      payBtn.textContent = 'Creating Secure Order...';

      try {
        const selectedMode = document.querySelector('input[name="payment_mode"]:checked')?.value || 'upi_qr';
        const couponCode = document.getElementById('hiddenCouponCode')?.value || '';

        const res = await fetch('api/create-payment-order.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': checkoutCsrf },
          body: JSON.stringify({
            csrf_token: checkoutCsrf,
            checkout_mode: checkoutMode,
            direct_type: directType,
            direct_id: directId,
            coupon_code: couponCode,
            use_referral_points: document.getElementById('useReferralPointsChk')?.checked ? 1 : 0,
            payment_mode: selectedMode,
            buyer_state: document.getElementById('buyerStateSelect')?.value || gstCfg.seller_state,
            buyer_gstin: (document.getElementById('buyerGstinInput')?.value || '').trim().toUpperCase()
          })
        });
        const d = await res.json();
        if (!res.ok || !d.success) throw new Error(d.error || 'Could not initialize payment.');

        if (d.free_order && d.redirect_url) {
          window.location.href = d.redirect_url;
          return;
        }

        if (d.mode === 'razorpay' && typeof Razorpay !== 'undefined') {
          const rzp = new Razorpay({
            key: d.key_id,
            amount: d.amount_paise,
            currency: d.currency || 'INR',
            name: 'PYQLAB',
            description: 'Order ' + d.order_number,
            order_id: d.razorpay_order_id,
            prefill: d.prefill || {},
            theme: { color: '#0A3D2E' },
            handler: async function (response) {
              await verifyGatewayPayment({
                order_id: d.order_id,
                status: 'paid',
                razorpay_order_id: response.razorpay_order_id,
                razorpay_payment_id: response.razorpay_payment_id,
                razorpay_signature: response.razorpay_signature
              });
            },
            modal: {
              ondismiss: async function () {
                await verifyGatewayPayment({ order_id: d.order_id, status: 'cancelled' });
              }
            }
          });
          rzp.on('payment.failed', async function () {
            await verifyGatewayPayment({ order_id: d.order_id, status: 'failed' });
          });
          rzp.open();
          isCheckoutSubmitting = false;
          payBtn.disabled = false;
          payBtn.innerHTML = origHtml;
        } else if (d.mode === 'upi_qr') {
          openUpiQrModal(d);
          isCheckoutSubmitting = false;
          payBtn.disabled = false;
          payBtn.innerHTML = origHtml;
        } else {
          showPaymentError('Unsupported payment mode.');
          isCheckoutSubmitting = false;
          payBtn.disabled = false;
          payBtn.innerHTML = origHtml;
        }
      } catch (ex) {
        showPaymentError(ex.message);
        isCheckoutSubmitting = false;
        payBtn.disabled = false;
        payBtn.innerHTML = origHtml;
      }
    });

    function openUpiQrModal(d) {
      document.getElementById('upiOrderNum').textContent = d.order_number;
      document.getElementById('upiAmount').textContent = Number(d.final_amount).toFixed(2);
      document.getElementById('upiIdDisplay').textContent = d.upi_id;
      document.getElementById('upiDeepLink').href = d.upi_uri;
      document.getElementById('utrOrderId').value = String(d.order_id);
      document.getElementById('utrInput').value = '';
      document.getElementById('utrProofInput').value = '';
      document.getElementById('utrFormErr').classList.add('hidden');

      const box = document.getElementById('upiQrCanvas');
      if (box && window.QRCode) {
        box.innerHTML = '';
        new QRCode(box, { text: d.upi_uri, width: 160, height: 160, correctLevel: QRCode.CorrectLevel.M });
      }
      const modal = document.getElementById('upiQrModal');
      modal.classList.remove('hidden');
      modal.classList.add('flex');
    }

    function closeUpiQrModal() {
      const modal = document.getElementById('upiQrModal');
      modal.classList.add('hidden');
      modal.classList.remove('flex');
    }

    function copyUpiId() {
      const txt = document.getElementById('upiIdDisplay').textContent;
      if (navigator.clipboard) navigator.clipboard.writeText(txt);
    }

    async function submitUpiUtr(e) {
      e.preventDefault();
      const btn = document.getElementById('utrSubmitBtn');
      const errEl = document.getElementById('utrFormErr');
      errEl.classList.add('hidden');
      btn.disabled = true;
      btn.textContent = 'Submitting UTR...';
      try {
        const fd = new FormData(document.getElementById('upiUtrForm'));
        fd.append('csrf_token', checkoutCsrf);
        fd.append('checkout_mode', checkoutMode);
        const res = await fetch('api/submit-upi-utr.php', { method: 'POST', body: fd });
        const d = await res.json().catch(() => ({ success: false, error: 'Invalid server response' }));
        if (!res.ok || !d.success) {
          errEl.textContent = d.error || 'Could not submit UTR.';
          errEl.classList.remove('hidden');
          btn.disabled = false;
          btn.textContent = 'Submit UTR for Verification →';
          return;
        }
        window.location.href = d.redirect_url || ('order-success.php?order=' + encodeURIComponent(d.order_number));
      } catch (err) {
        errEl.textContent = 'Network error. Please try again.';
        errEl.classList.remove('hidden');
        btn.disabled = false;
        btn.textContent = 'Submit UTR for Verification →';
      }
    }

    async function verifyGatewayPayment(payload) {
      try {
        const res = await fetch('api/verify-payment.php', {
          method: 'POST',
          headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': checkoutCsrf },
          body: JSON.stringify({
            ...payload,
            csrf_token: checkoutCsrf,
            checkout_mode: checkoutMode
          })
        });
        const d = await res.json();
        if (d.success && d.redirect_url) {
          window.location.href = d.redirect_url;
          return;
        }
        showPaymentError(d.error || 'Payment verification failed. Please try again.');
      } catch (ex) {
        showPaymentError(ex.message || 'Verification error.');
      }
    }
  </script>
</body>
</html>
