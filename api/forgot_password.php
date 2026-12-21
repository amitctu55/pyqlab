<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../config/encryption.php';
require_once __DIR__ . '/../services/MailerService.php';

use App\Services\MailerService;

pyqlab_start_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit;
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '', true);
if (!is_array($payload)) {
    $payload = $_POST;
}

$submittedCsrf = (string) ($payload['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
if (!pyqlab_verify_csrf($submittedCsrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Session expired. Please refresh the page and try again.']);
    exit;
}

$action = (string) ($payload['action'] ?? '');
$identifier = trim((string) ($payload['identifier'] ?? ''));
$loginType = ((string) ($payload['login_type'] ?? 'student')) === 'staff' ? 'staff' : 'student';
$purpose = $loginType === 'staff' ? 'modal_reset_staff' : 'modal_reset_student';
$ipAddress = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

/**
 * Find an active user by email or mobile, strictly scoped to the selected role tab.
 */
function findScopedUser(PDO $pdo, string $identifier, string $loginType): ?array
{
    $roleFilter = $loginType === 'staff' ? 'r.slug <> "student"' : 'r.slug = "student"';

    if (filter_var($identifier, FILTER_VALIDATE_EMAIL)) {
        $stmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.phone, u.password_hash, u.status, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? AND {$roleFilter}
             LIMIT 1"
        );
        $stmt->execute([strtolower($identifier)]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    $digits = preg_replace('/\D+/', '', $identifier);
    if ($digits === '' || strlen($digits) < 10) {
        return null;
    }
    $last10 = substr($digits, -10);

    $stmt = $pdo->prepare(
        "SELECT u.id, u.full_name, u.email, u.phone, u.password_hash, u.status, r.slug AS role_slug
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE (u.phone = ? OR RIGHT(REPLACE(REPLACE(REPLACE(u.phone, ' ', ''), '-', ''), '+', ''), 10) = ?)
           AND {$roleFilter}
         LIMIT 1"
    );
    $stmt->execute([$identifier, $last10]);
    return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
}

/**
 * Record RBAC audit log safely.
 */
function logResetAudit(PDO $pdo, ?int $userId, string $action, string $ipAddress): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO audit_logs (user_id, action, entity_type, entity_id, ip_address)
             VALUES (?, ?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $action, 'users', $userId, $ipAddress]);
    } catch (Throwable $e) {
        error_log('Modal reset audit log skipped: ' . $e->getMessage());
    }
    try {
        require_once __DIR__ . '/../includes/AuditService.php';
        AuditService::logActivity($pdo, $userId, 'student', $action, "Password reset flow: {$action}", str_contains($action, 'completed'));
    } catch (Throwable) {}
}

$mailer = new MailerService($pdo);

if ($action === 'request_reset') {
    if ($identifier === '') {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please enter your email or mobile number.']);
        exit;
    }

    $rateKey = 'modal_fp:' . strtolower($identifier);
    if (pyqlab_is_login_rate_limited($pdo, $rateKey, $ipAddress, 8, 15)) {
        http_response_code(429);
        echo json_encode([
            'success' => false,
            'message' => 'Too many reset requests. Please wait 15 minutes before trying again.',
            'cooldown_remaining' => 60,
        ]);
        exit;
    }

    $user = findScopedUser($pdo, $identifier, $loginType);
    $genericMessage = 'If an account matches, a reset code/link has been sent.';

    if (!$user || ($user['status'] ?? '') !== 'active' || empty($user['email'])) {
        pyqlab_record_login_failure($pdo, $rateKey, $ipAddress);
        echo json_encode([
            'success' => true,
            'message' => $genericMessage,
            'cooldown_remaining' => 60,
        ]);
        exit;
    }

    $email = strtolower(trim((string) $user['email']));

    // Enforce 60-second server-side resend cooldown
    $cdStmt = $pdo->prepare(
        'SELECT TIMESTAMPDIFF(SECOND, created_at, NOW()) AS elapsed
         FROM otp_codes
         WHERE email = ? AND purpose = ?
         ORDER BY id DESC
         LIMIT 1'
    );
    $cdStmt->execute([$email, $purpose]);
    $elapsed = $cdStmt->fetchColumn();
    if ($elapsed !== false && (int) $elapsed < 60) {
        $remaining = 60 - (int) $elapsed;
        echo json_encode([
            'success' => false,
            'message' => "Please wait {$remaining} seconds before requesting another code.",
            'cooldown_remaining' => $remaining,
        ]);
        exit;
    }

    // Invalidate prior unused OTPs for this email + purpose
    $pdo->prepare('UPDATE otp_codes SET is_used = 1 WHERE email = ? AND purpose = ? AND is_used = 0')
        ->execute([$email, $purpose]);

    $otp = (string) random_int(100000, 999999);
    $codeHash = password_hash($otp, PASSWORD_DEFAULT);
    $otpEncrypted = EncryptionHelper::encrypt($otp);
    $rawRole = strtolower((string) ($user['role_slug'] ?? 'student'));
    $userRole = $rawRole === 'student' ? 'student' : (str_contains($rawRole, 'admin') ? 'admin' : 'staff');

    // 15-minute expiry
    $pdo->prepare(
        'INSERT INTO otp_codes (user_id, email, user_role, purpose, code_hash, otp_encrypted, expires_at)
         VALUES (?, ?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 15 MINUTE))'
    )->execute([(int) $user['id'], $email, $userRole, $purpose, $codeHash, $otpEncrypted]);
    $otpId = (int) $pdo->lastInsertId();

    $template = $loginType === 'staff' ? 'staff-password-change-otp' : 'student-password-reset-otp';
    $subject = $loginType === 'staff'
        ? 'Admin/Staff Password Reset Verification Code'
        : 'Your Password Reset Verification Code — PYQLAB';

    $mailer->sendTemplate(
        $email,
        $subject,
        $template,
        [
            'USER_NAME' => (string) $user['full_name'],
            'OTP_CODE' => $otp,
            'EXPIRY_MINUTES' => '15',
            'IP_ADDRESS' => $ipAddress,
        ],
        'password_reset',
        false,
        false,
        $otpId
    );

    logResetAudit($pdo, (int) $user['id'], "auth.password_reset_requested.{$loginType}", $ipAddress);

    echo json_encode([
        'success' => true,
        'message' => $genericMessage,
        'cooldown_remaining' => 60,
    ]);
    exit;
}

if ($action === 'complete_reset') {
    $otpCode = trim((string) ($payload['otp_code'] ?? ''));
    $newPassword = (string) ($payload['new_password'] ?? '');
    $confirmPassword = (string) ($payload['confirm_password'] ?? '');

    if ($identifier === '' || !preg_match('/^\d{6}$/', $otpCode)) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Please enter your email/mobile and a valid 6-digit verification code.']);
        exit;
    }

    if ($newPassword !== $confirmPassword) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Passwords do not match.']);
        exit;
    }

    $minLen = $loginType === 'staff' ? 8 : 6;
    if (strlen($newPassword) < $minLen) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => "Password must be at least {$minLen} characters."]);
        exit;
    }

    if ($loginType === 'staff' && (!preg_match('/[A-Z]/', $newPassword) || !preg_match('/\d/', $newPassword))) {
        http_response_code(422);
        echo json_encode(['success' => false, 'message' => 'Staff passwords must include at least one uppercase letter and one number.']);
        exit;
    }

    $verifyRateKey = 'modal_fp_verify:' . strtolower($identifier);
    if (pyqlab_is_login_rate_limited($pdo, $verifyRateKey, $ipAddress, 10, 15)) {
        http_response_code(429);
        echo json_encode(['success' => false, 'message' => 'Too many failed attempts. Please try again in 15 minutes.']);
        exit;
    }

    $user = findScopedUser($pdo, $identifier, $loginType);
    if (!$user || ($user['status'] ?? '') !== 'active') {
        pyqlab_record_login_failure($pdo, $verifyRateKey, $ipAddress);
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid or expired verification code.']);
        exit;
    }

    $email = strtolower(trim((string) $user['email']));
    $otpStmt = $pdo->prepare(
        'SELECT * FROM otp_codes
         WHERE email = ? AND purpose = ? AND is_used = 0 AND expires_at >= NOW()
         ORDER BY id DESC
         LIMIT 1'
    );
    $otpStmt->execute([$email, $purpose]);
    $otpRow = $otpStmt->fetch(PDO::FETCH_ASSOC);

    if (!$otpRow) {
        pyqlab_record_login_failure($pdo, $verifyRateKey, $ipAddress);
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid or expired verification code.']);
        exit;
    }

    $attempts = (int) $otpRow['attempts'];
    if ($attempts >= 5) {
        $pdo->prepare('UPDATE otp_codes SET is_used = 1 WHERE id = ?')->execute([(int) $otpRow['id']]);
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Maximum attempts reached. Please request a new code.']);
        exit;
    }

    if (!password_verify($otpCode, (string) $otpRow['code_hash'])) {
        $newAttempts = $attempts + 1;
        $exhausted = $newAttempts >= 5 ? 1 : 0;
        $pdo->prepare('UPDATE otp_codes SET attempts = ?, is_used = ? WHERE id = ?')
            ->execute([$newAttempts, $exhausted, (int) $otpRow['id']]);
        pyqlab_record_login_failure($pdo, $verifyRateKey, $ipAddress);

        http_response_code(400);
        echo json_encode([
            'success' => false,
            'message' => $exhausted
                ? 'Maximum attempts reached. Please request a new code.'
                : 'Incorrect verification code.',
        ]);
        exit;
    }

    // Mark OTP as used and update password
    $newHash = password_hash($newPassword, PASSWORD_DEFAULT);
    $pdo->beginTransaction();
    try {
        $pdo->prepare('UPDATE otp_codes SET is_used = 1 WHERE id = ?')->execute([(int) $otpRow['id']]);
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([$newHash, (int) $user['id']]);
        $pdo->prepare('DELETE FROM password_resets WHERE user_id = ?')->execute([(int) $user['id']]);
        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        throw $e;
    }

    pyqlab_clear_login_failures($pdo, 'modal_fp:' . strtolower($identifier), $ipAddress);
    pyqlab_clear_login_failures($pdo, $verifyRateKey, $ipAddress);

    logResetAudit($pdo, (int) $user['id'], "auth.password_reset_completed.{$loginType}", $ipAddress);

    $mailer->sendTemplate(
        $email,
        'Your Password Was Changed — PYQLAB',
        'password-changed',
        [
            'USER_NAME' => (string) $user['full_name'],
            'CHANGED_AT' => date('Y-m-d H:i:s T'),
            'IP_ADDRESS' => $ipAddress,
        ],
        'notification'
    );

    echo json_encode([
        'success' => true,
        'message' => 'Your password has been reset successfully. You can now sign in.',
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'message' => 'Invalid request action.']);
