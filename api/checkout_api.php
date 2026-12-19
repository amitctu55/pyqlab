<?php
declare(strict_types=1);

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';
setCorsHeaders();

$config = require __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';

$action = trim((string) ($_GET['action'] ?? ''), '/');

/**
 * Resolve current logged-in student/user from PHP session or Bearer JWT.
 */
function resolveCurrentStudent(PDO $pdo, array $config): ?array
{
    if (!empty($_SESSION['student'])) {
        return $_SESSION['student'];
    }
    if (!empty($_SESSION['user_id'])) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.phone, r.slug AS role_slug
             FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1'
        );
        $stmt->execute([(int) $_SESSION['user_id']]);
        $row = $stmt->fetch();
        if ($row) {
            $_SESSION['student'] = $row;
            return $row;
        }
    }
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+(.+)$/i', $authHeader)) {
        try {
            $u = AuthMiddleware::authenticate($pdo, $config);
            $_SESSION['user_id'] = (int) $u['id'];
            $_SESSION['student'] = [
                'id' => (int) $u['id'],
                'full_name' => $u['full_name'],
                'email' => $u['email'],
                'phone' => $u['phone'] ?? '',
                'role_slug' => $u['role_slug'] ?? 'student',
            ];
            return $_SESSION['student'];
        } catch (Throwable) {
            return null;
        }
    }
    return null;
}

/**
 * Re-price cart items strictly from MySQL so client cannot tamper with prices.
 */
function sanitizeAndPriceCart(PDO $pdo, array $rawItems): array
{
    $clean = [];
    $seen = [];
    foreach ($rawItems as $item) {
        if (!is_array($item)) {
            continue;
        }
        $type = ($item['item_type'] ?? '') === 'pass_plan' ? 'pass_plan' : 'sub_course';
        $itemId = trim((string) ($item['item_id'] ?? ''));
        if ($itemId === '') {
            continue;
        }
        $key = $type . '::' . $itemId;
        if (isset($seen[$key])) {
            continue;
        }

        if ($type === 'pass_plan') {
            $stmt = $pdo->prepare('SELECT id, name, duration_days, price_inr, badge FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $stmt->execute([(int) $itemId]);
            $plan = $stmt->fetch();
            if (!$plan) {
                continue;
            }
            $seen[$key] = true;
            $clean[] = [
                'item_type' => 'pass_plan',
                'item_id' => (string) $plan['id'],
                'item_name' => (string) $plan['name'],
                'exam_category' => 'PASS PLAN',
                'validity_label' => ((int) $plan['duration_days'] >= 3650 ? 'Lifetime Access' : $plan['duration_days'] . ' Days'),
                'duration_days' => (int) $plan['duration_days'],
                'price' => round((float) $plan['price_inr'], 2),
            ];
        } else {
            // Expected item_id like "UPSC::CSE"
            $parts = explode('::', $itemId, 2);
            $exam = trim((string) ($parts[0] ?? ''));
            $sub = trim((string) ($parts[1] ?? ''));
            $price = 499.00;
            $durationDays = 365;
            if ($exam !== '' && $sub !== '') {
                $seStmt = $pdo->prepare(
                    'SELECT se.access_type, se.selling_price, se.validity_days
                     FROM sub_exams se
                     JOIN exam_categories ec ON ec.id = se.exam_category_id
                     WHERE REPLACE(UPPER(ec.exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")
                       AND UPPER(se.sub_exam_code) = UPPER(?)
                       AND se.is_active = 1
                     LIMIT 1'
                );
                $seStmt->execute([$exam, $sub]);
                $seRow = $seStmt->fetch();
                if ($seRow) {
                    $price = ($seRow['access_type'] === 'free') ? 0.00 : (float) $seRow['selling_price'];
                    $durationDays = max(1, (int) ($seRow['validity_days'] ?? 365));
                } else {
                    $stmt = $pdo->prepare('SELECT selling_price FROM sub_course_pricing WHERE exam_category = ? AND sub_course_name = ? LIMIT 1');
                    $stmt->execute([$exam, $sub]);
                    $dbPrice = $stmt->fetchColumn();
                    if ($dbPrice !== false) {
                        $price = (float) $dbPrice;
                    }
                }
            }
            $seen[$key] = true;
            $clean[] = [
                'item_type' => 'sub_course',
                'item_id' => $itemId,
                'item_name' => trim((string) ($item['item_name'] ?? ($exam . ' ' . $sub . ' (2011–2026)'))),
                'exam_category' => $exam ?: 'COURSE',
                'validity_label' => ($durationDays >= 3650 ? 'Lifetime Access' : $durationDays . ' Days Access'),
                'duration_days' => $durationDays,
                'price' => round($price, 2),
            ];
        }
    }
    return $clean;
}

function validateCouponAndComputeDiscount(PDO $pdo, string $rawCode, float $subtotal): array
{
    $code = strtoupper(trim($rawCode));
    if ($code === '') {
        return ['valid' => false, 'error' => 'Please enter a coupon code.'];
    }

    $stmt = $pdo->prepare('SELECT * FROM discount_coupons WHERE code = ? LIMIT 1');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();
    $sourceTable = 'discount_coupons';

    if (!$coupon) {
        $stmt2 = $pdo->prepare('SELECT *, "coupons" AS _src FROM coupons WHERE code = ? LIMIT 1');
        $stmt2->execute([$code]);
        $c2 = $stmt2->fetch();
        if ($c2) {
            $sourceTable = 'coupons';
            $coupon = [
                'id' => $c2['id'],
                'code' => $c2['code'],
                'discount_type' => $c2['discount_type'] === 'percent' ? 'percentage' : 'flat',
                'discount_value' => $c2['discount_value'],
                'min_order_amount' => 0.00,
                'max_discount' => null,
                'usage_limit' => $c2['max_uses'],
                'used_count' => $c2['used_count'],
                'expiry_date' => $c2['expires_at'],
                'is_active' => $c2['is_active'],
            ];
        }
    }

    if (!$coupon || !(int) $coupon['is_active']) {
        return ['valid' => false, 'error' => "Coupon '{$code}' is invalid or inactive."];
    }
    if (!empty($coupon['expiry_date']) && strtotime((string) $coupon['expiry_date']) < strtotime(date('Y-m-d'))) {
        return ['valid' => false, 'error' => "Coupon '{$code}' has expired."];
    }
    if ((int) $coupon['used_count'] >= (int) $coupon['usage_limit']) {
        return ['valid' => false, 'error' => "Coupon '{$code}' usage limit has been reached."];
    }
    $minOrder = (float) ($coupon['min_order_amount'] ?? 0);
    if ($subtotal < $minOrder) {
        return ['valid' => false, 'error' => "Minimum order amount of ₹" . number_format($minOrder, 0) . " required for '{$code}'."];
    }

    $discount = 0.0;
    if ($coupon['discount_type'] === 'percentage') {
        $discount = round($subtotal * ((float) $coupon['discount_value'] / 100), 2);
        if (!empty($coupon['max_discount']) && (float) $coupon['max_discount'] > 0) {
            $discount = min($discount, (float) $coupon['max_discount']);
        }
    } else {
        $discount = round((float) $coupon['discount_value'], 2);
    }
    $discount = min($discount, $subtotal);
    $finalAmount = max(0.0, round($subtotal - $discount, 2));

    return [
        'valid' => true,
        'source_table' => $sourceTable,
        'coupon_code' => $code,
        'discount_amount' => $discount,
        'final_amount' => $finalAmount,
    ];
}

try {
    switch ($action) {
        case 'check_auth':
            $student = resolveCurrentStudent($pdo, $config);
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                $b = getJsonBody();
                if (isset($b['cart']) && is_array($b['cart'])) {
                    $priced = sanitizeAndPriceCart($pdo, $b['cart']);
                    $_SESSION['cart'] = $priced;
                    if (!$student) {
                        $_SESSION['pending_checkout_cart'] = $priced;
                    }
                }
            }
            $cart = $_SESSION['cart'] ?? ($_SESSION['pending_checkout_cart'] ?? []);
            jsonResponse([
                'success' => true,
                'authenticated' => !empty($student),
                'student' => $student,
                'cart' => $cart,
            ]);
            break;

        case 'sync_cart':
            $b = getJsonBody();
            $priced = sanitizeAndPriceCart($pdo, is_array($b['cart'] ?? null) ? $b['cart'] : []);
            $_SESSION['cart'] = $priced;
            $subtotal = array_reduce($priced, static fn (float $sum, array $i): float => $sum + $i['price'], 0.0);
            jsonResponse([
                'success' => true,
                'cart' => $priced,
                'subtotal' => round($subtotal, 2),
                'count' => count($priced),
            ]);
            break;

        case 'apply_coupon':
            $b = getJsonBody();
            $code = trim((string) ($b['code'] ?? ''));
            $cart = !empty($b['cart']) && is_array($b['cart'])
                ? sanitizeAndPriceCart($pdo, $b['cart'])
                : ($_SESSION['cart'] ?? []);
            $subtotal = !empty($cart)
                ? array_reduce($cart, static fn (float $sum, array $i): float => $sum + $i['price'], 0.0)
                : max(0.0, (float) ($b['subtotal'] ?? 0));

            if ($subtotal <= 0) {
                errorResponse('Your cart is empty.', 422);
            }

            $res = validateCouponAndComputeDiscount($pdo, $code, $subtotal);
            if (!$res['valid']) {
                errorResponse($res['error'], 422);
            }

            $_SESSION['checkout_coupon'] = $res['coupon_code'];
            jsonResponse([
                'success' => true,
                'coupon_code' => $res['coupon_code'],
                'subtotal' => round($subtotal, 2),
                'discount_amount' => $res['discount_amount'],
                'final_amount' => $res['final_amount'],
                'message' => "Coupon \"{$res['coupon_code']}\" applied! You saved ₹" . number_format($res['discount_amount'], 0),
            ]);
            break;

        case 'remove_coupon':
            unset($_SESSION['checkout_coupon']);
            jsonResponse(['success' => true]);
            break;

        case 'create_order':
            $student = resolveCurrentStudent($pdo, $config);
            if (!$student) {
                errorResponse('Please sign in to proceed with checkout.', 401);
            }

            $b = getJsonBody();
            $rawCart = is_array($b['cart'] ?? null) ? $b['cart'] : ($_SESSION['cart'] ?? []);
            $cart = sanitizeAndPriceCart($pdo, $rawCart);
            if (empty($cart)) {
                errorResponse('Your cart is empty. Add at least one course or pass plan.', 422);
            }
            $_SESSION['cart'] = $cart;

            $subtotal = round(array_reduce($cart, static fn (float $sum, array $i): float => $sum + $i['price'], 0.0), 2);
            $couponCode = strtoupper(trim((string) ($b['coupon_code'] ?? ($_SESSION['checkout_coupon'] ?? ''))));
            $discountAmount = 0.00;
            $finalAmount = $subtotal;

            if ($couponCode !== '') {
                $cRes = validateCouponAndComputeDiscount($pdo, $couponCode, $subtotal);
                if ($cRes['valid']) {
                    $discountAmount = $cRes['discount_amount'];
                    $finalAmount = $cRes['final_amount'];
                } else {
                    $couponCode = '';
                }
            }

            $orderUid = 'PYQ-' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 10));
            $first = $cart[0];
            $itemTitle = count($cart) === 1
                ? $first['item_name']
                : $first['item_name'] . ' +' . (count($cart) - 1) . ' more';
            $itemType = $first['item_type'] === 'pass_plan' ? 'pass' : 'sub_course';

            $stmt = $pdo->prepare(
                'INSERT INTO payment_orders
                 (order_uid, user_id, student_id, student_name, student_email, student_phone, item_type, item_id, item_title, items_json, subtotal, coupon_code, discount_amount, amount_inr, final_amount, payment_method, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "Razorpay / UPI", "pending")'
            );
            $stmt->execute([
                $orderUid,
                (int) $student['id'],
                (int) $student['id'],
                (string) $student['full_name'],
                (string) $student['email'],
                (string) ($student['phone'] ?? ''),
                $itemType,
                (string) $first['item_id'],
                mb_substr($itemTitle, 0, 195),
                json_encode($cart, JSON_UNESCAPED_UNICODE),
                $subtotal,
                $couponCode !== '' ? $couponCode : null,
                $discountAmount,
                $finalAmount,
                $finalAmount,
            ]);

            $cmsRows = $pdo->query("SELECT setting_key, setting_value FROM cms_settings WHERE setting_key IN ('razorpay_key_id','razorpay_mode')")->fetchAll();
            $cms = [];
            foreach ($cmsRows as $r) {
                $cms[$r['setting_key']] = $r['setting_value'];
            }
            $rzpKey = (string) ($cms['razorpay_key_id'] ?? 'rzp_test_pyqlab2026');
            $rzpMode = (string) ($cms['razorpay_mode'] ?? 'test');
            $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
            $isLocal = str_contains($host, 'localhost') || str_contains($host, '127.0.0.1');
            $useSimulator = $isLocal || $rzpMode === 'test' || str_starts_with($rzpKey, 'rzp_test_');

            jsonResponse([
                'success' => true,
                'order' => [
                    'id' => (int) $pdo->lastInsertId(),
                    'order_uid' => $orderUid,
                    'subtotal' => $subtotal,
                    'coupon_code' => $couponCode,
                    'discount_amount' => $discountAmount,
                    'final_amount' => $finalAmount,
                    'items' => $cart,
                    'student_name' => $student['full_name'],
                    'student_email' => $student['email'],
                    'student_phone' => $student['phone'] ?? '',
                ],
                'razorpay' => [
                    'key_id' => $rzpKey,
                    'mode' => $rzpMode,
                    'amount_paise' => (int) round($finalAmount * 100),
                    'use_simulator' => $useSimulator,
                ],
            ], 201);
            break;

        case 'verify_payment':
            $student = resolveCurrentStudent($pdo, $config);
            if (!$student) {
                errorResponse('Authentication required.', 401);
            }

            $b = getJsonBody();
            $orderUid = trim((string) ($b['order_uid'] ?? ''));
            $simStatus = trim((string) ($b['simulate_status'] ?? ''));
            $method = trim((string) ($b['payment_method'] ?? 'UPI (Razorpay Test)'));
            $rzpPayId = trim((string) ($b['razorpay_payment_id'] ?? ''));
            $rzpOrderId = trim((string) ($b['razorpay_order_id'] ?? ''));
            $rzpSig = trim((string) ($b['razorpay_signature'] ?? ''));

            $oStmt = $pdo->prepare('SELECT * FROM payment_orders WHERE order_uid = ? LIMIT 1');
            $oStmt->execute([$orderUid]);
            $order = $oStmt->fetch();
            if (!$order) {
                errorResponse('Order not found.', 404);
            }
            if ((int) ($order['student_id'] ?? $order['user_id']) !== (int) $student['id']) {
                errorResponse('Unauthorized order access.', 403);
            }

            if ($simStatus === 'failed') {
                $pdo->prepare('UPDATE payment_orders SET status = "failed", payment_method = ? WHERE id = ?')
                    ->execute([$method, (int) $order['id']]);
                errorResponse('Payment failed or was cancelled by user.', 400);
            }

            if ($simStatus !== '') {
                errorResponse('Demo/Sandbox payment simulation is disabled.', 403);
            }

            if ($rzpOrderId === '' || $rzpPayId === '' || $rzpSig === '') {
                errorResponse('Missing Razorpay payment verification parameters. Please use Dynamic UPI QR checkout.', 400);
            }

            require_once __DIR__ . '/../includes/payment_helpers.php';
            $paySettings = getPaymentSettings($pdo, true);
            $secret = trim((string) ($paySettings['api_key_secret'] ?? ''));
            if ($secret === '') {
                $secret = (string) ($pdo->query("SELECT setting_value FROM cms_settings WHERE setting_key = 'razorpay_key_secret' LIMIT 1")->fetchColumn() ?: '');
            }
            if ($secret === '') {
                errorResponse('Razorpay secret key is not configured on the server.', 503);
            }
            $expected = hash_hmac('sha256', $rzpOrderId . '|' . $rzpPayId, $secret);
            if (!hash_equals($expected, $rzpSig)) {
                $pdo->prepare('UPDATE payment_orders SET status = "failed" WHERE id = ?')->execute([(int) $order['id']]);
                errorResponse('Payment signature verification failed.', 400);
            }

            $txnId = $rzpPayId;
            $items = json_decode((string) ($order['items_json'] ?? '[]'), true) ?: [[
                'item_type' => $order['item_type'] === 'pass' ? 'pass_plan' : 'sub_course',
                'item_id' => $order['item_id'],
                'item_name' => $order['item_title'],
                'duration_days' => 365,
                'price' => (float) $order['final_amount'],
            ]];

            $pdo->beginTransaction();
            try {
                $lockStmt = $pdo->prepare('SELECT status FROM payment_orders WHERE id = ? FOR UPDATE');
                $lockStmt->execute([(int) $order['id']]);
                $lockedStatus = (string) ($lockStmt->fetchColumn() ?: '');
                if ($lockedStatus === 'success') {
                    $pdo->rollBack();
                    errorResponse('Order has already been verified.', 409);
                }

                $pdo->prepare(
                    'UPDATE payment_orders
                     SET status = "success", gateway_txn_id = ?, gateway_order_id = ?, payment_method = ?
                     WHERE id = ?'
                )->execute([$txnId, $rzpOrderId, $method, (int) $order['id']]);

                if (!empty($order['coupon_code'])) {
                    $pdo->prepare('UPDATE discount_coupons SET used_count = used_count + 1 WHERE code = ?')
                        ->execute([$order['coupon_code']]);
                    $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?')
                        ->execute([$order['coupon_code']]);
                }

                $subIns = $pdo->prepare(
                    'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
                     VALUES (?, ?, ?, ?, ?, ?, "active")'
                );
                $legacyPassIns = $pdo->prepare(
                    'INSERT INTO subscriptions (user_id, plan_id, coupon_code, amount_paid, status, expires_at)
                     VALUES (?, ?, ?, ?, "active", ?)'
                );

                foreach ($items as $it) {
                    $days = max(1, (int) ($it['duration_days'] ?? 365));
                    $validUntil = date('Y-m-d H:i:s', strtotime("+{$days} days"));
                    $itType = ($it['item_type'] ?? 'sub_course') === 'pass_plan' ? 'pass_plan' : 'sub_course';
                    $subIns->execute([
                        (int) $student['id'],
                        (int) $order['id'],
                        $itType,
                        (string) $it['item_id'],
                        (string) $it['item_name'],
                        $validUntil,
                    ]);
                    if ($itType === 'pass_plan' && (int) $it['item_id'] > 0) {
                        $legacyPassIns->execute([
                            (int) $student['id'],
                            (int) $it['item_id'],
                            $order['coupon_code'],
                            (float) ($it['price'] ?? $order['final_amount']),
                            $validUntil,
                        ]);
                    }
                }

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            unset($_SESSION['cart'], $_SESSION['pending_checkout_cart'], $_SESSION['checkout_coupon']);

            jsonResponse([
                'success' => true,
                'receipt' => [
                    'order_uid' => $order['order_uid'],
                    'gateway_txn_id' => $txnId,
                    'payment_method' => $method,
                    'student_name' => $order['student_name'],
                    'student_email' => $order['student_email'],
                    'items' => $items,
                    'subtotal' => (float) ($order['subtotal'] ?: $order['amount_inr']),
                    'coupon_code' => $order['coupon_code'] ?: null,
                    'discount_amount' => (float) $order['discount_amount'],
                    'final_amount' => (float) ($order['final_amount'] ?: $order['amount_inr']),
                    'paid_at' => date('d M Y, h:i A'),
                ],
            ]);
            break;

        default:
            errorResponse('Unknown checkout action: ' . $action, 404);
    }
} catch (Throwable $e) {
    errorResponse('Server error: ' . $e->getMessage(), 500);
}
