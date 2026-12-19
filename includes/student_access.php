<?php
declare(strict_types=1);

/**
 * Centralized Student Test & Subscription Access Helper for PYQLAB.
 * Supports tests, year_wise_papers (ywp_id), and exam_papers (paper_id),
 * checks active Pass Plans, Sub-Exam / Course purchases, and auto-heals
 * missing user_subscriptions rows from verified payment_orders / orders.
 */

if (!function_exists('normExamCode')) {
    function normExamCode(string $code): string
    {
        return str_replace('_', ' ', strtoupper(trim($code)));
    }
}

if (!function_exists('countSubExamPublishedPapers')) {
    /**
     * Count live published year-wise papers for a sub-exam (by sub_exam_id or exam+sub_exam codes).
     */
    function countSubExamPublishedPapers(PDO $pdo, int $subExamId = 0, string $examCategory = '', string $subCourseName = ''): int
    {
        try {
            if ($subExamId > 0) {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(*) FROM year_wise_papers
                     WHERE sub_exam_id = ? AND status = "published" AND is_live = 1'
                );
                $stmt->execute([$subExamId]);
                return (int) $stmt->fetchColumn();
            }
            if ($examCategory !== '' && $subCourseName !== '') {
                $stmt = $pdo->prepare(
                    'SELECT COUNT(ywp.id)
                     FROM year_wise_papers ywp
                     JOIN sub_exams se ON se.id = ywp.sub_exam_id
                     JOIN exam_categories ec ON ec.id = se.exam_category_id
                     WHERE REPLACE(UPPER(ec.exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")
                       AND REPLACE(UPPER(se.sub_exam_code), "_", " ") = REPLACE(UPPER(?), "_", " ")
                       AND ywp.status = "published"
                       AND ywp.is_live = 1'
                );
                $stmt->execute([$examCategory, $subCourseName]);
                return (int) $stmt->fetchColumn();
            }
        } catch (Throwable) {}
        return 0;
    }
}

function healMissingSubscriptions(PDO $pdo, int $studentId): void
{
    if ($studentId <= 0) {
        return;
    }

    // 1. Heal from `orders` (paid / completed / approved / success) + `order_items`
    try {
        $ordStmt = $pdo->prepare(
            'SELECT o.id AS order_id, oi.item_type, oi.item_id, oi.item_title
             FROM orders o
             JOIN order_items oi ON oi.order_id = o.id
             WHERE o.user_id = ?
               AND (
                 o.status IN ("paid", "completed", "approved", "success")
                 OR o.payment_status IN ("paid", "completed", "approved", "success")
               )'
        );
        $ordStmt->execute([$studentId]);
        $chkSub = $pdo->prepare(
            'SELECT id FROM user_subscriptions WHERE student_id = ? AND order_id = ? AND item_id = ? LIMIT 1'
        );
        $insSub = $pdo->prepare(
            'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 365 DAY), "active")'
        );
        foreach ($ordStmt->fetchAll() as $row) {
            $subType = $row['item_type'] === 'pass' ? 'pass_plan' : 'sub_course';
            $chkSub->execute([$studentId, (int) $row['order_id'], (string) $row['item_id']]);
            if (!$chkSub->fetchColumn()) {
                $insSub->execute([$studentId, (int) $row['order_id'], $subType, (string) $row['item_id'], (string) $row['item_title']]);
            }
        }
    } catch (Throwable) {}

    // 1b. Heal from `user_courses` (active course enrollments missing from `user_subscriptions`)
    try {
        $ucStmt = $pdo->prepare(
            'SELECT uc.course_id, COALESCE(uc.order_id, 0) AS order_id, COALESCE(c.title, CONCAT("Course #", uc.course_id)) AS item_title
             FROM user_courses uc
             LEFT JOIN courses c ON c.id = uc.course_id
             WHERE uc.user_id = ? AND uc.status = "active"'
        );
        $ucStmt->execute([$studentId]);
        $chkUc = $pdo->prepare(
            'SELECT id FROM user_subscriptions WHERE student_id = ? AND item_type = "sub_course" AND item_id = ? AND status = "active" LIMIT 1'
        );
        $insUc = $pdo->prepare(
            'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
             VALUES (?, ?, "sub_course", ?, ?, DATE_ADD(NOW(), INTERVAL 365 DAY), "active")'
        );
        foreach ($ucStmt->fetchAll() as $uc) {
            $cidStr = (string) (int) $uc['course_id'];
            if ($cidStr === '0') {
                continue;
            }
            $chkUc->execute([$studentId, $cidStr]);
            if (!$chkUc->fetchColumn()) {
                $insUc->execute([$studentId, (int) $uc['order_id'], $cidStr, (string) $uc['item_title']]);
            }
        }
    } catch (Throwable) {}

    // 2. Heal from legacy `payment_orders` (status = success)
    try {
        $poStmt = $pdo->prepare(
            'SELECT id, item_type, item_id, item_title
             FROM payment_orders
             WHERE (user_id = ? OR student_id = ?) AND status = "success"'
        );
        $poStmt->execute([$studentId, $studentId]);
        $chkPo = $pdo->prepare(
            'SELECT id FROM user_subscriptions WHERE student_id = ? AND item_id = ? AND status = "active" LIMIT 1'
        );
        $insPo = $pdo->prepare(
            'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
             VALUES (?, ?, ?, ?, ?, DATE_ADD(NOW(), INTERVAL 365 DAY), "active")'
        );
        foreach ($poStmt->fetchAll() as $po) {
            $subType = $po['item_type'] === 'pass' ? 'pass_plan' : 'sub_course';
            $chkPo->execute([$studentId, (string) $po['item_id']]);
            if (!$chkPo->fetchColumn()) {
                $insPo->execute([$studentId, (int) $po['id'], $subType, (string) $po['item_id'], (string) $po['item_title']]);
            }
        }
    } catch (Throwable) {}
}

function getStudentActiveSubscriptions(PDO $pdo, int $studentId): array
{
    if ($studentId <= 0) {
        return [];
    }

    healMissingSubscriptions($pdo, $studentId);

    $rows = [];
    try {
        $stmt = $pdo->prepare(
            'SELECT id, order_id, item_type, item_id, item_name, valid_until, status
             FROM user_subscriptions
             WHERE student_id = ?
               AND status = "active"
               AND (valid_until IS NULL OR valid_until >= NOW())
             ORDER BY id DESC'
        );
        $stmt->execute([$studentId]);
        $rows = $stmt->fetchAll();
    } catch (Throwable) {}

    // Also include active `subscriptions` rows if not already represented
    try {
        $s2 = $pdo->prepare(
            'SELECT s.id, 0 AS order_id, "pass_plan" AS item_type, CAST(s.plan_id AS CHAR) AS item_id,
                    COALESCE(p.name, "PYQLAB Pass") AS item_name, s.expires_at AS valid_until, s.status
             FROM subscriptions s
             LEFT JOIN plans p ON p.id = s.plan_id
             WHERE s.user_id = ? AND s.status = "active" AND (s.expires_at IS NULL OR s.expires_at >= NOW())
             ORDER BY s.id DESC'
        );
        $s2->execute([$studentId]);
        foreach ($s2->fetchAll() as $r) {
            $rows[] = $r;
        }
    } catch (Throwable) {}

    $deduped = [];
    $seenKeys = [];
    foreach ($rows as $r) {
        $typeKey = strtolower(trim((string) ($r['item_type'] ?? '')));
        if (in_array($typeKey, ['pass_plan', 'pass'], true)) {
            $typeKey = 'pass';
        } elseif (in_array($typeKey, ['sub_course', 'course', 'sub_exam'], true)) {
            $typeKey = 'course';
        }
        $idKey = strtolower(trim((string) ($r['item_id'] ?? '')));
        $nameKey = strtolower(trim((string) ($r['item_name'] ?? '')));
        $dedupKey = $typeKey . '|' . ($idKey !== '' ? $idKey : $nameKey);
        if (isset($seenKeys[$dedupKey])) {
            continue;
        }
        $seenKeys[$dedupKey] = true;
        $deduped[] = $r;
    }

    return $deduped;
}

if (!function_exists('isStudentCoursePurchased')) {
    /**
     * Check if a logged-in student already owns a Sub-Exam / Course (or active Pass Plan).
     */
    function isStudentCoursePurchased(
        PDO $pdo,
        int $studentId,
        int $courseId,
        int $subExamId = 0,
        string $examCode = '',
        string $subExamCode = '',
        ?array $preloadedSubs = null
    ): bool {
        if ($studentId <= 0) {
            return false;
        }
        $subs = $preloadedSubs ?? getStudentActiveSubscriptions($pdo, $studentId);
        $normExam = normExamCode($examCode);
        $normSub = strtoupper(trim($subExamCode));

        foreach ($subs as $sub) {
            $type = strtolower((string) ($sub['item_type'] ?? ''));
            $itemId = trim((string) ($sub['item_id'] ?? ''));
            $itemName = strtoupper((string) ($sub['item_name'] ?? ''));

            if (defined('ENABLE_PASS_PLANS') && ENABLE_PASS_PLANS && in_array($type, ['pass_plan', 'pass'], true)) {
                return true;
            }
            if (in_array($type, ['sub_course', 'course', 'sub_exam'], true)) {
                if ($type === 'sub_exam' && $subExamId > 0 && $itemId === (string) $subExamId) {
                    return true;
                }
                if ($courseId > 0 && $itemId === (string) $courseId) {
                    return true;
                }
                if ($normExam !== '' && $normSub !== '' && str_contains($itemName, $normExam) && str_contains($itemName, $normSub)) {
                    return true;
                }
            }
        }
        return false;
    }
}

function hasStudentTestAccess(PDO $pdo, int $studentId, int $testId = 0, int $ywpId = 0, int $paperId = 0): array
{
    $examCode = '';
    $subExamId = 0;
    $subExamRow = null;
    $isFree = false;

    // 1. Resolve test / paper & parent hierarchy metadata
    if ($ywpId > 0) {
        $stmt = $pdo->prepare(
            'SELECT ywp.id, ywp.is_free_trial, ywp.paper_title,
                    ec.exam_code, se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name,
                    se.access_type AS sub_access_type, se.selling_price,
                    c.id AS course_id
             FROM year_wise_papers ywp
             JOIN exam_categories ec ON ec.id = ywp.exam_category_id
             JOIN sub_exams se ON se.id = ywp.sub_exam_id
             LEFT JOIN courses c ON REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ")
                                AND UPPER(c.sub_course_name) = UPPER(se.sub_exam_code)
             WHERE ywp.id = ? LIMIT 1'
        );
        $stmt->execute([$ywpId]);
        $row = $stmt->fetch();
        if ($row) {
            $examCode = (string) $row['exam_code'];
            $subExamId = (int) $row['sub_exam_id'];
            $isFree = ((int) $row['is_free_trial'] === 1) || ($row['sub_access_type'] === 'free');
            $subExamRow = [
                'sub_exam_id' => $subExamId,
                'course_id' => (int) ($row['course_id'] ?? 0),
                'sub_exam_code' => (string) $row['sub_exam_code'],
                'sub_exam_full_name' => (string) $row['sub_exam_full_name'],
                'exam_code' => $examCode,
                'selling_price' => (float) $row['selling_price'],
                'title' => $examCode . ' ' . $row['sub_exam_code'] . ' (2011–2026)',
            ];
        }
    } elseif ($paperId > 0) {
        $stmt = $pdo->prepare(
            'SELECT ep.id, ep.access_type, ep.title, e.code AS exam_code,
                    (SELECT c.id FROM courses c WHERE REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(e.code), "_", " ") AND c.is_active = 1 ORDER BY c.id ASC LIMIT 1) AS course_id,
                    (SELECT c.price_inr FROM courses c WHERE REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(e.code), "_", " ") AND c.is_active = 1 ORDER BY c.id ASC LIMIT 1) AS selling_price
             FROM exam_papers ep
             JOIN exams e ON e.id = ep.exam_id
             WHERE ep.id = ? LIMIT 1'
        );
        $stmt->execute([$paperId]);
        $row = $stmt->fetch();
        if ($row) {
            $examCode = (string) $row['exam_code'];
            $isFree = ($row['access_type'] === 'free');
            $subExamRow = [
                'sub_exam_id' => 0,
                'course_id' => (int) ($row['course_id'] ?? 0),
                'sub_exam_code' => 'FULL',
                'sub_exam_full_name' => $examCode . ' Complete PYQ Pack',
                'exam_code' => $examCode,
                'selling_price' => (float) ($row['selling_price'] ?: 499.00),
                'title' => $examCode . ' PYQ Course (2011–2026)',
            ];
        }
    } elseif ($testId > 0) {
        $stmt = $pdo->prepare(
            'SELECT t.id, t.slug, t.access_type, t.title, e.code AS exam_code,
                    (SELECT c.id FROM courses c WHERE REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(e.code), "_", " ") AND c.is_active = 1 ORDER BY c.id ASC LIMIT 1) AS course_id,
                    (SELECT c.price_inr FROM courses c WHERE REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(e.code), "_", " ") AND c.is_active = 1 ORDER BY c.id ASC LIMIT 1) AS selling_price
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             WHERE t.id = ? LIMIT 1'
        );
        $stmt->execute([$testId]);
        $row = $stmt->fetch();
        if ($row) {
            // Check if this test mirrors a year_wise_papers row (slug = ywp-<id>)
            if (preg_match('/^ywp-(\d+)$/', (string) ($row['slug'] ?? ''), $m)) {
                return hasStudentTestAccess($pdo, $studentId, 0, (int) $m[1], 0);
            }
            $examCode = (string) $row['exam_code'];
            $isFree = ($row['access_type'] === 'free');
            $subExamRow = [
                'sub_exam_id' => 0,
                'course_id' => (int) ($row['course_id'] ?? 0),
                'sub_exam_code' => 'FULL',
                'sub_exam_full_name' => $examCode . ' Complete PYQ Pack',
                'exam_code' => $examCode,
                'selling_price' => (float) ($row['selling_price'] ?: 499.00),
                'title' => $examCode . ' PYQ Course (2011–2026)',
            ];
        }
    }

    if ($isFree) {
        return ['allowed' => true, 'reason' => 'free_test', 'sub_exam' => $subExamRow];
    }

    if ($studentId <= 0) {
        return ['allowed' => false, 'reason' => 'not_logged_in', 'sub_exam' => $subExamRow];
    }

    // 2. Check active subscriptions (Pass Plan OR Sub-Exam/Course Purchase)
    $subs = getStudentActiveSubscriptions($pdo, $studentId);
    $normTargetExam = normExamCode($examCode);
    $targetCourseId = (int) ($subExamRow['course_id'] ?? 0);

    foreach ($subs as $sub) {
        $type = strtolower((string) ($sub['item_type'] ?? ''));
        $itemId = trim((string) ($sub['item_id'] ?? ''));

        // Rule A: All-Access Pass Plan (only when Pass Plans are enabled)
        if (ENABLE_PASS_PLANS && in_array($type, ['pass_plan', 'pass'], true)) {
            return ['allowed' => true, 'reason' => 'pass_plan', 'subscription' => $sub, 'sub_exam' => $subExamRow];
        }

        // Rule B: Specific Sub-Exam / Course Purchase (strictly scoped to that Sub-Exam)
        if (in_array($type, ['sub_course', 'course', 'sub_exam'], true)) {
            if ($type === 'sub_exam' && $subExamId > 0 && $itemId === (string) $subExamId) {
                return ['allowed' => true, 'reason' => 'sub_exam', 'subscription' => $sub, 'sub_exam' => $subExamRow];
            }
            if ($targetCourseId > 0 && $itemId === (string) $targetCourseId) {
                return ['allowed' => true, 'reason' => 'course', 'subscription' => $sub, 'sub_exam' => $subExamRow];
            }
            if ($testId > 0 && $itemId === (string) $testId) {
                return ['allowed' => true, 'reason' => 'test_purchase', 'subscription' => $sub, 'sub_exam' => $subExamRow];
            }
            if (str_contains($itemId, '::')) {
                [$subExamPart, $subCodePart] = array_pad(explode('::', $itemId, 2), 2, '');
                $targetSubCode = strtoupper(trim((string) ($subExamRow['sub_exam_code'] ?? '')));
                if (normExamCode($subExamPart) === $normTargetExam && ($subCodePart === '' || strtoupper(trim($subCodePart)) === $targetSubCode || $targetSubCode === '')) {
                    return ['allowed' => true, 'reason' => 'legacy_course', 'subscription' => $sub, 'sub_exam' => $subExamRow];
                }
            }
            if (ctype_digit($itemId)) {
                $cStmt = $pdo->prepare('SELECT exam_category, sub_course_name FROM courses WHERE id = ? LIMIT 1');
                $cStmt->execute([(int) $itemId]);
                $cRow = $cStmt->fetch();
                if ($cRow) {
                    $cCat = (string) ($cRow['exam_category'] ?? '');
                    $cSub = strtoupper(trim((string) ($cRow['sub_course_name'] ?? '')));
                    $targetSubCode = strtoupper(trim((string) ($subExamRow['sub_exam_code'] ?? '')));
                    if ($cCat !== '' && normExamCode($cCat) === $normTargetExam && ($cSub === '' || $cSub === 'FULL' || $cSub === $targetSubCode)) {
                        return ['allowed' => true, 'reason' => 'exam_course', 'subscription' => $sub, 'sub_exam' => $subExamRow];
                    }
                }
            }
        }
    }

    // 3. Also check `user_courses` table
    try {
        if ($targetCourseId > 0) {
            $ucStmt = $pdo->prepare('SELECT id FROM user_courses WHERE user_id = ? AND course_id = ? AND status = "active" LIMIT 1');
            $ucStmt->execute([$studentId, $targetCourseId]);
            if ($ucStmt->fetchColumn()) {
                return ['allowed' => true, 'reason' => 'user_courses', 'sub_exam' => $subExamRow];
            }
        }
    } catch (Throwable) {}

    return ['allowed' => false, 'reason' => 'payment_required', 'sub_exam' => $subExamRow];
}
