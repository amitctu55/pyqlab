<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/ReferralService.php';

$sessionUser = requireAdminAuth();
$roleSlug = strtolower(trim((string) ($sessionUser['role_slug'] ?? '')));
$canManage = in_array($roleSlug, ['super_admin', 'admin'], true) || hasAdminPerm($sessionUser, 'manage_referrals');
if (!$canManage) {
    renderAdmin403Page('manage_referrals');
}

$tab = trim((string) ($_GET['tab'] ?? 'payouts'));
if (!in_array($tab, ['settings', 'payouts', 'wallets', 'activity', 'coupons'], true)) {
    $tab = 'payouts';
}

$flashOk = '';
$flashErr = '';
$adminId = (int) $sessionUser['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = (string) ($_POST['csrf_token'] ?? '');
    if (!pyqlab_verify_csrf($submittedCsrf)) {
        $flashErr = 'Invalid security token. Please refresh and try again.';
    } else {
        $action = trim((string) ($_POST['action'] ?? ''));
        try {
            if ($action === 'save_settings') {
                $tab = 'settings';
                $isEnabled = !empty($_POST['is_enabled']) ? 1 : 0;
                $signupPts = max(0, (int) ($_POST['signup_bonus_points'] ?? 0));
                $refPurchasePts = max(0, (int) ($_POST['referrer_purchase_points'] ?? 0));
                $rewardType = ($_POST['purchase_reward_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
                $rewardPct = round(max(0.0, min(100.0, (float) ($_POST['purchase_reward_percent'] ?? 10.00))), 2);
                $rewardBase = ($_POST['purchase_reward_base'] ?? 'net_paid') === 'subtotal' ? 'subtotal' : 'net_paid';
                $minRewardOrder = max(0.0, (float) ($_POST['min_reward_order_amount'] ?? 0.00));
                $maxRewardPts = max(0, (int) ($_POST['max_reward_points'] ?? 0));
                $refereeDisc = max(0.0, min(100.0, (float) ($_POST['referee_discount_percent'] ?? 0)));
                $refereeBonus = max(0, (int) ($_POST['referee_bonus_points'] ?? 0));
                $pointVal = max(0.01, (float) ($_POST['point_value_inr'] ?? 1.00));
                $minRedeemPts = max(0, (int) ($_POST['min_redeem_points'] ?? 10));
                $minCouponPts = max(1, (int) ($_POST['min_coupon_points'] ?? 10));
                $couponExpiryDays = max(0, (int) ($_POST['coupon_expiry_days'] ?? 30));
                $maxDiscPct = max(0.0, min(100.0, (float) ($_POST['max_discount_percent'] ?? 50.00)));
                $triggerEvent = ($_POST['trigger_event'] ?? 'first_purchase') === 'signup' ? 'signup' : 'first_purchase';
                $minPayout = max(1.0, (float) ($_POST['min_payout_amount'] ?? 200.00));
                $maxOrderPts = max(0, (int) ($_POST['max_points_per_order'] ?? 200));

                $upd = $pdo->prepare(
                    'UPDATE referral_settings
                     SET is_enabled = ?, signup_bonus_points = ?, referrer_purchase_points = ?,
                         purchase_reward_type = ?, purchase_reward_percent = ?, purchase_reward_base = ?,
                         min_reward_order_amount = ?, max_reward_points = ?,
                         referee_discount_percent = ?, referee_bonus_points = ?, point_value_inr = ?,
                         min_redeem_points = ?, min_coupon_points = ?, coupon_expiry_days = ?,
                         max_discount_percent = ?, trigger_event = ?,
                         min_payout_amount = ?, max_points_per_order = ?, updated_by = ?
                     WHERE id = 1'
                );
                $upd->execute([
                    $isEnabled, $signupPts, $refPurchasePts,
                    $rewardType, $rewardPct, $rewardBase,
                    $minRewardOrder, $maxRewardPts,
                    $refereeDisc, $refereeBonus, $pointVal,
                    $minRedeemPts, $minCouponPts, $couponExpiryDays,
                    $maxDiscPct, $triggerEvent,
                    $minPayout, $maxOrderPts, $adminId,
                ]);

                AuditService::logActivity($pdo, $adminId, $roleSlug, 'referral.settings_updated', "Updated referral settings (enabled={$isEnabled}, type={$rewardType}, pct={$rewardPct}%, fixed={$refPurchasePts}, cap={$maxRewardPts}, point_val=₹{$pointVal})");
                $flashOk = 'Referral settings updated successfully.';
            } elseif ($action === 'process_payout') {
                $tab = 'payouts';
                $payoutId = (int) ($_POST['payout_id'] ?? 0);
                $pAction = trim((string) ($_POST['payout_action'] ?? ''));
                $txRef = trim((string) ($_POST['transaction_ref'] ?? ''));
                $note = trim((string) ($_POST['admin_note'] ?? ''));
                ReferralService::processPayout($pdo, $payoutId, $pAction, $adminId, $txRef, $note);
                $flashOk = "Payout #{$payoutId} updated ({$pAction}).";
            } elseif ($action === 'adjust_wallet') {
                $tab = 'wallets';
                $targetUid = (int) ($_POST['user_id'] ?? 0);
                $adjType = trim((string) ($_POST['adj_type'] ?? 'credit'));
                $adjPts = (int) ($_POST['points'] ?? 0);
                $adjNote = trim((string) ($_POST['note'] ?? ''));
                if ($adjNote === '') {
                    throw new InvalidArgumentException('A reason / note is required for manual point adjustments.');
                }
                $res = ReferralService::adjustPoints($pdo, $targetUid, $adjType, $adjPts, 'admin_adjustment', 'admin:' . $adminId, $adjNote, $adminId);
                AuditService::dispatchNotification($pdo, [
                    'user_id' => $targetUid,
                    'role' => 'student',
                    'channel' => 'in_app',
                    'title' => $adjType === 'credit' ? 'Referral Points Credited' : 'Referral Points Adjusted',
                    'message' => ucfirst($adjType) . " of {$adjPts} referral points by Admin: {$adjNote} (Balance: {$res['balance_after']} pts).",
                    'action_url' => 'student.php#referralSection',
                    'actor_user_id' => $adminId,
                    'mirror_activity' => false,
                ]);
                AuditService::logActivity($pdo, $adminId, $roleSlug, 'referral.manual_adjustment', "Manual {$adjType} of {$adjPts} pts for User #{$targetUid}: {$adjNote}", true);
                $flashOk = "Wallet updated for User #{$targetUid} (New Balance: {$res['balance_after']} pts).";
            } elseif ($action === 'flag_referral') {
                $tab = 'activity';
                $refId = (int) ($_POST['referral_id'] ?? 0);
                $newStatus = ($_POST['new_status'] ?? 'flagged') === 'pending' ? 'pending' : 'flagged';
                if ($refId > 0) {
                    $pdo->prepare('UPDATE referrals SET status = ? WHERE id = ? AND status != "converted"')->execute([$newStatus, $refId]);
                    AuditService::logActivity($pdo, $adminId, $roleSlug, 'referral.status_changed', "Referral #{$refId} marked {$newStatus}");
                    $flashOk = "Referral #{$refId} updated to {$newStatus}.";
                }
            } elseif ($action === 'approve_referral') {
                $tab = 'activity';
                $refId = (int) ($_POST['referral_id'] ?? 0);
                ReferralService::approvePendingReferral($pdo, $refId, $adminId);
                $flashOk = "Referral #{$refId} approved and reward points credited.";
            } elseif ($action === 'reject_referral') {
                $tab = 'activity';
                $refId = (int) ($_POST['referral_id'] ?? 0);
                ReferralService::rejectPendingReferral($pdo, $refId, $adminId, 'Rejected by admin');
                $flashOk = "Referral #{$refId} rejected.";
            } elseif ($action === 'cancel_refund_coupon') {
                $tab = 'coupons';
                $cid = (int) ($_POST['coupon_id'] ?? 0);
                ReferralService::cancelAndRefundReferralCoupon($pdo, $cid, $adminId, trim((string) ($_POST['reason'] ?? 'Cancelled by admin')));
                $flashOk = "Referral coupon #{$cid} cancelled and points refunded.";
            }
        } catch (Throwable $e) {
            $flashErr = $e->getMessage();
        }
    }
}

$pageTitle = 'Referral, Points & Payout Manager | PYQLAB Admin';
require_once __DIR__ . '/includes/admin_header.php';

$settings = ReferralService::getSettings($pdo);

// KPIs
$kpi = [
    'total_referrals' => (int) $pdo->query('SELECT COUNT(*) FROM referrals')->fetchColumn(),
    'converted_referrals' => (int) $pdo->query("SELECT COUNT(*) FROM referrals WHERE status = 'converted'")->fetchColumn(),
    'total_points_issued' => (int) $pdo->query("SELECT COALESCE(SUM(points), 0) FROM referral_point_ledger WHERE type = 'credit'")->fetchColumn(),
    'total_points_redeemed' => (int) $pdo->query("SELECT COALESCE(SUM(points), 0) FROM referral_point_ledger WHERE type = 'debit'")->fetchColumn(),
    'pending_payouts_inr' => (float) $pdo->query("SELECT COALESCE(SUM(amount_inr), 0) FROM referral_payouts WHERE status IN ('pending', 'approved')")->fetchColumn(),
    'total_paid_inr' => (float) $pdo->query("SELECT COALESCE(SUM(amount_inr), 0) FROM referral_payouts WHERE status = 'paid'")->fetchColumn(),
];
$conversionRate = $kpi['total_referrals'] > 0 ? round(($kpi['converted_referrals'] / $kpi['total_referrals']) * 100, 1) : 0.0;

// Tab-specific queries
$payoutFilter = trim((string) ($_GET['pstatus'] ?? 'all'));
$payoutRows = [];
if ($tab === 'payouts') {
    $where = '1=1';
    $params = [];
    if (in_array($payoutFilter, ['pending', 'approved', 'paid', 'rejected'], true)) {
        $where = 'rp.status = ?';
        $params[] = $payoutFilter;
    }
    $pStmt = $pdo->prepare(
        "SELECT rp.*, u.full_name, u.email, u.phone
         FROM referral_payouts rp
         JOIN users u ON u.id = rp.user_id
         WHERE {$where}
         ORDER BY FIELD(rp.status, 'pending', 'approved', 'paid', 'rejected'), rp.id DESC
         LIMIT 100"
    );
    $pStmt->execute($params);
    $payoutRows = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$walletQ = trim((string) ($_GET['wq'] ?? ''));
$walletRows = [];
if ($tab === 'wallets') {
    $wWhere = '1=1';
    $wParams = [];
    if ($walletQ !== '') {
        $like = '%' . $walletQ . '%';
        $wWhere = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ? OR u.referral_code LIKE ?)';
        array_push($wParams, $like, $like, $like, $like);
    }
    $wStmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.email, u.phone, u.referral_code,
                COALESCE((SELECT COUNT(*) FROM referrals r WHERE r.referrer_id = u.id), 0) AS total_referrals,
                COALESCE((SELECT SUM(points) FROM referral_point_ledger l WHERE l.user_id = u.id AND l.type = 'credit'), 0) AS total_earned,
                COALESCE((SELECT SUM(points) FROM referral_point_ledger l WHERE l.user_id = u.id AND l.type = 'debit'), 0) AS total_redeemed,
                COALESCE((SELECT balance_after FROM referral_point_ledger l WHERE l.user_id = u.id ORDER BY l.id DESC LIMIT 1), 0) AS current_balance
         FROM users u
         WHERE {$wWhere}
         ORDER BY current_balance DESC, total_referrals DESC, u.id DESC
         LIMIT 100"
    );
    $wStmt->execute($wParams);
    $walletRows = $wStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$actStatus = trim((string) ($_GET['rstatus'] ?? 'all'));
$actQ = trim((string) ($_GET['rq'] ?? ''));
$referralRows = [];
if ($tab === 'activity') {
    $rWhere = ['1=1'];
    $rParams = [];
    if (in_array($actStatus, ['pending', 'converted', 'flagged'], true)) {
        $rWhere[] = 'r.status = ?';
        $rParams[] = $actStatus;
    }
    if ($actQ !== '') {
        $like = '%' . $actQ . '%';
        $rWhere[] = '(r.referral_code LIKE ? OR r.ip_address LIKE ? OR rr.full_name LIKE ? OR rr.email LIKE ? OR re.full_name LIKE ? OR re.email LIKE ?)';
        array_push($rParams, $like, $like, $like, $like, $like, $like);
    }
    $rSql = 'SELECT r.*, rr.full_name AS referrer_name, rr.email AS referrer_email, re.full_name AS referee_name, re.email AS referee_email
             FROM referrals r
             JOIN users rr ON rr.id = r.referrer_id
             JOIN users re ON re.id = r.referee_id
             WHERE ' . implode(' AND ', $rWhere) . '
             ORDER BY r.id DESC LIMIT 150';
    $rStmt = $pdo->prepare($rSql);
    $rStmt->execute($rParams);
    $referralRows = $rStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}

$couponStatusFilter = trim((string) ($_GET['cstatus'] ?? 'all'));
$refCouponRows = [];
if ($tab === 'coupons') {
    $cWhere = ["c.source = 'referral_points'"];
    $cParams = [];
    if (in_array($couponStatusFilter, ['active', 'used', 'expired', 'cancelled'], true)) {
        if ($couponStatusFilter === 'expired') {
            $cWhere[] = "(c.status = 'expired' OR (c.status = 'active' AND c.valid_until IS NOT NULL AND c.valid_until < NOW()))";
        } else {
            $cWhere[] = 'c.status = ?';
            $cParams[] = $couponStatusFilter;
        }
    }
    $cSql = "SELECT c.*, u.full_name AS owner_name, u.email AS owner_email, o.order_number
             FROM coupons c
             LEFT JOIN users u ON u.id = c.owner_student_id
             LEFT JOIN orders o ON o.id = c.used_on_order_id
             WHERE " . implode(' AND ', $cWhere) . '
             ORDER BY c.id DESC LIMIT 150';
    $cStmt = $pdo->prepare($cSql);
    $cStmt->execute($cParams);
    $refCouponRows = $cStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
}
?>

<div class="space-y-6">
  <!-- Header -->
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-slate-900 tracking-tight">Referral, Points &amp; Payout Manager</h1>
      <p class="text-sm text-slate-500 mt-0.5">Configure referral rewards, process UPI/Bank payout requests, adjust user point wallets, and monitor anti-fraud logs.</p>
    </div>
    <div class="flex flex-wrap items-center gap-2">
      <?php foreach ([
        'payouts' => 'Payout Requests',
        'coupons' => 'Referral Coupons',
        'wallets' => 'User Points & Wallets',
        'activity' => 'Referral Activity Logs',
        'settings' => 'Referral Settings',
      ] as $tKey => $tLabel): ?>
        <a href="referrals.php?tab=<?= $tKey ?>"
           class="px-4 py-2 rounded-xl text-xs font-extrabold transition <?= $tab === $tKey ? 'bg-[#0F766E] text-white shadow-sm' : 'bg-white text-slate-700 border border-slate-200 hover:bg-slate-50' ?>">
          <?= htmlspecialchars($tLabel, ENT_QUOTES, 'UTF-8') ?>
        </a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if ($flashOk !== ''): ?>
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800"><?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
  <?php if ($flashErr !== ''): ?>
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>

  <!-- KPI Cards -->
  <div class="grid grid-cols-2 lg:grid-cols-5 gap-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Referrals</div>
      <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format($kpi['total_referrals']) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Converted Referrals</div>
      <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= number_format($kpi['converted_referrals']) ?> <span class="text-xs font-bold text-slate-400">(<?= $conversionRate ?>%)</span></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-indigo-600">Points Issued / Redeemed</div>
      <div class="text-xl font-extrabold text-indigo-700 mt-1"><?= number_format($kpi['total_points_issued']) ?> <span class="text-xs font-bold text-slate-400">/ <?= number_format($kpi['total_points_redeemed']) ?></span></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs">
      <div class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Pending Payouts (₹)</div>
      <div class="text-2xl font-extrabold text-amber-600 mt-1">₹<?= number_format($kpi['pending_payouts_inr'], 2) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs col-span-2 lg:col-span-1">
      <div class="text-[11px] font-bold uppercase tracking-wider text-teal-600">Total Paid Out (₹)</div>
      <div class="text-2xl font-extrabold text-[#0F766E] mt-1">₹<?= number_format($kpi['total_paid_inr'], 2) ?></div>
    </div>
  </div>

  <?php if ($tab === 'settings'): ?>
    <form method="POST" action="referrals.php?tab=settings" class="bg-white rounded-2xl border border-slate-200 p-6 shadow-2xs max-w-3xl space-y-5">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="save_settings">

      <div class="flex items-center justify-between border-b border-slate-100 pb-4">
        <div>
          <h2 class="text-base font-extrabold text-slate-900">Referral Program Configuration</h2>
          <p class="text-xs text-slate-500">Control reward rates, point-to-rupee conversion, and payout thresholds.</p>
        </div>
        <label class="inline-flex items-center gap-2 text-xs font-extrabold text-slate-800 cursor-pointer">
          <input type="checkbox" name="is_enabled" value="1" <?= (int) $settings['is_enabled'] === 1 ? 'checked' : '' ?> class="w-4 h-4 accent-[#0F766E]">
          Program Enabled
        </label>
      </div>

      <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
        <div>
          <label class="block font-bold text-slate-600 mb-1">Signup Bonus Points (Referee)</label>
          <input type="number" name="signup_bonus_points" min="0" value="<?= (int) $settings['signup_bonus_points'] ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Purchase Reward Type</label>
          <select name="purchase_reward_type" id="setRewardType" onchange="updateRewardPreview()" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold bg-white">
            <option value="percentage" <?= ($settings['purchase_reward_type'] ?? 'percentage') === 'percentage' ? 'selected' : '' ?>>Percentage of Paid Order (%)</option>
            <option value="fixed" <?= ($settings['purchase_reward_type'] ?? '') === 'fixed' ? 'selected' : '' ?>>Fixed Points Per Order</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Purchase Reward Percentage (%)</label>
          <input type="number" step="0.01" min="0" max="100" name="purchase_reward_percent" id="setRewardPct" oninput="updateRewardPreview()" value="<?= htmlspecialchars((string) ($settings['purchase_reward_percent'] ?? '10.00'), ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Referrer Fixed Points (when Fixed)</label>
          <input type="number" min="0" name="referrer_purchase_points" id="setFixedPts" oninput="updateRewardPreview()" value="<?= (int) $settings['referrer_purchase_points'] ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Reward Calculation Base</label>
          <select name="purchase_reward_base" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold bg-white">
            <option value="net_paid" <?= ($settings['purchase_reward_base'] ?? 'net_paid') === 'net_paid' ? 'selected' : '' ?>>Net Paid Amount (After Discounts)</option>
            <option value="subtotal" <?= ($settings['purchase_reward_base'] ?? '') === 'subtotal' ? 'selected' : '' ?>>Order Subtotal (Before Discounts)</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Max Reward Points Cap / Order (0 = No Cap)</label>
          <input type="number" min="0" name="max_reward_points" id="setMaxCap" oninput="updateRewardPreview()" value="<?= (int) ($settings['max_reward_points'] ?? 0) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Min Order Amount for Reward (₹)</label>
          <input type="number" step="0.01" min="0" name="min_reward_order_amount" value="<?= htmlspecialchars((string) ($settings['min_reward_order_amount'] ?? '0.00'), ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div class="sm:col-span-2 p-3 rounded-xl bg-teal-50/70 border border-teal-200 text-xs font-bold text-[#0F766E]" id="rewardCalcPreview"></div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Referee Bonus Points on First Purchase</label>
          <input type="number" name="referee_bonus_points" min="0" value="<?= (int) $settings['referee_bonus_points'] ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Referee Discount % (Optional)</label>
          <input type="number" step="0.01" min="0" max="100" name="referee_discount_percent" value="<?= htmlspecialchars((string) $settings['referee_discount_percent'], ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Point Value (1 Point = ₹)</label>
          <input type="number" step="0.01" min="0.01" name="point_value_inr" id="setPointVal" oninput="updateRewardPreview()" value="<?= htmlspecialchars((string) $settings['point_value_inr'], ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Minimum Payout Amount (₹)</label>
          <input type="number" step="0.01" min="1" name="min_payout_amount" value="<?= htmlspecialchars((string) $settings['min_payout_amount'], ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Max Points Redeemable Per Order</label>
          <input type="number" min="0" name="max_points_per_order" value="<?= (int) $settings['max_points_per_order'] ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Min Redeem Points Threshold</label>
          <input type="number" min="0" name="min_redeem_points" value="<?= (int) ($settings['min_redeem_points'] ?? 10) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Min Points to Generate Coupon</label>
          <input type="number" min="1" name="min_coupon_points" value="<?= (int) ($settings['min_coupon_points'] ?? 10) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Referral Coupon Expiry (Days, 0 = Never)</label>
          <input type="number" min="0" name="coupon_expiry_days" value="<?= (int) ($settings['coupon_expiry_days'] ?? 30) ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Max Checkout Discount (%)</label>
          <input type="number" step="0.01" min="0" max="100" name="max_discount_percent" value="<?= htmlspecialchars((string) ($settings['max_discount_percent'] ?? '50.00'), ENT_QUOTES, 'UTF-8') ?>" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
        <div class="sm:col-span-2">
          <label class="block font-bold text-slate-600 mb-1">Reward Trigger Event</label>
          <select name="trigger_event" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold bg-white">
            <option value="first_purchase" <?= ($settings['trigger_event'] ?? 'first_purchase') === 'first_purchase' ? 'selected' : '' ?>>First Verified Purchase (Recommended)</option>
            <option value="signup" <?= ($settings['trigger_event'] ?? '') === 'signup' ? 'selected' : '' ?>>Immediate on Verified Signup</option>
          </select>
        </div>
      </div>

      <div class="pt-2">
        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white text-xs font-extrabold transition">Save Settings</button>
      </div>
    </form>

  <?php elseif ($tab === 'payouts'): ?>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
      <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div class="text-xs font-extrabold text-slate-700">Withdrawal / Payout Requests</div>
        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
          <?php foreach (['all' => 'All', 'pending' => 'Pending', 'approved' => 'Approved', 'paid' => 'Paid', 'rejected' => 'Rejected'] as $fk => $fl): ?>
            <a href="referrals.php?tab=payouts&pstatus=<?= $fk ?>"
               class="px-3 py-1 rounded-lg <?= $payoutFilter === $fk ? 'bg-[#0F766E] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100' ?>">
              <?= $fl ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">ID &amp; Date</th>
              <th class="px-4 py-3">User</th>
              <th class="px-4 py-3">Amount / Pts</th>
              <th class="px-4 py-3">Method &amp; Details</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Actions</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$payoutRows): ?>
              <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400 font-semibold">No payout requests found.</td></tr>
            <?php else: foreach ($payoutRows as $pr): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-slate-500">
                  #<?= (int) $pr['id'] ?><br><?= htmlspecialchars((string) $pr['created_at'], ENT_QUOTES, 'UTF-8') ?>
                </td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) $pr['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $pr['email'], ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <div class="font-extrabold text-slate-900">₹<?= number_format((float) $pr['amount_inr'], 2) ?></div>
                  <div class="text-[11px] text-slate-500"><?= number_format((int) $pr['points_used']) ?> pts</div>
                </td>
                <td class="px-4 py-3 max-w-xs">
                  <span class="px-2 py-0.5 rounded bg-slate-100 text-slate-700 font-extrabold text-[10px] uppercase"><?= htmlspecialchars((string) $pr['payout_method'], ENT_QUOTES, 'UTF-8') ?></span>
                  <div class="text-slate-700 mt-1 break-words font-mono text-[11px]"><?= htmlspecialchars((string) $pr['payout_details'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php if (!empty($pr['transaction_ref'])): ?>
                    <div class="text-[11px] text-emerald-700 font-bold mt-0.5">UTR/Ref: <?= htmlspecialchars((string) $pr['transaction_ref'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                  <?php if (!empty($pr['admin_note'])): ?>
                    <div class="text-[11px] text-slate-500 mt-0.5">Note: <?= htmlspecialchars((string) $pr['admin_note'], ENT_QUOTES, 'UTF-8') ?></div>
                  <?php endif; ?>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <?php
                    $st = (string) $pr['status'];
                    $stCls = match ($st) {
                      'paid' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                      'approved' => 'bg-sky-50 text-sky-700 border-sky-200',
                      'rejected' => 'bg-rose-50 text-rose-700 border-rose-200',
                      default => 'bg-amber-50 text-amber-700 border-amber-200',
                    };
                  ?>
                  <span class="px-2.5 py-0.5 rounded-full border font-extrabold text-[10px] uppercase <?= $stCls ?>"><?= htmlspecialchars($st, ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <?php if (in_array($st, ['pending', 'approved'], true)): ?>
                    <div class="flex flex-wrap items-center gap-1.5">
                      <?php if ($st === 'pending'): ?>
                        <form method="POST" action="referrals.php?tab=payouts&pstatus=<?= htmlspecialchars($payoutFilter, ENT_QUOTES, 'UTF-8') ?>" class="inline">
                          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                          <input type="hidden" name="action" value="process_payout">
                          <input type="hidden" name="payout_id" value="<?= (int) $pr['id'] ?>">
                          <input type="hidden" name="payout_action" value="approve">
                          <button type="submit" class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 text-[10px] font-extrabold">Approve</button>
                        </form>
                      <?php endif; ?>
                      <button type="button" onclick="openPayoutModal(<?= (int) $pr['id'] ?>, 'mark_paid')"
                              class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold">
                        Mark Paid
                      </button>
                      <button type="button" onclick="openPayoutModal(<?= (int) $pr['id'] ?>, 'reject')"
                              class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-extrabold">
                        Reject
                      </button>
                    </div>
                  <?php else: ?>
                    <span class="text-[11px] text-slate-400">Processed</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php elseif ($tab === 'coupons'): ?>
    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
      <div class="px-4 py-3 bg-slate-50 border-b border-slate-200 flex flex-wrap items-center justify-between gap-2">
        <div class="text-xs font-extrabold text-slate-700">Student-Generated Referral Coupons</div>
        <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-bold">
          <?php foreach (['all' => 'All', 'active' => 'Active', 'used' => 'Used', 'expired' => 'Expired', 'cancelled' => 'Cancelled'] as $ck => $cl): ?>
            <a href="referrals.php?tab=coupons&cstatus=<?= $ck ?>"
               class="px-3 py-1 rounded-lg <?= $couponStatusFilter === $ck ? 'bg-[#0F766E] text-white' : 'bg-white border border-slate-200 text-slate-600 hover:bg-slate-100' ?>">
              <?= $cl ?>
            </a>
          <?php endforeach; ?>
        </div>
      </div>
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">Student</th>
              <th class="px-4 py-3">Coupon Code</th>
              <th class="px-4 py-3">Points Spent</th>
              <th class="px-4 py-3">Discount Value</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Order / Used At</th>
              <th class="px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$refCouponRows): ?>
              <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400 font-semibold">No referral coupons found.</td></tr>
            <?php else: foreach ($refCouponRows as $rc): ?>
              <?php
                $isExp = ($rc['status'] === 'active') && !empty($rc['valid_until']) && strtotime((string) $rc['valid_until']) < time();
                $rcSt = $isExp ? 'expired' : (string) $rc['status'];
                $rcCls = match ($rcSt) {
                  'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                  'used' => 'bg-sky-50 text-sky-700 border-sky-200',
                  'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200',
                  default => 'bg-slate-100 text-slate-600 border-slate-200',
                };
              ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) ($rc['owner_name'] ?? 'Student'), ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) ($rc['owner_email'] ?? ''), ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3 font-mono font-extrabold text-[#0F766E]"><?= htmlspecialchars((string) $rc['code'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 font-bold text-slate-700"><?= number_format((int) $rc['points_spent']) ?> pts</td>
                <td class="px-4 py-3 font-extrabold text-slate-900">₹<?= number_format((float) $rc['discount_value'], 2) ?></td>
                <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full border font-extrabold text-[10px] uppercase <?= $rcCls ?>"><?= htmlspecialchars($rcSt, ENT_QUOTES, 'UTF-8') ?></span></td>
                <td class="px-4 py-3 font-mono text-[11px] text-slate-600">
                  <?= !empty($rc['order_number']) ? htmlspecialchars((string) $rc['order_number'], ENT_QUOTES, 'UTF-8') : (!empty($rc['used_on_order_id']) ? ('#' . (int) $rc['used_on_order_id']) : '—') ?>
                </td>
                <td class="px-4 py-3">
                  <?php if ($rc['status'] === 'active' && (int) $rc['used_count'] === 0): ?>
                    <form method="POST" action="referrals.php?tab=coupons&cstatus=<?= htmlspecialchars($couponStatusFilter, ENT_QUOTES, 'UTF-8') ?>" class="inline" onsubmit="return confirm('Cancel this coupon and refund <?= (int) $rc['points_spent'] ?> pts to the student?')">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="action" value="cancel_refund_coupon">
                      <input type="hidden" name="coupon_id" value="<?= (int) $rc['id'] ?>">
                      <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-extrabold">Cancel &amp; Refund</button>
                    </form>
                  <?php else: ?>
                    <span class="text-[11px] text-slate-400">—</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php elseif ($tab === 'wallets'): ?>
    <form method="GET" action="referrals.php" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs flex flex-wrap items-center gap-3">
      <input type="hidden" name="tab" value="wallets">
      <input type="text" name="wq" value="<?= htmlspecialchars($walletQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search by name, email, phone, or referral code..."
             class="flex-1 min-w-[220px] px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium">
      <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F766E] text-white text-xs font-extrabold">Search</button>
      <a href="referrals.php?tab=wallets" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Reset</a>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">User</th>
              <th class="px-4 py-3">Referral Code</th>
              <th class="px-4 py-3">Referrals</th>
              <th class="px-4 py-3">Earned Pts</th>
              <th class="px-4 py-3">Redeemed / Withdrawn</th>
              <th class="px-4 py-3">Current Balance</th>
              <th class="px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$walletRows): ?>
              <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400 font-semibold">No users found.</td></tr>
            <?php else: foreach ($walletRows as $wr): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) $wr['full_name'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $wr['email'], ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3 font-mono font-bold text-[#0F766E]"><?= htmlspecialchars((string) ($wr['referral_code'] ?: '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 font-bold text-slate-800"><?= number_format((int) $wr['total_referrals']) ?></td>
                <td class="px-4 py-3 font-bold text-emerald-700">+<?= number_format((int) $wr['total_earned']) ?></td>
                <td class="px-4 py-3 font-bold text-slate-600">-<?= number_format((int) $wr['total_redeemed']) ?></td>
                <td class="px-4 py-3 font-extrabold text-slate-900"><?= number_format((int) $wr['current_balance']) ?> pts</td>
                <td class="px-4 py-3">
                  <button type="button" onclick="openWalletModal(<?= (int) $wr['id'] ?>, <?= htmlspecialchars(json_encode((string) $wr['full_name']), ENT_QUOTES, 'UTF-8') ?>, <?= (int) $wr['current_balance'] ?>)"
                          class="px-3 py-1.5 rounded-lg bg-slate-900 hover:bg-slate-800 text-white text-[11px] font-extrabold transition">
                    Credit / Debit
                  </button>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>

  <?php else: ?>
    <form method="GET" action="referrals.php" class="bg-white rounded-2xl border border-slate-200 p-4 shadow-2xs flex flex-wrap items-center gap-3">
      <input type="hidden" name="tab" value="activity">
      <input type="text" name="rq" value="<?= htmlspecialchars($actQ, ENT_QUOTES, 'UTF-8') ?>" placeholder="Search referrer, referee, code, or IP..."
             class="flex-1 min-w-[220px] px-3 py-2 rounded-xl border border-slate-200 text-xs font-medium">
      <select name="rstatus" class="px-3 py-2 rounded-xl border border-slate-200 text-xs font-semibold bg-white">
        <option value="all" <?= $actStatus === 'all' ? 'selected' : '' ?>>All Statuses</option>
        <option value="pending" <?= $actStatus === 'pending' ? 'selected' : '' ?>>Pending</option>
        <option value="converted" <?= $actStatus === 'converted' ? 'selected' : '' ?>>Converted</option>
        <option value="flagged" <?= $actStatus === 'flagged' ? 'selected' : '' ?>>Flagged</option>
      </select>
      <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F766E] text-white text-xs font-extrabold">Filter</button>
      <a href="referrals.php?tab=activity" class="px-3 py-2 rounded-xl bg-slate-100 text-slate-700 text-xs font-bold">Reset</a>
    </form>

    <div class="bg-white rounded-2xl border border-slate-200 shadow-2xs overflow-hidden">
      <div class="overflow-x-auto">
        <table class="w-full text-left border-collapse text-xs">
          <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
            <tr>
              <th class="px-4 py-3">Date</th>
              <th class="px-4 py-3">Referrer</th>
              <th class="px-4 py-3">Referee</th>
              <th class="px-4 py-3">Code</th>
              <th class="px-4 py-3">Status</th>
              <th class="px-4 py-3">Points</th>
              <th class="px-4 py-3">IP Address</th>
              <th class="px-4 py-3">Action</th>
            </tr>
          </thead>
          <tbody class="divide-y divide-slate-100">
            <?php if (!$referralRows): ?>
              <tr><td colspan="8" class="px-4 py-8 text-center text-slate-400 font-semibold">No referral records found.</td></tr>
            <?php else: foreach ($referralRows as $rr): ?>
              <tr class="hover:bg-slate-50/70">
                <td class="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-slate-500"><?= htmlspecialchars((string) $rr['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) $rr['referrer_name'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $rr['referrer_email'], ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3">
                  <div class="font-bold text-slate-900"><?= htmlspecialchars((string) $rr['referee_name'], ENT_QUOTES, 'UTF-8') ?></div>
                  <div class="text-[11px] text-slate-400"><?= htmlspecialchars((string) $rr['referee_email'], ENT_QUOTES, 'UTF-8') ?></div>
                </td>
                <td class="px-4 py-3 font-mono font-bold text-[#0F766E]"><?= htmlspecialchars((string) $rr['referral_code'], ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3">
                  <?php
                    $rst = (string) $rr['status'];
                    $rCls = $rst === 'converted' ? 'bg-emerald-50 text-emerald-700 border-emerald-200' : ($rst === 'flagged' ? 'bg-rose-50 text-rose-700 border-rose-200' : 'bg-amber-50 text-amber-700 border-amber-200');
                  ?>
                  <span class="px-2 py-0.5 rounded-full border font-extrabold text-[10px] uppercase <?= $rCls ?>"><?= htmlspecialchars($rst, ENT_QUOTES, 'UTF-8') ?></span>
                </td>
                <td class="px-4 py-3 font-bold text-slate-800"><?= number_format((int) $rr['points_awarded']) ?></td>
                <td class="px-4 py-3 font-mono text-[11px] text-slate-600"><?= htmlspecialchars((string) ($rr['ip_address'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                <td class="px-4 py-3 whitespace-nowrap">
                  <?php if ($rst === 'pending'): ?>
                    <div class="flex items-center gap-1.5">
                      <form method="POST" action="referrals.php?tab=activity" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="approve_referral">
                        <input type="hidden" name="referral_id" value="<?= (int) $rr['id'] ?>">
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 text-emerald-700 border border-emerald-200 text-[10px] font-extrabold">Approve</button>
                      </form>
                      <form method="POST" action="referrals.php?tab=activity" class="inline">
                        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                        <input type="hidden" name="action" value="reject_referral">
                        <input type="hidden" name="referral_id" value="<?= (int) $rr['id'] ?>">
                        <button type="submit" class="px-2.5 py-1 rounded-lg bg-rose-50 hover:bg-rose-100 text-rose-700 border border-rose-200 text-[10px] font-extrabold">Reject</button>
                      </form>
                    </div>
                  <?php elseif ($rst === 'flagged'): ?>
                    <form method="POST" action="referrals.php?tab=activity" class="inline">
                      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
                      <input type="hidden" name="action" value="flag_referral">
                      <input type="hidden" name="referral_id" value="<?= (int) $rr['id'] ?>">
                      <input type="hidden" name="new_status" value="pending">
                      <button type="submit" class="px-2.5 py-1 rounded-lg border text-[10px] font-extrabold bg-slate-100 text-slate-700 border-slate-200">Restore</button>
                    </form>
                  <?php else: ?>
                    <span class="text-[11px] text-slate-400">Converted</span>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; endif; ?>
          </tbody>
        </table>
      </div>
    </div>
  <?php endif; ?>
</div>

<!-- Payout Action Modal -->
<div id="payoutActionModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden">
    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
      <h3 id="paModalTitle" class="text-sm font-extrabold text-slate-900">Process Payout</h3>
      <button type="button" onclick="document.getElementById('payoutActionModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-lg">&times;</button>
    </div>
    <form method="POST" action="referrals.php?tab=payouts" class="p-5 space-y-4 text-xs">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="process_payout">
      <input type="hidden" name="payout_id" id="paPayoutId" value="">
      <input type="hidden" name="payout_action" id="paAction" value="">
      <div id="paTxRefBox">
        <label class="block font-bold text-slate-600 mb-1">Transaction / UTR Reference *</label>
        <input type="text" name="transaction_ref" id="paTxRef" placeholder="e.g. UTR4123456789" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-mono">
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Admin Note / Reason</label>
        <textarea name="admin_note" id="paNote" rows="3" placeholder="Enter reference note or rejection reason..." class="w-full px-3 py-2 rounded-xl border border-slate-200"></textarea>
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" onclick="document.getElementById('payoutActionModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F766E] text-white font-extrabold">Confirm</button>
      </div>
    </form>
  </div>
</div>

<!-- Wallet Credit / Debit Modal -->
<div id="walletModal" class="hidden fixed inset-0 z-50 bg-slate-900/60 flex items-center justify-center p-4">
  <div class="bg-white rounded-2xl border border-slate-200 shadow-2xl max-w-md w-full overflow-hidden">
    <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 flex items-center justify-between">
      <h3 class="text-sm font-extrabold text-slate-900">Adjust Referral Wallet</h3>
      <button type="button" onclick="document.getElementById('walletModal').classList.add('hidden')" class="text-slate-400 hover:text-slate-700 font-bold text-lg">&times;</button>
    </div>
    <form method="POST" action="referrals.php?tab=wallets" class="p-5 space-y-4 text-xs">
      <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
      <input type="hidden" name="action" value="adjust_wallet">
      <input type="hidden" name="user_id" id="wmUserId" value="">
      <div id="wmUserLabel" class="p-3 rounded-xl bg-slate-50 border border-slate-200 font-bold text-slate-800"></div>
      <div class="grid grid-cols-2 gap-3">
        <div>
          <label class="block font-bold text-slate-600 mb-1">Type</label>
          <select name="adj_type" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold bg-white">
            <option value="credit">Credit (+)</option>
            <option value="debit">Debit (-)</option>
          </select>
        </div>
        <div>
          <label class="block font-bold text-slate-600 mb-1">Points</label>
          <input type="number" name="points" min="1" required class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
        </div>
      </div>
      <div>
        <label class="block font-bold text-slate-600 mb-1">Reason / Note *</label>
        <input type="text" name="note" required placeholder="e.g. Goodwill bonus or fraud reversal" class="w-full px-3 py-2 rounded-xl border border-slate-200">
      </div>
      <div class="flex justify-end gap-2">
        <button type="button" onclick="document.getElementById('walletModal').classList.add('hidden')" class="px-4 py-2 rounded-xl bg-slate-100 font-bold text-slate-700">Cancel</button>
        <button type="submit" class="px-4 py-2 rounded-xl bg-[#0F766E] text-white font-extrabold">Apply Adjustment</button>
      </div>
    </form>
  </div>
</div>

<script>
function openPayoutModal(id, action) {
  document.getElementById('paPayoutId').value = id;
  document.getElementById('paAction').value = action;
  document.getElementById('paModalTitle').textContent = action === 'mark_paid' ? ('Mark Payout #' + id + ' as Paid') : ('Reject Payout #' + id + ' (Refund Points)');
  document.getElementById('paTxRefBox').classList.toggle('hidden', action !== 'mark_paid');
  document.getElementById('paTxRef').required = (action === 'mark_paid');
  document.getElementById('paNote').required = (action === 'reject');
  document.getElementById('payoutActionModal').classList.remove('hidden');
}
function openWalletModal(uid, name, bal) {
  document.getElementById('wmUserId').value = uid;
  document.getElementById('wmUserLabel').textContent = name + ' (Current Balance: ' + bal + ' pts)';
  document.getElementById('walletModal').classList.remove('hidden');
}
function updateRewardPreview() {
  var box = document.getElementById('rewardCalcPreview');
  if (!box) return;
  var type = document.getElementById('setRewardType')?.value || 'percentage';
  var pct = Math.max(0, Math.min(100, parseFloat(document.getElementById('setRewardPct')?.value || '0')));
  var fixed = Math.max(0, parseInt(document.getElementById('setFixedPts')?.value || '0', 10));
  var cap = Math.max(0, parseInt(document.getElementById('setMaxCap')?.value || '0', 10));
  var ptVal = Math.max(0.01, parseFloat(document.getElementById('setPointVal')?.value || '1'));
  if (type === 'fixed') {
    var fPts = cap > 0 ? Math.min(fixed, cap) : fixed;
    box.textContent = 'Preview: Fixed reward = ' + fPts + ' pts (worth ₹' + (fPts * ptVal).toFixed(2) + ') per converted order.';
  } else {
    var rInr = (1000 * (pct / 100));
    var pts = Math.floor(rInr / ptVal);
    if (cap > 0) pts = Math.min(pts, cap);
    box.textContent = 'Preview: For a ₹1,000 paid order at ' + pct + '% = ₹' + rInr.toFixed(2) + ' value = ' + pts.toLocaleString() + ' pts' + (cap > 0 ? ' (capped at ' + cap + ' pts)' : '') + '.';
  }
}
updateRewardPreview();
</script>

</div>
</main>
</body>
</html>
