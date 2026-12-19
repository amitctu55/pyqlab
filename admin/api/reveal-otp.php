<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../config/encryption.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../services/MailerService.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'error' => 'Method not allowed.']);
    exit;
}

if (!$sessionUser || ($sessionUser['status'] ?? '') !== 'active' || ($sessionUser['role_slug'] ?? '') === 'student') {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized admin session.']);
    exit;
}

if (!hasAdminPerm($sessionUser, 'rbac.view')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Access denied.']);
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
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

new \App\Services\MailerService($pdo);

$id = (int) ($payload['id'] ?? 0);
$action = (string) ($payload['action'] ?? 'reveal');

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Invalid OTP record ID.']);
    exit;
}

$stmt = $pdo->prepare('SELECT id, email, otp_encrypted, is_used FROM otp_codes WHERE id = ? LIMIT 1');
$stmt->execute([$id]);
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'OTP record not found.']);
    exit;
}

if ($action === 'revoke') {
    $pdo->prepare('UPDATE otp_codes SET is_used = 1 WHERE id = ?')->execute([$id]);
    echo json_encode(['success' => true, 'message' => 'OTP revoked successfully.']);
    exit;
}

$encrypted = (string) ($row['otp_encrypted'] ?? '');
if ($encrypted === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'error' => 'Encrypted OTP is not available for this legacy record.']);
    exit;
}

try {
    $plainOtp = EncryptionHelper::decrypt($encrypted);
    echo json_encode(['success' => true, 'otp' => $plainOtp]);
} catch (Throwable $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'error' => 'Unable to decrypt OTP payload.']);
}
