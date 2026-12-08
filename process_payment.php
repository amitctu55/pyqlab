<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['user_id'])) {
    header('Location: checkout.php');
    exit;
}

$userId = (int) $_SESSION['user_id'];
$student = $_SESSION['student'] ?? null;
if (!$student) {
    $uStmt = $pdo->prepare('SELECT id, full_name, email, phone FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $student = $uStmt->fetch();
}
if (!$student) {
    header('Location: login.php');
    exit;
}

$sessionId = session_id();
$cart = $_SESSION['cart'] ?? [];
if (empty($cart)) {
    header('Location: cart.php');
    exit;
}

// Re-verify items strictly from MySQL
$items = [];
$subtotal = 0.0;
foreach ($cart as $it) {
    $type = ($it['item_type'] ?? '') === 'pass' ? 'pass' : 'course';
    $id = (int) ($it['item_id'] ?? 0);
    if ($type === 'course') {
        $q = $pdo->prepare('SELECT id, title, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!$r) continue;
        $items[] = ['item_type' => 'course', 'item_id' => (int) $r['id'], 'item_title' => $r['title'], 'unit_price' => (float) $r['price_inr'], 'duration_days' => 365];
        $subtotal += (float) $r['price_inr'];
    } else {
        $q = $pdo->prepare('SELECT id, name, price_inr, duration_days FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$id]);
        $r = $q->fetch();
        if (!$r) continue;
        $items[] = ['item_type' => 'pass', 'item_id' => (int) $r['id'], 'item_title' => $r['name'], 'unit_price' => (float) $r['price_inr'], 'duration_days' => (int) $r['duration_days']];
        $subtotal += (float) $r['price_inr'];
    }
}

if (empty($items)) {
    header('Location: cart.php');
    exit;
}

// Server-side coupon validation
$couponCode = strtoupper(trim((string) ($_POST['coupon_code'] ?? ($_SESSION['checkout_coupon'] ?? ''))));
$discount = 0.0;
if ($couponCode !== '') {
    $cStmt = $pdo->prepare('SELECT * FROM discount_coupons WHERE code = ? AND is_active = 1 LIMIT 1');
    $cStmt->execute([$couponCode]);
    $c = $cStmt->fetch();
    if ($c && (empty($c['expiry_date']) || strtotime((string) $c['expiry_date']) >= strtotime(date('Y-m-d')))
        && (int) $c['used_count'] < (int) $c['usage_limit']
        && $subtotal >= (float) $c['min_order_amount']) {
        if ($c['discount_type'] === 'percentage') {
            $discount = round($subtotal * ((float) $c['discount_value'] / 100), 2);
            if (!empty($c['max_discount']) && (float) $c['max_discount'] > 0) {
                $discount = min($discount, (float) $c['max_discount']);
            }
        } else {
            $discount = round((float) $c['discount_value'], 2);
        }
        $discount = min($discount, $subtotal);
    } else {
        $couponCode = '';
    }
}

$totalAmount = max(0.0, round($subtotal - $discount, 2));
$simStatus = $_POST['simulate_status'] ?? 'success';
$method = trim((string) ($_POST['payment_method'] ?? 'Razorpay Test / UPI'));
$orderUid = 'PYQ-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));

if ($simStatus === 'failed') {
    $pdo->prepare('INSERT INTO orders (order_uid, user_id, subtotal, coupon_code, discount_amount, total_amount, payment_method, status) VALUES (?, ?, ?, ?, ?, ?, ?, "failed")')
        ->execute([$orderUid, $userId, $subtotal, $couponCode ?: null, $discount, $totalAmount, $method]);
    $failed = true;
} else {
    $failed = false;
    $txnId = 'TXN-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));

    $pdo->beginTransaction();
    try {
        $oIns = $pdo->prepare(
            'INSERT INTO orders (order_uid, user_id, subtotal, coupon_code, discount_amount, total_amount, payment_method, gateway_txn_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, "paid")'
        );
        $oIns->execute([$orderUid, $userId, $subtotal, $couponCode ?: null, $discount, $totalAmount, $method, $txnId]);
        $orderId = (int) $pdo->lastInsertId();

        $oiIns = $pdo->prepare('INSERT INTO order_items (order_id, item_type, item_id, item_title, unit_price) VALUES (?, ?, ?, ?, ?)');
        $subIns = $pdo->prepare('INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status) VALUES (?, ?, ?, ?, ?, ?, "active")');
        $legSub = $pdo->prepare('INSERT INTO subscriptions (user_id, plan_id, coupon_code, amount_paid, status, expires_at) VALUES (?, ?, ?, ?, "active", ?)');

        foreach ($items as $it) {
            $oiIns->execute([$orderId, $it['item_type'], $it['item_id'], $it['item_title'], $it['unit_price']]);
            $validUntil = date('Y-m-d H:i:s', strtotime('+' . max(1, $it['duration_days']) . ' days'));
            $subType = $it['item_type'] === 'pass' ? 'pass_plan' : 'sub_course';
            $subIns->execute([$userId, $orderId, $subType, (string) $it['item_id'], $it['item_title'], $validUntil]);
            if ($it['item_type'] === 'pass') {
                $legSub->execute([$userId, $it['item_id'], $couponCode ?: null, $it['unit_price'], $validUntil]);
            }
        }

        // Sync to payment_orders for admin Transactions visibility
        $first = $items[0];
        $summaryTitle = count($items) === 1 ? $first['item_title'] : $first['item_title'] . ' +' . (count($items) - 1) . ' more';
        $pdo->prepare(
            'INSERT INTO payment_orders (order_uid, user_id, student_id, student_name, student_email, student_phone, item_type, item_id, item_title, items_json, subtotal, coupon_code, discount_amount, amount_inr, final_amount, payment_method, gateway_txn_id, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "success")'
        )->execute([
            $orderUid, $userId, $userId, $student['full_name'], $student['email'], $student['phone'] ?? '',
            $first['item_type'] === 'pass' ? 'pass' : 'sub_course', (string) $first['item_id'], mb_substr($summaryTitle, 0, 195),
            json_encode($items, JSON_UNESCAPED_UNICODE), $subtotal, $couponCode ?: null, $discount, $totalAmount, $totalAmount, $method, $txnId
        ]);

        if ($couponCode !== '') {
            $pdo->prepare('UPDATE discount_coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$couponCode]);
            $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$couponCode]);
        }

        $pdo->prepare('DELETE FROM cart WHERE session_id = ?')->execute([$sessionId]);
        $pdo->commit();
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    unset($_SESSION['cart'], $_SESSION['checkout_coupon']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title><?= $failed ? 'Payment Failed' : 'Payment Confirmed' ?> — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
</head>
<body class="bg-[#F8FAFC] text-[#064E3B] min-h-screen flex items-center justify-center p-4 font-sans">
  <div class="bg-white rounded-2xl max-w-md w-full shadow-xl border <?= $failed ? 'border-red-200' : 'border-emerald-200' ?> overflow-hidden">
    <?php if ($failed): ?>
      <div class="px-6 py-6 bg-red-600 text-white text-center">
        <div class="text-3xl font-black mb-1">✕</div>
        <h1 class="text-xl font-extrabold">Payment Failed</h1>
        <p class="text-xs text-red-100 mt-1">Order <?= htmlspecialchars($orderUid, ENT_QUOTES, 'UTF-8') ?> was not completed.</p>
      </div>
      <div class="p-6 text-center space-y-4 text-xs">
        <p class="text-slate-600">Your cart items are still saved. You can retry checkout anytime.</p>
        <a href="checkout.php" class="block w-full py-3 rounded-xl bg-[#F97316] text-white font-extrabold">Retry Payment →</a>
      </div>
    <?php else: ?>
      <div class="px-6 py-6 bg-[#064E3B] text-white text-center">
        <div class="w-12 h-12 rounded-full bg-emerald-500/25 border border-emerald-300/40 flex items-center justify-center mx-auto mb-2 text-2xl">✓</div>
        <h1 class="text-xl font-extrabold">Payment Confirmed!</h1>
        <p class="text-xs text-emerald-100/85">Your courses &amp; passes are unlocked immediately.</p>
      </div>
      <div class="p-6 space-y-4 text-xs">
        <div class="bg-[#F8FAFC] border border-slate-200 rounded-xl p-4 space-y-2">
          <div class="flex justify-between"><span>Order ID</span><strong><?= htmlspecialchars($orderUid, ENT_QUOTES, 'UTF-8') ?></strong></div>
          <div class="flex justify-between"><span>Transaction ID</span><strong><?= htmlspecialchars($txnId, ENT_QUOTES, 'UTF-8') ?></strong></div>
          <div class="flex justify-between"><span>Student</span><strong><?= htmlspecialchars($student['full_name'], ENT_QUOTES, 'UTF-8') ?></strong></div>
          <div class="border-t border-slate-200 pt-2 space-y-1">
            <?php foreach ($items as $it): ?>
              <div class="flex justify-between"><span><?= htmlspecialchars($it['item_title'], ENT_QUOTES, 'UTF-8') ?></span><span>₹<?= number_format($it['unit_price'], 0) ?></span></div>
            <?php endforeach; ?>
          </div>
          <?php if ($discount > 0): ?>
            <div class="flex justify-between text-emerald-700 font-bold"><span>Coupon (<?= htmlspecialchars($couponCode, ENT_QUOTES, 'UTF-8') ?>)</span><span>- ₹<?= number_format($discount, 0) ?></span></div>
          <?php endif; ?>
          <div class="flex justify-between text-sm font-black border-t border-slate-200 pt-2"><span>Total Paid</span><span>₹<?= number_format($totalAmount, 0) ?></span></div>
        </div>
        <div class="grid grid-cols-2 gap-2.5 print:hidden">
          <button type="button" onclick="window.print()" class="py-2.5 rounded-xl border border-slate-300 font-bold hover:bg-slate-50">Print Receipt</button>
          <a href="student.php" class="py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold text-center">Go to Dashboard →</a>
        </div>
      </div>
    <?php endif; ?>
  </div>
</body>
</html>
