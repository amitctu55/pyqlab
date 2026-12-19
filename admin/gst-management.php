<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/rbac_guard.php';
$adminUser = require_permission('gst_management');
require_once __DIR__ . '/../includes/payment_helpers.php';

ensurePaymentAndCouponSchema($pdo);

$activeTab = ($_GET['tab'] ?? 'ledger') === 'config' ? 'config' : 'ledger';
$flashOk = '';
$flashErr = '';

// Handle Tab 2: GST Configuration Save (Synced with payment_settings)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_gst_config') {
    $activeTab = 'config';
    if (!pyqlab_verify_csrf()) {
        $flashErr = 'Invalid or expired security token. Please refresh and try again.';
    } elseif (!hasAdminPerm($adminUser, 'gst_management.edit') && !hasAdminPerm($adminUser, 'rbac.edit') && ($adminUser['role_slug'] ?? '') !== 'super_admin') {
        $flashErr = 'You do not have permission to modify GST settings.';
    } else {
        try {
            $gstEnabled = !empty($_POST['gst_enabled']) ? 1 : 0;
            $gstRate = max(0.0, min(28.0, (float) ($_POST['gst_rate'] ?? 18.00)));
            $gstMode = ($_POST['gst_mode'] ?? 'exclusive') === 'inclusive' ? 'inclusive' : 'exclusive';
            $sellerLegalName = trim((string) ($_POST['seller_legal_name'] ?? 'PYQLAB EdTech Pvt Ltd')) ?: 'PYQLAB EdTech Pvt Ltd';
            $sellerGstin = strtoupper(trim((string) ($_POST['seller_gstin'] ?? '')));
            $sellerState = trim((string) ($_POST['seller_state'] ?? 'Uttar Pradesh')) ?: 'Uttar Pradesh';
            $indianStates = getIndianStatesList();
            $sellerStateCode = $indianStates[$sellerState] ?? (trim((string) ($_POST['seller_state_code'] ?? '09')) ?: '09');
            $sellerAddress = trim((string) ($_POST['seller_address'] ?? ''));
            $sacCode = preg_replace('/[^0-9A-Za-z]/', '', trim((string) ($_POST['sac_code'] ?? '999293'))) ?: '999293';
            $invoicePrefix = trim((string) ($_POST['invoice_prefix'] ?? 'PYQ/26-27/')) ?: 'PYQ/26-27/';

            if ($sellerGstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $sellerGstin)) {
                throw new RuntimeException('Seller GSTIN must be a valid 15-character Indian GSTIN (e.g. 09AABCP1234A1Z5).');
            }

            $pdo->prepare(
                'UPDATE payment_settings
                 SET gst_enabled = ?, gst_rate = ?, gst_mode = ?, seller_legal_name = ?, seller_gstin = ?,
                     seller_state = ?, seller_state_code = ?, seller_address = ?, sac_code = ?, invoice_prefix = ?
                 WHERE id = 1'
            )->execute([
                $gstEnabled,
                $gstRate,
                $gstMode,
                $sellerLegalName,
                $sellerGstin !== '' ? $sellerGstin : null,
                $sellerState,
                $sellerStateCode,
                $sellerAddress !== '' ? $sellerAddress : null,
                $sacCode,
                $invoicePrefix,
            ]);
            $flashOk = 'GST & Tax Invoice settings saved and synced with Checkout.';
        } catch (Throwable $e) {
            $flashErr = $e->getMessage();
        }
    }
}

$settings = getPaymentSettings($pdo, false);
$sacCodeGlobal = (string) ($settings['sac_code'] ?? '999293');
$sellerStateGlobal = (string) ($settings['seller_state'] ?? 'Uttar Pradesh');

// Build Filtered Ledger Query
$rawPeriod = (string) ($_GET['period'] ?? 'all');
$periodMode = in_array($rawPeriod, ['all', 'month', 'fy', 'range'], true) ? $rawPeriod : 'all';
$monthVal = trim((string) ($_GET['month'] ?? date('Y-m')));
$fyVal = trim((string) ($_GET['fy'] ?? '2026-27'));
$fromDate = trim((string) ($_GET['from'] ?? ''));
$toDate = trim((string) ($_GET['to'] ?? ''));
$rawTaxType = (string) ($_GET['tax_type'] ?? 'all');
$taxType = in_array($rawTaxType, ['all', 'intra', 'inter'], true) ? $rawTaxType : 'all';
$rawCustType = (string) ($_GET['cust_type'] ?? 'all');
$custType = in_array($rawCustType, ['all', 'b2c', 'b2b'], true) ? $rawCustType : 'all';
$searchQ = trim((string) ($_GET['q'] ?? ''));

$where = ["o.payment_status IN ('paid', 'success')"];
$params = [];

if ($periodMode === 'month' && preg_match('/^\d{4}-\d{2}$/', $monthVal)) {
    $where[] = "DATE_FORMAT(COALESCE(o.paid_at, o.created_at), '%Y-%m') = ?";
    $params[] = $monthVal;
} elseif ($periodMode === 'fy' && preg_match('/^(\d{4})-(\d{2})$/', $fyVal, $m)) {
    $startYear = (int) $m[1];
    $endYear = $startYear + 1;
    $where[] = "COALESCE(o.paid_at, o.created_at) >= ? AND COALESCE(o.paid_at, o.created_at) <= ?";
    $params[] = "{$startYear}-04-01 00:00:00";
    $params[] = "{$endYear}-03-31 23:59:59";
} elseif ($periodMode === 'range') {
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $fromDate)) {
        $where[] = "COALESCE(o.paid_at, o.created_at) >= ?";
        $params[] = $fromDate . ' 00:00:00';
    }
    if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $toDate)) {
        $where[] = "COALESCE(o.paid_at, o.created_at) <= ?";
        $params[] = $toDate . ' 23:59:59';
    }
}

if ($taxType === 'intra') {
    $where[] = "(o.cgst_amount > 0 OR o.sgst_amount > 0)";
} elseif ($taxType === 'inter') {
    $where[] = "o.igst_amount > 0";
}

if ($custType === 'b2b') {
    $where[] = "(o.buyer_gstin IS NOT NULL AND o.buyer_gstin != '')";
} elseif ($custType === 'b2c') {
    $where[] = "(o.buyer_gstin IS NULL OR o.buyer_gstin = '')";
}

if ($searchQ !== '') {
    $like = '%' . $searchQ . '%';
    $where[] = "(o.invoice_number LIKE ? OR o.order_number LIKE ? OR o.order_uid LIKE ? OR o.utr_number LIKE ? OR o.buyer_gstin LIKE ? OR u.full_name LIKE ? OR u.email LIKE ?)";
    array_push($params, $like, $like, $like, $like, $like, $like, $like);
}

$sqlWhere = implode(' AND ', $where);

$ledgerStmt = $pdo->prepare(
    "SELECT o.*, u.full_name AS student_name, u.email AS student_email,
            (SELECT GROUP_CONCAT(oi.item_title SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items_title
     FROM orders o
     LEFT JOIN users u ON u.id = o.user_id
     WHERE {$sqlWhere}
     ORDER BY o.id DESC
     LIMIT 500"
);
$ledgerStmt->execute($params);
$orders = $ledgerStmt->fetchAll();

// Handle GSTR-1 CSV Export for exact filtered rows
if (($_GET['export'] ?? '') === 'csv') {
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pyqlab_gstr1_report_' . date('Ymd_His') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, [
        'Invoice No', 'Date', 'Student Name', 'Buyer State', 'Buyer GSTIN',
        'SAC Code', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Total GST', 'Grand Total', 'UTR'
    ]);
    foreach ($orders as $r) {
        $inv = (string) ($r['invoice_number'] ?: ($r['order_number'] ?: $r['order_uid']));
        $dt = date('Y-m-d', strtotime((string) ($r['paid_at'] ?: $r['created_at'])));
        $tot = (float) ($r['final_amount'] ?? $r['total_amount'] ?? 0);
        $cgst = (float) ($r['cgst_amount'] ?? 0);
        $sgst = (float) ($r['sgst_amount'] ?? 0);
        $igst = (float) ($r['igst_amount'] ?? 0);
        $totGst = (float) ($r['gst_total'] ?? ($cgst + $sgst + $igst));
        $taxable = (float) ($r['taxable_amount'] ?? 0);
        if ($taxable <= 0 && $tot > 0) {
            $taxable = round($tot - $totGst, 2);
        }
        fputcsv($out, [
            $inv,
            $dt,
            (string) ($r['student_name'] ?: 'Student'),
            (string) ($r['buyer_state'] ?: $sellerStateGlobal),
            (string) ($r['buyer_gstin'] ?? ''),
            $sacCodeGlobal,
            number_format($taxable, 2, '.', ''),
            number_format($cgst, 2, '.', ''),
            number_format($sgst, 2, '.', ''),
            number_format($igst, 2, '.', ''),
            number_format($totGst, 2, '.', ''),
            number_format($tot, 2, '.', ''),
            (string) ($r['utr_number'] ?: $r['gateway_txn_id'] ?: ''),
        ]);
    }
    fclose($out);
    exit;
}

// Compute KPI Totals across filtered ledger
$kpiTaxable = 0.0;
$kpiCgst = 0.0;
$kpiSgst = 0.0;
$kpiIgst = 0.0;
foreach ($orders as $o) {
    $tot = (float) ($o['final_amount'] ?? $o['total_amount'] ?? 0);
    $cg = (float) ($o['cgst_amount'] ?? 0);
    $sg = (float) ($o['sgst_amount'] ?? 0);
    $ig = (float) ($o['igst_amount'] ?? 0);
    $gt = (float) ($o['gst_total'] ?? ($cg + $sg + $ig));
    $tx = (float) ($o['taxable_amount'] ?? 0);
    if ($tx <= 0 && $tot > 0) {
        $tx = round($tot - $gt, 2);
    }
    $kpiTaxable += $tx;
    $kpiCgst += $cg;
    $kpiSgst += $sg;
    $kpiIgst += $ig;
}
$kpiTotalGst = $kpiCgst + $kpiSgst + $kpiIgst;

$exportQuery = $_GET;
$exportQuery['export'] = 'csv';
$exportUrl = 'gst-management.php?' . http_build_query($exportQuery);

$pageTitle = 'GST Management & GST Payments — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-[#0A3D2E]">GST Management &amp; Tax Invoices</h1>
    <p class="mt-0.5 text-sm text-slate-600">Track CGST, SGST &amp; IGST collections, export GSTR-1 reports, and manage GST billing rules.</p>
  </div>
  <div class="flex items-center gap-2 bg-white p-1.5 rounded-2xl border border-slate-200 shadow-2xs text-xs font-extrabold">
    <a href="gst-management.php?tab=ledger"
       class="px-4 py-2 rounded-xl transition <?= $activeTab === 'ledger' ? 'bg-[#0A3D2E] text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
      GST Payments &amp; Invoices (<?= count($orders) ?>)
    </a>
    <a href="gst-management.php?tab=config"
       class="px-4 py-2 rounded-xl transition <?= $activeTab === 'config' ? 'bg-[#0A3D2E] text-white' : 'text-slate-600 hover:bg-slate-100' ?>">
      GST Configuration
    </a>
  </div>
</div>

<?php if ($flashOk !== ''): ?>
  <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-bold text-emerald-800">
    ✓ <?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>
<?php if ($flashErr !== ''): ?>
  <div class="mb-5 rounded-2xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs sm:text-sm font-bold text-rose-700">
    ⚠ <?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<!-- Top 5 KPI Summary Cards -->
<div class="mb-6 grid grid-cols-2 gap-4 lg:grid-cols-5">
  <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
    <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total Taxable Sales</div>
    <div class="mt-1 text-xl sm:text-2xl font-black text-[#0A3D2E]">₹<?= number_format($kpiTaxable, 2) ?></div>
  </div>
  <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
    <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total CGST Collected</div>
    <div class="mt-1 text-xl sm:text-2xl font-black text-slate-800">₹<?= number_format($kpiCgst, 2) ?></div>
  </div>
  <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
    <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total SGST Collected</div>
    <div class="mt-1 text-xl sm:text-2xl font-black text-slate-800">₹<?= number_format($kpiSgst, 2) ?></div>
  </div>
  <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-xs">
    <div class="text-[10px] font-extrabold uppercase tracking-wider text-slate-400">Total IGST Collected</div>
    <div class="mt-1 text-xl sm:text-2xl font-black text-slate-800">₹<?= number_format($kpiIgst, 2) ?></div>
  </div>
  <div class="col-span-2 lg:col-span-1 rounded-2xl border border-orange-200 bg-orange-50/70 p-4 shadow-xs">
    <div class="text-[10px] font-extrabold uppercase tracking-wider text-[#F97316]">Total GST Liability</div>
    <div class="mt-1 text-xl sm:text-2xl font-black text-[#F97316]">₹<?= number_format($kpiTotalGst, 2) ?></div>
  </div>
</div>

<?php if ($activeTab === 'ledger'): ?>
  <!-- Tab 1: Filter Bar + GSTR-1 Export + Ledger Table -->
  <form method="GET" action="gst-management.php" class="mb-5 rounded-2xl border border-slate-200 bg-white p-4 shadow-xs space-y-3 text-xs">
    <input type="hidden" name="tab" value="ledger">
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end">
      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Period</label>
        <select name="period" id="gstPeriodSel" onchange="togglePeriodInputs()" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold text-slate-700">
          <option value="all" <?= $periodMode === 'all' ? 'selected' : '' ?>>All Time</option>
          <option value="month" <?= $periodMode === 'month' ? 'selected' : '' ?>>By Month</option>
          <option value="fy" <?= $periodMode === 'fy' ? 'selected' : '' ?>>Financial Year</option>
          <option value="range" <?= $periodMode === 'range' ? 'selected' : '' ?>>Date Range</option>
        </select>
      </div>

      <div id="wrapMonth" class="<?= $periodMode === 'month' ? '' : 'hidden' ?>">
        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Select Month</label>
        <input type="month" name="month" value="<?= htmlspecialchars($monthVal, ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold text-slate-700">
      </div>

      <div id="wrapFy" class="<?= $periodMode === 'fy' ? '' : 'hidden' ?>">
        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Financial Year</label>
        <select name="fy" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold text-slate-700">
          <?php foreach (['2025-26', '2026-27', '2027-28'] as $fyOpt): ?>
            <option value="<?= $fyOpt ?>" <?= $fyVal === $fyOpt ? 'selected' : '' ?>>FY <?= $fyOpt ?></option>
          <?php endforeach; ?>
        </select>
      </div>

      <div id="wrapRange" class="<?= $periodMode === 'range' ? 'sm:col-span-2 grid grid-cols-2 gap-2' : 'hidden' ?>">
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">From</label>
          <input type="date" name="from" value="<?= htmlspecialchars($fromDate, ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 font-bold">
        </div>
        <div>
          <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">To</label>
          <input type="date" name="to" value="<?= htmlspecialchars($toDate, ENT_QUOTES, 'UTF-8') ?>" class="w-full rounded-xl border border-slate-200 px-2.5 py-2 font-bold">
        </div>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Tax Type</label>
        <select name="tax_type" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold text-slate-700">
          <option value="all" <?= $taxType === 'all' ? 'selected' : '' ?>>All Tax Types</option>
          <option value="intra" <?= $taxType === 'intra' ? 'selected' : '' ?>>Intra-State (CGST+SGST)</option>
          <option value="inter" <?= $taxType === 'inter' ? 'selected' : '' ?>>Inter-State (IGST)</option>
        </select>
      </div>

      <div>
        <label class="block text-[10px] font-bold uppercase text-slate-400 mb-1">Customer Type</label>
        <select name="cust_type" class="w-full rounded-xl border border-slate-200 px-3 py-2 font-bold text-slate-700">
          <option value="all" <?= $custType === 'all' ? 'selected' : '' ?>>All (B2C + B2B)</option>
          <option value="b2c" <?= $custType === 'b2c' ? 'selected' : '' ?>>B2C (No GSTIN)</option>
          <option value="b2b" <?= $custType === 'b2b' ? 'selected' : '' ?>>B2B (With GSTIN)</option>
        </select>
      </div>

      <div class="lg:col-span-2 flex gap-2">
        <input type="text" name="q" value="<?= htmlspecialchars($searchQ, ENT_QUOTES, 'UTF-8') ?>"
               placeholder="Search Invoice #, Order #, Student, UTR, GSTIN..."
               class="flex-1 rounded-xl border border-slate-200 px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 text-white font-extrabold">Filter</button>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-slate-100">
      <div class="text-[11px] text-slate-500 font-semibold">
        Showing <strong><?= count($orders) ?></strong> approved order(s) • SAC: <span class="font-mono font-bold"><?= htmlspecialchars($sacCodeGlobal, ENT_QUOTES, 'UTF-8') ?></span>
      </div>
      <a href="<?= htmlspecialchars($exportUrl, ENT_QUOTES, 'UTF-8') ?>"
         class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-700 hover:bg-emerald-800 text-white font-extrabold shadow-xs">
        ⬇ Export GSTR-1 Report (CSV)
      </a>
    </div>
  </form>

  <div class="overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-xs">
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead class="border-b border-slate-200 bg-slate-50 text-[11px] font-extrabold uppercase tracking-wider text-slate-500">
          <tr>
            <th class="px-4 py-3">Invoice # &amp; Date</th>
            <th class="px-4 py-3">Student / Buyer</th>
            <th class="px-4 py-3">Course / Item &amp; SAC</th>
            <th class="px-4 py-3 text-right">Taxable Value</th>
            <th class="px-4 py-3 text-right">CGST / SGST or IGST</th>
            <th class="px-4 py-3 text-right">Grand Total</th>
            <th class="px-4 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody class="divide-y divide-slate-100">
          <?php if (empty($orders)): ?>
            <tr><td colspan="7" class="px-4 py-10 text-center text-slate-400">No approved GST orders match the selected filters.</td></tr>
          <?php else: ?>
            <?php foreach ($orders as $o):
              $inv = (string) ($o['invoice_number'] ?: ($o['order_number'] ?: $o['order_uid']));
              $dt = date('d M Y', strtotime((string) ($o['paid_at'] ?: $o['created_at'])));
              $tot = (float) ($o['final_amount'] ?? $o['total_amount'] ?? 0);
              $cg = (float) ($o['cgst_amount'] ?? 0);
              $sg = (float) ($o['sgst_amount'] ?? 0);
              $ig = (float) ($o['igst_amount'] ?? 0);
              $gt = (float) ($o['gst_total'] ?? ($cg + $sg + $ig));
              $tx = (float) ($o['taxable_amount'] ?? 0);
              if ($tx <= 0 && $tot > 0) {
                  $tx = round($tot - $gt, 2);
              }
              $bState = (string) ($o['buyer_state'] ?: $sellerStateGlobal);
            ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 whitespace-nowrap">
                  <div class="font-mono font-extrabold text-[#0A3D2E]"><?= htmlspecialchars($inv, ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[10px] text-slate-400"><?= htmlspecialchars($dt, ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) ($o['student_name'] ?: 'Student'), ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="flex flex-wrap items-center gap-1.5 mt-0.5">
                    <span class="text-[10px] text-slate-500"><?= htmlspecialchars($bState, ENT_QUOTES, 'UTF-8') ?></span>
                    <?php if (!empty($o['buyer_gstin'])): ?>
                      <span class="px-1.5 py-0.5 rounded bg-indigo-50 border border-indigo-200 font-mono text-[10px] font-bold text-indigo-800">
                        B2B: <?= htmlspecialchars((string) $o['buyer_gstin'], ENT_QUOTES, 'UTF-8') ?>
                      </span>
                    <?php endif; ?>
                  </div>
                </td>
                <td class="px-4 py-3 max-w-[220px]">
                  <div class="font-semibold text-slate-800 truncate" title="<?= htmlspecialchars((string) ($o['items_title'] ?? ''), ENT_QUOTES, 'UTF-8') ?>">
                    <?= htmlspecialchars((string) ($o['items_title'] ?: 'Course Purchase'), ENT_QUOTES, 'UTF-8') ?>
                  </div>
                  <div class="text-[10px] text-slate-400 font-mono">SAC: <?= htmlspecialchars($sacCodeGlobal, ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3 text-right font-bold text-slate-800 whitespace-nowrap">₹<?= number_format($tx, 2) ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                  <?php if ($cg > 0 || $sg > 0): ?>
                    <div class="font-bold text-emerald-800">₹<?= number_format($cg + $sg, 2) ?></div>
                    <div class="text-[10px] text-slate-500">CGST ₹<?= number_format($cg, 2) ?> + SGST ₹<?= number_format($sg, 2) ?></div>
                  <?php elseif ($ig > 0): ?>
                    <div class="font-bold text-indigo-800">₹<?= number_format($ig, 2) ?></div>
                    <div class="text-[10px] text-slate-500">IGST (Inter-State)</div>
                  <?php else: ?>
                    <span class="text-slate-400">₹0.00</span>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 text-right font-black text-[#0A3D2E] whitespace-nowrap">₹<?= number_format($tot, 2) ?></td>
                <td class="px-4 py-3 text-right whitespace-nowrap">
                  <a href="../invoice.php?order_id=<?= (int) $o['id'] ?>" target="_blank"
                     class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg bg-white border border-slate-200 hover:border-[#0A3D2E] font-extrabold text-[#0A3D2E] text-[11px]">
                    🧾 View / Print Invoice
                  </a>
                </td>
              </tr>
            <?php endforeach; ?>
          <?php endif; ?>
        </tbody>
      </table>
    </div>
  </div>

  <script>
    function togglePeriodInputs() {
      const p = document.getElementById('gstPeriodSel')?.value || 'all';
      document.getElementById('wrapMonth')?.classList.toggle('hidden', p !== 'month');
      document.getElementById('wrapFy')?.classList.toggle('hidden', p !== 'fy');
      const r = document.getElementById('wrapRange');
      if (r) {
        r.classList.toggle('hidden', p !== 'range');
      }
    }
  </script>

<?php else: ?>
  <!-- Tab 2: GST Configuration (Synced with payment_settings) -->
  <form method="POST" action="gst-management.php?tab=config" data-lock-form="true" data-lock-label="✎ Edit GST Configuration" class="max-w-3xl rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-4 text-xs">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
    <input type="hidden" name="action" value="save_gst_config">

    <div class="flex items-center justify-between border-b border-slate-200 pb-3">
      <div>
        <h2 class="text-base font-extrabold text-[#0A3D2E]">GST &amp; Tax Invoice Settings (India)</h2>
        <p class="text-[11px] text-slate-500">Changes here sync directly with Checkout, UPI QR amounts, and Tax Invoices.</p>
      </div>
      <label class="inline-flex items-center gap-2 cursor-pointer">
        <input type="checkbox" name="gst_enabled" value="1" <?= !empty($settings['gst_enabled']) ? 'checked' : '' ?> class="w-4 h-4 accent-[#0A3D2E]">
        <span class="font-extrabold text-[#0A3D2E]">Enable GST</span>
      </label>
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
      <div>
        <label class="mb-1 block font-bold text-slate-700">Tax Mode</label>
        <select name="gst_mode" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
          <option value="exclusive" <?= ($settings['gst_mode'] ?? 'exclusive') === 'exclusive' ? 'selected' : '' ?>>Exclusive (+18% Extra)</option>
          <option value="inclusive" <?= ($settings['gst_mode'] ?? '') === 'inclusive' ? 'selected' : '' ?>>Inclusive (Price Incl. GST)</option>
        </select>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">GST Rate (%)</label>
        <input name="gst_rate" type="number" step="0.01" min="0" max="28" value="<?= htmlspecialchars(number_format((float) ($settings['gst_rate'] ?? 18.00), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">SAC Code</label>
        <input name="sac_code" value="<?= htmlspecialchars((string) ($settings['sac_code'] ?? '999293'), ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-mono font-semibold outline-none focus:border-[#0A3D2E]">
      </div>
    </div>

    <div class="grid sm:grid-cols-2 gap-4">
      <div>
        <label class="mb-1 block font-bold text-slate-700">Legal Business Name *</label>
        <input name="seller_legal_name" required value="<?= htmlspecialchars((string) ($settings['seller_legal_name'] ?? 'PYQLAB EdTech Pvt Ltd'), ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Seller GSTIN (15-Char)</label>
        <input name="seller_gstin" maxlength="15" value="<?= htmlspecialchars((string) ($settings['seller_gstin'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
               placeholder="e.g. 09AABCP1234A1Z5" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-mono uppercase font-semibold outline-none focus:border-[#0A3D2E]">
      </div>
    </div>

    <div class="grid sm:grid-cols-3 gap-4">
      <div>
        <label class="mb-1 block font-bold text-slate-700">Home State</label>
        <select name="seller_state" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
          <?php foreach (getIndianStatesList() as $stName => $stCode): ?>
            <option value="<?= htmlspecialchars($stName, ENT_QUOTES, 'UTF-8') ?>" <?= strcasecmp((string) ($settings['seller_state'] ?? 'Uttar Pradesh'), $stName) === 0 ? 'selected' : '' ?>>
              <?= htmlspecialchars($stName . ' (' . $stCode . ')', ENT_QUOTES, 'UTF-8') ?>
            </option>
          <?php endforeach; ?>
        </select>
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">State Code</label>
        <input name="seller_state_code" maxlength="5" value="<?= htmlspecialchars((string) ($settings['seller_state_code'] ?? '09'), ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-mono font-semibold outline-none focus:border-[#0A3D2E]">
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Invoice Prefix</label>
        <input name="invoice_prefix" maxlength="30" value="<?= htmlspecialchars((string) ($settings['invoice_prefix'] ?? 'PYQ/26-27/'), ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-mono font-semibold outline-none focus:border-[#0A3D2E]">
      </div>
    </div>

    <div>
      <label class="mb-1 block font-bold text-slate-700">Registered Business Address</label>
      <textarea name="seller_address" rows="2" placeholder="Full registered office address for Tax Invoices"
                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]"><?= htmlspecialchars((string) ($settings['seller_address'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
    </div>

    <button type="submit" class="rounded-xl bg-[#F97316] hover:bg-orange-600 px-6 py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition">
      Save GST Configuration
    </button>
  </form>
<?php endif; ?>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
