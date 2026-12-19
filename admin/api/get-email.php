<?php
declare(strict_types=1);

header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../config/db.php';
require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../services/MailerService.php';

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

$submittedCsrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '');
if (!pyqlab_verify_csrf($submittedCsrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token.']);
    exit;
}

new \App\Services\MailerService($pdo);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$otpId = isset($_GET['otp_id']) ? (int) $_GET['otp_id'] : 0;

if ($id > 0) {
    $stmt = $pdo->prepare(
        'SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, body_html, body_text, otp_id, sent_at
         FROM email_logs
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);
} elseif ($otpId > 0) {
    $stmt = $pdo->prepare(
        'SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, body_html, body_text, otp_id, sent_at
         FROM email_logs
         WHERE otp_id = ?
         ORDER BY id DESC
         LIMIT 1'
    );
    $stmt->execute([$otpId]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'error' => 'Provide an id or otp_id parameter.']);
    exit;
}

if (!$log) {
    http_response_code(404);
    echo json_encode(['success' => false, 'error' => 'No email log record found.']);
    exit;
}

echo json_encode(['success' => true, 'log' => $log]);
