<?php
declare(strict_types=1);

/**
 * Centralized Notification & Activity Alert Helper for PYQLAB.
 */

if (!function_exists('pyqlabGetClientIp')) {
    function pyqlabGetClientIp(): string
    {
        $candidates = [];
        if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            foreach (explode(',', (string) $_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
                $candidates[] = trim($part);
            }
        }
        if (!empty($_SERVER['HTTP_X_REAL_IP'])) {
            $candidates[] = trim((string) $_SERVER['HTTP_X_REAL_IP']);
        }
        if (!empty($_SERVER['REMOTE_ADDR'])) {
            $candidates[] = trim((string) $_SERVER['REMOTE_ADDR']);
        }
        foreach ($candidates as $ip) {
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return substr($ip, 0, 45);
            }
        }
        return '0.0.0.0';
    }
}

if (!function_exists('pyqlabNormalizeNotifRole')) {
    function pyqlabNormalizeNotifRole(string $role): string
    {
        $r = strtolower(trim($role));
        return match ($r) {
            'super_admin' => 'super_admin',
            'admin', 'sub_admin' => 'admin',
            'sme', 'moderator', 'support', 'staff' => 'staff',
            'mentor' => 'mentor',
            default => 'student',
        };
    }
}

if (!function_exists('ensureNotificationsSchema')) {
    function ensureNotificationsSchema(PDO $pdo): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `notifications` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `recipient_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `recipient_role` ENUM('student','mentor','staff','admin','super_admin') NOT NULL DEFAULT 'student',
                  `type` ENUM('system','email','sms','booking','payment','dispute','security','activity') NOT NULL DEFAULT 'system',
                  `title` VARCHAR(180) NOT NULL,
                  `message` TEXT NOT NULL,
                  `action_url` VARCHAR(255) NULL DEFAULT NULL,
                  `channel_status` LONGTEXT NULL DEFAULT NULL,
                  `actor_user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
                  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
                  `is_read` TINYINT(1) NOT NULL DEFAULT 0,
                  `read_at` DATETIME NULL DEFAULT NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_notif_user_read` (`recipient_user_id`, `is_read`, `created_at`),
                  KEY `idx_notif_role_read` (`recipient_role`, `is_read`, `created_at`),
                  KEY `idx_notif_type` (`type`, `created_at`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );

            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS `activity_logs` (
                  `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                  `user_id` BIGINT UNSIGNED NULL DEFAULT NULL,
                  `role` VARCHAR(40) NOT NULL DEFAULT 'student',
                  `action` VARCHAR(100) NOT NULL,
                  `details` TEXT NULL DEFAULT NULL,
                  `ip_address` VARCHAR(45) NULL DEFAULT NULL,
                  `user_agent` VARCHAR(255) NULL DEFAULT NULL,
                  `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                  PRIMARY KEY (`id`),
                  KEY `idx_act_user_created` (`user_id`, `created_at`),
                  KEY `idx_act_role_created` (`role`, `created_at`),
                  KEY `idx_act_ip` (`ip_address`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable $e) {
            error_log('Notification schema init failed: ' . $e->getMessage());
        }
    }
}

if (!function_exists('createNotification')) {
    /**
     * Insert an in-app notification (with optional Email/SMS channel status JSON).
     */
    function createNotification(PDO $pdo, array $data): int
    {
        try {
            ensureNotificationsSchema($pdo);
            $recipientId = isset($data['recipient_user_id']) && (int) $data['recipient_user_id'] > 0
                ? (int) $data['recipient_user_id']
                : null;
            $recipientRole = pyqlabNormalizeNotifRole((string) ($data['recipient_role'] ?? 'student'));
            $allowedTypes = ['system', 'email', 'sms', 'booking', 'payment', 'dispute', 'security', 'activity'];
            $type = in_array(($data['type'] ?? 'system'), $allowedTypes, true) ? $data['type'] : 'system';
            $title = mb_substr(trim((string) ($data['title'] ?? 'Notification')), 0, 180);
            $message = trim((string) ($data['message'] ?? ''));
            $actionUrl = !empty($data['action_url']) ? mb_substr(trim((string) $data['action_url']), 0, 255) : null;

            $channelStatus = $data['channel_status'] ?? ['in_app' => 'delivered'];
            if (is_array($channelStatus)) {
                $channelStatus = json_encode($channelStatus, JSON_UNESCAPED_UNICODE);
            }

            $actorId = isset($data['actor_user_id']) && (int) $data['actor_user_id'] > 0
                ? (int) $data['actor_user_id']
                : null;
            $ip = (string) ($data['ip_address'] ?? pyqlabGetClientIp());
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null;

            $stmt = $pdo->prepare(
                'INSERT INTO notifications
                    (recipient_user_id, recipient_role, type, title, message, action_url, channel_status, actor_user_id, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $recipientId,
                $recipientRole,
                $type,
                $title,
                $message,
                $actionUrl,
                $channelStatus,
                $actorId,
                $ip,
                $ua,
            ]);
            return (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('createNotification failed: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('logActivity')) {
    /**
     * Record user/staff/mentor activity with real IP address and optionally alert admins.
     */
    function logActivity(
        PDO $pdo,
        ?int $userId,
        string $role,
        string $action,
        string $details = '',
        bool $notifyAdmins = false,
        ?string $actionUrl = null
    ): int {
        try {
            ensureNotificationsSchema($pdo);
            $ip = pyqlabGetClientIp();
            $ua = isset($_SERVER['HTTP_USER_AGENT']) ? mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255) : null;
            $cleanRole = mb_substr(strtolower(trim($role)) ?: 'student', 0, 40);
            $cleanAction = mb_substr(trim($action), 0, 100);

            $stmt = $pdo->prepare(
                'INSERT INTO activity_logs (user_id, role, action, details, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([$userId, $cleanRole, $cleanAction, $details !== '' ? $details : null, $ip, $ua]);
            $logId = (int) $pdo->lastInsertId();

            if ($notifyAdmins) {
                createNotification($pdo, [
                    'recipient_role' => 'admin',
                    'type' => str_contains($cleanAction, 'login') || str_contains($cleanAction, 'security') ? 'security' : 'activity',
                    'title' => ucwords(str_replace(['.', '_'], ' ', $cleanAction)),
                    'message' => $details !== '' ? $details : "Action '{$cleanAction}' by {$cleanRole} from IP {$ip}",
                    'action_url' => $actionUrl ?: 'admin/notifications-logs.php',
                    'actor_user_id' => $userId,
                    'ip_address' => $ip,
                ]);
            }
            return $logId;
        } catch (Throwable $e) {
            error_log('logActivity failed: ' . $e->getMessage());
            return 0;
        }
    }
}

if (!function_exists('getUnreadNotifications')) {
    function getUnreadNotifications(PDO $pdo, int $userId, string $role, int $limit = 15, string $filter = 'all'): array
    {
        ensureNotificationsSchema($pdo);
        $normRole = pyqlabNormalizeNotifRole($role);
        $limit = max(1, min(50, $limit));

        if (in_array($normRole, ['super_admin', 'admin'], true)) {
            $scopeSql = '(n.recipient_user_id = ? OR (n.recipient_user_id IS NULL AND n.recipient_role IN ("super_admin", "admin", "staff")))';
            $scopeParams = [$userId];
        } else {
            $scopeSql = '(n.recipient_user_id = ? OR (n.recipient_user_id IS NULL AND n.recipient_role = ?))';
            $scopeParams = [$userId, $normRole];
        }

        $cntStmt = $pdo->prepare("SELECT COUNT(*) FROM notifications n WHERE {$scopeSql} AND n.is_read = 0");
        $cntStmt->execute($scopeParams);
        $unreadCount = (int) $cntStmt->fetchColumn();

        $filterSql = '';
        if ($filter === 'unread') {
            $filterSql = ' AND n.is_read = 0';
        } elseif ($filter === 'email_sms') {
            $filterSql = ' AND n.type IN ("email", "sms")';
        }

        $sql = "SELECT n.*, u.full_name AS actor_name, r.name AS actor_role_name, r.slug AS actor_role_slug
                FROM notifications n
                LEFT JOIN users u ON u.id = n.actor_user_id
                LEFT JOIN roles r ON r.id = u.role_id
                WHERE {$scopeSql} {$filterSql}
                ORDER BY n.is_read ASC, n.id DESC
                LIMIT {$limit}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($scopeParams);
        $items = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($items as &$it) {
            $it['channel_status_parsed'] = json_decode((string) ($it['channel_status'] ?? '{}'), true) ?: ['in_app' => 'delivered'];
        }

        return [
            'unread_count' => $unreadCount,
            'items' => $items,
        ];
    }
}

if (!function_exists('markNotificationRead')) {
    function markNotificationRead(PDO $pdo, int $id, int $userId, string $role): bool
    {
        if ($id <= 0) {
            return false;
        }
        ensureNotificationsSchema($pdo);
        $normRole = pyqlabNormalizeNotifRole($role);
        if (in_array($normRole, ['super_admin', 'admin'], true)) {
            $stmt = $pdo->prepare(
                'UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW())
                 WHERE id = ? AND (recipient_user_id = ? OR (recipient_user_id IS NULL AND recipient_role IN ("super_admin", "admin", "staff")))'
            );
            $stmt->execute([$id, $userId]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE notifications SET is_read = 1, read_at = COALESCE(read_at, NOW())
                 WHERE id = ? AND (recipient_user_id = ? OR (recipient_user_id IS NULL AND recipient_role = ?))'
            );
            $stmt->execute([$id, $userId, $normRole]);
        }
        return $stmt->rowCount() > 0;
    }
}

if (!function_exists('markAllNotificationsRead')) {
    function markAllNotificationsRead(PDO $pdo, int $userId, string $role): int
    {
        ensureNotificationsSchema($pdo);
        $normRole = pyqlabNormalizeNotifRole($role);
        if (in_array($normRole, ['super_admin', 'admin'], true)) {
            $stmt = $pdo->prepare(
                'UPDATE notifications SET is_read = 1, read_at = NOW()
                 WHERE is_read = 0 AND (recipient_user_id = ? OR (recipient_user_id IS NULL AND recipient_role IN ("super_admin", "admin", "staff")))'
            );
            $stmt->execute([$userId]);
        } else {
            $stmt = $pdo->prepare(
                'UPDATE notifications SET is_read = 1, read_at = NOW()
                 WHERE is_read = 0 AND (recipient_user_id = ? OR (recipient_user_id IS NULL AND recipient_role = ?))'
            );
            $stmt->execute([$userId, $normRole]);
        }
        return $stmt->rowCount();
    }
}
