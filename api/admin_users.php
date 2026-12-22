<?php
declare(strict_types=1);

ob_start();
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/helpers.php';
setCorsHeaders();
header('Content-Type: application/json; charset=utf-8');

$config = require __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';

function deriveTestModuleInfo(string $title, string $examCode): array
{
    $t = trim($title);
    $upperT = strtoupper($t);
    $cleanExam = preg_replace('/\d+$/', '', strtoupper(trim($examCode)));
    if ($cleanExam === '') {
        $cleanExam = 'UPSC';
    }

    $patterns = [
        ['/\bUPSC\s*CSE\b/i', 'UPSC_CSE', 'UPSC CSE', 'UPSC'],
        ['/\bUPSC\s*CSAT\b|\bGS[\s_-]*II\b|\bPAPER[\s_-]*II\b/i', 'UPSC_CSAT', 'UPSC CSAT', 'UPSC'],
        ['/\bCAPF\b/i', 'UPSC_CAPF', 'CAPF (AC)', 'UPSC'],
        ['/\bNDA\b/i', 'UPSC_NDA', 'NDA', 'UPSC'],
        ['/\bCDS\b/i', 'UPSC_CDS', 'CDS', 'UPSC'],
        ['/\bBPSC\b.*\bPRELIM/i', 'BPSC_PRELIMS', 'BPSC Prelims', 'BPSC'],
        ['/\bBPSC\b/i', 'BPSC_GENERAL', 'BPSC', 'BPSC'],
        ['/\bUPPSC\b.*\bRO[\s\/_-]*ARO\b/i', 'UPPSC_RO_ARO', 'UPPSC RO/ARO', 'UPPSC'],
        ['/\bUPPSC\b/i', 'UPPSC_PCS', 'UPPSC PCS', 'UPPSC'],
        ['/\bMPPSC\b/i', 'MPPSC_PRELIMS', 'MPPSC Prelims', 'MPPSC'],
        ['/\bUP[\s_-]*POLICE\b.*\bSI\b/i', 'UP_POLICE_SI', 'UP Police SI', 'UP POLICE'],
        ['/\bUP[\s_-]*POLICE\b/i', 'UP_POLICE_CONSTABLE', 'UP Police Constable', 'UP POLICE'],
        ['/\bUGC[\s_-]*NET\b/i', 'UGC_NET', 'UGC NET', 'UGC NET'],
    ];
    foreach ($patterns as [$rx, $key, $label, $badge]) {
        if (preg_match($rx, $upperT)) {
            return ['module_key' => $key, 'module_label' => $label, 'exam_badge' => $badge];
        }
    }

    $normTitle = preg_replace('/[\s_-]*(?:19|20)\d{2}[\s_-]*paper.*$/i', '', $t);
    $normTitle = trim((string) preg_replace('/[\s_-]+/', ' ', (string) $normTitle));
    $label = $normTitle !== '' ? $normTitle : $cleanExam;
    $key = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '_', $label));
    return ['module_key' => trim($key, '_') ?: $cleanExam, 'module_label' => $label, 'exam_badge' => $cleanExam];
}

function ensureAdminUsersTables(PDO $pdo): void
{
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `user_test_assignments` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `user_id` BIGINT UNSIGNED NOT NULL,
          `test_id` BIGINT UNSIGNED NOT NULL,
          `assigned_by` BIGINT UNSIGNED NULL,
          `expires_at` DATETIME NULL DEFAULT NULL,
          `status` ENUM("active", "revoked", "expired") NOT NULL DEFAULT "active",
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          UNIQUE KEY `uk_uta_user_test` (`user_id`, `test_id`),
          KEY `idx_uta_user_status` (`user_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS `user_service_assignments` (
          `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
          `user_id` BIGINT UNSIGNED NOT NULL,
          `service_type` ENUM("pass_plan", "test_series", "mentor_guidance", "analytics_planner") NOT NULL,
          `service_ref_id` BIGINT UNSIGNED NULL DEFAULT NULL,
          `title` VARCHAR(160) NOT NULL,
          `starts_at` DATETIME NULL DEFAULT NULL,
          `expires_at` DATETIME NULL DEFAULT NULL,
          `status` ENUM("active", "revoked", "expired") NOT NULL DEFAULT "active",
          `assigned_by` BIGINT UNSIGNED NULL,
          `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
          PRIMARY KEY (`id`),
          KEY `idx_usa_user_status` (`user_id`, `status`)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci'
    );
}

function sendCleanJson(array $payload, int $status = 200): void
{
    if (ob_get_length() > 0) {
        ob_clean();
    }
    jsonResponse($payload, $status);
}

// Enforce CSRF token on mutating requests when session CSRF token is active
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !empty($_SESSION['csrf_token'])) {
    $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
    $authHeader = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
    if (!$authHeader && !hash_equals($_SESSION['csrf_token'], $csrfHeader)) {
        sendCleanJson(['success' => false, 'error' => 'Invalid or missing CSRF token.'], 403);
    }
}

try {
    $admin = AuthMiddleware::authenticateStaff($pdo, $config);
    $roleSlug = (string) ($admin['role_slug'] ?? '');
    if ($roleSlug === 'student') {
        sendCleanJson(['success' => false, 'error' => 'Admin access required.'], 403);
    }
    AuthMiddleware::requirePermission($admin, 'rbac.view');
    ensureAdminUsersTables($pdo);

    $action = trim((string) ($_GET['action'] ?? 'list'), '/');

    switch ($action) {
        case 'list':
            $q = trim((string) ($_GET['q'] ?? ''));
            $roleId = (int) ($_GET['role_id'] ?? 0);
            $exam = trim((string) ($_GET['exam'] ?? ''));
            $status = trim((string) ($_GET['status'] ?? ''));
            $serviceFilter = trim((string) ($_GET['service_filter'] ?? ''));

            $where = ['1=1'];
            $params = [];
            if ($q !== '') {
                $where[] = '(u.full_name LIKE ? OR u.email LIKE ? OR u.phone LIKE ?)';
                $like = '%' . $q . '%';
                $params[] = $like;
                $params[] = $like;
                $params[] = $like;
            }
            if ($roleId > 0) {
                $where[] = 'u.role_id = ?';
                $params[] = $roleId;
            }
            if ($exam !== '') {
                $where[] = 'u.preferred_exam = ?';
                $params[] = $exam;
            }
            if (in_array($status, ['active', 'suspended', 'pending'], true)) {
                $where[] = 'u.status = ?';
                $params[] = $status;
            }
            if ($serviceFilter === 'assigned') {
                $where[] = '(EXISTS (SELECT 1 FROM user_test_assignments uta WHERE uta.user_id = u.id AND uta.status = "active" AND (uta.expires_at IS NULL OR uta.expires_at > NOW()))
                             OR EXISTS (SELECT 1 FROM user_service_assignments usa WHERE usa.user_id = u.id AND usa.status = "active" AND (usa.expires_at IS NULL OR usa.expires_at > NOW()))
                             OR EXISTS (SELECT 1 FROM subscriptions sub WHERE sub.user_id = u.id AND sub.status = "active" AND (sub.expires_at IS NULL OR sub.expires_at > NOW()))
                             OR EXISTS (SELECT 1 FROM user_subscriptions us WHERE us.student_id = u.id AND us.status = "active" AND (us.valid_until IS NULL OR us.valid_until > NOW())))';
            } elseif ($serviceFilter === 'none') {
                $where[] = '(NOT EXISTS (SELECT 1 FROM user_test_assignments uta WHERE uta.user_id = u.id AND uta.status = "active" AND (uta.expires_at IS NULL OR uta.expires_at > NOW()))
                             AND NOT EXISTS (SELECT 1 FROM user_service_assignments usa WHERE usa.user_id = u.id AND usa.status = "active" AND (usa.expires_at IS NULL OR usa.expires_at > NOW()))
                             AND NOT EXISTS (SELECT 1 FROM subscriptions sub WHERE sub.user_id = u.id AND sub.status = "active" AND (sub.expires_at IS NULL OR sub.expires_at > NOW()))
                             AND NOT EXISTS (SELECT 1 FROM user_subscriptions us WHERE us.student_id = u.id AND us.status = "active" AND (us.valid_until IS NULL OR us.valid_until > NOW())))';
            }

            $sql = 'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.preferred_exam, u.preferred_lang,
                           u.status, u.last_login_at, u.created_at,
                           r.name AS role_name, r.slug AS role_slug,
                           (SELECT COUNT(*) FROM user_test_assignments uta
                            WHERE uta.user_id = u.id AND uta.status = "active"
                              AND (uta.expires_at IS NULL OR uta.expires_at > NOW())) AS assigned_tests_count,
                           ((SELECT COUNT(*) FROM user_service_assignments usa
                             WHERE usa.user_id = u.id AND usa.status = "active"
                               AND (usa.expires_at IS NULL OR usa.expires_at > NOW()))
                            + (SELECT COUNT(*) FROM user_subscriptions us
                               WHERE us.student_id = u.id AND us.status = "active"
                                 AND us.item_type NOT IN ("pass_plan", "pass")
                                 AND (us.valid_until IS NULL OR us.valid_until > NOW()))
                            + (SELECT COUNT(DISTINCT s2.plan_id) FROM subscriptions s2
                               WHERE s2.user_id = u.id AND s2.status = "active"
                                 AND (s2.expires_at IS NULL OR s2.expires_at > NOW()))) AS assigned_services_count,
                           (SELECT COUNT(*) FROM test_attempts ta
                            WHERE ta.user_id = u.id AND ta.status IN ("submitted", "auto_submitted")) AS attempts_count,
                           (SELECT MAX(ta.score) FROM test_attempts ta
                            WHERE ta.user_id = u.id AND ta.status IN ("submitted", "auto_submitted")) AS best_score,
                           COALESCE(
                               (SELECT p.name FROM subscriptions s JOIN pass_plans p ON p.id = s.plan_id
                                WHERE s.user_id = u.id AND s.status = "active" AND (s.expires_at IS NULL OR s.expires_at > NOW())
                                ORDER BY s.id DESC LIMIT 1),
                               (SELECT us.item_name FROM user_subscriptions us
                                WHERE us.student_id = u.id AND us.item_type IN ("pass_plan", "pass")
                                  AND us.status = "active" AND (us.valid_until IS NULL OR us.valid_until > NOW())
                                ORDER BY us.id DESC LIMIT 1)
                           ) AS active_pass_name
                    FROM users u
                    JOIN roles r ON r.id = u.role_id
                    WHERE ' . implode(' AND ', $where) . '
                    ORDER BY u.id DESC
                    LIMIT 250';
            $stmt = $pdo->prepare($sql);
            $stmt->execute($params);
            $users = $stmt->fetchAll();

            $activeServicesTotal =
                (int) $pdo->query('SELECT COUNT(*) FROM user_test_assignments WHERE status = "active" AND (expires_at IS NULL OR expires_at > NOW())')->fetchColumn()
                + (int) $pdo->query('SELECT COUNT(*) FROM user_service_assignments WHERE status = "active" AND (expires_at IS NULL OR expires_at > NOW())')->fetchColumn()
                + (int) $pdo->query('SELECT COUNT(*) FROM user_subscriptions WHERE status = "active" AND item_type NOT IN ("pass_plan", "pass") AND (valid_until IS NULL OR valid_until > NOW())')->fetchColumn()
                + (int) $pdo->query('SELECT COUNT(DISTINCT user_id, plan_id) FROM subscriptions WHERE status = "active" AND (expires_at IS NULL OR expires_at > NOW())')->fetchColumn();

            $kpis = [
                'total_users' => (int) $pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
                'students_count' => (int) $pdo->query('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = "student"')->fetchColumn(),
                'active_services' => $activeServicesTotal,
                'total_attempts' => (int) $pdo->query('SELECT COUNT(*) FROM test_attempts WHERE status IN ("submitted", "auto_submitted")')->fetchColumn(),
            ];

            $roles = $pdo->query('SELECT id, name, slug FROM roles ORDER BY id ASC')->fetchAll();
            $exams = $pdo->query('SELECT id, code, name FROM exams ORDER BY sort_order, id')->fetchAll();
            $testModules = [];
            try {
                $seRows = $pdo->query(
                    'SELECT se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name,
                            ec.exam_code, ec.exam_name,
                            COALESCE(c.id, 0) AS course_id
                     FROM sub_exams se
                     JOIN exam_categories ec ON ec.id = se.exam_category_id
                     LEFT JOIN courses c ON REPLACE(UPPER(c.exam_category), "_", " ") = REPLACE(UPPER(ec.exam_code), "_", " ")
                       AND REPLACE(UPPER(c.sub_course_name), "_", " ") = REPLACE(UPPER(se.sub_exam_code), "_", " ")
                     WHERE ec.is_active = 1 AND se.is_active = 1
                     ORDER BY ec.id ASC, se.id ASC'
                )->fetchAll();
                foreach ($seRows as $sr) {
                    $badge = str_replace('_', ' ', strtoupper(trim((string) $sr['exam_code'])));
                    $subCode = str_replace('_', ' ', strtoupper(trim((string) $sr['sub_exam_code'])));
                    $fullName = trim((string) $sr['sub_exam_full_name']);
                    $label = $fullName !== '' ? $fullName : ($badge . ' ' . $subCode);
                    if (stripos($label, $badge) === false) {
                        $label = $badge . ' ' . $label;
                    }
                    $testModules[] = [
                        'sub_exam_id' => (int) $sr['sub_exam_id'],
                        'course_id' => (int) $sr['course_id'],
                        'module_key' => strtoupper($badge . '_' . $sr['sub_exam_code']),
                        'module_label' => $label,
                        'sub_exam_code' => $subCode,
                        'exam_badge' => $badge,
                    ];
                }
            } catch (Throwable) {}

            $plans = $pdo->query('SELECT id, name, duration_days, price_inr FROM pass_plans WHERE is_active = 1 ORDER BY sort_order, id')->fetchAll();

            sendCleanJson([
                'success' => true,
                'kpis' => $kpis,
                'users' => $users,
                'roles' => $roles,
                'exams' => $exams,
                'tests' => $tests,
                'test_modules' => $testModules,
                'pass_plans' => $plans,
                'current_admin_id' => (int) $admin['id'],
            ]);
            break;

        case 'detail':
            $uid = (int) ($_GET['user_id'] ?? 0);
            if ($uid <= 0) {
                sendCleanJson(['success' => false, 'error' => 'Valid user_id is required.'], 422);
            }
            $uStmt = $pdo->prepare(
                'SELECT u.id, u.role_id, u.full_name, u.email, u.phone, u.preferred_exam, u.preferred_lang,
                        u.status, u.last_login_at, u.created_at,
                        r.name AS role_name, r.slug AS role_slug
                 FROM users u JOIN roles r ON r.id = u.role_id
                 WHERE u.id = ? LIMIT 1'
            );
            $uStmt->execute([$uid]);
            $uRow = $uStmt->fetch();
            if (!$uRow) {
                sendCleanJson(['success' => false, 'error' => 'User not found.'], 404);
            }

            $tAssign = $pdo->prepare(
                'SELECT uta.*, t.title AS test_title, t.duration_minutes, e.code AS exam_code, a.full_name AS assigned_by_name
                 FROM user_test_assignments uta
                 JOIN tests t ON t.id = uta.test_id
                 JOIN exams e ON e.id = t.exam_id
                 LEFT JOIN users a ON a.id = uta.assigned_by
                 WHERE uta.user_id = ?
                 ORDER BY uta.id DESC'
            );
            $tAssign->execute([$uid]);

            $sAssign = $pdo->prepare(
                'SELECT usa.*, a.full_name AS assigned_by_name
                 FROM user_service_assignments usa
                 LEFT JOIN users a ON a.id = usa.assigned_by
                 WHERE usa.user_id = ?
                 ORDER BY usa.id DESC'
            );
            $sAssign->execute([$uid]);

            $subs = $pdo->prepare(
                'SELECT s.*, p.name AS plan_name
                 FROM subscriptions s
                 JOIN pass_plans p ON p.id = s.plan_id
                 WHERE s.user_id = ?
                 ORDER BY s.id DESC'
            );
            $subs->execute([$uid]);

            $attempts = $pdo->prepare(
                'SELECT ta.*, t.title AS test_title, t.total_marks, e.code AS exam_code
                 FROM test_attempts ta
                 JOIN tests t ON t.id = ta.test_id
                 JOIN exams e ON e.id = t.exam_id
                 WHERE ta.user_id = ?
                 ORDER BY ta.id DESC
                 LIMIT 50'
            );
            $attempts->execute([$uid]);

            $userSubs = [];
            try {
                $usStmt = $pdo->prepare(
                    'SELECT id, order_id, item_type, item_id, item_name, valid_until, status
                     FROM user_subscriptions
                     WHERE student_id = ?
                     ORDER BY id DESC'
                );
                $usStmt->execute([$uid]);
                $userSubs = $usStmt->fetchAll();
            } catch (Throwable) {}

            $bookmarksCount = 0;
            try {
                $bmStmt = $pdo->prepare('SELECT COUNT(*) FROM student_bookmarks WHERE user_id = ?');
                $bmStmt->execute([$uid]);
                $bookmarksCount = (int) $bmStmt->fetchColumn();
            } catch (Throwable) {
                try {
                    $bmStmt = $pdo->prepare('SELECT COUNT(*) FROM bookmarks WHERE user_id = ?');
                    $bmStmt->execute([$uid]);
                    $bookmarksCount = (int) $bmStmt->fetchColumn();
                } catch (Throwable) {}
            }

            $mentorships = [];
            try {
                $mStmt = $pdo->prepare(
                    'SELECT mr.id, mr.exam_target, mr.topic_query, mr.preferred_slot, mr.status, mr.created_at, m.full_name AS mentor_name
                     FROM mentorship_requests mr
                     LEFT JOIN mentors m ON m.id = mr.mentor_id
                     WHERE mr.student_id = ?
                     ORDER BY mr.id DESC LIMIT 15'
                );
                $mStmt->execute([$uid]);
                $mentorships = $mStmt->fetchAll();
            } catch (Throwable) {}

            $logsStmt = $pdo->prepare(
                'SELECT action, entity_type, details_json, created_at
                 FROM audit_logs
                 WHERE user_id = ? OR (entity_type = "user" AND entity_id = ?)
                 ORDER BY id DESC LIMIT 20'
            );
            $logsStmt->execute([$uid, (string) $uid]);

            sendCleanJson([
                'success' => true,
                'user' => $uRow,
                'test_assignments' => $tAssign->fetchAll(),
                'service_assignments' => $sAssign->fetchAll(),
                'subscriptions' => $subs->fetchAll(),
                'user_subscriptions' => $userSubs,
                'attempts' => $attempts->fetchAll(),
                'bookmarks_count' => $bookmarksCount,
                'mentorships' => $mentorships,
                'activity_logs' => $logsStmt->fetchAll(),
            ]);
            break;

        case 'create':
            AuthMiddleware::requirePermission($admin, 'rbac.create');
            $body = getJsonBody();
            $fullName = trim((string) ($body['full_name'] ?? ''));
            $email = strtolower(trim((string) ($body['email'] ?? '')));
            $phone = trim((string) ($body['phone'] ?? ''));
            $password = (string) ($body['password'] ?? '');
            $roleId = (int) ($body['role_id'] ?? 0);
            $targetExam = trim((string) ($body['preferred_exam'] ?? 'UPSC'));
            $status = in_array(($body['status'] ?? 'active'), ['active', 'suspended', 'pending'], true) ? $body['status'] : 'active';

            if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6 || $roleId <= 0) {
                sendCleanJson(['success' => false, 'error' => 'Full name, valid email, password (min 6 chars), and role are required.'], 422);
            }
            // Only Super Admin can create another Super Admin
            $tRoleStmt = $pdo->prepare('SELECT slug FROM roles WHERE id = ? LIMIT 1');
            $tRoleStmt->execute([$roleId]);
            $targetRoleSlug = (string) ($tRoleStmt->fetchColumn() ?: '');
            if (($roleId === 1 || $targetRoleSlug === 'super_admin') && $roleSlug !== 'super_admin') {
                sendCleanJson(['success' => false, 'error' => 'Only Super Admin can modify or assign the Super Admin role.'], 403);
            }

            $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
            $dup->execute([$email]);
            if ($dup->fetch()) {
                sendCleanJson(['success' => false, 'error' => 'An account with this email already exists.'], 409);
            }

            $pdo->beginTransaction();
            $ins = $pdo->prepare(
                'INSERT INTO users (role_id, full_name, email, phone, password_hash, preferred_exam, preferred_lang, status)
                 VALUES (?, ?, ?, ?, ?, ?, "en", ?)'
            );
            $ins->execute([$roleId, $fullName, $email, $phone ?: null, password_hash($password, PASSWORD_DEFAULT), $targetExam ?: 'UPSC', $status]);
            $newUserId = (int) $pdo->lastInsertId();

            $initTestId = (int) ($body['initial_test_id'] ?? 0);
            if ($initTestId > 0) {
                $pdo->prepare(
                    'INSERT INTO user_test_assignments (user_id, test_id, assigned_by, status)
                     VALUES (?, ?, ?, "active")
                     ON DUPLICATE KEY UPDATE status = "active", assigned_by = VALUES(assigned_by)'
                )->execute([$newUserId, $initTestId, (int) $admin['id']]);
            }

            $initPlanId = (int) ($body['initial_plan_id'] ?? 0);
            if ($initPlanId > 0) {
                $pStmt = $pdo->prepare('SELECT id, name, duration_days FROM pass_plans WHERE id = ? LIMIT 1');
                $pStmt->execute([$initPlanId]);
                if ($plan = $pStmt->fetch()) {
                    $startsAt = date('Y-m-d H:i:s');
                    $expiresAt = date('Y-m-d H:i:s', strtotime('+' . (int) $plan['duration_days'] . ' days'));
                    $pdo->prepare(
                        'INSERT INTO user_service_assignments (user_id, service_type, service_ref_id, title, starts_at, expires_at, status, assigned_by)
                         VALUES (?, "pass_plan", ?, ?, ?, ?, "active", ?)'
                    )->execute([$newUserId, (int) $plan['id'], $plan['name'], $startsAt, $expiresAt, (int) $admin['id']]);
                    $pdo->prepare(
                        'INSERT INTO subscriptions (user_id, plan_id, starts_at, expires_at, status)
                         VALUES (?, ?, ?, ?, "active")'
                    )->execute([$newUserId, (int) $plan['id'], $startsAt, $expiresAt]);
                }
            }
            $pdo->commit();

            logAudit($pdo, (int) $admin['id'], 'user.created', 'user', (string) $newUserId, ['email' => $email, 'role_id' => $roleId]);
            sendCleanJson(['success' => true, 'id' => $newUserId], 201);
            break;

        case 'update':
            AuthMiddleware::requirePermission($admin, 'rbac.edit');
            $body = getJsonBody();
            $uid = (int) ($body['id'] ?? 0);
            $fullName = trim((string) ($body['full_name'] ?? ''));
            $email = strtolower(trim((string) ($body['email'] ?? '')));
            $phone = trim((string) ($body['phone'] ?? ''));
            $roleId = (int) ($body['role_id'] ?? 0);
            $targetExam = trim((string) ($body['preferred_exam'] ?? 'UPSC'));
            $status = in_array(($body['status'] ?? 'active'), ['active', 'suspended', 'pending'], true) ? $body['status'] : 'active';
            $newPassword = (string) ($body['password'] ?? '');

            if ($uid <= 0 || $fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || $roleId <= 0) {
                sendCleanJson(['success' => false, 'error' => 'Valid user ID, full name, email, and role are required.'], 422);
            }
            $tRoleStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
            $tRoleStmt->execute([$uid]);
            $targetRoleSlug = (string) ($tRoleStmt->fetchColumn() ?: '');
            if (($roleId === 1 || $targetRoleSlug === 'super_admin') && $roleSlug !== 'super_admin') {
                sendCleanJson(['success' => false, 'error' => 'Only Super Admin can modify or assign the Super Admin role.'], 403);
            }

            $dup = $pdo->prepare('SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1');
            $dup->execute([$email, $uid]);
            if ($dup->fetch()) {
                sendCleanJson(['success' => false, 'error' => 'Email is already registered to another user.'], 409);
            }

            if ($newPassword !== '') {
                if (strlen($newPassword) < 6) {
                    sendCleanJson(['success' => false, 'error' => 'New password must be at least 6 characters.'], 422);
                }
                $pdo->prepare('UPDATE users SET full_name=?, email=?, phone=?, role_id=?, preferred_exam=?, status=?, password_hash=? WHERE id=?')
                    ->execute([$fullName, $email, $phone ?: null, $roleId, $targetExam, $status, password_hash($newPassword, PASSWORD_DEFAULT), $uid]);
            } else {
                $pdo->prepare('UPDATE users SET full_name=?, email=?, phone=?, role_id=?, preferred_exam=?, status=? WHERE id=?')
                    ->execute([$fullName, $email, $phone ?: null, $roleId, $targetExam, $status, $uid]);
            }

            logAudit($pdo, (int) $admin['id'], 'user.updated', 'user', (string) $uid, ['role_id' => $roleId, 'status' => $status]);
            sendCleanJson(['success' => true]);
            break;

        case 'delete':
            AuthMiddleware::requirePermission($admin, 'rbac.edit');
            $body = getJsonBody();
            $uid = (int) ($body['id'] ?? 0);
            $mode = ($body['mode'] ?? 'delete') === 'deactivate' ? 'deactivate' : 'delete';
            if ($uid <= 0) {
                sendCleanJson(['success' => false, 'error' => 'Valid user ID is required.'], 422);
            }
            if ($uid === (int) $admin['id']) {
                sendCleanJson(['success' => false, 'error' => 'You cannot delete or deactivate your own currently logged-in admin account.'], 422);
            }
            $tRoleStmt = $pdo->prepare('SELECT r.slug FROM users u JOIN roles r ON r.id = u.role_id WHERE u.id = ? LIMIT 1');
            $tRoleStmt->execute([$uid]);
            if ((string) ($tRoleStmt->fetchColumn() ?: '') === 'super_admin' && $roleSlug !== 'super_admin') {
                sendCleanJson(['success' => false, 'error' => 'Only Super Admin can delete or deactivate a Super Admin account.'], 403);
            }

            if ($mode === 'deactivate') {
                $pdo->prepare('UPDATE users SET status = "suspended" WHERE id = ?')->execute([$uid]);
                logAudit($pdo, (int) $admin['id'], 'user.deactivated', 'user', (string) $uid);
                sendCleanJson(['success' => true, 'mode' => 'deactivate']);
            } else {
                $pdo->beginTransaction();
                $pdo->prepare('DELETE FROM user_test_assignments WHERE user_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM user_service_assignments WHERE user_id = ?')->execute([$uid]);
                $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]);
                $pdo->commit();
                logAudit($pdo, (int) $admin['id'], 'user.deleted', 'user', (string) $uid);
                sendCleanJson(['success' => true, 'mode' => 'delete']);
            }
            break;

        case 'assign_test':
            AuthMiddleware::requirePermission($admin, 'rbac.edit');
            $body = getJsonBody();
            $uid = (int) ($body['user_id'] ?? 0);
            $subExamIds = array_values(array_unique(array_filter(array_map('intval', (array) ($body['sub_exam_ids'] ?? [])))));
            $testIds = array_values(array_unique(array_filter(array_map('intval', (array) ($body['test_ids'] ?? [])))));
            $expiresAt = trim((string) ($body['expires_at'] ?? ''));

            if ($uid <= 0 || (empty($subExamIds) && empty($testIds))) {
                sendCleanJson(['success' => false, 'error' => 'Select a user and at least one exam / test series.'], 422);
            }

            $expVal = $expiresAt !== '' ? date('Y-m-d 23:59:59', strtotime($expiresAt)) : null;
            $grantedCount = 0;

            if (!empty($subExamIds)) {
                $placeholders = implode(',', array_fill(0, count($subExamIds), '?'));
                $seStmt = $pdo->prepare(
                    "SELECT se.id AS sub_exam_id, se.sub_exam_code, se.sub_exam_full_name, ec.exam_code, COALESCE(c.id, 0) AS course_id
                     FROM sub_exams se
                     JOIN exam_categories ec ON ec.id = se.exam_category_id
                     LEFT JOIN courses c ON REPLACE(UPPER(c.exam_category), '_', ' ') = REPLACE(UPPER(ec.exam_code), '_', ' ')
                       AND REPLACE(UPPER(c.sub_course_name), '_', ' ') = REPLACE(UPPER(se.sub_exam_code), '_', ' ')
                     WHERE se.id IN ({$placeholders})"
                );
                $seStmt->execute($subExamIds);
                $selectedSeries = $seStmt->fetchAll();

                $chkSub = $pdo->prepare(
                    'SELECT id FROM user_subscriptions WHERE student_id = ? AND item_type IN ("sub_course","sub_exam") AND (item_id = ? OR UPPER(item_name) = UPPER(?)) LIMIT 1'
                );
                $updSub = $pdo->prepare('UPDATE user_subscriptions SET status = "active", valid_until = ? WHERE id = ?');
                $insSub = $pdo->prepare(
                    'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
                     VALUES (?, 0, "sub_course", ?, ?, ?, "active")'
                );
                $allLegacyTests = $pdo->query('SELECT t.id, t.title, e.code AS exam_code FROM tests t JOIN exams e ON e.id = t.exam_id')->fetchAll();

                foreach ($selectedSeries as $sr) {
                    $itemId = (string) ((int) $sr['course_id'] > 0 ? (int) $sr['course_id'] : (int) $sr['sub_exam_id']);
                    $itemType = (int) $sr['course_id'] > 0 ? 'sub_course' : 'sub_exam';
                    $itemName = trim(str_replace('_', ' ', (string) $sr['exam_code']) . ' ' . (string) $sr['sub_exam_code']);

                    $chkSub->execute([$uid, $itemId, $itemName]);
                    $existingSubId = $chkSub->fetchColumn();
                    if ($existingSubId) {
                        $updSub->execute([$expVal, (int) $existingSubId]);
                    } else {
                        $insSub = $pdo->prepare(
                            'INSERT INTO user_subscriptions (student_id, order_id, item_type, item_id, item_name, valid_until, status)
                             VALUES (?, 0, ?, ?, ?, ?, "active")'
                        );
                        $insSub->execute([$uid, $itemType, $itemId, $itemName, $expVal]);
                    }
                    $grantedCount++;

                    // Also map any matching legacy `tests` rows without duplicates
                    $targetKey = strtoupper(str_replace('_', ' ', (string) $sr['exam_code']) . '_' . (string) $sr['sub_exam_code']);
                    foreach ($allLegacyTests as $lt) {
                        $mod = deriveTestModuleInfo((string) $lt['title'], (string) $lt['exam_code']);
                        if (str_contains($mod['module_key'], strtoupper((string) $sr['sub_exam_code']))
                            && str_contains($mod['exam_badge'], str_replace('_', ' ', strtoupper((string) $sr['exam_code'])))) {
                            $testIds[] = (int) $lt['id'];
                        }
                    }
                }
                $testIds = array_values(array_unique(array_filter($testIds)));
            }

            if (!empty($testIds)) {
                $stmt = $pdo->prepare(
                    'INSERT INTO user_test_assignments (user_id, test_id, assigned_by, expires_at, status)
                     VALUES (?, ?, ?, ?, "active")
                     ON DUPLICATE KEY UPDATE status = "active", expires_at = VALUES(expires_at), assigned_by = VALUES(assigned_by)'
                );
                foreach ($testIds as $tid) {
                    $stmt->execute([$uid, $tid, (int) $admin['id'], $expVal]);
                }
            }

            logAudit($pdo, (int) $admin['id'], 'user.tests_assigned', 'user', (string) $uid, ['sub_exam_ids' => $subExamIds, 'test_ids' => $testIds]);
            sendCleanJson(['success' => true, 'assigned_count' => max($grantedCount, count($testIds))]);
            break;

        case 'revoke_test':
            AuthMiddleware::requirePermission($admin, 'rbac.edit');
            $body = getJsonBody();
            $assignId = (int) ($body['assignment_id'] ?? 0);
            if ($assignId <= 0) {
                sendCleanJson(['success' => false, 'error' => 'Valid assignment_id is required.'], 422);
            }
            $pdo->prepare('UPDATE user_test_assignments SET status = "revoked" WHERE id = ?')->execute([$assignId]);
            logAudit($pdo, (int) $admin['id'], 'user.test_revoked', 'user_test_assignment', (string) $assignId);
            sendCleanJson(['success' => true]);
            break;

        case 'assign_service':
            AuthMiddleware::requirePermission($admin, 'rbac.edit');
            $body = getJsonBody();
            $uid = (int) ($body['user_id'] ?? 0);
            $serviceType = trim((string) ($body['service_type'] ?? 'pass_plan'));
            $refId = !empty($body['service_ref_id']) ? (int) $body['service_ref_id'] : null;
            $title = trim((string) ($body['title'] ?? ''));
            $startsAt = trim((string) ($body['starts_at'] ?? '')) ?: date('Y-m-d H:i:s');
            $expiresAt = trim((string) ($body['expires_at'] ?? ''));

            if ($uid <= 0 || !in_array($serviceType, ['pass_plan', 'test_series', 'mentor_guidance', 'analytics_planner'], true)) {
                sendCleanJson(['success' => false, 'error' => 'Valid user and service type are required.'], 422);
            }

            if ($serviceType === 'pass_plan' && $refId) {
                $pStmt = $pdo->prepare('SELECT name, duration_days FROM pass_plans WHERE id = ? LIMIT 1');
                $pStmt->execute([$refId]);
                if ($plan = $pStmt->fetch()) {
                    if ($title === '') $title = (string) $plan['name'];
                    if ($expiresAt === '') {
                        $expiresAt = date('Y-m-d H:i:s', strtotime($startsAt . ' +' . (int) $plan['duration_days'] . ' days'));
                    }
                    $pdo->prepare(
                        'INSERT INTO subscriptions (user_id, plan_id, starts_at, expires_at, status)
                         VALUES (?, ?, ?, ?, "active")'
                    )->execute([$uid, $refId, date('Y-m-d H:i:s', strtotime($startsAt)), $expiresAt]);
                }
            }

            if ($title === '') {
                $title = ucwords(str_replace('_', ' ', $serviceType));
            }
            $expVal = $expiresAt !== '' ? date('Y-m-d 23:59:59', strtotime($expiresAt)) : null;

            $pdo->prepare(
                'INSERT INTO user_service_assignments (user_id, service_type, service_ref_id, title, starts_at, expires_at, status, assigned_by)
                 VALUES (?, ?, ?, ?, ?, ?, "active", ?)'
            )->execute([$uid, $serviceType, $refId, $title, date('Y-m-d H:i:s', strtotime($startsAt)), $expVal, (int) $admin['id']]);

            logAudit($pdo, (int) $admin['id'], 'user.service_assigned', 'user', (string) $uid, ['service_type' => $serviceType, 'title' => $title]);
            sendCleanJson(['success' => true]);
            break;

        case 'revoke_service':
            AuthMiddleware::requirePermission($admin, 'rbac.edit');
            $body = getJsonBody();
            $assignId = (int) ($body['assignment_id'] ?? 0);
            if ($assignId <= 0) {
                sendCleanJson(['success' => false, 'error' => 'Valid assignment_id is required.'], 422);
            }
            $pdo->prepare('UPDATE user_service_assignments SET status = "revoked" WHERE id = ?')->execute([$assignId]);
            logAudit($pdo, (int) $admin['id'], 'user.service_revoked', 'user_service_assignment', (string) $assignId);
            sendCleanJson(['success' => true]);
            break;

        default:
            sendCleanJson(['success' => false, 'error' => 'Unknown action: ' . $action], 404);
    }
} catch (Throwable $e) {
    sendCleanJson(['success' => false, 'error' => $e->getMessage()], 500);
}
