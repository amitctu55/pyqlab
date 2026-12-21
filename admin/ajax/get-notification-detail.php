<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/notification_helper.php';

$sendJson = static function (array $payload, int $status = 200): void {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

if (!$sessionUser || ($sessionUser['status'] ?? '') !== 'active') {
    $sendJson(['success' => false, 'error' => 'Authentication required.'], 401);
}

$roleSlug = strtolower(trim((string) ($sessionUser['role_slug'] ?? '')));
$canView = in_array($roleSlug, ['super_admin', 'admin'], true) || hasAdminPerm($sessionUser, 'view_notifications_logs');
if (!$canView) {
    $sendJson(['success' => false, 'error' => 'Forbidden: view_notifications_logs permission required.'], 403);
}

$id = (int) ($_GET['id'] ?? 0);
if ($id <= 0) {
    $sendJson(['success' => false, 'error' => 'Invalid notification ID.'], 422);
}

try {
    ensureNotificationsSchema($pdo);

    $stmt = $pdo->prepare(
        'SELECT n.*,
                ru.full_name AS recipient_name, ru.email AS recipient_email,
                su.full_name AS sent_by_name, su.email AS sent_by_email
         FROM notifications n
         LEFT JOIN users ru ON ru.id = n.recipient_user_id
         LEFT JOIN users su ON su.id = COALESCE(n.sent_by, n.actor_user_id)
         WHERE n.id = ?
         LIMIT 1'
    );
    $stmt->execute([$id]);
    $row = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$row) {
        $sendJson(['success' => false, 'error' => 'Notification not found.'], 404);
    }

    $htmlBody = $row['html_body'] ?? null;
    $plainBody = (string) ($row['message'] ?? '');

    // Fallback for legacy email notifications logged before html_body column existed
    if (($row['channel'] ?? '') === 'email' && empty($htmlBody) && !empty($row['recipient'])) {
        try {
            $elStmt = $pdo->prepare(
                'SELECT body_html, body_text, error_message
                 FROM email_logs
                 WHERE recipient_email = ? AND ABS(TIMESTAMPDIFF(SECOND, sent_at, ?)) <= 10
                 ORDER BY id DESC LIMIT 1'
            );
            $elStmt->execute([(string) $row['recipient'], (string) $row['created_at']]);
            $el = $elStmt->fetch(PDO::FETCH_ASSOC);
            if ($el) {
                $htmlBody = $el['body_html'] ?: null;
                if (!empty($el['body_text']) && strlen($el['body_text']) > strlen($plainBody)) {
                    $plainBody = (string) $el['body_text'];
                }
                if (empty($row['error_log']) && !empty($el['error_message'])) {
                    $row['error_log'] = $el['error_message'];
                }
            }
        } catch (Throwable) {}
    }

    $recipientDisplay = (string) ($row['recipient'] ?: ($row['recipient_name'] ?: ($row['recipient_email'] ?: ($row['recipient_user_id'] ? 'User #' . $row['recipient_user_id'] : strtoupper((string) $row['recipient_role'])))));

    $sendJson([
        'success' => true,
        'notification' => [
            'id'              => (int) $row['id'],
            'created_at'      => (string) $row['created_at'],
            'recipient'       => $recipientDisplay,
            'recipient_email' => (string) ($row['recipient_email'] ?? ''),
            'role'            => strtoupper(str_replace('_', ' ', (string) ($row['recipient_role'] ?? 'student'))),
            'channel'         => (string) ($row['channel'] ?? 'in_app'),
            'type'            => (string) ($row['type'] ?? 'system'),
            'title'           => (string) ($row['title'] ?? ''),
            'message'         => $plainBody,
            'html_body'       => $htmlBody,
            'status'          => (string) ($row['status'] ?? 'sent'),
            'is_read'         => (int) ($row['is_read'] ?? 0) === 1,
            'read_at'         => $row['read_at'] ?? null,
            'error_log'       => $row['error_log'] ?? null,
            'sent_by'         => $row['sent_by'] ? (int) $row['sent_by'] : ($row['actor_user_id'] ? (int) $row['actor_user_id'] : null),
            'sent_by_name'    => (string) ($row['sent_by_name'] ?? 'System'),
            'sent_by_email'   => (string) ($row['sent_by_email'] ?? ''),
            'ip_address'      => (string) ($row['ip_address'] ?? ''),
            'is_popup'        => (int) ($row['is_popup'] ?? 0) === 1,
            'popup_type'      => $row['popup_type'] ?? null,
            'popup_mode'      => $row['popup_mode'] ?? null,
            'cta_text'        => $row['cta_text'] ?? null,
            'cta_url'         => $row['cta_url'] ?? null,
            'expires_at'      => $row['expires_at'] ?? null,
            'scheduled_at'    => $row['scheduled_at'] ?? null,
        ],
    ]);
} catch (Throwable $e) {
    error_log('get-notification-detail.php error: ' . $e->getMessage());
    $sendJson(['success' => false, 'error' => 'Server error while loading notification details.'], 500);
}
