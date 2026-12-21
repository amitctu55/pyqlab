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
    // Resolve authenticated user from staff or student session
    $candidateIds = [];
    if (!empty($_SESSION['staff_id'])) {
        $candidateIds[] = (int) $_SESSION['staff_id'];
    }
    if (!empty($_SESSION['student_id'])) {
        $candidateIds[] = (int) $_SESSION['student_id'];
    }
    if (!empty($_SESSION['user_id'])) {
        $candidateIds[] = (int) $_SESSION['user_id'];
    }
    $candidateIds = array_values(array_unique(array_filter($candidateIds, static fn(int $id): bool => $id > 0)));

    $userRow = null;
    if ($candidateIds) {
        // Prefer staff session if explicitly on an admin/mentor page or staff_id is set
        $stmt = $pdo->prepare(
            'SELECT u.id, u.role_id, u.full_name, u.email, u.status, r.slug AS role_slug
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

    $userId = (int) $userRow['id'];
    $rawRoleSlug = strtolower((string) ($userRow['role_slug'] ?? 'student'));
    $role = pyqlabNormalizeNotifRole($rawRoleSlug);
    $pStmt = $pdo->prepare(
        'SELECT p.slug FROM permissions p JOIN role_permissions rp ON rp.permission_id = p.id WHERE rp.role_id = ?'
    );
    $pStmt->execute([(int) $userRow['role_id']]);
    $userPerms = $pStmt->fetchAll(PDO::FETCH_COLUMN) ?: [];
    $isAdmin = in_array($rawRoleSlug, ['super_admin', 'admin'], true) || in_array('view_notifications_logs', $userPerms, true);

    ensureNotificationsSchema($pdo);

    $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

    if ($method === 'GET') {
        $action = trim((string) ($_GET['action'] ?? 'list'));
        $filter = trim((string) ($_GET['filter'] ?? 'all'));
        $allowedFilters = ['all', 'unread', 'email_sms', 'logs'];
        if (!in_array($filter, $allowedFilters, true)) {
            $filter = 'all';
        }
        if ($filter === 'logs' && !$isAdmin) {
            $sendJson(['success' => false, 'error' => 'Forbidden: view_notifications_logs permission required.'], 403);
        }

        $limit = max(1, min(50, (int) ($_GET['limit'] ?? 15)));

        if ($action === 'list') {
            $data = getUnreadNotifications($pdo, $userId, $role, $limit, $filter);
            $activityLogs = [];

            if ($filter === 'logs' && $isAdmin) {
                $aStmt = $pdo->prepare(
                    'SELECT al.id, al.user_id, al.role, al.action, al.details, al.ip_address, al.created_at,
                            u.full_name AS user_name, u.email AS user_email
                     FROM activity_logs al
                     LEFT JOIN users u ON u.id = al.user_id
                     ORDER BY al.id DESC
                     LIMIT ?'
                );
                $aStmt->bindValue(1, $limit, PDO::PARAM_INT);
                $aStmt->execute();
                $activityLogs = $aStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
            }

            $sendJson([
                'success' => true,
                'role' => $role,
                'is_admin' => $isAdmin,
                'unread_count' => (int) ($data['unread_count'] ?? 0),
                'items' => $data['items'] ?? [],
                'activity_logs' => $activityLogs,
                'csrf_token' => pyqlab_csrf_token(),
            ]);
        }

        $sendJson(['success' => false, 'error' => 'Unsupported action.'], 400);
    }

    if ($method === 'POST') {
        $raw = file_get_contents('php://input');
        $body = [];
        if (is_string($raw) && trim($raw) !== '') {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                $body = $decoded;
            }
        }
        if (!$body) {
            $body = $_POST;
        }

        $submittedCsrf = (string) ($body['csrf_token'] ?? $_POST['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        if (!pyqlab_verify_csrf($submittedCsrf)) {
            $sendJson(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
        }

        $action = trim((string) ($body['action'] ?? ''));

        if ($action === 'mark_read') {
            $notifId = (int) ($body['id'] ?? 0);
            if ($notifId <= 0) {
                $sendJson(['success' => false, 'error' => 'Invalid notification ID.'], 422);
            }
            $ok = markNotificationRead($pdo, $notifId, $userId, $role);
            $data = getUnreadNotifications($pdo, $userId, $role, 1, 'all');
            $sendJson([
                'success' => true,
                'updated' => $ok,
                'unread_count' => (int) ($data['unread_count'] ?? 0),
            ]);
        }

        if ($action === 'mark_all_read') {
            $affected = markAllNotificationsRead($pdo, $userId, $role);
            $sendJson([
                'success' => true,
                'marked_count' => $affected,
                'unread_count' => 0,
            ]);
        }

        if ($action === 'mark_read_global') {
            if (!$isAdmin) {
                $sendJson(['success' => false, 'error' => 'Forbidden: view_notifications_logs permission required.'], 403);
            }
            $notifId = (int) ($body['id'] ?? 0);
            if ($notifId <= 0) {
                $sendJson(['success' => false, 'error' => 'Invalid notification ID.'], 422);
            }
            $uStmt = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ?');
            $uStmt->execute([$notifId]);
            $unreadCount = (int) $pdo->query('SELECT COUNT(*) FROM notifications WHERE is_read = 0')->fetchColumn();
            $sendJson([
                'success' => true,
                'updated' => $uStmt->rowCount() > 0,
                'unread_count' => $unreadCount,
            ]);
        }

        if ($action === 'mark_all_read_global') {
            if (!$isAdmin) {
                $sendJson(['success' => false, 'error' => 'Forbidden: view_notifications_logs permission required.'], 403);
            }
            $uStmt = $pdo->exec('UPDATE notifications SET is_read = 1, read_at = NOW() WHERE is_read = 0');
            $sendJson([
                'success' => true,
                'marked_count' => (int) $uStmt,
                'unread_count' => 0,
            ]);
        }

        $sendJson(['success' => false, 'error' => 'Unsupported POST action.'], 400);
    }

    $sendJson(['success' => false, 'error' => 'Method not allowed.'], 405);
} catch (Throwable $e) {
    error_log('api/notifications.php error: ' . $e->getMessage());
    $sendJson(['success' => false, 'error' => 'Server error while loading notifications.'], 500);
}
