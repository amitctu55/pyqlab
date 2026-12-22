<?php
declare(strict_types=1);

ob_start();
ini_set('display_errors', '0');
header('Content-Type: application/json; charset=utf-8');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

$sendJson = static function (array $payload, int $statusCode = 200): never {
    if (ob_get_length()) {
        ob_clean();
    }
    http_response_code($statusCode);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    exit;
};

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    $sendJson(['status' => 'error', 'success' => false, 'message' => 'Method not allowed.'], 405);
}

try {
    $config = require __DIR__ . '/../config/app.php';
    require_once __DIR__ . '/../config/db.php';
    require_once __DIR__ . '/helpers.php';

    $rawInput = file_get_contents('php://input');
    $body = is_string($rawInput) && trim($rawInput) !== '' ? json_decode($rawInput, true) : null;
    if (!is_array($body)) {
        $body = $_POST;
    }

    $fullName = trim((string) ($body['full_name'] ?? $body['name'] ?? ''));
    $email = strtolower(trim((string) ($body['email'] ?? '')));
    $password = (string) ($body['password'] ?? '');
    $confirmPassword = (string) ($body['confirm_password'] ?? '');

    if ($fullName === '') {
        $sendJson(['status' => 'error', 'success' => false, 'message' => 'Full name is required.'], 422);
    }
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $sendJson(['status' => 'error', 'success' => false, 'message' => 'Please enter a valid email address.'], 422);
    }
    if (strlen($password) < 6) {
        $sendJson(['status' => 'error', 'success' => false, 'message' => 'Password must be at least 6 characters long.'], 422);
    }
    if ($password !== $confirmPassword) {
        $sendJson(['status' => 'error', 'success' => false, 'message' => 'Passwords do not match.'], 422);
    }

    $existsStmt = $pdo->prepare('SELECT id FROM users WHERE email = ? LIMIT 1');
    $existsStmt->execute([$email]);
    if ($existsStmt->fetch()) {
        $sendJson(['status' => 'error', 'success' => false, 'message' => 'An account with this email already exists.'], 409);
    }

    $studentRoleId = (int) ($pdo->query('SELECT id FROM roles WHERE slug = "student" LIMIT 1')->fetchColumn() ?: 6);
    $passwordHash = password_hash($password, PASSWORD_DEFAULT);

    $insStmt = $pdo->prepare(
        'INSERT INTO users (role_id, full_name, email, phone, password_hash, preferred_exam, preferred_lang, status)
         VALUES (?, ?, ?, NULL, ?, "UPSC", "en", "active")'
    );
    $insStmt->execute([$studentRoleId, $fullName, $email, $passwordHash]);
    $userId = (int) $pdo->lastInsertId();

    require_once __DIR__ . '/../includes/ReferralService.php';
    ReferralService::applySignupReferral($pdo, $userId, $email, null, trim((string) ($body['referral_code'] ?? '')));

    $token = generateJwt(
        ['sub' => $userId, 'role' => 'student'],
        $config['jwt_secret'],
        $config['jwt_ttl_seconds']
    );

    session_regenerate_id(true);
    $_SESSION['user_id'] = $userId;
    $_SESSION['role_slug'] = 'student';
    $_SESSION['student_id'] = $userId;
    $_SESSION['student'] = [
        'id' => $userId,
        'full_name' => $fullName,
        'email' => $email,
        'phone' => '',
        'role_slug' => 'student',
        'role_name' => 'Student',
    ];

    $sendJson([
        'status' => 'success',
        'success' => true,
        'message' => 'Account created!',
        'redirect' => 'student.php',
        'token' => $token,
        'user' => [
            'id' => $userId,
            'full_name' => $fullName,
            'email' => $email,
            'role_slug' => 'student',
            'role_name' => 'Student',
            'preferred_exam' => 'UPSC',
            'preferred_lang' => 'en',
        ],
    ], 201);
} catch (PDOException $e) {
    $mysqlErrNo = (int) ($e->errorInfo[1] ?? 0);
    error_log("api/register.php PDO error ({$mysqlErrNo}): " . $e->getMessage());
    if ($mysqlErrNo === 1062) {
        $msg = $e->getMessage();
        if (stripos($msg, 'phone') !== false) {
            $sendJson(['status' => 'error', 'success' => false, 'message' => 'An account with this mobile number already exists.'], 409);
        }
        if (stripos($msg, 'email') !== false || stripos($msg, 'uk_users_email') !== false) {
            $sendJson(['status' => 'error', 'success' => false, 'message' => 'An account with this email already exists. Please sign in instead.'], 409);
        }
        $sendJson(['status' => 'error', 'success' => false, 'message' => 'Account data conflicts with an existing record.'], 409);
    }
    $sendJson(['status' => 'error', 'success' => false, 'message' => 'Could not create account. Please try again.'], 500);
} catch (Throwable $e) {
    error_log('api/register.php error: ' . $e->getMessage());
    $sendJson([
        'status' => 'error',
        'success' => false,
        'message' => 'Registration failed: ' . $e->getMessage(),
    ], 500);
}
