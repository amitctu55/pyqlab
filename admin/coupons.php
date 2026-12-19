<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
$adminUser = require_admin_page('rbac.view');
require_once __DIR__ . '/../includes/payment_helpers.php';

ensurePaymentAndCouponSchema($pdo);

$flashOk = '';
$flashErr = '';

// Handle POST actions (Create / Update / Toggle / Delete)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfPost = (string) ($_POST['csrf_token'] ?? '');
    if ($csrfPost === '' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrfPost)) {
        $flashErr = 'Invalid or expired security token. Please refresh and try again.';
    } else {
        $action = (string) ($_POST['action'] ?? '');
        try {
            if ($action === 'save_coupon') {
                $editId = (int) ($_POST['coupon_id'] ?? 0);
                $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim((string) ($_POST['code'] ?? ''))));
                $discType = ($_POST['discount_type'] ?? 'percentage') === 'flat' ? 'flat' : 'percentage';
                $discVal = round((float) ($_POST['discount_value'] ?? 0), 2);
                $maxDiscRaw = trim((string) ($_POST['max_discount_amount'] ?? ''));
                $maxDisc = ($discType === 'percentage' && $maxDiscRaw !== '' && (float) $maxDiscRaw > 0)
                    ? round((float) $maxDiscRaw, 2)
                    : null;
                $minOrder = max(0.0, round((float) ($_POST['min_order_amount'] ?? 0), 2));
                $usageLimitRaw = trim((string) ($_POST['usage_limit'] ?? ''));
                $usageLimit = ($usageLimitRaw !== '' && (int) $usageLimitRaw > 0) ? (int) $usageLimitRaw : null;
                $perUserLimit = max(1, (int) ($_POST['per_user_limit'] ?? 1));
                $scope = in_array(($_POST['applicable_scope'] ?? 'all'), ['all', 'sub_exam', 'pass'], true)
                    ? (string) $_POST['applicable_scope']
                    : 'all';

                $appIds = [];
                if ($scope !== 'all' && !empty($_POST['applicable_ids']) && is_array($_POST['applicable_ids'])) {
                    foreach ($_POST['applicable_ids'] as $aid) {
                        $aidStr = trim((string) $aid);
                        if ($aidStr !== '') {
                            $appIds[] = $aidStr;
                        }
                    }
                }
                $applicableIdsJson = ($scope !== 'all' && !empty($appIds))
                    ? json_encode(array_values(array_unique($appIds)))
                    : null;

                $validFromRaw = trim((string) ($_POST['valid_from'] ?? ''));
                $validUntilRaw = trim((string) ($_POST['valid_until'] ?? ''));
                $validFrom = $validFromRaw !== '' ? date('Y-m-d H:i:s', strtotime($validFromRaw)) : null;
                $validUntil = $validUntilRaw !== '' ? date('Y-m-d 23:59:59', strtotime($validUntilRaw)) : null;
                $status = ($_POST['status'] ?? 'active') === 'inactive' ? 'inactive' : 'active';

                if ($code === '' || strlen($code) < 3) {
                    throw new RuntimeException('Coupon code must be at least 3 alphanumeric characters.');
                }
                if ($discVal <= 0) {
                    throw new RuntimeException('Discount value must be greater than 0.');
                }
                if ($discType === 'percentage' && $discVal > 100) {
                    throw new RuntimeException('Percentage discount cannot exceed 100%.');
                }

                if ($editId > 0) {
                    $chk = $pdo->prepare('SELECT id FROM coupons WHERE code = ? AND id != ? LIMIT 1');
                    $chk->execute([$code, $editId]);
                    if ($chk->fetchColumn()) {
                        throw new RuntimeException("Coupon code '{$code}' already exists.");
                    }
                    $upd = $pdo->prepare(
                        'UPDATE coupons
                         SET code = ?, discount_type = ?, discount_value = ?, max_discount_amount = ?,
                             min_order_amount = ?, usage_limit = ?, per_user_limit = ?,
                             applicable_scope = ?, applicable_ids = ?, valid_from = ?, valid_until = ?, status = ?
                         WHERE id = ?'
                    );
                    $upd->execute([
                        $code, $discType, $discVal, $maxDisc,
                        $minOrder, $usageLimit, $perUserLimit,
                        $scope, $applicableIdsJson, $validFrom, $validUntil, $status,
                        $editId,
                    ]);
                    $flashOk = "Coupon '{$code}' updated successfully.";
                } else {
                    $chk = $pdo->prepare('SELECT id FROM coupons WHERE code = ? LIMIT 1');
                    $chk->execute([$code]);
                    if ($chk->fetchColumn()) {
                        throw new RuntimeException("Coupon code '{$code}' already exists.");
                    }
                    $ins = $pdo->prepare(
                        'INSERT INTO coupons
                            (code, discount_type, discount_value, max_discount_amount, min_order_amount,
                             usage_limit, per_user_limit, applicable_scope, applicable_ids, valid_from, valid_until, status)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    $ins->execute([
                        $code, $discType, $discVal, $maxDisc, $minOrder,
                        $usageLimit, $perUserLimit, $scope, $applicableIdsJson, $validFrom, $validUntil, $status,
                    ]);
                    $flashOk = "Coupon '{$code}' created successfully.";
                }
            } elseif ($action === 'toggle_status') {
                $cid = (int) ($_POST['coupon_id'] ?? 0);
                if ($cid > 0) {
                    $pdo->prepare("UPDATE coupons SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?")
                        ->execute([$cid]);
                    $flashOk = 'Coupon status updated.';
                }
            } elseif ($action === 'delete_coupon') {
                $cid = (int) ($_POST['coupon_id'] ?? 0);
                if ($cid > 0) {
                    $pdo->prepare('DELETE FROM coupon_usages WHERE coupon_id = ?')->execute([$cid]);
                    $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$cid]);
                    $flashOk = 'Coupon deleted permanently.';
                }
            }
        } catch (Throwable $e) {
            $flashErr = $e->getMessage();
        }
    }
}

// Fetch courses & pass plans for scope selection
$coursesList = [];
try {
    $coursesList = $pdo->query('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE is_active = 1 ORDER BY exam_category ASC, title ASC')->fetchAll();
} catch (Throwable) {}

$plansList = [];
try {
    $plansList = $pdo->query('SELECT id, name, duration_days, price_inr FROM plans WHERE is_active = 1 ORDER BY price_inr ASC')->fetchAll();
    if (empty($plansList)) {
        $plansList = $pdo->query('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE is_active = 1 ORDER BY price_inr ASC')->fetchAll();
    }
} catch (Throwable) {}

// Load edit target if ?edit=ID
$editCoupon = null;
if (!empty($_GET['edit'])) {
    $eStmt = $pdo->prepare('SELECT * FROM coupons WHERE id = ? LIMIT 1');
    $eStmt->execute([(int) $_GET['edit']]);
    $editCoupon = $eStmt->fetch() ?: null;
}

// Fetch all coupons
$coupons = $pdo->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();

$totalCoupons = count($coupons);
$activeCoupons = 0;
$totalRedemptions = 0;
$nowTs = time();
foreach ($coupons as $c) {
    $isExpired = !empty($c['valid_until']) && strtotime((string) $c['valid_until']) < $nowTs;
    if (($c['status'] ?? '') === 'active' && !$isExpired) {
        $activeCoupons++;
    }
    $totalRedemptions += (int) ($c['used_count'] ?? 0);
}

$pageTitle = 'Coupon Manager — PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';
?>

<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-[#0A3D2E]">Promo &amp; Coupon Manager</h1>
    <p class="mt-0.5 text-sm text-slate-600">Create percentage or flat discount codes, set per-user limits, and restrict by Sub-Exam or PYQLAB Pass.</p>
  </div>
  <div class="flex items-center gap-2">
    <a href="payment-settings.php" class="rounded-xl border border-emerald-900/20 bg-white px-4 py-2 text-xs font-bold text-[#0A3D2E] hover:bg-emerald-50 transition">
      Gateway Settings &rarr;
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

<!-- Summary KPIs -->
<div class="mb-6 grid grid-cols-1 gap-4 sm:grid-cols-3">
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Coupons</div>
    <div class="mt-1 text-2xl font-black text-[#0A3D2E]"><?= $totalCoupons ?></div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Currently Active</div>
    <div class="mt-1 text-2xl font-black text-emerald-700"><?= $activeCoupons ?></div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-4 shadow-xs">
    <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Redemptions</div>
    <div class="mt-1 text-2xl font-black text-[#F97316]"><?= $totalRedemptions ?></div>
  </div>
</div>

<div class="grid grid-cols-1 gap-6 lg:grid-cols-12 items-start">
  <!-- Create / Edit Coupon Form -->
  <section class="lg:col-span-5 rounded-2xl border border-emerald-950/10 bg-white p-5 sm:p-6 shadow-xs">
    <div class="flex items-center justify-between border-b border-slate-100 pb-3 mb-4">
      <h2 class="text-base font-extrabold text-[#0A3D2E]">
        <?= $editCoupon ? 'Edit Coupon: ' . htmlspecialchars($editCoupon['code'], ENT_QUOTES, 'UTF-8') : 'Create New Coupon' ?>
      </h2>
      <?php if ($editCoupon): ?>
        <a href="coupons.php" class="text-xs font-bold text-slate-500 hover:text-slate-800">+ New Instead</a>
      <?php endif; ?>
    </div>

    <form method="POST" data-lock-form="<?= !empty($editCoupon) ? 'true' : 'false' ?>" data-lock-label="✎ Edit Coupon" class="space-y-4 text-xs">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="save_coupon">
      <input type="hidden" name="coupon_id" value="<?= (int) ($editCoupon['id'] ?? 0) ?>">

      <div>
        <label class="mb-1 block font-bold text-slate-700">Coupon Code <span class="text-red-500">*</span></label>
        <div class="flex gap-2">
          <input id="couponCodeField" name="code" required maxlength="32"
                 value="<?= htmlspecialchars((string) ($editCoupon['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="e.g. PYQ50 or UPSC2026"
                 class="flex-1 rounded-xl border border-slate-300 px-3 py-2 font-extrabold uppercase tracking-wider text-[#0A3D2E] outline-none focus:border-[#0A3D2E]">
          <button type="button" onclick="generateCouponCode()"
                  class="rounded-xl bg-[#0A3D2E] hover:bg-emerald-900 px-3 py-2 font-bold text-white shrink-0 transition">
            Generate Random Code
          </button>
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Discount Type</label>
          <?php $curType = ($editCoupon['discount_type'] ?? 'percentage') === 'flat' ? 'flat' : 'percentage'; ?>
          <select id="discountTypeSelect" name="discount_type" onchange="toggleMaxCap()"
                  class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
            <option value="percentage" <?= $curType === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
            <option value="flat" <?= $curType === 'flat' ? 'selected' : '' ?>>Flat (₹)</option>
          </select>
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Discount Value <span class="text-red-500">*</span></label>
          <input name="discount_value" type="number" step="0.01" min="0.01" required
                 value="<?= htmlspecialchars((string) ($editCoupon['discount_value'] ?? '20'), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 font-bold outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div id="maxDiscountWrap">
          <label class="mb-1 block font-bold text-slate-700">Max Discount Cap (₹)</label>
          <input name="max_discount_amount" type="number" step="0.01" min="0"
                 value="<?= htmlspecialchars((string) ($editCoupon['max_discount_amount'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="Optional (e.g. 200)"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Min Order Amount (₹)</label>
          <input name="min_order_amount" type="number" step="0.01" min="0"
                 value="<?= htmlspecialchars((string) ($editCoupon['min_order_amount'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Total Usage Limit</label>
          <input name="usage_limit" type="number" min="1"
                 value="<?= htmlspecialchars((string) ($editCoupon['usage_limit'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                 placeholder="Blank = Unlimited"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Per-User Limit</label>
          <input name="per_user_limit" type="number" min="1" required
                 value="<?= htmlspecialchars((string) ($editCoupon['per_user_limit'] ?? '1'), ENT_QUOTES, 'UTF-8') ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="mb-1 block font-bold text-slate-700">Valid From</label>
          <input name="valid_from" type="date"
                 value="<?= !empty($editCoupon['valid_from']) ? date('Y-m-d', strtotime((string) $editCoupon['valid_from'])) : '' ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 outline-none focus:border-[#0A3D2E]">
        </div>
        <div>
          <label class="mb-1 block font-bold text-slate-700">Valid Until (Expiry)</label>
          <input name="valid_until" type="date"
                 value="<?= !empty($editCoupon['valid_until']) ? date('Y-m-d', strtotime((string) $editCoupon['valid_until'])) : '' ?>"
                 class="w-full rounded-xl border border-slate-300 px-3 py-2 outline-none focus:border-[#0A3D2E]">
        </div>
      </div>

      <div>
        <label class="mb-1 block font-bold text-slate-700">Applicable Scope</label>
        <?php
          $curScope = (string) ($editCoupon['applicable_scope'] ?? 'all');
          $selectedIds = parseApplicableIds($editCoupon['applicable_ids'] ?? null);
        ?>
        <select id="scopeSelect" name="applicable_scope" onchange="toggleScopeIds()"
                class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
          <option value="all" <?= $curScope === 'all' ? 'selected' : '' ?>>All Courses &amp; Pass Plans</option>
          <option value="sub_exam" <?= $curScope === 'sub_exam' ? 'selected' : '' ?>>Specific Sub-Exam Courses</option>
          <option value="pass" <?= $curScope === 'pass' ? 'selected' : '' ?>>PYQLAB Pass Plans Only</option>
        </select>
      </div>

      <div id="scopeCoursesBox" class="<?= $curScope === 'sub_exam' ? '' : 'hidden' ?> rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1.5 max-h-40 overflow-y-auto">
        <div class="text-[11px] font-bold text-slate-600">Select Sub-Exam Courses (leave unchecked for all courses):</div>
        <?php foreach ($coursesList as $cr):
          $cid = (string) $cr['id'];
          $chk = ($curScope === 'sub_exam' && in_array($cid, $selectedIds, true)) ? 'checked' : '';
        ?>
          <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
            <input type="checkbox" name="applicable_ids[]" value="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>" <?= $chk ?> class="rounded text-[#0A3D2E]">
            <span><?= htmlspecialchars((string) $cr['title'] . ' (₹' . number_format((float) $cr['price_inr'], 0) . ')', ENT_QUOTES, 'UTF-8') ?></span>
          </label>
        <?php endforeach; ?>
      </div>

      <div id="scopePlansBox" class="<?= $curScope === 'pass' ? '' : 'hidden' ?> rounded-xl border border-slate-200 bg-slate-50 p-3 space-y-1.5 max-h-40 overflow-y-auto">
        <div class="text-[11px] font-bold text-slate-600">Select Pass Plans (leave unchecked for all plans):</div>
        <?php foreach ($plansList as $pl):
          $pid = (string) $pl['id'];
          $chk = ($curScope === 'pass' && in_array($pid, $selectedIds, true)) ? 'checked' : '';
        ?>
          <label class="flex items-center gap-2 text-xs text-slate-700 cursor-pointer">
            <input type="checkbox" name="applicable_ids[]" value="<?= htmlspecialchars($pid, ENT_QUOTES, 'UTF-8') ?>" <?= $chk ?> class="rounded text-[#0A3D2E]">
            <span><?= htmlspecialchars((string) $pl['name'] . ' (₹' . number_format((float) $pl['price_inr'], 0) . ')', ENT_QUOTES, 'UTF-8') ?></span>
          </label>
        <?php endforeach; ?>
      </div>

      <div>
        <label class="mb-1 block font-bold text-slate-700">Status</label>
        <select name="status" class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 font-semibold outline-none focus:border-[#0A3D2E]">
          <option value="active" <?= ($editCoupon['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
          <option value="inactive" <?= ($editCoupon['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
        </select>
      </div>

      <button type="submit" class="w-full rounded-xl bg-[#F97316] hover:bg-orange-600 py-3 text-xs sm:text-sm font-extrabold text-white shadow-sm transition">
        <?= $editCoupon ? 'Update Coupon' : 'Create Coupon Code' ?>
      </button>
    </form>
  </section>

  <!-- Coupons Summary Table -->
  <section class="lg:col-span-7 rounded-2xl border border-emerald-950/10 bg-white p-5 sm:p-6 shadow-xs overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-100 pb-3 mb-4">
      <h2 class="text-base font-extrabold text-[#0A3D2E]">All Coupons</h2>
      <span class="text-xs font-semibold text-slate-500"><?= $totalCoupons ?> configured</span>
    </div>

    <?php if (empty($coupons)): ?>
      <div class="rounded-xl border border-dashed border-slate-300 p-8 text-center text-xs text-slate-500">
        No coupons created yet. Use the form on the left to create your first promo code.
      </div>
    <?php else: ?>
      <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
          <thead>
            <tr class="border-b border-slate-200 text-[11px] font-extrabold uppercase text-slate-500">
              <th class="pb-2.5 pr-3">Code</th>
              <th class="pb-2.5 pr-3">Discount</th>
              <th class="pb-2.5 pr-3">Scope</th>
              <th class="pb-2.5 pr-3">Used / Limit</th>
              <th class="pb-2.5 pr-3">Status</th>
              <th class="pb-2.5 text-right">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php foreach ($coupons as $c):
              $isExpired = !empty($c['valid_until']) && strtotime((string) $c['valid_until']) < $nowTs;
              $isActive = ($c['status'] ?? 'inactive') === 'active';
              if ($isExpired) {
                  $badgeCls = 'bg-amber-100 text-amber-800';
                  $badgeText = 'Expired';
              } elseif ($isActive) {
                  $badgeCls = 'bg-emerald-100 text-emerald-800';
                  $badgeText = 'Active';
              } else {
                  $badgeCls = 'bg-slate-200 text-slate-700';
                  $badgeText = 'Inactive';
              }
              $used = (int) ($c['used_count'] ?? 0);
              $limit = $c['usage_limit'] !== null ? (int) $c['usage_limit'] : null;
              $pct = ($limit && $limit > 0) ? min(100, (int) round(($used / $limit) * 100)) : 0;
              $discLabel = ($c['discount_type'] === 'flat')
                  ? ('₹' . number_format((float) $c['discount_value'], 0) . ' OFF')
                  : (rtrim(rtrim(number_format((float) $c['discount_value'], 2, '.', ''), '0'), '.') . '% OFF');
              $scopeText = match ($c['applicable_scope'] ?? 'all') {
                  'pass' => 'Pass Plans',
                  'sub_exam' => 'Sub-Exams',
                  default => 'All Items',
              };
            ?>
              <tr class="hover:bg-slate-50/80">
                <td class="py-3 pr-3">
                  <div class="flex items-center gap-1.5">
                    <span class="rounded-lg bg-emerald-50 border border-emerald-200 px-2 py-1 font-mono font-extrabold text-[#0A3D2E]">
                      <?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?>
                    </span>
                    <button type="button" onclick="copyCouponCode('<?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?>', this)"
                            title="Copy code"
                            class="rounded border border-slate-200 bg-white px-1.5 py-0.5 text-[10px] font-bold text-slate-600 hover:bg-slate-100">
                      Copy
                    </button>
                  </div>
                  <?php if (!empty($c['valid_until'])): ?>
                    <div class="mt-1 text-[10px] text-slate-400">Exp: <?= date('d M Y', strtotime((string) $c['valid_until'])) ?></div>
                  <?php endif; ?>
                </td>
                <td class="py-3 pr-3">
                  <div class="font-extrabold text-slate-900"><?= htmlspecialchars($discLabel, ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if ($c['max_discount_amount'] !== null): ?>
                    <div class="text-[10px] text-slate-500">Max ₹<?= number_format((float) $c['max_discount_amount'], 0) ?></div>
                  <?php endif; ?>
                  <?php if ((float) $c['min_order_amount'] > 0): ?>
                    <div class="text-[10px] text-slate-500">Min ₹<?= number_format((float) $c['min_order_amount'], 0) ?></div>
                  <?php endif; ?>
                </td>
                <td class="py-3 pr-3 font-semibold text-slate-700"><?= htmlspecialchars($scopeText, ENT_QUOTES, 'UTF-8') ?></td>
                <td class="py-3 pr-3 min-w-[100px]">
                  <div class="font-bold text-slate-800"><?= $used ?> / <?= $limit !== null ? $limit : '∞' ?></div>
                  <?php if ($limit !== null): ?>
                    <div class="mt-1 h-1.5 w-full rounded-full bg-slate-200 overflow-hidden">
                      <div class="h-full rounded-full bg-[#F97316]" style="width: <?= $pct ?>%"></div>
                    </div>
                  <?php endif; ?>
                </td>
                <td class="py-3 pr-3">
                  <span class="inline-block rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase <?= $badgeCls ?>">
                    <?= $badgeText ?>
                  </span>
                </td>
                <td class="py-3 text-right space-x-1 whitespace-nowrap">
                  <a href="coupons.php?edit=<?= (int) $c['id'] ?>"
                     class="inline-block rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100">Edit</a>
                  <form method="POST" class="inline">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="toggle_status">
                    <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                    <button type="submit" class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] font-bold text-[#0A3D2E] hover:bg-emerald-50">
                      <?= $isActive ? 'Disable' : 'Enable' ?>
                    </button>
                  </form>
                  <form method="POST" class="inline" onsubmit="return confirm('Delete coupon <?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?>?')">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="delete_coupon">
                    <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                    <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-2 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100">Del</button>
                  </form>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </section>
</div>

<script>
  function generateCouponCode() {
    const chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
    let out = 'PYQ';
    for (let i = 0; i < 5; i++) {
      out += chars.charAt(Math.floor(Math.random() * chars.length));
    }
    document.getElementById('couponCodeField').value = out;
  }

  function toggleMaxCap() {
    const type = document.getElementById('discountTypeSelect').value;
    document.getElementById('maxDiscountWrap').classList.toggle('opacity-50', type === 'flat');
  }

  function toggleScopeIds() {
    const scope = document.getElementById('scopeSelect').value;
    document.getElementById('scopeCoursesBox').classList.toggle('hidden', scope !== 'sub_exam');
    document.getElementById('scopePlansBox').classList.toggle('hidden', scope !== 'pass');
  }

  function copyCouponCode(code, btn) {
    if (navigator.clipboard) {
      navigator.clipboard.writeText(code).then(() => {
        const orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => { btn.textContent = orig; }, 1200);
      });
    }
  }
  toggleMaxCap();
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
