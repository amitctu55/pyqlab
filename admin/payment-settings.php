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
            $activeGateway = in_array(($_POST['active_gateway'] ?? 'demo_test'), ['razorpay', 'cashfree', 'demo_test'], true)
                ? (string) $_POST['active_gateway']
                : 'demo_test';
            $gatewayMode = ($_POST['gateway_mode'] ?? 'test') === 'live' ? 'live' : 'test';
            $apiKeyId = trim((string) ($_POST['api_key_id'] ?? ''));
            $newSecret = trim((string) ($_POST['api_key_secret'] ?? ''));
            $newWebhook = trim((string) ($_POST['webhook_secret'] ?? ''));
            $currency = strtoupper(trim((string) ($_POST['currency'] ?? 'INR'))) ?: 'INR';

            if ($activeGateway === 'razorpay' && $gatewayMode === 'live' && $apiKeyId === '') {
                throw new RuntimeException('Razorpay Key ID is required when Live Mode is active.');
            }

            $existing = $pdo->query('SELECT api_key_secret, webhook_secret FROM payment_settings WHERE id = 1 LIMIT 1')->fetch() ?: [];
            $storedSecret = $newSecret !== '' ? encryptPaymentSecret($newSecret) : ($existing['api_key_secret'] ?? null);
            $storedWebhook = $newWebhook !== '' ? encryptPaymentSecret($newWebhook) : ($existing['webhook_secret'] ?? null);

            $pdo->prepare(
                'UPDATE payment_settings
                 SET gateway_mode = ?, active_gateway = ?, api_key_id = ?, api_key_secret = ?, webhook_secret = ?, currency = ?
                 WHERE id = 1'
            )->execute([$gatewayMode, $activeGateway, $apiKeyId, $storedSecret, $storedWebhook, $currency]);

            // Keep cms_settings in sync for legacy readers
            try {
                $cmsUpd = $pdo->prepare(
                    'INSERT INTO cms_settings (setting_key, setting_value) VALUES (?, ?)
                     ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)'
                );
                $cmsUpd->execute(['razorpay_key_id', $apiKeyId]);
                $cmsUpd->execute(['razorpay_mode', $gatewayMode]);
                if ($newSecret !== '') {
                    $cmsUpd->execute(['razorpay_key_secret', $newSecret]);
                }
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
    <p class="mt-0.5 text-sm text-slate-600">Configure Razorpay Standard Checkout or enable Localhost Sandbox Mode for end-to-end testing.</p>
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
  <form method="POST" class="lg:col-span-7 rounded-2xl border border-emerald-950/10 bg-white p-6 shadow-xs space-y-5 text-xs">
    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">

    <div class="border-b border-slate-100 pb-3">
      <h2 class="text-base font-extrabold text-[#0A3D2E]">Gateway &amp; Mode Configuration</h2>
      <p class="text-slate-500 mt-0.5">Secrets are encrypted at rest and never exposed in client-side responses.</p>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
      <div>
        <label class="mb-1 block font-bold text-slate-700">Active Gateway</label>
        <select name="active_gateway" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-bold text-[#0A3D2E] outline-none focus:border-[#0A3D2E]">
          <option value="demo_test" <?= $settings['active_gateway'] === 'demo_test' ? 'selected' : '' ?>>Localhost Test / Sandbox Mode</option>
          <option value="razorpay" <?= $settings['active_gateway'] === 'razorpay' ? 'selected' : '' ?>>Razorpay Standard Checkout</option>
          <option value="cashfree" <?= $settings['active_gateway'] === 'cashfree' ? 'selected' : '' ?>>Cashfree (PG)</option>
        </select>
      </div>

      <div>
        <label class="mb-1 block font-bold text-slate-700">Environment Mode</label>
        <select name="gateway_mode" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-bold text-[#0A3D2E] outline-none focus:border-[#0A3D2E]">
          <option value="test" <?= $settings['gateway_mode'] === 'test' ? 'selected' : '' ?>>Test / Sandbox</option>
          <option value="live" <?= $settings['gateway_mode'] === 'live' ? 'selected' : '' ?>>Live Production</option>
        </select>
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
        <span class="text-slate-500 font-semibold">Razorpay Key Configured</span>
        <span class="font-bold <?= $settings['api_key_id'] !== '' ? 'text-emerald-700' : 'text-slate-400' ?>">
          <?= $settings['api_key_id'] !== '' ? 'Yes' : 'No (Sandbox Fallback)' ?>
        </span>
      </div>
      <div class="rounded-xl bg-emerald-50 border border-emerald-200 p-3 text-emerald-900 leading-relaxed">
        <strong>Localhost Testing Tip:</strong> When <em>Localhost Test / Sandbox Mode</em> is selected (or when Razorpay keys are not set), checkout provides a built-in Sandbox simulator that tests HMAC-SHA256 verification, coupon redemption, and automatic course unlocking in <code>student.php</code>.
      </div>
    </div>
  </aside>
</div>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
