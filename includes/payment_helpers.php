<?php
declare(strict_types=1);

/**
 * Shared Payment Gateway, Coupon Validation, and Order Fulfillment Helpers for PYQLAB.
 */

function ensurePaymentAndCouponSchema(PDO $pdo): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `coupons` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `code` VARCHAR(40) NOT NULL,
            `discount_type` ENUM('percentage','flat','percent') NOT NULL DEFAULT 'percentage',
            `discount_value` DECIMAL(10,2) NOT NULL DEFAULT 10.00,
            `max_discount_amount` DECIMAL(10,2) NULL DEFAULT NULL,
            `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `usage_limit` INT UNSIGNED NULL DEFAULT NULL,
            `per_user_limit` INT UNSIGNED NOT NULL DEFAULT 1,
            `used_count` INT UNSIGNED NOT NULL DEFAULT 0,
            `applicable_scope` ENUM('all','sub_exam','pass') NOT NULL DEFAULT 'all',
            `applicable_ids` TEXT NULL DEFAULT NULL,
            `valid_from` DATETIME NULL DEFAULT NULL,
            `valid_until` DATETIME NULL DEFAULT NULL,
            `status` ENUM('active','inactive') NOT NULL DEFAULT 'active',
            `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            UNIQUE KEY `uniq_coupon_code` (`code`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `coupon_usages` (
            `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
            `coupon_id` INT UNSIGNED NOT NULL,
            `user_id` BIGINT UNSIGNED NOT NULL,
            `order_id` BIGINT UNSIGNED NOT NULL,
            `discount_applied` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
            `used_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`),
            KEY `idx_cu_coupon_user` (`coupon_id`, `user_id`),
            KEY `idx_cu_order` (`order_id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `payment_settings` (
            `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
            `gateway_mode` ENUM('test','live') NOT NULL DEFAULT 'test',
            `active_gateway` ENUM('razorpay','cashfree','demo_test') NOT NULL DEFAULT 'demo_test',
            `api_key_id` VARCHAR(191) NULL DEFAULT NULL,
            `api_key_secret` TEXT NULL DEFAULT NULL,
            `webhook_secret` TEXT NULL DEFAULT NULL,
            `currency` VARCHAR(10) NOT NULL DEFAULT 'INR',
            `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (`id`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec(
        "INSERT INTO `payment_settings` (`id`, `gateway_mode`, `active_gateway`, `currency`)
         SELECT 1, 'test', 'demo_test', 'INR'
         WHERE NOT EXISTS (SELECT 1 FROM `payment_settings` WHERE `id` = 1)"
    );

    // Ensure `coupons` has all required columns if an older schema existed
    $couponCols = getTableColumns($pdo, 'coupons');
    if (isset($couponCols['discount_type']) && stripos((string) $couponCols['discount_type'], 'percentage') === false) {
        $pdo->exec("ALTER TABLE `coupons` MODIFY COLUMN `discount_type` ENUM('percentage','flat','percent') NOT NULL DEFAULT 'percentage'");
        $pdo->exec("UPDATE `coupons` SET `discount_type` = 'percentage' WHERE `discount_type` = 'percent'");
    }
    $addCouponCols = [
        'max_discount_amount' => "ALTER TABLE `coupons` ADD COLUMN `max_discount_amount` DECIMAL(10,2) NULL DEFAULT NULL AFTER `discount_value`",
        'min_order_amount'    => "ALTER TABLE `coupons` ADD COLUMN `min_order_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `max_discount_amount`",
        'usage_limit'         => "ALTER TABLE `coupons` ADD COLUMN `usage_limit` INT UNSIGNED NULL DEFAULT NULL AFTER `min_order_amount`",
        'per_user_limit'      => "ALTER TABLE `coupons` ADD COLUMN `per_user_limit` INT UNSIGNED NOT NULL DEFAULT 1 AFTER `usage_limit`",
        'applicable_scope'    => "ALTER TABLE `coupons` ADD COLUMN `applicable_scope` ENUM('all','sub_exam','pass') NOT NULL DEFAULT 'all' AFTER `used_count`",
        'applicable_ids'      => "ALTER TABLE `coupons` ADD COLUMN `applicable_ids` TEXT NULL DEFAULT NULL AFTER `applicable_scope`",
        'valid_from'          => "ALTER TABLE `coupons` ADD COLUMN `valid_from` DATETIME NULL DEFAULT NULL AFTER `applicable_ids`",
        'valid_until'         => "ALTER TABLE `coupons` ADD COLUMN `valid_until` DATETIME NULL DEFAULT NULL AFTER `valid_from`",
        'status'              => "ALTER TABLE `coupons` ADD COLUMN `status` ENUM('active','inactive') NOT NULL DEFAULT 'active' AFTER `valid_until`",
    ];
    foreach ($addCouponCols as $col => $sql) {
        if (!isset($couponCols[$col])) {
            $pdo->exec($sql);
        }
    }

    // Backfill legacy `coupons` columns if present
    $couponCols = getTableColumns($pdo, 'coupons');
    if (isset($couponCols['max_uses'])) {
        $pdo->exec("UPDATE `coupons` SET `usage_limit` = `max_uses` WHERE `usage_limit` IS NULL AND `max_uses` > 0");
    }
    if (isset($couponCols['expires_at'])) {
        $pdo->exec("UPDATE `coupons` SET `valid_until` = CONCAT(`expires_at`, ' 23:59:59') WHERE `valid_until` IS NULL AND `expires_at` IS NOT NULL");
    }
    if (isset($couponCols['is_active'])) {
        $pdo->exec("UPDATE `coupons` SET `status` = IF(`is_active` = 1, 'active', 'inactive')");
    }

    // Migrate any rows from legacy `discount_coupons` into `coupons` if `discount_coupons` exists
    try {
        $dcCheck = $pdo->query("SHOW TABLES LIKE 'discount_coupons'")->fetchColumn();
        if ($dcCheck) {
            $pdo->exec(
                "INSERT IGNORE INTO `coupons`
                    (`code`, `discount_type`, `discount_value`, `max_discount_amount`, `min_order_amount`, `usage_limit`, `per_user_limit`, `used_count`, `applicable_scope`, `valid_until`, `status`)
                 SELECT
                    UPPER(TRIM(`code`)),
                    IF(`discount_type` = 'flat', 'flat', 'percentage'),
                    `discount_value`,
                    `max_discount`,
                    `min_order_amount`,
                    `usage_limit`,
                    1,
                    `used_count`,
                    'all',
                    IF(`expiry_date` IS NOT NULL, CONCAT(`expiry_date`, ' 23:59:59'), NULL),
                    IF(`is_active` = 1, 'active', 'inactive')
                 FROM `discount_coupons`"
            );
        }
    } catch (Throwable) {}

    // Ensure `orders` has all required columns
    $orderCols = getTableColumns($pdo, 'orders');
    $addOrderCols = [
        'order_number'       => "ALTER TABLE `orders` ADD COLUMN `order_number` VARCHAR(40) NULL DEFAULT NULL AFTER `order_uid`",
        'subtotal_amount'    => "ALTER TABLE `orders` ADD COLUMN `subtotal_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `subtotal`",
        'coupon_id'          => "ALTER TABLE `orders` ADD COLUMN `coupon_id` INT UNSIGNED NULL DEFAULT NULL AFTER `subtotal_amount`",
        'final_amount'       => "ALTER TABLE `orders` ADD COLUMN `final_amount` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `discount_amount`",
        'gateway_name'       => "ALTER TABLE `orders` ADD COLUMN `gateway_name` VARCHAR(40) NULL DEFAULT NULL AFTER `payment_method`",
        'gateway_payment_id' => "ALTER TABLE `orders` ADD COLUMN `gateway_payment_id` VARCHAR(120) NULL DEFAULT NULL AFTER `gateway_txn_id`",
        'gateway_signature'  => "ALTER TABLE `orders` ADD COLUMN `gateway_signature` VARCHAR(255) NULL DEFAULT NULL AFTER `gateway_payment_id`",
        'payment_status'     => "ALTER TABLE `orders` ADD COLUMN `payment_status` ENUM('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending' AFTER `status`",
        'paid_at'            => "ALTER TABLE `orders` ADD COLUMN `paid_at` DATETIME NULL DEFAULT NULL AFTER `payment_status`",
    ];
    foreach ($addOrderCols as $col => $sql) {
        if (!isset($orderCols[$col])) {
            $pdo->exec($sql);
        }
    }
    $pdo->exec(
        "CREATE TABLE IF NOT EXISTS `invoice_sequences` (
            `fy` VARCHAR(40) NOT NULL,
            `last_seq` INT UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (`fy`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
    );

    $pdo->exec("UPDATE `orders` SET `order_number` = `order_uid` WHERE `order_number` IS NULL");
    $pdo->exec("UPDATE `orders` SET `subtotal_amount` = `subtotal` WHERE `subtotal_amount` = 0 AND `subtotal` > 0");
    $pdo->exec("UPDATE `orders` SET `final_amount` = `total_amount` WHERE `final_amount` = 0 AND `total_amount` > 0");
    $pdo->exec("UPDATE `orders` SET `payment_status` = `status` WHERE `payment_status` = 'pending' AND `status` != 'pending'");
}

function getTableColumns(PDO $pdo, string $table): array
{
    $stmt = $pdo->prepare(
        "SELECT COLUMN_NAME, COLUMN_TYPE
         FROM INFORMATION_SCHEMA.COLUMNS
         WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?"
    );
    $stmt->execute([$table]);
    $cols = [];
    foreach ($stmt->fetchAll() as $row) {
        $cols[(string) $row['COLUMN_NAME']] = (string) $row['COLUMN_TYPE'];
    }
    return $cols;
}

function getSecretEncryptionKey(): string
{
    $config = require __DIR__ . '/../config/app.php';
    $raw = (string) ($config['jwt_secret'] ?? 'pyqlab_fallback_secret_2026');
    return hash('sha256', $raw, true);
}

function encryptPaymentSecret(string $plaintext): string
{
    $plaintext = trim($plaintext);
    if ($plaintext === '') {
        return '';
    }
    if (!function_exists('openssl_encrypt')) {
        throw new RuntimeException('OpenSSL extension is required to encrypt payment secrets.');
    }
    $iv = random_bytes(12);
    $tag = '';
    $cipher = openssl_encrypt($plaintext, 'aes-256-gcm', getSecretEncryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
    if ($cipher === false || strlen($tag) !== 16) {
        throw new RuntimeException('Failed to encrypt payment secret.');
    }
    return 'gcm:' . base64_encode($iv . $tag . $cipher);
}

function decryptPaymentSecret(?string $stored): string
{
    $stored = trim((string) $stored);
    if ($stored === '') {
        return '';
    }
    if (str_starts_with($stored, 'gcm:') && function_exists('openssl_decrypt')) {
        $raw = base64_decode(substr($stored, 4), true);
        if ($raw !== false && strlen($raw) > 28) {
            $iv = substr($raw, 0, 12);
            $tag = substr($raw, 12, 16);
            $cipher = substr($raw, 28);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', getSecretEncryptionKey(), OPENSSL_RAW_DATA, $iv, $tag);
            if ($plain !== false) {
                return $plain;
            }
        }
        return '';
    }
    if (str_starts_with($stored, 'enc:') && function_exists('openssl_decrypt')) {
        $raw = base64_decode(substr($stored, 4), true);
        if ($raw !== false && strlen($raw) > 16) {
            $iv = substr($raw, 0, 16);
            $cipher = substr($raw, 16);
            $plain = openssl_decrypt($cipher, 'AES-256-CBC', getSecretEncryptionKey(), OPENSSL_RAW_DATA, $iv);
            if ($plain !== false) {
                return $plain;
            }
        }
    }
    if (str_starts_with($stored, 'b64:')) {
        $dec = base64_decode(substr($stored, 4), true);
        return $dec !== false ? $dec : '';
    }
    return $stored;
}

function getPaymentSettings(PDO $pdo, bool $includeSecrets = false): array
{
    ensurePaymentAndCouponSchema($pdo);
    $row = $pdo->query("SELECT * FROM payment_settings WHERE id = 1 LIMIT 1")->fetch() ?: [];

    // Fallback to cms_settings if payment_settings has no key yet
    $keyId = trim((string) ($row['api_key_id'] ?? ''));
    $secret = decryptPaymentSecret($row['api_key_secret'] ?? '');
    $webhook = decryptPaymentSecret($row['webhook_secret'] ?? '');
    $mode = in_array(($row['gateway_mode'] ?? 'test'), ['test', 'live'], true) ? $row['gateway_mode'] : 'test';
    $gateway = in_array(($row['active_gateway'] ?? 'upi_qr'), ['upi_qr', 'razorpay', 'cashfree'], true)
        ? $row['active_gateway']
        : 'upi_qr';

    if ($keyId === '') {
        try {
            $cms = [];
            foreach ($pdo->query("SELECT setting_key, setting_value FROM cms_settings WHERE setting_key IN ('razorpay_key_id','razorpay_key_secret','razorpay_mode')")->fetchAll() as $r) {
                $cms[$r['setting_key']] = (string) $r['setting_value'];
            }
            if (!empty($cms['razorpay_key_id'])) {
                $keyId = trim($cms['razorpay_key_id']);
            }
            if ($secret === '' && !empty($cms['razorpay_key_secret'])) {
                $secret = trim($cms['razorpay_key_secret']);
            }
            if (!empty($cms['razorpay_mode']) && in_array($cms['razorpay_mode'], ['test', 'live'], true)) {
                $mode = $cms['razorpay_mode'];
            }
        } catch (Throwable) {}
    }

    $result = [
        'gateway_mode'       => $mode,
        'active_gateway'     => $gateway,
        'upi_enabled'        => !isset($row['upi_enabled']) || (int) $row['upi_enabled'] === 1,
        'upi_id'             => trim((string) ($row['upi_id'] ?? 'pyqlab@upi')) ?: 'pyqlab@upi',
        'upi_merchant_name'  => trim((string) ($row['upi_merchant_name'] ?? 'PYQLAB')) ?: 'PYQLAB',
        'upi_qr_note_prefix' => trim((string) ($row['upi_qr_note_prefix'] ?? 'PYQ')) ?: 'PYQ',
        'static_qr_image'    => (string) ($row['static_qr_image'] ?? ''),
        'api_key_id'         => $keyId,
        'has_api_secret'     => $secret !== '',
        'has_webhook_sec'    => $webhook !== '',
        'currency'           => (string) ($row['currency'] ?? 'INR'),
        'gst_enabled'        => !isset($row['gst_enabled']) || (int) $row['gst_enabled'] === 1,
        'gst_rate'           => isset($row['gst_rate']) ? (float) $row['gst_rate'] : 18.00,
        'gst_mode'           => (($row['gst_mode'] ?? 'exclusive') === 'inclusive') ? 'inclusive' : 'exclusive',
        'seller_legal_name'  => trim((string) ($row['seller_legal_name'] ?? 'PYQLAB EdTech Pvt Ltd')) ?: 'PYQLAB EdTech Pvt Ltd',
        'seller_gstin'       => strtoupper(trim((string) ($row['seller_gstin'] ?? ''))),
        'seller_state'       => trim((string) ($row['seller_state'] ?? 'Uttar Pradesh')) ?: 'Uttar Pradesh',
        'seller_state_code'  => trim((string) ($row['seller_state_code'] ?? '09')) ?: '09',
        'seller_address'     => trim((string) ($row['seller_address'] ?? '')),
        'sac_code'           => trim((string) ($row['sac_code'] ?? '999293')) ?: '999293',
        'invoice_prefix'     => trim((string) ($row['invoice_prefix'] ?? 'PYQ/26-27/')) ?: 'PYQ/26-27/',
        'updated_at'         => (string) ($row['updated_at'] ?? ''),
    ];
    if ($includeSecrets) {
        $result['api_key_secret'] = $secret;
        $result['webhook_secret'] = $webhook;
    }
    return $result;
}

function getIndianStatesList(): array
{
    return [
        'Andaman and Nicobar Islands' => '35',
        'Andhra Pradesh' => '37',
        'Arunachal Pradesh' => '12',
        'Assam' => '18',
        'Bihar' => '10',
        'Chandigarh' => '04',
        'Chhattisgarh' => '22',
        'Dadra and Nagar Haveli and Daman and Diu' => '26',
        'Delhi' => '07',
        'Goa' => '30',
        'Gujarat' => '24',
        'Haryana' => '06',
        'Himachal Pradesh' => '02',
        'Jammu and Kashmir' => '01',
        'Jharkhand' => '20',
        'Karnataka' => '29',
        'Kerala' => '32',
        'Ladakh' => '38',
        'Lakshadweep' => '31',
        'Madhya Pradesh' => '23',
        'Maharashtra' => '27',
        'Manipur' => '14',
        'Meghalaya' => '17',
        'Mizoram' => '15',
        'Nagaland' => '13',
        'Odisha' => '21',
        'Puducherry' => '34',
        'Punjab' => '03',
        'Rajasthan' => '08',
        'Sikkim' => '11',
        'Tamil Nadu' => '33',
        'Telangana' => '36',
        'Tripura' => '16',
        'Uttar Pradesh' => '09',
        'Uttarakhand' => '05',
        'West Bengal' => '19',
    ];
}

function calculateOrderGst(float $netAfterDiscount, array $settings, string $buyerState = ''): array
{
    $netAfterDiscount = max(0.0, round($netAfterDiscount, 2));
    $gstEnabled = !empty($settings['gst_enabled']);
    $gstRate = $gstEnabled ? max(0.0, (float) ($settings['gst_rate'] ?? 18.00)) : 0.0;
    $gstMode = (($settings['gst_mode'] ?? 'exclusive') === 'inclusive') ? 'inclusive' : 'exclusive';
    $sellerState = trim((string) ($settings['seller_state'] ?? 'Uttar Pradesh'));
    $buyerState = trim($buyerState) !== '' ? trim($buyerState) : $sellerState;
    $isIntra = strcasecmp($buyerState, $sellerState) === 0;

    if ($netAfterDiscount <= 0.0 || !$gstEnabled || $gstRate <= 0.0) {
        return [
            'gst_enabled'    => $gstEnabled,
            'gst_mode'       => $gstMode,
            'gst_rate'       => 0.00,
            'taxable_amount' => $netAfterDiscount,
            'cgst_amount'    => 0.00,
            'sgst_amount'    => 0.00,
            'igst_amount'    => 0.00,
            'gst_total'      => 0.00,
            'final_amount'   => $netAfterDiscount,
            'buyer_state'    => $buyerState,
            'seller_state'   => $sellerState,
            'is_intra_state' => $isIntra,
        ];
    }

    if ($gstMode === 'inclusive') {
        $finalAmount = $netAfterDiscount;
        $taxableAmount = round($finalAmount / (1 + ($gstRate / 100)), 2);
        $gstTotal = round($finalAmount - $taxableAmount, 2);
    } else {
        $taxableAmount = $netAfterDiscount;
        $gstTotal = round($taxableAmount * ($gstRate / 100), 2);
        $finalAmount = round($taxableAmount + $gstTotal, 2);
    }

    if ($isIntra) {
        $cgst = round($gstTotal / 2, 2);
        $sgst = round($gstTotal - $cgst, 2);
        $igst = 0.00;
    } else {
        $cgst = 0.00;
        $sgst = 0.00;
        $igst = $gstTotal;
    }

    return [
        'gst_enabled'    => true,
        'gst_mode'       => $gstMode,
        'gst_rate'       => $gstRate,
        'taxable_amount' => $taxableAmount,
        'cgst_amount'    => $cgst,
        'sgst_amount'    => $sgst,
        'igst_amount'    => $igst,
        'gst_total'      => $gstTotal,
        'final_amount'   => $finalAmount,
        'buyer_state'    => $buyerState,
        'seller_state'   => $sellerState,
        'is_intra_state' => $isIntra,
    ];
}

function generateSequentialInvoiceNumber(PDO $pdo, array $settings): string
{
    $prefix = trim((string) ($settings['invoice_prefix'] ?? 'PYQ/26-27/')) ?: 'PYQ/26-27/';
    $maxStmt = $pdo->prepare(
        "SELECT COALESCE(MAX(CAST(SUBSTRING_INDEX(invoice_number, '/', -1) AS UNSIGNED)), 0)
         FROM orders
         WHERE invoice_number LIKE ? FOR UPDATE"
    );
    $maxStmt->execute([$prefix . '%']);
    $maxOrdersSeq = (int) $maxStmt->fetchColumn();

    $seqStmt = $pdo->prepare(
        'INSERT INTO invoice_sequences (fy, last_seq)
         VALUES (?, LAST_INSERT_ID(? + 1))
         ON DUPLICATE KEY UPDATE last_seq = LAST_INSERT_ID(GREATEST(last_seq, ?) + 1)'
    );
    $seqStmt->execute([$prefix, $maxOrdersSeq, $maxOrdersSeq]);
    $nextNum = (int) $pdo->lastInsertId();
    if ($nextNum <= $maxOrdersSeq) {
        $nextNum = $maxOrdersSeq + 1;
    }

    return $prefix . str_pad((string) $nextNum, 4, '0', STR_PAD_LEFT);
}

require_once __DIR__ . '/student_access.php';

/**
 * Re-price cart or direct purchase items strictly from MySQL.
 */
function repriceCheckoutItems(PDO $pdo, string $mode, array $sessionCart, string $directType = '', int $directId = 0): array
{
    $items = [];
    $subtotal = 0.0;

    $addCourse = static function (int $cid) use ($pdo, &$items, &$subtotal): void {
        if ($cid <= 0) {
            return;
        }
        $q = $pdo->prepare('SELECT id, title, exam_category, sub_course_name, price_inr FROM courses WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$cid]);
        $r = $q->fetch();
        $sessUid = !empty($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : 0;
        if (!$r
            || ($sessUid > 0 && isStudentCoursePurchased($pdo, $sessUid, (int) $r['id'], 0, (string) ($r['exam_category'] ?? ''), (string) ($r['sub_course_name'] ?? '')))
            || countSubExamPublishedPapers($pdo, 0, (string) ($r['exam_category'] ?? ''), (string) ($r['sub_course_name'] ?? '')) < 1
        ) {
            return;
        }
        $price = round((float) $r['price_inr'], 2);
        $items[] = [
            'item_type'      => 'course',
            'item_id'        => (int) $r['id'],
            'item_title'     => (string) $r['title'],
            'exam_category'  => (string) ($r['exam_category'] ?? ''),
            'sub_course_name'=> (string) ($r['sub_course_name'] ?? ''),
            'unit_price'     => $price,
            'duration_days'  => 365,
        ];
        $subtotal += $price;
    };

    $addPass = static function (int $pid) use ($pdo, &$items, &$subtotal): void {
        if ($pid <= 0) {
            return;
        }
        $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM plans WHERE id = ? AND is_active = 1 LIMIT 1');
        $q->execute([$pid]);
        $r = $q->fetch();
        if (!$r) {
            $q = $pdo->prepare('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE id = ? AND is_active = 1 LIMIT 1');
            $q->execute([$pid]);
            $r = $q->fetch();
        }
        if (!$r) {
            return;
        }
        $price = round((float) $r['price_inr'], 2);
        $items[] = [
            'item_type'     => 'pass',
            'item_id'       => (int) $r['id'],
            'item_title'    => (string) $r['name'],
            'exam_category' => 'PASS',
            'sub_course_name'=> '',
            'unit_price'    => $price,
            'duration_days' => max(1, (int) $r['duration_days']),
        ];
        $subtotal += $price;
    };

    if ($mode === 'direct') {
        if ($directType === 'course') {
            $addCourse($directId);
        } elseif ($directType === 'pass') {
            $addPass($directId);
        }
    } else {
        foreach ($sessionCart as $it) {
            $type = (($it['item_type'] ?? '') === 'pass') ? 'pass' : 'course';
            $id = (int) ($it['item_id'] ?? 0);
            if ($type === 'pass') {
                $addPass($id);
            } else {
                $addCourse($id);
            }
        }
    }

    return [
        'items'    => $items,
        'subtotal' => round($subtotal, 2),
    ];
}

function parseApplicableIds(?string $raw): array
{
    $raw = trim((string) $raw);
    if ($raw === '') {
        return [];
    }
    if (str_starts_with($raw, '[')) {
        $decoded = json_decode($raw, true);
        if (is_array($decoded)) {
            return array_values(array_filter(array_map(static fn ($v) => trim((string) $v), $decoded), static fn ($v) => $v !== ''));
        }
    }
    return array_values(array_filter(array_map('trim', explode(',', $raw)), static fn ($v) => $v !== ''));
}

/**
 * Strictly validate a coupon code against DB rules, user limits, min order, dates, and scope.
 */
function validateAndCalculateCoupon(PDO $pdo, string $rawCode, int $userId, array $items, float $subtotal): array
{
    ensurePaymentAndCouponSchema($pdo);

    $code = strtoupper(trim($rawCode));
    if ($code === '') {
        return ['valid' => false, 'error' => 'Please enter a coupon code.'];
    }

    $stmt = $pdo->prepare('SELECT * FROM coupons WHERE code = ? LIMIT 1');
    $stmt->execute([$code]);
    $coupon = $stmt->fetch();

    if (!$coupon) {
        return ['valid' => false, 'error' => 'Invalid coupon code.'];
    }
    $cStatus = (string) ($coupon['status'] ?? 'inactive');
    if ($cStatus === 'used') {
        return ['valid' => false, 'error' => 'This one-time coupon has already been used.'];
    }
    if ($cStatus === 'cancelled') {
        return ['valid' => false, 'error' => 'This coupon has been cancelled.'];
    }
    if ($cStatus === 'expired') {
        return ['valid' => false, 'error' => 'This coupon has expired.'];
    }
    if ($cStatus !== 'active') {
        return ['valid' => false, 'error' => 'This coupon is currently inactive.'];
    }

    if (!empty($coupon['owner_student_id']) && $userId > 0 && (int) $coupon['owner_student_id'] !== $userId) {
        return ['valid' => false, 'error' => 'This referral coupon is locked to another student account.'];
    }

    $now = time();
    if (!empty($coupon['valid_from']) && strtotime((string) $coupon['valid_from']) > $now) {
        return ['valid' => false, 'error' => 'This coupon is not active yet.'];
    }
    if (!empty($coupon['valid_until']) && strtotime((string) $coupon['valid_until']) < $now) {
        return ['valid' => false, 'error' => 'This coupon has expired.'];
    }
    if (!empty($coupon['expires_at']) && strtotime((string) $coupon['expires_at'] . ' 23:59:59') < $now) {
        return ['valid' => false, 'error' => 'This coupon has expired.'];
    }

    if ($coupon['usage_limit'] !== null && (int) $coupon['used_count'] >= (int) $coupon['usage_limit']) {
        return ['valid' => false, 'error' => 'This coupon has reached its maximum usage limit.'];
    }

    $perUserLimit = max(1, (int) ($coupon['per_user_limit'] ?? 1));
    if ($userId > 0) {
        $uStmt = $pdo->prepare('SELECT COUNT(*) FROM coupon_usages WHERE coupon_id = ? AND user_id = ?');
        $uStmt->execute([(int) $coupon['id'], $userId]);
        $userUses = (int) $uStmt->fetchColumn();
        if ($userUses >= $perUserLimit) {
            return ['valid' => false, 'error' => 'You have already used this coupon the maximum number of times.'];
        }
    }

    $minOrder = (float) ($coupon['min_order_amount'] ?? 0);
    if ($subtotal < $minOrder) {
        return ['valid' => false, 'error' => 'Minimum order amount of ₹' . number_format($minOrder, 0) . ' required for this coupon.'];
    }

    // Scope check
    $scope = (string) ($coupon['applicable_scope'] ?? 'all');
    $allowedIds = parseApplicableIds($coupon['applicable_ids'] ?? null);
    $eligibleSubtotal = 0.0;

    if ($scope === 'all') {
        $eligibleSubtotal = $subtotal;
    } else {
        foreach ($items as $it) {
            $itType = (string) ($it['item_type'] ?? 'course');
            $itId = (string) ($it['item_id'] ?? '');
            $itPrice = (float) ($it['unit_price'] ?? 0);
            if ($scope === 'pass' && $itType === 'pass') {
                if (empty($allowedIds) || in_array($itId, $allowedIds, true)) {
                    $eligibleSubtotal += $itPrice;
                }
            } elseif ($scope === 'sub_exam' && $itType === 'course') {
                if (empty($allowedIds) || in_array($itId, $allowedIds, true)) {
                    $eligibleSubtotal += $itPrice;
                }
            }
        }
        if ($eligibleSubtotal <= 0.0) {
            $scopeLabel = $scope === 'pass' ? 'PYQLAB Pass plans' : 'selected Sub-Exam courses';
            return ['valid' => false, 'error' => 'This coupon is only valid on ' . $scopeLabel . '.'];
        }
    }

    $discType = ($coupon['discount_type'] === 'flat') ? 'flat' : 'percentage';
    $discVal = (float) $coupon['discount_value'];
    if ($discType === 'percentage') {
        $discount = round($eligibleSubtotal * ($discVal / 100.0), 2);
        if ($coupon['max_discount_amount'] !== null && (float) $coupon['max_discount_amount'] > 0) {
            $discount = min($discount, (float) $coupon['max_discount_amount']);
        }
    } else {
        $discount = round($discVal, 2);
    }
    $discount = min($discount, $eligibleSubtotal, $subtotal);
    $finalAmount = max(0.0, round($subtotal - $discount, 2));

    $label = $discType === 'percentage'
        ? (rtrim(rtrim(number_format($discVal, 2, '.', ''), '0'), '.') . '% OFF')
        : ('₹' . number_format($discVal, 0) . ' OFF');

    return [
        'valid'           => true,
        'coupon_id'       => (int) $coupon['id'],
        'coupon_code'     => (string) $coupon['code'],
        'discount_type'   => $discType,
        'discount_value'  => $discVal,
        'discount_amount' => $discount,
        'final_amount'    => $finalAmount,
        'is_free_order'   => ($finalAmount <= 0.0),
        'message'         => "Coupon {$coupon['code']} applied ({$label}) — You save ₹" . number_format($discount, 0) . '!',
    ];
}

/**
 * Fulfill a verified paid order atomically inside a transaction:
 * 1. Mark order paid
 * 2. Increment coupon usage + insert coupon_usages
 * 3. Unlock courses/passes in user_subscriptions, user_courses, subscriptions, payment_orders (no duplicates)
 * 4. Clear user's cart
 */
function fulfillPaidOrder(PDO $pdo, int $orderId, string $gatewayPaymentId, string $gatewaySignature = '', string $sessionId = ''): array
{
    ensurePaymentAndCouponSchema($pdo);

    $oStmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? LIMIT 1');
    $oStmt->execute([$orderId]);
    $order = $oStmt->fetch();
    if (!$order) {
        throw new RuntimeException('Order not found.');
    }

    // Idempotent guard: only skip if BOTH status & payment_status are paid AND subscriptions exist
    if (($order['status'] ?? '') === 'paid' && ($order['payment_status'] ?? '') === 'paid') {
        $subChk = $pdo->prepare('SELECT id FROM user_subscriptions WHERE student_id = ? AND order_id = ? LIMIT 1');
        $subChk->execute([(int) $order['user_id'], $orderId]);
        if ($subChk->fetchColumn()) {
            return $order;
        }
    }

    $userId = (int) $order['user_id'];
    $couponId = !empty($order['coupon_id']) ? (int) $order['coupon_id'] : 0;
    $couponCode = trim((string) ($order['coupon_code'] ?? ''));
    $discountAmount = (float) ($order['discount_amount'] ?? 0);
    $finalAmount = (float) ($order['final_amount'] ?? $order['total_amount'] ?? 0);

    $oiStmt = $pdo->prepare('SELECT * FROM order_items WHERE order_id = ?');
    $oiStmt->execute([$orderId]);
    $orderItems = $oiStmt->fetchAll();

    $uStmt = $pdo->prepare('SELECT id, full_name, email, phone FROM users WHERE id = ? LIMIT 1');
    $uStmt->execute([$userId]);
    $student = $uStmt->fetch() ?: ['full_name' => 'Student', 'email' => '', 'phone' => ''];

    $startedTx = !$pdo->inTransaction();
    if ($startedTx) {
        $pdo->beginTransaction();
    }

    try {
        // 1. Mark order as paid
        $pdo->prepare(
            "UPDATE orders
             SET status = 'paid',
                 payment_status = 'paid',
                 gateway_txn_id = ?,
                 gateway_payment_id = ?,
                 gateway_signature = ?,
                 paid_at = NOW()
             WHERE id = ?"
        )->execute([
            $gatewayPaymentId,
            $gatewayPaymentId,
            $gatewaySignature !== '' ? $gatewaySignature : null,
            $orderId,
        ]);

        // Generate sequential GST Tax Invoice number if not yet assigned
        if (empty($order['invoice_number'])) {
            $gstSettings = getPaymentSettings($pdo, false);
            $invNumber = generateSequentialInvoiceNumber($pdo, $gstSettings);
            $pdo->prepare('UPDATE orders SET invoice_number = ? WHERE id = ? AND (invoice_number IS NULL OR invoice_number = "")')
                ->execute([$invNumber, $orderId]);
        }

        // 2. Increment coupon usage & record coupon_usages
        if ($couponId > 0 || $couponCode !== '') {
            if ($couponId <= 0 && $couponCode !== '') {
                $cLookup = $pdo->prepare('SELECT id FROM coupons WHERE code = ? LIMIT 1');
                $cLookup->execute([$couponCode]);
                $couponId = (int) ($cLookup->fetchColumn() ?: 0);
            }
            if ($couponId > 0) {
                $chkCu = $pdo->prepare('SELECT id FROM coupon_usages WHERE order_id = ? LIMIT 1');
                $chkCu->execute([$orderId]);
                if (!$chkCu->fetchColumn()) {
                    $cUpd = $pdo->prepare(
                        "UPDATE coupons
                         SET used_count = used_count + 1,
                             used_by_student_id = COALESCE(used_by_student_id, ?),
                             used_on_order_id = COALESCE(used_on_order_id, ?),
                             used_at = COALESCE(used_at, NOW()),
                             status = CASE
                               WHEN (usage_limit IS NOT NULL AND used_count + 1 >= usage_limit) OR source = 'referral_points' THEN 'used'
                               ELSE status
                             END,
                             is_active = CASE
                               WHEN (usage_limit IS NOT NULL AND used_count + 1 >= usage_limit) OR source = 'referral_points' THEN 0
                               ELSE is_active
                             END
                         WHERE id = ? AND status = 'active' AND (usage_limit IS NULL OR used_count < usage_limit)"
                    );
                    $cUpd->execute([$userId, $orderId, $couponId]);
                    if ($cUpd->rowCount() === 0) {
                        throw new RuntimeException('Coupon has already been redeemed or is no longer active.');
                    }
                    $pdo->prepare('INSERT INTO coupon_usages (coupon_id, user_id, order_id, discount_applied) VALUES (?, ?, ?, ?)')
                        ->execute([$couponId, $userId, $orderId, $discountAmount]);
                }
            }
            if ($couponCode !== '') {
                try {
                    $pdo->prepare('UPDATE discount_coupons SET used_count = used_count + 1 WHERE code = ?')->execute([$couponCode]);
                } catch (Throwable) {}
            }
        }

        // 3. Unlock courses / passes without creating duplicate active enrollments
        $chkSub = $pdo->prepare(
            "SELECT id FROM user_subscriptions WHERE student_id = ? AND item_type = ? AND item_id = ? AND status = 'active' AND (valid_until IS NULL OR valid_until > NOW()) LIMIT 1"
        );
        $insSub = $pdo->prepare(
            "INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
             VALUES (?, ?, ?, ?, ?, ?, 'active')"
        );
        $ucIns = $pdo->prepare(
            "INSERT INTO user_courses (user_id, course_id, order_id, status)
             VALUES (?, ?, ?, 'active')
             ON DUPLICATE KEY UPDATE order_id = VALUES(order_id), status = 'active'"
        );
        $legSub = $pdo->prepare(
            "INSERT INTO subscriptions (user_id, plan_id, coupon_code, amount_paid, status, expires_at)
             VALUES (?, ?, ?, ?, 'active', ?)"
        );

        foreach ($orderItems as $it) {
            $itemType = (string) $it['item_type'];
            $itemId = (int) $it['item_id'];
            $itemTitle = (string) $it['item_title'];
            $unitPrice = (float) $it['unit_price'];

            if ($itemType === 'pass') {
                $days = 365;
                $pQ = $pdo->prepare('SELECT duration_days FROM plans WHERE id = ? LIMIT 1');
                $pQ->execute([$itemId]);
                $dRow = $pQ->fetchColumn();
                if ($dRow === false) {
                    $pQ = $pdo->prepare('SELECT duration_days FROM pass_plans WHERE id = ? LIMIT 1');
                    $pQ->execute([$itemId]);
                    $dRow = $pQ->fetchColumn();
                }
                if ($dRow !== false) {
                    $days = max(1, (int) $dRow);
                }
                $validUntil = ($days >= 3650) ? null : date('Y-m-d H:i:s', strtotime("+{$days} days"));

                $chkSub->execute([$userId, 'pass_plan', (string) $itemId]);
                if (!$chkSub->fetchColumn()) {
                    $insSub->execute([$userId, $orderId, 'pass_plan', (string) $itemId, $itemTitle, $validUntil]);
                }
                $legSub->execute([$userId, $itemId, $couponCode !== '' ? $couponCode : null, $unitPrice, $validUntil]);
            } else {
                $validUntil = date('Y-m-d H:i:s', strtotime('+365 days'));
                try {
                    $ucIns->execute([$userId, $itemId, $orderId]);
                } catch (Throwable) {}

                $chkSub->execute([$userId, 'sub_course', (string) $itemId]);
                if (!$chkSub->fetchColumn()) {
                    $insSub->execute([$userId, $orderId, 'sub_course', (string) $itemId, $itemTitle, $validUntil]);
                }
            }
        }

        // Sync to payment_orders for admin/payments-transactions.php visibility
        if (!empty($orderItems)) {
            $first = $orderItems[0];
            $summaryTitle = count($orderItems) === 1
                ? (string) $first['item_title']
                : ((string) $first['item_title'] . ' +' . (count($orderItems) - 1) . ' more');
            try {
                $pdo->prepare(
                    "INSERT INTO payment_orders
                        (order_uid, user_id, student_id, student_name, student_email, student_phone, item_type, item_id, item_title, items_json, subtotal, coupon_code, discount_amount, final_amount, amount_inr, payment_method, gateway_order_id, gateway_txn_id, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'success')
                     ON DUPLICATE KEY UPDATE status = 'success', gateway_txn_id = VALUES(gateway_txn_id)"
                )->execute([
                    (string) $order['order_uid'],
                    $userId,
                    $userId,
                    (string) $student['full_name'],
                    (string) $student['email'],
                    (string) ($student['phone'] ?? ''),
                    $first['item_type'] === 'pass' ? 'pass' : 'sub_course',
                    (string) $first['item_id'],
                    mb_substr($summaryTitle, 0, 195),
                    json_encode($orderItems, JSON_UNESCAPED_UNICODE),
                    (float) ($order['subtotal_amount'] ?: $order['subtotal']),
                    $couponCode !== '' ? $couponCode : null,
                    $discountAmount,
                    $finalAmount,
                    $finalAmount,
                    (string) ($order['payment_method'] ?? 'Razorpay'),
                    (string) ($order['gateway_order_id'] ?? ''),
                    $gatewayPaymentId,
                ]);
            } catch (Throwable) {}
        }

        // 4. Clear cart from DB
        if ($sessionId !== '') {
            $pdo->prepare('DELETE FROM cart WHERE session_id = ? OR user_id = ?')->execute([$sessionId, $userId]);
        } else {
            $pdo->prepare('DELETE FROM cart WHERE user_id = ?')->execute([$userId]);
        }

        require_once __DIR__ . '/ReferralService.php';
        ReferralService::awardPurchaseConversion($pdo, $orderId, $userId);

        if ($startedTx) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if ($startedTx && $pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $e;
    }

    try {
        require_once __DIR__ . '/notification_helper.php';
        $orderCode = (string) ($order['order_number'] ?: $order['order_uid']);
        createNotification($pdo, [
            'recipient_user_id' => $userId,
            'recipient_role' => 'student',
            'type' => 'payment',
            'title' => 'Payment Confirmed & Unlocked',
            'message' => "Order {$orderCode} (₹" . number_format($finalAmount, 2) . ") is confirmed. Your courses are now active.",
            'action_url' => BASE_URL . '/subscribed-papers.php',
            'channel_status' => ['in_app' => 'sent'],
            'actor_user_id' => $userId,
        ]);
        createNotification($pdo, [
            'recipient_user_id' => null,
            'recipient_role' => 'admin',
            'type' => 'payment',
            'title' => "Order Paid: {$orderCode}",
            'message' => ($student['full_name'] ?? 'Student') . " paid ₹" . number_format($finalAmount, 2) . " via " . ($order['payment_method'] ?? 'Online'),
            'action_url' => ADMIN_URL . '/payments-transactions.php',
            'actor_user_id' => $userId,
        ]);
        logActivity($pdo, $userId, 'student', 'order.paid', "Order {$orderCode} paid (₹" . number_format($finalAmount, 2) . ')', false, ADMIN_URL . '/payments-transactions.php');
    } catch (Throwable) {}

    $oStmt->execute([$orderId]);
    return $oStmt->fetch() ?: $order;
}
