<?php
declare(strict_types=1);

/**
 * Audit & Repair Script for Referral Purchase Rewards.
 * Default is DRY-RUN (no mutations). Pass --apply to reverse unconfirmed/unpaid credits.
 * Usage:
 *   C:\xampp\php\php.exe sync/audit_referral_rewards.php
 *   C:\xampp\php\php.exe sync/audit_referral_rewards.php --apply
 */

if (PHP_SAPI !== 'cli') {
    exit("CLI only.\n");
}

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/ReferralService.php';

$apply = in_array('--apply', $argv, true);
echo 'Mode: ' . ($apply ? 'APPLY (mutations enabled)' : 'DRY-RUN (read-only)') . PHP_EOL;

$stmt = $pdo->query(
    "SELECT l.id AS ledger_id, l.user_id, u.email, l.points, l.reference_id, l.created_at,
            CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(l.reference_id, ':', 2), ':', -1) AS UNSIGNED) AS order_id,
            o.id AS found_order_id, o.status AS ord_status, o.payment_status, o.gateway_payment_id
     FROM referral_point_ledger l
     JOIN users u ON u.id = l.user_id
     LEFT JOIN orders o ON o.id = CAST(SUBSTRING_INDEX(SUBSTRING_INDEX(l.reference_id, ':', 2), ':', -1) AS UNSIGNED)
     WHERE l.source = 'purchase_reward' AND l.type = 'credit'
     ORDER BY l.id ASC"
);
$rows = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

$invalidOrders = [];
foreach ($rows as $r) {
    $ordId = (int) $r['order_id'];
    $isPaid = !empty($r['found_order_id'])
        && strtolower((string) $r['ord_status']) === 'paid'
        && in_array(strtolower((string) ($r['payment_status'] ?? '')), ['paid', 'success'], true)
        && trim((string) ($r['gateway_payment_id'] ?? '')) !== '';

    if (!$isPaid) {
        $invalidOrders[$ordId] = $r;
        echo "  [INVALID] Ledger #{$r['ledger_id']} | {$r['email']} | +{$r['points']} pts | {$r['reference_id']} | ord_status=" . ($r['ord_status'] ?? 'MISSING') . " | pay_status=" . ($r['payment_status'] ?? 'MISSING') . PHP_EOL;
    } else {
        echo "  [OK]      Ledger #{$r['ledger_id']} | {$r['email']} | +{$r['points']} pts | Order #{$ordId} (paid, gw={$r['gateway_payment_id']})" . PHP_EOL;
    }
}

if (!$invalidOrders) {
    echo "No premature or orphaned purchase_reward credits found.\n";
    exit(0);
}

if ($apply) {
    foreach (array_keys($invalidOrders) as $ordId) {
        $cnt = ReferralService::reversePurchaseConversion($pdo, (int) $ordId, null, 'Audit repair: unconfirmed/unpaid order');
        echo "  Reversed {$cnt} reward(s) for Order #{$ordId}\n";
    }
    $pdo->exec(
        "UPDATE users u
         SET u.referral_points = COALESCE(
           (SELECT l.balance_after FROM referral_point_ledger l WHERE l.user_id = u.id ORDER BY l.id DESC LIMIT 1),
           0
         )"
    );
    echo "Reconciliation complete and users.referral_points synced.\n";
} else {
    echo "Dry-run complete. Re-run with --apply to reverse " . count($invalidOrders) . " invalid order reward(s).\n";
}
