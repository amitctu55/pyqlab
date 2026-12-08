<?php
declare(strict_types=1);

/**
 * Unified Access Control Middleware / Helper for PYQLAB.
 * Rules:
 *  1. Active PYQLAB Pass (pass / pass_plan) unlocks ALL courses & 2011-2026 papers.
 *  2. Individual Course purchase unlocks that specific course's 2011-2026 papers.
 *  3. 1st Test (2026 paper) of every sub-course is FREE for everyone.
 */

function getActiveUserPass(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT id, item_name, valid_until, status
         FROM user_subscriptions
         WHERE student_id = ?
           AND item_type IN ("pass_plan", "pass")
           AND status = "active"
           AND (valid_until IS NULL OR valid_until > NOW())
         ORDER BY valid_until DESC
         LIMIT 1'
    );
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    if ($row) {
        return $row;
    }

    $stmt2 = $pdo->prepare(
        'SELECT s.id, COALESCE(p.name, "PYQLAB Pass") AS item_name, s.expires_at AS valid_until, s.status
         FROM subscriptions s
         LEFT JOIN pass_plans p ON p.id = s.plan_id
         WHERE s.user_id = ?
           AND s.status = "active"
           AND (s.expires_at IS NULL OR s.expires_at > NOW())
         ORDER BY s.expires_at DESC
         LIMIT 1'
    );
    $stmt2->execute([$userId]);
    return $stmt2->fetch() ?: null;
}

function hasAccess(PDO $pdo, int $userId, int $courseId, string $legacyKey = ''): bool
{
    if ($userId <= 0) {
        return false;
    }

    if (getActiveUserPass($pdo, $userId) !== null) {
        return true;
    }

    $stmt = $pdo->prepare(
        'SELECT id FROM user_subscriptions
         WHERE student_id = ?
           AND item_type IN ("sub_course", "course")
           AND status = "active"
           AND (valid_until IS NULL OR valid_until > NOW())
           AND (item_id = ? OR (? <> "" AND item_id = ?))
         LIMIT 1'
    );
    $stmt->execute([$userId, (string) $courseId, $legacyKey, $legacyKey]);
    return (bool) $stmt->fetchColumn();
}

function canAccessPaperYear(PDO $pdo, ?int $userId, int $courseId, int $year, string $legacyKey = ''): bool
{
    if ($year === 2026) {
        return true; // 1st Test Free rule
    }
    return $userId && $userId > 0 ? hasAccess($pdo, $userId, $courseId, $legacyKey) : false;
}
