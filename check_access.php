<?php
declare(strict_types=1);

/**
 * Unified Access Control Middleware / Helper for PYQLAB.
 * Rules:
 *  1. Active PYQLAB Pass (pass / pass_plan) unlocks ALL courses & published papers.
 *  2. Course/exam-specific active subscription or paid order unlocks that exam/course's papers.
 *  3. Users without an active pass only see & access papers covered by their paid purchases/subscriptions.
 */

function normalizeExamCode(string $code): string
{
    return str_replace('_', ' ', strtoupper(trim($code)));
}

function getActiveUserPass(PDO $pdo, int $userId): ?array
{
    if ($userId <= 0 || !ENABLE_PASS_PLANS) {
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
         LEFT JOIN plans p ON p.id = s.plan_id
         WHERE s.user_id = ?
           AND s.status = "active"
           AND (s.expires_at IS NULL OR s.expires_at > NOW())
         ORDER BY s.expires_at DESC
         LIMIT 1'
    );
    $stmt2->execute([$userId]);
    return $stmt2->fetch() ?: null;
}

function getUserAccessProfile(PDO $pdo, int $userId): array
{
    $profile = [
        'has_all_pass' => false,
        'active_pass' => null,
        'unlocked_exams' => [],
        'unlocked_course_ids' => [],
    ];

    if ($userId <= 0) {
        return $profile;
    }

    $activePass = getActiveUserPass($pdo, $userId);
    if ($activePass !== null) {
        $profile['has_all_pass'] = true;
        $profile['active_pass'] = $activePass;
        return $profile;
    }

    // 1. Active course/exam-specific subscriptions from user_subscriptions
    $subStmt = $pdo->prepare(
        'SELECT item_type, item_id
         FROM user_subscriptions
         WHERE student_id = ?
           AND item_type IN ("sub_course", "course")
           AND status = "active"
           AND (valid_until IS NULL OR valid_until > NOW())'
    );
    $subStmt->execute([$userId]);
    $subRows = $subStmt->fetchAll();

    $numericCourseIds = [];
    foreach ($subRows as $sr) {
        $rawItemId = trim((string) ($sr['item_id'] ?? ''));
        if ($rawItemId === '') {
            continue;
        }
        if (ctype_digit($rawItemId)) {
            $cid = (int) $rawItemId;
            $numericCourseIds[$cid] = true;
            $profile['unlocked_course_ids'][$cid] = true;
        } elseif (str_contains($rawItemId, '::')) {
            [$examPart] = explode('::', $rawItemId, 2);
            $norm = normalizeExamCode($examPart);
            if ($norm !== '') {
                $profile['unlocked_exams'][$norm] = true;
            }
        }
    }

    // 2. Paid course purchases from orders + order_items
    $ordStmt = $pdo->prepare(
        'SELECT oi.item_type, oi.item_id
         FROM orders o
         JOIN order_items oi ON oi.order_id = o.id
         WHERE o.user_id = ? AND o.status = "paid" AND oi.item_type = "course"'
    );
    $ordStmt->execute([$userId]);
    foreach ($ordStmt->fetchAll() as $or) {
        $cid = (int) ($or['item_id'] ?? 0);
        if ($cid > 0) {
            $numericCourseIds[$cid] = true;
            $profile['unlocked_course_ids'][$cid] = true;
        }
    }

    // 3. Direct course unlocks in user_courses
    try {
        $ucStmt = $pdo->prepare(
            'SELECT course_id FROM user_courses WHERE user_id = ? AND status = "active"'
        );
        $ucStmt->execute([$userId]);
        foreach ($ucStmt->fetchAll() as $uc) {
            $cid = (int) ($uc['course_id'] ?? 0);
            if ($cid > 0) {
                $numericCourseIds[$cid] = true;
                $profile['unlocked_course_ids'][$cid] = true;
            }
        }
    } catch (Throwable) {
        // Ignore if user_courses table is absent
    }

    // 4. Legacy payment_orders table (status = success)
    try {
        $poStmt = $pdo->prepare(
            'SELECT item_type, item_id
             FROM payment_orders
             WHERE (user_id = ? OR student_id = ?) AND status = "success" AND item_type = "sub_course"'
        );
        $poStmt->execute([$userId, $userId]);
        foreach ($poStmt->fetchAll() as $po) {
            $rawItemId = trim((string) ($po['item_id'] ?? ''));
            if (ctype_digit($rawItemId)) {
                $cid = (int) $rawItemId;
                $numericCourseIds[$cid] = true;
                $profile['unlocked_course_ids'][$cid] = true;
            } elseif (str_contains($rawItemId, '::')) {
                [$examPart] = explode('::', $rawItemId, 2);
                $norm = normalizeExamCode($examPart);
                if ($norm !== '') {
                    $profile['unlocked_exams'][$norm] = true;
                }
            }
        }
    } catch (Throwable) {
        // Ignore if payment_orders table is absent
    }

    // Resolve numeric course IDs to exam categories
    if (!empty($numericCourseIds)) {
        $ids = array_keys($numericCourseIds);
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $cStmt = $pdo->prepare("SELECT id, exam_category FROM courses WHERE id IN ({$placeholders})");
        $cStmt->execute($ids);
        foreach ($cStmt->fetchAll() as $cr) {
            $norm = normalizeExamCode((string) ($cr['exam_category'] ?? ''));
            if ($norm !== '') {
                $profile['unlocked_exams'][$norm] = true;
            }
        }
    }

    return $profile;
}

function canUserAccessPaper(PDO $pdo, int $userId, int $paperId = 0, int $testId = 0, string $roleSlug = 'student'): array
{
    if ($userId <= 0) {
        return ['allowed' => false, 'reason' => 'Please log in to access this test paper.'];
    }

    if ($roleSlug !== '' && $roleSlug !== 'student') {
        return ['allowed' => true, 'reason' => 'Staff access granted.'];
    }

    $examCode = '';
    if ($paperId > 0) {
        $pStmt = $pdo->prepare(
            'SELECT ep.id, ep.status, e.code AS exam_code
             FROM exam_papers ep
             JOIN exams e ON e.id = ep.exam_id
             WHERE ep.id = ? LIMIT 1'
        );
        $pStmt->execute([$paperId]);
        $paper = $pStmt->fetch();
        if (!$paper || $paper['status'] !== 'published') {
            return ['allowed' => false, 'reason' => 'Test paper not found or not published.'];
        }
        $examCode = (string) $paper['exam_code'];
    } elseif ($testId > 0) {
        $tStmt = $pdo->prepare(
            'SELECT t.id, t.status, e.code AS exam_code
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             WHERE t.id = ? LIMIT 1'
        );
        $tStmt->execute([$testId]);
        $test = $tStmt->fetch();
        if (!$test || $test['status'] !== 'published') {
            return ['allowed' => false, 'reason' => 'Test not found or not published.'];
        }
        $examCode = (string) $test['exam_code'];
    } else {
        return ['allowed' => false, 'reason' => 'Invalid test paper specified.'];
    }

    $profile = getUserAccessProfile($pdo, $userId);
    if ($profile['has_all_pass']) {
        return ['allowed' => true, 'reason' => 'Unlocked via active PYQLAB Pass.'];
    }

    $normExam = normalizeExamCode($examCode);
    if ($normExam !== '' && !empty($profile['unlocked_exams'][$normExam])) {
        return ['allowed' => true, 'reason' => 'Unlocked via course subscription or purchase.'];
    }

    return [
        'allowed' => false,
        'reason' => 'You have not purchased or subscribed to this test paper. Please unlock a course or PYQLAB Pass first.',
    ];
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
