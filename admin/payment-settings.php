<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('rbac.view');
require_once __DIR__ . '/../includes/payment_helpers.php';

ensurePaymentAndCouponSchema($pdo);

$flashOk = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPost = (string) ($_POST['csrf_token'] ?? '');
    if ($csrfPost === '' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrfPost)) {
        $flashErr = 'Invalid or expired security token. Please refresh and try again.';
    } else {
        try {
            $activeGateway = in_array(($_POST['active_gateway'] ?? 'upi_qr'), ['upi_qr', 'razorpay', 'cashfree'], true)
                ? (string) $_POST['active_gateway']
                : 'upi_qr';
            $gatewayMode = ($_POST['gateway_mode'] ?? 'live') === 'live' ? 'live' : 'test';
            $upiEnabled = !empty($_POST['upi_enabled']) ? 1 : 0;
            $upiId = trim((string) ($_POST['upi_id'] ?? 'pyqlab@upi'));
            $upiMerchantName = trim((string) ($_POST['upi_merchant_name'] ?? 'PYQLAB')) ?: 'PYQLAB';
            $upiNotePrefix = preg_replace('/[^A-Za-z0-9_-]+/', '', trim((string) ($_POST['upi_qr_note_prefix'] ?? 'PYQ'))) ?: 'PYQ';
            $apiKeyId = trim((string) ($_POST['api_key_id'] ?? ''));
            $newSecret = trim((string) ($_POST['api_key_secret'] ?? ''));
            $newWebhook = trim((string) ($_POST['webhook_secret'] ?? ''));
            $currency = strtoupper(trim((string) ($_POST['currency'] ?? 'INR'))) ?: 'INR';

            // GST & Tax Invoice Settings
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

            if ($upiEnabled === 1 && $upiId === '') {
                throw new RuntimeException('Merchant UPI ID (VPA) is required when UPI QR Checkout is enabled.');
            }
            if ($activeGateway === 'razorpay' && $gatewayMode === 'live' && $apiKeyId === '') {
                throw new RuntimeException('Razorpay Key ID is required when Live Mode is active.');
            }

            $existing = $pdo->query('SELECT api_key_secret, webhook_secret FROM payment_settings WHERE id = 1 LIMIT 1')->fetch() ?: [];
            $storedSecret = $newSecret !== '' ? encryptPaymentSecret($newSecret) : ($existing['api_key_secret'] ?? null);
            $storedWebhook = $newWebhook !== '' ? encryptPaymentSecret($newWebhook) : ($existing['webhook_secret'] ?? null);

            $pdo->prepare(
                'UPDATE payment_settings
                 SET gateway_mode = ?, active_gateway = ?, upi_enabled = ?, upi_id = ?, upi_merchant_name = ?, upi_qr_note_prefix = ?,
                     api_key_id = ?, api_key_secret = ?, webhook_secret = ?, currency = ?,
                     gst_enabled = ?, gst_rate = ?, gst_mode = ?, seller_legal_name = ?, seller_gstin = ?,
                     seller_state = ?, seller_state_code = ?, seller_address = ?, sac_code = ?, invoice_prefix = ?
                 WHERE id = 1'
            )->execute([
                $gatewayMode, $activeGateway, $upiEnabled, $upiId, $upiMerchantName, $upiNotePrefix,
                $apiKeyId, $storedSecret, $storedWebhook, $currency,
                $gstEnabled, $gstRate, $gstMode, $sellerLegalName, $sellerGstin !== '' ? $sellerGstin : null,
                $sellerState, $sellerStateCode, $sellerAddress !== '' ? $sellerAddress : null, $sacCode, $invoicePrefix,
            ]);

            // Keep cms_settings in sync for legacy readers
            try {
                $cmsUpd = $pdo->prepare(
                    'INSERT INTO cms_settings (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                );
                $cmsUpd->execute(['razorpay_key_id', $apiKeyId]);
                $cmsUpd->execute(['razorpay_mode', $gatewayMode]);
            } catch (Throwable) {}

            $flashOk = 'Payment gateway settings saved securely.';
        } catch (Throwable $e) {
            $flashErr = $e->getMessage();
        }
    }
}

$settings = getPaymentSettings($pdo, false);

$pageTitle = 'Payment Gateway Settings — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-[#0A3D2E]">Payment Gateway Settings</h1>
    <p class="mt-0.5 text-sm text-slate-600">Configure Dynamic UPI &amp; QR Code Checkout (with UTR verification) or Razorpay Standard Checkout.</p>
  </div>
  <div class="flex items-center gap-2">
    <a href="coupons.php" class="rounded-xl border border-emerald-900/20 bg-white px-4 py-2 text-xs font-bold text-[#0A3D2E] hover:bg-emerald-50 transition">
      &larr; Coupon Manager
    </a>
    <a href="payments-transactions.php" class="rounded-xl bg-[#0A3D2E] px-4 py-2 text-xs font-bold text-white hover:bg-emerald-900 transition">
      View Transactions
    </a>
  </div>
</div>

<?php if ($flashOk !== ''): ?>
  <div class="mb-5 rounded-2xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs sm:text-sm font-bold text-emerald-800">
    ✓ <?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>
<?php if ($flashErr !== ''): ?>
  <div class="mb-5 rounded-2xl border border-red-200 bg-red-50 px-4 py-3 text-xs sm:text-sm font-bold text-red-700">
    ⚠ <?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?>
  </div>
<?php endif; ?>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12 items-start">
  <form method="POST" data-lock-form="true" data-lock-label="✎ Edit Payment &amp; GST Settings" class="lg:col-span-7 rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs space-y-5 text-xs">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">

    <div class="border-b border-slate-100 pb-3">
      <h2 class="text-base font-extrabold text-[#0A3D2E]">Gateway &amp; Mode Configuration</h2>
      <p class="text-slate-500 mt-0.5">Secrets are encrypted at rest and never exposed in client-side responses.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="mb-1 block font-bold text-slate-700">Active Gateway</label>
        <select name="active_gateway" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-bold text-[#0A3D2E] outline-none focus:border-[#0A3D2E]">
          <option value="upi_qr" <?= $settings['active_gateway'] === 'upi_qr' ? 'selected' : '' ?>>Dynamic UPI &amp; QR Code (UTR Verification)</option>
          <option value="razorpay" <?= $settings['active_gateway'] === 'razorpay' ? 'selected' : '' ?>>Razorpay Standard Checkout</option>
          <option value="cashfree" <?= $settings['active_gateway'] === 'cashfree' ? 'selected' : '' ?>>Cashfree (PG)</option>
        </select>
      </div>

      <div>
        <label class="mb-1 block font-bold text-slate-700">Environment Mode</label>
        <select name="gateway_mode" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-bold text-[#0A3D2E] outline-none focus:border-[#0A3D2E]">
          <option value="live" <?= $settings['gateway_mode'] === 'live' ? 'selected' : '' ?>>Live Production</option>
          <option value="test" <?= $settings['gateway_mode'] === 'test' ? 'selected' : '' ?>>Test Mode</option>
        </select>
      </div>
    </div>

    <!-- UPI / QR Payment Settings -->
    <div class="rounded-2xl border border-emerald-200 bg-emerald-50/40 p-4 space-y-3">
      <div class="flex flex-wrap items-center justify-between gap-2">
        <div>
          <h3 class="text-sm font-extrabold text-[#0A3D2E]">UPI / QR Payment Settings</h3>
          <p class="text-[11px] text-slate-500">Students scan the dynamic QR or pay via UPI app, then submit their 12-digit UTR.</p>
        </div>
        <label class="inline-flex items-center gap-2 font-extrabold text-[#0A3D2E] cursor-pointer">
          <input type="checkbox" name="upi_enabled" value="1" <?= !empty($settings['upi_enabled']) ? 'checked' : '' ?> class="w-4 h-4 rounded accent-[#0A3D2E]">
          <span>Enable UPI QR</span>
        </label>
      </div>
      <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Merchant UPI ID (VPA) *</label>
          <input id="upiIdInput" name="upi_id" type="text" oninput="renderAdminQrPreview()"
                 value="<?= htmlspecialchars((string) $settings['upi_id'], ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="merchant@upi"
                 class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Merchant Display Name *</label>
          <input id="upiNameInput" name="upi_merchant_name" type="text" oninput="renderAdminQrPreview()"
                 value="<?= htmlspecialchars((string) $settings['upi_merchant_name'], ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="PYQLAB"
                 class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">QR Note Prefix</label>
          <input id="upiPrefixInput" name="upi_qr_note_prefix" type="text" oninput="renderAdminQrPreview()"
                 value="<?= htmlspecialchars((string) $settings['upi_qr_note_prefix'], ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="PYQ"
                 class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-bold uppercase outline-none focus:border-[#0A3D2E]">
        </div>
      </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
      <div class="sm:col-span-2">
        <label class="mb-1 block font-bold text-slate-700">API Key ID (Razorpay Key ID)</label>
        <input name="api_key_id" type="text"
               value="<?= htmlspecialchars((string) $settings['api_key_id'], ENT_QUOTES, 'UTF-8') ?>"
               placeholder="rzp_test_xxxxxxxxxxxxxx"
               class="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono outline-none focus:border-[#0A3D2E]">
      </div>
      <div>
        <label class="mb-1 block font-bold text-slate-700">Currency</label>
        <input name="currency" type="text" readonly value="<?= htmlspecialchars((string) $settings['currency'], ENT_QUOTES, 'UTF-8') ?>"
               class="w-full rounded-xl border border-slate-200 bg-slate-50 px-3 py-2.5 font-bold text-slate-700">
      </div>
    </div>

    <div>
      <label class="mb-1 block font-bold text-slate-700">
        API Key Secret
        <?php if ($settings['has_api_secret']): ?>
          <span class="ml-1.5 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-emerald-800">Saved</span>
        <?php endif; ?>
      </label>
      <input name="api_key_secret" type="password" autocomplete="new-password"
             placeholder="<?= $settings['has_api_secret'] ? '•••••••••••••••• (leave blank to keep existing)' : 'Enter Razorpay Key Secret' ?>"
             class="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono outline-none focus:border-[#0A3D2E]">
    </div>

    <div>
      <label class="mb-1 block font-bold text-slate-700">
        Webhook Secret (Optional)
        <?php if ($settings['has_webhook_sec']): ?>
          <span class="ml-1.5 rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-extrabold text-emerald-800">Saved</span>
        <?php endif; ?>
      </label>
      <input name="webhook_secret" type="password" autocomplete="new-password"
             placeholder="<?= $settings['has_webhook_sec'] ? '•••••••••••••••• (leave blank to keep existing)' : 'Optional webhook signing secret' ?>"
             class="w-full rounded-xl border border-slate-300 px-3 py-2.5 font-mono outline-none focus:border-[#0A3D2E]">
    </div>

    <!-- GST & Tax Invoice Settings -->
    <div class="rounded-2xl border border-slate-200 bg-slate-50/70 p-4 space-y-3">
      <div class="flex items-center justify-between border-b border-slate-200 pb-2.5">
        <div>
          <div class="font-extrabold text-[#0A3D2E] text-sm">GST &amp; Tax Invoice Settings (India)</div>
          <div class="text-[11px] text-slate-500">Server-side CGST/SGST (Intra-State) &amp; IGST (Inter-State) billing</div>
        </div>
        <label class="inline-flex items-center gap-2 cursor-pointer">
          <input type="checkbox" name="gst_enabled" value="1" <?= !empty($settings['gst_enabled']) ? 'checked' : '' ?> class="w-4 h-4 accent-[#0A3D2E]">
          <span class="font-extrabold text-[#0A3D2E]">Enable GST</span>
        </label>
      </div>

      <div class="grid sm:grid-cols-3 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Tax Mode</label>
          <select name="gst_mode" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
            <option value="exclusive" <?= ($settings['gst_mode'] ?? 'exclusive') === 'exclusive' ? 'selected' : '' ?>>Exclusive (+18% Extra)</option>
            <option value="inclusive" <?= ($settings['gst_mode'] ?? '') === 'inclusive' ? 'selected' : '' ?>>Inclusive (Price Incl. GST)</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">GST Rate (%)</label>
          <input name="gst_rate" type="number" step="0.01" min="0" max="28" value="<?= htmlspecialchars(number_format((float) ($settings['gst_rate'] ?? 18.00), 2, '.', ''), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">SAC Code</label>
          <input name="sac_code" value="<?= htmlspecialchars((string) ($settings['sac_code'] ?? '999293'), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="999293" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono font-semibold outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div class="grid sm:grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Legal Business Name *</label>
          <input name="seller_legal_name" value="<?= htmlspecialchars((string) ($settings['seller_legal_name'] ?? 'PYQLAB EdTech Pvt Ltd'), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Seller GSTIN (15-Char)</label>
          <input name="seller_gstin" maxlength="15" value="<?= htmlspecialchars((string) ($settings['seller_gstin'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="e.g. 09AABCP1234A1Z5" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono uppercase font-semibold outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div class="grid sm:grid-cols-3 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Home State</label>
          <select name="seller_state" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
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
                 class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono font-semibold outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Invoice Prefix</label>
          <input name="invoice_prefix" maxlength="30" value="<?= htmlspecialchars((string) ($settings['invoice_prefix'] ?? 'PYQ/26-27/'), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="PYQ/26-27/" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-mono font-semibold outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div>
        <label class="mb-1 block font-bold text-slate-700">Registered Business Address</label>
        <textarea name="seller_address" rows="2" placeholder="Full registered office address for Tax Invoices"
                  class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]"><?= htmlspecialchars((string) ($settings['seller_address'] ?? ''), ENT_QUOTES, 'UTF-8') ?></textarea>
      </div>
    </div>

    <button type="submit" class="w-full sm:w-auto rounded-xl bg-[#F97316] hover:bg-orange-600 px-6 py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition">
      Save Payment Settings
    </button>
  </form>

  <!-- Live Status Card -->
  <aside class="lg:col-span-5 space-y-4">
    <div class="rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs space-y-3 text-xs">
      <h3 class="text-sm font-extrabold text-[#0A3D2E]">Current Checkout Status</h3>
      <div class="flex items-center justify-between py-2 border-b border-slate-100">
        <span class="text-slate-500 font-semibold">Active Gateway</span>
        <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 font-extrabold uppercase text-emerald-800">
          <?= htmlspecialchars($settings['active_gateway'], ENT_QUOTES, 'UTF-8') ?>
        </span>
      </div>
      <div class="flex items-center justify-between py-2 border-b border-slate-100">
        <span class="text-slate-500 font-semibold">Mode</span>
        <span class="rounded-full px-2.5 py-0.5 font-extrabold uppercase <?= $settings['gateway_mode'] === 'live' ? 'bg-orange-100 text-orange-800' : 'bg-blue-100 text-blue-800' ?>">
          <?= htmlspecialchars($settings['gateway_mode'], ENT_QUOTES, 'UTF-8') ?>
        </span>
      </div>
      <div class="flex items-center justify-between py-2 border-b border-slate-100">
        <span class="text-slate-500 font-semibold">UPI QR Checkout</span>
        <span class="font-bold <?= !empty($settings['upi_enabled']) ? 'text-emerald-700' : 'text-rose-600' ?>">
          <?= !empty($settings['upi_enabled']) ? 'Enabled (' . htmlspecialchars((string) $settings['upi_id'], ENT_QUOTES, 'UTF-8') . ')' : 'Disabled' ?>
        </span>
      </div>
      <div class="flex items-center justify-between py-2 border-b border-slate-100">
        <span class="text-slate-500 font-semibold">GST Billing</span>
        <span class="font-bold <?= !empty($settings['gst_enabled']) ? 'text-emerald-700' : 'text-slate-500' ?>">
          <?= !empty($settings['gst_enabled'])
            ? htmlspecialchars(number_format((float) $settings['gst_rate'], 0) . '% ' . ucfirst((string) $settings['gst_mode']) . ' (' . $settings['seller_state'] . ')', ENT_QUOTES, 'UTF-8')
            : 'Disabled' ?>
        </span>
      </div>
      <div class="flex flex-col items-center gap-2 py-3 rounded-xl bg-slate-50 border border-slate-200">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Live QR Preview (Sample ₹499)</div>
        <div id="adminQrPreview" class="bg-white p-2.5 rounded-xl border border-slate-200"></div>
        <div id="adminQrUriText" class="text-[10px] font-mono text-slate-500 break-all px-3 text-center"></div>
      </div>
      <div class="rounded-xl bg-amber-50 border border-amber-200 p-3 text-amber-900 leading-relaxed">
        <strong>Sandbox Disabled:</strong> Demo/Sandbox instant-buy is disabled. Paid orders require a valid UPI UTR (approved in <em>Payments &amp; Transactions</em>) or Razorpay verification, except 100% coupon discounts (₹0).
      </div>
    </div>
  </aside>
</div>

<script src="https://cdnjs.cloudflare.com/ajax/libs/qrcodejs/1.0.0/qrcode.min.js"></script>
<script>
  function renderAdminQrPreview() {
    const pa = (document.getElementById('upiIdInput')?.value || 'pyqlab@upi').trim();
    const pn = (document.getElementById('upiNameInput')?.value || 'PYQLAB').trim();
    const prefix = (document.getElementById('upiPrefixInput')?.value || 'PYQ').trim();
    const uri = `upi://pay?pa=${encodeURIComponent(pa)}&pn=${encodeURIComponent(pn)}&am=499.00&cu=INR&tn=${encodeURIComponent(prefix + '-SAMPLE101')}`;
    const box = document.getElementById('adminQrPreview');
    const txt = document.getElementById('adminQrUriText');
    if (box && window.QRCode) {
      box.innerHTML = '';
      new QRCode(box, { text: uri, width: 140, height: 140, correctLevel: QRCode.CorrectLevel.M });
    }
    if (txt) txt.textContent = uri;
  }
  window.addEventListener('DOMContentLoaded', renderAdminQrPreview);
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
