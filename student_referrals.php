<?php
declare(strict_types=1);

require_once __DIR__ . '/includes/auth_guard.php';
require_once __DIR__ . '/includes/ReferralService.php';

$student = requireStudentAuth();
$userId = (int) $student['id'];
$csrfToken = pyqlab_csrf_token();

$flashOk = '';
$flashErr = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!pyqlab_verify_csrf((string) ($_POST['csrf_token'] ?? ''))) {
        $flashErr = 'Invalid security token. Please refresh and try again.';
    } else {
        try {
            $postAction = trim((string) ($_POST['action'] ?? 'request_payout'));
            if ($postAction === 'generate_coupon') {
                $pts = (int) ($_POST['coupon_points'] ?? 0);
                $cRes = ReferralService::generateReferralCoupon($pdo, $userId, $pts);
                $flashOk = 'One-time coupon ' . $cRes['code'] . ' (₹' . number_format($cRes['discount_value'], 2) . ') generated!';
            } else {
                $pts = (int) ($_POST['points'] ?? 0);
                $method = trim((string) ($_POST['payout_method'] ?? 'upi'));
                $details = trim((string) ($_POST['payout_details'] ?? ''));
                $res = ReferralService::requestPayout($pdo, $userId, $pts, $method, $details);
                $flashOk = 'Payout request #' . $res['payout_id'] . ' submitted for ₹' . number_format($res['amount_inr'], 2) . '.';
            }
        } catch (Throwable $e) {
            $flashErr = $e->getMessage();
        }
    }
}

$refCode = ReferralService::ensureUserReferralCode($pdo, $userId, (string) ($student['full_name'] ?? ''));
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
$scheme = $isHttps ? 'https' : 'http';
$host = (string) ($_SERVER['HTTP_HOST'] ?? 'localhost');
$basePath = str_starts_with(BASE_URL, 'http') ? BASE_URL : ($scheme . '://' . $host . BASE_URL);
$shareUrl = rtrim($basePath, '/') . '/login.php?tab=register&ref=' . urlencode($refCode);
$settings = ReferralService::getSettings($pdo);
$balance = ReferralService::getUserBalance($pdo, $userId);
$pointVal = max(0.01, (float) ($settings['point_value_inr'] ?? 1.00));
$minPayout = (float) ($settings['min_payout_amount'] ?? 200.00);
$balanceInr = round($balance * $pointVal, 2);

$cStmt = $pdo->prepare(
    'SELECT COUNT(*) AS total,
            COALESCE(SUM(status = "converted"), 0) AS converted,
            COALESCE(SUM(status = "pending"), 0) AS pending
     FROM referrals WHERE referrer_id = ?'
);
$cStmt->execute([$userId]);
$counts = $cStmt->fetch(PDO::FETCH_ASSOC) ?: ['total' => 0, 'converted' => 0, 'pending' => 0];

$earnedStmt = $pdo->prepare('SELECT COALESCE(SUM(points), 0) FROM referral_point_ledger WHERE user_id = ? AND type = "credit"');
$earnedStmt->execute([$userId]);
$totalEarned = (int) $earnedStmt->fetchColumn();

$hStmt = $pdo->prepare(
    'SELECT r.created_at, r.status, r.points_awarded, u.full_name, u.email
     FROM referrals r
     JOIN users u ON u.id = r.referee_id
     WHERE r.referrer_id = ?
     ORDER BY r.id DESC
     LIMIT 50'
);
$hStmt->execute([$userId]);
$refHistory = $hStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$lStmt = $pdo->prepare('SELECT * FROM referral_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 50');
$lStmt->execute([$userId]);
$ledger = $lStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$pStmt = $pdo->prepare('SELECT * FROM referral_payouts WHERE user_id = ? ORDER BY id DESC LIMIT 25');
$pStmt->execute([$userId]);
$payouts = $pStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$mcStmt = $pdo->prepare(
    "SELECT c.*, o.order_number
     FROM coupons c
     LEFT JOIN orders o ON o.id = c.used_on_order_id
     WHERE c.owner_student_id = ? AND c.source = 'referral_points'
     ORDER BY c.id DESC
     LIMIT 30"
);
$mcStmt->execute([$userId]);
$myCoupons = $mcStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
$minCouponPts = max(1, (int) ($settings['min_coupon_points'] ?? 10));

$maskName = static function (string $name): string {
    $name = trim($name);
    if ($name === '') return 'Student';
    $len = mb_strlen($name);
    if ($len <= 2) return mb_substr($name, 0, 1) . '*';
    return mb_substr($name, 0, 1) . str_repeat('*', min(5, $len - 2)) . mb_substr($name, -1);
};
$maskEmail = static function (string $email): string {
    $parts = explode('@', $email);
    if (count($parts) !== 2) return '***';
    $local = $parts[0];
    $masked = strlen($local) > 2 ? substr($local, 0, 2) . '***' : substr($local, 0, 1) . '***';
    return $masked . '@' . $parts[1];
};

$shareText = "Join PYQLAB using my referral code {$refCode} and get {$settings['signup_bonus_points']} bonus points! Sign up here: {$shareUrl}";
$waUrl = 'https://wa.me/?text=' . rawurlencode($shareText);
$tgUrl = 'https://t.me/share/url?url=' . rawurlencode($shareUrl) . '&text=' . rawurlencode("Join PYQLAB with code {$refCode} for {$settings['signup_bonus_points']} bonus points!");
$mailUrl = 'mailto:?subject=' . rawurlencode('Join me on PYQLAB!') . '&body=' . rawurlencode($shareText);

$pageTitle = 'Refer & Earn | PYQLAB';
require_once __DIR__ . '/includes/student_header.php';
?>

<div class="max-w-6xl mx-auto px-4 sm:px-6 py-6 space-y-6">
  <div class="flex flex-wrap items-center justify-between gap-4">
    <div>
      <h1 class="text-2xl font-extrabold text-slate-900">Refer &amp; Earn</h1>
      <p class="text-sm text-slate-500 mt-0.5">Invite friends to PYQLAB, earn points, and redeem at checkout or withdraw via UPI/Bank.</p>
    </div>
    <a href="student.php" class="px-4 py-2 rounded-xl bg-white border border-slate-200 text-xs font-bold text-slate-700 hover:bg-slate-50">&larr; Back to Dashboard</a>
  </div>

  <?php if ($flashOk !== ''): ?>
    <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-xs font-bold text-emerald-800"><?= htmlspecialchars($flashOk, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>
  <?php if ($flashErr !== ''): ?>
    <div class="rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-xs font-bold text-rose-800"><?= htmlspecialchars($flashErr, ENT_QUOTES, 'UTF-8') ?></div>
  <?php endif; ?>

  <!-- Referral Code & Share Card -->
  <div class="bg-[#0F3D2E] text-white rounded-2xl p-6 shadow-md space-y-4 overflow-hidden">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5">
      <div class="space-y-1.5 min-w-0 flex-1">
        <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-300">Your Unique Referral Code</div>
        <div class="flex flex-wrap items-center gap-3">
          <span id="refCodeVal" class="text-2xl font-mono font-extrabold tracking-wider"><?= htmlspecialchars($refCode, ENT_QUOTES, 'UTF-8') ?></span>
          <button type="button" onclick="copyTextValue(<?= htmlspecialchars(json_encode($refCode), ENT_QUOTES, 'UTF-8') ?>, this)"
                  class="px-3 py-1 rounded-lg bg-white/15 hover:bg-white/25 text-xs font-bold transition shrink-0 whitespace-nowrap">Copy Code</button>
        </div>
        <div class="text-xs text-emerald-100/85">
          <?php
            $rwType = ($settings['purchase_reward_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
            $rwPctStr = rtrim(rtrim(number_format((float) ($settings['purchase_reward_percent'] ?? 10), 2, '.', ''), '0'), '.');
          ?>
          Friends get <strong><?= (int) $settings['signup_bonus_points'] ?> pts</strong> on signup, and you earn
          <?php if ($rwType === 'percentage'): ?>
            <strong><?= htmlspecialchars($rwPctStr, ENT_QUOTES, 'UTF-8') ?>%</strong> of their first purchase in points
          <?php else: ?>
            <strong><?= number_format((int) $settings['referrer_purchase_points']) ?> pts</strong>
          <?php endif; ?>
          <?= ($settings['trigger_event'] ?? 'first_purchase') === 'signup' ? 'when they join!' : 'when they complete their first purchase!' ?>
        </div>
      </div>
      <div class="flex flex-nowrap items-center gap-2 w-full max-w-full lg:w-[460px] shrink-0">
        <input type="text" id="refShareInput" readonly value="<?= htmlspecialchars($shareUrl, ENT_QUOTES, 'UTF-8') ?>"
               onclick="this.select()"
               class="flex-1 min-w-0 px-3.5 py-2.5 rounded-xl bg-white/10 border border-white/25 text-xs font-mono text-white placeholder-white/60 focus:outline-none focus:border-emerald-300">
        <button type="button" onclick="copyTextValue(document.getElementById('refShareInput').value, this)"
                class="px-4 py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white text-xs font-extrabold transition shrink-0 whitespace-nowrap">
          Copy Link
        </button>
      </div>
    </div>
    <div class="pt-3 border-t border-white/15 flex flex-wrap items-center gap-2 text-xs">
      <span class="text-emerald-200 font-bold mr-1">Quick Share:</span>
      <a href="<?= htmlspecialchars($waUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"
         class="px-3 py-1.5 rounded-lg bg-emerald-600 hover:bg-emerald-500 text-white font-bold transition">WhatsApp</a>
      <a href="<?= htmlspecialchars($tgUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" rel="noopener"
         class="px-3 py-1.5 rounded-lg bg-sky-600 hover:bg-sky-500 text-white font-bold transition">Telegram</a>
      <a href="<?= htmlspecialchars($mailUrl, ENT_QUOTES, 'UTF-8') ?>"
         class="px-3 py-1.5 rounded-lg bg-white/15 hover:bg-white/25 text-white font-bold transition">Email</a>
    </div>
  </div>

  <!-- Summary Cards -->
  <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
    <div class="bg-white rounded-2xl border border-slate-200 p-4">
      <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Available Points</div>
      <div class="text-2xl font-extrabold text-[#0F766E] mt-1"><?= number_format($balance) ?> <span class="text-xs font-bold text-slate-400">pts</span></div>
      <div class="text-[11px] font-semibold text-slate-500 mt-0.5">Worth ₹<?= number_format($balanceInr, 2) ?></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4">
      <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-600">Total Points Earned</div>
      <div class="text-2xl font-extrabold text-emerald-700 mt-1"><?= number_format($totalEarned) ?> <span class="text-xs font-bold text-slate-400">pts</span></div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4">
      <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Friends Referred</div>
      <div class="text-2xl font-extrabold text-slate-900 mt-1"><?= number_format((int) ($counts['total'] ?? 0)) ?></div>
      <div class="text-[11px] font-semibold text-emerald-700 mt-0.5"><?= number_format((int) ($counts['converted'] ?? 0)) ?> completed</div>
    </div>
    <div class="bg-white rounded-2xl border border-slate-200 p-4">
      <div class="text-[11px] font-bold uppercase tracking-wider text-amber-600">Pending Referrals</div>
      <div class="text-2xl font-extrabold text-amber-600 mt-1"><?= number_format((int) ($counts['pending'] ?? 0)) ?></div>
      <div class="text-[11px] font-semibold text-slate-500 mt-0.5">Min payout: ₹<?= number_format($minPayout, 0) ?></div>
    </div>
  </div>

  <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
    <!-- Left Column: Convert Points to Coupon + Request Payout -->
    <div class="space-y-6">
      <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
        <div class="flex items-center justify-between">
          <h2 class="text-sm font-extrabold text-slate-900">Convert Points to Coupon</h2>
          <span class="px-2 py-0.5 rounded-full bg-teal-50 text-[#0F766E] border border-teal-200 text-[10px] font-extrabold">1x Use</span>
        </div>
        <?php if ($balance < $minCouponPts): ?>
          <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-800">
            Minimum <?= number_format($minCouponPts) ?> points required to generate a coupon. You have <?= number_format($balance) ?> pts.
          </div>
        <?php else: ?>
          <form method="POST" action="student_referrals.php" class="space-y-3 text-xs">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
            <input type="hidden" name="action" value="generate_coupon">
            <div>
              <div class="flex items-center justify-between mb-1">
                <label class="font-bold text-slate-600">Points to Convert</label>
                <span class="text-[11px] font-semibold text-slate-400">Max: <?= number_format($balance) ?> pts</span>
              </div>
              <input type="number" id="couponPtsInput" name="coupon_points" min="<?= $minCouponPts ?>" max="<?= $balance ?>" value="<?= min($balance, max($minCouponPts, 100)) ?>" required
                     oninput="updateCouponPreview()"
                     class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
              <div id="couponValPreview" class="mt-1.5 text-[11px] font-bold text-[#0F766E]"></div>
            </div>
            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#F97316] hover:bg-orange-600 text-white font-extrabold transition">
              Generate One-Time Coupon
            </button>
          </form>
        <?php endif; ?>
      </div>

      <div class="bg-white rounded-2xl border border-slate-200 p-5 space-y-4">
        <h2 class="text-sm font-extrabold text-slate-900">Request Payout (UPI / Bank)</h2>
      <?php if ($balanceInr < $minPayout): ?>
        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 text-xs font-semibold text-amber-800">
          You need at least ₹<?= number_format($minPayout, 2) ?> (<?= (int) ceil($minPayout / $pointVal) ?> pts) to request a payout. Current balance: ₹<?= number_format($balanceInr, 2) ?>.
        </div>
      <?php else: ?>
        <form method="POST" action="student_referrals.php" class="space-y-3 text-xs">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($csrfToken, ENT_QUOTES, 'UTF-8') ?>">
          <div>
            <label class="block font-bold text-slate-600 mb-1">Points to Withdraw (Max <?= number_format($balance) ?>)</label>
            <input type="number" name="points" min="<?= (int) ceil($minPayout / $pointVal) ?>" max="<?= $balance ?>" value="<?= $balance ?>" required
                   class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold">
          </div>
          <div>
            <label class="block font-bold text-slate-600 mb-1">Payout Method</label>
            <select name="payout_method" class="w-full px-3 py-2 rounded-xl border border-slate-200 font-semibold bg-white">
              <option value="upi">UPI ID (Instant)</option>
              <option value="bank">Bank Transfer (IMPS / NEFT)</option>
            </select>
          </div>
          <div>
            <label class="block font-bold text-slate-600 mb-1">UPI ID or Bank A/C + IFSC</label>
            <textarea name="payout_details" rows="3" required placeholder="e.g. yourname@okicici OR A/C: 1234567890, IFSC: SBIN0001234"
                      class="w-full px-3 py-2 rounded-xl border border-slate-200"></textarea>
          </div>
          <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0F766E] hover:bg-[#0D9488] text-white font-extrabold transition">Submit Payout Request</button>
        </form>
      <?php endif; ?>

      <?php if ($payouts): ?>
        <div class="pt-3 border-t border-slate-100 space-y-2">
          <div class="text-[11px] font-extrabold uppercase tracking-wider text-slate-400">Recent Payout Requests</div>
          <?php foreach ($payouts as $po): ?>
            <div class="p-2.5 rounded-xl bg-slate-50 border border-slate-200 flex items-center justify-between text-xs">
              <div>
                <div class="font-bold text-slate-900">₹<?= number_format((float) $po['amount_inr'], 2) ?> <span class="text-slate-400 font-normal">(<?= (int) $po['points_used'] ?> pts)</span></div>
                <div class="text-[10px] text-slate-500"><?= htmlspecialchars((string) $po['created_at'], ENT_QUOTES, 'UTF-8') ?></div>
              </div>
              <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase bg-slate-200 text-slate-700"><?= htmlspecialchars((string) $po['status'], ENT_QUOTES, 'UTF-8') ?></span>
            </div>
          <?php endforeach; ?>
        </div>
      <?php endif; ?>
      </div>
    </div>

    <!-- Referral History, Coupons & Points Ledger -->
    <div class="lg:col-span-2 space-y-6">
      <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 text-sm font-extrabold text-slate-900">My Referral Coupons</div>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
              <tr>
                <th class="px-4 py-3">Coupon Code</th>
                <th class="px-4 py-3">Value</th>
                <th class="px-4 py-3">Points</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Created</th>
                <th class="px-4 py-3">Used / Order</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (!$myCoupons): ?>
                <tr><td colspan="6" class="px-4 py-6 text-center text-slate-400 font-semibold">No referral coupons generated yet. Convert your points on the left!</td></tr>
              <?php else: foreach ($myCoupons as $mc): ?>
                <?php
                  $mcExpired = ($mc['status'] === 'active') && !empty($mc['valid_until']) && strtotime((string) $mc['valid_until']) < time();
                  $mcStatus = $mcExpired ? 'expired' : (string) $mc['status'];
                  $mcCls = match ($mcStatus) {
                    'active' => 'bg-emerald-50 text-emerald-700 border-emerald-200',
                    'used' => 'bg-sky-50 text-sky-700 border-sky-200',
                    'cancelled' => 'bg-rose-50 text-rose-700 border-rose-200',
                    default => 'bg-slate-100 text-slate-600 border-slate-200',
                  };
                ?>
                <tr class="hover:bg-slate-50/70">
                  <td class="px-4 py-3 whitespace-nowrap">
                    <div class="flex items-center gap-1.5">
                      <span class="font-mono font-extrabold text-[#0F766E]"><?= htmlspecialchars((string) $mc['code'], ENT_QUOTES, 'UTF-8') ?></span>
                      <?php if ($mcStatus === 'active'): ?>
                        <button type="button" onclick="copyTextValue(<?= htmlspecialchars(json_encode((string) $mc['code']), ENT_QUOTES, 'UTF-8') ?>, this)"
                                class="px-2 py-0.5 rounded bg-slate-100 hover:bg-teal-50 border border-slate-200 text-[10px] font-bold text-slate-700">Copy</button>
                      <?php endif; ?>
                    </div>
                  </td>
                  <td class="px-4 py-3 font-extrabold text-slate-900">₹<?= number_format((float) $mc['discount_value'], 2) ?></td>
                  <td class="px-4 py-3 font-bold text-slate-600"><?= number_format((int) $mc['points_spent']) ?> pts</td>
                  <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-full border text-[10px] font-extrabold uppercase <?= $mcCls ?>"><?= htmlspecialchars($mcStatus, ENT_QUOTES, 'UTF-8') ?></span></td>
                  <td class="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-slate-500"><?= htmlspecialchars((string) $mc['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-slate-600">
                    <?= !empty($mc['used_at']) ? (htmlspecialchars((string) $mc['used_at'], ENT_QUOTES, 'UTF-8') . (!empty($mc['order_number']) ? ' • ' . htmlspecialchars((string) $mc['order_number'], ENT_QUOTES, 'UTF-8') : (!empty($mc['used_on_order_id']) ? ' • #' . (int) $mc['used_on_order_id'] : ''))) : '—' ?>
                  </td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
      <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 text-sm font-extrabold text-slate-900">Referral History</div>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
              <tr>
                <th class="px-4 py-3">Friend</th>
                <th class="px-4 py-3">Joined</th>
                <th class="px-4 py-3">Status</th>
                <th class="px-4 py-3">Points Earned</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (!$refHistory): ?>
                <tr><td colspan="4" class="px-4 py-6 text-center text-slate-400 font-semibold">No friends referred yet. Share your link above!</td></tr>
              <?php else: foreach ($refHistory as $rh): ?>
                <tr class="hover:bg-slate-50/70">
                  <td class="px-4 py-3">
                    <div class="font-bold text-slate-900"><?= htmlspecialchars($maskName((string) $rh['full_name']), ENT_QUOTES, 'UTF-8') ?></div>
                    <div class="text-[11px] text-slate-400"><?= htmlspecialchars($maskEmail((string) $rh['email']), ENT_QUOTES, 'UTF-8') ?></div>
                  </td>
                  <td class="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-slate-500"><?= htmlspecialchars((string) $rh['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3">
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-extrabold uppercase <?= $rh['status'] === 'converted' ? 'bg-emerald-50 text-emerald-700' : ($rh['status'] === 'flagged' ? 'bg-rose-50 text-rose-700' : 'bg-amber-50 text-amber-700') ?>">
                      <?= htmlspecialchars($rh['status'] === 'converted' ? 'Completed' : ($rh['status'] === 'flagged' ? 'Rejected' : 'Pending'), ENT_QUOTES, 'UTF-8') ?>
                    </span>
                  </td>
                  <td class="px-4 py-3 font-extrabold text-[#0F766E]">+<?= number_format((int) $rh['points_awarded']) ?> pts</td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>

      <div class="bg-white rounded-2xl border border-slate-200 overflow-hidden">
        <div class="px-5 py-3.5 bg-slate-50 border-b border-slate-200 text-sm font-extrabold text-slate-900">Points Ledger</div>
        <div class="overflow-x-auto">
          <table class="w-full text-left border-collapse text-xs">
            <thead class="bg-slate-50 border-b border-slate-200 text-[11px] uppercase tracking-wider text-slate-500 font-extrabold">
              <tr>
                <th class="px-4 py-3">Date</th>
                <th class="px-4 py-3">Source</th>
                <th class="px-4 py-3">Points</th>
                <th class="px-4 py-3">Balance</th>
                <th class="px-4 py-3">Note</th>
              </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
              <?php if (!$ledger): ?>
                <tr><td colspan="5" class="px-4 py-6 text-center text-slate-400 font-semibold">No points activity yet.</td></tr>
              <?php else: foreach ($ledger as $lr): ?>
                <tr class="hover:bg-slate-50/70">
                  <td class="px-4 py-3 whitespace-nowrap font-mono text-[11px] text-slate-500"><?= htmlspecialchars((string) $lr['created_at'], ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 font-bold uppercase text-[10px] text-slate-700"><?= htmlspecialchars(str_replace('_', ' ', (string) $lr['source']), ENT_QUOTES, 'UTF-8') ?></td>
                  <td class="px-4 py-3 font-extrabold <?= $lr['type'] === 'credit' ? 'text-emerald-700' : 'text-rose-600' ?>">
                    <?= $lr['type'] === 'credit' ? '+' : '-' ?><?= number_format((int) $lr['points']) ?>
                  </td>
                  <td class="px-4 py-3 font-bold text-slate-800"><?= number_format((int) $lr['balance_after']) ?></td>
                  <td class="px-4 py-3 text-slate-600"><?= htmlspecialchars((string) ($lr['note'] ?? '—'), ENT_QUOTES, 'UTF-8') ?></td>
                </tr>
              <?php endforeach; endif; ?>
            </tbody>
          </table>
        </div>
      </div>
    </div>
  </div>
</div>

<script>
var POINT_VALUE_INR = <?= json_encode($pointVal) ?>;
function updateCouponPreview() {
  var inp = document.getElementById('couponPtsInput');
  var out = document.getElementById('couponValPreview');
  if (!inp || !out) return;
  var pts = Math.max(0, parseInt(inp.value || '0', 10));
  var inr = (pts * POINT_VALUE_INR).toFixed(2);
  out.textContent = pts + ' pts = ₹' + inr + ' instant checkout discount';
}
updateCouponPreview();

function copyTextValue(val, btn) {
  function markCopied() {
    var orig = btn.textContent;
    btn.textContent = 'Copied!';
    setTimeout(function () { btn.textContent = orig; }, 1800);
  }
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(val).then(markCopied).catch(function () {
      fallbackCopy(val);
    });
  } else {
    fallbackCopy(val);
  }
  function fallbackCopy(text) {
    var ta = document.createElement('textarea');
    ta.value = text;
    ta.style.position = 'fixed';
    ta.style.opacity = '0';
    document.body.appendChild(ta);
    ta.select();
    try { document.execCommand('copy'); markCopied(); } catch (e) {}
    document.body.removeChild(ta);
  }
}
</script>

<?php require_once __DIR__ . '/includes/student_footer.php'; ?>
