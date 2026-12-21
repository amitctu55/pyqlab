<?php
declare(strict_types=1);

require_once __DIR__ . '/helpers.php';
setCorsHeaders();

$config = require __DIR__ . '/../config/app.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/middleware/AuthMiddleware.php';
pyqlab_start_session();

$action = trim((string) ($_GET['action'] ?? ''), '/');

function findStudentAccount(PDO $pdo, string $identifier): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.id, u.full_name, u.email, u.phone, u.password_hash, u.status, r.slug AS role_slug, r.name AS role_name
         FROM users u
         JOIN roles r ON r.id = u.role_id
         WHERE (u.email = ? OR u.phone = ?) LIMIT 1'
    );
    $stmt->execute([$identifier, $identifier]);
    $u = $stmt->fetch();
    if ($u) {
        return $u;
    }

    $sStmt = $pdo->prepare('SELECT id, full_name, email, phone, password_hash FROM students WHERE email = ? OR phone = ? LIMIT 1');
    $sStmt->execute([$identifier, $identifier]);
    $s = $sStmt->fetch();
    if ($s) {
        // Resolve or migrate legacy student into `users` so `users.id` never collides with staff IDs
        $studentRoleId = (int) ($pdo->query('SELECT id FROM roles WHERE slug = "student" LIMIT 1')->fetchColumn() ?: 6);
        $ins = $pdo->prepare(
            'INSERT INTO users (role_id, full_name, email, phone, password_hash, preferred_exam, preferred_lang, status)
             VALUES (?, ?, ?, ?, ?, "UPSC", "en", "active")'
        );
        $ins->execute([
            $studentRoleId,
            (string) $s['full_name'],
            (string) $s['email'],
            $s['phone'] !== '' ? $s['phone'] : null,
            (string) $s['password_hash'],
        ]);
        $newUid = (int) $pdo->lastInsertId();
        return [
            'id' => $newUid,
            'full_name' => $s['full_name'],
            'email' => $s['email'],
            'phone' => $s['phone'] ?? '',
            'password_hash' => $s['password_hash'],
            'role_slug' => 'student',
            'role_name' => 'Student',
            'status' => 'active',
        ];
    }
    return null;
}

try {
    switch ($action) {
        case 'login':
            $b = getJsonBody();
            $identifier = trim((string) ($b['identifier'] ?? ($b['email'] ?? '')));
            $password = (string) ($b['password'] ?? '');
            $clientIp = (string) ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
            if ($identifier === '' || $password === '') {
                errorResponse('Email/Mobile and password are required.', 422);
            }
            if (pyqlab_is_login_rate_limited($pdo, $identifier, $clientIp)) {
                errorResponse('Too many failed login attempts. Please wait 15 minutes and try again.', 429);
            }

            $account = findStudentAccount($pdo, $identifier);
            if (!$account || !password_verify($password, (string) $account['password_hash'])) {
                pyqlab_record_login_failure($pdo, $identifier, $clientIp);
                try {
                    require_once __DIR__ . '/../includes/AuditService.php';
                    AuditService::logActivity($pdo, $account ? (int) $account['id'] : null, 'student', 'auth.login_failed', "Failed student login attempt for {$identifier}", true);
                } catch (Throwable) {}
                errorResponse('Invalid email/mobile or password.', 401);
            }
            if (($account['status'] ?? 'active') !== 'active') {
                errorResponse('Account is suspended or inactive.', 403);
            }
            if (($account['role_slug'] ?? 'student') !== 'student') {
                errorResponse('Staff & Admin accounts must sign in through the Admin Login.', 403);
            }

            pyqlab_clear_login_failures($pdo, $identifier, $clientIp);
            session_regenerate_id(true);
            $_SESSION['user_id'] = (int) $account['id'];
            $_SESSION['student_id'] = (int) $account['id'];
            $_SESSION['student'] = [
                'id' => (int) $account['id'],
                'full_name' => $account['full_name'],
                'email' => $account['email'],
                'phone' => $account['phone'] ?? '',
                'role_slug' => $account['role_slug'] ?? 'student',
                'role_name' => $account['role_name'] ?? 'Student',
            ];

            if (!empty($_SESSION['pending_checkout_cart']) && empty($_SESSION['cart'])) {
                $_SESSION['cart'] = $_SESSION['pending_checkout_cart'];
            }

            $token = generateJwt(['sub' => (int) $account['id'], 'role' => (string) ($account['role_slug'] ?? 'student')], $config['jwt_secret'], (int) ($config['jwt_ttl'] ?? 604800));

            try {
                require_once __DIR__ . '/../includes/AuditService.php';
                AuditService::logActivity($pdo, (int) $account['id'], 'student', 'auth.login', 'Student signed in: ' . ($account['email'] ?? ''));
            } catch (Throwable) {}

            jsonResponse([
                'success' => true,
                'token' => $token,
                'user' => $_SESSION['student'],
                'student' => $_SESSION['student'],
            ]);
            break;

        case 'register':
            $b = getJsonBody();
            $fullName = trim((string) ($b['full_name'] ?? ''));
            $email = strtolower(trim((string) ($b['email'] ?? '')));
            $phone = trim((string) ($b['phone'] ?? ''));
            $password = (string) ($b['password'] ?? '');

            if ($fullName === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                errorResponse('Valid full name and email address are required.', 422);
            }
            if ($phone === '' || strlen(preg_replace('/\D+/', '', $phone)) < 10) {
                errorResponse('Valid 10-digit mobile number is required.', 422);
            }
            if (strlen($password) < 6) {
                errorResponse('Password must be at least 6 characters.', 422);
            }

            $chk = $pdo->prepare('SELECT id FROM users WHERE email = ? OR phone = ? LIMIT 1');
            $chk->execute([$email, $phone]);
            if ($chk->fetch()) {
                errorResponse('An account with this email or mobile number already exists.', 409);
            }

            $hash = password_hash($password, PASSWORD_BCRYPT);
            $roleId = (int) ($pdo->query("SELECT id FROM roles WHERE slug = 'student' LIMIT 1")->fetchColumn() ?: 4);

            $pdo->beginTransaction();
            try {
                $uStmt = $pdo->prepare(
                    'INSERT INTO users (role_id, full_name, email, phone, password_hash, preferred_exam, preferred_lang, status)
                     VALUES (?, ?, ?, ?, ?, "UPSC", "en", "active")'
                );
                $uStmt->execute([$roleId, $fullName, $email, $phone, $hash]);
                $newUserId = (int) $pdo->lastInsertId();

                $sStmt = $pdo->prepare(
                    'INSERT INTO students (full_name, email, phone, password_hash) VALUES (?, ?, ?, ?)
                     ON DUPLICATE KEY UPDATE full_name = VALUES(full_name), phone = VALUES(phone)'
                );
                $sStmt->execute([$fullName, $email, $phone, $hash]);

                $pdo->commit();
            } catch (Throwable $txErr) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $txErr;
            }

            try {
                require_once __DIR__ . '/../includes/ReferralService.php';
                ReferralService::applySignupReferral($pdo, $newUserId, $email, $phone !== '' ? $phone : null, trim((string) ($b['referral_code'] ?? '')));
            } catch (Throwable) {}

            $_SESSION['user_id'] = $newUserId;
            $_SESSION['student_id'] = $newUserId;
            $_SESSION['student'] = [
                'id' => $newUserId,
                'full_name' => $fullName,
                'email' => $email,
                'phone' => $phone,
                'role_slug' => 'student',
                'role_name' => 'Student',
            ];

            if (!empty($_SESSION['pending_checkout_cart']) && empty($_SESSION['cart'])) {
                $_SESSION['cart'] = $_SESSION['pending_checkout_cart'];
            }

            $token = generateJwt(['sub' => $newUserId, 'role' => 'student'], $config['jwt_secret'], (int) ($config['jwt_ttl'] ?? 604800));

            jsonResponse([
                'success' => true,
                'token' => $token,
                'user' => $_SESSION['student'],
                'student' => $_SESSION['student'],
            ], 201);
            break;

        case 'status':
            $student = $_SESSION['student'] ?? null;
            jsonResponse([
                'success' => true,
                'authenticated' => !empty($student),
                'student' => $student,
            ]);
            break;

        case 'logout':
            unset($_SESSION['user_id'], $_SESSION['student_id'], $_SESSION['student']);
            jsonResponse(['success' => true]);
            break;

        default:
            errorResponse('Unknown auth action: ' . $action, 404);
    }
} catch (Throwable $e) {
    errorResponse('Server error: ' . $e->getMessage(), 500);
}
