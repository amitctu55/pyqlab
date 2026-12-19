<?php
declare(strict_types=1);

namespace App\Services;

use Database;
use PDO;

require_once __DIR__ . '/MailerService.php';

class OtpService
{
    public const OTP_EXPIRY_MINUTES = 5;
    public const MAX_ATTEMPTS = 5;
    public const RESEND_COOLDOWN_SECONDS = 60;

    private PDO $pdo;
    private MailerService $mailer;

    public function __construct(?PDO $pdo = null, ?MailerService $mailer = null)
    {
        $this->pdo = $pdo ?? Database::getConnection();
        $this->mailer = $mailer ?? new MailerService($this->pdo);
    }

    /**
     * Generate and email a 6-digit OTP to an active user, enforcing a 60s cooldown.
     *
     * @return array{success: bool, message: string, cooldown_remaining: int, email_sent?: bool}
     */
    public function requestOtp(string $email): array
    {
        $email = strtolower(trim($email));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Please enter a valid email address.',
                'cooldown_remaining' => 0,
            ];
        }

        // Enforce server-side 60-second resend cooldown
        $cooldownRemaining = $this->getCooldownRemaining($email);
        if ($cooldownRemaining > 0) {
            return [
                'success' => false,
                'message' => "Please wait {$cooldownRemaining} seconds before requesting another OTP.",
                'cooldown_remaining' => $cooldownRemaining,
            ];
        }

        $userStmt = $this->pdo->prepare(
            'SELECT id, full_name, email, status FROM users WHERE email = ? LIMIT 1'
        );
        $userStmt->execute([$email]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'No account was found with that email address.',
                'cooldown_remaining' => 0,
            ];
        }

        if (($user['status'] ?? '') !== 'active') {
            return [
                'success' => false,
                'message' => 'Your account is not active. Please contact support.',
                'cooldown_remaining' => 0,
            ];
        }

        // Invalidate any prior unused OTPs for this email
        $invalidateStmt = $this->pdo->prepare(
            'UPDATE otp_codes SET is_used = 1 WHERE email = ? AND is_used = 0'
        );
        $invalidateStmt->execute([$email]);

        // Generate cryptographically secure 6-digit OTP and store its hash
        $otp = (string) random_int(100000, 999999);
        $codeHash = password_hash($otp, PASSWORD_DEFAULT);

        $insertStmt = $this->pdo->prepare(
            'INSERT INTO otp_codes (user_id, email, code_hash, expires_at)
             VALUES (?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
        );
        $insertStmt->execute([
            (int) $user['id'],
            $email,
            $codeHash,
            self::OTP_EXPIRY_MINUTES,
        ]);

        $mailResult = $this->mailer->sendTemplate(
            $email,
            'Your 6-Digit Login OTP Code',
            'otp-login',
            [
                'USER_NAME' => (string) $user['full_name'],
                'OTP_CODE' => $otp,
                'EXPIRY_MINUTES' => (string) self::OTP_EXPIRY_MINUTES,
            ],
            'otp'
        );

        if (!$mailResult['success']) {
            return [
                'success' => false,
                'message' => 'Unable to send OTP email right now. Please try again or contact an administrator.',
                'cooldown_remaining' => self::RESEND_COOLDOWN_SECONDS,
                'email_sent' => false,
            ];
        }

        return [
            'success' => true,
            'message' => 'A 6-digit verification code has been sent to your email.',
            'cooldown_remaining' => self::RESEND_COOLDOWN_SECONDS,
            'email_sent' => true,
        ];
    }

    /**
     * Return remaining cooldown seconds (0 if ready to resend).
     */
    public function getCooldownRemaining(string $email): int
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return 0;
        }

        $stmt = $this->pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
             FROM otp_codes
             WHERE email = ?
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $elapsed = $stmt->fetchColumn();

        if ($elapsed === false) {
            return 0;
        }

        $remaining = self::RESEND_COOLDOWN_SECONDS - (int) $elapsed;
        return $remaining > 0 ? $remaining : 0;
    }

    /**
     * Verify a submitted 6-digit OTP against the latest active OTP record.
     *
     * @return array{success: bool, message: string, user?: array}
     */
    public function verifyOtp(string $email, string $code): array
    {
        $email = strtolower(trim($email));
        $code = trim($code);

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address.'];
        }

        if (!preg_match('/^\d{6}$/', $code)) {
            return ['success' => false, 'message' => 'Please enter a valid 6-digit OTP code.'];
        }

        $stmt = $this->pdo->prepare(
            'SELECT * FROM otp_codes
             WHERE email = ? AND is_used = 0 AND expires_at >= NOW()
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([$email]);
        $otpRow = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$otpRow) {
            return [
                'success' => false,
                'message' => 'OTP is invalid or has expired. Please request a new code.',
            ];
        }

        $attempts = (int) $otpRow['attempts'];
        if ($attempts >= self::MAX_ATTEMPTS) {
            $this->pdo->prepare('UPDATE otp_codes SET is_used = 1 WHERE id = ?')
                ->execute([(int) $otpRow['id']]);
            return [
                'success' => false,
                'message' => 'Maximum verification attempts reached. Please request a new OTP.',
            ];
        }

        if (!password_verify($code, (string) $otpRow['code_hash'])) {
            $newAttempts = $attempts + 1;
            $exhausted = $newAttempts >= self::MAX_ATTEMPTS ? 1 : 0;

            $updStmt = $this->pdo->prepare(
                'UPDATE otp_codes SET attempts = ?, is_used = ? WHERE id = ?'
            );
            $updStmt->execute([$newAttempts, $exhausted, (int) $otpRow['id']]);

            if ($exhausted) {
                return [
                    'success' => false,
                    'message' => 'Maximum verification attempts reached. Please request a new OTP.',
                ];
            }

            $left = self::MAX_ATTEMPTS - $newAttempts;
            return [
                'success' => false,
                'message' => "Incorrect OTP code. {$left} attempt(s) remaining.",
            ];
        }

        // Mark OTP as used
        $this->pdo->prepare('UPDATE otp_codes SET is_used = 1 WHERE id = ?')
            ->execute([(int) $otpRow['id']]);

        // Load user with role information
        $userStmt = $this->pdo->prepare(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.status,
                    r.name AS role_name, r.slug AS role_slug
             FROM users u
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = "active"
             LIMIT 1'
        );
        $userStmt->execute([(int) $otpRow['user_id']]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user) {
            return [
                'success' => false,
                'message' => 'Account is unavailable or suspended.',
            ];
        }

        $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
            ->execute([(int) $user['id']]);

        return [
            'success' => true,
            'message' => 'Login verified successfully.',
            'user' => $user,
        ];
    }
}
