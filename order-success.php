<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/payment_helpers.php';

ensurePaymentAndCouponSchema($pdo);

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    header('Location: login.php');
    exit;
}

$orderRef = trim((string) ($_GET['order'] ?? ''));
if ($orderRef !== '') {
    $stmt = $pdo->prepare(
        'SELECT * FROM orders WHERE (order_number = ? OR order_uid = ?) AND user_id = ? LIMIT 1'
    );
    $stmt->execute([$orderRef, $orderRef, $userId]);
} else {
    $stmt = $pdo->prepare(
        "SELECT * FROM orders WHERE user_id = ? AND (payment_status = 'paid' OR status = 'paid') ORDER BY id DESC LIMIT 1"
    );
    $stmt->execute([$userId]);
}
$order = $stmt->fetch();

if (!$order) {
    header('Location: student.php');
    exit;
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$itemsStmt->execute([(int) $order['id']]);
$items = $itemsStmt->fetchAll();

$uStmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$userId]);
$student = $uStmt->fetch() ?: ['full_name' => 'Student', 'email' => ''];

$orderNum = (string) ($order['order_number'] ?: $order['order_uid']);
$subtotal = (float) ($order['subtotal_amount'] ?: $order['subtotal']);
$discount = (float) ($order['discount_amount'] ?? 0);
$finalAmt = (float) ($order['final_amount'] ?? $order['total_amount']);
$paymentId = (string) ($order['utr_number'] ?: $order['gateway_payment_id'] ?: $order['gateway_txn_id'] ?: 'N/A');
$paidAt = !empty($order['paid_at']) ? (string) $order['paid_at'] : (string) $order['created_at'];
$pStat = (string) ($order['payment_status'] ?? $order['status']);
$isPaid = in_array($pStat, ['paid', 'success'], true);
$isPendingVer = ($pStat === 'pending_verification');
$isRejected = ($pStat === 'rejected');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Order Receipt <?= htmlspecialchars($orderNum, ENT_QUOTES, 'UTF-8') ?> — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
</head>
<body class="bg-slate-50 text-slate-900 min-h-screen flex flex-col font-['Plus_Jakarta_Sans',sans-serif] antialiased">
  <header class="bg-white border-b border-slate-200 print:hidden">
    <div class="max-w-4xl mx-auto px-4 sm:px-6 h-16 flex items-center justify-between">
      <a href="index.php" class="flex items-center gap-2">
        <img src="assets/images/pyqlab-logo.png" alt="PYQLAB" class="h-9 w-auto">
      </a>
      <a href="student.php" class="text-xs font-extrabold text-[#0A3D2E] hover:underline">Student Portal &rarr;</a>
    </div>
  </header>

  <main class="max-w-3xl w-full mx-auto px-4 sm:px-6 py-10 flex-1">
    <div class="bg-white rounded-3xl border border-slate-200 shadow-sm overflow-hidden">
      <!-- Top Banner -->
      <div class="p-6 sm:p-8 <?= $isPaid ? 'bg-gradient-to-r from-[#0A3D2E] to-emerald-800' : ($isPendingVer ? 'bg-gradient-to-r from-amber-600 to-orange-600' : 'bg-rose-700') ?> text-white flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-4">
          <div class="w-12 h-12 rounded-2xl bg-white/15 flex items-center justify-center text-2xl font-black">
            <?= $isPaid ? '✓' : ($isPendingVer ? '⏳' : '✕') ?>
          </div>
          <div>
            <div class="text-xs font-bold uppercase tracking-wider text-white/90">
              <?= $isPaid ? 'Payment Verified & Unlocked' : ($isPendingVer ? 'Payment Submitted — Under Verification' : 'Payment Rejected') ?>
            </div>
            <h1 class="text-xl sm:text-2xl font-extrabold mt-0.5">
              <?php if ($isPaid): ?>
                Thank you! Your courses are now active.
              <?php elseif ($isPendingVer): ?>
                UTR Submitted! Waiting for Admin Verification.
              <?php else: ?>
                Verification Failed: <?= htmlspecialchars((string) ($order['rejection_reason'] ?: 'Invalid UTR or payment not received.'), ENT_QUOTES, 'UTF-8') ?>
              <?php endif; ?>
            </h1>
          </div>
        </div>
        <div class="text-left sm:text-right text-xs">
          <div class="text-emerald-200">Order Number</div>
          <div class="font-mono font-extrabold text-sm"><?= htmlspecialchars($orderNum, ENT_QUOTES, 'UTF-8') ?></div>
        </div>
      </div>

      <div class="p-6 sm:p-8 space-y-6 text-xs">
        <!-- Metadata Grid -->
        <div class="grid sm:grid-cols-3 gap-3">
          <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-400">Student</div>
            <div class="font-extrabold text-slate-900 mt-0.5"><?= htmlspecialchars((string) $student['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
            <div class="text-slate-500 truncate"><?= htmlspecialchars((string) $student['email'], ENT_QUOTES, 'UTF-8') ?></div>
          </div>
          <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-400">Payment Reference</div>
            <div class="font-mono font-bold text-slate-900 mt-0.5 truncate"><?= htmlspecialchars($paymentId, ENT_QUOTES, 'UTF-8') ?></div>
            <div class="text-slate-500"><?= htmlspecialchars((string) ($order['payment_method'] ?? 'Online'), ENT_QUOTES, 'UTF-8') ?></div>
          </div>
          <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
            <div class="text-[10px] font-bold uppercase text-slate-400">Submitted On</div>
            <div class="font-extrabold text-slate-900 mt-0.5"><?= date('d M Y, h:i A', strtotime($paidAt)) ?></div>
            <div class="font-bold <?= $isPaid ? 'text-emerald-700' : ($isPendingVer ? 'text-amber-700' : 'text-rose-600') ?>">
              <?= $isPaid ? 'Unlocked in My Subscribed Papers' : ($isPendingVer ? 'Unlocks immediately after Admin approval' : 'Not Unlocked') ?>
            </div>
          </div>
        </div>

        <!-- Unlocked Items -->
        <div>
          <h2 class="text-sm font-extrabold text-slate-900 mb-3">Unlocked Courses &amp; Passes</h2>
          <div class="divide-y divide-slate-100 rounded-2xl border border-slate-200 overflow-hidden">
            <?php foreach ($items as $it): ?>
              <div class="p-4 flex items-center justify-between gap-4 bg-white">
                <div>
                  <span class="inline-block rounded-full px-2 py-0.5 text-[10px] font-extrabold uppercase <?= $it['item_type'] === 'pass' ? 'bg-amber-100 text-amber-800' : 'bg-emerald-100 text-emerald-800' ?>">
                    <?= $it['item_type'] === 'pass' ? 'PYQLAB Pass' : 'Sub-Exam Course' ?>
                  </span>
                  <div class="font-extrabold text-sm text-slate-900 mt-1"><?= htmlspecialchars((string) $it['item_title'], ENT_QUOTES, 'UTF-8') ?></div>
                </div>
                <div class="font-extrabold text-sm text-slate-900">₹<?= number_format((float) $it['unit_price'], 2) ?></div>
              </div>
            <?php endforeach; ?>
          </div>
        </div>

        <!-- Price Breakdown -->
        <div class="rounded-2xl bg-slate-50 border border-slate-200 p-4 space-y-2">
          <div class="flex justify-between text-slate-600">
            <span>Subtotal</span>
            <span class="font-bold text-slate-900">₹<?= number_format($subtotal, 2) ?></span>
          </div>
          <?php if ($discount > 0): ?>
            <div class="flex justify-between text-emerald-700 font-bold">
              <span>Coupon Discount <?= !empty($order['coupon_code']) ? '(' . htmlspecialchars((string) $order['coupon_code'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></span>
              <span>- ₹<?= number_format($discount, 2) ?></span>
            </div>
          <?php endif; ?>
          <div class="flex justify-between items-center text-base font-black text-slate-900 pt-2 border-t border-slate-200">
            <span>Total Paid</span>
            <span class="text-xl text-[#0A3D2E]">₹<?= number_format($finalAmt, 2) ?></span>
          </div>
        </div>

        <!-- Action Buttons -->
        <div class="flex flex-wrap items-center justify-between gap-3 pt-2 print:hidden">
          <button type="button" onclick="window.print()" class="rounded-xl border border-slate-300 bg-white hover:bg-slate-50 px-4 py-2.5 font-bold text-slate-700 transition">
            Print Receipt
          </button>
          <a href="subscribed-papers.php?payment=success" class="rounded-xl bg-[#F97316] hover:bg-orange-600 px-6 py-3 text-sm font-extrabold text-white shadow-md transition">
            Go to Your Subscribed Papers (student.php) &rarr;
          </a>
        </div>
      </div>
    </div>
  </main>
</body>
</html>
