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
    echo json_encode(['success' => false, 'error' => 'Access denied. Missing rbac.view permission.']);
    exit;
}

$submittedCsrf = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? $_GET['csrf_token'] ?? '');
if (!pyqlab_verify_csrf($submittedCsrf)) {
    http_response_code(403);
    echo json_encode(['success' => false, 'error' => 'Invalid CSRF token. Please refresh the page.']);
    exit;
}

// Ensure schema columns exist
new \App\Services\MailerService($pdo);

$id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
$recipient = trim((string) ($_GET['recipient'] ?? ''));

if ($id > 0) {
    $stmt = $pdo->prepare(
        'SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, body_html, body_text, sent_at
         FROM email_logs
         WHERE id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $log = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$log) {
        http_response_code(404);
        echo json_encode(['success' => false, 'error' => 'Email log record not found.']);
        exit;
    }

    echo json_encode(['success' => true, 'log' => $log]);
    exit;
}

if ($recipient !== '') {
    $stmt = $pdo->prepare(
        'SELECT id, recipient_email, sender_email, subject, email_type, status, error_message, body_html, body_text, sent_at
         FROM email_logs
         WHERE recipient_email = ?
         ORDER BY sent_at ASC, id ASC
         LIMIT 200'
    );
    $stmt->execute([$recipient]);
    $thread = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo json_encode([
        'success' => true,
        'recipient' => $recipient,
        'thread' => $thread,
    ]);
    exit;
}

http_response_code(400);
echo json_encode(['success' => false, 'error' => 'Provide either an id or recipient parameter.']);
