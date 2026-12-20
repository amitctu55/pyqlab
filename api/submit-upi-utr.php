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

$csrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_POST['csrf_token'] ?? '');
$sessionCsrf = (string) ($_SESSION['checkout_csrf'] ?? $_SESSION['csrf_token'] ?? '');
if ($sessionCsrf === '' || $csrf === '' || !hash_equals($sessionCsrf, $csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid or expired CSRF token. Please refresh.']);
    exit;
}

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Please sign in to submit payment details.']);
    exit;
}

ensurePaymentAndCouponSchema($pdo);

$orderId = (int) ($_POST['order_id'] ?? 0);
$utrNumber = strtoupper(trim((string) ($_POST['utr_number'] ?? '')));
$checkoutMode = (string) ($_POST['checkout_mode'] ?? 'cart');

if ($orderId <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Invalid order ID.']);
    exit;
}

if (!preg_match('/^[A-Z0-9]{10,30}$/', $utrNumber)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Please enter a valid 12-digit (or 10–30 alphanumeric) UTR / UPI Reference Number.']);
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

if (($order['payment_status'] ?? '') === 'paid') {
    http_response_code(409);
    echo json_encode(['success' => false, 'error' => 'This order is already paid and unlocked.']);
    exit;
}

// Check UTR uniqueness across all orders
$dupStmt = $pdo->prepare('SELECT id FROM orders WHERE utr_number = ? AND id != ? LIMIT 1');
$dupStmt->execute([$utrNumber, $orderId]);
if ($dupStmt->fetch()) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'This UTR / Reference Number has already been used for another order.']);
    exit;
}

// Handle optional payment screenshot upload (jpg/png/webp, max 2MB)
$proofPath = $order['payment_proof'] ?? null;
if (!empty($_FILES['payment_proof']) && ($_FILES['payment_proof']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
    $file = $_FILES['payment_proof'];
    if ((int) $file['error'] !== UPLOAD_ERR_OK) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Screenshot upload failed.']);
        exit;
    }
    if ((int) $file['size'] > 2 * 1024 * 1024) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Payment screenshot must be 2 MB or smaller.']);
        exit;
    }
    $ext = strtolower(pathinfo((string) $file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Only JPG, PNG, or WEBP screenshots are allowed.']);
        exit;
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? (string) finfo_file($finfo, (string) $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'error' => 'Invalid image file format.']);
        exit;
    }

    $uploadDir = dirname(__DIR__) . '/uploads/payment_proofs';
    if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Could not create upload directory.']);
        exit;
    }
    $filename = 'proof_' . $orderId . '_' . bin2hex(random_bytes(5)) . '.' . $ext;
    if (!move_uploaded_file((string) $file['tmp_name'], $uploadDir . '/' . $filename)) {
        http_response_code(500);
        echo json_encode(['success' => false, 'error' => 'Failed to save payment screenshot.']);
        exit;
    }
    $proofPath = 'uploads/payment_proofs/' . $filename;
}

try {
    $pdo->prepare(
        "UPDATE orders
         SET utr_number = ?, payment_proof = ?, payment_method = 'UPI / QR', gateway_name = 'upi_qr',
             gateway_txn_id = ?, status = 'pending_verification', payment_status = 'pending_verification',
             rejection_reason = NULL
         WHERE id = ? AND user_id = ?"
    )->execute([$utrNumber, $proofPath, $utrNumber, $orderId, $userId]);

    if ($checkoutMode !== 'direct') {
        $_SESSION['cart'] = [];
        try {
            $pdo->prepare('DELETE FROM cart WHERE session_id = ?')->execute([session_id()]);
        } catch (Throwable) {}
    }
    unset($_SESSION['checkout_coupon']);

    $orderNum = (string) ($order['order_number'] ?: $order['order_uid']);

    try {
        require_once __DIR__ . '/../includes/notification_helper.php';
        createNotification($pdo, [
            'recipient_user_id' => $userId,
            'recipient_role' => 'student',
            'type' => 'payment',
            'title' => 'UPI Payment Submitted',
            'message' => "UTR {$utrNumber} for order {$orderNum} has been received and is pending verification.",
            'action_url' => BASE_URL . '/subscribed-papers.php',
            'actor_user_id' => $userId,
        ]);
        logActivity(
            $pdo,
            $userId,
            'student',
            'upi.utr_submitted',
            "Order {$orderNum} UTR {$utrNumber} submitted for manual verification",
            true,
            ADMIN_URL . '/payments-transactions.php'
        );
    } catch (Throwable) {}

    echo json_encode([
        'success' => true,
        'order_number' => $orderNum,
        'redirect_url' => 'order-success.php?order=' . urlencode($orderNum),
    ], JSON_UNESCAPED_UNICODE);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Could not save UTR details: ' . $e->getMessage()]);
}
