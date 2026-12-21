<?php
declare(strict_types=1);

/**
 * Centralized Audit, IP Logging & Multi-Channel Notification Dispatch Service.
 */
class AuditService
{
    /** @var array<int, array{full_name: string, email: string}> */
    private static array $userCache = [];

    /**
     * Resolve the real client IP address and normalize IPv6 loopback to 127.0.0.1.
     */
    public static function getClientIp(): string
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
            if ($ip === '::1' || $ip === '0:0:0:0:0:0:0:1') {
                return '127.0.0.1';
            }
            if (stripos($ip, '::ffff:') === 0) {
                $v4 = substr($ip, 7);
                if (filter_var($v4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
                    return $v4 === '127.0.0.1' ? '127.0.0.1' : $v4;
                }
            }
            if (filter_var($ip, FILTER_VALIDATE_IP)) {
                return substr($ip, 0, 45);
            }
        }

        return '0.0.0.0';
    }

    public static function getUserAgent(): ?string
    {
        if (empty($_SERVER['HTTP_USER_AGENT'])) {
            return null;
        }
        return mb_substr((string) $_SERVER['HTTP_USER_AGENT'], 0, 255);
    }

    /**
     * Normalize role to canonical display form for activity_logs:
     * STUDENT, MENTOR, STAFF, ADMIN, SUPER ADMIN, SYSTEM.
     */
    public static function normalizeActivityRole(string $role): string
    {
        $r = strtolower(trim($role));
        return match ($r) {
            'super_admin', 'super admin' => 'SUPER ADMIN',
            'admin', 'sub_admin' => 'ADMIN',
            'sme', 'moderator', 'support', 'staff' => 'STAFF',
            'mentor' => 'MENTOR',
            'system' => 'SYSTEM',
            default => 'STUDENT',
        };
    }

    /**
     * Normalize role to notifications.recipient_role ENUM value.
     */
    public static function normalizeNotificationRole(string $role): string
    {
        $r = strtolower(trim($role));
        return match ($r) {
            'super_admin', 'super admin' => 'super_admin',
            'admin', 'sub_admin' => 'admin',
            'sme', 'moderator', 'support', 'staff' => 'staff',
            'mentor' => 'mentor',
            'system' => 'system',
            default => 'student',
        };
    }

    /**
     * Look up actor name & email for a user ID (cached per-request).
     *
     * @return array{full_name: string, email: string}|null
     */
    private static function resolveUser(PDO $pdo, ?int $userId): ?array
    {
        if ($userId === null || $userId <= 0) {
            return null;
        }
        if (isset(self::$userCache[$userId])) {
            return self::$userCache[$userId];
        }
        try {
            $stmt = $pdo->prepare('SELECT full_name, email FROM users WHERE id = ? LIMIT 1');
            $stmt->execute([$userId]);
            $row = $stmt->fetch(PDO::FETCH_ASSOC);
            if ($row) {
                self::$userCache[$userId] = [
                    'full_name' => (string) ($row['full_name'] ?? ''),
                    'email' => (string) ($row['email'] ?? ''),
                ];
                return self::$userCache[$userId];
            }
        } catch (Throwable $e) {
            error_log('AuditService::resolveUser error: ' . $e->getMessage());
        }
        return null;
    }

    /**
     * Record a user, mentor, staff, admin, or system activity with IP address & user agent.
     *
     * @param int|array|null $actor User ID or ['user_id'=>?int, 'name'=>?string, 'email'=>?string, 'role'=>?string]
     */
    public static function logActivity(
        PDO $pdo,
        int|array|null $actor,
        string $role,
        string $action,
        string $details = '',
        bool $notifyAdmins = false,
        ?string $actionUrl = null
    ): int {
        try {
            if (function_exists('ensureNotificationsSchema')) {
                ensureNotificationsSchema($pdo);
            }

            $userId = null;
            $actorName = null;
            $actorEmail = null;

            if (is_array($actor)) {
                $userId = isset($actor['user_id']) && (int) $actor['user_id'] > 0 ? (int) $actor['user_id'] : null;
                $actorName = !empty($actor['name']) ? mb_substr(trim((string) $actor['name']), 0, 150) : null;
                $actorEmail = !empty($actor['email']) ? mb_substr(trim((string) $actor['email']), 0, 160) : null;
                if (!empty($actor['role'])) {
                    $role = (string) $actor['role'];
                }
            } elseif ($actor !== null && $actor > 0) {
                $userId = $actor;
            }

            if ($userId !== null && ($actorName === null || $actorEmail === null)) {
                $resolved = self::resolveUser($pdo, $userId);
                if ($resolved) {
                    $actorName = $actorName ?? ($resolved['full_name'] !== '' ? $resolved['full_name'] : null);
                    $actorEmail = $actorEmail ?? ($resolved['email'] !== '' ? $resolved['email'] : null);
                }
            }

            $ip = self::getClientIp();
            $ua = self::getUserAgent();
            $normRole = self::normalizeActivityRole($role);
            $cleanAction = mb_substr(trim($action), 0, 100) ?: 'system.event';

            $stmt = $pdo->prepare(
                'INSERT INTO activity_logs (user_id, actor_name, actor_email, role, action, details, ip_address, user_agent)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $userId,
                $actorName,
                $actorEmail,
                $normRole,
                $cleanAction,
                $details !== '' ? $details : null,
                $ip,
                $ua,
            ]);
            $logId = (int) $pdo->lastInsertId();

            if ($notifyAdmins) {
                $isSecurity = str_contains($cleanAction, 'login')
                    || str_contains($cleanAction, 'password')
                    || str_contains($cleanAction, 'security')
                    || str_contains($cleanAction, 'rbac')
                    || str_contains($cleanAction, 'permission');

                self::insertNotificationRow($pdo, [
                    'recipient_user_id' => null,
                    'recipient' => 'ADMIN',
                    'recipient_role' => 'admin',
                    'type' => $isSecurity ? 'security' : 'activity',
                    'channel' => 'in_app',
                    'title' => ucwords(str_replace(['.', '_'], ' ', $cleanAction)),
                    'message' => $details !== '' ? $details : "Action '{$cleanAction}' by {$normRole} from IP {$ip}",
                    'status' => 'sent',
                    'action_url' => $actionUrl ?: 'admin/notifications-logs.php',
                    'actor_user_id' => $userId,
                    'ip_address' => $ip,
                    'user_agent' => $ua,
                ]);
            }

            return $logId;
        } catch (Throwable $e) {
            error_log('AuditService::logActivity failed: ' . $e->getMessage());
            return 0;
        }
    }

    /**
     * Dispatch and log an in_app, email, or sms notification.
     *
     * @param array<string, mixed> $options
     * @return array{notification_id: int, status: string, error: ?string}
     */
    public static function dispatchNotification(PDO $pdo, array $options): array
    {
        if (function_exists('ensureNotificationsSchema')) {
            ensureNotificationsSchema($pdo);
        }

        $channel = strtolower(trim((string) ($options['channel'] ?? 'in_app')));
        if (!in_array($channel, ['in_app', 'email', 'sms', 'popup'], true)) {
            $channel = 'in_app';
        }

        $recipientUserId = isset($options['user_id']) && (int) $options['user_id'] > 0
            ? (int) $options['user_id']
            : (isset($options['recipient_user_id']) && (int) $options['recipient_user_id'] > 0
                ? (int) $options['recipient_user_id']
                : null);

        $recipient = isset($options['recipient']) ? trim((string) $options['recipient']) : '';
        if ($recipient === '' && $recipientUserId !== null) {
            $resolved = self::resolveUser($pdo, $recipientUserId);
            if ($resolved) {
                $recipient = $resolved['email'] ?: $resolved['full_name'];
            }
        }

        $role = self::normalizeNotificationRole((string) ($options['role'] ?? $options['recipient_role'] ?? 'student'));
        $allowedTypes = ['system', 'email', 'sms', 'booking', 'payment', 'dispute', 'security', 'activity'];
        $defaultType = $channel === 'email' ? 'email' : ($channel === 'sms' ? 'sms' : 'system');
        $rawType = (string) ($options['type'] ?? $defaultType);
        $type = in_array($rawType, $allowedTypes, true) ? $rawType : $defaultType;

        $title = mb_substr(trim((string) ($options['title'] ?? 'Notification')), 0, 180);
        $message = trim((string) ($options['message'] ?? ''));
        $actionUrl = !empty($options['action_url']) ? mb_substr(trim((string) $options['action_url']), 0, 255) : null;
        $actorUserId = isset($options['actor_user_id']) && (int) $options['actor_user_id'] > 0
            ? (int) $options['actor_user_id']
            : null;
        $ip = (string) ($options['ip_address'] ?? self::getClientIp());
        $ua = self::getUserAgent();

        $scheduledAt = !empty($options['scheduled_at']) ? (string) $options['scheduled_at'] : null;
        $isFutureSchedule = $scheduledAt !== null && strtotime($scheduledAt) > time();

        $status = (string) ($options['status'] ?? ($isFutureSchedule ? 'queued' : 'sent'));
        if (!in_array($status, ['sent', 'failed', 'queued'], true)) {
            $status = 'sent';
        }
        $errorLog = isset($options['error_log']) && $options['error_log'] !== '' ? (string) $options['error_log'] : null;

        // Actually send if channel is email or sms (unless already_dispatched or scheduled for future)
        $alreadyDispatched = !empty($options['already_dispatched']);
        $htmlBodyForLog = isset($options['html_body']) ? (string) $options['html_body'] : null;
        if ($channel === 'email' && !$alreadyDispatched && !$isFutureSchedule) {
            if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
                $status = 'failed';
                $errorLog = 'Invalid recipient email address.';
            } else {
                try {
                    require_once __DIR__ . '/../services/MailerService.php';
                    $mailer = new \App\Services\MailerService($pdo);
                    $htmlBody = (string) ($options['html_body'] ?? ('<p>' . nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')) . '</p>'));
                    $htmlBodyForLog = $htmlBody;
                    $emailType = (string) ($options['email_type'] ?? 'notification');
                    $res = $mailer->send($recipient, $title, $htmlBody, $message, $emailType, null, false);
                    if (!empty($res['success'])) {
                        $status = 'sent';
                    } else {
                        $status = 'failed';
                        $errorLog = (string) ($res['error'] ?? 'Email dispatch failed.');
                    }
                } catch (Throwable $e) {
                    $status = 'failed';
                    $errorLog = $e->getMessage();
                }
            }
        } elseif ($channel === 'sms' && !$alreadyDispatched && !$isFutureSchedule) {
            require_once __DIR__ . '/SmsGateway.php';
            $smsRes = SmsGateway::send($recipient, $message, $title);
            $status = $smsRes['status'];
            $errorLog = $smsRes['error'];
        }

        $channelStatus = $options['channel_status'] ?? [$channel => $status];
        $notifId = self::insertNotificationRow($pdo, [
            'recipient_user_id' => $recipientUserId,
            'recipient' => $recipient !== '' ? mb_substr($recipient, 0, 180) : strtoupper($role),
            'recipient_role' => $role,
            'type' => $type,
            'channel' => $channel,
            'is_popup' => !empty($options['is_popup']) ? 1 : ($channel === 'popup' ? 1 : 0),
            'popup_type' => $options['popup_type'] ?? null,
            'popup_mode' => $options['popup_mode'] ?? 'until_dismissed',
            'cta_text' => $options['cta_text'] ?? null,
            'cta_url' => $options['cta_url'] ?? null,
            'expires_at' => $options['expires_at'] ?? null,
            'scheduled_at' => $scheduledAt,
            'title' => $title,
            'message' => $message,
            'html_body' => $htmlBodyForLog,
            'status' => $status,
            'action_url' => $actionUrl,
            'channel_status' => is_array($channelStatus) ? json_encode($channelStatus, JSON_UNESCAPED_UNICODE) : (string) $channelStatus,
            'actor_user_id' => $actorUserId,
            'sent_by' => $options['sent_by'] ?? $actorUserId,
            'audience_scope' => $options['audience_scope'] ?? null,
            'ip_address' => $ip,
            'user_agent' => $ua,
            'error_log' => $errorLog,
        ]);

        // Mirror critical dispatches (email, sms, or explicit mirror_activity) into activity_logs
        $shouldMirror = array_key_exists('mirror_activity', $options)
            ? (bool) $options['mirror_activity']
            : in_array($channel, ['email', 'sms'], true);

        if ($shouldMirror) {
            $actAction = $channel . '.' . $status;
            $actDetails = "{$title} -> " . ($recipient !== '' ? $recipient : $role) . ($errorLog ? " ({$errorLog})" : '');
            self::logActivity($pdo, $actorUserId ?? $recipientUserId, $actorUserId ? $role : 'SYSTEM', $actAction, $actDetails, false);
        }

        return [
            'notification_id' => $notifId,
            'status' => $status,
            'error' => $errorLog,
        ];
    }

    /**
     * @param array<string, mixed> $row
     */
    private static function insertNotificationRow(PDO $pdo, array $row): int
    {
        try {
            $stmt = $pdo->prepare(
                'INSERT INTO notifications
                    (recipient_user_id, recipient, recipient_role, type, channel, is_popup, popup_type, popup_mode, cta_text, cta_url, expires_at, scheduled_at, title, message, html_body, status, action_url, channel_status, actor_user_id, sent_by, audience_scope, ip_address, user_agent, error_log)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $stmt->execute([
                $row['recipient_user_id'] ?? null,
                $row['recipient'] ?? null,
                $row['recipient_role'] ?? 'student',
                $row['type'] ?? 'system',
                $row['channel'] ?? 'in_app',
                !empty($row['is_popup']) ? 1 : 0,
                $row['popup_type'] ?? null,
                $row['popup_mode'] ?? 'until_dismissed',
                $row['cta_text'] ?? null,
                $row['cta_url'] ?? null,
                $row['expires_at'] ?? null,
                $row['scheduled_at'] ?? null,
                $row['title'] ?? 'Notification',
                $row['message'] ?? '',
                $row['html_body'] ?? null,
                $row['status'] ?? 'sent',
                $row['action_url'] ?? null,
                $row['channel_status'] ?? null,
                $row['actor_user_id'] ?? null,
                $row['sent_by'] ?? null,
                $row['audience_scope'] ?? null,
                $row['ip_address'] ?? self::getClientIp(),
                $row['user_agent'] ?? self::getUserAgent(),
                $row['error_log'] ?? null,
            ]);
            return (int) $pdo->lastInsertId();
        } catch (Throwable $e) {
            error_log('AuditService::insertNotificationRow failed: ' . $e->getMessage());
            return 0;
        }
    }
}
