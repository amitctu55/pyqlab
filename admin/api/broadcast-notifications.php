<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

require_once __DIR__ . '/../../includes/auth_guard.php';
require_once __DIR__ . '/../../includes/notification_helper.php';
require_once __DIR__ . '/../../includes/AuditService.php';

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
$canSend = in_array($roleSlug, ['super_admin', 'admin'], true) || hasAdminPerm($sessionUser, 'send_notifications');
if (!$canSend) {
    $sendJson(['success' => false, 'error' => 'Forbidden: send_notifications permission required.'], 403);
}

ensureNotificationsSchema($pdo);
$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));

try {
    if ($method === 'GET') {
        $action = trim((string) ($_GET['action'] ?? ''));
        if ($action === 'search_users') {
            $q = trim((string) ($_GET['q'] ?? ''));
            $params = [];
            $where = "u.status = 'active'";
            if ($q !== '') {
                $like = '%' . $q . '%';
                $where .= ' AND (u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
                array_push($params, $like, $like, $like);
            }
            $stmt = $pdo->prepare(
                "SELECT u.id, u.full_name, u.email, u.phone, r.slug AS role_slug, r.name AS role_name
                 FROM users u
                 JOIN roles r ON r.id = u.role_id
                 WHERE {$where}
                 ORDER BY u.id DESC
                 LIMIT 25"
            );
            $stmt->execute($params);
            $sendJson(['success' => true, 'users' => $stmt->fetchAll(PDO::FETCH_ASSOC) ?: []]);
        }

        $sendJson(['success' => false, 'error' => 'Unsupported GET action.'], 400);
    }

    if ($method !== 'POST') {
        $sendJson(['success' => false, 'error' => 'Method not allowed.'], 405);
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

    $audienceType = strtolower(trim((string) ($body['audience_type'] ?? 'all')));
    if (!in_array($audienceType, ['all', 'role', 'users'], true)) {
        $sendJson(['success' => false, 'error' => 'Invalid target audience.'], 422);
    }

    $targetRole = strtolower(trim((string) ($body['target_role'] ?? 'student')));
    if (!in_array($targetRole, ['student', 'mentor', 'staff', 'admin'], true)) {
        $targetRole = 'student';
    }

    $userIds = [];
    if ($audienceType === 'users') {
        $rawIds = $body['user_ids'] ?? [];
        if (is_string($rawIds)) {
            $rawIds = explode(',', $rawIds);
        }
        if (is_array($rawIds)) {
            foreach ($rawIds as $uid) {
                $idInt = (int) $uid;
                if ($idInt > 0) {
                    $userIds[$idInt] = $idInt;
                }
            }
        }
        $userIds = array_values($userIds);
        if (!$userIds) {
            $sendJson(['success' => false, 'error' => 'Please select at least one recipient user.'], 422);
        }
    }

    $rawChannels = $body['channels'] ?? [];
    if (!is_array($rawChannels)) {
        $rawChannels = [$rawChannels];
    }
    $channels = [];
    foreach ($rawChannels as $ch) {
        $c = strtolower(trim((string) $ch));
        if (in_array($c, ['in_app', 'popup', 'email', 'sms'], true)) {
            $channels[$c] = $c;
        }
    }
    $channels = array_values($channels);
    if (!$channels) {
        $sendJson(['success' => false, 'error' => 'Please select at least one delivery channel.'], 422);
    }

    $title = trim((string) ($body['title'] ?? ''));
    $message = trim((string) ($body['message'] ?? ''));
    if ($title === '' || $message === '') {
        $sendJson(['success' => false, 'error' => 'Title / Subject and Message Body are required.'], 422);
    }
    $title = mb_substr($title, 0, 180);

    $hasInApp = in_array('in_app', $channels, true);
    $hasPopup = in_array('popup', $channels, true);
    $hasEmail = in_array('email', $channels, true);
    $hasSms = in_array('sms', $channels, true);

    $popupType = strtolower(trim((string) ($body['popup_type'] ?? 'info')));
    if (!in_array($popupType, ['info', 'success', 'warning', 'urgent'], true)) {
        $popupType = 'info';
    }
    $popupMode = ($body['popup_mode'] ?? 'until_dismissed') === 'show_once' ? 'show_once' : 'until_dismissed';
    $ctaText = trim((string) ($body['cta_text'] ?? ''));
    $ctaUrl = trim((string) ($body['cta_url'] ?? ''));
    if ($ctaUrl !== '' && !preg_match('#^(https?://|/|[a-z0-9_\-./?=&]+$)#i', $ctaUrl)) {
        $ctaUrl = '';
    }

    $parseDt = static function (?string $val): ?string {
        $v = trim((string) $val);
        if ($v === '') {
            return null;
        }
        $ts = strtotime($v);
        return $ts !== false ? date('Y-m-d H:i:s', $ts) : null;
    };

    $expiresAt = $parseDt($body['expires_at'] ?? null);
    $scheduleMode = ($body['schedule_mode'] ?? 'now') === 'later' ? 'later' : 'now';
    $scheduledAt = $scheduleMode === 'later' ? $parseDt($body['scheduled_at'] ?? null) : null;
    if ($scheduleMode === 'later' && $scheduledAt === null) {
        $sendJson(['success' => false, 'error' => 'Please provide a valid schedule date and time.'], 422);
    }

    $adminId = (int) $sessionUser['id'];
    $sentCount = 0;
    $failedCount = 0;
    $queuedCount = 0;

    // 1. In-App & Web Popup dispatch
    if ($hasInApp || $hasPopup) {
        $primaryChannel = $hasInApp ? 'in_app' : 'popup';
        $basePopupOpts = [
            'channel'        => $primaryChannel,
            'type'           => $hasPopup && $popupType === 'urgent' ? 'security' : 'system',
            'is_popup'       => $hasPopup ? 1 : 0,
            'popup_type'     => $hasPopup ? $popupType : null,
            'popup_mode'     => $popupMode,
            'cta_text'       => $ctaText !== '' ? mb_substr($ctaText, 0, 80) : null,
            'cta_url'        => $ctaUrl !== '' ? mb_substr($ctaUrl, 0, 255) : null,
            'expires_at'     => $expiresAt,
            'scheduled_at'   => $scheduledAt,
            'title'          => $title,
            'message'        => $message,
            'action_url'     => $ctaUrl !== '' ? mb_substr($ctaUrl, 0, 255) : null,
            'actor_user_id'  => $adminId,
            'sent_by'        => $adminId,
            'audience_scope' => $audienceType,
            'mirror_activity'=> false,
        ];

        if ($audienceType === 'all') {
            foreach (['student', 'mentor', 'staff', 'admin'] as $rTarget) {
                $res = AuditService::dispatchNotification($pdo, array_merge($basePopupOpts, [
                    'recipient_user_id' => null,
                    'recipient'         => 'ALL ' . strtoupper($rTarget) . 'S',
                    'role'              => $rTarget,
                ]));
                if ($res['notification_id'] > 0) {
                    $res['status'] === 'queued' ? $queuedCount++ : $sentCount++;
                } else {
                    $failedCount++;
                }
            }
        } elseif ($audienceType === 'role') {
            $res = AuditService::dispatchNotification($pdo, array_merge($basePopupOpts, [
                'recipient_user_id' => null,
                'recipient'         => 'ROLE: ' . strtoupper($targetRole),
                'role'              => $targetRole,
            ]));
            if ($res['notification_id'] > 0) {
                $res['status'] === 'queued' ? $queuedCount++ : $sentCount++;
            } else {
                $failedCount++;
            }
        } else {
            $ph = implode(',', array_fill(0, count($userIds), '?'));
            $uStmt = $pdo->prepare(
                "SELECT u.id, u.full_name, u.email, r.slug AS role_slug
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.id IN ({$ph}) AND u.status = 'active'"
            );
            $uStmt->execute($userIds);
            foreach ($uStmt->fetchAll(PDO::FETCH_ASSOC) as $uRow) {
                $res = AuditService::dispatchNotification($pdo, array_merge($basePopupOpts, [
                    'recipient_user_id' => (int) $uRow['id'],
                    'recipient'         => (string) ($uRow['email'] ?: $uRow['full_name']),
                    'role'              => (string) $uRow['role_slug'],
                ]));
                if ($res['notification_id'] > 0) {
                    $res['status'] === 'queued' ? $queuedCount++ : $sentCount++;
                } else {
                    $failedCount++;
                }
            }
        }
    }

    // 2. Email & SMS per-recipient dispatch (batched)
    if ($hasEmail || $hasSms) {
        if (function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $where = ["u.status = 'active'"];
        $params = [];
        if ($audienceType === 'role') {
            if ($targetRole === 'staff') {
                $where[] = "r.slug IN ('sme', 'moderator', 'support', 'staff')";
            } elseif ($targetRole === 'admin') {
                $where[] = "r.slug IN ('admin', 'sub_admin', 'super_admin')";
            } else {
                $where[] = 'r.slug = ?';
                $params[] = $targetRole;
            }
        } elseif ($audienceType === 'users') {
            $ph = implode(',', array_fill(0, count($userIds), '?'));
            $where[] = "u.id IN ({$ph})";
            $params = $userIds;
        }

        $whereSql = implode(' AND ', $where);
        $uStmt = $pdo->prepare(
            "SELECT u.id, u.full_name, u.email, u.phone, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE {$whereSql}
             ORDER BY u.id ASC"
        );
        $uStmt->execute($params);
        $recipients = $uStmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

        $ctaHtml = ($ctaText !== '' && $ctaUrl !== '')
            ? '<p style="margin-top:16px;"><a href="' . htmlspecialchars($ctaUrl, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:10px 18px;background:#0F766E;color:#ffffff;text-decoration:none;border-radius:8px;font-weight:bold;">' . htmlspecialchars($ctaText, ENT_QUOTES, 'UTF-8') . '</a></p>'
            : '';
        $htmlBody = '<div style="font-family:Arial,sans-serif;line-height:1.5;color:#0F172A;">'
            . '<h2 style="margin:0 0 12px;color:#0F766E;">' . htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . '</h2>'
            . '<div>' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '</div>'
            . $ctaHtml
            . '</div>';

        foreach ($recipients as $idx => $rec) {
            if ($hasEmail) {
                $eRes = AuditService::dispatchNotification($pdo, [
                    'recipient_user_id' => (int) $rec['id'],
                    'recipient'         => (string) ($rec['email'] ?? ''),
                    'role'              => (string) $rec['role_slug'],
                    'channel'           => 'email',
                    'type'              => 'email',
                    'title'             => $title,
                    'message'           => $message,
                    'html_body'         => $htmlBody,
                    'scheduled_at'      => $scheduledAt,
                    'actor_user_id'     => $adminId,
                    'sent_by'           => $adminId,
                    'audience_scope'    => $audienceType,
                    'mirror_activity'   => false,
                ]);
                if ($eRes['status'] === 'sent') {
                    $sentCount++;
                } elseif ($eRes['status'] === 'queued') {
                    $queuedCount++;
                } else {
                    $failedCount++;
                }
            }

            if ($hasSms) {
                $sRes = AuditService::dispatchNotification($pdo, [
                    'recipient_user_id' => (int) $rec['id'],
                    'recipient'         => (string) ($rec['phone'] ?? ''),
                    'role'              => (string) $rec['role_slug'],
                    'channel'           => 'sms',
                    'type'              => 'sms',
                    'title'             => $title,
                    'message'           => $message,
                    'scheduled_at'      => $scheduledAt,
                    'actor_user_id'     => $adminId,
                    'sent_by'           => $adminId,
                    'audience_scope'    => $audienceType,
                    'mirror_activity'   => false,
                ]);
                if ($sRes['status'] === 'sent') {
                    $sentCount++;
                } elseif ($sRes['status'] === 'queued') {
                    $queuedCount++;
                } else {
                    $failedCount++;
                }
            }

            // Basic rate-limiting pause every 25 external dispatches
            if (($idx + 1) % 25 === 0) {
                usleep(25000);
            }
        }
    }

    $audienceDesc = $audienceType === 'all'
        ? 'All Users'
        : ($audienceType === 'role' ? ('Role: ' . strtoupper($targetRole)) : ('Users: ' . count($userIds)));

    AuditService::logActivity(
        $pdo,
        $adminId,
        $roleSlug,
        'notification.broadcast',
        "Broadcast '{$title}' | {$audienceDesc} | Channels: " . implode(',', $channels) . " | Sent: {$sentCount}, Queued: {$queuedCount}, Failed: {$failedCount}"
    );

    $sendJson([
        'success' => true,
        'sent'    => $sentCount,
        'queued'  => $queuedCount,
        'failed'  => $failedCount,
        'message' => "Broadcast completed — Sent: {$sentCount}" . ($queuedCount > 0 ? ", Queued: {$queuedCount}" : '') . ", Failed: {$failedCount}",
    ]);
} catch (Throwable $e) {
    error_log('broadcast-notifications.php error: ' . $e->getMessage());
    $sendJson(['success' => false, 'error' => 'Server error while dispatching broadcast.'], 500);
}
