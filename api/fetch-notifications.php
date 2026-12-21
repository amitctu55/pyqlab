<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../includes/notification_helper.php';

pyqlab_start_session();

$sendJson = static function (array $payload, int $status = 200): void {
    if (ob_get_level() > 0) {
        ob_clean();
    }
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
};

try {
    $candidateIds = [];
    foreach (['staff_id', 'student_id', 'user_id'] as $k) {
        if (!empty($_SESSION[$k])) {
            $candidateIds[] = (int) $_SESSION[$k];
        }
    }
    $candidateIds = array_values(array_unique(array_filter($candidateIds, static fn(int $id): bool => $id > 0)));

    $userRow = null;
    if ($candidateIds) {
        $stmt = $pdo->prepare(
            'SELECT u.id, u.full_name, u.email, u.status, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.id = ? AND u.status = "active"
             LIMIT 1'
        );
        foreach ($candidateIds as $cid) {
            $stmt->execute([$cid]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                $userRow = $row;
                break;
            }
        }
    }

    if (!$userRow) {
        $sendJson(['success' => false, 'error' => 'Authentication required.'], 401);
    }

    ensureNotificationsSchema($pdo);

    $userId = (int) $userRow['id'];
    $role = pyqlabNormalizeNotifRole((string) ($userRow['role_slug'] ?? 'student'));
    $limit = max(1, min(30, (int) ($_GET['limit'] ?? 15)));

    // 1. Bell notifications (exclude future scheduled)
    $bellData = getUnreadNotifications($pdo, $userId, $role, $limit, 'all');

    // 2. Active, non-expired, undismissed Web Popups targeted to this user or their role
    $popupStmt = $pdo->prepare(
        "SELECT n.id, n.title, n.message, n.popup_type, n.popup_mode, n.cta_text, n.cta_url, n.expires_at, n.created_at
         FROM notifications n
         LEFT JOIN notification_dismissals nd
           ON nd.notification_id = n.id AND nd.user_id = ?
         WHERE n.is_popup = 1
           AND nd.id IS NULL
           AND (n.scheduled_at IS NULL OR n.scheduled_at <= NOW())
           AND (n.expires_at IS NULL OR n.expires_at > NOW())
           AND (n.recipient_user_id = ? OR (n.recipient_user_id IS NULL AND n.recipient_role = ?))
         ORDER BY FIELD(COALESCE(n.popup_type, 'info'), 'urgent', 'warning', 'success', 'info'), n.id DESC
         LIMIT 5"
    );
    $popupStmt->execute([$userId, $userId, $role]);
    $popups = $popupStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $sendJson([
        'success'      => true,
        'unread_count' => (int) ($bellData['unread_count'] ?? 0),
        'items'        => $bellData['items'] ?? [],
        'popups'       => $popups,
        'csrf_token'   => pyqlab_csrf_token(),
    ]);
} catch (Throwable $e) {
    error_log('api/fetch-notifications.php error: ' . $e->getMessage());
    $sendJson(['success' => false, 'error' => 'Failed to fetch notifications.'], 500);
}
