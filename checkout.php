<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

$sessionId = session_id();

// Hydrate cart if needed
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

$items = $_SESSION['cart'] ?? [];
if (empty($items)) {
    header('Location: cart.php');
    exit;
}

// Re-price strictly from MySQL
$verifiedItems = [];
$subtotal = 0.0;
foreach ($items as $k => $it) {
    $type = $it['item_type'] === 'pass' ? 'pass' : 'course';
    $id = (int) $it['item_id'];
    if ($type === 'course') {
        $q = $pdo->prepare('SELECT title, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!$row) continue;
        $title = (string) $row['title'];
        $price = (float) $row['price_inr'];
    } else {
        $q = $pdo->prepare('SELECT name, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $row = $q->fetch();
        if (!$row) continue;
        $title = (string) $row['name'];
        $price = (float) $row['price_inr'];
    }
    $verifiedItems[$k] = [
        'item_type' => $type,
        'item_id' => $id,
        'item_title' => $title,
        'unit_price' => $price,
    ];
    $subtotal += $price;
}
$_SESSION['cart'] = $verifiedItems;

$student = $_SESSION['student'] ?? null;
if (!$student && !empty($_SESSION['user_id'])) {
    $uStmt = $pdo->prepare('SELECT u.id, u.full_name, u.email, u.phone, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
    $uStmt->execute([(int) $_SESSION['user_id']]);
    $student = $uStmt->fetch() ?: null;
    if ($student) {
        $_SESSION['student'] = $student;
    }
}

// Razorpay settings
$cms = [];
foreach ($pdo->query("SELECT setting_key, setting_value FROM cms_settings WHERE setting_key IN ('razorpay_key_id','razorpay_mode')")->fetchAll() as $r) {
    $cms[$r['setting_key']] = $r['setting_value'];
}
$rzpMode = $cms['razorpay_mode'] ?? 'test';
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Checkout — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <script>tailwind.config = { theme: { extend: { colors: { navy: '#064E3B', cyanbrand: '#F97316' } } } };</script>
</head>
<body class="bg-[#F8FAFC] text-navy min-h-screen flex flex-col font-sans">
  <header class="bg-white border-b border-emerald-100 sticky top-0 z-30 shadow-xs">
    <div class="max-w-5xl mx-auto px-4 h-16 flex items-center justify-between">
      <a href="index.php"><img src="assets/images/pyqlab-logo.png" alt="PYQLAB" class="h-10 w-auto"></a>
      <a href="cart.php" class="text-xs font-bold text-navy hover:underline">← Back to Cart</a>
    </div>
  </header>

  <main class="max-w-5xl w-full mx-auto px-4 py-8 flex-1 grid lg:grid-cols-12 gap-6 items-start">
    <!-- Left: Auth Gate OR Payment Action -->
    <div class="lg:col-span-7 space-y-5">
      <?php if (!$student): ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm">
          <h1 class="text-xl font-extrabold text-navy mb-1">Sign In to Complete Checkout</h1>
          <p class="text-xs text-slate-500 mb-4">Your cart (<?= count($verifiedItems) ?> items, ₹<?= number_format($subtotal, 0) ?>) is saved and will resume right here.</p>

          <div class="grid grid-cols-2 bg-slate-100 p-1 rounded-xl mb-4 text-xs font-bold">
            <button type="button" id="coTabLogin" onclick="switchCoAuth('login')" class="py-2 rounded-lg bg-white text-navy shadow-sm">Student Login</button>
            <button type="button" id="coTabReg" onclick="switchCoAuth('reg')" class="py-2 rounded-lg text-slate-500">Quick Sign Up</button>
          </div>
          <div id="coAuthErr" class="hidden mb-3 p-2.5 rounded-lg bg-red-50 border border-red-200 text-red-700 text-xs font-semibold"></div>

          <form id="coLoginForm" class="space-y-3 text-sm">
            <input id="coLId" required placeholder="Email or Mobile (e.g. student@pyqlab.in)" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5">
            <input id="coLPass" type="password" required placeholder="Password" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5">
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold">Login &amp; Continue →</button>
          </form>

          <form id="coRegForm" class="hidden space-y-3 text-sm">
            <input id="coRName" required placeholder="Full Name" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5">
            <div class="grid grid-cols-2 gap-2.5">
              <input id="coREmail" type="email" required placeholder="Email" class="border border-slate-300 rounded-lg px-3 py-2.5">
              <input id="coRPhone" required placeholder="10-digit Mobile" class="border border-slate-300 rounded-lg px-3 py-2.5">
            </div>
            <input id="coRPass" type="password" required minlength="6" placeholder="Password (min 6 chars)" class="w-full border border-slate-300 rounded-lg px-3.5 py-2.5">
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold">Create Account &amp; Continue →</button>
          </form>
        </div>
      <?php else: ?>
        <div class="bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-5">
          <div class="flex items-center justify-between border-b border-slate-100 pb-4">
            <div>
              <span class="text-[11px] font-bold uppercase text-emerald-700">Step 2 of 2 • Payment</span>
              <h1 class="text-xl font-extrabold text-navy">Complete Your Enrollment</h1>
            </div>
            <span class="px-2.5 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] font-extrabold uppercase">
              Razorpay <?= htmlspecialchars($rzpMode, ENT_QUOTES, 'UTF-8') ?> Mode
            </span>
          </div>

          <div class="p-3.5 rounded-xl bg-emerald-50 border border-emerald-200 text-xs flex items-center justify-between">
            <div>
              <div class="font-extrabold text-navy"><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-slate-600"><?= htmlspecialchars($student['email'], ENT_QUOTES, 'UTF-8') ?></div>
            </div>
            <span class="px-2 py-0.5 rounded bg-emerald-600 text-white font-bold text-[10px]">Verified Account</span>
          </div>

          <!-- Coupon Box -->
          <div class="p-4 rounded-xl bg-slate-50 border border-slate-200 space-y-2">
            <label class="block text-xs font-extrabold text-navy">Apply Discount Coupon</label>
            <div class="flex gap-2">
              <input id="couponCodeInput" type="text" placeholder="e.g. PYQ20, UGC50, FLAT20" class="flex-1 border border-slate-300 rounded-lg px-3 py-2 text-xs uppercase font-bold">
              <button type="button" onclick="applyCoupon()" class="px-4 py-2 rounded-lg bg-navy text-white text-xs font-bold">Apply</button>
            </div>
            <div id="couponOk" class="hidden text-xs font-bold text-emerald-700"></div>
            <div id="couponErr" class="hidden text-xs font-semibold text-red-600"></div>
          </div>

          <!-- Payment Form to process_payment.php -->
          <form action="process_payment.php" method="POST" class="space-y-3">
            <input type="hidden" name="coupon_code" id="hiddenCouponCode" value="">
            <input type="hidden" name="payment_method" value="Razorpay Test / UPI">
            <button type="submit" name="simulate_status" value="success"
              class="w-full py-3 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-sm shadow-md transition">
              Simulate Successful Payment &amp; Unlock Now →
            </button>
            <button type="submit" name="simulate_status" value="failed"
              class="w-full py-2.5 rounded-xl border border-red-200 bg-red-50 hover:bg-red-100 text-red-700 font-bold text-xs transition">
              Simulate Failed Payment (Test Error Flow)
            </button>
          </form>
        </div>
      <?php endif; ?>
    </div>

    <!-- Right: Order Summary -->
    <div class="lg:col-span-5 bg-white rounded-2xl border border-slate-200 p-6 shadow-sm space-y-4">
      <h2 class="text-base font-extrabold text-navy border-b border-slate-100 pb-3">Order Summary</h2>
      <div class="space-y-2.5">
        <?php foreach ($verifiedItems as $it): ?>
          <div class="flex items-center justify-between text-xs p-2.5 rounded-lg bg-slate-50 border border-slate-100">
            <div>
              <div class="font-bold text-navy"><?= htmlspecialchars($it['item_title'], ENT_QUOTES, 'UTF-8') ?></div>
              <div class="text-[11px] text-slate-500"><?= $it['item_type'] === 'pass' ? 'All-Access Pass' : '2011–2026 Sub-Course' ?></div>
            </div>
            <span class="font-extrabold text-navy">₹<?= number_format($it['unit_price'], 0) ?></span>
          </div>
        <?php endforeach; ?>
      </div>
      <div class="border-t border-slate-200 pt-3 space-y-1.5 text-xs">
        <div class="flex justify-between text-slate-600"><span>Subtotal</span><span class="font-bold">₹<span id="sumSubtotal"><?= number_format($subtotal, 0, '.', '') ?></span></span></div>
        <div id="sumDiscRow" class="hidden flex justify-between text-emerald-700 font-bold"><span>Coupon Discount</span><span>- ₹<span id="sumDisc">0</span></span></div>
        <div class="flex justify-between text-base font-black text-navy pt-2 border-t border-slate-100">
          <span>Total Payable</span>
          <span>₹<span id="sumTotal"><?= number_format($subtotal, 0, '.', '') ?></span></span>
        </div>
      </div>
    </div>
  </main>

  <script>
    const baseSubtotal = <?= json_encode(round($subtotal, 2)) ?>;

    function switchCoAuth(tab) {
      const isL = tab === 'login';
      document.getElementById('coLoginForm').classList.toggle('hidden', !isL);
      document.getElementById('coRegForm').classList.toggle('hidden', isL);
      document.getElementById('coTabLogin').className = isL ? 'py-2 rounded-lg bg-white text-navy shadow-sm' : 'py-2 rounded-lg text-slate-500';
      document.getElementById('coTabReg').className = !isL ? 'py-2 rounded-lg bg-white text-navy shadow-sm' : 'py-2 rounded-lg text-slate-500';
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
        document.getElementById('hiddenCouponCode').value = d.coupon_code;
        document.getElementById('sumDisc').textContent = Number(d.discount_amount).toFixed(0);
        document.getElementById('sumDiscRow').classList.remove('hidden');
        document.getElementById('sumTotal').textContent = Number(d.final_amount).toFixed(0);
        ok.textContent = `✓ ${d.message}`;
        ok.classList.remove('hidden');
      } catch (ex) {
        document.getElementById('hiddenCouponCode').value = '';
        document.getElementById('sumDiscRow').classList.add('hidden');
        document.getElementById('sumTotal').textContent = baseSubtotal.toFixed(0);
        err.textContent = ex.message;
        err.classList.remove('hidden');
      }
    }
  </script>
</body>
</html>
