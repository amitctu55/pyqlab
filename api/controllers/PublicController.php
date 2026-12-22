<?php
declare(strict_types=1);

class PublicController
{
    public static function landing(PDO $pdo): void
    {
        $cmsRows = $pdo->query('SELECT setting_key, setting_value FROM cms_settings')->fetchAll();
        $cms = [];
        foreach ($cmsRows as $row) {
            $cms[$row['setting_key']] = $row['setting_value'];
        }

        $exams = $pdo->query(
            'SELECT e.id, e.name, e.code, e.description, e.year_range, e.default_negative_ratio,
                    COUNT(DISTINCT q.id) AS total_questions,
                    COUNT(DISTINCT t.id) AS total_tests
             FROM exams e
             LEFT JOIN questions q ON q.exam_id = e.id AND q.status = "published"
             LEFT JOIN tests t ON t.exam_id = e.id AND t.status = "published"
             WHERE e.is_active = 1
             GROUP BY e.id
             ORDER BY e.sort_order ASC'
        )->fetchAll();

        $subjects = $pdo->query(
            'SELECT s.id, s.name, s.name_hi, s.slug, s.icon,
                    COUNT(q.id) AS question_count
             FROM subjects s
             LEFT JOIN questions q ON q.subject_id = s.id AND q.status = "published"
             WHERE s.is_active = 1
             GROUP BY s.id
             ORDER BY s.id ASC'
        )->fetchAll();

        $freeTests = $pdo->query(
            'SELECT t.id, t.title, t.title_hi, t.slug, t.test_type, t.duration_minutes, t.total_marks,
                    t.negative_marking_ratio, e.code AS exam_code, e.name AS exam_name,
                    COUNT(tq.id) AS question_count
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             LEFT JOIN test_questions tq ON tq.test_id = t.id
             WHERE t.status = "published" AND t.access_type = "free"
             GROUP BY t.id
             ORDER BY t.id ASC
             LIMIT 6'
        )->fetchAll();

        $testSeries = $pdo->query(
            'SELECT ts.*, e.code AS exam_code, e.name AS exam_name, s.name AS subject_name
             FROM test_series ts
             JOIN exams e ON e.id = ts.exam_id
             LEFT JOIN subjects s ON s.id = ts.subject_id
             WHERE ts.status = "published"
             ORDER BY ts.id ASC'
        )->fetchAll();

        $passPlans = $pdo->query('SELECT * FROM pass_plans WHERE is_active = 1 ORDER BY sort_order ASC')->fetchAll();
        foreach ($passPlans as &$pp) {
            $pp['features'] = json_decode((string) ($pp['features_json'] ?? '[]'), true) ?: [];
        }

        $stats = [
            'total_questions' => (int) $pdo->query('SELECT COUNT(*) FROM questions WHERE status = "published"')->fetchColumn(),
            'total_tests' => (int) $pdo->query('SELECT COUNT(*) FROM tests WHERE status = "published"')->fetchColumn(),
            'total_students' => (int) $pdo->query('SELECT COUNT(*) FROM users u JOIN roles r ON r.id = u.role_id WHERE r.slug = "student"')->fetchColumn(),
            'total_attempts' => (int) $pdo->query('SELECT COUNT(*) FROM test_attempts')->fetchColumn(),
        ];

        $coursePrices = json_decode((string) ($cms['course_prices'] ?? '{}'), true) ?: [];
        $scpRows = $pdo->query('SELECT exam_category, sub_course_name, selling_price FROM sub_course_pricing WHERE is_active = 1')->fetchAll();
        foreach ($scpRows as $r) {
            $coursePrices[$r['exam_category'] . '::' . $r['sub_course_name']] = (float) $r['selling_price'];
        }
        $mentors = !empty($cms['mentors_json']) ? (json_decode((string) $cms['mentors_json'], true) ?: null) : null;

        $gallery = $pdo->query('SELECT * FROM gallery_items WHERE is_visible = 1 ORDER BY sort_order ASC, id DESC')->fetchAll();
        $achievements = $pdo->query('SELECT * FROM achievements WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();
        $achievers = $pdo->query('SELECT * FROM achievers WHERE is_featured = 1 ORDER BY sort_order ASC, id DESC')->fetchAll();
        $faqs = $pdo->query('SELECT * FROM faqs WHERE is_visible = 1 ORDER BY sort_order ASC, id ASC')->fetchAll();

        jsonResponse([
            'success' => true,
            'cms' => $cms,
            'course_prices' => $coursePrices,
            'mentors' => $mentors,
            'exams' => $exams,
            'subjects' => $subjects,
            'free_tests' => $freeTests,
            'test_series' => $testSeries,
            'pass_plans' => $passPlans,
            'gallery' => $gallery,
            'achievements' => $achievements,
            'achievers' => $achievers,
            'faqs' => $faqs,
            'stats' => $stats,
        ]);
    }

    public static function search(PDO $pdo): void
    {
        $q = trim((string) ($_GET['q'] ?? ''));
        if (strlen($q) < 2) {
            jsonResponse(['success' => true, 'results' => []]);
        }
        $like = '%' . $q . '%';

        $tStmt = $pdo->prepare(
            'SELECT "test" AS kind, t.id, t.title AS label, e.code AS sublabel
             FROM tests t
             JOIN exams e ON e.id = t.exam_id
             WHERE t.status = "published" AND (t.title LIKE ? OR e.name LIKE ? OR e.code LIKE ?)
             LIMIT 5'
        );
        $tStmt->execute([$like, $like, $like]);

        $sStmt = $pdo->prepare(
            'SELECT "subject" AS kind, id, name AS label, COALESCE(name_hi, "Humanities") AS sublabel
             FROM subjects
             WHERE is_active = 1 AND (name LIKE ? OR name_hi LIKE ?)
             LIMIT 5'
        );
        $sStmt->execute([$like, $like]);

        jsonResponse([
            'success' => true,
            'results' => array_merge($tStmt->fetchAll(), $sStmt->fetchAll()),
        ]);
    }

    public static function login(PDO $pdo, array $config): void
    {
        $body = getJsonBody();
        $identifier = trim((string) ($body['identifier'] ?? $body['email'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $loginType = (string) ($body['login_type'] ?? 'student'); // 'student' or 'staff'
        $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

        if ($identifier === '' || $password === '') {
            errorResponse('Email/Phone and password are required.', 422);
        }

        if (function_exists('pyqlab_is_login_rate_limited') && pyqlab_is_login_rate_limited($pdo, $identifier, $clientIp)) {
            errorResponse('Too many failed login attempts. Please wait 15 minutes and try again.', 429);
        }

        $stmt = $pdo->prepare(
            'SELECT u.*, r.name AS role_name, r.slug AS role_slug
             FROM users u
             JOIN roles r ON r.id = u.role_id
             WHERE u.email = ? OR u.phone = ?
             LIMIT 1'
        );
        $stmt->execute([$identifier, $identifier]);
        $user = $stmt->fetch();

        if (!$user || !password_verify($password, $user['password_hash'])) {
            if (function_exists('pyqlab_record_login_failure')) {
                pyqlab_record_login_failure($pdo, $identifier, $clientIp);
            }
            try {
                require_once __DIR__ . '/../../includes/AuditService.php';
                AuditService::logActivity(
                    $pdo,
                    $user ? (int) $user['id'] : null,
                    $user ? (string) $user['role_slug'] : $loginType,
                    'auth.login_failed',
                    "Failed {$loginType} login attempt for {$identifier}",
                    true
                );
            } catch (Throwable) {}
            errorResponse('Invalid credentials. Please check your email/phone and password.', 401);
        }

        if ($user['status'] !== 'active') {
            errorResponse('Account is ' . $user['status'] . '. Please contact administrator.', 403);
        }

        if ($loginType === 'staff' && $user['role_slug'] === 'student') {
            errorResponse('Student accounts cannot access the Admin Panel. Please use the Student Login.', 403);
        }
        if ($loginType === 'student' && $user['role_slug'] !== 'student') {
            errorResponse('Staff & Admin accounts must sign in through the Admin Login (admin/login.php).', 403);
        }

        if (function_exists('pyqlab_clear_login_failures')) {
            pyqlab_clear_login_failures($pdo, $identifier, $clientIp);
        }
        $pdo->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([$user['id']]);

        $permStmt = $pdo->prepare(
            'SELECT p.slug FROM permissions p
             JOIN role_permissions rp ON rp.permission_id = p.id
             WHERE rp.role_id = ?'
        );
        $permStmt->execute([$user['role_id']]);
        $permissions = $permStmt->fetchAll(PDO::FETCH_COLUMN);

        $token = generateJwt([
            'sub' => (int) $user['id'],
            'role' => $user['role_slug'],
        ], $config['jwt_secret'], $config['jwt_ttl_seconds']);

        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
            if ($user['role_slug'] === 'student') {
                $_SESSION['user_id'] = (int) $user['id'];
                $_SESSION['role_slug'] = 'student';
                $_SESSION['student_id'] = (int) $user['id'];
                $_SESSION['student'] = [
                    'id' => (int) $user['id'],
                    'full_name' => $user['full_name'],
                    'email' => $user['email'],
                    'phone' => $user['phone'] ?? '',
                    'role_slug' => 'student',
                    'role_name' => $user['role_name'] ?? 'Student',
                ];
            } else {
                $_SESSION['staff_id'] = (int) $user['id'];
                $_SESSION['staff_role'] = (string) $user['role_slug'];
                $_SESSION['staff_permissions'] = $permissions;
            }
        }

        logAudit($pdo, (int) $user['id'], 'user.login', 'user', (string) $user['id'], ['login_type' => $loginType]);

        try {
            require_once __DIR__ . '/../../includes/notification_helper.php';
            logActivity(
                $pdo,
                (int) $user['id'],
                (string) $user['role_slug'],
                'user.login',
                'Signed in (' . $loginType . ') — ' . ($user['email'] ?? ''),
                false,
                ADMIN_URL . '/notifications-logs.php'
            );
        } catch (Throwable) {}

        require_once __DIR__ . '/../../includes/auth_guard.php';
        $redirect = getDashboardUrlByRole((string) $user['role_slug']);

        jsonResponse([
            'success' => true,
            'token' => $token,
            'redirect' => $redirect,
            'user' => [
                'id' => (int) $user['id'],
                'full_name' => $user['full_name'],
                'email' => $user['email'],
                'phone' => $user['phone'],
                'role_name' => $user['role_name'],
                'role_slug' => $user['role_slug'],
                'preferred_exam' => $user['preferred_exam'],
                'preferred_lang' => $user['preferred_lang'],
                'permissions' => $permissions,
            ],
        ]);
    }

    public static function register(PDO $pdo, array $config): void
    {
        $body = getJsonBody();
        $fullName = trim((string) ($body['full_name'] ?? $body['name'] ?? ''));
        $email = strtolower(trim((string) ($body['email'] ?? '')));
        $phone = trim((string) ($body['phone'] ?? ''));
        $password = (string) ($body['password'] ?? '');
        $confirmPassword = isset($body['confirm_password']) ? (string) $body['confirm_password'] : null;
        $preferredExam = trim((string) ($body['preferred_exam'] ?? 'UPSC')) ?: 'UPSC';
        $rawLang = (string) ($body['preferred_lang'] ?? 'en');
        $preferredLang = in_array($rawLang, ['en', 'hi'], true) ? $rawLang : 'en';

        if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 6) {
            errorResponse('Valid full name, email, and password (min 6 chars) are required.', 422);
        }
        if ($confirmPassword !== null && $password !== $confirmPassword) {
            errorResponse('Passwords do not match.', 422);
        }

        try {
            $pdo->beginTransaction();

            $exists = $pdo->prepare('SELECT id, status FROM users WHERE LOWER(email) = ? LIMIT 1 FOR UPDATE');
            $exists->execute([$email]);
            $existingUser = $exists->fetch();

            $studentRoleId = (int) $pdo->query('SELECT id FROM roles WHERE slug = "student" LIMIT 1')->fetchColumn();
            if (!$studentRoleId) {
                $studentRoleId = 6;
            }
            $passwordHash = password_hash($password, PASSWORD_DEFAULT);

            if ($existingUser) {
                if (($existingUser['status'] ?? '') === 'pending') {
                    // Complete previously incomplete/unverified registration
                    $userId = (int) $existingUser['id'];
                    $upd = $pdo->prepare(
                        'UPDATE users
                         SET role_id = ?, full_name = ?, phone = ?, password_hash = ?,
                             preferred_exam = ?, preferred_lang = ?, status = "active"
                         WHERE id = ?'
                    );
                    $upd->execute([
                        $studentRoleId,
                        $fullName,
                        $phone !== '' ? $phone : null,
                        $passwordHash,
                        $preferredExam,
                        $preferredLang,
                        $userId,
                    ]);
                } else {
                    $pdo->rollBack();
                    errorResponse('An account with this email already exists.', 409);
                }
            } else {
                $stmt = $pdo->prepare(
                    'INSERT INTO users (role_id, full_name, email, phone, password_hash, preferred_exam, preferred_lang, status)
                     VALUES (?, ?, ?, ?, ?, ?, ?, "active")'
                );
                $stmt->execute([
                    $studentRoleId,
                    $fullName,
                    $email,
                    $phone !== '' ? $phone : null,
                    $passwordHash,
                    $preferredExam,
                    $preferredLang,
                ]);
                $userId = (int) $pdo->lastInsertId();
            }

            $token = generateJwt(['sub' => $userId, 'role' => 'student'], $config['jwt_secret'], $config['jwt_ttl_seconds']);

            try {
                logAudit($pdo, $userId, 'user.register', 'user', (string) $userId);
            } catch (Throwable) {}

            $pdo->commit();

            try {
                require_once __DIR__ . '/../../includes/ReferralService.php';
                ReferralService::applySignupReferral($pdo, $userId, $email, $phone !== '' ? $phone : null, trim((string) ($body['referral_code'] ?? '')));
            } catch (Throwable) {}

            if (session_status() === PHP_SESSION_ACTIVE) {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $userId;
                $_SESSION['role_slug'] = 'student';
                $_SESSION['student_id'] = $userId;
                $_SESSION['student'] = [
                    'id' => $userId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'phone' => $phone,
                    'role_slug' => 'student',
                    'role_name' => 'Student',
                ];
            }

            require_once __DIR__ . '/../../includes/auth_guard.php';
            $redirect = getDashboardUrlByRole('student');

            try {
                require_once __DIR__ . '/../../includes/notification_helper.php';
                createNotification($pdo, [
                    'recipient_user_id' => $userId,
                    'recipient_role' => 'student',
                    'type' => 'system',
                    'title' => 'Welcome to PYQLAB!',
                    'message' => 'Your student account is ready. Explore previous year papers and start practicing.',
                    'action_url' => BASE_URL . '/subscribed-papers.php',
                    'actor_user_id' => $userId,
                ]);
                logActivity(
                    $pdo,
                    $userId,
                    'student',
                    'user.register',
                    'New student registered: ' . $fullName . ' (' . $email . ')',
                    true,
                    ADMIN_URL . '/users-students.php'
                );
            } catch (Throwable) {}

            jsonResponse([
                'success' => true,
                'message' => 'Account created successfully!',
                'token' => $token,
                'redirect' => $redirect,
                'user' => [
                    'id' => $userId,
                    'full_name' => $fullName,
                    'email' => $email,
                    'role_name' => 'Student',
                    'role_slug' => 'student',
                    'preferred_exam' => $preferredExam,
                    'preferred_lang' => $preferredLang,
                    'permissions' => ['student_portal.view'],
                ],
            ], 201);
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            $mysqlErrNo = (int) ($e->errorInfo[1] ?? 0);
            $msg = $e->getMessage();
            error_log("Register PDO error ({$mysqlErrNo}): {$msg}");
            if ($mysqlErrNo === 1062) {
                if (stripos($msg, 'phone') !== false) {
                    errorResponse('An account with this mobile number already exists.', 409);
                }
                if (stripos($msg, 'email') !== false || stripos($msg, 'uk_users_email') !== false) {
                    errorResponse('An account with this email already exists. Please sign in instead.', 409);
                }
                errorResponse('Account data conflicts with an existing record.', 409);
            }
            errorResponse('Could not create account. Please try again.', 500);
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            error_log('Register error: ' . $e->getMessage());
            errorResponse('Registration failed: ' . $e->getMessage(), 500);
        }
    }
}
