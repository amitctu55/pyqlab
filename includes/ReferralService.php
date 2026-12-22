<?php
declare(strict_types=1);

require_once __DIR__ . '/AuditService.php';

/**
 * Centralized Referral, Points Ledger & Payout Service for PYQLAB.
 */
class ReferralService
{
    public static function getSettings(PDO $pdo): array
    {
        try {
            $row = $pdo->query('SELECT * FROM referral_settings WHERE id = 1 LIMIT 1')->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                return $row;
            }
        } catch (Throwable $e) {
            error_log('ReferralService::getSettings error: ' . $e->getMessage());
        }
        return [
            'id' => 1,
            'is_enabled' => 1,
            'signup_bonus_points' => 25,
            'referrer_purchase_points' => 100,
            'purchase_reward_type' => 'percentage',
            'purchase_reward_percent' => 10.00,
            'purchase_reward_base' => 'net_paid',
            'min_reward_order_amount' => 0.00,
            'max_reward_points' => 0,
            'referee_discount_percent' => 0.00,
            'referee_bonus_points' => 25,
            'point_value_inr' => 1.00,
            'min_redeem_points' => 10,
            'min_coupon_points' => 10,
            'coupon_expiry_days' => 30,
            'max_discount_percent' => 50.00,
            'trigger_event' => 'first_purchase',
            'min_payout_amount' => 200.00,
            'max_points_per_order' => 200,
        ];
    }

    public static function captureReferralFromRequest(): void
    {
        if (!empty($_GET['ref'])) {
            $code = strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim((string) $_GET['ref'])) ?? '');
            if ($code !== '' && strlen($code) <= 24) {
                if (session_status() === PHP_SESSION_ACTIVE) {
                    $_SESSION['referral_code'] = $code;
                }
                if (!headers_sent()) {
                    setcookie('pyqlab_ref', $code, [
                        'expires' => time() + (30 * 86400),
                        'path' => '/',
                        'httponly' => true,
                        'samesite' => 'Lax',
                    ]);
                }
            }
        }
    }

    public static function getCapturedReferralCode(string $explicitCode = ''): string
    {
        $raw = $explicitCode !== ''
            ? $explicitCode
            : (string) ($_SESSION['referral_code'] ?? $_COOKIE['pyqlab_ref'] ?? '');
        return strtoupper(preg_replace('/[^A-Z0-9_-]/i', '', trim($raw)) ?? '');
    }

    public static function clearCapturedReferralCode(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            unset($_SESSION['referral_code']);
        }
        if (!headers_sent() && isset($_COOKIE['pyqlab_ref'])) {
            setcookie('pyqlab_ref', '', time() - 3600, '/');
        }
    }

    public static function ensureUserReferralCode(PDO $pdo, int $userId, string $fullName = ''): string
    {
        $stmt = $pdo->prepare('SELECT referral_code, full_name FROM users WHERE id = ? LIMIT 1');
        $stmt->execute([$userId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            return '';
        }
        if (!empty($row['referral_code'])) {
            return (string) $row['referral_code'];
        }

        $nameBase = strtoupper(preg_replace('/[^A-Z]/i', '', $fullName !== '' ? $fullName : (string) ($row['full_name'] ?? 'PYQ')) ?: 'PYQ');
        $prefix = substr($nameBase . 'PYQ', 0, 4);

        for ($i = 0; $i < 6; $i++) {
            $candidate = $prefix . str_pad((string) $userId, 4, '0', STR_PAD_LEFT) . strtoupper(substr(bin2hex(random_bytes(2)), 0, 2));
            try {
                $upd = $pdo->prepare('UPDATE users SET referral_code = ? WHERE id = ?');
                $upd->execute([$candidate, $userId]);
                return $candidate;
            } catch (Throwable) {
                // Retry on rare collision
            }
        }
        return '';
    }

    public static function getUserBalance(PDO $pdo, int $userId, bool $forUpdate = false): int
    {
        $sql = 'SELECT balance_after FROM referral_point_ledger WHERE user_id = ? ORDER BY id DESC LIMIT 1' . ($forUpdate ? ' FOR UPDATE' : '');
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$userId]);
        $bal = $stmt->fetchColumn();
        return $bal !== false ? max(0, (int) $bal) : 0;
    }

    /**
     * Atomically credit or debit a user's referral points ledger.
     *
     * @return array{ledger_id: int, balance_after: int}
     */
    public static function adjustPoints(
        PDO $pdo,
        int $userId,
        string $type,
        int $points,
        string $source,
        ?string $referenceId = null,
        string $note = '',
        ?int $createdBy = null,
        ?string $eventKey = null
    ): array {
        if ($userId <= 0 || $points <= 0) {
            throw new InvalidArgumentException('User ID and positive points are required.');
        }
        if (!in_array($type, ['credit', 'debit'], true)) {
            throw new InvalidArgumentException('Invalid ledger type.');
        }

        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }

        try {
            // Serialize concurrent balance mutations per user
            $lockUser = $pdo->prepare('SELECT id FROM users WHERE id = ? FOR UPDATE');
            $lockUser->execute([$userId]);
            if (!$lockUser->fetchColumn()) {
                throw new RuntimeException('User not found.');
            }

            if ($eventKey !== null && $eventKey !== '') {
                $dupStmt = $pdo->prepare('SELECT id, balance_after FROM referral_point_ledger WHERE event_key = ? LIMIT 1');
                $dupStmt->execute([$eventKey]);
                $dupRow = $dupStmt->fetch(PDO::FETCH_ASSOC);
                if ($dupRow) {
                    if ($ownTx) {
                        $pdo->commit();
                    }
                    return ['ledger_id' => (int) $dupRow['id'], 'balance_after' => (int) $dupRow['balance_after'], 'duplicate' => true];
                }
            }

            $currentBal = self::getUserBalance($pdo, $userId, true);
            if ($type === 'debit' && $currentBal < $points) {
                throw new RuntimeException("Insufficient referral points balance ({$currentBal} available).");
            }

            $balanceAfter = $type === 'credit' ? ($currentBal + $points) : ($currentBal - $points);

            $ins = $pdo->prepare(
                'INSERT INTO referral_point_ledger (user_id, type, points, balance_after, source, reference_id, event_key, note, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $userId,
                $type,
                $points,
                $balanceAfter,
                $source,
                $referenceId,
                $eventKey !== '' ? $eventKey : null,
                $note !== '' ? mb_substr($note, 0, 255) : null,
                $createdBy,
            ]);
            $ledgerId = (int) $pdo->lastInsertId();

            // Keep users.referral_points and students.referral_points synced
            $pdo->prepare('UPDATE users SET referral_points = ? WHERE id = ?')->execute([$balanceAfter, $userId]);
            $pdo->prepare('UPDATE students s JOIN users u ON LOWER(u.email) = LOWER(s.email) SET s.referral_points = ? WHERE u.id = ?')
                ->execute([$balanceAfter, $userId]);

            if ($ownTx) {
                $pdo->commit();
            }

            return ['ledger_id' => $ledgerId, 'balance_after' => $balanceAfter];
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Link a newly registered user to a referrer and award signup bonus if eligible.
     */
    public static function applySignupReferral(
        PDO $pdo,
        int $refereeId,
        string $refereeEmail,
        ?string $refereePhone,
        string $explicitCode = ''
    ): void {
        try {
            self::ensureUserReferralCode($pdo, $refereeId);
            $settings = self::getSettings($pdo);
            if ((int) ($settings['is_enabled'] ?? 1) !== 1) {
                return;
            }

            $code = self::getCapturedReferralCode($explicitCode);
            if ($code === '') {
                return;
            }

            $refStmt = $pdo->prepare(
                'SELECT id, email, phone, full_name FROM users WHERE referral_code = ? AND status = "active" LIMIT 1'
            );
            $refStmt->execute([$code]);
            $referrer = $refStmt->fetch(PDO::FETCH_ASSOC);
            if (!$referrer) {
                return;
            }

            $referrerId = (int) $referrer['id'];
            // Anti-fraud: block self-referral (same ID, email, or phone)
            if ($referrerId === $refereeId) {
                return;
            }
            if (strtolower(trim((string) $referrer['email'])) === strtolower(trim($refereeEmail))) {
                return;
            }
            $normRefPhone = preg_replace('/\D+/', '', (string) ($referrer['phone'] ?? ''));
            $normNewPhone = preg_replace('/\D+/', '', (string) ($refereePhone ?? ''));
            if ($normRefPhone !== '' && $normNewPhone !== '' && substr($normRefPhone, -10) === substr($normNewPhone, -10)) {
                return;
            }

            // Anti-fraud: check duplicate IP abuse (>= 3 referrals from same IP in 24h -> flagged)
            $ip = AuditService::getClientIp();
            $ipChk = $pdo->prepare(
                'SELECT COUNT(*) FROM referrals WHERE ip_address = ? AND created_at >= (NOW() - INTERVAL 24 HOUR)'
            );
            $ipChk->execute([$ip]);
            $isFlagged = ((int) $ipChk->fetchColumn()) >= 3;
            $status = $isFlagged ? 'flagged' : 'pending';

            $pdo->prepare('UPDATE users SET referred_by = ? WHERE id = ?')->execute([$referrerId, $refereeId]);

            $insRef = $pdo->prepare(
                'INSERT IGNORE INTO referrals (referrer_id, referee_id, referral_code, status, ip_address)
                 VALUES (?, ?, ?, ?, ?)'
            );
            $insRef->execute([$referrerId, $refereeId, $code, $status, $ip]);
            $referralId = (int) $pdo->lastInsertId();

            if ($referralId > 0 && !$isFlagged) {
                $signupPts = (int) ($settings['signup_bonus_points'] ?? 0);
                if ($signupPts > 0) {
                    self::adjustPoints(
                        $pdo,
                        $refereeId,
                        'credit',
                        $signupPts,
                        'signup_bonus',
                        'ref:' . $referralId,
                        "Welcome signup bonus via referral code {$code}"
                    );
                    AuditService::dispatchNotification($pdo, [
                        'user_id' => $refereeId,
                        'recipient' => $refereeEmail,
                        'role' => 'student',
                        'channel' => 'in_app',
                        'title' => 'Referral Welcome Bonus Credited!',
                        'message' => "You received {$signupPts} referral points for signing up with code {$code}.",
                        'action_url' => 'student_referrals.php',
                        'mirror_activity' => false,
                    ]);
                }

                // If trigger_event is 'signup', immediately complete referral and award referrer
                if (($settings['trigger_event'] ?? 'first_purchase') === 'signup') {
                    $referrerPts = (int) ($settings['referrer_purchase_points'] ?? 0);
                    $pdo->prepare(
                        'UPDATE referrals SET status = "converted", points_awarded = ?, converted_at = NOW() WHERE id = ?'
                    )->execute([$referrerPts, $referralId]);
                    if ($referrerPts > 0) {
                        self::adjustPoints(
                            $pdo,
                            $referrerId,
                            'credit',
                            $referrerPts,
                            'purchase_reward',
                            'ref:' . $referralId,
                            "Referral signup reward for User #{$refereeId}"
                        );
                        AuditService::dispatchNotification($pdo, [
                            'user_id' => $referrerId,
                            'role' => 'student',
                            'channel' => 'in_app',
                            'title' => 'Referral Reward Credited!',
                            'message' => "Your friend joined using {$code}! {$referrerPts} points have been added to your wallet.",
                            'action_url' => 'student_referrals.php',
                            'mirror_activity' => false,
                        ]);
                    }
                }
            }

            AuditService::logActivity(
                $pdo,
                $refereeId,
                'student',
                $isFlagged ? 'referral.flagged' : 'referral.signup',
                "User #{$refereeId} signed up with code {$code} (Referrer #{$referrerId})" . ($isFlagged ? ' [FLAGGED: IP abuse]' : ''),
                $isFlagged
            );

            self::clearCapturedReferralCode();
        } catch (Throwable $e) {
            error_log('ReferralService::applySignupReferral error: ' . $e->getMessage());
        }
    }

    /**
     * Compute purchase reward points dynamically from DB settings & settled order amount.
     *
     * @return array{points: int, note: string}
     */
    public static function calculatePurchaseRewardPoints(array $settings, array $order): array
    {
        $orderId = (int) ($order['id'] ?? 0);
        $rewardType = ($settings['purchase_reward_type'] ?? 'percentage') === 'fixed' ? 'fixed' : 'percentage';
        $pct = max(0.0, min(100.0, (float) ($settings['purchase_reward_percent'] ?? 10.00)));
        $baseMode = ($settings['purchase_reward_base'] ?? 'net_paid') === 'subtotal' ? 'subtotal' : 'net_paid';
        $minOrderAmt = max(0.0, (float) ($settings['min_reward_order_amount'] ?? 0.00));
        $maxCap = max(0, (int) ($settings['max_reward_points'] ?? 0));
        $pointVal = max(0.0001, (float) ($settings['point_value_inr'] ?? 1.00));
        $pointsPerRupee = 1.0 / $pointVal;

        $netPaid = max(0.0, (float) ($order['final_amount'] ?? $order['total_amount'] ?? 0.0));
        $subtotal = max(0.0, (float) ($order['subtotal_amount'] ?? $order['subtotal'] ?? $netPaid));
        $eligibleAmount = $baseMode === 'subtotal' ? $subtotal : $netPaid;

        if ($eligibleAmount < $minOrderAmt) {
            return ['points' => 0, 'note' => "Order #{$orderId} below minimum reward threshold (₹{$minOrderAmt})"];
        }

        if ($rewardType === 'percentage') {
            if ($pct <= 0.0 || $eligibleAmount <= 0.0) {
                return ['points' => 0, 'note' => "{$pct}% of ₹" . number_format($eligibleAmount, 2) . " for Order #{$orderId}"];
            }
            $rewardRupees = round($eligibleAmount * ($pct / 100.0), 2);
            $pts = (int) floor($rewardRupees * $pointsPerRupee);
            if ($maxCap > 0) {
                $pts = min($pts, $maxCap);
            }
            $pctStr = rtrim(rtrim(number_format($pct, 2, '.', ''), '0'), '.');
            return [
                'points' => max(0, $pts),
                'note' => "{$pctStr}% of ₹" . number_format($eligibleAmount, 2) . " paid for Order #{$orderId}",
            ];
        }

        $pts = max(0, (int) ($settings['referrer_purchase_points'] ?? 0));
        if ($maxCap > 0) {
            $pts = min($pts, $maxCap);
        }
        return [
            'points' => $pts,
            'note' => "Fixed reward ({$pts} pts) for Order #{$orderId}",
        ];
    }

    /**
     * Award conversion points ONLY when the underlying order is terminally PAID & settled.
     */
    public static function awardPurchaseConversion(PDO $pdo, int $orderId, int $buyerId): void
    {
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        try {
            $settings = self::getSettings($pdo);
            if ((int) ($settings['is_enabled'] ?? 1) !== 1) {
                if ($ownTx) $pdo->commit();
                return;
            }

            // Strict terminal-paid gate on the order row
            $oStmt = $pdo->prepare(
                'SELECT id, user_id, subtotal, subtotal_amount, final_amount, total_amount, status, payment_status, gateway_payment_id
                 FROM orders
                 WHERE id = ? LIMIT 1 FOR UPDATE'
            );
            $oStmt->execute([$orderId]);
            $order = $oStmt->fetch(PDO::FETCH_ASSOC);
            if (!$order) {
                if ($ownTx) $pdo->commit();
                return;
            }

            $ordStatus = strtolower((string) ($order['status'] ?? ''));
            $payStatus = strtolower((string) ($order['payment_status'] ?? ''));
            $gwPayId = trim((string) ($order['gateway_payment_id'] ?? ''));
            if ($ordStatus !== 'paid' || !in_array($payStatus, ['paid', 'success'], true) || $gwPayId === '' || (int) $order['user_id'] !== $buyerId) {
                error_log("ReferralService::awardPurchaseConversion skipped Order #{$orderId}: status={$ordStatus}, payment_status={$payStatus}, gw={$gwPayId}");
                if ($ownTx) $pdo->commit();
                return;
            }

            $stmt = $pdo->prepare('SELECT * FROM referrals WHERE referee_id = ? AND status = "pending" LIMIT 1 FOR UPDATE');
            $stmt->execute([$buyerId]);
            $ref = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ref) {
                if ($ownTx) $pdo->commit();
                return;
            }

            $refId = (int) $ref['id'];
            $referrerId = (int) $ref['referrer_id'];
            $calc = self::calculatePurchaseRewardPoints($settings, $order);
            $referrerPts = (int) $calc['points'];
            $rewardNote = (string) $calc['note'];
            $refereePts = (int) ($settings['referee_bonus_points'] ?? 0);

            $updRef = $pdo->prepare(
                'UPDATE referrals SET status = "converted", order_id = ?, points_awarded = ?, converted_at = NOW() WHERE id = ? AND status = "pending"'
            );
            $updRef->execute([$orderId, $referrerPts, $refId]);
            if ($updRef->rowCount() === 0) {
                if ($ownTx) $pdo->commit();
                return;
            }

            if ($referrerPts > 0) {
                $rCred = self::adjustPoints(
                    $pdo,
                    $referrerId,
                    'credit',
                    $referrerPts,
                    'purchase_reward',
                    'order:' . $orderId,
                    $rewardNote,
                    null,
                    "purchase_reward:order:{$orderId}"
                );
                if (empty($rCred['duplicate'])) {
                    AuditService::dispatchNotification($pdo, [
                        'user_id' => $referrerId,
                        'role' => 'student',
                        'channel' => 'in_app',
                        'title' => 'Referral Reward Credited!',
                        'message' => "Your friend completed a purchase! {$referrerPts} points have been added ({$rewardNote}).",
                        'action_url' => 'student_referrals.php',
                        'mirror_activity' => false,
                    ]);
                }
            }

            if ($refereePts > 0) {
                self::adjustPoints(
                    $pdo,
                    $buyerId,
                    'credit',
                    $refereePts,
                    'purchase_reward',
                    'order:' . $orderId . ':referee',
                    "First purchase referral bonus for Order #{$orderId}",
                    null,
                    "purchase_reward:order:{$orderId}:referee"
                );
            }

            if ($ownTx) {
                $pdo->commit();
            }

            AuditService::logActivity(
                $pdo,
                $referrerId,
                'student',
                'referral.converted',
                "Referral #{$refId} converted on Order #{$orderId} — awarded {$referrerPts} pts to User #{$referrerId}"
            );
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('ReferralService::awardPurchaseConversion error: ' . $e->getMessage());
        }
    }

    /**
     * Reverse/claw back purchase referral rewards if an order is refunded, failed, or disputed.
     */
    public static function reversePurchaseConversion(PDO $pdo, int $orderId, ?int $adminId = null, string $reason = 'Order refunded/disputed'): int
    {
        $ownTx = !$pdo->inTransaction();
        if ($ownTx) {
            $pdo->beginTransaction();
        }
        $reversedCount = 0;
        try {
            $pdo->prepare("UPDATE referrals SET status = 'reversed' WHERE order_id = ? AND status = 'converted'")
                ->execute([$orderId]);

            $lStmt = $pdo->prepare(
                "SELECT id, user_id, points, reference_id
                 FROM referral_point_ledger
                 WHERE source = 'purchase_reward' AND type = 'credit' AND reference_id IN (?, ?)
                 FOR UPDATE"
            );
            $lStmt->execute(['order:' . $orderId, 'order:' . $orderId . ':referee']);
            $credits = $lStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

            foreach ($credits as $cr) {
                $uid = (int) $cr['user_id'];
                $pts = (int) $cr['points'];
                $refKey = (string) $cr['reference_id'];
                $revEventKey = 'reward_reversal:' . $refKey;

                $curBal = self::getUserBalance($pdo, $uid, true);
                $debitPts = min($pts, $curBal);
                if ($debitPts > 0) {
                    $res = self::adjustPoints(
                        $pdo,
                        $uid,
                        'debit',
                        $debitPts,
                        'reward_reversal',
                        $refKey,
                        "Reversal for Order #{$orderId}: {$reason}",
                        $adminId,
                        $revEventKey
                    );
                    if (empty($res['duplicate'])) {
                        $reversedCount++;
                    }
                }
            }

            if ($ownTx) {
                $pdo->commit();
            }
            if ($reversedCount > 0) {
                AuditService::logActivity($pdo, $adminId, 'admin', 'referral.reward_reversed', "Reversed {$reversedCount} purchase reward(s) for Order #{$orderId}: {$reason}", true);
            }
            return $reversedCount;
        } catch (Throwable $e) {
            if ($ownTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Request a payout (UPI or Bank) atomically deducting points from user wallet.
     *
     * @return array{payout_id: int, amount_inr: float, balance_after: int}
     */
    public static function requestPayout(PDO $pdo, int $userId, int $pointsToWithdraw, string $method, string $details): array
    {
        $settings = self::getSettings($pdo);
        if ((int) ($settings['is_enabled'] ?? 1) !== 1) {
            throw new RuntimeException('Referral program is currently disabled.');
        }

        $method = strtolower(trim($method));
        if (!in_array($method, ['upi', 'bank'], true)) {
            throw new InvalidArgumentException('Invalid payout method. Choose UPI or Bank.');
        }
        $details = trim($details);
        if ($details === '' || strlen($details) < 5) {
            throw new InvalidArgumentException('Please enter valid UPI ID or Bank Account + IFSC details.');
        }
        if ($pointsToWithdraw <= 0) {
            throw new InvalidArgumentException('Points to withdraw must be greater than zero.');
        }

        $pointValue = max(0.01, (float) ($settings['point_value_inr'] ?? 1.00));
        $minPayout = (float) ($settings['min_payout_amount'] ?? 200.00);
        $amountInr = round($pointsToWithdraw * $pointValue, 2);

        if ($amountInr < $minPayout) {
            throw new RuntimeException('Minimum payout amount is ₹' . number_format($minPayout, 2) . '.');
        }

        $pdo->beginTransaction();
        try {
            $ledger = self::adjustPoints(
                $pdo,
                $userId,
                'debit',
                $pointsToWithdraw,
                'payout_request',
                null,
                "Payout request via " . strtoupper($method) . " (₹{$amountInr})",
                $userId
            );

            $ins = $pdo->prepare(
                'INSERT INTO referral_payouts (user_id, points_used, amount_inr, payout_method, payout_details, status)
                 VALUES (?, ?, ?, ?, ?, "pending")'
            );
            $ins->execute([$userId, $pointsToWithdraw, $amountInr, $method, mb_substr($details, 0, 1000)]);
            $payoutId = (int) $pdo->lastInsertId();

            $pdo->prepare('UPDATE referral_point_ledger SET reference_id = ? WHERE id = ?')
                ->execute(['payout:' . $payoutId, $ledger['ledger_id']]);

            $pdo->commit();

            AuditService::dispatchNotification($pdo, [
                'user_id' => null,
                'recipient' => 'ADMIN',
                'role' => 'admin',
                'channel' => 'in_app',
                'type' => 'payment',
                'title' => 'New Referral Payout Request',
                'message' => "User #{$userId} requested ₹" . number_format($amountInr, 2) . " ({$pointsToWithdraw} pts) via " . strtoupper($method) . ".",
                'action_url' => 'admin/referrals.php?tab=payouts',
                'actor_user_id' => $userId,
                'mirror_activity' => false,
            ]);
            AuditService::logActivity(
                $pdo,
                $userId,
                'student',
                'referral.payout_requested',
                "Requested payout #{$payoutId} for ₹" . number_format($amountInr, 2) . " ({$pointsToWithdraw} pts)"
            );

            return [
                'payout_id' => $payoutId,
                'amount_inr' => $amountInr,
                'balance_after' => $ledger['balance_after'],
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Admin action on a payout request: approve, mark_paid, or reject (with automatic point refund).
     */
    public static function processPayout(
        PDO $pdo,
        int $payoutId,
        string $action,
        int $adminId,
        string $txRef = '',
        string $adminNote = ''
    ): void {
        if (!in_array($action, ['approve', 'mark_paid', 'reject'], true)) {
            throw new InvalidArgumentException('Unsupported payout action.');
        }

        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM referral_payouts WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$payoutId]);
            $payout = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$payout) {
                throw new RuntimeException('Payout request not found.');
            }

            $curStatus = (string) $payout['status'];
            $uid = (int) $payout['user_id'];
            $pts = (int) $payout['points_used'];
            $amt = (float) $payout['amount_inr'];

            if ($action === 'approve') {
                if ($curStatus !== 'pending') {
                    throw new RuntimeException('Only pending payouts can be approved.');
                }
                $pdo->prepare(
                    'UPDATE referral_payouts SET status = "approved", admin_note = COALESCE(NULLIF(?, ""), admin_note), processed_by = ?, processed_at = NOW() WHERE id = ?'
                )->execute([$adminNote, $adminId, $payoutId]);
                $notifTitle = 'Referral Payout Approved';
                $notifMsg = "Your payout request #{$payoutId} for ₹" . number_format($amt, 2) . " has been approved.";
            } elseif ($action === 'mark_paid') {
                if (!in_array($curStatus, ['pending', 'approved'], true)) {
                    throw new RuntimeException('Only pending or approved payouts can be marked paid.');
                }
                if (trim($txRef) === '') {
                    throw new InvalidArgumentException('Transaction / UTR reference is required to mark as paid.');
                }
                $pdo->prepare(
                    'UPDATE referral_payouts SET status = "paid", transaction_ref = ?, admin_note = COALESCE(NULLIF(?, ""), admin_note), processed_by = ?, processed_at = NOW() WHERE id = ?'
                )->execute([mb_substr(trim($txRef), 0, 120), $adminNote, $adminId, $payoutId]);
                $notifTitle = 'Referral Payout Paid!';
                $notifMsg = "Your payout #{$payoutId} of ₹" . number_format($amt, 2) . " has been paid (Ref: {$txRef}).";
            } else {
                if (!in_array($curStatus, ['pending', 'approved'], true)) {
                    throw new RuntimeException('Only pending or approved payouts can be rejected.');
                }
                if (trim($adminNote) === '') {
                    throw new InvalidArgumentException('A rejection reason is required.');
                }
                $pdo->prepare(
                    'UPDATE referral_payouts SET status = "rejected", admin_note = ?, processed_by = ?, processed_at = NOW() WHERE id = ?'
                )->execute([mb_substr(trim($adminNote), 0, 255), $adminId, $payoutId]);

                self::adjustPoints(
                    $pdo,
                    $uid,
                    'credit',
                    $pts,
                    'payout_refund',
                    'payout:' . $payoutId,
                    "Refund for rejected payout #{$payoutId}: {$adminNote}",
                    $adminId
                );
                $notifTitle = 'Referral Payout Rejected (Points Refunded)';
                $notifMsg = "Your payout request #{$payoutId} was rejected ({$adminNote}). {$pts} points have been refunded to your wallet.";
            }

            $pdo->commit();

            AuditService::dispatchNotification($pdo, [
                'user_id' => $uid,
                'role' => 'student',
                'channel' => 'in_app',
                'type' => 'payment',
                'title' => $notifTitle,
                'message' => $notifMsg,
                'action_url' => 'student.php#referralSection',
                'actor_user_id' => $adminId,
                'mirror_activity' => false,
            ]);
            AuditService::logActivity(
                $pdo,
                $adminId,
                'admin',
                'referral.payout_' . $action,
                "Payout #{$payoutId} ({$action}) for User #{$uid} (₹{$amt})" . ($txRef !== '' ? " Ref: {$txRef}" : ''),
                true
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Compute maximum redeemable points for an order respecting min_redeem_points,
     * max_discount_percent, max_points_per_order, and user's current balance.
     */
    public static function getMaxRedeemablePoints(PDO $pdo, int $userId, float $orderNetAmount, bool $forUpdate = false): int
    {
        if ($userId <= 0 || $orderNetAmount <= 0.0) {
            return 0;
        }
        $settings = self::getSettings($pdo);
        if ((int) ($settings['is_enabled'] ?? 1) !== 1) {
            return 0;
        }
        $balance = self::getUserBalance($pdo, $userId, $forUpdate);
        $minRedeem = max(0, (int) ($settings['min_redeem_points'] ?? 10));
        if ($balance <= 0 || $balance < $minRedeem) {
            return 0;
        }
        $pointValue = max(0.01, (float) ($settings['point_value_inr'] ?? 1.00));
        $maxOrderPts = (int) ($settings['max_points_per_order'] ?? 0);
        $maxDiscPct = max(0.0, min(100.0, (float) ($settings['max_discount_percent'] ?? 100.0)));

        $maxByPct = (int) floor(($orderNetAmount * ($maxDiscPct / 100.0)) / $pointValue);
        $maxByTotal = (int) floor($orderNetAmount / $pointValue);
        $cap = min($balance, $maxByPct, $maxByTotal);
        if ($maxOrderPts > 0) {
            $cap = min($cap, $maxOrderPts);
        }
        return $cap >= $minRedeem ? $cap : 0;
    }

    /**
     * Manually approve a pending referral and credit referrer reward points.
     */
    public static function approvePendingReferral(PDO $pdo, int $referralId, int $adminId): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM referrals WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$referralId]);
            $ref = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$ref) {
                throw new RuntimeException('Referral record not found.');
            }
            if ((string) $ref['status'] !== 'pending') {
                throw new RuntimeException('Only pending referrals can be approved.');
            }
            $settings = self::getSettings($pdo);
            $pts = (int) ($settings['referrer_purchase_points'] ?? 0);
            $referrerId = (int) $ref['referrer_id'];

            $pdo->prepare(
                'UPDATE referrals SET status = "converted", points_awarded = ?, converted_at = NOW() WHERE id = ?'
            )->execute([$pts, $referralId]);

            if ($pts > 0) {
                self::adjustPoints(
                    $pdo,
                    $referrerId,
                    'credit',
                    $pts,
                    'purchase_reward',
                    'ref:' . $referralId,
                    "Manually approved referral #{$referralId}",
                    $adminId
                );
                AuditService::dispatchNotification($pdo, [
                    'user_id' => $referrerId,
                    'role' => 'student',
                    'channel' => 'in_app',
                    'title' => 'Referral Approved & Credited!',
                    'message' => "Your referral #{$referralId} was approved! {$pts} points have been added to your wallet.",
                    'action_url' => 'student_referrals.php',
                    'actor_user_id' => $adminId,
                    'mirror_activity' => false,
                ]);
            }
            $pdo->commit();
            AuditService::logActivity($pdo, $adminId, 'admin', 'referral.approved', "Manually approved referral #{$referralId} (+{$pts} pts to User #{$referrerId})");
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Manually reject/flag a pending referral without awarding points.
     */
    public static function rejectPendingReferral(PDO $pdo, int $referralId, int $adminId, string $reason = ''): void
    {
        $stmt = $pdo->prepare('UPDATE referrals SET status = "flagged" WHERE id = ? AND status = "pending"');
        $stmt->execute([$referralId]);
        if ($stmt->rowCount() === 0) {
            throw new RuntimeException('Only pending referrals can be rejected.');
        }
        AuditService::logActivity($pdo, $adminId, 'admin', 'referral.rejected', "Rejected referral #{$referralId}" . ($reason !== '' ? ": {$reason}" : ''));
    }

    /**
     * Convert referral points into a one-time-use checkout coupon (PYQR-XXXXXX).
     *
     * @return array{coupon_id: int, code: string, discount_value: float, points_spent: int, balance_after: int, expires_at: ?string}
     */
    public static function generateReferralCoupon(PDO $pdo, int $userId, int $pointsToSpend): array
    {
        $settings = self::getSettings($pdo);
        if ((int) ($settings['is_enabled'] ?? 1) !== 1) {
            throw new RuntimeException('Referral program is currently disabled.');
        }

        $minCouponPts = max(1, (int) ($settings['min_coupon_points'] ?? 10));
        if ($pointsToSpend < $minCouponPts) {
            throw new InvalidArgumentException("Minimum {$minCouponPts} points required to generate a coupon.");
        }

        $pointVal = max(0.01, (float) ($settings['point_value_inr'] ?? 1.00));
        $discountVal = round($pointsToSpend * $pointVal, 2);
        $expiryDays = max(0, (int) ($settings['coupon_expiry_days'] ?? 30));
        $validUntil = $expiryDays > 0 ? date('Y-m-d 23:59:59', strtotime("+{$expiryDays} days")) : null;
        $expiresDate = $expiryDays > 0 ? date('Y-m-d', strtotime("+{$expiryDays} days")) : null;

        $pdo->beginTransaction();
        try {
            $ledger = self::adjustPoints(
                $pdo,
                $userId,
                'debit',
                $pointsToSpend,
                'coupon_generated',
                null,
                "Converting {$pointsToSpend} pts into checkout coupon (₹{$discountVal})",
                $userId
            );

            $code = '';
            $couponId = 0;
            $ins = $pdo->prepare(
                "INSERT INTO coupons
                    (code, discount_type, discount_value, source, owner_student_id, points_spent,
                     min_order_amount, usage_limit, per_user_limit, max_uses, used_count,
                     applicable_scope, valid_until, expires_at, status, is_active)
                 VALUES (?, 'flat', ?, 'referral_points', ?, ?, 0.00, 1, 1, 1, 0, 'all', ?, ?, 'active', 1)"
            );
            for ($i = 0; $i < 8; $i++) {
                $candidate = 'PYQR-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
                try {
                    $ins->execute([$candidate, $discountVal, $userId, $pointsToSpend, $validUntil, $expiresDate]);
                    $code = $candidate;
                    $couponId = (int) $pdo->lastInsertId();
                    break;
                } catch (Throwable) {
                    // Retry on rare code collision
                }
            }
            if ($couponId <= 0 || $code === '') {
                throw new RuntimeException('Unable to generate a unique coupon code. Please try again.');
            }

            $pdo->prepare('UPDATE referral_point_ledger SET reference_id = ?, note = ? WHERE id = ?')
                ->execute([
                    'coupon:' . $couponId,
                    "Generated one-time coupon {$code} (₹" . number_format($discountVal, 2) . ')',
                    $ledger['ledger_id'],
                ]);

            $pdo->commit();

            AuditService::dispatchNotification($pdo, [
                'user_id' => $userId,
                'role' => 'student',
                'channel' => 'in_app',
                'title' => 'Referral Coupon Generated!',
                'message' => "Coupon {$code} worth ₹" . number_format($discountVal, 2) . " is ready for one-time checkout use.",
                'action_url' => 'student_referrals.php',
                'actor_user_id' => $userId,
                'mirror_activity' => false,
            ]);
            AuditService::logActivity(
                $pdo,
                $userId,
                'student',
                'referral.coupon_generated',
                "Generated one-time coupon {$code} (₹{$discountVal}) using {$pointsToSpend} pts"
            );

            return [
                'coupon_id' => $couponId,
                'code' => $code,
                'discount_value' => $discountVal,
                'points_spent' => $pointsToSpend,
                'balance_after' => $ledger['balance_after'],
                'expires_at' => $validUntil,
            ];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Staff/Admin action: cancel an unused referral coupon and refund points_spent to the owner student.
     */
    public static function cancelAndRefundReferralCoupon(PDO $pdo, int $couponId, int $adminId, string $reason = ''): void
    {
        $pdo->beginTransaction();
        try {
            $stmt = $pdo->prepare('SELECT * FROM coupons WHERE id = ? LIMIT 1 FOR UPDATE');
            $stmt->execute([$couponId]);
            $coupon = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$coupon) {
                throw new RuntimeException('Coupon not found.');
            }
            if (($coupon['source'] ?? 'admin') !== 'referral_points') {
                throw new RuntimeException('Only referral-generated coupons can be cancelled with point refund.');
            }
            if (($coupon['status'] ?? '') !== 'active' || (int) ($coupon['used_count'] ?? 0) > 0) {
                throw new RuntimeException('Only unused, active referral coupons can be cancelled and refunded.');
            }

            $ownerId = (int) ($coupon['owner_student_id'] ?? 0);
            $pts = (int) ($coupon['points_spent'] ?? 0);
            $code = (string) $coupon['code'];

            $upd = $pdo->prepare("UPDATE coupons SET status = 'cancelled', is_active = 0 WHERE id = ? AND status = 'active' AND used_count = 0");
            $upd->execute([$couponId]);
            if ($upd->rowCount() === 0) {
                throw new RuntimeException('Coupon state changed concurrently; cannot cancel.');
            }

            if ($ownerId > 0 && $pts > 0) {
                self::adjustPoints(
                    $pdo,
                    $ownerId,
                    'credit',
                    $pts,
                    'coupon_refunded',
                    'coupon:' . $couponId,
                    "Refund for cancelled coupon {$code}" . ($reason !== '' ? ": {$reason}" : ''),
                    $adminId
                );
                AuditService::dispatchNotification($pdo, [
                    'user_id' => $ownerId,
                    'role' => 'student',
                    'channel' => 'in_app',
                    'title' => 'Referral Coupon Cancelled & Points Refunded',
                    'message' => "Coupon {$code} was cancelled. {$pts} points have been refunded to your referral wallet.",
                    'action_url' => 'student_referrals.php',
                    'actor_user_id' => $adminId,
                    'mirror_activity' => false,
                ]);
            }

            $pdo->commit();
            AuditService::logActivity(
                $pdo,
                $adminId,
                'admin',
                'referral.coupon_refunded',
                "Cancelled referral coupon {$code} (#{$couponId}) and refunded {$pts} pts to User #{$ownerId}",
                true
            );
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
