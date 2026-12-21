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

if (strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET')) !== 'POST') {
    $sendJson(['success' => false, 'error' => 'Method not allowed.'], 405);
}

try {
    $candidateIds = [];
    foreach (['staff_id', 'student_id', 'user_id'] as $k) {
        if (!empty($_SESSION[$k])) {
            $candidateIds[] = (int) $_SESSION[$k];
        }
    }
    $candidateIds = array_values(array_unique(array_filter($candidateIds, static fn(int $id): bool => $id > 0)));

    $userId = 0;
    if ($candidateIds) {
        $stmt = $pdo->prepare('SELECT id FROM users WHERE id = ? AND status = "active" LIMIT 1');
        foreach ($candidateIds as $cid) {
            $stmt->execute([$cid]);
            $found = (int) $stmt->fetchColumn();
            if ($found > 0) {
                $userId = $found;
                break;
            }
        }
    }

    if ($userId <= 0) {
        $sendJson(['success' => false, 'error' => 'Authentication required.'], 401);
    }

    $raw = file_get_contents('php://input');
    $body = is_string($raw) && trim($raw) !== '' ? json_decode($raw, true) : null;
    if (!is_array($body)) {
        $body = $_POST;
    }

    $submittedCsrf = (string) ($body['csrf_token'] ?? $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    if (!pyqlab_verify_csrf($submittedCsrf)) {
        $sendJson(['success' => false, 'error' => 'Invalid CSRF token.'], 403);
    }

    $notifId = (int) ($body['notification_id'] ?? $body['id'] ?? 0);
    if ($notifId <= 0) {
        $sendJson(['success' => false, 'error' => 'Invalid notification ID.'], 422);
    }

    ensureNotificationsSchema($pdo);

    // Record per-user dismissal
    $ins = $pdo->prepare('INSERT IGNORE INTO notification_dismissals (notification_id, user_id) VALUES (?, ?)');
    $ins->execute([$notifId, $userId]);

    // Also mark as read if directly addressed to this user
    $upd = $pdo->prepare('UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW()) WHERE id = ? AND recipient_user_id = ?');
    $upd->execute([$notifId, $userId]);

    $sendJson(['success' => true]);
} catch (Throwable $e) {
    error_log('api/dismiss-notification.php error: ' . $e->getMessage());
    $sendJson(['success' => false, 'error' => 'Failed to dismiss notification.'], 500);
}
