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

$finalAmount = max(0.0, round($subtotal - $discount, 2));
$settings = getPaymentSettings($pdo, true);

// Determine gateway mode: free order, razorpay, or sandbox
$requestedMode = (string) ($input['payment_mode'] ?? '');
$useRazorpay = ($settings['active_gateway'] === 'razorpay'
    && $settings['api_key_id'] !== ''
    && $settings['api_key_secret'] !== ''
    && $requestedMode !== 'sandbox');

$gatewayName = ($finalAmount <= 0.0) ? 'free_coupon' : ($useRazorpay ? 'razorpay' : 'demo_test');
$paymentMethodLabel = match ($gatewayName) {
    'free_coupon' => '100% Coupon Discount (Free)',
    'razorpay'    => 'Razorpay (' . ucfirst($settings['gateway_mode']) . ')',
    default       => 'Localhost Sandbox Mode',
};

$orderUid = 'PYQ-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));

$pdo->beginTransaction();
try {
    $oIns = $pdo->prepare(
        "INSERT INTO orders
            (order_uid, order_number, user_id, subtotal, subtotal_amount, coupon_id, coupon_code,
             discount_amount, total_amount, final_amount, payment_method, gateway_name, status, payment_status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'pending', 'pending')"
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
        $finalAmount,
        $finalAmount,
        $paymentMethodLabel,
        $gatewayName,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    $oiIns = $pdo->prepare('INSERT INTO order_items (order_id, item_type, item_id, item_title, unit_price) VALUES (?, ?, ?, ?, ?)');
    foreach ($items as $it) {
        $oiIns->execute([$orderId, $it['item_type'], $it['item_id'], $it['item_title'], $it['unit_price']]);
    }

    // Handle 100% Discount (₹0 Final Amount) immediately
    if ($finalAmount <= 0.0) {
        $freeTxn = 'FREE-' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        fulfillPaidOrder($pdo, $orderId, $freeTxn, 'free_coupon_100pct', session_id());
        $pdo->commit();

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

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not create order: ' . $e->getMessage()]);
    exit;
}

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

// Localhost Sandbox / Test Mode
$sbxOrderId = 'order_sbx_' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
$sbxPaymentId = 'pay_sbx_' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
$sbxSignature = hash_hmac('sha256', $sbxOrderId . '|' . $sbxPaymentId, getSecretEncryptionKey());

$pdo->prepare('UPDATE orders SET gateway_order_id = ? WHERE id = ?')->execute([$sbxOrderId, $orderId]);

echo json_encode([
    'success'            => true,
    'mode'               => 'sandbox',
    'order_id'           => $orderId,
    'order_number'       => $orderUid,
    'gateway_order_id'   => $sbxOrderId,
    'sandbox_payment_id' => $sbxPaymentId,
    'sandbox_signature'  => $sbxSignature,
    'amount_paise'       => $amountPaise,
    'final_amount'       => $finalAmount,
    'currency'           => $settings['currency'] ?: 'INR',
], JSON_UNESCAPED_UNICODE);
