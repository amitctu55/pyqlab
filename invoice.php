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

// Strict access control: either Admin/Staff OR the Student who owns the order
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
    header('Location: ' . BASE_URL . '/login.php');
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
$sacCode = trim((string) ($settings['sac_code'] ?? '999293')) ?: '999293';

$sellerLegalName = trim((string) ($settings['seller_legal_name'] ?? 'Bhagirathi Enterprises')) ?: 'Bhagirathi Enterprises';
$sellerAddress = trim((string) ($settings['seller_address'] ?? '100 Ledhupur Ashapur, Sarnath, Varanasi - 221007, Uttar Pradesh')) ?: '100 Ledhupur Ashapur, Sarnath';
$sellerGstin = trim((string) ($settings['seller_gstin'] ?? '09HTEPR4252P1ZT')) ?: '09HTEPR4252P1ZT';
$sellerState = trim((string) ($settings['seller_state'] ?? 'Uttar Pradesh')) ?: 'Uttar Pradesh';
$sellerStateCode = trim((string) ($settings['seller_state_code'] ?? ($statesList[$sellerState] ?? '09'))) ?: '09';

$buyerState = trim((string) ($order['buyer_state'] ?: $sellerState));
$buyerStateCode = trim((string) ($statesList[$buyerState] ?? $sellerStateCode));
$isIntraState = ($sellerStateCode === $buyerStateCode) || (strcasecmp($sellerState, $buyerState) === 0);

// Dynamic Indian GST Calculation
$subtotal = round((float) ($order['subtotal_amount'] ?? $order['subtotal'] ?? 0), 2);
$discount = round((float) ($order['discount_amount'] ?? 0), 2);
$storedFinal = round((float) ($order['final_amount'] ?? $order['total_amount'] ?? 0), 2);

if ($subtotal <= 0 && $storedFinal > 0) {
    $subtotal = $storedFinal;
}
$taxable = round(max(0.0, $subtotal - $discount), 2);

$configuredRate = (float) ($settings['gst_rate'] ?? 18.0);
if ($configuredRate <= 0) {
    $configuredRate = 18.0;
}
$effectiveGstRate = ((float) ($order['gst_rate'] ?? 0) > 0) ? (float) $order['gst_rate'] : $configuredRate;
$halfRate = round($effectiveGstRate / 2.0, 2);

$storedCgst = round((float) ($order['cgst_amount'] ?? 0), 2);
$storedSgst = round((float) ($order['sgst_amount'] ?? 0), 2);
$storedIgst = round((float) ($order['igst_amount'] ?? 0), 2);
$storedGstTotal = round((float) ($order['gst_total'] ?? ($storedCgst + $storedSgst + $storedIgst)), 2);

if ($storedGstTotal > 0) {
    $cgst = $storedCgst;
    $sgst = $storedSgst;
    $igst = $storedIgst;
    $gstTotal = $storedGstTotal;
    $grandTotal = $storedFinal > 0 ? $storedFinal : round($taxable + $gstTotal, 2);
} else {
    if ($isIntraState) {
        $cgst = round($taxable * ($halfRate / 100.0), 2);
        $sgst = round($taxable * ($halfRate / 100.0), 2);
        $igst = 0.00;
    } else {
        $cgst = 0.00;
        $sgst = 0.00;
        $igst = round($taxable * ($effectiveGstRate / 100.0), 2);
    }
    $gstTotal = round($cgst + $sgst + $igst, 2);
    $grandTotal = ($taxable <= 0.0) ? 0.00 : ($storedFinal > 0 && $storedFinal === $taxable ? round($taxable + $gstTotal, 2) : round($taxable + $gstTotal, 2));
}

// Prepare itemized rows with proportional discount & tax
if (empty($items)) {
    $items = [[
        'item_title' => 'PYQLAB Online Test Series Subscription',
        'unit_price' => $subtotal,
    ]];
}
$invoiceLines = [];
$remDiscount = $discount;
$itemCount = count($items);
foreach ($items as $idx => $it) {
    $rate = round((float) ($it['unit_price'] ?? 0), 2);
    if ($idx === $itemCount - 1) {
        $lineDisc = min($rate, max(0.0, round($remDiscount, 2)));
    } else {
        $lineDisc = ($subtotal > 0 && $discount > 0)
            ? min($rate, round($discount * ($rate / $subtotal), 2))
            : 0.0;
        $remDiscount = round($remDiscount - $lineDisc, 2);
    }
    $lineTaxable = round(max(0.0, $rate - $lineDisc), 2);
    $lineTax = round($lineTaxable * ($effectiveGstRate / 100.0), 2);
    $lineAmount = round($lineTaxable + $lineTax, 2);
    $invoiceLines[] = [
        'title' => (string) ($it['item_title'] ?? 'Course Subscription'),
        'sac' => $sacCode,
        'qty' => 1,
        'rate' => $rate,
        'discount' => $lineDisc,
        'taxable' => $lineTaxable,
        'gst_rate' => $effectiveGstRate,
        'amount' => $lineAmount,
    ];
}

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

$rateLabel = rtrim(rtrim(number_format($effectiveGstRate, 2, '.', ''), '0'), '.');
$halfRateLabel = rtrim(rtrim(number_format($halfRate, 2, '.', ''), '0'), '.');
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Tax Invoice <?= htmlspecialchars($invoiceNo, ENT_QUOTES, 'UTF-8') ?> — PYQLAB</title>
  <link rel="icon" type="image/png" href="assets/images/favicon.png">
  <script src="https://cdn.tailwindcss.com"></script>
  <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
  <style>
    body { font-family: 'Plus Jakarta Sans', system-ui, sans-serif; }
    @page { size: A4; margin: 10mm; }
    @media print {
      body { background: #ffffff !important; padding: 0 !important; margin: 0 !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
      .no-print { display: none !important; }
      .invoice-sheet {
        box-shadow: none !important;
        border: 1px solid #cbd5e1 !important;
        border-radius: 8px !important;
        margin: 0 !important;
        padding: 16px 20px !important;
        max-width: 100% !important;
        width: 100% !important;
        page-break-inside: avoid;
      }
      .print-two-col { display: grid !important; grid-template-columns: repeat(2, minmax(0, 1fr)) !important; }
      .print-split { display: grid !important; grid-template-columns: repeat(12, minmax(0, 1fr)) !important; }
      .print-col-7 { grid-column: span 7 / span 7 !important; }
      .print-col-5 { grid-column: span 5 / span 5 !important; }
    }
  </style>
</head>
<body class="bg-[#F1F5F9] text-[#0F172A] py-6 sm:py-8 px-4 antialiased">

  <!-- Top Action Bar (Hidden in Print) -->
  <div class="no-print max-w-4xl mx-auto mb-4 flex items-center justify-between gap-3">
    <a href="<?= $isStaff ? htmlspecialchars(ADMIN_URL . '/payments-transactions.php', ENT_QUOTES, 'UTF-8') : htmlspecialchars(BASE_URL . '/subscribed-papers.php', ENT_QUOTES, 'UTF-8') ?>"
       class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-[#0F172A] hover:bg-slate-50 shadow-2xs transition">
      &larr; Back
    </a>
    <button type="button" onclick="window.print()"
            class="inline-flex items-center gap-2 px-5 py-2.5 rounded-xl bg-[#0F766E] hover:bg-teal-800 text-white text-xs font-extrabold shadow-xs transition">
      🖨 Print / Save as PDF
    </button>
  </div>

  <!-- A4 Invoice Sheet -->
  <main class="invoice-sheet max-w-4xl mx-auto bg-white rounded-2xl border border-slate-200 shadow-lg p-6 sm:p-8 space-y-5 text-xs">

    <!-- 1. Header: Seller & Invoice Meta -->
    <div class="print-two-col grid grid-cols-1 sm:grid-cols-2 gap-4 items-start border-b-2 border-[#0F766E] pb-4">
      <div class="space-y-1">
        <div class="text-[10px] font-extrabold uppercase tracking-widest text-[#0F766E]">PYQLAB • Official Tax Invoice</div>
        <h1 class="text-xl font-black text-[#0F172A] tracking-tight"><?= htmlspecialchars($sellerLegalName, ENT_QUOTES, 'UTF-8') ?></h1>
        <div class="text-slate-600 leading-relaxed max-w-sm"><?= nl2br(htmlspecialchars($sellerAddress, ENT_QUOTES, 'UTF-8')) ?></div>
        <div class="pt-1 text-slate-700 font-semibold">
          State: <?= htmlspecialchars($sellerState, ENT_QUOTES, 'UTF-8') ?> (Code: <?= htmlspecialchars($sellerStateCode, ENT_QUOTES, 'UTF-8') ?>)
        </div>
        <div class="text-slate-800 font-semibold">
          GSTIN: <span class="font-mono font-extrabold text-[#0F766E]"><?= htmlspecialchars($sellerGstin, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      </div>

      <div class="sm:text-right space-y-1">
        <div class="inline-block px-3.5 py-1 rounded-lg bg-[#0F766E] text-white font-black tracking-wider uppercase text-[11px]">
          TAX INVOICE
        </div>
        <div class="pt-1.5 font-mono font-extrabold text-[#0F172A] text-sm">
          Invoice #: <?= htmlspecialchars($invoiceNo, ENT_QUOTES, 'UTF-8') ?>
        </div>
        <div class="text-slate-600">
          Order #: <span class="font-mono font-bold text-[#0F172A]"><?= htmlspecialchars($orderNo, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <div class="text-slate-600">
          Date &amp; Time: <span class="font-semibold text-[#0F172A]"><?= htmlspecialchars($invDate, ENT_QUOTES, 'UTF-8') ?></span>
        </div>
        <?php if (!empty($order['utr_number'])): ?>
          <div class="text-slate-600">
            UTR / Ref: <span class="font-mono font-bold text-[#0F172A]"><?= htmlspecialchars((string) $order['utr_number'], ENT_QUOTES, 'UTF-8') ?></span>
          </div>
        <?php endif; ?>
      </div>
    </div>

    <!-- 2. 2-Column Billing & Supply Info Card -->
    <div class="print-two-col grid grid-cols-1 sm:grid-cols-2 gap-4 rounded-xl bg-slate-50 border border-slate-200 p-4">
      <div class="space-y-1">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Billed To</div>
        <div class="text-sm font-extrabold text-[#0F172A]"><?= htmlspecialchars((string) ($order['buyer_name'] ?: 'Student'), ENT_QUOTES, 'UTF-8') ?></div>
        <?php if (!empty($order['buyer_email'])): ?>
          <div class="text-slate-600"><?= htmlspecialchars((string) $order['buyer_email'], ENT_QUOTES, 'UTF-8') ?></div>
        <?php endif; ?>
        <?php if (!empty($order['buyer_phone'])): ?>
          <div class="text-slate-600">Mobile: <span class="font-semibold text-[#0F172A]"><?= htmlspecialchars((string) $order['buyer_phone'], ENT_QUOTES, 'UTF-8') ?></span></div>
        <?php endif; ?>
      </div>

      <div class="space-y-1 sm:text-right">
        <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Place of Supply</div>
        <div class="font-extrabold text-[#0F172A]">
          <?= htmlspecialchars($buyerState, ENT_QUOTES, 'UTF-8') ?> (Code: <?= htmlspecialchars($buyerStateCode, ENT_QUOTES, 'UTF-8') ?>)
        </div>
        <div class="text-slate-600">
          Supply Type:
          <?php if (!empty($order['buyer_gstin'])): ?>
            <span class="font-bold text-[#0F172A]">B2B (GSTIN: <span class="font-mono"><?= htmlspecialchars((string) $order['buyer_gstin'], ENT_QUOTES, 'UTF-8') ?></span>)</span>
          <?php else: ?>
            <span class="font-semibold text-[#0F172A]">B2C (Unregistered)</span>
          <?php endif; ?>
        </div>
        <div class="text-slate-600">
          Payment Method: <span class="font-semibold text-[#0F172A]"><?= htmlspecialchars((string) ($order['payment_method'] ?: 'UPI / QR'), ENT_QUOTES, 'UTF-8') ?></span>
        </div>
      </div>
    </div>

    <!-- 3. Line Items Table -->
    <div class="overflow-x-auto border border-slate-200 rounded-xl">
      <table class="w-full text-left border-collapse">
        <thead class="bg-[#0F766E]/10 text-[10px] font-extrabold uppercase tracking-wider text-[#0F766E] border-b border-slate-200">
          <tr>
            <th class="px-3 py-2.5">#</th>
            <th class="px-3 py-2.5">Description of Service</th>
            <th class="px-3 py-2.5">SAC</th>
            <th class="px-3 py-2.5 text-center">Qty</th>
            <th class="px-3 py-2.5 text-right">Rate (₹)</th>
            <th class="px-3 py-2.5 text-right">Taxable Value (₹)</th>
            <th class="px-3 py-2.5 text-right">GST Rate</th>
            <th class="px-3 py-2.5 text-right">Amount (₹)</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-200">
          <?php foreach ($invoiceLines as $idx => $ln): ?>
            <tr>
              <td class="px-3 py-2.5 font-semibold text-slate-500"><?= $idx + 1 ?></td>
              <td class="px-3 py-2.5">
                <div class="font-bold text-[#0F172A]"><?= htmlspecialchars($ln['title'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php if ($ln['discount'] > 0): ?>
                  <div class="text-[10px] text-emerald-700 font-semibold">After ₹<?= number_format($ln['discount'], 2) ?> discount</div>
                <?php endif; ?>
              </td>
              <td class="px-3 py-2.5 font-mono text-slate-700"><?= htmlspecialchars($ln['sac'], ENT_QUOTES, 'UTF-8') ?></td>
              <td class="px-3 py-2.5 text-center font-semibold"><?= $ln['qty'] ?></td>
              <td class="px-3 py-2.5 text-right font-semibold">₹<?= number_format($ln['rate'], 2) ?></td>
              <td class="px-3 py-2.5 text-right font-semibold">₹<?= number_format($ln['taxable'], 2) ?></td>
              <td class="px-3 py-2.5 text-right font-semibold"><?= $rateLabel ?>%</td>
              <td class="px-3 py-2.5 text-right font-extrabold text-[#0F172A]">₹<?= number_format($ln['amount'], 2) ?></td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>

    <!-- 4. Bottom Split Section: Amount in Words + Financial Breakdown -->
    <div class="print-split grid grid-cols-1 sm:grid-cols-12 gap-4 items-start">
      <div class="print-col-7 sm:col-span-7 space-y-2.5">
        <div class="rounded-xl bg-slate-50 border border-slate-200 p-3.5">
          <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Amount in Words</div>
          <div class="font-extrabold text-[#0F172A] text-sm mt-0.5"><?= htmlspecialchars(inrAmountInWords($grandTotal), ENT_QUOTES, 'UTF-8') ?></div>
        </div>
        <div class="rounded-xl border border-slate-200/80 bg-white p-3 text-[11px] text-slate-500 leading-relaxed">
          Tax is payable on reverse charge: <strong class="text-slate-700">No</strong>.
          This is a computer-generated GST Tax Invoice and does not require a physical signature.
        </div>
      </div>

      <div class="print-col-5 sm:col-span-5 rounded-xl border border-slate-200 p-4 space-y-2">
        <div class="flex justify-between text-slate-600">
          <span>Subtotal</span>
          <span class="font-bold text-[#0F172A]">₹<?= number_format($subtotal, 2) ?></span>
        </div>
        <?php if ($discount > 0): ?>
          <div class="flex justify-between text-emerald-700 font-bold">
            <span>Discount <?= !empty($order['coupon_code']) ? '(' . htmlspecialchars((string) $order['coupon_code'], ENT_QUOTES, 'UTF-8') . ')' : '' ?></span>
            <span>-₹<?= number_format($discount, 2) ?></span>
          </div>
        <?php endif; ?>
        <div class="flex justify-between text-slate-800 pt-1.5 border-t border-slate-100 font-bold">
          <span>Taxable Value</span>
          <span>₹<?= number_format($taxable, 2) ?></span>
        </div>
        <?php if ($isIntraState): ?>
          <div class="flex justify-between text-slate-600">
            <span>CGST (<?= $halfRateLabel ?>%)</span>
            <span class="font-semibold">₹<?= number_format($cgst, 2) ?></span>
          </div>
          <div class="flex justify-between text-slate-600">
            <span>SGST (<?= $halfRateLabel ?>%)</span>
            <span class="font-semibold">₹<?= number_format($sgst, 2) ?></span>
          </div>
        <?php else: ?>
          <div class="flex justify-between text-slate-600">
            <span>IGST (<?= $rateLabel ?>%)</span>
            <span class="font-semibold">₹<?= number_format($igst, 2) ?></span>
          </div>
        <?php endif; ?>
        <div class="flex justify-between text-slate-600">
          <span>Total GST</span>
          <span class="font-semibold">₹<?= number_format($gstTotal, 2) ?></span>
        </div>
        <div class="flex justify-between items-center pt-2 border-t-2 border-[#0F766E] text-sm font-black text-[#0F766E]">
          <span>Grand Total</span>
          <span>₹<?= number_format($grandTotal, 2) ?></span>
        </div>
      </div>
    </div>

    <!-- 5. Compact HSN/SAC Tax Summary Strip -->
    <div class="overflow-x-auto rounded-xl border border-slate-200 bg-slate-50/70">
      <table class="w-full text-left border-collapse text-[11px]">
        <thead class="bg-slate-100 text-[10px] font-extrabold uppercase tracking-wider text-slate-500 border-b border-slate-200">
          <tr>
            <th class="px-3 py-2">HSN / SAC</th>
            <th class="px-3 py-2 text-right">Taxable Value</th>
            <?php if ($isIntraState): ?>
              <th class="px-3 py-2 text-right">CGST (<?= $halfRateLabel ?>%)</th>
              <th class="px-3 py-2 text-right">SGST (<?= $halfRateLabel ?>%)</th>
            <?php else: ?>
              <th class="px-3 py-2 text-right">IGST (<?= $rateLabel ?>%)</th>
            <?php endif; ?>
            <th class="px-3 py-2 text-right">Total Tax</th>
          </tr>
        </thead>
        <tbody>
          <tr class="font-semibold text-slate-700">
            <td class="px-3 py-2 font-mono font-bold text-[#0F172A]">SAC <?= htmlspecialchars($sacCode, ENT_QUOTES, 'UTF-8') ?></td>
            <td class="px-3 py-2 text-right">₹<?= number_format($taxable, 2) ?></td>
            <?php if ($isIntraState): ?>
              <td class="px-3 py-2 text-right">₹<?= number_format($cgst, 2) ?></td>
              <td class="px-3 py-2 text-right">₹<?= number_format($sgst, 2) ?></td>
            <?php else: ?>
              <td class="px-3 py-2 text-right">₹<?= number_format($igst, 2) ?></td>
            <?php endif; ?>
            <td class="px-3 py-2 text-right font-extrabold text-[#0F172A]">₹<?= number_format($gstTotal, 2) ?></td>
          </tr>
        </tbody>
      </table>
    </div>
  </main>
</body>
</html>
