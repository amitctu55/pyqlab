<?php
declare(strict_types=1);

require_once __DIR__ . '/../includes/auth_guard.php';
require_once __DIR__ . '/../includes/payment_helpers.php';

header('Content-Type: application/json; charset=utf-8');

if (!$sessionUser || ($sessionUser['status'] ?? '') !== 'active' || ($sessionUser['role_slug'] ?? '') === 'student') {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Admin authentication required.']);
    exit;
}

ensurePaymentAndCouponSchema($pdo);

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? '') === 'gst_csv') {
    if (!hasAdminPerm($sessionUser, 'rbac.view') && !hasAdminPerm($sessionUser, 'analytics.view')) {
        http_response_code(403);
        exit('Forbidden');
    }
    $month = trim((string) ($_GET['month'] ?? ''));
    $settings = getPaymentSettings($pdo, false);
    $sac = (string) ($settings['sac_code'] ?? '999293');

    $sql = 'SELECT o.*, u.full_name AS student_name
            FROM orders o
            LEFT JOIN users u ON u.id = o.user_id
            WHERE o.payment_status IN ("paid", "success")';
    $params = [];
    if (preg_match('/^\d{4}-\d{2}$/', $month)) {
        $sql .= ' AND DATE_FORMAT(COALESCE(o.paid_at, o.created_at), "%Y-%m") = ?';
        $params[] = $month;
    }
    $sql .= ' ORDER BY o.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="pyqlab_gst_report_' . ($month !== '' ? $month : 'all') . '.csv"');
    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Invoice #', 'Date', 'Student', 'State', 'Buyer GSTIN', 'SAC', 'Taxable Value', 'CGST', 'SGST', 'IGST', 'Total', 'UTR']);
    foreach ($rows as $r) {
        $inv = (string) ($r['invoice_number'] ?: ($r['order_number'] ?: $r['order_uid']));
        $dt = date('Y-m-d', strtotime((string) ($r['paid_at'] ?: $r['created_at'])));
        $tot = (float) ($r['final_amount'] ?? $r['total_amount'] ?? 0);
        $taxable = (float) ($r['taxable_amount'] ?? 0);
        if ($taxable <= 0 && $tot > 0) {
            $taxable = round($tot - (float) ($r['gst_total'] ?? 0), 2);
        }
        fputcsv($out, [
            $inv,
            $dt,
            (string) ($r['student_name'] ?: 'Student'),
            (string) ($r['buyer_state'] ?: $settings['seller_state']),
            (string) ($r['buyer_gstin'] ?? ''),
            $sac,
            number_format($taxable, 2, '.', ''),
            number_format((float) ($r['cgst_amount'] ?? 0), 2, '.', ''),
            number_format((float) ($r['sgst_amount'] ?? 0), 2, '.', ''),
            number_format((float) ($r['igst_amount'] ?? 0), 2, '.', ''),
            number_format($tot, 2, '.', ''),
            (string) ($r['utr_number'] ?: $r['gateway_txn_id'] ?: ''),
        ]);
    }
    fclose($out);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET' && ($_GET['action'] ?? 'list') === 'list') {
    if (!hasAdminPerm($sessionUser, 'rbac.view') && !hasAdminPerm($sessionUser, 'analytics.view')) {
        http_response_code(403);
        echo json_encode(['success' => false, 'error' => 'Forbidden']);
        exit;
    }

    $month = trim((string) ($_GET['month'] ?? ''));
    $monthWhere = '';
    $monthParams = [];
    if (preg_match('/^\d{4}-\d{2}$/', $month)) {
        $monthWhere = 'WHERE DATE_FORMAT(COALESCE(o.paid_at, o.created_at), "%Y-%m") = ?';
        $monthParams[] = $month;
    }

    $ordStmt = $pdo->prepare(
        "SELECT o.*, u.full_name AS student_name, u.email AS student_email, u.phone AS student_phone,
                (SELECT GROUP_CONCAT(oi.item_title SEPARATOR ', ') FROM order_items oi WHERE oi.order_id = o.id) AS items_title
         FROM orders o
         LEFT JOIN users u ON u.id = o.user_id
         {$monthWhere}
         ORDER BY (COALESCE(NULLIF(o.payment_status, ''), o.status) = 'pending_verification') DESC, o.id DESC
         LIMIT 250"
    );
    $ordStmt->execute($monthParams);
    $orders = $ordStmt->fetchAll();

    $sumStmt = $pdo->prepare(
        "SELECT
            COALESCE(SUM(CASE WHEN COALESCE(NULLIF(o.payment_status, ''), o.status) IN ('paid', 'success') THEN COALESCE(o.final_amount, o.total_amount) ELSE 0 END), 0) AS total_revenue,
            COALESCE(SUM(CASE WHEN COALESCE(NULLIF(o.payment_status, ''), o.status) IN ('paid', 'success') AND YEAR(COALESCE(o.paid_at, o.created_at)) = YEAR(CURDATE()) AND MONTH(COALESCE(o.paid_at, o.created_at)) = MONTH(CURDATE()) THEN COALESCE(o.final_amount, o.total_amount) ELSE 0 END), 0) AS month_revenue,
            SUM(CASE WHEN COALESCE(NULLIF(o.payment_status, ''), o.status) IN ('paid', 'success') THEN 1 ELSE 0 END) AS success_count,
            SUM(CASE WHEN COALESCE(NULLIF(o.payment_status, ''), o.status) = 'pending_verification' THEN 1 ELSE 0 END) AS pending_verification_count,
            SUM(CASE WHEN COALESCE(NULLIF(o.payment_status, ''), o.status) IN ('pending', 'failed', 'rejected', 'refunded') THEN 1 ELSE 0 END) AS issue_count
         FROM orders o
         {$monthWhere}"
    );
    $sumStmt->execute($monthParams);
    $sum = $sumStmt->fetch() ?: [];

    echo json_encode([
        'success' => true,
        'summary' => [
            'total_revenue' => (float) ($sum['total_revenue'] ?? 0),
            'month_revenue' => (float) ($sum['month_revenue'] ?? 0),
            'success_count' => (int) ($sum['success_count'] ?? 0),
            'pending_verification_count' => (int) ($sum['pending_verification_count'] ?? 0),
            'issue_count' => (int) ($sum['issue_count'] ?? 0),
        ],
        'orders' => $orders,
    ], JSON_UNESCAPED_UNICODE);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed']);
    exit;
}

if (!hasAdminPerm($sessionUser, 'rbac.edit') && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Insufficient permissions to verify payments.']);
    exit;
}

$input = json_decode((string) file_get_contents('php://input'), true) ?: $_POST;
$csrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $input['csrf_token'] ?? '');
if ($csrf === '' || !hash_equals((string) ($_SESSION['csrf_token'] ?? ''), $csrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

$orderId = (int) ($input['order_id'] ?? 0);
$decision = strtolower(trim((string) ($input['decision'] ?? $input['action'] ?? '')));
$reason = trim((string) ($input['rejection_reason'] ?? ''));

if ($orderId <= 0 || !in_array($decision, ['approve', 'reject', 'delete'], true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Valid order_id and decision (approve/reject/delete) are required.']);
    exit;
}

if ($decision === 'delete' && ($sessionUser['role_slug'] ?? '') !== 'super_admin') {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Unauthorized: Only Super Admins can delete payment transactions.']);
    exit;
}

$oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
$oStmt->execute([$orderId]);
$order = $oStmt->fetch();
if (!$order) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'Order not found.']);
    exit;
}

try {
    $pdo->beginTransaction();

    if ($decision === 'delete') {
        $orderUid = (string) ($order['order_uid'] ?? '');
        $orderNo = (string) ($order['order_number'] ?: $orderUid);
        $delAmt = (float) ($order['final_amount'] ?? $order['total_amount'] ?? 0);

        foreach (['user_subscriptions', 'user_courses', 'coupon_usages', 'order_items'] as $childTbl) {
            try {
                $pdo->prepare("DELETE FROM `{$childTbl}` WHERE order_id = ?")->execute([$orderId]);
            } catch (Throwable) {}
        }
        if ($orderUid !== '') {
            try {
                $pdo->prepare('DELETE FROM payment_orders WHERE order_uid = ?')->execute([$orderUid]);
            } catch (Throwable) {}
        }
        $pdo->prepare('DELETE FROM orders WHERE id = ?')->execute([$orderId]);

        try {
            $pdo->prepare(
                'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, details_json, ip_address)
                 VALUES (?, ?, ?, ?, ?, ?)'
            )->execute([
                (int) $sessionUser['id'],
                'order.deleted',
                'order',
                (string) $orderId,
                json_encode([
                    'order_number' => $orderNo,
                    'amount' => $delAmt,
                    'student_id' => (int) ($order['user_id'] ?? 0),
                    'deleted_by' => (int) $sessionUser['id'],
                    'deleted_at' => date('Y-m-d H:i:s'),
                ], JSON_UNESCAPED_UNICODE),
                (string) ($_SERVER['REMOTE_ADDR'] ?? ''),
            ]);
        } catch (Throwable) {}

        $pdo->commit();
        echo json_encode(['success' => true, 'message' => "Transaction {$orderNo} deleted permanently."]);
        exit;
    }

    if ($decision === 'approve') {
        if (in_array(($order['payment_status'] ?? ''), ['paid', 'success'], true)) {
            $pdo->commit();
            echo json_encode(['success' => true, 'message' => 'Order is already approved.']);
            exit;
        }
        $txnRef = (string) ($order['utr_number'] ?: $order['gateway_txn_id'] ?: ('UPI-' . $orderId));
        fulfillPaidOrder($pdo, $orderId, $txnRef, 'upi_admin_verified');
        $pdo->prepare('UPDATE orders SET verified_by = ?, verified_at = NOW(), rejection_reason = NULL WHERE id = ?')
            ->execute([(int) $sessionUser['id'], $orderId]);
        $pdo->commit();

        try {
            require_once __DIR__ . '/../includes/notification_helper.php';
            $orderNo = (string) ($order['order_number'] ?: $order['order_uid'] ?: ('#' . $orderId));
            logActivity(
                $pdo,
                (int) $sessionUser['id'],
                (string) ($sessionUser['role_slug'] ?? 'admin'),
                'upi.approved',
                "Approved UPI order {$orderNo} for user #" . (int) ($order['user_id'] ?? 0),
                false,
                ADMIN_URL . '/payments-transactions.php'
            );
        } catch (Throwable) {}

        echo json_encode(['success' => true, 'message' => 'Payment approved & courses unlocked for student!']);
        exit;
    }

    // Reject decision
    if ($reason === '') {
        $reason = 'Invalid UTR / Payment not received.';
    }
    $pdo->prepare(
        "UPDATE orders
         SET status = 'rejected', payment_status = 'rejected',
             verified_by = ?, verified_at = NOW(), rejection_reason = ?
         WHERE id = ?"
    )->execute([(int) $sessionUser['id'], $reason, $orderId]);
    $pdo->commit();

    try {
        require_once __DIR__ . '/../includes/notification_helper.php';
        $orderNo = (string) ($order['order_number'] ?: $order['order_uid'] ?: ('#' . $orderId));
        $studentUid = (int) ($order['user_id'] ?? 0);
        if ($studentUid > 0) {
            createNotification($pdo, [
                'recipient_user_id' => $studentUid,
                'recipient_role' => 'student',
                'type' => 'payment',
                'title' => 'UPI Verification Rejected',
                'message' => "Order {$orderNo} could not be verified: {$reason}",
                'action_url' => BASE_URL . '/subscribed-papers.php',
                'actor_user_id' => (int) $sessionUser['id'],
            ]);
        }
        logActivity(
            $pdo,
            (int) $sessionUser['id'],
            (string) ($sessionUser['role_slug'] ?? 'admin'),
            'upi.rejected',
            "Rejected UPI order {$orderNo}: {$reason}",
            false,
            ADMIN_URL . '/payments-transactions.php'
        );
    } catch (Throwable) {}

    echo json_encode(['success' => true, 'message' => 'Order rejected. No courses were unlocked.']);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Verification failed: ' . $e->getMessage()]);
}
