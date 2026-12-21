<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
pyqlab_start_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrf = (string) ($_POST['csrf_token'] ?? '');
    if (!pyqlab_verify_csrf($csrf)) {
        header('Location: index.php');
        exit;
    }
}

$logoutUserId = !empty($_SESSION['student_id']) ? (int) $_SESSION['student_id'] : (!empty($_SESSION['staff_id']) ? (int) $_SESSION['staff_id'] : null);
$logoutRole = (string) ($_SESSION['role_slug'] ?? (!empty($_SESSION['staff_role']) ? $_SESSION['staff_role'] : 'student'));
if ($logoutUserId !== null) {
    try {
        require_once __DIR__ . '/includes/AuditService.php';
        AuditService::logActivity($pdo, $logoutUserId, $logoutRole, 'auth.logout', 'User signed out');
    } catch (Throwable) {}
}

$_SESSION = [];
if (ini_get('session.use_cookies')) {
    $params = session_get_cookie_params();
    setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
}
session_destroy();

header('Location: ' . BASE_URL . '/index.php');
exit;
