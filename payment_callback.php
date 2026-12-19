<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: checkout.php');
    exit;
}

$userId = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
if ($userId <= 0) {
    $_SESSION['redirect_after_login'] = 'checkout.php';
    header('Location: index.php?login_required=1');
    exit;
}

// Verify CSRF token
$csrfPost = (string) ($_POST['csrf_token'] ?? '');
$csrfSession = (string) ($_SESSION['checkout_csrf'] ?? '');
if ($csrfPost === '' || $csrfSession === '' || !hash_equals($csrfSession, $csrfPost)) {
    $_SESSION['payment_error'] = 'Invalid or expired checkout session. Please try again.';
    header('Location: checkout.php');
    exit;
}

// Verify user exists
$uStmt = $pdo->prepare('SELECT id, full_name, email, phone FROM users WHERE id = ? LIMIT 1');
$uStmt->execute([$userId]);
$student = $uStmt->fetch();
if (!$student) {
    header('Location: login.php');
    exit;
}

$checkoutMode = ($_POST['checkout_mode'] ?? 'cart') === 'direct' ? 'direct' : 'cart';
$items = [];
$subtotal = 0.0;

// Strictly re-fetch item names, durations, and official prices from MySQL
if ($checkoutMode === 'direct') {
    $dType = strtolower(trim((string) ($_POST['direct_type'] ?? '')));
    $dId = (int) ($_POST['direct_id'] ?? 0);
    if ($dType === 'course' && $dId > 0) {
        $q = $pdo->prepare('SELECT id, title, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$dId]);
        $r = $q->fetch();
        if ($r) {
            $price = round((float) $r['price_inr'], 2);
            $items[] = [
                'item_type' => 'course',
                'item_id' => (int) $r['id'],
                'item_title' => (string) $r['title'],
                'unit_price' => $price,
                'duration_days' => 365,
            ];
            $subtotal += $price;
        }
    } elseif ($dType === 'pass' && $dId > 0) {
        $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$dId]);
        $r = $q->fetch();
        if (!$r) {
            $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$dId]);
            $r = $q->fetch();
        }
        if ($r) {
            $price = round((float) $r['price_inr'], 2);
            $items[] = [
                'item_type' => 'pass',
                'item_id' => (int) $r['id'],
                'item_title' => (string) $r['name'],
                'unit_price' => $price,
                'duration_days' => (int) $r['duration_days'],
            ];
            $subtotal += $price;
        }
    }
} else {
    $cart = $_SESSION['cart'] ?? [];
    foreach ($cart as $it) {
        $type = ($it['item_type'] ?? '') === 'pass' ? 'pass' : 'course';
        $id = (int) ($it['item_id'] ?? 0);
        if ($id <= 0) {
            continue;
        }
        if ($type === 'course') {
            $q = $pdo->prepare('SELECT id, title, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $r = $q->fetch();
            if (!$r) {
                continue;
            }
            $price = round((float) $r['price_inr'], 2);
            $items[] = [
                'item_type' => 'course',
                'item_id' => (int) $r['id'],
                'item_title' => (string) $r['title'],
                'unit_price' => $price,
                'duration_days' => 365,
            ];
            $subtotal += $price;
        } else {
            $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$id]);
            $r = $q->fetch();
            if (!$r) {
                $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
                $q->execute([$id]);
                $r = $q->fetch();
            }
            if (!$r) {
                continue;
            }
            $price = round((float) $r['price_inr'], 2);
            $items[] = [
                'item_type' => 'pass',
                'item_id' => (int) $r['id'],
                'item_title' => (string) $r['name'],
                'unit_price' => $price,
                'duration_days' => (int) $r['duration_days'],
            ];
            $subtotal += $price;
        }
    }
}

if (empty($items)) {
    $_SESSION['payment_error'] = 'No valid items found for checkout.';
    header('Location: cart.php');
    exit;
}

// Server-side coupon validation
$couponCode = strtoupper(trim((string) ($_POST['coupon_code'] ?? ($_SESSION['checkout_coupon'] ?? ''))));
$discount = 0.0;
if ($couponCode !== '') {
    $cStmt = $pdo->prepare('SELECT * FROM discount_coupons WHERE code = ? AND is_active = 1 LIMIT 1');
    $cStmt->execute([$couponCode]);
    $c = $cStmt->fetch();
    if ($c
        && (empty($c['expiry_date']) || strtotime((string) $c['expiry_date']) >= strtotime(date('Y-m-d')))
        && (int) $c['used_count'] < (int) $c['usage_limit']
        && $subtotal >= (float) $c['min_order_amount']
    ) {
        if ($c['discount_type'] === 'percentage') {
            $discount = round($subtotal * ((float) $c['discount_value'] / 100), 2);
            if (!empty($c['max_discount']) && (float) $c['max_discount'] > 0) {
                $discount = min($discount, (float) $c['max_discount']);
            }
        } else {
            $discount = round((float) $c['discount_value'], 2);
        }
        $discount = min($discount, $subtotal);
    } else {
        $couponCode = '';
    }
}

$totalAmount = max(0.0, round($subtotal - $discount, 2));
$paymentMode = (string) ($_POST['payment_mode'] ?? '');
if ($totalAmount > 0.0 && $paymentMode !== 'razorpay') {
    $_SESSION['payment_error'] = 'Demo/Simulated payments are disabled. Please complete payment via Dynamic UPI QR or Razorpay on Checkout.';
    header('Location: checkout.php');
    exit;
}

$gatewayOrderId = trim((string) ($_POST['razorpay_order_id'] ?? ''));
$gatewayTxnId = trim((string) ($_POST['razorpay_payment_id'] ?? ''));
$rzpSignature = trim((string) ($_POST['razorpay_signature'] ?? ''));

if ($totalAmount > 0.0) {
    if ($gatewayOrderId === '' || $gatewayTxnId === '' || $rzpSignature === '') {
        $_SESSION['payment_error'] = 'Missing Razorpay payment signature. Payment cannot be verified.';
        header('Location: checkout.php');
        exit;
    }

    require_once __DIR__ . '/includes/payment_helpers.php';
    $paySettings = getPaymentSettings($pdo, true);
    $rzpSecret = trim((string) ($paySettings['api_key_secret'] ?? ''));
    if ($rzpSecret === '') {
        try {
            $sStmt = $pdo->prepare('SELECT setting_value FROM cms_settings WHERE setting_key = "razorpay_key_secret" LIMIT 1');
            $sStmt->execute();
            $rzpSecret = trim((string) ($sStmt->fetchColumn() ?: ''));
        } catch (Throwable) {}
    }

    if ($rzpSecret === '') {
        $_SESSION['payment_error'] = 'Razorpay secret key is not configured on the server.';
        header('Location: checkout.php');
        exit;
    }

    $expectedSig = hash_hmac('sha256', $gatewayOrderId . '|' . $gatewayTxnId, $rzpSecret);
    if (!hash_equals($expectedSig, $rzpSignature)) {
        $_SESSION['payment_error'] = 'Razorpay signature verification failed. Please contact support.';
        header('Location: checkout.php');
        exit;
    }
} else {
    $gatewayOrderId = 'FREE-COUPON-' . strtoupper(bin2hex(random_bytes(4)));
    $gatewayTxnId = 'FREE-' . strtoupper(bin2hex(random_bytes(5)));
}

$paymentMethodLabel = $totalAmount <= 0.0 ? '100% Coupon Discount' : 'Razorpay Online';
$orderUid = 'PYQ-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));

$pdo->beginTransaction();
try {
    // 1. Create pending order
    $oIns = $pdo->prepare(
        'INSERT INTO orders (order_uid, user_id, subtotal, coupon_code, discount_amount, total_amount, payment_method, gateway_order_id, gateway_txn_id, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, "pending")'
    );
    $oIns->execute([
        $orderUid,
        $userId,
        $subtotal,
        $couponCode !== '' ? $couponCode : null,
        $discount,
        $totalAmount,
        $paymentMethodLabel,
        $gatewayOrderId,
        $gatewayTxnId,
    ]);
    $orderId = (int) $pdo->lastInsertId();

    // 2. Insert order_items & unlock subscriptions/courses
    $oiIns = $pdo->prepare('INSERT INTO order_items (order_id, item_type, item_id, item_title, unit_price) VALUES (?, ?, ?, ?, ?)');

    $subNullIns = $pdo->prepare(
        'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
         VALUES (?, ?, ?, ?, ?, NULL, "active")'
    );
    $subDaysIns = $pdo->prepare(
        'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
         VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? DAY), "active")'
    );

    $legNullIns = $pdo->prepare(
        'INSERT INTO subscriptions (user_id, plan_id, coupon_code, amount_paid, status, expires_at)
         VALUES (?, ?, ?, ?, "active", NULL)'
    );
    $legDaysIns = $pdo->prepare(
        'INSERT INTO subscriptions (user_id, plan_id, coupon_code, amount_paid, status, expires_at)
         VALUES (?, ?, ?, ?, "active", DATE_ADD(NOW(), INTERVAL ? DAY))'
    );

    $ucIns = $pdo->prepare(
        'INSERT INTO user_courses (user_id, course_id, order_id, status)
         VALUES (?, ?, ?, "active")
         ON DUPLICATE KEY UPDATE order_id = VALUES(order_id), status = "active"'
    );

    foreach ($items as $it) {
        $oiIns->execute([$orderId, $it['item_type'], $it['item_id'], $it['item_title'], $it['unit_price']]);

        if ($it['item_type'] === 'pass') {
            $days = (int) $it['duration_days'];
            $isLifetime = $days >= 3650;
            if ($isLifetime) {
                $subNullIns->execute([$userId, $orderId, 'pass_plan', (string) $it['item_id'], $it['item_title']]);
                $legNullIns->execute([$userId, $it['item_id'], $couponCode !== '' ? $couponCode : null, $it['unit_price']]);
            } else {
                $subDaysIns->execute([$userId, $orderId, 'pass_plan', (string) $it['item_id'], $it['item_title'], max(1, $days)]);
                $legDaysIns->execute([$userId, $it['item_id'], $couponCode !== '' ? $couponCode : null, $it['unit_price'], max(1, $days)]);
            }
        } else {
            $ucIns->execute([$userId, $it['item_id'], $orderId]);
            $subDaysIns->execute([$userId, $orderId, 'sub_course', (string) $it['item_id'], $it['item_title'], 365]);
        }
    }

    // 3. Mark order as paid
    $pdo->prepare('UPDATE orders SET status = "paid" WHERE id = ?')->execute([$orderId]);

    // 4. Increment coupon usage if applied
    if ($couponCode !== '') {
        $pdo->prepare('UPDATE discount_coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$couponCode]);
    }

    $pdo->commit();
} catch (Throwable $e) {
    $pdo->rollBack();
    $_SESSION['payment_error'] = 'Payment fulfillment failed: ' . $e->getMessage();
    header('Location: checkout.php');
    exit;
}

// Clear cart session & DB cart rows
$_SESSION['cart'] = [];
unset($_SESSION['checkout_coupon'], $_SESSION['checkout_csrf']);
$sessionId = session_id();
if ($sessionId !== '') {
    try {
        $pdo->prepare('DELETE FROM cart WHERE session_id = ?')->execute([$sessionId]);
    } catch (Throwable) {}
}

if (!empty($_SESSION['return_to_test_url'])) {
    $_SESSION['last_unlocked_test_url'] = $_SESSION['return_to_test_url'];
    $_SESSION['last_unlocked_test_label'] = $_SESSION['return_to_test_label'] ?? 'Unlocked Test';
    unset($_SESSION['return_to_test_url'], $_SESSION['return_to_test_label']);
    header('Location: cart.php?payment=success');
    exit;
}

header('Location: student.php?payment=success');
exit;
