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
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token. Please refresh the page.']);
    exit;
}

$action = (string) ($input['action'] ?? 'apply');
$mode = (($input['checkout_mode'] ?? 'cart') === 'direct') ? 'direct' : 'cart';
$directType = strtolower(trim((string) ($input['direct_type'] ?? '')));
$directId = (int) ($input['direct_id'] ?? 0);
$buyerState = trim((string) ($input['buyer_state'] ?? ''));

$repriced = repriceCheckoutItems($pdo, $mode, $_SESSION['cart'] ?? [], $directType, $directId);
$items = $repriced['items'];
$subtotal = $repriced['subtotal'];
$paySettings = getPaymentSettings($pdo, false);

if (empty($items)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Your cart is empty.']);
    exit;
}

if ($action === 'remove') {
    unset($_SESSION['checkout_coupon']);
    $gst = calculateOrderGst($subtotal, $paySettings, $buyerState);
    echo json_encode([
        'success'         => true,
        'removed'         => true,
        'coupon_code'     => '',
        'subtotal'        => $subtotal,
        'discount_amount' => 0.0,
        'final_amount'    => $gst['final_amount'],
        'gst'             => $gst,
        'is_free_order'   => ($gst['final_amount'] <= 0.0),
        'message'         => 'Coupon removed.',
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
$code = strtoupper(trim((string) ($input['code'] ?? '')));

$res = validateAndCalculateCoupon($pdo, $code, $userId, $items, $subtotal);
if (!$res['valid']) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => $res['error']], JSON_UNESCAPED_UNICODE);
    exit;
}

$_SESSION['checkout_coupon'] = $res['coupon_code'];
$gst = calculateOrderGst((float) $res['final_amount'], $paySettings, $buyerState);

echo json_encode([
    'success'         => true,
    'coupon_id'       => $res['coupon_id'],
    'coupon_code'     => $res['coupon_code'],
    'discount_type'   => $res['discount_type'],
    'discount_value'  => $res['discount_value'],
    'subtotal'        => $subtotal,
    'discount_amount' => $res['discount_amount'],
    'final_amount'    => $gst['final_amount'],
    'gst'             => $gst,
    'is_free_order'   => ($gst['final_amount'] <= 0.0),
    'message'         => $res['message'],
], JSON_UNESCAPED_UNICODE);
