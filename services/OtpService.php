<?php
declare(strict_types=1);

namespace App\Services;

use Database;
use EncryptionHelper;
use PDO;

require_once __DIR__ . '/MailerService.php';
require_once __DIR__ . '/../config/encryption.php';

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
     * Generate and email a 6-digit OTP to an active user, scoped to a specific purpose,
     * enforcing a 60-second server-side resend cooldown.
     *
     * @param array<string, string> $extraPlaceholders
     * @return array{success: bool, message: string, cooldown_remaining: int, email_sent?: bool, user_found?: bool}
     */
    public function requestOtp(
        string $email,
        string $purpose = 'login',
        string $templateName = 'otp-login',
        string $subject = 'Your 6-Digit Login OTP Code',
        array $extraPlaceholders = [],
        bool $silentIfMissing = false,
        string $emailLogType = 'otp'
    ): array {
        $email = strtolower(trim($email));
        $purpose = preg_replace('/[^a-z0-9_]/i', '', $purpose) ?: 'login';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return [
                'success' => false,
                'message' => 'Please enter a valid email address.',
                'cooldown_remaining' => 0,
            ];
        }

        // Enforce server-side 60-second resend cooldown
        $cooldownRemaining = $this->getCooldownRemaining($email, $purpose);
        if ($cooldownRemaining > 0) {
            return [
                'success' => false,
                'message' => "Please wait {$cooldownRemaining} seconds before requesting another OTP.",
                'cooldown_remaining' => $cooldownRemaining,
            ];
        }

        $userStmt = $this->pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.status, COALESCE(r.slug, "student") AS role_slug
             FROM users u
             LEFT JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? LIMIT 1'
        );
        $userStmt->execute([$email]);
        $user = $userStmt->fetch(PDO::FETCH_ASSOC);

        if (!$user || ($user['status'] ?? '') !== 'active') {
            if ($silentIfMissing) {
                return [
                    'success' => true,
                    'message' => 'If an account exists for this email, a verification code has been sent.',
                    'cooldown_remaining' => self::RESEND_COOLDOWN_SECONDS,
                    'email_sent' => false,
                    'user_found' => false,
                ];
            }

            return [
                'success' => false,
                'message' => !$user
                    ? 'No account was found with that email address.'
                    : 'Your account is not active. Please contact support.',
                'cooldown_remaining' => 0,
                'user_found' => (bool) $user,
            ];
        }

        // Invalidate any prior unused OTPs for this email + purpose
        $invalidateStmt = $this->pdo->prepare(
            'UPDATE otp_codes SET is_used = 1 WHERE email = ? AND purpose = ? AND is_used = 0'
        );
        $invalidateStmt->execute([$email, $purpose]);

        // Generate cryptographically secure 6-digit OTP and store both bcrypt hash and AES-256-CBC ciphertext
        $otp = (string) random_int(100000, 999999);
        $codeHash = password_hash($otp, PASSWORD_DEFAULT);
        $otpEncrypted = EncryptionHelper::encrypt($otp);

        $rawRole = strtolower((string) ($user['role_slug'] ?? 'student'));
        $userRole = $rawRole === 'student' ? 'student' : (str_contains($rawRole, 'admin') ? 'admin' : 'staff');

        $insertStmt = $this->pdo->prepare(
            'INSERT INTO otp_codes (user_id, email, user_role, purpose, code_hash, otp_encrypted, expires_at)
             VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL ? MINUTE))'
        );
        $insertStmt->execute([
            (int) $user['id'],
            $email,
            $userRole,
            $purpose,
            $codeHash,
            $otpEncrypted,
            self::OTP_EXPIRY_MINUTES,
        ]);
        $otpId = (int) $this->pdo->lastInsertId();

        $placeholders = array_merge([
            'USER_NAME' => (string) $user['full_name'],
            'OTP_CODE' => $otp,
            'EXPIRY_MINUTES' => (string) self::OTP_EXPIRY_MINUTES,
        ], $extraPlaceholders);

        $mailResult = $this->mailer->sendTemplate(
            $email,
            $subject,
            $templateName,
            $placeholders,
            $emailLogType,
            false,
            false,
            $otpId
        );

        require_once __DIR__ . '/../includes/AuditService.php';
        \AuditService::logActivity(
            $this->pdo,
            (int) $user['id'],
            (string) ($user['role_slug'] ?? 'student'),
            'auth.otp_dispatched',
            "Email OTP ({$purpose}) to {$email}: " . (!empty($mailResult['success']) ? 'sent' : 'failed')
        );

        if (!$mailResult['success']) {
            return [
                'success' => false,
                'message' => 'Unable to send OTP email right now. Please try again or contact an administrator.',
                'cooldown_remaining' => self::RESEND_COOLDOWN_SECONDS,
                'email_sent' => false,
                'user_found' => true,
            ];
        }

        return [
            'success' => true,
            'message' => 'A 6-digit verification code has been sent to your email.',
            'cooldown_remaining' => self::RESEND_COOLDOWN_SECONDS,
            'email_sent' => true,
            'user_found' => true,
        ];
    }

    /**
     * Return remaining cooldown seconds for the given email + purpose (0 if ready to resend).
     */
    public function getCooldownRemaining(string $email, string $purpose = 'login'): int
    {
        $email = strtolower(trim($email));
        $purpose = preg_replace('/[^a-z0-9_]/i', '', $purpose) ?: 'login';
        if ($email === '') {
            return 0;
        }

        $stmt = $this->pdo->prepare(
            'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
             FROM otp_codes
             WHERE email = ? AND purpose = ?
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([$email, $purpose]);
        $elapsed = $stmt->fetchColumn();

        if ($elapsed === false) {
            return 0;
        }

        $remaining = self::RESEND_COOLDOWN_SECONDS - (int) $elapsed;
        return $remaining > 0 ? $remaining : 0;
    }

    /**
     * Verify a submitted 6-digit OTP against the latest active OTP record for the given purpose.
     *
     * @return array{success: bool, message: string, user?: array}
     */
    public function verifyOtp(
        string $email,
        string $code,
        string $purpose = 'login',
        bool $updateLastLogin = true
    ): array {
        $email = strtolower(trim($email));
        $code = trim($code);
        $purpose = preg_replace('/[^a-z0-9_]/i', '', $purpose) ?: 'login';

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Invalid email address.'];
        }

        if (!preg_match('/^\d{6}$/', $code)) {
            return ['success' => false, 'message' => 'Please enter a valid 6-digit OTP code.'];
        }

        $stmt = $this->pdo->prepare(
            'SELECT * FROM otp_codes
             WHERE email = ? AND purpose = ? AND is_used = 0 AND expires_at >= NOW()
             ORDER BY id DESC
             LIMIT 1'
        );
        $stmt->execute([$email, $purpose]);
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

        if ($updateLastLogin) {
            $this->pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')
                ->execute([(int) $user['id']]);
        }

        return [
            'success' => true,
            'message' => 'Verification successful.',
            'user' => $user,
        ];
    }
}
