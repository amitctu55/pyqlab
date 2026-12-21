<?php
declare(strict_types=1);

require_once __DIR__ . '/../config/db.php';
pyqlab_start_session();

if (!empty($_SESSION['staff_id'])) {
    try {
        require_once __DIR__ . '/../includes/AuditService.php';
        AuditService::logActivity(
            $pdo,
            (int) $_SESSION['staff_id'],
            (string) ($_SESSION['staff_role'] ?? 'staff'),
            'auth.logout',
            'Staff/Admin signed out of Admin Panel'
        );
    } catch (Throwable) {}
}

unset($_SESSION['staff_id'], $_SESSION['staff_role'], $_SESSION['staff_permissions']);
if (empty($_SESSION['student_id'])) {
    unset($_SESSION['user_id'], $_SESSION['role_slug']);
}
session_regenerate_id(true);

header('Location: ' . ADMIN_URL . '/login.php?logged_out=1');
exit;
