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
                $rawPostedIds = $_POST['applicable_ids'] ?? $_POST['sub_exam_ids'] ?? [];
                if ($scope !== 'all' && !empty($rawPostedIds) && is_array($rawPostedIds)) {
                    foreach ($rawPostedIds as $aid) {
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
                    require_once __DIR__ . '/../includes/AuditService.php';
                    AuditService::logActivity($pdo, (int) ($sessionUser['id'] ?? 0) ?: null, (string) ($sessionUser['role_slug'] ?? 'admin'), 'coupon.updated', "Updated coupon {$code} (#{$editId})");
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
                    require_once __DIR__ . '/../includes/AuditService.php';
                    AuditService::logActivity($pdo, (int) ($sessionUser['id'] ?? 0) ?: null, (string) ($sessionUser['role_slug'] ?? 'admin'), 'coupon.created', "Created coupon {$code} ({$discType} {$discVal})");
                }
            } elseif ($action === 'toggle_status') {
                $cid = (int) ($_POST['coupon_id'] ?? 0);
                if ($cid > 0) {
                    $pdo->prepare("UPDATE coupons SET status = IF(status = 'active', 'inactive', 'active') WHERE id = ?")
                        ->execute([$cid]);
                    $flashOk = 'Coupon status updated.';
                    require_once __DIR__ . '/../includes/AuditService.php';
                    AuditService::logActivity($pdo, (int) ($sessionUser['id'] ?? 0) ?: null, (string) ($sessionUser['role_slug'] ?? 'admin'), 'coupon.toggled', "Toggled status for coupon #{$cid}");
                }
            } elseif ($action === 'delete_coupon') {
                $cid = (int) ($_POST['coupon_id'] ?? 0);
                if ($cid > 0) {
                    $pdo->prepare('DELETE FROM coupon_usages WHERE coupon_id = ?')->execute([$cid]);
                    $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$cid]);
                    $flashOk = 'Coupon deleted permanently.';
                    require_once __DIR__ . '/../includes/AuditService.php';
                    AuditService::logActivity($pdo, (int) ($sessionUser['id'] ?? 0) ?: null, (string) ($sessionUser['role_slug'] ?? 'admin'), 'coupon.deleted', "Deleted coupon #{$cid}", true);
                }
            } elseif ($action === 'cancel_refund_coupon') {
                $cid = (int) ($_POST['coupon_id'] ?? 0);
                require_once __DIR__ . '/../includes/ReferralService.php';
                ReferralService::cancelAndRefundReferralCoupon($pdo, $cid, (int) ($sessionUser['id'] ?? 0), 'Cancelled from Coupon Manager');
                $flashOk = "Referral coupon #{$cid} cancelled and points refunded.";
            }
        } catch (Throwable $e) {
            $flashErr = $e->getMessage();
        }
    }
}

// Fetch active courses & pass plans for scope selection (ordered alphabetically by name)
$coursesList = [];
try {
    $coursesList = $pdo->query(
        'SELECT id, title, exam_category, sub_course_name, price_inr
         FROM courses
         WHERE is_active = 1
         ORDER BY title ASC'
    )->fetchAll();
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

// Fetch all coupons with owner student & redeemed order info
$coupons = $pdo->query(
    'SELECT c.*, u.full_name AS owner_name, u.email AS owner_email, o.order_number
     FROM coupons c
     LEFT JOIN users u ON u.id = c.owner_student_id
     LEFT JOIN orders o ON o.id = c.used_on_order_id
     ORDER BY c.id DESC'
)->fetchAll();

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

<!-- Header Bar -->
<div class="mb-6 flex flex-wrap items-center justify-between gap-4">
  <div>
    <h1 class="text-2xl font-extrabold text-[#0A3D2E] tracking-tight">Promo &amp; Coupon Manager</h1>
    <p class="mt-0.5 text-sm text-slate-600">Create percentage or flat discount codes, set per-user limits, and restrict by Sub-Exam or PYQLAB Pass.</p>
  </div>
  <div class="flex flex-wrap items-center gap-2.5">
    <a href="payment-settings.php" class="rounded-xl border border-emerald-900/20 bg-white px-4 py-2.5 text-xs font-bold text-[#0A3D2E] hover:bg-emerald-50 transition">
      Gateway Settings &rarr;
    </a>
    <button type="button" onclick="openCouponModal()"
            class="rounded-xl bg-[#F97316] hover:bg-orange-600 px-4 py-2.5 text-xs font-extrabold text-white shadow-xs transition">
      + Create Coupon
    </button>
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
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs flex items-center justify-between">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Coupons</div>
      <div class="mt-1 text-2xl font-black text-[#0A3D2E]"><?= $totalCoupons ?></div>
    </div>
    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-50 text-[#0A3D2E]">
      <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A2 2 0 013 12V7a4 4 0 014-4z"/></svg>
    </div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs flex items-center justify-between">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Currently Active</div>
      <div class="mt-1 text-2xl font-black text-emerald-700"><?= $activeCoupons ?></div>
    </div>
    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-emerald-100/70 text-emerald-700">
      <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
    </div>
  </div>
  <div class="rounded-2xl border border-emerald-950/10 bg-white p-5 shadow-xs flex items-center justify-between">
    <div>
      <div class="text-[11px] font-bold uppercase tracking-wide text-slate-500">Total Redemptions</div>
      <div class="mt-1 text-2xl font-black text-[#F97316]"><?= $totalRedemptions ?></div>
    </div>
    <div class="flex h-10 w-10 items-center justify-center rounded-xl bg-orange-50 text-[#F97316]">
      <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 7h8m0 0v8m0-8l-8 8-4-4-6 6"/></svg>
    </div>
  </div>
</div>

<!-- Full-Width All Coupons Table Card -->
<section class="rounded-2xl border border-emerald-950/10 bg-white p-5 sm:p-6 shadow-xs">
  <div class="mb-4 flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-4">
    <div class="flex items-center gap-2.5">
      <h2 class="text-base font-extrabold text-[#0A3D2E]">All Coupons</h2>
      <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-600"><?= $totalCoupons ?> configured</span>
    </div>

    <!-- Search, Source & Status Filter Pills -->
    <div class="flex flex-wrap items-center gap-2.5">
      <select id="couponSourceFilter" onchange="filterCouponsTable()" class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-bold text-slate-700 outline-none">
        <option value="all">All Sources</option>
        <option value="admin">Admin</option>
        <option value="referral_points">Referral Points</option>
      </select>
      <div class="flex flex-wrap items-center gap-1 rounded-xl bg-slate-100 p-1 text-[11px] font-bold" id="couponStatusPills">
        <button type="button" onclick="setCouponFilter('all')" data-cf="all" class="cf-pill rounded-lg bg-[#0A3D2E] px-3 py-1 text-white transition">All</button>
        <button type="button" onclick="setCouponFilter('active')" data-cf="active" class="cf-pill rounded-lg px-3 py-1 text-slate-600 hover:text-slate-900 transition">Active</button>
        <button type="button" onclick="setCouponFilter('used')" data-cf="used" class="cf-pill rounded-lg px-3 py-1 text-slate-600 hover:text-slate-900 transition">Used</button>
        <button type="button" onclick="setCouponFilter('inactive')" data-cf="inactive" class="cf-pill rounded-lg px-3 py-1 text-slate-600 hover:text-slate-900 transition">Inactive</button>
        <button type="button" onclick="setCouponFilter('expired')" data-cf="expired" class="cf-pill rounded-lg px-3 py-1 text-slate-600 hover:text-slate-900 transition">Expired</button>
        <button type="button" onclick="setCouponFilter('cancelled')" data-cf="cancelled" class="cf-pill rounded-lg px-3 py-1 text-slate-600 hover:text-slate-900 transition">Cancelled</button>
      </div>
      <input id="couponSearchInput" type="search" oninput="filterCouponsTable()" placeholder="Search coupon code..."
             class="w-48 rounded-xl border border-slate-200 bg-slate-50 px-3 py-1.5 text-xs font-semibold text-slate-800 outline-none focus:border-[#0A3D2E] focus:bg-white">
    </div>
  </div>

  <?php if (empty($coupons)): ?>
    <div class="rounded-xl border border-dashed border-slate-300 p-10 text-center space-y-3">
      <div class="text-sm font-bold text-slate-600">No coupons created yet</div>
      <p class="text-xs text-slate-400">Click "+ Create Coupon" above to launch your first promo code.</p>
    </div>
  <?php else: ?>
    <div class="overflow-x-auto">
      <table class="w-full text-left text-xs">
        <thead>
          <tr class="border-b border-slate-200 bg-slate-50/70 text-[11px] font-extrabold uppercase tracking-wide text-slate-500">
            <th class="px-3 py-3">Code</th>
            <th class="px-3 py-3">Discount</th>
            <th class="px-3 py-3">Scope</th>
            <th class="px-3 py-3">Usage</th>
            <th class="px-3 py-3">Status</th>
            <th class="px-3 py-3 text-right">Actions</th>
          </tr>
        </thead>
        <tbody id="couponsTbody" class="divide-y divide-slate-100">
          <?php foreach ($coupons as $c):
            $isExpired = !empty($c['valid_until']) && strtotime((string) $c['valid_until']) < $nowTs;
            $rawStatus = (string) ($c['status'] ?? 'inactive');
            $isActive = $rawStatus === 'active';
            $cSource = (string) ($c['source'] ?? 'admin');
            if ($rawStatus === 'used') {
                $statusKey = 'used';
                $badgeCls = 'bg-sky-50 text-sky-700 border border-sky-200';
                $badgeText = 'Used';
            } elseif ($rawStatus === 'cancelled') {
                $statusKey = 'cancelled';
                $badgeCls = 'bg-rose-50 text-rose-700 border border-rose-200';
                $badgeText = 'Cancelled';
            } elseif ($isExpired) {
                $statusKey = 'expired';
                $badgeCls = 'bg-red-50 text-red-700 border border-red-200';
                $badgeText = 'Expired';
            } elseif ($isActive) {
                $statusKey = 'active';
                $badgeCls = 'bg-emerald-50 text-emerald-700 border border-emerald-200';
                $badgeText = 'Active';
            } else {
                $statusKey = 'inactive';
                $badgeCls = 'bg-slate-100 text-slate-600 border border-slate-200';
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
            $subParts = [];
            if ($c['max_discount_amount'] !== null) {
                $subParts[] = 'Max ₹' . number_format((float) $c['max_discount_amount'], 0);
            }
            if ((float) $c['min_order_amount'] > 0) {
                $subParts[] = 'Min ₹' . number_format((float) $c['min_order_amount'], 0);
            }
          ?>
            <tr class="coupon-row hover:bg-slate-50/80 transition"
                data-code="<?= htmlspecialchars(strtolower((string) $c['code']), ENT_QUOTES, 'UTF-8') ?>"
                data-source="<?= htmlspecialchars($cSource, ENT_QUOTES, 'UTF-8') ?>"
                data-status="<?= $statusKey ?>">
              <td class="px-3 py-3.5">
                <div class="flex items-center gap-1.5">
                  <span class="rounded-lg bg-emerald-50 border border-emerald-200 px-2.5 py-1 font-mono font-extrabold text-[#0A3D2E]">
                    <?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?>
                  </span>
                  <button type="button" onclick="copyCouponCode('<?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?>', this)"
                          title="Copy code"
                          class="rounded-lg border border-slate-200 bg-white px-2 py-1 text-[10px] font-bold text-slate-600 hover:bg-slate-100 transition">
                    Copy
                  </button>
                </div>
                <?php if (!empty($c['valid_until'])): ?>
                  <div class="mt-1 text-[10px] text-slate-400">Exp: <?= date('d M Y', strtotime((string) $c['valid_until'])) ?></div>
                <?php endif; ?>
              </td>
              <td class="px-3 py-3.5">
                <span class="inline-block rounded-md bg-orange-50 px-2 py-0.5 font-extrabold text-[#F97316]">
                  <?= htmlspecialchars($discLabel, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if (!empty($subParts)): ?>
                  <div class="mt-1 text-[10px] font-medium text-slate-500"><?= htmlspecialchars(implode(' • ', $subParts), ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
              </td>
              <td class="px-3 py-3.5">
                <span class="inline-block rounded-lg bg-slate-100 px-2.5 py-1 text-[11px] font-bold text-slate-700">
                  <?= htmlspecialchars($scopeText, ENT_QUOTES, 'UTF-8') ?>
                </span>
                <?php if ($cSource === 'referral_points'): ?>
                  <div class="mt-1 text-[10px] font-bold text-indigo-700">
                    Referral (<?= (int) ($c['points_spent'] ?? 0) ?> pts)
                    <?php if (!empty($c['owner_name'])): ?>&bull; <?= htmlspecialchars((string) $c['owner_name'], ENT_QUOTES, 'UTF-8') ?><?php endif; ?>
                  </div>
                <?php endif; ?>
                <?php if (!empty($c['order_number'])): ?>
                  <div class="mt-0.5 text-[10px] font-mono text-slate-500">Order: <?= htmlspecialchars((string) $c['order_number'], ENT_QUOTES, 'UTF-8') ?></div>
                <?php endif; ?>
              </td>
              <td class="px-3 py-3.5 min-w-[120px]">
                <div class="font-bold text-slate-800"><?= $used ?> / <?= $limit !== null ? $limit : '∞' ?></div>
                <?php if ($limit !== null): ?>
                  <div class="mt-1.5 h-1.5 w-full rounded-full bg-slate-200 overflow-hidden">
                    <div class="h-full rounded-full bg-[#F97316]" style="width: <?= $pct ?>%"></div>
                  </div>
                <?php endif; ?>
              </td>
              <td class="px-3 py-3.5">
                <span class="inline-block rounded-full px-2.5 py-0.5 text-[10px] font-extrabold uppercase <?= $badgeCls ?>">
                  <?= $badgeText ?>
                </span>
              </td>
              <td class="px-3 py-3.5 text-right whitespace-nowrap space-x-1">
                <a href="coupons.php?edit=<?= (int) $c['id'] ?>"
                   class="inline-block rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-slate-700 hover:bg-slate-100 transition">Edit</a>
                <form method="POST" class="inline">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="toggle_status">
                  <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-bold text-[#0A3D2E] hover:bg-emerald-50 transition">
                    <?= $isActive ? 'Disable' : 'Enable' ?>
                  </button>
                </form>
                <?php if ($cSource === 'referral_points' && $rawStatus === 'active' && $used === 0): ?>
                  <form method="POST" class="inline" onsubmit="return confirm('Cancel <?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?> and refund <?= (int) ($c['points_spent'] ?? 0) ?> pts?')">
                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
                    <input type="hidden" name="action" value="cancel_refund_coupon">
                    <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                    <button type="submit" class="rounded-lg border border-rose-200 bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 hover:bg-rose-100 transition">Cancel &amp; Refund</button>
                  </form>
                <?php endif; ?>
                <form method="POST" class="inline" onsubmit="return confirm('Delete coupon <?= htmlspecialchars((string) $c['code'], ENT_QUOTES, 'UTF-8') ?>?')">
                  <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
                  <input type="hidden" name="action" value="delete_coupon">
                  <input type="hidden" name="coupon_id" value="<?= (int) $c['id'] ?>">
                  <button type="submit" class="rounded-lg border border-red-200 bg-red-50 px-2.5 py-1 text-[11px] font-bold text-red-700 hover:bg-red-100 transition">Delete</button>
                </form>
              </td>
            </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <div id="couponsEmptyFilter" class="hidden py-10 text-center text-xs font-semibold text-slate-400">
      No coupons match your current search or filter.
    </div>
  <?php endif; ?>
</section>

<!-- Create / Edit Coupon Modal -->
<div id="couponModal" class="<?= $editCoupon ? 'flex' : 'hidden' ?> fixed inset-0 z-50 items-center justify-center bg-slate-950/50 p-4 backdrop-blur-xs">
  <div class="w-full max-w-2xl max-h-[92vh] overflow-y-auto rounded-2xl bg-white p-6 shadow-2xl">
    <div class="mb-5 flex items-center justify-between border-b border-slate-100 pb-3.5">
      <div>
        <h2 class="text-lg font-extrabold text-[#0A3D2E]">
          <?= $editCoupon ? 'Edit Coupon: ' . htmlspecialchars($editCoupon['code'], ENT_QUOTES, 'UTF-8') : 'Create New Coupon' ?>
        </h2>
        <p class="text-xs text-slate-500">Configure discount rules, usage caps, validity dates, and course/pass scope.</p>
      </div>
      <div class="flex items-center gap-2">
        <?php if ($editCoupon): ?>
          <a href="coupons.php" class="rounded-lg bg-slate-100 px-3 py-1.5 text-xs font-bold text-slate-600 hover:bg-slate-200">+ New Instead</a>
        <?php endif; ?>
        <button type="button" onclick="closeCouponModal()" class="rounded-lg p-1.5 text-lg font-bold text-slate-400 hover:bg-slate-100 hover:text-slate-700">&times;</button>
      </div>
    </div>

    <form method="POST" data-lock-form="<?= !empty($editCoupon) ? 'true' : 'false' ?>" data-lock-label="✎ Edit Coupon" class="space-y-5 text-xs">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken ?? '', ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="save_coupon">
      <input type="hidden" name="coupon_id" value="<?= (int) ($editCoupon['id'] ?? 0) ?>">

      <!-- Group 1: Code & Status -->
      <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
        <div class="sm:col-span-2">
          <label class="mb-1.5 block font-bold text-slate-700">Coupon Code <span class="text-red-500">*</span></label>
          <div class="flex items-center rounded-xl border border-slate-300 bg-white overflow-hidden focus-within:border-[#0A3D2E]">
            <input id="couponCodeField" name="code" required maxlength="32"
                   value="<?= htmlspecialchars((string) ($editCoupon['code'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="e.g. PYQ50 or UPSC2026"
                   class="min-w-0 flex-1 px-3.5 py-2.5 font-extrabold uppercase tracking-wider text-[#0A3D2E] outline-none">
            <button type="button" onclick="generateCouponCode()"
                    class="m-1 shrink-0 rounded-lg bg-[#0A3D2E] hover:bg-emerald-900 px-3 py-1.5 text-[11px] font-bold text-white transition">
              Generate
            </button>
          </div>
        </div>
        <div>
          <label class="mb-1.5 block font-bold text-slate-700">Status</label>
          <select name="status" class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
            <option value="active" <?= ($editCoupon['status'] ?? 'active') === 'active' ? 'selected' : '' ?>>Active</option>
            <option value="inactive" <?= ($editCoupon['status'] ?? '') === 'inactive' ? 'selected' : '' ?>>Inactive</option>
          </select>
        </div>
      </div>

      <!-- Group 2: Discount Rules -->
      <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 space-y-3">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Discount Rules</div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block font-bold text-slate-700">Discount Type</label>
            <?php $curType = ($editCoupon['discount_type'] ?? 'percentage') === 'flat' ? 'flat' : 'percentage'; ?>
            <select id="discountTypeSelect" name="discount_type" onchange="toggleMaxCap()"
                    class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
              <option value="percentage" <?= $curType === 'percentage' ? 'selected' : '' ?>>Percentage (%)</option>
              <option value="flat" <?= $curType === 'flat' ? 'selected' : '' ?>>Flat (₹)</option>
            </select>
          </div>
          <div>
            <label class="mb-1 block font-bold text-slate-700">Discount Value <span class="text-red-500">*</span></label>
            <input name="discount_value" type="number" step="0.01" min="0.01" required
                   value="<?= htmlspecialchars((string) ($editCoupon['discount_value'] ?? '20'), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 font-bold outline-none focus:border-[#0A3D2E]">
          </div>
          <div id="maxDiscountWrap">
            <label class="mb-1 block font-bold text-slate-700">Max Discount Cap (₹)</label>
            <input name="max_discount_amount" type="number" step="0.01" min="0"
                   value="<?= htmlspecialchars((string) ($editCoupon['max_discount_amount'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Optional (e.g. 200)"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-[#0A3D2E]">
          </div>
          <div>
            <label class="mb-1 block font-bold text-slate-700">Min Order Amount (₹)</label>
            <input name="min_order_amount" type="number" step="0.01" min="0"
                   value="<?= htmlspecialchars((string) ($editCoupon['min_order_amount'] ?? '0'), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-[#0A3D2E]">
          </div>
        </div>
      </div>

      <!-- Group 3: Limits & Validity -->
      <div class="rounded-xl border border-slate-200 bg-slate-50/60 p-4 space-y-3">
        <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-500">Limits &amp; Validity</div>
        <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
          <div>
            <label class="mb-1 block font-bold text-slate-700">Total Usage Limit</label>
            <input name="usage_limit" type="number" min="1"
                   value="<?= htmlspecialchars((string) ($editCoupon['usage_limit'] ?? ''), ENT_QUOTES, 'UTF-8') ?>"
                   placeholder="Blank = Unlimited"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-[#0A3D2E]">
          </div>
          <div>
            <label class="mb-1 block font-bold text-slate-700">Per-User Limit</label>
            <input name="per_user_limit" type="number" min="1" required
                   value="<?= htmlspecialchars((string) ($editCoupon['per_user_limit'] ?? '1'), ENT_QUOTES, 'UTF-8') ?>"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-[#0A3D2E]">
          </div>
          <div>
            <label class="mb-1 block font-bold text-slate-700">Valid From</label>
            <input name="valid_from" type="date"
                   value="<?= !empty($editCoupon['valid_from']) ? date('Y-m-d', strtotime((string) $editCoupon['valid_from'])) : '' ?>"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-[#0A3D2E]">
          </div>
          <div>
            <label class="mb-1 block font-bold text-slate-700">Valid Until (Expiry)</label>
            <input name="valid_until" type="date"
                   value="<?= !empty($editCoupon['valid_until']) ? date('Y-m-d', strtotime((string) $editCoupon['valid_until'])) : '' ?>"
                   class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2.5 outline-none focus:border-[#0A3D2E]">
          </div>
        </div>
      </div>

      <!-- Group 4: Applicable Scope -->
      <div class="space-y-3">
        <div>
          <label class="mb-1.5 block font-bold text-slate-700">Applicable Scope</label>
          <?php
            $curScope = (string) ($editCoupon['applicable_scope'] ?? 'all');
            $selectedIds = parseApplicableIds($editCoupon['applicable_ids'] ?? null);
          ?>
          <select id="scopeSelect" name="applicable_scope" onchange="toggleScopeIds()"
                  class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2.5 font-semibold outline-none focus:border-[#0A3D2E]">
            <option value="all" <?= $curScope === 'all' ? 'selected' : '' ?>>All Courses &amp; Pass Plans</option>
            <option value="sub_exam" <?= $curScope === 'sub_exam' ? 'selected' : '' ?>>Specific Sub-Exam Courses</option>
            <option value="pass" <?= $curScope === 'pass' ? 'selected' : '' ?>>PYQLAB Pass Plans Only</option>
          </select>
        </div>

        <div id="scopeCoursesBox" class="<?= $curScope === 'sub_exam' ? '' : 'hidden' ?> rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2.5">
          <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="text-[11px] font-bold text-slate-600">Select Sub-Exam Courses (leave unchecked for all courses):</span>
            <input id="scopeCourseSearch" type="search" oninput="filterScopeCourses()" placeholder="Filter courses..."
                   class="w-44 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] outline-none focus:border-[#0A3D2E]">
          </div>
          <?php if (empty($coursesList)): ?>
            <div class="py-2 text-xs text-slate-500 italic">No active sub-exam courses found in the database.</div>
          <?php else: ?>
            <div id="scopeCoursesGrid" class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-44 overflow-y-auto pr-1">
              <?php foreach ($coursesList as $cr):
                $cid = (string) (int) $cr['id'];
                $chk = ($curScope === 'sub_exam' && in_array($cid, $selectedIds, true)) ? 'checked' : '';
                $labelTxt = (string) $cr['title'] . ' (₹' . number_format((float) $cr['price_inr'], 0) . ')';
              ?>
                <label data-course-name="<?= htmlspecialchars(strtolower($labelTxt), ENT_QUOTES, 'UTF-8') ?>"
                       class="scope-course-item flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-700 cursor-pointer hover:border-emerald-700/40">
                  <input type="checkbox" name="applicable_ids[]" value="<?= htmlspecialchars($cid, ENT_QUOTES, 'UTF-8') ?>" <?= $chk ?> class="rounded text-[#0A3D2E] shrink-0">
                  <span class="truncate"><?= htmlspecialchars($labelTxt, ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>

        <div id="scopePlansBox" class="<?= $curScope === 'pass' ? '' : 'hidden' ?> rounded-xl border border-slate-200 bg-slate-50 p-3.5 space-y-2 max-h-44 overflow-y-auto">
          <div class="text-[11px] font-bold text-slate-600">Select Pass Plans (leave unchecked for all plans):</div>
          <?php if (empty($plansList)): ?>
            <div class="py-2 text-xs text-slate-500 italic">No active pass plans found in the database.</div>
          <?php else: ?>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
              <?php foreach ($plansList as $pl):
                $pid = (string) (int) $pl['id'];
                $chk = ($curScope === 'pass' && in_array($pid, $selectedIds, true)) ? 'checked' : '';
              ?>
                <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-2 text-xs text-slate-700 cursor-pointer hover:border-emerald-700/40">
                  <input type="checkbox" name="applicable_ids[]" value="<?= htmlspecialchars($pid, ENT_QUOTES, 'UTF-8') ?>" <?= $chk ?> class="rounded text-[#0A3D2E] shrink-0">
                  <span class="truncate"><?= htmlspecialchars((string) $pl['name'] . ' (₹' . number_format((float) $pl['price_inr'], 0) . ')', ENT_QUOTES, 'UTF-8') ?></span>
                </label>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        </div>
      </div>

      <div class="flex items-center justify-end gap-3 border-t border-slate-100 pt-4">
        <button type="button" onclick="closeCouponModal()" class="rounded-xl border border-slate-200 bg-white px-5 py-2.5 font-bold text-slate-600 hover:bg-slate-50 transition">
          Cancel
        </button>
        <button type="submit" class="rounded-xl bg-[#F97316] hover:bg-orange-600 px-6 py-2.5 text-xs sm:text-sm font-extrabold text-white shadow-sm transition">
          <?= $editCoupon ? 'Update Coupon' : 'Create Coupon Code' ?>
        </button>
      </div>
    </form>
  </div>
</div>

<script>
  let couponStatusFilter = 'all';

  function openCouponModal() {
    const m = document.getElementById('couponModal');
    m.classList.remove('hidden');
    m.classList.add('flex');
  }

  function closeCouponModal() {
    <?php if ($editCoupon): ?>
      window.location.href = 'coupons.php';
    <?php else: ?>
      const m = document.getElementById('couponModal');
      m.classList.add('hidden');
      m.classList.remove('flex');
    <?php endif; ?>
  }

  function setCouponFilter(status) {
    couponStatusFilter = status;
    document.querySelectorAll('#couponStatusPills .cf-pill').forEach(btn => {
      const act = btn.getAttribute('data-cf') === status;
      btn.className = act
        ? 'cf-pill rounded-lg bg-[#0A3D2E] px-3 py-1 text-white transition'
        : 'cf-pill rounded-lg px-3 py-1 text-slate-600 hover:text-slate-900 transition';
    });
    filterCouponsTable();
  }

  function filterCouponsTable() {
    const q = (document.getElementById('couponSearchInput')?.value || '').trim().toLowerCase();
    const src = document.getElementById('couponSourceFilter')?.value || 'all';
    let vis = 0;
    document.querySelectorAll('#couponsTbody .coupon-row').forEach(row => {
      const codeOk = !q || (row.dataset.code || '').includes(q);
      const stOk = couponStatusFilter === 'all' || row.dataset.status === couponStatusFilter;
      const srcOk = src === 'all' || (row.dataset.source || 'admin') === src;
      const show = codeOk && stOk && srcOk;
      row.classList.toggle('hidden', !show);
      if (show) vis++;
    });
    document.getElementById('couponsEmptyFilter')?.classList.toggle('hidden', vis > 0);
  }

  function filterScopeCourses() {
    const q = (document.getElementById('scopeCourseSearch')?.value || '').trim().toLowerCase();
    document.querySelectorAll('#scopeCoursesGrid .scope-course-item').forEach(el => {
      el.classList.toggle('hidden', q !== '' && !(el.dataset.courseName || '').includes(q));
    });
  }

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
    const coursesBox = document.getElementById('scopeCoursesBox');
    const plansBox = document.getElementById('scopePlansBox');
    const showCourses = (scope === 'sub_exam');
    const showPlans = (scope === 'pass');
    coursesBox.classList.toggle('hidden', !showCourses);
    plansBox.classList.toggle('hidden', !showPlans);
    coursesBox.querySelectorAll('input[type="checkbox"]').forEach(cb => { cb.disabled = !showCourses; });
    plansBox.querySelectorAll('input[type="checkbox"]').forEach(cb => { cb.disabled = !showPlans; });
  }
  window.addEventListener('DOMContentLoaded', () => { toggleMaxCap(); toggleScopeIds(); });

  function copyCouponCode(code, btn) {
    if (navigator.clipboard) {
      navigator.clipboard.writeText(code).then(() => {
        const orig = btn.textContent;
        btn.textContent = 'Copied!';
        setTimeout(() => { btn.textContent = orig; }, 1200);
      });
    }
  }
</script>

<?php require_once __DIR__ . '/includes/admin_footer.php'; ?>
