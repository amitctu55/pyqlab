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
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Authentication required.']);
    exit;
}

ensurePaymentAndCouponSchema($pdo);

$orderId = (int) ($input['order_id'] ?? 0);
if ($orderId <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Invalid order ID.']);
    exit;
}

$oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? AND user_id = ? LIMIT 1');
$oStmt->execute([$orderId, $userId]);
$order = $oStmt->fetch();
if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Order not found.']);
    exit;
}

$statusReq = strtolower(trim((string) ($input['status'] ?? 'paid')));
if (in_array($statusReq, ['failed', 'cancelled'], true)) {
    $pdo->prepare("UPDATE orders SET status = 'failed', payment_status = 'failed' WHERE id = ? AND payment_status != 'paid'")
        ->execute([$orderId]);
    try {
        require_once __DIR__ . '/../includes/AuditService.php';
        AuditService::logActivity(
            $pdo,
            !empty($order['user_id']) ? (int) $order['user_id'] : null,
            'student',
            'payment.failed',
            "Payment {$statusReq} for Order #{$orderId}",
            true
        );
    } catch (Throwable) {}
    http_response_code(200);
    echo json_encode([
        'success' => false,
        'failed'  => true,
        'error'   => $statusReq === 'cancelled'
            ? 'Payment was cancelled. No amount was charged and no courses were unlocked.'
            : 'Payment failed at gateway. You can retry safely below.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$gatewayOrderId = trim((string) ($input['razorpay_order_id'] ?? $input['gateway_order_id'] ?? $order['gateway_order_id'] ?? ''));
$gatewayPaymentId = trim((string) ($input['razorpay_payment_id'] ?? $input['gateway_payment_id'] ?? ''));
$signature = trim((string) ($input['razorpay_signature'] ?? $input['gateway_signature'] ?? ''));

if ($gatewayOrderId === '' || $gatewayPaymentId === '' || $signature === '') {
    $pdo->prepare("UPDATE orders SET status = 'failed', payment_status = 'failed' WHERE id = ? AND payment_status != 'paid'")
        ->execute([$orderId]);
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Missing payment verification parameters.']);
    exit;
}

// Block demo/sandbox payment verification completely
$gatewayName = (string) ($order['gateway_name'] ?? '');
if ($gatewayName !== 'razorpay' || str_starts_with($gatewayPaymentId, 'pay_sbx_') || str_starts_with($gatewayPaymentId, 'pay_Sim_')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Demo/Sandbox payment verification is disabled.']);
    exit;
}

$settings = getPaymentSettings($pdo, true);
$secret = (string) ($settings['api_key_secret'] ?? '');

if ($secret === '') {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Gateway secret is not configured.']);
    exit;
}

$expectedSignature = hash_hmac('sha256', $gatewayOrderId . '|' . $gatewayPaymentId, $secret);
if (!hash_equals($expectedSignature, $signature)) {
    $pdo->prepare("UPDATE orders SET status = 'failed', payment_status = 'failed' WHERE id = ? AND payment_status != 'paid'")
        ->execute([$orderId]);
    try {
        require_once __DIR__ . '/../includes/AuditService.php';
        AuditService::logActivity(
            $pdo,
            !empty($order['user_id']) ? (int) $order['user_id'] : null,
            'student',
            'payment.signature_failed',
            "Payment signature verification failed for Order #{$orderId}",
            true
        );
    } catch (Throwable) {}
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Payment signature verification failed.']);
    exit;
}

try {
    $paidOrder = fulfillPaidOrder($pdo, $orderId, $gatewayPaymentId, $signature, session_id());
    try {
        require_once __DIR__ . '/../includes/AuditService.php';
        $invNo = (string) ($paidOrder['invoice_number'] ?? $paidOrder['order_number'] ?? $orderId);
        AuditService::logActivity(
            $pdo,
            !empty($order['user_id']) ? (int) $order['user_id'] : null,
            'student',
            'invoice.generated',
            "Payment verified & GST invoice generated ({$invNo}) for Order #{$orderId}"
        );
    } catch (Throwable) {}
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Order fulfillment failed: ' . $e->getMessage()]);
    exit;
}

if (($input['checkout_mode'] ?? 'cart') !== 'direct') {
    $_SESSION['cart'] = [];
}
unset($_SESSION['checkout_coupon']);

$orderNumber = (string) ($paidOrder['order_number'] ?? $paidOrder['order_uid'] ?? '');

echo json_encode([
    'success'      => true,
    'order_id'     => $orderId,
    'order_number' => $orderNumber,
    'redirect_url' => 'order-success.php?order=' . urlencode($orderNumber),
], JSON_UNESCAPED_UNICODE);
