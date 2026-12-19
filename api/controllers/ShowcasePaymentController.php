<?php
declare(strict_types=1);

class ShowcasePaymentController
{
    // -----------------------------------------------------------------------
    // MODULE 9: PAYMENTS, GATEWAY CONFIG & COUPONS
    // -----------------------------------------------------------------------
    public static function getPayments(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'dashboard.view');
        $orders = $pdo->query('SELECT * FROM payment_orders ORDER BY id DESC LIMIT 200')->fetchAll();
        $coupons = $pdo->query('SELECT * FROM coupons ORDER BY id DESC')->fetchAll();
        $plans = $pdo->query('SELECT id, name FROM pass_plans ORDER BY sort_order, id')->fetchAll();

        $summaryRow = $pdo->query(
            'SELECT
                COALESCE(SUM(CASE WHEN status = "success" THEN amount_inr ELSE 0 END), 0) AS total_revenue,
                COALESCE(SUM(CASE WHEN status = "success" AND YEAR(created_at) = YEAR(CURDATE()) AND MONTH(created_at) = MONTH(CURDATE()) THEN amount_inr ELSE 0 END), 0) AS month_revenue,
                SUM(CASE WHEN status = "success" THEN 1 ELSE 0 END) AS success_count,
                SUM(CASE WHEN status IN ("pending", "failed", "refunded") THEN 1 ELSE 0 END) AS issue_count
             FROM payment_orders'
        )->fetch() ?: [];

        $gwRows = $pdo->query("SELECT setting_key, setting_value FROM cms_settings WHERE setting_group = 'payment'")->fetchAll();
        $gateway = [];
        foreach ($gwRows as $r) {
            $gateway[$r['setting_key']] = $r['setting_value'];
        }

        jsonResponse([
            'success' => true,
            'summary' => [
                'total_revenue' => (float) ($summaryRow['total_revenue'] ?? 0),
                'month_revenue' => (float) ($summaryRow['month_revenue'] ?? 0),
                'success_count' => (int) ($summaryRow['success_count'] ?? 0),
                'issue_count' => (int) ($summaryRow['issue_count'] ?? 0),
            ],
            'orders' => $orders,
            'coupons' => $coupons,
            'plans' => $plans,
            'gateway' => $gateway,
        ]);
    }

    public static function saveGateway(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $keys = ['razorpay_key_id', 'razorpay_key_secret', 'razorpay_webhook_secret', 'razorpay_mode'];
        $stmt = $pdo->prepare(
            'INSERT INTO cms_settings (setting_key, setting_value, setting_group, updated_by)
             VALUES (?, ?, "payment", ?)
             ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value), updated_by = VALUES(updated_by)'
        );
        foreach ($keys as $k) {
            if (isset($body[$k])) {
                $stmt->execute([$k, trim((string) $body[$k]), (int) $user['id']]);
            }
        }
        logAudit($pdo, (int) $user['id'], 'payment.gateway_updated', 'cms_settings');
        jsonResponse(['success' => true]);
    }

    public static function updateOrderStatus(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $status = in_array(($body['status'] ?? ''), ['pending', 'success', 'failed', 'refunded'], true) ? $body['status'] : '';
        if ($id <= 0 || $status === '') {
            errorResponse('Valid order id and status required.', 422);
        }
        $pdo->prepare('UPDATE payment_orders SET status = ? WHERE id = ?')->execute([$status, $id]);
        logAudit($pdo, (int) $user['id'], 'payment.order_updated', 'payment_orders', (string) $id, ['status' => $status]);
        jsonResponse(['success' => true]);
    }

    public static function saveCoupon(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $body = getJsonBody();
        $id = (int) ($body['id'] ?? 0);
        $code = strtoupper(trim((string) ($body['code'] ?? '')));
        $type = in_array(($body['discount_type'] ?? 'percent'), ['percent', 'flat'], true) ? $body['discount_type'] : 'percent';
        $val = max(0, (float) ($body['discount_value'] ?? 10));
        $maxUses = max(1, (int) ($body['max_uses'] ?? 100));
        $expiresAt = !empty($body['expires_at']) ? (string) $body['expires_at'] : null;
        $isActive = isset($body['is_active']) ? (int) (bool) $body['is_active'] : 1;

        if ($code === '') {
            errorResponse('Coupon code is required.', 422);
        }

        if ($id > 0) {
            $pdo->prepare('UPDATE coupons SET code=?, discount_type=?, discount_value=?, max_uses=?, expires_at=?, is_active=? WHERE id=?')
                ->execute([$code, $type, $val, $maxUses, $expiresAt, $isActive, $id]);
        } else {
            $pdo->prepare('INSERT INTO coupons (code, discount_type, discount_value, max_uses, expires_at, is_active) VALUES (?, ?, ?, ?, ?, ?)')
                ->execute([$code, $type, $val, $maxUses, $expiresAt, $isActive]);
            $id = (int) $pdo->lastInsertId();
        }
        jsonResponse(['success' => true, 'id' => $id]);
    }

    public static function deleteCoupon(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'rbac.edit');
        $id = (int) (getJsonBody()['id'] ?? 0);
        if ($id <= 0) {
            errorResponse('Valid coupon id required.', 422);
        }
        $pdo->prepare('DELETE FROM coupons WHERE id = ?')->execute([$id]);
        jsonResponse(['success' => true]);
    }

    // -----------------------------------------------------------------------
    // MODULE 10: GALLERY, ACHIEVEMENTS, ACHIEVERS & IMAGE UPLOAD
    // -----------------------------------------------------------------------
    public static function uploadImage(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        if (empty($_FILES['image']) || $_FILES['image']['error'] !== UPLOAD_ERR_OK) {
            errorResponse('Valid image file upload required.', 422);
        }
        if ((int) ($_FILES['image']['size'] ?? 0) > 2 * 1024 * 1024) {
            errorResponse('Image size must be 2MB or less.', 422);
        }
        $tmp = $_FILES['image']['tmp_name'];
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp);
        $allowed = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
        if (!isset($allowed[$mime])) {
            errorResponse('Only JPG, PNG, and WEBP images are allowed.', 422);
        }
        $type = trim((string) ($_POST['folder'] ?? $_POST['type'] ?? $_GET['type'] ?? ''));
        $allowedFolders = ['gallery', 'achievers', 'mentors'];
        $subPath = in_array($type, $allowedFolders, true) ? $type . '/' : '';
        $uploadDir = __DIR__ . '/../../uploads/' . $subPath;
        if (!is_dir($uploadDir)) {
            mkdir($uploadDir, 0775, true);
        }
        $filename = 'pyqlab_' . date('Ymd_His') . '_' . bin2hex(random_bytes(4)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($tmp, $uploadDir . $filename)) {
            errorResponse('Failed to save uploaded image.', 500);
        }
        jsonResponse(['success' => true, 'url' => 'uploads/' . $subPath . $filename]);
    }

    public static function getShowcase(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.view');
        jsonResponse([
            'success' => true,
            'gallery' => $pdo->query('SELECT * FROM gallery_items ORDER BY sort_order ASC, id DESC')->fetchAll(),
            'achievements' => $pdo->query('SELECT * FROM achievements ORDER BY sort_order ASC, id ASC')->fetchAll(),
            'achievers' => $pdo->query('SELECT * FROM achievers ORDER BY sort_order ASC, id DESC')->fetchAll(),
            'faqs' => $pdo->query('SELECT * FROM faqs ORDER BY sort_order ASC, id ASC')->fetchAll(),
        ]);
    }

    public static function saveGallery(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $b = getJsonBody();
        $id = (int) ($b['id'] ?? 0);
        $titleEn = trim((string) ($b['title_en'] ?? ''));
        $titleHi = trim((string) ($b['title_hi'] ?? ''));
        $cat = trim((string) ($b['category'] ?? 'Events'));
        $img = trim((string) ($b['image_url'] ?? 'assets/images/pyqlab-logo.png'));
        $vis = isset($b['is_visible']) ? (int) (bool) $b['is_visible'] : 1;
        if ($titleEn === '') {
            errorResponse('Title is required.', 422);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE gallery_items SET title_en=?, title_hi=?, category=?, image_url=?, is_visible=? WHERE id=?')
                ->execute([$titleEn, $titleHi ?: null, $cat, $img, $vis, $id]);
        } else {
            $pdo->prepare('INSERT INTO gallery_items (title_en, title_hi, category, image_url, is_visible) VALUES (?, ?, ?, ?, ?)')
                ->execute([$titleEn, $titleHi ?: null, $cat, $img, $vis]);
            $id = (int) $pdo->lastInsertId();
        }
        jsonResponse(['success' => true, 'id' => $id]);
    }

    public static function deleteGallery(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $id = (int) (getJsonBody()['id'] ?? 0);
        $pdo->prepare('DELETE FROM gallery_items WHERE id = ?')->execute([$id]);
        jsonResponse(['success' => true]);
    }

    public static function saveAchievement(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $b = getJsonBody();
        $id = (int) ($b['id'] ?? 0);
        $stat = trim((string) ($b['stat_number'] ?? ''));
        $titleEn = trim((string) ($b['title_en'] ?? ''));
        $titleHi = trim((string) ($b['title_hi'] ?? ''));
        $desc = trim((string) ($b['description'] ?? ''));
        $vis = isset($b['is_visible']) ? (int) (bool) $b['is_visible'] : 1;
        if ($stat === '' || $titleEn === '') {
            errorResponse('Stat number and title are required.', 422);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE achievements SET stat_number=?, title_en=?, title_hi=?, description=?, is_visible=? WHERE id=?')
                ->execute([$stat, $titleEn, $titleHi ?: null, $desc ?: null, $vis, $id]);
        } else {
            $pdo->prepare('INSERT INTO achievements (stat_number, title_en, title_hi, description, is_visible) VALUES (?, ?, ?, ?, ?)')
                ->execute([$stat, $titleEn, $titleHi ?: null, $desc ?: null, $vis]);
            $id = (int) $pdo->lastInsertId();
        }
        jsonResponse(['success' => true, 'id' => $id]);
    }

    public static function deleteAchievement(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $id = (int) (getJsonBody()['id'] ?? 0);
        $pdo->prepare('DELETE FROM achievements WHERE id = ?')->execute([$id]);
        jsonResponse(['success' => true]);
    }

    public static function saveAchiever(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $b = getJsonBody();
        $id = (int) ($b['id'] ?? 0);
        $name = trim((string) ($b['full_name'] ?? ''));
        $examYear = trim((string) ($b['exam_year'] ?? ''));
        $rank = trim((string) ($b['rank_badge'] ?? ''));
        $opt = trim((string) ($b['optional_subject'] ?? ''));
        $quoteEn = trim((string) ($b['quote_en'] ?? ''));
        $photo = trim((string) ($b['photo_url'] ?? 'assets/images/favicon.png'));
        $feat = isset($b['is_featured']) ? (int) (bool) $b['is_featured'] : 1;
        if ($name === '' || $examYear === '' || $rank === '') {
            errorResponse('Name, Exam & Year, and Rank are required.', 422);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE achievers SET full_name=?, exam_year=?, rank_badge=?, optional_subject=?, quote_en=?, photo_url=?, is_featured=? WHERE id=?')
                ->execute([$name, $examYear, $rank, $opt ?: null, $quoteEn ?: null, $photo, $feat, $id]);
        } else {
            $pdo->prepare('INSERT INTO achievers (full_name, exam_year, rank_badge, optional_subject, quote_en, photo_url, is_featured) VALUES (?, ?, ?, ?, ?, ?, ?)')
                ->execute([$name, $examYear, $rank, $opt ?: null, $quoteEn ?: null, $photo, $feat]);
            $id = (int) $pdo->lastInsertId();
        }
        jsonResponse(['success' => true, 'id' => $id]);
    }

    public static function deleteAchiever(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $id = (int) (getJsonBody()['id'] ?? 0);
        $pdo->prepare('DELETE FROM achievers WHERE id = ?')->execute([$id]);
        jsonResponse(['success' => true]);
    }

    public static function saveFaq(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $b = getJsonBody();
        $id = (int) ($b['id'] ?? 0);
        $qEn = trim((string) ($b['question_en'] ?? ''));
        $aEn = trim((string) ($b['answer_en'] ?? ''));
        if ($qEn === '' || $aEn === '') {
            errorResponse('Question and Answer are required.', 422);
        }
        if ($id > 0) {
            $pdo->prepare('UPDATE faqs SET question_en=?, answer_en=? WHERE id=?')->execute([$qEn, $aEn, $id]);
        } else {
            $pdo->prepare('INSERT INTO faqs (question_en, answer_en) VALUES (?, ?)')->execute([$qEn, $aEn]);
            $id = (int) $pdo->lastInsertId();
        }
        jsonResponse(['success' => true, 'id' => $id]);
    }

    public static function deleteFaq(PDO $pdo, array $user): void
    {
        AuthMiddleware::requirePermission($user, 'cms.edit');
        $id = (int) (getJsonBody()['id'] ?? 0);
        $pdo->prepare('DELETE FROM faqs WHERE id = ?')->execute([$id]);
        jsonResponse(['success' => true]);
    }

    // -----------------------------------------------------------------------
    // PUBLIC CHECKOUT & SIMULATED / RAZORPAY PAYMENT FLOW
    // -----------------------------------------------------------------------
    public static function applyCoupon(PDO $pdo): void
    {
        $b = getJsonBody();
        $code = strtoupper(trim((string) ($b['code'] ?? '')));
        $baseAmount = max(0, (float) ($b['amount'] ?? 0));
        if ($code === '') {
            errorResponse('Enter a coupon code.', 422);
        }
        $stmt = $pdo->prepare(
            'SELECT * FROM coupons WHERE code = ? AND is_active = 1 AND used_count < max_uses
             AND (expires_at IS NULL OR expires_at >= CURDATE()) LIMIT 1'
        );
        $stmt->execute([$code]);
        $c = $stmt->fetch();
        if (!$c) {
            errorResponse('Invalid or expired coupon code.', 404);
        }
        $discount = $c['discount_type'] === 'percent'
            ? round(($baseAmount * (float) $c['discount_value']) / 100, 2)
            : min($baseAmount, (float) $c['discount_value']);
        $final = max(0, round($baseAmount - $discount, 2));
        jsonResponse([
            'success' => true,
            'code' => $c['code'],
            'discount_amount' => $discount,
            'final_amount' => $final,
        ]);
    }

    public static function createOrder(PDO $pdo): void
    {
        $b = getJsonBody();
        $name = trim((string) ($b['student_name'] ?? ''));
        $email = strtolower(trim((string) ($b['student_email'] ?? '')));
        $phone = trim((string) ($b['student_phone'] ?? ''));
        $itemType = in_array(($b['item_type'] ?? 'sub_course'), ['pass', 'sub_course'], true) ? $b['item_type'] : 'sub_course';
        $itemId = trim((string) ($b['item_id'] ?? ''));
        $itemTitle = trim((string) ($b['item_title'] ?? 'PYQLAB Course'));
        $couponCode = strtoupper(trim((string) ($b['coupon_code'] ?? '')));
        $baseAmount = max(1, (float) ($b['base_amount'] ?? 499));

        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $itemId === '') {
            errorResponse('Valid student name, email, and item are required.', 422);
        }

        $discount = 0.0;
        if ($couponCode !== '') {
            $cStmt = $pdo->prepare('SELECT * FROM coupons WHERE code = ? AND is_active = 1 AND used_count < max_uses LIMIT 1');
            $cStmt->execute([$couponCode]);
            if ($c = $cStmt->fetch()) {
                $discount = $c['discount_type'] === 'percent'
                    ? round(($baseAmount * (float) $c['discount_value']) / 100, 2)
                    : min($baseAmount, (float) $c['discount_value']);
            } else {
                $couponCode = '';
            }
        }
        $finalAmount = max(0, round($baseAmount - $discount, 2));
        $orderUid = 'ORD-PYQ-' . strtoupper(bin2hex(random_bytes(3)));

        $uStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
        $uStmt->execute([$email]);
        $userId = $uStmt->fetchColumn() ?: null;

        $ins = $pdo->prepare(
            'INSERT INTO payment_orders (order_uid, user_id, student_name, student_email, student_phone,
             item_type, item_id, item_title, coupon_code, discount_amount, amount_inr, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "pending")'
        );
        $ins->execute([
            $orderUid, $userId, $name, $email, $phone ?: null,
            $itemType, $itemId, $itemTitle, $couponCode ?: null, $discount, $finalAmount
        ]);

        jsonResponse([
            'success' => true,
            'order' => [
                'id' => (int) $pdo->lastInsertId(),
                'order_uid' => $orderUid,
                'item_title' => $itemTitle,
                'discount_amount' => $discount,
                'amount_inr' => $finalAmount,
            ],
        ], 201);
    }

    public static function verifyPayment(PDO $pdo): void
    {
        $b = getJsonBody();
        $orderUid = trim((string) ($b['order_uid'] ?? ''));
        $method = trim((string) ($b['payment_method'] ?? 'UPI (Test Mode)'));
        $txnId = trim((string) ($b['gateway_txn_id'] ?? ('pay_Sim_' . time())));

        $oStmt = $pdo->prepare('SELECT * FROM payment_orders WHERE order_uid = ? LIMIT 1');
        $oStmt->execute([$orderUid]);
        $order = $oStmt->fetch();
        if (!$order) {
            errorResponse('Order not found.', 404);
        }

        $pdo->prepare('UPDATE payment_orders SET status = "success", payment_method = ?, gateway_txn_id = ? WHERE id = ?')
            ->execute([$method, $txnId, $order['id']]);

        if (!empty($order['coupon_code'])) {
            $pdo->prepare('UPDATE coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$order['coupon_code']]);
        }

        if ($order['item_type'] === 'pass' && !empty($order['user_id'])) {
            $planStmt = $pdo->prepare('SELECT duration_days FROM pass_plans WHERE id = ?');
            $planStmt->execute([(int) $order['item_id']]);
            $days = (int) ($planStmt->fetchColumn() ?: 30);
            $pdo->prepare(
                'INSERT INTO subscriptions (user_id, plan_id, coupon_code, amount_paid, status, expires_at)
                 VALUES (?, ?, ?, ?, "active", DATE_ADD(NOW(), INTERVAL ? DAY))'
            )->execute([$order['user_id'], (int) $order['item_id'], $order['coupon_code'], $order['amount_inr'], $days]);
        }

        $order['status'] = 'success';
        $order['payment_method'] = $method;
        $order['gateway_txn_id'] = $txnId;

        jsonResponse(['success' => true, 'receipt' => $order]);
    }
}
