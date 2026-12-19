<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/payment_helpers.php';
pyqlab_start_session();

$orderId = (int) ($_GET['order_id'] ?? 0);
$orderNumberParam = trim((string) ($_GET['order'] ?? ''));

if ($orderId <= 0 && $orderNumberParam === '') {
    http_response_code(400);
    exit('Invalid invoice request.');
}

// Strict access control: either Admin/Staff (with analytics.view or rbac.view) OR the Student who owns the order
$isStaff = false;
$staffId = !empty($_SESSION['staff_id']) ? (int) $_SESSION['staff_id'] : 0;
if ($staffId > 0) {
    $stStmt = $pdo->prepare(
        'SELECT u.id, u.status, r.slug AS role_slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1'
    );
    $stStmt->execute([$staffId]);
    $stRow = $stStmt->fetch();
    if ($stRow && $stRow['status'] === 'active' && $stRow['role_slug'] !== 'student') {
        $isStaff = true;
    }
}

$studentId = !empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : (!empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0);
if (!$isStaff && $studentId <= 0) {
    header('Location: login.php');
    exit;
}

if ($orderId > 0) {
    $oStmt = $pdo->prepare(
        'SELECT o.*, u.full_name AS buyer_name, u.email AS buyer_email, u.phone AS buyer_phone
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         WHERE o.id = ? LIMIT 1'
    );
    $oStmt->execute([$orderId]);
} else {
    $oStmt = $pdo->prepare(
        'SELECT o.*, u.full_name AS buyer_name, u.email AS buyer_email, u.phone AS buyer_phone
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         WHERE o.order_number = ? OR o.order_uid = ? LIMIT 1'
    );
    $oStmt->execute([$orderNumberParam, $orderNumberParam]);
}
$order = $oStmt->fetch();

if (!$order) {
    http_response_code(404);
    exit('Invoice not found.');
}

if (!$isStaff && (int) $order['user_id'] !== $studentId) {
    http_response_code(403);
    exit('Access denied: You can only view your own invoices.');
}

$payStatus = strtolower((string) ($order['payment_status'] ?? $order['status'] ?? ''));
if (!in_array($payStatus, ['paid', 'success'], true)) {
    http_response_code(403);
    exit('Tax Invoice is only generated after payment is approved.');
}

$itemsStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ? ORDER BY id ASC');
$itemsStmt->execute([(int) $order['id']]);
$items = $itemsStmt->fetchAll();

$settings = getPaymentSettings($pdo, false);
$statesList = getIndianStatesList();

$invoiceNo = (string) ($order['invoice_number'] ?: ('INV-' . ($order['order_number'] ?: $order['order_uid'])));
$orderNo = (string) ($order['order_number'] ?: $order['order_uid']);
$invDate = date('d M Y, h:i A', strtotime((string) ($order['paid_at'] ?: $order['created_at'])));
$sacCode = (string) ($settings['sac_code'] ?? '999293');

$subtotal = (float) ($order['subtotal_amount'] ?? $order['subtotal'] ?? 0);
$discount = (float) ($order['discount_amount'] ?? 0);
$taxable = (float) ($order['taxable_amount'] ?? 0);
$gstRate = (float) ($order['gst_rate'] ?? 0);
$cgst = (float) ($order['cgst_amount'] ?? 0);
$sgst = (float) ($order['sgst_amount'] ?? 0);
$igst = (float) ($order['igst_amount'] ?? 0);
$gstTotal = (float) ($order['gst_total'] ?? ($cgst + $sgst + $igst));
$grandTotal = (float) ($order['final_amount'] ?? $order['total_amount'] ?? 0);
if ($taxable <= 0 && $grandTotal > 0) {
    $taxable = round($grandTotal - $gstTotal, 2);
}

$sellerState = (string) ($settings['seller_state'] ?? 'Uttar Pradesh');
$sellerStateCode = (string) ($settings['seller_state_code'] ?? ($statesList[$sellerState] ?? '09'));
$buyerState = (string) ($order['buyer_state'] ?: $sellerState);
$buyerStateCode = (string) ($statesList[$buyerState] ?? $sellerStateCode);

function inrAmountInWords(float $amount): string
{
    $amount = round(max(0, $amount), 2);
    $rupees = (int) floor($amount);
    $paise = (int) round(($amount - $rupees) * 100);

    $ones = [
        0 => '', 1 => 'One', 2 => 'Two', 3 => 'Three', 4 => 'Four', 5 => 'Five',
        6 => 'Six', 7 => 'Seven', 8 => 'Eight', 9 => 'Nine', 10 => 'Ten',
        11 => 'Eleven', 12 => 'Twelve', 13 => 'Thirteen', 14 => 'Fourteen', 15 => 'Fifteen',
        16 => 'Sixteen', 17 => 'Seventeen', 18 => 'Eighteen', 19 => 'Nineteen',
    ];
    $tens = [2 => 'Twenty', 3 => 'Thirty', 4 => 'Forty', 5 => 'Fifty', 6 => 'Sixty', 7 => 'Seventy', 8 => 'Eighty', 9 => 'Ninety'];

    $twoDigits = static function (int $n) use ($ones, $tens): string {
        if ($n < 20) return $ones[$n];
        return trim($tens[(int) floor($n / 10)] . ' ' . $ones[$n % 10]);
    };

    if ($rupees === 0) {
        $words = 'Zero';
    } else {
        $parts = [];
        $crore = (int) floor($rupees / 10000000);
        $rupees %= 10000000;
        $lakh = (int) floor($rupees / 100000);
        $rupees %= 100000;
        $thousand = (int) floor($rupees / 1000);
        $rupees %= 1000;
        $hundred = (int) floor($rupees / 100);
        $rem = $rupees % 100;

        if ($crore > 0) $parts[] = $twoDigits($crore) . ' Crore';
        if ($lakh > 0) $parts[] = $twoDigits($lakh) . ' Lakh';
        if ($thousand > 0) $parts[] = $twoDigits($thousand) . ' Thousand';
        if ($hundred > 0) $parts[] = $ones[$hundred] . ' Hundred';
        if ($rem > 0) $parts[] = $twoDigits($rem);
        $words = implode(' ', $parts);
    }

    $res = 'Rupees ' . $words;
    if ($paise > 0) {
        $res .= ' and ' . $twoDigits($paise) . ' Paise';
    }
    return $res . ' Only';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tax Invoice <?= htmlspecialchars($invoiceNo, ENT_QUOTES, 'UTF-8') ?> — PYQLAB</title>
  <script src="https://cdn.tailwindcss.com"></script>
  <style>
    @media print {
      body { background: #fff !important; }
      .no-print { display: none !important; }
      .invoice-sheet { box-shadow: none !important; border: 1px solid #cbd5e1 !important; margin: 0 !important; max-width: 100% !important; }
    }
  </style>
</head>
<body class="bg-slate-100 text-slate-900 py-8 px-4 font-sans antialiased">

  <div class="no-print max-w-3xl mx-auto mb-4 flex items-center justify-between gap-3">
    <a href="<?= $isStaff ? 'admin/payments-transactions.php' : 'cart.php' ?>"
       class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">
      &larr; Back
    </a>
    <button type="button" onclick="window.print()"
            class="px-5 py-2.5 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white text-xs font-extrabold shadow">
      🖨 Print / Save as PDF
    </button>
  </div>

  <div class="invoice-sheet max-w-3xl mx-auto bg-white rounded-2xl border border-slate-200 shadow-lg p-6 sm:p-10 space-y-6 text-xs">
    <!-- Top Header -->
    <div class="flex flex-wrap items-start justify-between gap-4 border-b-2 border-[#0A3D2E] pb-5">
      <div>
        <div class="text-xl font-black text-[#0A3D2E] tracking-tight"><?= htmlspecialchars((string) $settings['seller_legal_name'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php if (!empty($settings['seller_address'])): ?>
          <div class="text-slate-600 mt-1 max-w-sm leading-relaxed"><?= nl2br(htmlspecialchars((string) $settings['seller_address'], ENT_QUOTES, 'UTF-8')) ?></div>
        <?php endif; ?>
        <div class="mt-1.5 text-slate-700 font-semibold">
          State: <?= htmlspecialchars($sellerState, ENT_QUOTES, 'UTF-8') ?> (Code: <?= htmlspecialchars($sellerStateCode, ENT_QUOTES, 'UTF-8') ?>)
          <?php if (!empty($settings['seller_gstin'])): ?>
            &bull; GSTIN: <span class="font-mono font-extrabold"><?= htmlspecialchars((string) $settings['seller_gstin'], ENT_QUOTES, 'UTF-8') ?></span>
          <?php endif; ?>
        </div>
      </div>

      <div class="text-left sm:text-right space-y-1">
        <div class="inline-block px-3 py-1 rounded-lg bg-[#0A3D2E] text-white font-black tracking-wider uppercase text-xs">TAX INVOICE</div>
        <div class="font-mono font-extrabold text-slate-900 text-sm pt-1">Invoice #: <?= htmlspecialchars($invoiceNo, ENT_QUOTES, 'UTF-8') ?></div>
        <div class="text-slate-600">Order #: <span class="font-mono font-bold"><?= htmlspecialchars($orderNo, ENT_QUOTES, 'UTF-8') ?></span></div>
        <div class="text-slate-600">Date: <span class="font-semibold"><?= htmlspecialchars($invDate, ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php if (!empty($order['utr_number'])): ?>
          <div class="text-slate-600">UTR / Ref: <span class="font-mono font-bold"><?= htmlspecialchars((string) $order['utr_number'], ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php endif; ?>
      </div>
    </div>

    <!-- Buyer Details -->
    <div class="grid sm:grid-cols-2 gap-4 rounded-xl bg-slate-50 border border-slate-200 p-4">
      <div class="space-y-1">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Billed To</div>
        <div class="text-sm font-extrabold text-slate-900"><?= htmlspecialchars((string) ($order['buyer_name'] ?: 'Student'), ENT_QUOTES, 'UTF-8') ?></div>
        <div class="text-slate-600"><?= htmlspecialchars((string) ($order['buyer_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
        <?php if (!empty($order['buyer_phone'])): ?>
          <div class="text-slate-600">Mobile: <?= htmlspecialchars((string) $order['buyer_phone'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
      </div>
      <div class="space-y-1 sm:text-right">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Place of Supply</div>
        <div class="font-extrabold text-slate-900"><?= htmlspecialchars($buyerState, ENT_QUOTES, 'UTF-8') ?> (Code: <?= htmlspecialchars($buyerStateCode, ENT_QUOTES, 'UTF-8') ?>)</div>
        <?php if (!empty($order['buyer_gstin'])): ?>
          <div class="text-slate-700 font-semibold">Buyer GSTIN: <span class="font-mono font-extrabold"><?= htmlspecialchars((string) $order['buyer_gstin'], ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php else: ?>
          <div class="text-slate-500">Supply Type: B2C (Unregistered)</div>
        <?php endif; ?>
        <div class="text-slate-500">Payment Method: <?= htmlspecialchars((string) ($order['payment_method'] ?: 'UPI / QR'), ENT_QUOTES, 'UTF-8') ?></div>
      </div>
    </div>

    <!-- Itemized Table -->
    <div class="overflow-x-auto border border-slate-200 rounded-xl">
      <table class="w-full text-left border-collapse">
        <thead class="bg-slate-100 text-[11px] font-extrabold uppercase text-slate-600">
          <tr>
            <th class="px-4 py-2.5">#</th>
            <th class="px-4 py-2.5">Description of Service</th>
            <th class="px-4 py-2.5">SAC</th>
            <th class="px-4 py-2.5 text-right">Amount (₹)</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
          <?php if (empty($items)): ?>
            <tr>
              <td class="px-4 py-3">1</td>
              <td class="px-4 py-3 font-bold text-slate-900">PYQLAB Online Test Series Subscription</td>
              <td class="px-4 py-3 font-mono"><?= htmlspecialchars($sacCode, ENT_QUOTES, 'UTF-8') ?></td>
              <td class="px-4 py-3 text-right font-bold">₹<?= number_format($subtotal, 2) ?></td>
            </tr>
          <?php else: ?>
            <?php foreach ($items as $idx => $it): ?>
              <tr>
                <td class="px-4 py-3"><?= $idx + 1 ?></td>
                <td class="px-4 py-3 font-bold text-slate-900"><?= htmlspecialchars((string) $it['item_title'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 font-mono"><?= htmlspecialchars($sacCode, ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 text-right font-bold">₹<?= number_format((float) $it['unit_price'], 2) ?></td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>

    <!-- Tax Totals -->
    <div class="grid sm:grid-cols-12 gap-4 items-start">
      <div class="sm:col-span-7 space-y-2">
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
          <div class="text-[10px] font-bold uppercase text-slate-400">Amount in Words</div>
          <div class="font-extrabold text-slate-900 mt-0.5"><?= htmlspecialchars(inrAmountInWords($grandTotal), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="text-[11px] text-slate-500">
          This is a computer-generated GST Tax Invoice and does not require a physical signature.
        </div>
      </div>

      <div class="sm:col-span-5 rounded-xl border border-slate-200 p-4 space-y-2">
        <div class="flex justify-between text-slate-600">
          <span>Subtotal</span>
          <span class="font-bold text-slate-900">₹<?= number_format($subtotal, 2) ?></span>
        </div>
        <?php if ($discount > 0): ?>
          <div class="flex justify-between text-emerald-700 font-bold">
            <span>Discount <?= !empty($order['coupon_code']) ? '(' . htmlspecialchars((string) $order['coupon_code'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></span>
            <span>-₹<?= number_format($discount, 2) ?></span>
          </div>
        <?php endif; ?>
        <div class="flex justify-between text-slate-700 pt-1 border-t border-slate-100">
          <span>Taxable Value</span>
          <span class="font-bold">₹<?= number_format($taxable, 2) ?></span>
        </div>
        <?php if ($cgst > 0 || $sgst > 0): ?>
          <div class="flex justify-between text-slate-600">
            <span>CGST (<?= number_format($gstRate / 2, 1) ?>%)</span>
            <span class="font-semibold">₹<?= number_format($cgst, 2) ?></span>
          </div>
          <div class="flex justify-between text-slate-600">
            <span>SGST (<?= number_format($gstRate / 2, 1) ?>%)</span>
            <span class="font-semibold">₹<?= number_format($sgst, 2) ?></span>
          </div>
        <?php elseif ($igst > 0): ?>
          <div class="flex justify-between text-slate-600">
            <span>IGST (<?= number_format($gstRate, 1) ?>%)</span>
            <span class="font-semibold">₹<?= number_format($igst, 2) ?></span>
          </div>
        <?php endif; ?>
        <div class="flex justify-between items-center pt-2 border-t-2 border-slate-200 text-sm font-black text-[#0A3D2E]">
          <span>Grand Total</span>
          <span>₹<?= number_format($grandTotal, 2) ?></span>
        </div>
      </div>
    </div>
  </div>
</body>
</html>
