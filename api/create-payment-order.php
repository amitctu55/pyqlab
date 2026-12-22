<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/payment_helpers.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

$rawBody = file_get_contents('php://input');
$input = json_decode($rawBody ?: '{}', true);
if (!is_array($input)) {
    $input = $_POST;
}

$csrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? '');
$sessionCsrf = (string) ($_SESSION['checkout_csrf'] ?? $_SESSION['csrf_token'] ?? '');
if ($sessionCsrf === '' || $csrf === '' || !hash_equals($sessionCsrf, $csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired checkout session. Please refresh the page.']);
    exit;
}

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Please sign in to complete your purchase.']);
    exit;
}

$uStmt = $pdo->prepare('SELECT id, full_name, email, phone FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$userId]);
$student = $uStmt->fetch();
if (!$student) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'User account not found.']);
    exit;
}

ensurePaymentAndCouponSchema($pdo);

$mode = (($input['checkout_mode'] ?? 'cart') === 'direct') ? 'direct' : 'cart';
$directType = strtolower(trim((string) ($input['direct_type'] ?? '')));
$directId = (int) ($input['direct_id'] ?? 0);

$repriced = repriceCheckoutItems($pdo, $mode, $_SESSION['cart'] ?? [], $directType, $directId);
$items = $repriced['items'];
$subtotal = $repriced['subtotal'];

if (empty($items)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'No valid items found for checkout.']);
    exit;
}

// Re-validate coupon strictly on server
$couponCodeInput = strtoupper(trim((string) ($input['coupon_code'] ?? ($_SESSION['checkout_coupon'] ?? ''))));
$couponId = null;
$couponCode = null;
$discount = 0.0;

if ($couponCodeInput !== '') {
    $cRes = validateAndCalculateCoupon($pdo, $couponCodeInput, $userId, $items, $subtotal);
    if (!$cRes['valid']) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => $cRes['error']]);
        exit;
    }
    $couponId = (int) $cRes['coupon_id'];
    $couponCode = (string) $cRes['coupon_code'];
    $discount = (float) $cRes['discount_amount'];
}

$netAfterDiscount = max(0.0, round($subtotal - $discount, 2));
$settings = getPaymentSettings($pdo, true);

$buyerState = trim((string) ($input['buyer_state'] ?? ($settings['seller_state'] ?? 'Uttar Pradesh')));
$indianStates = getIndianStatesList();
if (!isset($indianStates[$buyerState])) {
    $buyerState = (string) ($settings['seller_state'] ?? 'Uttar Pradesh');
}
$buyerGstin = strtoupper(trim((string) ($input['buyer_gstin'] ?? '')));
if ($buyerGstin !== '' && !preg_match('/^[0-9]{2}[A-Z]{5}[0-9]{4}[A-Z]{1}[1-9A-Z]{1}Z[0-9A-Z]{1}$/', $buyerGstin)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Invalid Buyer GSTIN format. Please enter a valid 15-character GSTIN or leave it blank.']);
    exit;
}

$gst = calculateOrderGst($netAfterDiscount, $settings, $buyerState);
$finalAmount = (float) $gst['final_amount'];

// Block any demo / sandbox / simulator payment mode on server side
$requestedMode = strtolower(trim((string) ($input['payment_mode'] ?? '')));
if (in_array($requestedMode, ['sandbox', 'demo', 'demo_test', 'simulator'], true)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Demo/Sandbox payment mode is disabled. Please pay via UPI QR or Razorpay.']);
    exit;
}

$useRazorpay = ($settings['active_gateway'] === 'razorpay'
    && $settings['api_key_id'] !== ''
    && $settings['api_key_secret'] !== ''
    && $requestedMode !== 'upi_qr');

if ($finalAmount > 0.0 && !$useRazorpay && empty($settings['upi_enabled'])) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'UPI QR Checkout is currently disabled by the administrator.']);
    exit;
}

$gatewayName = ($finalAmount <= 0.0) ? 'free_coupon' : ($useRazorpay ? 'razorpay' : 'upi_qr');
$paymentMethodLabel = match ($gatewayName) {
    'free_coupon' => '100% Coupon Discount (Free)',
    'razorpay'    => 'Razorpay (' . ucfirst($settings['gateway_mode']) . ')',
    default       => 'UPI / QR',
};
$initialStatus = $gatewayName === 'upi_qr' ? 'pending_verification' : 'pending';

$orderUid = 'PYQ-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));

$pdo->beginTransaction();
try {
    $refPtsUsed = 0;
    $refDiscount = 0.0;
    if (!empty($input['use_referral_points']) && $netAfterDiscount > 0.0) {
        require_once __DIR__ . '/../includes/ReferralService.php';
        $refCfg = ReferralService::getSettings($pdo);
        $ptVal = max(0.01, (float) ($refCfg['point_value_inr'] ?? 1.00));
        $refPtsUsed = ReferralService::getMaxRedeemablePoints($pdo, $userId, $netAfterDiscount, true);
        if ($refPtsUsed > 0) {
            $refDiscount = round($refPtsUsed * $ptVal, 2);
            $netAfterDiscount = max(0.0, round($netAfterDiscount - $refDiscount, 2));
            $gst = calculateOrderGst($netAfterDiscount, $settings, $buyerState);
            $finalAmount = (float) $gst['final_amount'];
            if ($finalAmount <= 0.0) {
                $gatewayName = 'free_coupon';
                $paymentMethodLabel = 'Referral Points / Discount (Free)';
                $initialStatus = 'pending';
            }
        }
    }

    $oIns = $pdo->prepare(
        "INSERT INTO orders
            (order_uid, order_number, user_id, subtotal, subtotal_amount, coupon_id, coupon_code,
             discount_amount, referral_points_used, referral_discount_amount, taxable_amount, gst_rate, cgst_amount, sgst_amount, igst_amount, gst_total,
             buyer_state, buyer_gstin, total_amount, final_amount, payment_method, gateway_name, status, payment_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
    );
    $oIns->execute([
        $orderUid,
        $orderUid,
        $userId,
        $subtotal,
        $subtotal,
        $couponId,
        $couponCode,
        $discount,
        $refPtsUsed,
        $refDiscount,
        $gst['taxable_amount'],
        $gst['gst_rate'],
        $gst['cgst_amount'],
        $gst['sgst_amount'],
        $gst['igst_amount'],
        $gst['gst_total'],
        $buyerState,
        $buyerGstin !== '' ? $buyerGstin : null,
        $finalAmount,
        $finalAmount,
        $paymentMethodLabel,
        $gatewayName,
        $initialStatus,
        $initialStatus,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    if ($refPtsUsed > 0) {
        ReferralService::adjustPoints(
            $pdo,
            $userId,
            'debit',
            $refPtsUsed,
            'checkout_redeem',
            'order:' . $orderId,
            "Redeemed {$refPtsUsed} pts (₹{$refDiscount}) on Order {$orderUid}",
            $userId
        );
    }

    $oiIns = $pdo->prepare('INSERT INTO order_items (order_id, item_type, item_id, item_title, unit_price) VALUES (?, ?, ?, ?, ?)');
    foreach ($items as $it) {
        $oiIns->execute([$orderId, $it['item_type'], $it['item_id'], $it['item_title'], $it['unit_price']]);
    }

    // Handle 100% Discount (₹0 Final Amount) immediately
    if ($finalAmount <= 0.0) {
        $freeTxn = 'FREE-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        fulfillPaidOrder($pdo, $orderId, $freeTxn, 'free_coupon_100pct', session_id());
        if ($pdo->inTransaction()) {
            $pdo->commit();
        }

        try {
            require_once __DIR__ . '/../includes/AuditService.php';
            AuditService::logActivity(
                $pdo,
                $userId,
                'student',
                'payment.initiated',
                "Order {$orderUid} initiated (₹" . number_format($finalAmount, 2) . ", {$gatewayName})"
            );
        } catch (Throwable) {}

        if ($mode === 'cart') {
            $_SESSION['cart'] = [];
        }
        unset($_SESSION['checkout_coupon']);

        echo json_encode([
            'success'      => true,
            'free_order'   => true,
            'order_id'     => $orderId,
            'order_number' => $orderUid,
            'final_amount' => 0.0,
            'redirect_url' => 'order-success.php?order=' . urlencode($orderUid),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($pdo->inTransaction()) {
        $pdo->commit();
    }
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not create order: ' . $e->getMessage()]);
    exit;
}

try {
    require_once __DIR__ . '/../includes/AuditService.php';
    AuditService::logActivity(
        $pdo,
        $userId,
        'student',
        'payment.initiated',
        "Order {$orderUid} initiated (₹" . number_format($finalAmount, 2) . ", {$gatewayName})"
    );
} catch (Throwable) {}

$amountPaise = (int) round($finalAmount * 100);

if ($useRazorpay) {
    $ch = curl_init('https://api.razorpay.com/v1/orders');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POST           => true,
        CURLOPT_USERPWD        => $settings['api_key_id'] . ':' . $settings['api_key_secret'],
        CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_POSTFIELDS     => json_encode([
            'amount'   => $amountPaise,
            'currency' => $settings['currency'] ?: 'INR',
            'receipt'  => $orderUid,
            'notes'    => ['pyqlab_order_id' => (string) $orderId, 'user_id' => (string) $userId],
        ]),
    ]);
    $resp = curl_exec($ch);
    $httpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    $rzpData = json_decode((string) $resp, true);
    if ($httpCode >= 200 && $httpCode < 300 && !empty($rzpData['id'])) {
        $rzpOrderId = (string) $rzpData['id'];
        $pdo->prepare('UPDATE orders SET gateway_order_id = ? WHERE id = ?')->execute([$rzpOrderId, $orderId]);

        echo json_encode([
            'success'           => true,
            'mode'              => 'razorpay',
            'order_id'          => $orderId,
            'order_number'      => $orderUid,
            'key_id'            => $settings['api_key_id'],
            'razorpay_order_id' => $rzpOrderId,
            'amount_paise'      => $amountPaise,
            'final_amount'      => $finalAmount,
            'currency'          => $settings['currency'] ?: 'INR',
            'prefill'           => [
                'name'    => (string) $student['full_name'],
                'email'   => (string) $student['email'],
                'contact' => (string) ($student['phone'] ?? ''),
            ],
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // If Razorpay API call fails in test mode, report clear error
    $errMsg = $rzpData['error']['description'] ?? ($curlErr ?: 'Razorpay order creation failed.');
    $pdo->prepare("UPDATE orders SET status = 'failed', payment_status = 'failed' WHERE id = ?")->execute([$orderId]);
    http_response_code(502);
    echo json_encode(['success' => false, 'error' => 'Gateway error: ' . $errMsg]);
    exit;
}

// Dynamic UPI & QR Code Payment Mode
$upiId = (string) ($settings['upi_id'] ?? 'pyqlab@upi');
$upiName = (string) ($settings['upi_merchant_name'] ?? 'PYQLAB');
$amtStr = number_format($finalAmount, 2, '.', '');
$upiUri = 'upi://pay?pa=' . rawurlencode($upiId)
    . '&pn=' . rawurlencode($upiName)
    . '&am=' . $amtStr
    . '&cu=INR'
    . '&tn=' . rawurlencode($orderUid);

echo json_encode([
    'success'           => true,
    'mode'              => 'upi_qr',
    'order_id'          => $orderId,
    'order_number'      => $orderUid,
    'upi_id'            => $upiId,
    'upi_merchant_name' => $upiName,
    'upi_uri'           => $upiUri,
    'amount_paise'      => $amountPaise,
    'final_amount'      => $finalAmount,
    'currency'          => $settings['currency'] ?: 'INR',
], JSON_UNESCAPED_UNICODE);
